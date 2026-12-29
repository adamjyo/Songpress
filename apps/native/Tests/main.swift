// Runs the real SongPress app (every source file but its main.swift) in a real WKWebView against a pretend site, and
// checks that it does what a browser would. Started by test-mac.sh, which also reads what the site received.
import AppKit
import WebKit

setvbuf(stdout, nil, _IONBF, 0)
let port = CommandLine.arguments[1]
let site = "http://127.0.0.1:\(port)/songpress/"
var failures = 0
func check(_ name: String, _ ok: Bool, _ detail: String = "") {
    if !ok { failures += 1 }
    print((ok ? "ok    " : "FAIL  ") + name + (ok || detail.isEmpty ? "" : "  [\(detail.prefix(400))]"))
}
func fact(_ name: String, _ v: Any?) { print("fact  \(name): \(v ?? "nil")") }

UserDefaults.standard.removePersistentDomain(forName: Bundle.main.bundleIdentifier!)
let app = NSApplication.shared
/// The app, except that its Save window answers itself: that window is another program's, and the build Macs can't press it.
let folder = FileManager.default.temporaryDirectory.appendingPathComponent("songpress-test-\(UUID().uuidString)")
try! FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
var saves: [String] = []     // the file name every Save window offered
final class TriedApp: AppDelegate {
    override func askWhereToSave(_ name: String, over w: NSWindow?, done: @escaping (URL?) -> Void) {
        saves.append(name)
        done(folder.appendingPathComponent(name))
    }
}
let delegate = TriedApp()
app.delegate = delegate
app.setActivationPolicy(.regular)
delegate.pendingLink = site

// ---------- the person at the Mac: answers windows as they come up ----------
var dialogs: [String] = []   // the text of every question the app asked
var press = ""               // the button to press; empty presses the first (default) one
func all<T: NSView>(_ v: NSView?, _ t: T.Type) -> [T] {
    guard let v = v else { return [] }
    return (v as? T).map { [$0] } ?? [] + v.subviews.flatMap { all($0, t) }
}
let robot = Timer(timeInterval: 0.15, repeats: true) { _ in
    guard let m = NSApp.modalWindow, m.isVisible else { return }
    let buttons = all(m.contentView, NSButton.self).filter { !$0.title.isEmpty }
    let text = all(m.contentView, NSTextField.self).map { $0.stringValue }.joined(separator: " | ")
    guard let b = buttons.first(where: { press.isEmpty ? $0.keyEquivalent == "\r" : $0.title == press }) ?? buttons.first else { return }
    dialogs.append(text)
    b.performClick(nil)
}
RunLoop.main.add(robot, forMode: .common)

// ---------- helpers ----------
func spin(_ seconds: Double, until done: () -> Bool = { false }) {
    let end = Date().addingTimeInterval(seconds)
    while !done() && Date() < end {
        if let e = NSApp.nextEvent(matching: .any, until: Date().addingTimeInterval(0.02), inMode: .default, dequeue: true) { NSApp.sendEvent(e) }
    }
}
@discardableResult func js(_ code: String, _ wv: WKWebView? = nil) -> Any? {
    var out: Any?, done = false
    (wv ?? delegate.webView).evaluateJavaScript(code) { r, e in out = r ?? e.map { "error: \($0)" }; done = true }
    spin(10) { done }
    return out
}
func isAt(_ path: String, _ wv: WKWebView? = nil) -> Bool { (wv ?? delegate.webView).url?.absoluteString == site + path }
func later(_ code: String, _ wv: WKWebView? = nil) { (wv ?? delegate.webView).evaluateJavaScript(code, completionHandler: nil) }
/// An async function body, waited for.
func jsAsync(_ code: String) -> Any? {
    var out: Any?, done = false
    delegate.webView.callAsyncJavaScript(code, arguments: [:], in: nil, in: .page) { r in
        switch r { case .success(let v): out = v; case .failure(let e): out = "error: \(e.localizedDescription)" }
        done = true
    }
    spin(12) { done }
    return done ? out : "no answer in 12 seconds"
}
func go(_ path: String) {
    delegate.webView.load(URLRequest(url: URL(string: site + path)!))
    spin(10) { isAt(path) && !delegate.webView.isLoading }
    spin(0.4)
}
/// Every web view on screen.
func views() -> [WKWebView] { NSApp.windows.filter { $0.isVisible || $0.tabbedWindows != nil }.flatMap { all($0.contentView, WKWebView.self) } }
func click(x: CGFloat, y: CGFloat, flags: NSEvent.ModifierFlags = []) {
    let wv = delegate.webView!, w = wv.window!
    let p = wv.convert(NSPoint(x: x, y: wv.isFlipped ? y : wv.bounds.height - y), to: nil)
    for t in [NSEvent.EventType.leftMouseDown, .leftMouseUp] {
        w.sendEvent(NSEvent.mouseEvent(with: t, location: p, modifierFlags: flags, timestamp: ProcessInfo.processInfo.systemUptime, windowNumber: w.windowNumber, context: nil, eventNumber: 0, clickCount: 1, pressure: 1)!)
        spin(0.15)
    }
}
func clickOn(_ id: String, flags: NSEvent.ModifierFlags = []) {
    guard let r = js("(function(){var r=document.getElementById('\(id)').getBoundingClientRect();return [r.left+r.width/2,r.top+r.height/2]})()") as? [Double] else { return }
    click(x: r[0], y: r[1], flags: flags)
}
func menuItem(_ title: String, in m: NSMenu? = NSApp.mainMenu) -> NSMenuItem? {
    for i in m?.items ?? [] { if i.title == title, i.submenu == nil { return i }; if let f = menuItem(title, in: i.submenu) { return f } }
    return nil
}
@discardableResult func choose(_ title: String) -> Bool {
    guard let i = menuItem(title), let a = i.action else { return false }
    return NSApp.sendAction(a, to: i.target, from: i)
}
func saved(_ name: String) -> Bool {
    let u = folder.appendingPathComponent(name)
    defer { try? FileManager.default.removeItem(at: u) }
    return (try? String(contentsOf: u, encoding: .utf8))?.contains(name) == true
}

/// Changes how the pretend site's backups behave and says what it has seen.
@discardableResult func siteSet(_ q: String) -> [String: Any] {
    guard let d = try? Data(contentsOf: URL(string: site + "set?" + q)!), let o = try? JSONSerialization.jsonObject(with: d) as? [String: Any] else { return [:] }
    return o
}
/// What the page gets for a press of "Copy to this Mac now".
func copyNow() -> (text: String, line: String) {
    let r = jsAsync("try{var r=await SongPressNative.call('backups',{op:'now'});return [r.text,r.line]}catch(e){return ['error: '+(e&&e.message||e),'']}") as? [String]
    return (r?.first ?? "no answer", r?.last ?? "")
}

/// What a page gets from the "archive" request: the answer, or the words of what went wrong.
func archive(_ args: String) -> Any? {
    jsAsync("try{return await SongPressNative.call('archive',\(args))}catch(e){return 'error: '+(e&&e.message||e)}")
}

/// The Songwriting Archive (SongArchive.swift): choosing it, finding a song in it, reading a WAV, and adding files without touching others.
func archiveTests() {
    let a = delegate.archive, fm = FileManager.default
    let top = folder.appendingPathComponent("Songwriting Archive")
    func put(_ path: String, _ d: Data) {
        let u = top.appendingPathComponent(path)
        try! fm.createDirectory(at: u.deletingLastPathComponent(), withIntermediateDirectories: true)
        try! d.write(to: u)
    }
    func held(_ path: String) -> Data? { try? Data(contentsOf: top.appendingPathComponent(path)) }
    func all() -> [String: Data] {
        var out: [String: Data] = [:]
        for case let u as URL in fm.enumerator(at: top, includingPropertiesForKeys: nil)! where !u.hasDirectoryPath { out[SongArchive.relative(u, to: top)] = try? Data(contentsOf: u) }
        return out
    }
    func text(_ v: Any?) -> String { v as? String ?? "\(v ?? "nil")" }
    let wav = Data((0..<70_000).map { UInt8($0 % 251) })
    put("2546 Rest Awhile [2026]/2546-01 Rest Awhile [2026] Suno | 130bpm | G (Intimate).wav", wav)
    put("2546 Rest Awhile [2026]/2546-01 Rest Awhile [2026] Suno | 130bpm | G (Intimate).mp3", Data("mp3".utf8))
    put("Band Catalog/2546-02 Rest Awhile/mix/final.WAV", wav)
    put("25460 Another/one.wav", wav)
    put("2473/2473.wav", wav)
    put("secret.txt", Data("secret".utf8))
    try! Data("outside".utf8).write(to: folder.appendingPathComponent("outside.wav"))
    try! fm.createSymbolicLink(at: top.appendingPathComponent("link"), withDestinationURL: folder)
    let before = all()
    var asked = 0, answer: URL?, shown: [String] = [], trashed: [Data] = []
    a.ask = { _, _, done in asked += 1; done(answer) }
    a.reveal = { shown = $0.map { $0.lastPathComponent } }
    a.trash = { trashed.append(try Data(contentsOf: $0)); try fm.removeItem(at: $0) }

    go("other")
    var r = archive("{op:'where'}") as? [String: Any]
    check("archive: at first none is chosen", r?["name"] as? String == "" && r?["there"] as? Bool == false, "\(r ?? [:])")
    check("archive: and looking for a song says to choose it", text(archive("{op:'find',number:2546}")).contains("Choose your Songwriting Archive"))
    r = archive("{op:'choose'}") as? [String: Any]
    check("archive: closing the window without choosing changes nothing", asked == 1 && r?["there"] as? Bool == false)
    answer = top
    r = archive("{op:'choose'}") as? [String: Any]
    check("archive: the folder you choose is remembered", r?["name"] as? String == "Songwriting Archive" && r?["there"] as? Bool == true && SongArchive().root?.path == top.path, "\(r ?? [:])")

    let f = (archive("{op:'find',number:2546}") as? [String: Any])?["folders"] as? [[String: Any]] ?? []
    check("archive: a song's folders are found by number, also one level down", f.compactMap { $0["path"] as? String }.sorted() == ["2546 Rest Awhile [2026]", "Band Catalog/2546-02 Rest Awhile"], "\(f)")
    let w = f.flatMap { $0["wavs"] as? [[String: Any]] ?? [] }
    check("archive: with their WAVs, and how large each is", w.compactMap { $0["path"] as? String }.sorted() == ["2546 Rest Awhile [2026]/2546-01 Rest Awhile [2026] Suno | 130bpm | G (Intimate).wav", "Band Catalog/2546-02 Rest Awhile/mix/final.WAV"] && w.allSatisfy { ($0["size"] as? NSNumber)?.intValue == 70_000 }, "\(w)")
    check("archive: a song with no folder has none", ((archive("{op:'find',number:9999}") as? [String: Any])?["folders"] as? [Any])?.isEmpty == true)
    check("archive: numbers are told apart", SongArchive.isFor(12, "0012 A") && SongArchive.isFor(12, "12-01") && !SongArchive.isFor(12, "0123 A") && !SongArchive.isFor(12, "A 12") && !SongArchive.isFor(0, "0000"))

    let some = archive("{op:'read',path:'2473/2473.wav',from:100,count:50}")
    check("archive: a piece of a WAV can be read", Data(base64Encoded: text(some)) == wav[100..<150], text(some))
    for (bad, what) in [("../outside.wav", "up"), ("link/outside.wav", "through a link"), ("/etc/hosts", "from the top"), (".hidden/a.wav", "in hidden folders")] {
        check("archive: nothing is read \(what)", text(archive("{op:'read',path:'\(bad)',from:0,count:9}")).contains("not in your Songwriting Archive"), text(archive("{op:'read',path:'\(bad)',from:0,count:9}")))
    }
    check("archive: only WAVs can be read", text(archive("{op:'read',path:'secret.txt',from:0,count:9}")).contains("Only WAV"))

    func save(_ into: String, _ name: String, _ what: String) -> Any? {
        jsAsync("""
        const c=(a)=>SongPressNative.call('archive',a);
        try{ const id=await c({op:'begin',into:'\(into)'});
          await c({op:'put',id:id,name:'\(name)',data:btoa('\(what)')}); await c({op:'copy',id:id,name:'\(name)',path:'2473/2473.wav',from:10,count:20}); await c({op:'put',id:id,name:'\(name)',data:btoa('!')});
          return (await c({op:'end',id:id})).names['\(name)'] }catch(e){ return 'error: '+(e&&e.message||e) }
        """)
    }
    let into = "2546 Rest Awhile [2026]/2546-01 Rest Awhile", name = "2546-01 Rest Awhile.wav"
    func made(_ s: String) -> Data { Data(s.utf8) + wav[10..<30] + Data("!".utf8) }
    check("archive: a file is put together from what the page sends and a WAV's own sound", text(save(into, name, "one")) == name && held(into + "/" + name) == made("one"))
    check("archive: the same file again stays as it is", text(save(into, name, "one")) == name && trashed.isEmpty)
    check("archive: a newer one replaces the app's own, which goes to the Trash", text(save(into, name, "two")) == name && held(into + "/" + name) == made("two") && trashed == [made("one")])
    put(into + "/" + name, Data("mine".utf8))
    check("archive: one you changed since is left alone", text(save(into, name, "three")) == "2546-01 Rest Awhile 2.wav" && held(into + "/" + name) == Data("mine".utf8) && held(into + "/2546-01 Rest Awhile 2.wav") == made("three") && trashed.count == 1)
    check("archive: so is one that was there before", text(save("2473", "2473.wav", "x")) == "2473 2.wav" && held("2473/2473.wav") == wav)
    check("archive: only a release's kinds of file are saved", text(save(into, "run.command", "x")).contains("can't be used") && text(save(into, "../a.wav", "x")).contains("can't be used"))
    check("archive: and only inside the archive", text(save("link/new", "a.wav", "x")).contains("not in your Songwriting Archive") && !fm.fileExists(atPath: folder.appendingPathComponent("new").path))
    archive("{op:'begin',into:'2473'}")
    archive("{op:'begin',into:'2473/deep'}")
    let after = all()
    check("archive: everything that was there is as it was", before.allSatisfy { after[$0.key] == $0.value }, "\(before.filter { after[$0.key] != $0.value }.keys)")
    check("archive: Show in Finder picks the files", text(archive("{op:'show',path:'\(into)',names:['\(name)','gone.jpg']}")) == "1" && { spin(1) { !shown.isEmpty }; return shown == [name] }(), "\(shown)")
    try! fm.moveItem(at: top, to: folder.appendingPathComponent("Moved"))
    r = archive("{op:'where'}") as? [String: Any]
    check("archive: a folder that is gone is said to be gone", r?["there"] as? Bool == false && r?["name"] as? String == "Songwriting Archive" && text(archive("{op:'find',number:2546}")).contains("not where it was"), "\(r ?? [:])")
}

func backupTests() {
    let b = delegate.backups!, fm = FileManager.default
    b.root = folder.appendingPathComponent("SongPress Backups")
    let dir = b.root.appendingPathComponent("127.0.0.1")
    let a1 = "backup-20261227-080000-before-a-test.json.gz", a2 = "backup-20261228-080000-daily-for-your-mac.json.gz"
    func mode(_ f: URL) -> Int { ((try? fm.attributesOfItem(atPath: f.path))?[.posixPermissions] as? NSNumber)?.intValue ?? 0 }
    var shown: [String] = []
    b.reveal = { shown.append($0.lastPathComponent) }

    go("other")
    check("backups: a page that says nothing copies nothing", !fm.fileExists(atPath: b.root.path) && copyNow().text.contains("Open a page"))
    check("backups: with none copied, there is nothing to show", (jsAsync("try{await SongPressNative.call('backups',{op:'show'});return 'yes'}catch(e){return String(e&&e.message||e)}") as? String)?.contains("No backup has been copied") == true && shown.isEmpty)
    check("backups: a page can't point the app at another site", (jsAsync("try{await SongPressNative.call('backups',{op:'site',url:'https://elsewhere.example/',nonce:'x'});return 'yes'}catch(e){return String(e&&e.message||e)}") as? String)?.contains("not on your") == true)

    go("backups"); spin(8) { !b.working && b.held(dir).count == 2 }
    var seen = siteSet("")
    let sums = seen["files"] as? [String: String] ?? [:]
    check("backups: opening a page copies them by itself", b.held(dir) == [a1, a2] && js("window.told") as? Int == 1, "\(b.held(dir)) \(js("window.told") ?? "")")
    check("backups: they are the same to the last byte", sums.count == 2 && b.held(dir).allSatisfy { Backups.sha256(dir.appendingPathComponent($0)) == sums[$0] })
    check("backups: only you can read them", mode(b.root) == 0o700 && mode(dir) == 0o700 && mode(dir.appendingPathComponent(a1)) == 0o600, String(mode(dir.appendingPathComponent(a1)), radix: 8))
    let have = seen["have"] as? [String: Any]
    check("backups: the site is told which Mac holds what", have?["have"] as? [String] == [a1, a2] && have?["mac"] as? String == Host.current().localizedName && have?["id"] as? String == Backups.thisMac, "\(String(describing: have))")
    check("backups: a file name that leaves the folder is ignored", !fm.fileExists(atPath: folder.appendingPathComponent("evil.json.gz").path) && (try? fm.contentsOfDirectory(atPath: dir.path))?.count == 2)

    // ---------- again, and by hand ----------
    let asked = siteSet("fresh=1")["asked"] as? Int ?? 0
    go("backups"); spin(1.5)
    check("backups: with nothing new, the next page doesn't ask again", siteSet("")["asked"] as? Int == asked)
    var r = copyNow()
    check("backups: by hand, it says there was nothing new, and the site's line", r.text == "This Mac already has every backup." && r.line.hasPrefix("Last copied to "), "\(r)")
    check("backups: and fetched nothing twice", (siteSet("")["sent"] as? [String])?.isEmpty == true)
    let a3 = "backup-20261228-090000-before-delete.json.gz"
    siteSet("put=\(a3)&drop=\(a1)")
    go("backups"); spin(6) { !b.working && b.held(dir).count == 3 }
    check("backups: a new one is copied at the next page, and one the site let go stays", b.held(dir) == [a1, a2, a3], "\(b.held(dir))")
    jsAsync("await SongPressNative.call('backups',{op:'show'})")
    check("backups: Show in Finder picks the newest", shown == [a3], "\(shown)")
    check("backups: the menu has both", menuItem("Copy Backups to This Mac Now") != nil && menuItem("Show Backups in Finder") != nil)
    dialogs = []; press = ""
    choose("Copy Backups to This Mac Now"); spin(5) { !dialogs.isEmpty }
    check("backups: from the menu, it says how it went", dialogs.first?.contains("already has every backup") == true, "\(dialogs)")

    // ---------- things going wrong ----------
    let a4 = "backup-20261228-100000-later.json.gz"
    siteSet("put=\(a4)&mode=cut"); r = copyNow()
    check("backups: one that arrives cut short is not kept", r.text.contains("did not arrive whole") && b.held(dir) == [a1, a2, a3], "\(r) \(b.held(dir))")
    seen = siteSet("mode=swap")
    check("backups: and the site is not told it is here", ((seen["have"] as? [String: Any])?["have"] as? [String])?.contains(a4) == false)
    r = copyNow()
    check("backups: one with other contents is not kept either", r.text.contains("did not arrive whole") && b.held(dir).count == 3 && (try? fm.contentsOfDirectory(atPath: dir.path))?.count == 3, "\(r)")
    siteSet("mode="); r = copyNow()
    check("backups: the next try fetches it", r.text == "Copied 1 backup to this Mac." && b.held(dir).last == a4, "\(r)")
    try? Data("damaged".utf8).write(to: dir.appendingPathComponent(a2)); r = copyNow()
    check("backups: a copy that went bad here is fetched again", Backups.sha256(dir.appendingPathComponent(a2)) == sums[a2], "\(r)")
    try? fm.removeItem(at: dir.appendingPathComponent(a2)); try? fm.copyItem(at: dir.appendingPathComponent(a3), to: dir.appendingPathComponent(a2)); r = copyNow()
    check("backups: a good copy that differs from the site's is left alone, and said", r.text.contains("differ") && Backups.sha256(dir.appendingPathComponent(a2)) == Backups.sha256(dir.appendingPathComponent(a3)), "\(r)")
    try? fm.removeItem(at: dir.appendingPathComponent(a2))
    siteSet("mode=away"); r = copyNow()
    check("backups: your sign-in is not sent on to another address", r.text.contains("error (302)") && siteSet("")["leak"] as? Bool == false, "\(r)")
    siteSet("mode=page"); r = copyNow()
    check("backups: signed out, it says to sign in, and keeps what is here", r.text.contains("signed in as a Manager") && b.held(dir) == [a1, a3, a4], "\(r) \(b.held(dir))")
    check("backups: and stops asking until a page of yours opens", copyNow().text.contains("Open a page"))
    siteSet("mode="); go("backups"); r = copyNow()
    check("backups: then carries on", b.held(dir) == [a1, a2, a3, a4], "\(r) \(b.held(dir))")

    // ---------- which are kept ----------
    func name(_ daysAgo: Int, _ hour: Int = 12) -> String {
        let f = DateFormatter(); f.locale = Locale(identifier: "en_US_POSIX"); f.timeZone = TimeZone(identifier: "UTC"); f.dateFormat = "yyyyMMdd"
        return "backup-\(f.string(from: Date(timeIntervalSince1970: 1_798_459_200 - Double(daysAgo) * 86400)))-\(String(format: "%02d", hour))0000-x.json.gz" // back from Dec 28, 2026
    }
    let now = Date(timeIntervalSince1970: 1_798_459_200)
    let many = (0..<400).flatMap { [name($0, 9), name($0, 18)] }
    let gone = Set(Backups.toRemove(many, keeping: [name(200, 9)], now: now)), kept = many.filter { !gone.contains($0) }
    let evenings = kept.filter { $0.contains("-180000-") }.count, mornings = kept.filter { $0.contains("-090000-") }.count
    check("backups: kept are the newest 30, the last of each day for 60 days and of each month", (0...59).allSatisfy { !gone.contains(name($0, 18)) } && (0..<15).allSatisfy { !gone.contains(name($0, 9)) } && evenings == 61 + 11 && mornings == 15 + 1, "\(evenings) evenings, \(mornings) mornings")
    check("backups: one still on the site is never removed, nor any file by another name", !gone.contains(name(200, 9)) && Backups.toRemove(["notes.txt", "backup-1.json.gz"], keeping: [], now: now).isEmpty)
    func cookie(_ d: String, _ p: String = "/", secure: Bool = false) -> HTTPCookie { var x: [HTTPCookiePropertyKey: Any] = [.domain: d, .path: p, .name: "a", .value: "b"]; if secure { x[.secure] = "TRUE" }; return HTTPCookie(properties: x)! }
    let home = URL(string: "http://site.example/?x=1")!
    check("backups: only the cookies a browser would send", [cookie("site.example"), cookie(".site.example"), cookie("other.example"), cookie("te.example"), cookie("site.example", "/wp-admin"), cookie("site.example", secure: true)].map { Backups.goes($0, to: home) } == [true, true, false, false, false, false])
}

/// The release kit's own page (printed by tests/kit-pages.sh), from choosing the archive to files in the Finder, and pictures of its screens.
func kitTests() {
    guard let pages = ProcessInfo.processInfo.environment["KIT_PAGES"], !pages.isEmpty else { print("fact  the release kit's pages: not here, skipped"); return }
    let a = delegate.archive, fm = FileManager.default, wv = delegate.webView!
    let shots = ProcessInfo.processInfo.environment["KIT_SHOTS"].map { URL(fileURLWithPath: $0) }
    if let s = shots { try? fm.createDirectory(at: s, withIntermediateDirectories: true) }
    func shot(_ name: String, at id: String = "") {
        js(id.isEmpty ? "scrollTo(0,0)" : "document.getElementById('\(id)').scrollIntoView()"); spin(0.6)
        var done = false
        wv.takeSnapshot(with: nil) { i, _ in
            if let s = shots, let t = i?.tiffRepresentation, let p = NSBitmapImageRep(data: t)?.representation(using: .png, properties: [:]) { try? p.write(to: s.appendingPathComponent(name + ".png")) }
            done = true
        }
        spin(10) { done }
    }
    func text(_ q: String) -> String { js("(function(){var e=document.querySelector('\(q)');return e?e.innerText:''})()") as? String ?? "" }
    func shows(_ q: String) -> Bool { js("(function(){var e=document.querySelector('\(q)');return !!e&&e.offsetParent!==null&&!e.disabled})()") as? Bool == true }
    func press(_ q: String) { js("document.querySelector('\(q)').click()") }
    /// A made-up recording: 24 bit, 44.1 kHz stereo.
    func wav(_ seconds: Double, _ seed: UInt8) -> Data {
        let n = Int(seconds * 44_100) * 6
        var d = Data()
        func u32(_ v: Int) { withUnsafeBytes(of: UInt32(v).littleEndian) { d.append(contentsOf: $0) } }
        func u16(_ v: Int) { withUnsafeBytes(of: UInt16(v).littleEndian) { d.append(contentsOf: $0) } }
        d.append(Data("RIFF".utf8)); u32(n + 36); d.append(Data("WAVEfmt ".utf8)); u32(16); u16(1); u16(2); u32(44_100); u32(264_600); u16(6); u16(24); d.append(Data("data".utf8)); u32(n)
        d.append(Data((0..<251).map { UInt8($0) ^ seed }.cycled(n)))
        return d
    }
    let top = folder.appendingPathComponent("kit/Songwriting Archive")
    func put(_ path: String, _ d: Data) { let u = top.appendingPathComponent(path); try! fm.createDirectory(at: u.deletingLastPathComponent(), withIntermediateDirectories: true); try! d.write(to: u) }
    var shown: [String] = []
    a.root = nil
    a.ask = { _, _, done in done(top) }
    a.reveal = { shown = $0.map { $0.lastPathComponent } }

    go("kit/ready")
    let no = String(format: "%04d", js("JSON.parse(document.getElementById('kit-cfg').textContent).number") as? Int ?? 0)
    // as the archive is laid out: a folder per song, and one per version in it
    let dir = "\(no) Rest Awhile [2026]", mine = "\(no)-01 Rest Awhile", place = "\(dir)/\(mine)", sound = wav(61.5, 3)
    let out = top.appendingPathComponent(place), song = top.appendingPathComponent(dir)
    func inside(_ u: URL) -> [String] { ((try? fm.contentsOfDirectory(atPath: u.path)) ?? []).sorted() }
    func picked() -> String { js("(function(){var e=document.querySelector('#kit-wav input:checked');return e?e.parentNode.querySelector('b').innerText:''})()") as? String ?? "" }
    func save() { press("#kit-save"); spin(30) { text("#kit-msg").hasPrefix("Saved") || js("document.getElementById('kit-msg').className.indexOf('bad')>0") as? Bool == true } }
    put("\(place)/\(mine).wav", sound)
    put("\(place)/\(mine) cover.jpg", Data("their cover".utf8))
    put("\(place)/\(mine) stems/\(mine) drums.wav", wav(61.5, 7))
    put("\(dir)/\(no)-02 Rest Awhile/\(no)-02 Rest Awhile.wav", wav(70, 9))
    put("\(dir)/\(no) Rest Awhile.mp3", Data("mp3".utf8))
    check("kit: it asks for the archive once", text("#kit-archive").contains("Where is your Songwriting Archive?") && !shows("#kit-save"), text("#kit-archive"))
    shot("1 choose the archive")
    press("#kit-archive button")
    spin(15) { shows("#kit-save") }
    check("kit: then finds the version's folder and offers the WAV in it, never a stem", shows("#kit-save") && picked() == "\(mine).wav" && !text("#kit-wav").contains("drums"), text("#kit-wav"))
    check("kit: says how it compares with the MP3, and that nothing is missing", text("#kit-wav").contains("as long as this version's MP3") && shows("#kit-ok") && text(".kit-need").isEmpty, text("#kit-check"))
    shot("2 ready to save")
    save()
    check("kit: the cover and the answers join the WAV in the version's folder", inside(out) == ["\(mine) DistroKid cover.jpg", "\(mine) DistroKid.txt", "\(mine) cover.jpg", "\(mine) stems", "\(mine).wav"], "\(inside(out)) \(text("#kit-msg"))")
    let art = (try? Data(contentsOf: out.appendingPathComponent("\(mine) DistroKid cover.jpg"))).flatMap { NSBitmapImageRep(data: $0) }
    check("kit: the cover is a 3000 x 3000 picture", art?.pixelsWide == 3000 && art?.pixelsHigh == 3000, "\(art?.pixelsWide ?? 0)")
    check("kit: the answers are in the text file", ((try? String(contentsOf: out.appendingPathComponent("\(mine) DistroKid.txt"), encoding: .utf8)) ?? "").contains("Song title: Rest Awhile\n"))
    check("kit: what was there is as it was", (try? Data(contentsOf: out.appendingPathComponent("\(mine).wav"))) == sound && (try? Data(contentsOf: out.appendingPathComponent("\(mine) cover.jpg"))) == Data("their cover".utf8) && inside(song).count == 3, "\(inside(song))")
    shown = []
    if shows("#kit-show") { press("#kit-show"); spin(4) { !shown.isEmpty } }
    check("kit: Show in Finder picks the WAV and the cover", shown == ["\(mine).wav", "\(mine) DistroKid cover.jpg"], "\(shown)")
    shot("3 saved")
    press(".kit-copy"); spin(2) { text(".kit-copy").lowercased() == "copied" }
    check("kit: Copy puts the answer on the clipboard", NSPasteboard.general.string(forType: .string) == "The Lanterns", NSPasteboard.general.string(forType: .string) ?? "nothing")
    shot("4 the answers", at: "kit-answers")
    go("kit/ready"); spin(15) { shows("#kit-show") }
    check("kit: opened again, it knows what it saved", shows("#kit-show") && picked() == "\(mine).wav", text("#kit-wav"))

    // the version's folder has no WAV: one lies loose in the song's folder, with no version in its name
    try? fm.removeItem(at: out.appendingPathComponent("\(mine).wav"))
    put("\(dir)/Rest Awhile mix.wav", sound)
    go("kit/ready"); spin(15) { text("#kit-wav").contains("Which WAV") }
    check("kit: with no WAV in the version's folder, you pick one from the song's", picked().isEmpty && text("#kit-wav").contains("Rest Awhile mix.wav") && !shows("#kit-save"), text("#kit-wav"))
    press("#kit-wav input"); spin(5) { shows("#kit-save") }
    save()
    let made = (try? Data(contentsOf: out.appendingPathComponent("\(mine).wav"))) ?? Data()
    check("kit: a copy goes in the version's folder, the same sound with the version's details after it", made.count > sound.count && made.dropFirst(12).prefix(sound.count - 12) == sound.dropFirst(12) && made.suffix(400).range(of: Data("The Lanterns".utf8)) != nil, "\(made.count) \(sound.count) \(text("#kit-msg"))")
    check("kit: and the one you picked is as it was", (try? Data(contentsOf: song.appendingPathComponent("Rest Awhile mix.wav"))) == sound)

    go("kit/missing")
    let two = String(format: "%04d", js("JSON.parse(document.getElementById('kit-cfg').textContent).number") as? Int ?? 0)
    put("\(two) Slow River Home [2025]/\(two) Slow River Home.wav", wav(61.5, 5))
    put("\(two) Slow River Home [2025]/Take 3.wav", wav(58, 6))
    go("kit/missing"); spin(15) { text("#kit-wav").contains("Which WAV") }
    check("kit: when no name says which WAV it is, you pick", text("#kit-wav").contains("Which WAV is this version?") && js("!document.querySelector('#kit-wav input:checked')") as? Bool == true && text(".kit-need").contains("Pick the WAV of this version below."), text("#kit-wav"))
    check("kit: what is missing is listed, and it says it is not ready", text(".kit-need").contains("There is no cover art.") && !shows("#kit-ok") && !shows("#kit-save"), text("#kit-check"))
    shot("5 something is missing")
    press("#kit-wav input")
    check("kit: picking one settles it", !text(".kit-need").contains("WAV"), text(".kit-need"))
    for (page, name) in [("choose", "6 which version"), ("works", "7 the Works list"), ("guide", "8 the publishing guide")] { go("kit/" + page); shot(name) }
}
extension Array where Element == UInt8 {
    func cycled(_ n: Int) -> [UInt8] { var o = [UInt8](); o.reserveCapacity(n + count); while o.count < n { o.append(contentsOf: self) }; o.removeLast(o.count - n); return o }
}

func tests() {
    spin(20) { delegate.webView?.url != nil && !delegate.webView.isLoading }
    spin(1)
    check("the site opens", js("document.title") as? String == "Home", "\(dialogs) \(String(describing: delegate.webView.url))")

    // what this web view offers, printed for the record
    for f in ["'serviceWorker' in navigator", "'PushManager' in window", "'Notification' in window", "'caches' in window", "!!navigator.share", "!!navigator.canShare",
              "!!navigator.sendBeacon", "'mediaSession' in navigator", "'wakeLock' in navigator", "!!(navigator.clipboard&&navigator.clipboard.writeText)", "isSecureContext", "!!document.documentElement.requestFullscreen",
              "'showSaveFilePicker' in window", "!!window.OffscreenCanvas", "!!navigator.storage"] { fact(f, js(f)) }
    fact("a service worker registers", jsAsync("if(!('serviceWorker' in navigator))return 'none';var r=await navigator.serviceWorker.register('/songpress/sw.js');return 'yes '+r.scope"))
    fact("writeText", jsAsync("await navigator.clipboard.writeText('x');return 'yes'"))

    // ---------- files the site sends to be saved ----------
    for (ct, name) in [("text/csv", "a.csv"), ("application/sql", "b.sql"), ("application/zip", "c.zip"), ("application/gzip", "d.gz"), ("text/plain", "notes.md"), ("application/json", "e.json")] {
        saves = []
        later("location.href='/songpress/file?ct=\(ct)&name=\(name)'")
        spin(4) { !saves.isEmpty }
        var there = false
        spin(3) { there = there || saved(name); return there }
        check("a file sent as \(ct) is saved, not shown", saves == [name] && there, "save windows: \(saves), page: \(delegate.webView.url?.path ?? "")")
        if !isAt("") { go("") }
    }

    // ---------- links that open a new tab ----------
    go("")
    let stamp = js("window.stamp") as? Double
    clickOn("tab"); spin(6) { views().contains { $0.url?.path.hasSuffix("/export") == true && !$0.isLoading } }
    spin(0.5)
    check("a new-tab link leaves the page you were on alone", js("window.stamp", delegate.webView) as? Double == stamp && stamp != nil, "main page is \(delegate.webView.url?.path ?? "")")
    let tab = views().first { $0 !== delegate.webView && $0.url?.path.hasSuffix("/export") == true }
    check("a new-tab link opens beside it", tab != nil, "\(views().map { $0.url?.path ?? "" })")
    check("the new tab can use the app (print, recorder)", tab.flatMap { js("!!(window.SongPressNative&&SongPressNative.print&&window.__spNativePrint)", $0) as? Bool } == true)
    if let t = tab { t.window?.performClose(nil); spin(4) { views().count == 1 } }
    check("closing the new tab goes back to the page you were on", tab != nil && views().count == 1 && js("window.stamp") as? Double == stamp)
    if !isAt("") { go("") }
    saves = []
    clickOn("tabfile"); spin(4) { !saves.isEmpty }
    var got = false
    spin(4) { got = got || saved("tab-notes.md"); return got }
    check("a file behind a new-tab link is saved and leaves no empty tab", saves == ["tab-notes.md"] && got && views().count == 1, "save windows: \(saves), saved: \(got), views: \(views().map { $0.url?.path ?? "blank" })")
    go("")
    clickOn("same", flags: .command); spin(3) { views().count == 2 }
    check("Command-click opens the link beside the page", views().count == 2 && isAt(""), "main page is \(delegate.webView.url?.path ?? "")")
    views().filter { $0 !== delegate.webView }.forEach { $0.window?.performClose(nil) }
    spin(4) { views().count == 1 }

    // ---------- keyboard and menus ----------
    go("")
    click(x: 50, y: 50); spin(0.3)
    let spell = menuItem("Check Spelling While Typing")
    check("spelling is checked while typing", spell != nil && { _ = (delegate.webView as NSUserInterfaceValidations).validateUserInterfaceItem(spell!); return spell!.state == .on }())
    if spell == nil {
        let probe = NSMenuItem(title: "", action: Selector(("toggleContinuousSpellChecking:")), keyEquivalent: "")
        _ = (delegate.webView as NSUserInterfaceValidations).validateUserInterfaceItem(probe)
        fact("spelling underlines on without the menu", probe.state == .on)
    }
    for (t, k) in [("Find…", "f"), ("Find Next", "g"), ("Paste and Match Style", "v"), ("Print…", "p"), ("Close", "w")] {
        check("menu: \(t) with \(k)", menuItem(t)?.keyEquivalent.lowercased() == k)
    }
    choose("Find…"); spin(0.5)
    if let f = all(delegate.webView.window?.contentView, NSSearchField.self).first {
        f.stringValue = "needle"
        choose("Find Next"); spin(1.5)
        check("Find goes to the words on the page", (js("window.scrollY") as? Double ?? 0) > 500 && js("String(getSelection())") as? String == "needle", "scroll \(js("window.scrollY") ?? "")")
    } else { check("Find goes to the words on the page", false, "no find box") }
    choose("Zoom In"); spin(0.3)
    check("the zoom is kept for next time", UserDefaults.standard.double(forKey: "pageZoom") > 1.05 && delegate.webView.pageZoom > 1.05)
    choose("Actual Size")

    // ---------- pages swapped without a reload (while a song plays) ----------
    go("")
    js("history.pushState({},'','/songpress/swapped');document.title='Swapped'"); spin(1)
    check("a page changed in place names the window", delegate.window.title == "Swapped", delegate.window.title)
    check("a page changed in place is the one opened next time", UserDefaults.standard.string(forKey: "lastURL")?.hasSuffix("/swapped") == true, UserDefaults.standard.string(forKey: "lastURL") ?? "")

    backupTests()
    archiveTests()
    kitTests()

    // ---------- unsaved work ----------
    go("dirty")
    click(x: 50, y: 50); spin(0.3)
    dialogs = []; press = "Stay"
    later("window.tag='link';location.href='/songpress/other'"); spin(3) { isAt("other") }
    check("leaving a page with unsaved work asks first", dialogs.count == 1 && isAt("dirty"), "questions \(dialogs), page \(delegate.webView.url?.path ?? "")")
    if !isAt("dirty") { go("dirty"); click(x: 50, y: 50); spin(0.3) }
    dialogs = []; js("window.keep=1"); choose("Reload"); spin(3)
    check("reloading a page with unsaved work asks first", dialogs.count == 1 && js("window.keep") as? Int == 1, "questions \(dialogs)")
    dialogs = []; press = "Leave"
    later("location.href='/songpress/other'"); spin(4) { isAt("other") }
    check("choosing to leave leaves", dialogs.count == 1 && isAt("other"), "questions \(dialogs)")
    go("dirty"); js("dirty=false;tag='quiet'"); dialogs = []; go("other")
    check("a page with nothing unsaved leaves without asking", dialogs.isEmpty, "\(dialogs)")

    go("dirty"); click(x: 50, y: 50)
    print(failures == 0 ? "part one passed" : "part one: \(failures) failed")
    // an app that doesn't ask ends right here, so test-mac.sh looks for the lines below
    dialogs = []; press = "Stay"
    choose("Close"); spin(2)
    check("closing the window with unsaved work asks first", dialogs.count == 1 && delegate.window.isVisible, "questions \(dialogs)")
    dialogs = []
    RunLoop.main.perform { NSApp.terminate(nil) }; spin(2)
    check("quitting with unsaved work asks first", dialogs.count == 1 && delegate.window.isVisible, "questions \(dialogs)")
    js("window.tag='saved-on-quit'"); dialogs = []; press = "Leave"
    print(failures == 0 ? "all passed" : "\(failures) failed")
    NSApp.terminate(nil) // the site must still get what the page sends as it goes: test-mac.sh checks
    spin(10)
    print("FAIL  the app did not quit"); exit(1)
}
// once the first question (which site) is answered and gone: a test started inside it would keep it open
let start = Timer(timeInterval: 0.5, repeats: true) { t in
    guard !dialogs.isEmpty, NSApp.modalWindow == nil else { return }
    t.invalidate(); tests()
}
DispatchQueue.global().asyncAfter(deadline: .now() + 300) { print("FAIL  took too long"); exit(1) }
RunLoop.main.add(start, forMode: .default)
app.run()
