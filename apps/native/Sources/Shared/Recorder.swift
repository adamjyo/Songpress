// SongPress app: the native recorder. It opens one audio interface with every input it has (a browser passes at
// most 2), shows the level of each input, and records the inputs the page asks for, one raw 32-bit float file per
// input, which the page reads back in pieces, encodes and uploads exactly as it does in a browser.
import AVFoundation
import Foundation
#if os(macOS)
import CoreAudio
import AudioToolbox
#endif

struct RecorderError: LocalizedError {
    let message: String
    init(_ m: String) { message = m }
    var errorDescription: String? { message }
}

struct InputDevice {
    let id: UInt32
    let uid: String
    let name: String
    let channels: Int
}

final class Recorder {
    private let engine = AVAudioEngine()
    private var opened: InputDevice?
    private var tapOn = false
    private(set) var rate: Double = 48000
    private(set) var channels = 0

    /// Peak of each input since the last call, about 20 times a second, on the main thread.
    var onLevels: (([Float]) -> Void)?

    // Shared with the audio thread: guarded by lock.
    private let lock = NSLock()
    private var peaks: [Float] = []
    private var sinceLevels = 0
    private var take: Take?
    private var pendingStart: ((Result<[String: Any], Error>) -> Void)?

    final class Take {
        let id = UUID().uuidString
        let dir: URL
        let chans: [Int]
        var handles: [FileHandle] = []
        var frames = 0
        var started = false
        init(dir: URL, chans: [Int]) { self.dir = dir; self.chans = chans }
        func file(_ k: Int) -> URL { dir.appendingPathComponent("in\(k).f32") }
    }
    private var finished: [String: Take] = [:]

    static var takesRoot: URL { FileManager.default.temporaryDirectory.appendingPathComponent("SongPressTakes", isDirectory: true) }

    // MARK: devices

    #if os(macOS)
    static func inputDevices() -> [InputDevice] {
        var addr = AudioObjectPropertyAddress(mSelector: kAudioHardwarePropertyDevices, mScope: kAudioObjectPropertyScopeGlobal, mElement: kAudioObjectPropertyElementMain)
        var size: UInt32 = 0
        guard AudioObjectGetPropertyDataSize(AudioObjectID(kAudioObjectSystemObject), &addr, 0, nil, &size) == noErr, size > 0 else { return [] }
        var ids = [AudioDeviceID](repeating: 0, count: Int(size) / MemoryLayout<AudioDeviceID>.size)
        guard AudioObjectGetPropertyData(AudioObjectID(kAudioObjectSystemObject), &addr, 0, nil, &size, &ids) == noErr else { return [] }
        return ids.compactMap { id in
            let n = inputChannels(id)
            if n == 0 { return nil }
            return InputDevice(id: id, uid: stringProp(id, kAudioDevicePropertyDeviceUID), name: stringProp(id, kAudioObjectPropertyName), channels: n)
        }
    }

    static func inputChannels(_ id: AudioDeviceID) -> Int {
        var addr = AudioObjectPropertyAddress(mSelector: kAudioDevicePropertyStreamConfiguration, mScope: kAudioDevicePropertyScopeInput, mElement: kAudioObjectPropertyElementMain)
        var size: UInt32 = 0
        guard AudioObjectGetPropertyDataSize(id, &addr, 0, nil, &size) == noErr, size > 0 else { return 0 }
        let raw = UnsafeMutableRawPointer.allocate(byteCount: Int(size), alignment: MemoryLayout<AudioBufferList>.alignment)
        defer { raw.deallocate() }
        guard AudioObjectGetPropertyData(id, &addr, 0, nil, &size, raw) == noErr else { return 0 }
        let list = UnsafeMutableAudioBufferListPointer(raw.assumingMemoryBound(to: AudioBufferList.self))
        return list.reduce(0) { $0 + Int($1.mNumberChannels) }
    }

    static func stringProp(_ id: AudioObjectID, _ sel: AudioObjectPropertySelector) -> String {
        var addr = AudioObjectPropertyAddress(mSelector: sel, mScope: kAudioObjectPropertyScopeGlobal, mElement: kAudioObjectPropertyElementMain)
        var size = UInt32(MemoryLayout<Unmanaged<CFString>?>.size)
        var value: Unmanaged<CFString>? = nil
        let err = withUnsafeMutablePointer(to: &value) { AudioObjectGetPropertyData(id, &addr, 0, nil, &size, $0) }
        guard err == noErr, let v = value else { return "" }
        return v.takeRetainedValue() as String
    }

    static func u32Prop(_ id: AudioObjectID, _ sel: AudioObjectPropertySelector, _ scope: AudioObjectPropertyScope) -> UInt32 {
        var addr = AudioObjectPropertyAddress(mSelector: sel, mScope: scope, mElement: kAudioObjectPropertyElementMain)
        var v: UInt32 = 0
        var size = UInt32(MemoryLayout<UInt32>.size)
        return AudioObjectGetPropertyData(id, &addr, 0, nil, &size, &v) == noErr ? v : 0
    }

    static func defaultDevice(input: Bool) -> AudioDeviceID {
        u32Prop(AudioObjectID(kAudioObjectSystemObject), input ? kAudioHardwarePropertyDefaultInputDevice : kAudioHardwarePropertyDefaultOutputDevice, kAudioObjectPropertyScopeGlobal)
    }

    /// The inputs and the system output, for the page's input menu.
    func devices() -> [String: Any] {
        let def = Self.defaultDevice(input: true)
        let list: [[String: Any]] = Self.inputDevices().map { ["id": $0.uid, "name": $0.name, "channels": $0.channels, "isDefault": $0.id == def] }
        let out = Self.defaultDevice(input: false)
        return ["inputs": list, "output": out == 0 ? "" : Self.stringProp(out, kAudioObjectPropertyName)]
    }

    /// The input side's own delay in seconds: the device's latency and safety offset plus one buffer.
    func inputLatency(_ id: AudioDeviceID) -> Double {
        let s = kAudioDevicePropertyScopeInput
        let frames = Self.u32Prop(id, kAudioDevicePropertyLatency, s) + Self.u32Prop(id, kAudioDevicePropertySafetyOffset, s) + Self.u32Prop(id, kAudioDevicePropertyBufferFrameSize, s)
        return rate > 0 ? Double(frames) / rate : 0
    }
    #endif

    // MARK: open and close

    /// Opens the interface with this UID (or the system's default input) and starts listening, for the meters.
    func open(uid: String?) throws -> [String: Any] {
        close()
        #if os(macOS)
        let devs = Self.inputDevices()
        let def = Self.defaultDevice(input: true)
        guard let d = devs.first(where: { $0.uid == uid && uid != nil && uid != "" }) ?? devs.first(where: { $0.id == def }) ?? devs.first else {
            throw RecorderError("No audio input was found. Plug in your interface and try again.")
        }
        let input = engine.inputNode
        guard let au = input.audioUnit else { throw RecorderError("The audio input could not be opened.") }
        var id = d.id
        let st = AudioUnitSetProperty(au, kAudioOutputUnitProperty_CurrentDevice, kAudioUnitScope_Global, 0, &id, UInt32(MemoryLayout<AudioDeviceID>.size))
        if st != noErr { throw RecorderError("Could not switch to \(d.name) (error \(st)).") }
        #else
        let input = engine.inputNode
        #endif
        let fmt = input.outputFormat(forBus: 0)
        guard fmt.channelCount > 0, fmt.sampleRate > 0 else { throw RecorderError("The interface reports no inputs.") }
        channels = Int(fmt.channelCount)
        rate = fmt.sampleRate
        lock.lock(); peaks = [Float](repeating: 0, count: channels); sinceLevels = 0; lock.unlock()
        input.installTap(onBus: 0, bufferSize: 1024, format: fmt) { [weak self] buf, time in self?.got(buf, time) }
        tapOn = true
        engine.prepare()
        do { try engine.start() } catch {
            input.removeTap(onBus: 0); tapOn = false
            throw RecorderError("The interface could not start: \(error.localizedDescription)")
        }
        #if os(macOS)
        opened = d
        return ["id": d.uid, "name": d.name, "channels": channels, "rate": rate, "latency": inputLatency(d.id)]
        #else
        return ["id": "", "name": "Input", "channels": channels, "rate": rate, "latency": 0]
        #endif
    }

    func close() {
        lock.lock()
        let t = take; take = nil
        let p = pendingStart; pendingStart = nil
        lock.unlock()
        t?.handles.forEach { try? $0.close() }
        if let t = t { try? FileManager.default.removeItem(at: t.dir) }
        p?(.failure(RecorderError("The input was closed.")))
        if tapOn { engine.inputNode.removeTap(onBus: 0); tapOn = false }
        if engine.isRunning { engine.stop() }
        opened = nil
    }

    // MARK: recording

    /// A take is being recorded (the app does not update itself then).
    var isRecording: Bool { lock.lock(); defer { lock.unlock() }; return take != nil }

    /// Starts a take of these inputs (0-based). Answers once the first sample is in, with its time in epoch
    /// milliseconds, so the page can put it on its own clock.
    func record(chans: [Int], done: @escaping (Result<[String: Any], Error>) -> Void) {
        guard tapOn else { done(.failure(RecorderError("Turn the input on first."))); return }
        let use = chans.filter { $0 >= 0 && $0 < channels }
        guard !use.isEmpty else { done(.failure(RecorderError("No inputs to record."))); return }
        let dir = Self.takesRoot.appendingPathComponent(UUID().uuidString, isDirectory: true)
        let t = Take(dir: dir, chans: use)
        do {
            try FileManager.default.createDirectory(at: dir, withIntermediateDirectories: true)
            for k in 0..<use.count {
                FileManager.default.createFile(atPath: t.file(k).path, contents: nil)
                t.handles.append(try FileHandle(forWritingTo: t.file(k)))
            }
        } catch { done(.failure(RecorderError("Could not make the take's files: \(error.localizedDescription)"))); return }
        lock.lock()
        if take != nil { lock.unlock(); done(.failure(RecorderError("Already recording."))); return }
        take = t
        pendingStart = done
        lock.unlock()
        DispatchQueue.main.asyncAfter(deadline: .now() + 3) { [weak self] in
            guard let self = self else { return }
            self.lock.lock()
            let p = (self.take === t && !t.started) ? self.pendingStart : nil
            if p != nil { self.pendingStart = nil; self.take = nil }
            self.lock.unlock()
            if let p = p { t.handles.forEach { try? $0.close() }; try? FileManager.default.removeItem(at: dir); p(.failure(RecorderError("The interface sent no sound. Check that it is on and connected."))) }
        }
    }

    /// Ends the take: its id, length in samples and rate. The files stay until discard().
    func stop() throws -> [String: Any] {
        lock.lock()
        guard let t = take else { lock.unlock(); throw RecorderError("Not recording.") }
        take = nil
        lock.unlock()
        t.handles.forEach { try? $0.close() }
        t.handles = []
        finished[t.id] = t
        return ["id": t.id, "frames": t.frames, "rate": rate, "channels": t.chans.count]
    }

    /// Samples `from` ..< from+count of the take's k-th input, as base64 of little-endian 32-bit floats.
    func read(take id: String, k: Int, from: Int, count: Int) throws -> String {
        guard let t = finished[id], k >= 0, k < t.chans.count else { throw RecorderError("That take is gone.") }
        let h = try FileHandle(forReadingFrom: t.file(k))
        defer { try? h.close() }
        try h.seek(toOffset: UInt64(max(0, from)) * 4)
        let data = try h.read(upToCount: max(0, min(count, 4_194_304)) * 4) ?? Data()
        return data.base64EncodedString()
    }

    func discard(take id: String) {
        if let t = finished.removeValue(forKey: id) { try? FileManager.default.removeItem(at: t.dir) }
    }

    static func discardAll() { try? FileManager.default.removeItem(at: takesRoot) }

    // MARK: the audio thread

    private func got(_ buf: AVAudioPCMBuffer, _ time: AVAudioTime) {
        guard let data = buf.floatChannelData else { return }
        let n = Int(buf.frameLength), c = min(Int(buf.format.channelCount), channels)
        if n == 0 { return }
        var sendLevels: [Float]? = nil
        var started: ((Result<[String: Any], Error>) -> Void)? = nil
        var startMs = 0.0
        lock.lock()
        for ch in 0..<c {
            let p = data[ch]
            var m = peaks[ch]
            for i in 0..<n { let v = abs(p[i]); if v > m { m = v } }
            peaks[ch] = m
        }
        sinceLevels += n
        if Double(sinceLevels) >= rate / 20 {
            sendLevels = peaks
            for ch in 0..<peaks.count { peaks[ch] = 0 }
            sinceLevels = 0
        }
        if let t = take {
            if !t.started {
                t.started = true
                startMs = Self.epochMs(time)
                started = pendingStart
                pendingStart = nil
            }
            for (k, ch) in t.chans.enumerated() where ch < c {
                t.handles[k].write(Data(bytes: data[ch], count: n * MemoryLayout<Float>.size))
            }
            t.frames += n
        }
        lock.unlock()
        if let s = started {
            let r = rate
            DispatchQueue.main.async { s(.success(["start": startMs, "rate": r])) }
        }
        if let lv = sendLevels, let cb = onLevels { DispatchQueue.main.async { cb(lv) } }
    }

    /// The wall-clock time (epoch ms) of a buffer's first sample, from its host time.
    static func epochMs(_ time: AVAudioTime) -> Double {
        let nowMs = Date().timeIntervalSince1970 * 1000
        guard time.isHostTimeValid else { return nowMs }
        let now = mach_absolute_time()
        var tb = mach_timebase_info_data_t()
        mach_timebase_info(&tb)
        let agoNs = (Double(now) - Double(time.hostTime)) * Double(tb.numer) / Double(tb.denom)
        return nowMs - agoNs / 1_000_000
    }
}
