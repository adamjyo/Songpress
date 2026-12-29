import AppKit
import WebKit

class AppDelegate: NSObject, NSApplicationDelegate, NSWindowDelegate, WKNavigationDelegate, WKUIDelegate, WKDownloadDelegate {
    var window: PageWindow! // the app's own window; pages opened beside it are in tabs
    var tabs: [PageWindow] = []
    var webView: WKWebView! { window?.page }
    var bridge: Bridge!
    let pages = PageStore()
    let updater = Updater()
    let printer = Printer()
    var signIn: SignIn!
    var backups: Backups!
    let archive = SongArchive()
    let siteKey = "siteURL", lastKey = "lastURL", zoomKey = "pageZoom"

    /// The page the menus act on: the one in front.
    var front: PageWindow! { (NSApp.keyWindow as? PageWindow) ?? (NSApp.mainWindow as? PageWindow) ?? window }
    func pageWindow(_ wv: WKWebView) -> PageWindow? { ([window] + tabs).first { $0?.page === wv } ?? nil }

    var siteURL: URL? {
        get { UserDefaults.standard.string(forKey: siteKey).flatMap(URL.init(string:)) }
        set { UserDefaults.standard.set(newValue?.absoluteString, forKey: siteKey) }
    }

    func applicationDidFinishLaunching(_ n: Notification) {
        // red underlines under misspelled words while typing, as in Safari; Edit > Check Spelling While Typing turns them off
        UserDefaults.standard.register(defaults: ["WebContinuousSpellCheckingEnabled": true])
        buildMenu()
        bridge = Bridge(siteHost: { [weak self] in self?.siteURL?.host })
        updater.isBusy = { [weak self] in self?.bridge.recorder.isRecording ?? false }
        updater.start()
        let config = WKWebViewConfiguration()
        config.websiteDataStore = .default()
        config.mediaTypesRequiringUserActionForPlayback = []
        config.applicationNameForUserAgent = "SongPressApp/\(Bridge.appVersion) Safari/605.1.15"
        config.preferences.javaScriptCanOpenWindowsAutomatically = true
        Bridge.install(on: config, bridge: bridge)
        signIn = SignIn(siteHost: { [weak self] in self?.siteURL?.host })
        signIn.install(on: config)

        window = makePage(config)
        bridge.webView = webView
        bridge.onPrint = { [weak self] args, page, mainFrame, done in
            guard let self = self, let page = page, let window = page.window else { done("SongPress is closing."); return }
            if mainFrame {
                self.printer.printPage(page, in: window, done: done)
            } else {
                let html = args["html"] as? String ?? ""
                guard !html.isEmpty else { done("There is nothing to print."); return }
                self.printer.printCopy(html: html, base: (args["base"] as? String).flatMap(URL.init(string:)), in: window, done: done)
            }
        }
        signIn.webView = webView
        backups = Backups(siteURL: { [weak self] in self?.siteURL }, page: { [weak self] in self?.webView })
        bridge.onBackups = { [weak self] args, done in self?.backups.request(args, done: done) }
        bridge.onArchive = { [weak self] args, page, done in self?.archive.request(args, over: page?.window ?? self?.window, done: done) }

        window.setFrameAutosaveName("SongPressMain")
        if !window.setFrameUsingName("SongPressMain") { window.center() }
        window.makeKeyAndOrderFront(nil)
        NSApp.activate(ignoringOtherApps: true)

        // Every time the app opens it asks which site, with the sites you have signed in to in a drop-down.
        // Opened by a "Connect the Mac app" link: that site is already filled in.
        DispatchQueue.main.async { self.askForSite(first: true, prefill: self.pendingLink) ; self.pendingLink = nil }
    }

    // MARK: pages and tabs

    func makePage(_ config: WKWebViewConfiguration) -> PageWindow {
        let wv = WKWebView(frame: .zero, configuration: config)
        wv.navigationDelegate = self
        wv.uiDelegate = self
        wv.allowsBackForwardNavigationGestures = true
        wv.allowsMagnification = true
        if #available(macOS 13.3, *) { wv.isInspectable = true } // Safari > Develop can inspect the page
        let zoom = UserDefaults.standard.double(forKey: zoomKey)
        if zoom > 0 { wv.pageZoom = zoom }
        let w = PageWindow(page: wv) { [weak self] w in self?.pageMoved(w) }
        w.delegate = self
        return w
    }

    /// A tab beside the page that asked for it.
    func openTab(_ config: WKWebViewConfiguration, beside wv: WKWebView, inFront: Bool = true) -> WKWebView {
        let w = makePage(config)
        tabs.append(w)
        let host = wv.window ?? window!
        host.addTabbedWindow(w, ordered: .above)
        if inFront { w.makeKeyAndOrderFront(nil) }
        return w.page
    }

    /// The address or title changed, by loading or in place.
    func pageMoved(_ w: PageWindow) {
        let t = w.page.title?.isEmpty == false ? w.page.title! : "SongPress"
        w.title = w.offlineURL != nil && w.page.url == w.offlineURL ? t + " (offline)" : t
        if w === window, isSite(w.page.url), let u = w.page.url { UserDefaults.standard.set(u.absoluteString, forKey: lastKey) }
    }

    func windowShouldClose(_ s: NSWindow) -> Bool {
        guard let w = s as? PageWindow, !w.leaving, w.page.url != nil else { return true }
        Leaving.leave([w]) { ok in if ok { w.close() } }
        return false
    }

    func windowWillClose(_ n: Notification) {
        guard let w = n.object as? PageWindow else { return }
        if bridge.webView === w.page { bridge.recorder.close() }
        if w === window { // another tab takes over as the app's own window
            guard let next = tabs.first else { return }
            tabs.removeFirst()
            window = next
            signIn.webView = next.page
        } else {
            tabs.removeAll { $0 === w }
        }
        if bridge.webView === w.page { bridge.webView = webView }
    }

    func webViewDidClose(_ wv: WKWebView) { if let w = pageWindow(wv), w !== window { w.leaving = true; w.close() } }

    func applicationShouldTerminate(_ s: NSApplication) -> NSApplication.TerminateReply {
        let open = ([window] + tabs).compactMap { $0 }.filter { !$0.leaving && $0.page.url != nil }
        if open.isEmpty { return .terminateNow }
        Leaving.leave(open) { ok in
            if !ok { open.forEach { $0.leaving = false } }
            NSApp.reply(toApplicationShouldTerminate: ok)
        }
        return .terminateLater
    }

    /// WebKit asks this before leaving a page that has unsaved work (links, Reload, Back). Without it, it leaves without a word.
    /// It is WebKit's own name for the question; there is no public one on the Mac.
    @objc(_webView:runBeforeUnloadConfirmPanelWithMessage:initiatedByFrame:completionHandler:)
    func beforeLeaving(_ wv: WKWebView, message: String, frame: WKFrameInfo, completionHandler: @escaping (Bool) -> Void) {
        completionHandler(pageWindow(wv)?.leaving == true || Leaving.ask())
    }

    /// songpress://connect?site=https://example.com/songpress/ from a site's Profile page. The address is only filled in:
    /// you still press Open, so a link on some other page can't move the app to a site you didn't pick.
    var pendingLink: String?
    weak var siteField: NSComboBox?

    func application(_ app: NSApplication, open urls: [URL]) {
        guard let link = urls.first(where: { $0.scheme == "songpress" }),
              let site = URLComponents(url: link, resolvingAgainstBaseURL: false)?.queryItems?.first(where: { $0.name == "site" })?.value,
              let u = URL(string: site), let scheme = u.scheme?.lowercased(), scheme == "https" || scheme == "http", u.host != nil else { return }
        NSApp.activate(ignoringOtherApps: true)
        if webView == nil { pendingLink = u.absoluteString; return } // still starting: the first question picks it up
        if let f = siteField, NSApp.modalWindow != nil { f.stringValue = u.absoluteString; return } // the question is already open
        askForSite(first: false, prefill: u.absoluteString)
    }

    /// Open a site: the page you were last on when it is the same site, otherwise its front page.
    func open(_ typed: URL) {
        // Just the site's name (yoursite.com): SongPress is at /songpress there. A full address is used as typed.
        var u = typed
        if u.path.isEmpty || u.path == "/", var c = URLComponents(url: u, resolvingAgainstBaseURL: false) {
            c.path = "/songpress/"
            u = c.url ?? u
        }
        if !Bridge.sameSite(u.host, siteURL?.host) { pages.clear(); backups.siteChanged(); UserDefaults.standard.removeObject(forKey: lastKey) }
        siteURL = u
        if let last = UserDefaults.standard.string(forKey: lastKey).flatMap(URL.init(string:)), isSite(last) {
            webView.load(URLRequest(url: last))
        } else {
            webView.load(URLRequest(url: u))
        }
    }

    func applicationShouldTerminateAfterLastWindowClosed(_ s: NSApplication) -> Bool { true }
    func applicationWillTerminate(_ n: Notification) { bridge.recorder.close(); Recorder.discardAll() }

    // MARK: the site

    @objc func changeSite(_ s: Any?) { askForSite(first: false) }
    @objc func checkUpdates(_ s: Any?) { updater.check(manual: true) }

    @objc func copyBackups(_ s: Any?) {
        backups.copy { said, err in
            let a = NSAlert()
            a.messageText = said != nil ? "Backups copied" : "The backups were not copied"
            a.informativeText = said.map { [$0.text, $0.line].filter { !$0.isEmpty }.joined(separator: "\n") } ?? err?.localizedDescription ?? ""
            a.runModal()
        }
    }
    @objc func showBackups(_ s: Any?) {
        guard let err = backups.show() else { return }
        let a = NSAlert(); a.messageText = "Nothing to show"; a.informativeText = err; a.runModal()
    }

    func askForSite(first: Bool, prefill: String? = nil) {
        let saved = SavedSites.all
        let a = NSAlert()
        a.messageText = "Your SongPress site"
        a.informativeText = saved.isEmpty
            ? "Type the address of the WordPress site that runs SongPress, for example yoursite.com (SongPress opens at /songpress). You sign in there as usual, and the app offers to keep the password for Touch ID."
            : "Pick a site you have used, or type another address."
        let f = NSComboBox(frame: NSRect(x: 0, y: 0, width: 380, height: 26))
        f.placeholderString = "https://"
        f.completes = true
        f.numberOfVisibleItems = 10
        f.addItems(withObjectValues: saved)
        f.stringValue = siteURL?.absoluteString ?? saved.first ?? ""
        if let cur = siteURL.flatMap({ u in saved.first { Bridge.sameSite(URL(string: $0)?.host, u.host) } }) { f.stringValue = cur }
        if let p = prefill { f.stringValue = p; a.informativeText = "Open this site? You sign in there as usual, and the app offers to keep the password for Touch ID." }
        siteField = f
        a.accessoryView = f
        a.addButton(withTitle: "Open")
        a.addButton(withTitle: first ? "Quit" : "Cancel")
        if !saved.isEmpty { a.addButton(withTitle: "Forget This Site") }
        a.window.initialFirstResponder = f
        let r = a.runModal()
        var text = f.stringValue.trimmingCharacters(in: .whitespacesAndNewlines)
        if r == .alertThirdButtonReturn { // out of the list, and its saved password out of the Keychain
            if let host = URL(string: text.lowercased().hasPrefix("http") ? text : "https://" + text)?.host { Keychain.delete(host: host) }
            SavedSites.remove(text)
            askForSite(first: first); return
        }
        siteField = nil
        guard r == .alertFirstButtonReturn else { if first { NSApp.terminate(nil) }; return }
        if !text.lowercased().hasPrefix("http") { text = "https://" + text }
        guard let u = URL(string: text), u.host != nil else { askForSite(first: first); return }
        open(u)
    }

    @objc func forgetPassword(_ s: Any?) {
        guard let host = siteURL?.host else { return }
        Keychain.delete(host: host)
        let a = NSAlert(); a.messageText = "Saved password removed"; a.informativeText = "The next time you sign in to \(host), the app will save the new password."; a.runModal()
    }

    /// The site's own pages: the same host, with or without "www." (a site typed as example.com that sends you to
    /// www.example.com is still your site).
    func isSite(_ u: URL?) -> Bool { Bridge.sameSite(u?.host, siteURL?.host) }

    // MARK: navigation

    func webView(_ wv: WKWebView, decidePolicyFor action: WKNavigationAction, decisionHandler: @escaping (WKNavigationActionPolicy) -> Void) {
        if action.shouldPerformDownload { decisionHandler(.download); return }
        guard let u = action.request.url else { decisionHandler(.allow); return }
        let scheme = u.scheme?.lowercased() ?? ""
        if ["mailto", "tel", "sms"].contains(scheme) { NSWorkspace.shared.open(u); decisionHandler(.cancel); return }
        // other sites open in your browser; the site's own pages (and its sign-in) stay here
        if action.targetFrame?.isMainFrame ?? true, action.navigationType == .linkActivated, !isSite(u), scheme.hasPrefix("http") {
            NSWorkspace.shared.open(u); decisionHandler(.cancel); return
        }
        // Command-click: beside this page, which stays in front (with Shift, the new one comes to the front)
        if action.navigationType == .linkActivated, action.modifierFlags.contains(.command), action.targetFrame?.isMainFrame ?? true, isSite(u) {
            decisionHandler(.cancel)
            let config = wv.configuration
            openTab(config, beside: wv, inFront: action.modifierFlags.contains(.shift)).load(action.request)
            return
        }
        decisionHandler(.allow)
    }

    func webView(_ wv: WKWebView, decidePolicyFor response: WKNavigationResponse, decisionHandler: @escaping (WKNavigationResponsePolicy) -> Void) {
        // a file the site sends to be saved (an export) is saved even when the app could show it as text
        let how = (response.response as? HTTPURLResponse)?.value(forHTTPHeaderField: "Content-Disposition")?.lowercased() ?? ""
        decisionHandler(response.canShowMIMEType && !how.hasPrefix("attachment") ? .allow : .download)
    }

    func webView(_ wv: WKWebView, didCommit nav: WKNavigation!) {
        if bridge.webView === wv { bridge.pageChanged() } // a page opened beside a recording leaves it alone
    }

    func webView(_ wv: WKWebView, didFinish nav: WKNavigation!) {
        guard let w = pageWindow(wv) else { return }
        if w.offlineURL == nil || wv.url != w.offlineURL {
            w.offlineURL = nil
            if isSite(wv.url) { pages.save(wv) }
            if wv === webView, isSite(wv.url), let u = wv.url { signIn.pageLoaded(u) }
        }
        pageMoved(w)
    }

    func webView(_ wv: WKWebView, didFailProvisionalNavigation nav: WKNavigation!, withError error: Error) {
        // no connection: open the copy kept the last time this page loaded
        let failed = ((error as NSError).userInfo[NSURLErrorFailingURLErrorKey] as? URL) ?? wv.url
        if PageStore.isOffline(error), let u = failed, isSite(u), let data = pages.saved(u) {
            pageWindow(wv)?.offlineURL = u
            wv.load(data, mimeType: "application/x-webarchive", characterEncodingName: "utf-8", baseURL: u)
            return
        }
        showLoadError(error, on: wv)
    }

    func showLoadError(_ error: Error, on wv: WKWebView) {
        let e = error as NSError
        if e.code == NSURLErrorCancelled || e.domain == "WebKitErrorDomain" && e.code == 102 { return }
        let a = NSAlert()
        a.messageText = PageStore.isOffline(error) ? "You are offline" : "The page could not open"
        a.informativeText = PageStore.isOffline(error) ? "This page was not opened in the app before, so there is no copy of it on this Mac. Pages you opened before still open offline." : e.localizedDescription
        a.addButton(withTitle: "Try again")
        a.addButton(withTitle: "Change site…")
        a.addButton(withTitle: "Close")
        switch a.runModal() {
        case .alertFirstButtonReturn: wv.reload()
        case .alertSecondButtonReturn: askForSite(first: false)
        default: break
        }
    }

    func webViewWebContentProcessDidTerminate(_ wv: WKWebView) { if bridge.webView === wv { bridge.recorder.close() }; wv.reload() }

    // MARK: downloads (Bounce, Stems, exports)

    func webView(_ wv: WKWebView, navigationAction: WKNavigationAction, didBecome download: WKDownload) { download.delegate = self; closeIfEmpty(wv) }
    func webView(_ wv: WKWebView, navigationResponse: WKNavigationResponse, didBecome download: WKDownload) { download.delegate = self; closeIfEmpty(wv) }

    /// A new tab that turned out to be a file to save has nothing to show.
    func closeIfEmpty(_ wv: WKWebView) {
        guard let w = pageWindow(wv), w !== window, wv.backForwardList.currentItem == nil else { return }
        w.leaving = true
        w.close()
    }

    /// Every download (a Sessions bounce, a stems zip, an export) asks where it goes and lets you rename it, like a Save window.
    func download(_ download: WKDownload, decideDestinationUsing response: URLResponse, suggestedFilename: String, completionHandler: @escaping (URL?) -> Void) {
        askWhereToSave(suggestedFilename.isEmpty ? "download" : suggestedFilename, over: front) { url in
            // the Save window already asked to replace it
            if let u = url, FileManager.default.fileExists(atPath: u.path) { try? FileManager.default.removeItem(at: u) }
            completionHandler(url)
        }
    }

    func askWhereToSave(_ name: String, over w: NSWindow?, done: @escaping (URL?) -> Void) {
        let panel = NSSavePanel()
        panel.nameFieldStringValue = name
        panel.directoryURL = FileManager.default.urls(for: .downloadsDirectory, in: .userDomainMask).first
        panel.canCreateDirectories = true
        panel.isExtensionHidden = false
        let picked: (NSApplication.ModalResponse) -> Void = { r in done(r == .OK ? panel.url : nil) }
        if let w = w { panel.beginSheetModal(for: w, completionHandler: picked) } else { picked(panel.runModal()) }
    }

    func downloadDidFinish(_ download: WKDownload) { NSSound(named: "Glass")?.play() }

    func download(_ download: WKDownload, didFailWithError error: Error, resumeData: Data?) {
        let a = NSAlert(); a.messageText = "The download failed"; a.informativeText = error.localizedDescription; a.runModal()
    }

    // MARK: page dialogs, file pickers, new windows, camera and microphone

    func webView(_ wv: WKWebView, runJavaScriptAlertPanelWithMessage message: String, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping () -> Void) {
        let a = NSAlert(); a.messageText = message; a.addButton(withTitle: "OK"); a.runModal(); completionHandler()
    }

    func webView(_ wv: WKWebView, runJavaScriptConfirmPanelWithMessage message: String, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping (Bool) -> Void) {
        let a = NSAlert(); a.messageText = message; a.addButton(withTitle: "OK"); a.addButton(withTitle: "Cancel")
        completionHandler(a.runModal() == .alertFirstButtonReturn)
    }

    func webView(_ wv: WKWebView, runJavaScriptTextInputPanelWithPrompt prompt: String, defaultText: String?, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping (String?) -> Void) {
        let a = NSAlert(); a.messageText = prompt
        let f = NSTextField(frame: NSRect(x: 0, y: 0, width: 320, height: 24)); f.stringValue = defaultText ?? ""
        a.accessoryView = f; a.window.initialFirstResponder = f
        a.addButton(withTitle: "OK"); a.addButton(withTitle: "Cancel")
        completionHandler(a.runModal() == .alertFirstButtonReturn ? f.stringValue : nil)
    }

    func webView(_ wv: WKWebView, runOpenPanelWith parameters: WKOpenPanelParameters, initiatedByFrame frame: WKFrameInfo, completionHandler: @escaping ([URL]?) -> Void) {
        let p = NSOpenPanel()
        p.allowsMultipleSelection = parameters.allowsMultipleSelection
        p.canChooseDirectories = parameters.allowsDirectories
        p.canChooseFiles = true
        p.beginSheetModal(for: wv.window ?? window) { r in completionHandler(r == .OK ? p.urls : nil) }
    }

    func webView(_ wv: WKWebView, createWebViewWith config: WKWebViewConfiguration, for action: WKNavigationAction, windowFeatures: WKWindowFeatures) -> WKWebView? {
        // target=_blank and window.open: other sites open in your browser, the site's own pages in a tab beside this one
        if let u = action.request.url, let scheme = u.scheme?.lowercased(), !isSite(u), !["about", "blob", "data"].contains(scheme) {
            if ["http", "https", "mailto", "tel", "sms"].contains(scheme) { NSWorkspace.shared.open(u) }
            return nil
        }
        return openTab(config, beside: wv)
    }

    @available(macOS 12.0, *)
    func webView(_ wv: WKWebView, requestMediaCapturePermissionFor origin: WKSecurityOrigin, initiatedByFrame frame: WKFrameInfo, type: WKMediaCaptureType, decisionHandler: @escaping (WKPermissionDecision) -> Void) {
        decisionHandler(Bridge.sameSite(origin.host, siteURL?.host) ? .grant : .prompt)
    }

    // MARK: menus

    @objc func goHome(_ s: Any?) { if let u = siteURL { front.page.load(URLRequest(url: u)) } }
    @objc func reload(_ s: Any?) { front.page.reload() }
    @objc func goBack(_ s: Any?) { front.page.goBack() }
    @objc func goForward(_ s: Any?) { front.page.goForward() }
    @objc func zoomIn(_ s: Any?) { zoom(front.page.pageZoom + 0.1) }
    @objc func zoomOut(_ s: Any?) { zoom(front.page.pageZoom - 0.1) }
    @objc func zoomReset(_ s: Any?) { zoom(1) }
    func zoom(_ z: CGFloat) { // the same for every page, and kept for next time
        let z = min(3, max(0.5, z))
        ([window] + tabs).forEach { $0?.page.pageZoom = z }
        UserDefaults.standard.set(Double(z), forKey: zoomKey)
    }
    @objc func openInBrowser(_ s: Any?) { if let u = front.page.url { NSWorkspace.shared.open(u) } }
    @objc func printFront(_ s: Any?) { front.page.evaluateJavaScript("window.print()", completionHandler: nil) }
    @objc func findOpen(_ s: Any?) { front.find.open() }
    @objc func findNext(_ s: Any?) { front.find.go() }
    @objc func findPrevious(_ s: Any?) { front.find.go(back: true) }

    func buildMenu() {
        let main = NSMenu()
        func item(_ t: String, _ a: Selector?, _ k: String = "", _ mods: NSEvent.ModifierFlags = [.command], target: AnyObject? = nil) -> NSMenuItem {
            let i = NSMenuItem(title: t, action: a, keyEquivalent: k); i.keyEquivalentModifierMask = mods; if let t = target { i.target = t }; return i
        }
        func sub(_ title: String, _ items: [NSMenuItem]) {
            let top = NSMenuItem(); let m = NSMenu(title: title); items.forEach { m.addItem($0) }; top.submenu = m; main.addItem(top)
        }
        sub("SongPress", [
            item("About SongPress", #selector(NSApplication.orderFrontStandardAboutPanel(_:))),
            item("Check for Updates…", #selector(checkUpdates(_:)), target: self),
            .separator(),
            item("Change Site…", #selector(changeSite(_:)), ",", target: self),
            item("Forget Saved Password", #selector(forgetPassword(_:)), target: self),
            .separator(),
            item("Copy Backups to This Mac Now", #selector(copyBackups(_:)), target: self),
            item("Show Backups in Finder", #selector(showBackups(_:)), target: self),
            .separator(),
            item("Hide SongPress", #selector(NSApplication.hide(_:)), "h"),
            item("Hide Others", #selector(NSApplication.hideOtherApplications(_:)), "h", [.command, .option]),
            item("Show All", #selector(NSApplication.unhideAllApplications(_:))),
            .separator(),
            item("Quit SongPress", #selector(NSApplication.terminate(_:)), "q"),
        ])
        sub("File", [
            item("Print…", #selector(printFront(_:)), "p", target: self),
            .separator(),
            item("Close", #selector(NSWindow.performClose(_:)), "w"),
        ])
        sub("Edit", [
            item("Undo", Selector(("undo:")), "z"),
            item("Redo", Selector(("redo:")), "z", [.command, .shift]),
            .separator(),
            item("Cut", #selector(NSText.cut(_:)), "x"),
            item("Copy", #selector(NSText.copy(_:)), "c"),
            item("Paste", #selector(NSText.paste(_:)), "v"),
            item("Paste and Match Style", Selector(("pasteAsPlainText:")), "v", [.command, .option, .shift]),
            item("Select All", #selector(NSText.selectAll(_:)), "a"),
            .separator(),
            item("Find…", #selector(findOpen(_:)), "f", target: self),
            item("Find Next", #selector(findNext(_:)), "g", target: self),
            item("Find Previous", #selector(findPrevious(_:)), "g", [.command, .shift], target: self),
            .separator(),
            item("Show Spelling and Grammar", Selector(("showGuessPanel:")), ":"),
            item("Check Spelling While Typing", Selector(("toggleContinuousSpellChecking:"))),
        ])
        sub("View", [
            item("Reload", #selector(reload(_:)), "r", target: self),
            .separator(),
            item("Actual Size", #selector(zoomReset(_:)), "0", target: self),
            item("Zoom In", #selector(zoomIn(_:)), "+", target: self),
            item("Zoom Out", #selector(zoomOut(_:)), "-", target: self),
            .separator(),
            item("Enter Full Screen", #selector(NSWindow.toggleFullScreen(_:)), "f", [.command, .control]),
        ])
        sub("Go", [
            item("Home", #selector(goHome(_:)), "H", [.command, .shift], target: self),
            item("Back", #selector(goBack(_:)), "[", target: self),
            item("Forward", #selector(goForward(_:)), "]", target: self),
            .separator(),
            item("Open in Browser", #selector(openInBrowser(_:)), "o", [.command, .shift], target: self),
        ])
        let win = [item("Minimize", #selector(NSWindow.performMiniaturize(_:)), "m"), item("Zoom", #selector(NSWindow.performZoom(_:)))]
        sub("Window", win)
        NSApp.mainMenu = main
        NSApp.windowsMenu = main.items.last?.submenu
    }
}
