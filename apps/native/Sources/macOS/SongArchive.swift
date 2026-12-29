// SongPress for Mac: your Songwriting Archive, the folder on this Mac that holds a folder for each song.
// - You choose it once (the "archive" request in Bridge.swift, asked by a page of your site) and the app remembers it.
// - A page can ask which WAVs a song's folders hold, read those WAVs, and add a release's files to a version's folder.
// - What was in the archive before is never written over, renamed, moved or deleted. When a name is taken, the new file
//   gets a number after its name. Only a file the app itself put there, and nobody changed since, is replaced by a
//   newer one of the same name, and the older one goes to the Trash.
// - How folders and files are named is decided by the site, in includes/class-archive-names.php. Here a song's folder is
//   only known by the number its name starts with.
import AppKit
import CryptoKit

final class SongArchive {
    struct Problem: LocalizedError {
        let text: String
        init(_ t: String) { text = t }
        var errorDescription: String? { text }
    }
    private struct Saving { let into: URL; let temp: URL; var names: [String] = [] }

    static let key = "songArchive", ownKey = "songArchiveFiles"
    static let most = 16 << 20 // the largest piece of a file handed over at once
    /// Asks for a folder. Set by the tests, which cannot press the window.
    var ask: (_ over: NSWindow?, _ at: URL?, _ done: @escaping (URL?) -> Void) -> Void = SongArchive.panel
    var reveal: ([URL]) -> Void = { NSWorkspace.shared.activateFileViewerSelecting($0) }
    var trash: (URL) throws -> Void = { try FileManager.default.trashItem(at: $0, resultingItemURL: nil) }
    private let queue = DispatchQueue(label: "songpress.archive", qos: .userInitiated)
    private var saving: [String: Saving] = [:] // only used on the queue
    private var fm: FileManager { .default }

    /// The folder you chose, or nil.
    var root: URL? {
        get { UserDefaults.standard.string(forKey: Self.key).map { URL(fileURLWithPath: $0, isDirectory: true) } }
        set { UserDefaults.standard.set(newValue?.path, forKey: Self.key) }
    }

    // MARK: what a page asks for

    func request(_ args: [String: Any], over window: NSWindow?, done: @escaping (Any?, String?) -> Void) {
        let op = args["op"] as? String ?? ""
        if op == "choose" {
            ask(window, root) { u in
                if let u = u { self.root = u }
                self.work(done) { self.place() }
            }
            return
        }
        work(done) {
            switch op {
            case "where": return self.place()
            case "find": return try self.find(number: (args["number"] as? NSNumber)?.intValue ?? 0)
            case "read": return try self.read(Self.text(args, "path"), from: Self.count(args, "from"), count: Self.count(args, "count"))
            case "begin": return try self.begin(Self.text(args, "into"))
            case "put": return try self.put(Self.text(args, "id"), Self.text(args, "name"), Self.text(args, "data"))
            case "copy": return try self.copy(Self.text(args, "id"), Self.text(args, "name"), Self.text(args, "path"), from: Self.count(args, "from"), count: Self.count(args, "count"))
            case "end": return try self.end(Self.text(args, "id"))
            case "cancel": self.drop(Self.text(args, "id")); return true
            case "show": return try self.show(Self.text(args, "path"), args["names"] as? [String] ?? [])
            default: throw Problem("Unknown request.")
            }
        }
    }

    private func work(_ done: @escaping (Any?, String?) -> Void, _ job: @escaping () throws -> Any) {
        queue.async {
            var out: Any?, wrong: String?
            do { out = try job() } catch { wrong = error.localizedDescription }
            DispatchQueue.main.async { done(out, wrong) }
        }
    }

    private static func text(_ a: [String: Any], _ k: String) -> String { a[k] as? String ?? "" }
    private static func count(_ a: [String: Any], _ k: String) -> Int { max(0, (a[k] as? NSNumber)?.intValue ?? 0) }

    static func panel(_ over: NSWindow?, _ at: URL?, _ done: @escaping (URL?) -> Void) {
        let p = NSOpenPanel()
        p.canChooseDirectories = true
        p.canChooseFiles = false
        p.allowsMultipleSelection = false
        p.message = "Choose your Songwriting Archive, the folder that holds a folder for each song."
        p.prompt = "Use This Folder"
        if let d = at { p.directoryURL = d }
        if let w = over { p.beginSheetModal(for: w) { done($0 == .OK ? p.url : nil) } } else { p.begin { done($0 == .OK ? p.url : nil) } }
    }

    // MARK: where it is, and what is in it

    private func place() -> [String: Any] {
        guard let r = root else { return ["name": "", "path": "", "there": false] }
        return ["name": r.lastPathComponent, "path": (r.path as NSString).abbreviatingWithTildeInPath, "there": isFolder(r)]
    }

    private func isFolder(_ u: URL) -> Bool { var d: ObjCBool = false; return fm.fileExists(atPath: u.path, isDirectory: &d) && d.boolValue }

    private func open() throws -> URL {
        guard let r = root else { throw Problem("Choose your Songwriting Archive folder first.") }
        guard isFolder(r) else { throw Problem("Your Songwriting Archive folder is not where it was. If it is on another drive, connect it, or choose the folder again.") }
        return r
    }

    /// A path inside the archive. Nothing hidden, nothing that climbs out of it, also not through a link in it.
    func inside(_ path: String) throws -> URL {
        let top = try open().resolvingSymlinksInPath(), bad = Problem("That is not in your Songwriting Archive.")
        var at = top
        for part in path.components(separatedBy: "/") {
            guard !part.isEmpty, !part.hasPrefix("."), !part.contains("\0"), !part.contains(":") else { throw bad }
            at.appendPathComponent(part)
            if fm.fileExists(atPath: at.path) {
                let real = at.resolvingSymlinksInPath().path
                guard real.hasPrefix(top.path == "/" ? "/" : top.path + "/") else { throw bad }
            }
        }
        return at
    }

    /// Does this folder's name start with the song's number? "2546 Rest Awhile [2026]" and "02546-01" do for 2546, "25460" does not.
    static func isFor(_ number: Int, _ name: String) -> Bool {
        number > 0 && name.range(of: "^0*\(number)(?![0-9])", options: .regularExpression) != nil
    }

    /// The song's folders, and every WAV in them. Folders are looked for in the archive and one level down.
    private func find(number: Int) throws -> [String: Any] {
        let top = try open()
        guard number > 0 else { throw Problem("That song has no number.") }
        var found: [URL] = []
        func look(_ dir: URL, deeper: Bool) throws {
            let all = try fm.contentsOfDirectory(at: dir, includingPropertiesForKeys: [.isDirectoryKey, .isPackageKey], options: [.skipsHiddenFiles])
            for u in all {
                let v = try? u.resourceValues(forKeys: [.isDirectoryKey, .isPackageKey])
                guard v?.isDirectory == true, v?.isPackage != true else { continue }
                if Self.isFor(number, u.lastPathComponent) { found.append(u) } else if deeper { try? look(u, deeper: false) }
            }
        }
        do { try look(top, deeper: true) } catch { throw Problem("SongPress could not open your Songwriting Archive. Allow it in System Settings > Privacy & Security > Files and Folders, then try again.") }
        let folders: [[String: Any]] = found.sorted { $0.path.localizedStandardCompare($1.path) == .orderedAscending }.map { dir in
            var wavs: [[String: Any]] = [], files: [String] = []
            let keys: [URLResourceKey] = [.isRegularFileKey, .fileSizeKey, .contentModificationDateKey]
            let e = fm.enumerator(at: dir, includingPropertiesForKeys: keys, options: [.skipsHiddenFiles, .skipsPackageDescendants])
            while let u = e?.nextObject() as? URL {
                if (e?.level ?? 0) > 4 { e?.skipDescendants(); continue }
                guard let v = try? u.resourceValues(forKeys: Set(keys)), v.isRegularFile == true else { continue }
                let rel = Self.relative(u, to: top)
                files.append(rel)
                if u.pathExtension.lowercased() == "wav" {
                    wavs.append(["path": rel, "size": v.fileSize ?? 0, "time": (v.contentModificationDate ?? .distantPast).timeIntervalSince1970])
                }
                if files.count >= 3000 { break }
            }
            return ["path": Self.relative(dir, to: top), "wavs": wavs, "files": files]
        }
        return ["folders": folders]
    }

    static func relative(_ u: URL, to top: URL) -> String {
        let a = u.standardizedFileURL.path, b = top.standardizedFileURL.path
        if a.hasPrefix(b + "/") { return String(a.dropFirst(b.count + 1)) }
        let c = u.resolvingSymlinksInPath().path, d = top.resolvingSymlinksInPath().path
        return c.hasPrefix(d + "/") ? String(c.dropFirst(d.count + 1)) : u.lastPathComponent
    }

    /// A piece of a WAV in the archive, as base64. Only WAVs: nothing else in the folder is a page's business.
    private func read(_ path: String, from: Int, count: Int) throws -> String {
        try piece(path, from: from, count: min(count, Self.most)) { $0.base64EncodedString() }
    }

    private func piece<T>(_ path: String, from: Int, count: Int, _ use: (Data) throws -> T) throws -> T {
        let u = try inside(path)
        guard u.pathExtension.lowercased() == "wav" else { throw Problem("Only WAV files can be read from the archive.") }
        guard let h = try? FileHandle(forReadingFrom: u) else { throw Problem("\(u.lastPathComponent) could not be opened.") }
        defer { try? h.close() }
        try h.seek(toOffset: UInt64(from))
        return try use(h.read(upToCount: count) ?? Data())
    }

    // MARK: adding a release's files

    static func canSave(_ name: String) -> Bool {
        !name.hasPrefix(".") && !name.contains("/") && !name.contains(":") && !name.contains("\0") && name.utf8.count <= 200
            && ["wav", "jpg", "txt"].contains((name as NSString).pathExtension.lowercased()) && (name as NSString).deletingPathExtension.count > 0
    }

    /// Files are gathered in a hidden folder first, so one that stops halfway leaves nothing behind.
    private func begin(_ path: String) throws -> String {
        let into = try inside(path)
        if !fm.fileExists(atPath: into.path) { try fm.createDirectory(at: into, withIntermediateDirectories: true) }
        guard isFolder(into) else { throw Problem("There is a file where the folder \(into.lastPathComponent) should be.") }
        let busy = Set(saving.values.map { $0.temp.lastPathComponent })
        for f in (try? fm.contentsOfDirectory(atPath: into.path)) ?? [] where f.hasPrefix(".songpress-saving-") && !busy.contains(f) { // the app quit in the middle of one
            try? fm.removeItem(at: into.appendingPathComponent(f))
        }
        let id = UUID().uuidString, temp = into.appendingPathComponent(".songpress-saving-" + id)
        try fm.createDirectory(at: temp, withIntermediateDirectories: false)
        saving[id] = Saving(into: into, temp: temp)
        return id
    }

    private func part(_ id: String, _ name: String) throws -> FileHandle {
        guard var s = saving[id] else { throw Problem("That save is over. Try again.") }
        guard Self.canSave(name) else { throw Problem("That file name can't be used: \(name)") }
        let at = s.temp.appendingPathComponent(name)
        if !s.names.contains(name) {
            guard fm.createFile(atPath: at.path, contents: nil) else { throw Problem("The archive can't be written to.") }
            s.names.append(name)
            saving[id] = s
        }
        let h = try FileHandle(forWritingTo: at)
        try h.seekToEnd()
        return h
    }

    /// Adds a piece the page sends to the end of a file.
    private func put(_ id: String, _ name: String, _ data: String) throws -> Bool {
        guard let d = Data(base64Encoded: data) else { throw Problem("The file did not arrive whole.") }
        let h = try part(id, name)
        defer { try? h.close() }
        try h.write(contentsOf: d)
        return true
    }

    /// Adds part of a WAV that is already in the archive to the end of a file. The WAV itself is only read.
    private func copy(_ id: String, _ name: String, _ path: String, from: Int, count: Int) throws -> Bool {
        let h = try part(id, name)
        defer { try? h.close() }
        var at = from, left = count
        while left > 0 {
            let got: Int = try piece(path, from: at, count: min(left, 4 << 20)) { try h.write(contentsOf: $0); return $0.count }
            guard got > 0 else { throw Problem("The WAV ended sooner than expected.") }
            at += got; left -= got
        }
        return true
    }

    /// Puts the gathered files in the version's folder. Answers with the name each one got there.
    private func end(_ id: String) throws -> [String: Any] {
        guard let s = saving[id] else { throw Problem("That save is over. Try again.") }
        defer { drop(id) }
        var names: [String: String] = [:]
        for n in s.names { names[n] = try settle(s.temp.appendingPathComponent(n), in: s.into, as: n) }
        return ["names": names]
    }

    private func settle(_ new: URL, in dir: URL, as name: String) throws -> String {
        let sum = Backups.sha256(new), stem = (name as NSString).deletingPathExtension, ext = (name as NSString).pathExtension
        guard !sum.isEmpty else { throw Problem("\(name) could not be saved.") }
        for i in 1...999 {
            let n = i == 1 ? name : "\(stem) \(i).\(ext)", at = dir.appendingPathComponent(n)
            if fm.fileExists(atPath: at.path) {
                let there = Backups.sha256(at)
                if there == sum { return n }                       // the same file is there already
                if own[at.path] != there { continue }              // somebody else's, or changed since: left alone
                try trash(at)
                if fm.fileExists(atPath: at.path) { continue }
            }
            try fm.moveItem(at: new, to: at)
            own[at.path] = sum
            return n
        }
        throw Problem("There are too many files named \(name).")
    }

    private func drop(_ id: String) {
        if let s = saving.removeValue(forKey: id) { try? fm.removeItem(at: s.temp) }
    }

    /// What the app itself put in the archive: each file's place and what it held.
    private var own: [String: String] {
        get { UserDefaults.standard.dictionary(forKey: Self.ownKey) as? [String: String] ?? [:] }
        set { UserDefaults.standard.set(newValue, forKey: Self.ownKey) }
    }

    /// Opens a folder of the archive in the Finder with these files selected, ready to drag.
    private func show(_ path: String, _ names: [String]) throws -> Bool {
        let dir = try inside(path)
        guard isFolder(dir) else { throw Problem("That folder is not there any more.") }
        let files = names.filter { !$0.contains("/") && !$0.hasPrefix(".") }.map { dir.appendingPathComponent($0) }.filter { fm.fileExists(atPath: $0.path) }
        DispatchQueue.main.async { self.reveal(files.isEmpty ? [dir] : files) }
        return true
    }
}
