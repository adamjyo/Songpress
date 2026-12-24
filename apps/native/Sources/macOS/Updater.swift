import AppKit
import Foundation

/// Updates the app in place, with no reinstall. On launch and once a day it asks GitHub for the newest
/// "mac-v…" release of the Songpress repository; when it is newer than this app, it offers to update. Updating
/// downloads the zip, checks that it holds a validly signed SongPress.app with the same bundle id, swaps it in for
/// this copy, and opens the new one. Nothing happens while a take is recording. (The pages themselves always come
/// fresh from your site; this is only for the app around them.)
final class Updater {
    static let releasesAPI = URL(string: "https://api.github.com/repos/adamjyo/Songpress/releases?per_page=40")!
    let current: String
    var isBusy: () -> Bool = { false }
    private var timer: Timer?
    private var working = false
    private var skipped: String? { UserDefaults.standard.string(forKey: "skipVersion") }

    init() {
        current = (Bundle.main.object(forInfoDictionaryKey: "CFBundleShortVersionString") as? String) ?? "0"
    }

    func start() {
        DispatchQueue.main.asyncAfter(deadline: .now() + 8) { self.check(manual: false) }
        timer = Timer.scheduledTimer(withTimeInterval: 6 * 3600, repeats: true) { [weak self] _ in self?.check(manual: false) }
    }

    /// "0.2.10" > "0.2.9"
    static func newer(_ a: String, than b: String) -> Bool {
        let x = a.split(separator: ".").map { Int($0) ?? 0 }, y = b.split(separator: ".").map { Int($0) ?? 0 }
        for i in 0..<max(x.count, y.count) {
            let p = i < x.count ? x[i] : 0, q = i < y.count ? y[i] : 0
            if p != q { return p > q }
        }
        return false
    }

    struct Found { let version: String; let zip: URL; let notes: String }

    func check(manual: Bool) {
        if working { return }
        var rq = URLRequest(url: Self.releasesAPI)
        rq.setValue("application/vnd.github+json", forHTTPHeaderField: "Accept")
        rq.setValue("SongPress-Mac/\(current)", forHTTPHeaderField: "User-Agent")
        URLSession.shared.dataTask(with: rq) { data, _, err in
            var best: Found? = nil
            if let data = data, let list = try? JSONSerialization.jsonObject(with: data) as? [[String: Any]] {
                for r in list {
                    guard let tag = r["tag_name"] as? String, tag.hasPrefix("mac-v"), (r["draft"] as? Bool) != true, (r["prerelease"] as? Bool) != true else { continue }
                    let v = String(tag.dropFirst(5))
                    let assets = r["assets"] as? [[String: Any]] ?? []
                    guard let a = assets.first(where: { ($0["name"] as? String)?.hasSuffix(".zip") == true }),
                          let s = a["browser_download_url"] as? String, let u = URL(string: s), u.host == "github.com" else { continue }
                    if best == nil || Self.newer(v, than: best!.version) { best = Found(version: v, zip: u, notes: r["body"] as? String ?? "") }
                }
            }
            DispatchQueue.main.async {
                guard let f = best, Self.newer(f.version, than: self.current) else {
                    if manual { self.tell(err == nil ? "SongPress is up to date" : "Could not check for updates", err == nil ? "You have the newest version, \(self.current)." : (err?.localizedDescription ?? "")) }
                    return
                }
                if !manual && f.version == self.skipped { return }
                self.offer(f)
            }
        }.resume()
    }

    private func offer(_ f: Found) {
        let a = NSAlert()
        a.messageText = "SongPress \(f.version) is available"
        a.informativeText = "You have \(current). Update now? SongPress restarts in a few seconds. (If you are recording, finish first.)"
        a.addButton(withTitle: "Update Now")
        a.addButton(withTitle: "Later")
        a.addButton(withTitle: "Skip This Version")
        switch a.runModal() {
        case .alertFirstButtonReturn: install(f)
        case .alertThirdButtonReturn: UserDefaults.standard.set(f.version, forKey: "skipVersion")
        default: break
        }
    }

    private func install(_ f: Found) {
        if isBusy() { tell("Finish recording first", "SongPress updates when it is not recording. Choose SongPress > Check for Updates… afterwards."); return }
        let app = Bundle.main.bundleURL
        let parent = app.deletingLastPathComponent()
        if app.path.contains("/AppTranslocation/") || !FileManager.default.isWritableFile(atPath: parent.path) {
            tell("Move SongPress to Applications first", "SongPress can only update itself from a folder you can write to, such as Applications. Drag it there, open it from there, and choose SongPress > Check for Updates….")
            return
        }
        working = true
        URLSession.shared.downloadTask(with: f.zip) { tmp, _, err in
            let fail: (String) -> Void = { m in DispatchQueue.main.async { self.working = false; self.tell("The update did not install", m) } }
            guard let tmp = tmp, err == nil else { fail(err?.localizedDescription ?? "The download failed."); return }
            let fm = FileManager.default
            let work = fm.temporaryDirectory.appendingPathComponent("SongPressUpdate-\(UUID().uuidString)", isDirectory: true)
            do {
                try fm.createDirectory(at: work, withIntermediateDirectories: true)
                let zip = work.appendingPathComponent("update.zip")
                try fm.moveItem(at: tmp, to: zip)
                guard Self.run("/usr/bin/ditto", ["-x", "-k", zip.path, work.path]) == 0 else { fail("The download could not be unpacked."); return }
                let fresh = work.appendingPathComponent("SongPress.app")
                guard let b = Bundle(url: fresh), b.bundleIdentifier == Bundle.main.bundleIdentifier,
                      let v = b.object(forInfoDictionaryKey: "CFBundleShortVersionString") as? String, Self.newer(v, than: self.current) else { fail("The download is not a newer SongPress."); return }
                guard Self.run("/usr/bin/codesign", ["--verify", "--deep", "--strict", fresh.path]) == 0 else { fail("The download's signature is not valid."); return }
                _ = Self.run("/usr/bin/xattr", ["-cr", fresh.path])
                // a small script swaps the apps once this one has quit, then opens the new one
                let script = """
                while /bin/kill -0 \(ProcessInfo.processInfo.processIdentifier) 2>/dev/null; do /bin/sleep 0.2; done
                /bin/rm -rf "\(app.path).old"
                /bin/mv "\(app.path)" "\(app.path).old" && /bin/mv "\(fresh.path)" "\(app.path)" && /bin/rm -rf "\(app.path).old" || /bin/mv "\(app.path).old" "\(app.path)"
                /usr/bin/open "\(app.path)"
                /bin/rm -rf "\(work.path)"
                """
                let p = Process()
                p.executableURL = URL(fileURLWithPath: "/bin/sh")
                p.arguments = ["-c", script]
                try p.run()
                RunLoop.main.perform { NSApp.terminate(nil) } // may stop to ask about unsaved work, so not inside a queued block
            } catch { fail(error.localizedDescription) }
        }.resume()
    }

    @discardableResult
    static func run(_ tool: String, _ args: [String]) -> Int32 {
        let p = Process()
        p.executableURL = URL(fileURLWithPath: tool)
        p.arguments = args
        p.standardOutput = FileHandle.nullDevice
        p.standardError = FileHandle.nullDevice
        do { try p.run() } catch { return -1 }
        p.waitUntilExit()
        return p.terminationStatus
    }

    private func tell(_ title: String, _ text: String) {
        let a = NSAlert(); a.messageText = title; a.informativeText = text; a.runModal()
    }
}
