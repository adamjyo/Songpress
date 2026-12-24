// SongPress for Mac: leaving a page. Pages with unsaved work (a take still uploading, notes, art, imports) ask before they
// are left, as in a browser, whichever way you leave: a link, Reload, Back, closing the tab or window, or quitting. A page
// also gets to send what it saves as it closes (the work editor's last few words) before the app goes away.
import AppKit
import WebKit

enum Leaving {
    /// Puts the page's own "leave this page?" question to its scripts, for the ways of leaving WebKit doesn't see (close, quit).
    static let question = """
    (function () {
      var e = document.createEvent('BeforeUnloadEvent');
      e.initEvent('beforeunload', false, true);
      window.dispatchEvent(e);
      return !!(e.defaultPrevented || e.returnValue);
    })()
    """

    /// Tells the page it is closing, and waits for what it sends then. A beacon would be cut off when the app quits, so it is
    /// sent as an ordinary request that can be waited for.
    static let goodbye = """
    var waits = [], ask = window.fetch;
    window.fetch = function () { var p = ask.apply(window, arguments); waits.push(p.catch(function () {})); return p; };
    navigator.sendBeacon = function (u, d) { waits.push(ask.call(window, u, { method: 'POST', body: d, credentials: 'same-origin' }).catch(function () {})); return true; };
    try { window.dispatchEvent(new Event('pagehide')); } catch (e) {}
    window.fetch = ask;
    navigator.sendBeacon = function () { return true; }; // already sent: not a second time as the page really goes
    await Promise.all(waits);
    """

    static func ask() -> Bool {
        let a = NSAlert()
        a.messageText = "Leave this page?"
        a.informativeText = "Changes you made may not be saved."
        a.addButton(withTitle: "Leave")
        a.addButton(withTitle: "Stay")
        return a.runModal() == .alertFirstButtonReturn
    }

    /// Calls done once: when the work calls back, or after the wait (a page that hangs must not keep the app open).
    private static func once(within seconds: Double, _ work: (@escaping (Any?) -> Void) -> Void, done: @escaping (Any?) -> Void) {
        var over = false
        let finish: (Any?) -> Void = { v in if !over { over = true; done(v) } }
        let t = Timer(timeInterval: seconds, repeats: false) { _ in finish(nil) }
        RunLoop.main.add(t, forMode: .common)
        work { v in t.invalidate(); finish(v) }
    }

    /// May every one of these pages be left? Asks for each that has unsaved work, then lets them all send what they save.
    static func leave(_ windows: [PageWindow], done: @escaping (Bool) -> Void) {
        let open = windows.filter { !$0.leaving && $0.page.url != nil }
        func next(_ i: Int) {
            guard i < open.count else { bye(0); return }
            let w = open[i]
            once(within: 3, { back in w.page.evaluateJavaScript(question) { v, _ in back(v) } }) { v in
                if (v as? Bool) == true {
                    w.makeKeyAndOrderFront(nil)
                    if !ask() { done(false); return }
                }
                next(i + 1)
            }
        }
        func bye(_ i: Int) {
            guard i < open.count else { done(true); return }
            let w = open[i]
            w.leaving = true
            once(within: 5, { back in w.page.callAsyncJavaScript(goodbye, arguments: [:], in: nil, in: .page) { _ in back(true) } }) { _ in bye(i + 1) }
        }
        next(0)
    }
}
