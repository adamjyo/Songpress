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
    spin(10) { delegate.webView.url?.path.hasSuffix(path.isEmpty ? "/songpress/" : path) == true && !delegate.webView.isLoading }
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
        if delegate.webView.url?.path.hasSuffix("/songpress/") != true { go("") }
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
    if delegate.webView.url?.path.hasSuffix("/songpress/") != true { go("") }
    saves = []
    clickOn("tabfile"); spin(4) { !saves.isEmpty }
    var got = false
    spin(4) { got = got || saved("tab-notes.md"); return got }
    check("a file behind a new-tab link is saved and leaves no empty tab", saves == ["tab-notes.md"] && got && views().count == 1, "save windows: \(saves), saved: \(got), views: \(views().map { $0.url?.path ?? "blank" })")
    go("")
    clickOn("same", flags: .command); spin(3) { views().count == 2 }
    check("Command-click opens the link beside the page", views().count == 2 && delegate.webView.url?.path.hasSuffix("/songpress/") == true, "main page is \(delegate.webView.url?.path ?? "")")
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

    // ---------- unsaved work ----------
    go("dirty")
    click(x: 50, y: 50); spin(0.3)
    dialogs = []; press = "Stay"
    later("window.tag='link';location.href='/songpress/other'"); spin(3) { delegate.webView.url?.path.hasSuffix("/other") == true }
    check("leaving a page with unsaved work asks first", dialogs.count == 1 && delegate.webView.url?.path.hasSuffix("/dirty") == true, "questions \(dialogs), page \(delegate.webView.url?.path ?? "")")
    if delegate.webView.url?.path.hasSuffix("/dirty") != true { go("dirty"); click(x: 50, y: 50); spin(0.3) }
    dialogs = []; js("window.keep=1"); choose("Reload"); spin(3)
    check("reloading a page with unsaved work asks first", dialogs.count == 1 && js("window.keep") as? Int == 1, "questions \(dialogs)")
    dialogs = []; press = "Leave"
    later("location.href='/songpress/other'"); spin(4) { delegate.webView.url?.path.hasSuffix("/other") == true }
    check("choosing to leave leaves", dialogs.count == 1 && delegate.webView.url?.path.hasSuffix("/other") == true, "questions \(dialogs)")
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
DispatchQueue.global().asyncAfter(deadline: .now() + 120) { print("FAIL  took too long"); exit(1) }
RunLoop.main.add(start, forMode: .default)
app.run()
