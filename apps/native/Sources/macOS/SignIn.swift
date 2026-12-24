// SongPress for Mac: saved sites and sign-in.
// - Every site you have signed in to is kept in a list, and the app offers it in a drop-down when it opens.
// - When a sign-in works, the user name and password are kept in this Mac's Keychain (never in the app's settings).
// - The next time the site shows its sign-in form, Touch ID (or your Mac password) unlocks the saved password and the
//   form is filled in and sent. If that sign-in fails, the app does not try again until it is opened next time.
import AppKit
import WebKit
import Security
import LocalAuthentication

enum Keychain {
    private static func base(_ host: String) -> [String: Any] {
        [kSecClass as String: kSecClassInternetPassword, kSecAttrServer as String: host.lowercased(), kSecAttrProtocol as String: kSecAttrProtocolHTTPS]
    }

    static func save(host: String, user: String, password: String) {
        let data = Data(password.utf8)
        SecItemDelete(base(host) as CFDictionary) // one saved sign-in per site: the newest one
        var add = base(host)
        add[kSecAttrAccount as String] = user
        add[kSecValueData as String] = data
        add[kSecAttrLabel as String] = "SongPress (\(host))"
        add[kSecAttrAccessible as String] = kSecAttrAccessibleWhenUnlockedThisDeviceOnly
        SecItemAdd(add as CFDictionary, nil)
    }

    static func load(host: String) -> (user: String, password: String)? {
        var q = base(host)
        q[kSecReturnAttributes as String] = true
        q[kSecReturnData as String] = true
        q[kSecMatchLimit as String] = kSecMatchLimitOne
        var out: CFTypeRef?
        guard SecItemCopyMatching(q as CFDictionary, &out) == errSecSuccess, let d = out as? [String: Any],
              let user = d[kSecAttrAccount as String] as? String, let pw = d[kSecValueData as String] as? Data,
              let password = String(data: pw, encoding: .utf8) else { return nil }
        return (user, password)
    }

    static func has(host: String) -> Bool {
        var q = base(host)
        q[kSecMatchLimit as String] = kSecMatchLimitOne
        return SecItemCopyMatching(q as CFDictionary, nil) == errSecSuccess
    }

    static func delete(host: String) { SecItemDelete(base(host) as CFDictionary) }
}

/// The sites you have signed in to, newest first.
enum SavedSites {
    private static let key = "savedSites"
    static var all: [String] { UserDefaults.standard.stringArray(forKey: key) ?? [] }

    static func add(_ u: URL) {
        guard let host = u.host else { return }
        let s = "\(u.scheme ?? "https")://\(host)\(u.port.map { ":\($0)" } ?? "")"
        var list = all.filter { URL(string: $0)?.host.map { !Bridge.sameSite($0, host) } ?? true }
        list.insert(s, at: 0)
        UserDefaults.standard.set(Array(list.prefix(20)), forKey: key)
    }

    static func remove(_ s: String) {
        UserDefaults.standard.set(all.filter { $0 != s }, forKey: key)
    }
}

/// Watches the site's sign-in form. Runs in its own script world, so the site's own scripts can neither see it nor
/// pretend to be it.
final class SignIn: NSObject, WKScriptMessageHandler {
    static let world = WKContentWorld.world(name: "SongPressSignIn")
    weak var webView: WKWebView?
    var siteHost: () -> String?
    private var pending: (host: String, user: String, password: String)?
    private var tried = Set<String>() // sites already filled in once since the app opened

    init(siteHost: @escaping () -> String?) { self.siteHost = siteHost }

    /// Finds a sign-in form (a password box and a user name box in the same form) and says so; reports what is typed when it is sent.
    static let script = """
    (function () {
      function find() {
        var p = document.querySelector('form input[type=password]');
        if (!p || !p.form) return null;
        var f = p.form, u = f.querySelector('input[name=log], input[name=user_login], input[name=username], input[type=email], input[autocomplete=username], input[type=text]');
        return u ? { f: f, u: u, p: p } : null;
      }
      var x = find();
      if (!x) return;
      var h = window.webkit.messageHandlers.spSignIn;
      x.f.addEventListener('submit', function () { h.postMessage({ op: 'sent', user: x.u.value, password: x.p.value }); }, true);
      h.postMessage({ op: 'form' });
    })();
    """

    func install(on config: WKWebViewConfiguration) {
        let ucc = config.userContentController
        ucc.addUserScript(WKUserScript(source: Self.script, injectionTime: .atDocumentEnd, forMainFrameOnly: true, in: Self.world))
        ucc.add(self, contentWorld: Self.world, name: "spSignIn")
    }

    func userContentController(_ ucc: WKUserContentController, didReceive message: WKScriptMessage) {
        let host = message.frameInfo.securityOrigin.host
        guard message.frameInfo.isMainFrame, Bridge.sameSite(host, siteHost()), let body = message.body as? [String: Any], let op = body["op"] as? String else { return }
        switch op {
        case "sent":
            let user = (body["user"] as? String ?? "").trimmingCharacters(in: .whitespaces)
            let pw = body["password"] as? String ?? ""
            if !user.isEmpty && !pw.isEmpty { pending = (host, user, pw) } // kept only once the sign-in works
        case "form":
            webView = message.webView ?? webView // the page showing the form, which may be in a tab
            fill(host: host)
        default: break
        }
    }

    /// The site's sign-in form is on screen: unlock the saved password with Touch ID and send the form, once.
    private func fill(host: String) {
        guard !tried.contains(host.lowercased()), Keychain.has(host: host) else { return }
        tried.insert(host.lowercased())
        let ctx = LAContext()
        ctx.localizedCancelTitle = "Type it instead"
        var err: NSError?
        guard ctx.canEvaluatePolicy(.deviceOwnerAuthentication, error: &err) else { return }
        ctx.evaluatePolicy(.deviceOwnerAuthentication, localizedReason: "sign in to \(host)") { ok, _ in
            guard ok, let saved = Keychain.load(host: host) else { return }
            DispatchQueue.main.async { self.send(saved.user, saved.password) }
        }
    }

    private func send(_ user: String, _ password: String) {
        guard let wv = webView,
              let args = try? JSONSerialization.data(withJSONObject: [user, password]),
              let json = String(data: args, encoding: .utf8) else { return }
        let js = """
        (function (a) {
          var p = document.querySelector('form input[type=password]'); if (!p || !p.form) return;
          var f = p.form, u = f.querySelector('input[name=log], input[name=user_login], input[name=username], input[type=email], input[autocomplete=username], input[type=text]');
          if (!u) return;
          u.value = a[0]; p.value = a[1];
          var r = f.querySelector('input[name=rememberme]'); if (r) r.checked = true;
          var b = f.querySelector('[type=submit]');
          if (b) b.click(); else if (f.requestSubmit) f.requestSubmit(); else f.submit();
        })(\(json));
        """
        wv.evaluateJavaScript(js, in: nil, in: Self.world, completionHandler: nil)
    }

    /// After each page of the site: once you are signed in (WordPress's sign-in cookie is there), the site goes in the
    /// list, and a password just typed goes in the Keychain.
    func pageLoaded(_ url: URL) {
        guard let wv = webView, let host = url.host else { return }
        if url.path.contains("wp-login.php") { return } // still on the sign-in page: it did not work (yet)
        wv.configuration.websiteDataStore.httpCookieStore.getAllCookies { cookies in
            let signedIn = cookies.contains { $0.name.hasPrefix("wordpress_logged_in") && Bridge.sameSite($0.domain.trimmingCharacters(in: CharacterSet(charactersIn: ".")), host) }
            guard signedIn else { return }
            SavedSites.add(url)
            if let p = self.pending, Bridge.sameSite(p.host, host) {
                Keychain.save(host: host, user: p.user, password: p.password)
                self.tried.insert(host.lowercased())
            }
            self.pending = nil
        }
    }
}
