// SongPress app: window.print(). WKWebView on the Mac ignores window.print() unless the app prints the page itself, so
// the bridge script (Bridge.printScript) replaces it with a request to the app, and this shows the Print window, where
// PDF > Save as PDF is. A page prints itself. A frame inside a page (the work editor's chord sheet) sends a copy of its
// own page, which is printed from a hidden view with scripts turned off, so only that sheet is printed.
import AppKit
import WebKit

final class Printer: NSObject, WKNavigationDelegate {
    private var busy = false
    private var copyView: WKWebView?
    private var holder: NSWindow?
    private weak var target: NSWindow?
    private var finished: ((String?) -> Void)?

    /// The page's own @page margins (.5 in top and bottom, .6 in at the sides); the paper is the one chosen in the Print window.
    static func info() -> NSPrintInfo {
        let i = (NSPrintInfo.shared.copy() as? NSPrintInfo) ?? NSPrintInfo()
        i.horizontalPagination = .automatic
        i.verticalPagination = .automatic
        i.isHorizontallyCentered = false
        i.isVerticallyCentered = false
        i.topMargin = 36
        i.bottomMargin = 36
        i.leftMargin = 43.2
        i.rightMargin = 43.2
        return i
    }

    /// Prints the page on screen.
    func printPage(_ wv: WKWebView, in window: NSWindow, done: @escaping (String?) -> Void) {
        guard !busy else { done("The Print window is already open."); return }
        busy = true
        finished = done
        run(wv, window)
    }

    /// Prints a copy of a frame's page (its HTML as it stands, with its address so pictures and styles load).
    func printCopy(html: String, base: URL?, in window: NSWindow, done: @escaping (String?) -> Void) {
        guard !busy else { done("The Print window is already open."); return }
        busy = true
        finished = done
        target = window
        let cfg = WKWebViewConfiguration()
        cfg.websiteDataStore = .default() // signed in as on screen, so the logo and styles load
        cfg.defaultWebpagePreferences.allowsContentJavaScript = false // the copy is printed as it is, its scripts do not run again
        let size = NSRect(x: 0, y: 0, width: 816, height: 1056) // a letter page at 96 px to the inch
        let wv = WKWebView(frame: size, configuration: cfg)
        wv.navigationDelegate = self
        // WebKit only draws a view that is in a window: a borderless one far off the screen, never shown
        let w = NSWindow(contentRect: size.offsetBy(dx: -30000, dy: -30000), styleMask: [.borderless], backing: .buffered, defer: false)
        w.isReleasedWhenClosed = false
        w.contentView = wv
        holder = w
        copyView = wv
        wv.loadHTMLString(html, baseURL: base)
    }

    func webView(_ wv: WKWebView, didFinish nav: WKNavigation!) {
        guard wv === copyView, let w = target else { return }
        DispatchQueue.main.asyncAfter(deadline: .now() + 0.3) { self.run(wv, w) } // a moment for the layout to settle
    }

    func webView(_ wv: WKWebView, didFail nav: WKNavigation!, withError error: Error) { end(error.localizedDescription) }
    func webView(_ wv: WKWebView, didFailProvisionalNavigation nav: WKNavigation!, withError error: Error) { end(error.localizedDescription) }

    private func run(_ wv: WKWebView, _ window: NSWindow) {
        let op = wv.printOperation(with: Self.info())
        op.showsPrintPanel = true
        op.showsProgressPanel = true
        op.view?.frame = wv.bounds // without a frame WebKit prints empty pages
        op.runModal(for: window, delegate: self, didRun: #selector(printOperationDidRun(_:success:contextInfo:)), contextInfo: nil)
    }

    @objc private func printOperationDidRun(_ op: NSPrintOperation, success: Bool, contextInfo: UnsafeMutableRawPointer?) { end(nil) }

    private func end(_ error: String?) {
        copyView?.navigationDelegate = nil
        copyView = nil
        holder?.close()
        holder = nil
        busy = false
        let f = finished
        finished = nil
        f?(error)
    }
}
