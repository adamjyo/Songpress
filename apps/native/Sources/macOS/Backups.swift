// SongPress for Mac: copies of the site's backups, kept on this Mac.
// - Each page a Manager opens tells the app where to ask (the "backups" request in Bridge.swift). The app then fetches
//   every backup it does not have, by itself, about once an hour while it is open and right after the site makes one.
//   The site makes a new one when the newest is about a day old.
// - A copy counts only when its size and SHA-256 match what the site says and gzip can read it to the end.
// - They are kept in "SongPress Backups" in your home folder, one folder per site, readable only by you.
// - A copy is never written over, and never removed because the site removed its own. Kept: the newest 30, the last of
//   each day for 60 days, the last of each month for good.
import AppKit
import WebKit
import CryptoKit

final class Backups: NSObject, URLSessionTaskDelegate {
    struct Site { let url: URL; var nonce: String }
    struct Problem: LocalizedError {
        let text: String
        var signedOut = false
        var errorDescription: String? { text }
    }
    /// What a finished run has to say: the words, and the site's own line about its last copy.
    struct Said { var text: String; var line = ""; var kind = "" }

    static let every: TimeInterval = 3600        // look for new ones this often
    static let afterTrouble: TimeInterval = 300  // and not more often than this when something keeps going wrong
    var root = FileManager.default.homeDirectoryForCurrentUser.appendingPathComponent("SongPress Backups", isDirectory: true)
    var reveal: (URL) -> Void = { NSWorkspace.shared.activateFileViewerSelecting([$0]) }
    private let siteURL: () -> URL?
    private let page: () -> WKWebView?
    private var site: Site?
    private var lastTry: Date?
    private var troubled = false
    private var waiting: [(Said?, Error?) -> Void] = []
    private(set) var working = false
    private var timer: Timer?
    private let queue = DispatchQueue(label: "songpress.backups", qos: .utility)
    private lazy var session: URLSession = {
        let c = URLSessionConfiguration.ephemeral
        c.httpShouldSetCookies = false
        c.httpCookieAcceptPolicy = .never
        c.urlCache = nil
        c.timeoutIntervalForRequest = 600 // the site may make a backup before it answers
        return URLSession(configuration: c, delegate: self, delegateQueue: nil)
    }()

    init(siteURL: @escaping () -> URL?, page: @escaping () -> WKWebView?) {
        self.siteURL = siteURL
        self.page = page
        super.init()
        timer = Timer.scheduledTimer(withTimeInterval: 900, repeats: true) { [weak self] _ in self?.copyIfDue() }
    }

    // MARK: what the pages and the menu ask for

    func request(_ args: [String: Any], done: @escaping (Any?, String?) -> Void) {
        switch args["op"] as? String ?? "" {
        case "site":
            guard let s = args["url"] as? String, let u = URL(string: s), let nonce = args["nonce"] as? String, !nonce.isEmpty, isMySite(u) else {
                done(nil, "That address is not on your SongPress site."); return
            }
            site = Site(url: u, nonce: nonce)
            let newest = args["newest"] as? String ?? ""
            copyIfDue(missing: Self.isName(newest) && !FileManager.default.fileExists(atPath: folder(u).appendingPathComponent(newest).path))
            done(true, nil)
        case "now":
            copy { said, err in
                if let s = said { done(["text": s.text, "line": s.line, "kind": s.kind], nil) } else { done(nil, err?.localizedDescription ?? "") }
            }
        case "show":
            let err = show()
            done(err == nil ? true : nil, err)
        default:
            done(nil, "Unknown request.")
        }
    }

    /// Opens the folder in the Finder with the newest copy selected. Returns what is wrong, or nil.
    func show() -> String? {
        guard let u = site?.url ?? siteURL(), let newest = held(folder(u)).last else { return "No backup has been copied to this Mac yet." }
        reveal(folder(u).appendingPathComponent(newest))
        return nil
    }

    /// Another site: nothing learned from the last one is used on it.
    func siteChanged() { site = nil; lastTry = nil; troubled = false }

    private func isMySite(_ u: URL) -> Bool {
        guard let mine = siteURL() else { return false }
        return Bridge.sameSite(u.host, mine.host) && (u.scheme?.lowercased() == "https" || u.scheme?.lowercased() == mine.scheme?.lowercased())
    }

    func folder(_ u: URL) -> URL {
        var h = (u.host ?? "site").lowercased()
        if h.hasPrefix("www.") { h.removeFirst(4) }
        return root.appendingPathComponent(h, isDirectory: true)
    }

    // MARK: when

    func copyIfDue(missing: Bool = false) {
        guard site != nil, !working else { return }
        if let t = lastTry {
            let gone = Date().timeIntervalSince(t)
            if gone >= 0, gone < (missing ? (troubled ? Self.afterTrouble : 0) : Self.every) { return }
        }
        copy { _, _ in } // quiet: the site's own line says when copies stop arriving
    }

    /// Fetch what is missing. Asked again while it runs, both get the answer.
    func copy(_ done: @escaping (Said?, Error?) -> Void) {
        guard let s = site, isMySite(s.url), let wv = page() else {
            done(nil, Problem(text: "Open a page of your SongPress site first, signed in as a Manager.")); return
        }
        waiting.append(done)
        if working { return }
        working = true
        lastTry = Date()
        let to = folder(s.url), mac = Host.current().localizedName ?? "Mac"
        wv.configuration.websiteDataStore.httpCookieStore.getAllCookies { all in
            let cookies = all.filter { Self.goes($0, to: s.url) }
            self.queue.async {
                var said: Said?, wrong: Error?, nonce = s.nonce
                do { said = try self.run(s, nonce: &nonce, cookies: cookies, to: to, mac: mac) } catch { wrong = error }
                DispatchQueue.main.async {
                    self.working = false
                    self.troubled = wrong != nil
                    if self.site?.url == s.url, self.site?.nonce == s.nonce { // a page may have given a newer one meanwhile
                        if (wrong as? Problem)?.signedOut == true { self.site = nil } else { self.site?.nonce = nonce }
                    }
                    let w = self.waiting
                    self.waiting = []
                    w.forEach { $0(said, wrong) }
                }
            }
        }
    }

    // MARK: one run (off the main thread)

    private func run(_ s: Site, nonce: inout String, cookies: [HTTPCookie], to dir: URL, mac: String) throws -> Said {
        let fm = FileManager.default
        for d in [root, dir] {
            try fm.createDirectory(at: d, withIntermediateDirectories: true)
            try fm.setAttributes([.posixPermissions: 0o700], ofItemAtPath: d.path)
        }
        // left over when the app quit in the middle of a copy
        for f in (try? fm.contentsOfDirectory(atPath: dir.path)) ?? [] where f.hasPrefix(".copying-") { try? fm.removeItem(at: dir.appendingPathComponent(f)) }

        let list = try ask(s, nonce, cookies, ["op": "list"])
        guard let files = list["files"] as? [[String: Any]], let get = (list["get"] as? String).flatMap(URL.init(string:)),
              Bridge.sameSite(get.host, s.url.host), get.scheme == s.url.scheme, let key = list["getnonce"] as? String else {
            throw Problem(text: "The site did not answer as expected. Nothing was copied.")
        }
        if let n = list["nonce"] as? String, !n.isEmpty { nonce = n }

        var there: [String] = [], bad = Set<String>(), copied = 0, trouble: Error?
        for f in files {
            guard let name = f["name"] as? String, Self.isName(name), let sum = f["sha256"] as? String, let size = (f["size"] as? NSNumber)?.int64Value else { continue }
            there.append(name)
            let at = dir.appendingPathComponent(name)
            if fm.fileExists(atPath: at.path) {
                if Self.sha256(at) == sum { continue }
                if Self.reads(at) { bad.insert(name); continue } // a good copy that differs from the site's is left alone, and not counted
                try? fm.removeItem(at: at)
            }
            do {
                try fetch(get, key, cookies, name: name, size: size, sum: sum, into: at)
                copied += 1
            } catch {
                bad.insert(name)
                if trouble == nil { trouble = error }
                if (error as? Problem)?.signedOut == true { break }
            }
        }
        for name in Self.toRemove(held(dir), keeping: Set(there), now: Date()) { try? fm.removeItem(at: dir.appendingPathComponent(name)) }

        let have = held(dir).filter { !bad.contains($0) }
        let json = String(data: try JSONSerialization.data(withJSONObject: have), encoding: .utf8) ?? "[]"
        let r = try ask(s, nonce, cookies, ["op": "have", "id": Self.thisMac, "mac": mac, "have": json])
        if let t = trouble { throw Problem(text: (copied > 0 ? "Copied \(copied), but not all of them. " : "") + t.localizedDescription, signedOut: (t as? Problem)?.signedOut ?? false) }
        if !bad.isEmpty { throw Problem(text: "\(bad.count == 1 ? "One backup" : "\(bad.count) backups") on this Mac differ from the site's. They were left as they are.") }
        var said = Said(text: copied == 0 ? "This Mac already has every backup." : "Copied \(copied) \(copied == 1 ? "backup" : "backups") to this Mac.", line: r["line"] as? String ?? "", kind: r["kind"] as? String ?? "")
        if list["failed"] as? Bool == true { said.text += " The server could not make a new backup just now." }
        return said
    }

    private func ask(_ s: Site, _ nonce: String, _ cookies: [HTTPCookie], _ fields: [String: String]) throws -> [String: Any] {
        var q = URLComponents()
        q.queryItems = [URLQueryItem(name: "action", value: "songpress_backup_mac"), URLQueryItem(name: "_wpnonce", value: nonce)] + fields.map { URLQueryItem(name: $0.key, value: $0.value) }
        var rq = request(s.url, cookies)
        rq.httpMethod = "POST"
        rq.setValue("application/x-www-form-urlencoded", forHTTPHeaderField: "Content-Type")
        rq.httpBody = (q.percentEncodedQuery ?? "").replacingOccurrences(of: "+", with: "%2B").data(using: .utf8)
        let (tmp, http) = try send(rq)
        defer { try? FileManager.default.removeItem(at: tmp) }
        if http.statusCode == 403 { throw Self.signIn }
        guard http.statusCode == 200 else { throw Problem(text: "The site answered with an error (\(http.statusCode)).") }
        guard let d = try? Data(contentsOf: tmp), let o = (try? JSONSerialization.jsonObject(with: d)) as? [String: Any], o["ok"] is Bool else { throw Self.signIn } // a page in place of an answer: signed out
        return o
    }

    private func fetch(_ get: URL, _ key: String, _ cookies: [HTTPCookie], name: String, size: Int64, sum: String, into at: URL) throws {
        var c = URLComponents(url: get, resolvingAgainstBaseURL: false)
        let given = c?.queryItems ?? []
        c?.queryItems = given + [URLQueryItem(name: "action", value: "songpress_backup_download"), URLQueryItem(name: "file", value: name), URLQueryItem(name: "_wpnonce", value: key)]
        guard let u = c?.url else { throw Problem(text: "The site did not answer as expected.") }
        let (tmp, http) = try send(request(u, cookies))
        let fm = FileManager.default
        let part = at.deletingLastPathComponent().appendingPathComponent(".copying-" + name)
        defer { try? fm.removeItem(at: tmp); try? fm.removeItem(at: part) }
        if http.statusCode == 403 { throw Self.signIn }
        guard http.statusCode == 200 else { throw Problem(text: "The site answered with an error (\(http.statusCode)).") }
        let got = ((try? fm.attributesOfItem(atPath: tmp.path))?[.size] as? NSNumber)?.int64Value ?? -1
        guard got == size, Self.sha256(tmp) == sum, Self.reads(tmp) else { throw Problem(text: "A backup did not arrive whole, so it was not kept. It is tried again later.") }
        try? fm.removeItem(at: part)
        try fm.moveItem(at: tmp, to: part)
        try fm.setAttributes([.posixPermissions: 0o600], ofItemAtPath: part.path)
        try fm.moveItem(at: part, to: at)
    }

    static let signIn = Problem(text: "The site did not let the app in. Open a page of SongPress, signed in as a Manager, and try again.", signedOut: true)

    private func request(_ u: URL, _ cookies: [HTTPCookie]) -> URLRequest {
        var rq = URLRequest(url: u)
        rq.httpShouldHandleCookies = false
        for (k, v) in HTTPCookie.requestHeaderFields(with: cookies) { rq.setValue(v, forHTTPHeaderField: k) }
        // the same name the pages go by: some sites sign out a session that changes browser
        rq.setValue("Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) SongPressApp/\(Bridge.appVersion) Safari/605.1.15", forHTTPHeaderField: "User-Agent")
        return rq
    }

    /// Sends and waits; the answer is a file, so a large backup never sits in memory.
    private func send(_ rq: URLRequest) throws -> (URL, HTTPURLResponse) {
        let wait = DispatchSemaphore(value: 0)
        var out: Result<(URL, HTTPURLResponse), Error> = .failure(Problem(text: "The site did not answer."))
        session.downloadTask(with: rq) { tmp, resp, err in
            defer { wait.signal() }
            if let e = err { out = .failure(e); return }
            guard let t = tmp, let h = resp as? HTTPURLResponse else { return }
            let kept = FileManager.default.temporaryDirectory.appendingPathComponent("songpress-backup-\(UUID().uuidString)")
            do { try FileManager.default.moveItem(at: t, to: kept); out = .success((kept, h)) } catch { out = .failure(error) }
        }.resume()
        wait.wait()
        return try out.get()
    }

    /// Never followed to another site, or from https to http: the request carries your sign-in.
    func urlSession(_ s: URLSession, task: URLSessionTask, willPerformHTTPRedirection r: HTTPURLResponse, newRequest: URLRequest, completionHandler: @escaping (URLRequest?) -> Void) {
        let from = task.originalRequest?.url
        completionHandler(newRequest.url?.host?.lowercased() == from?.host?.lowercased() && newRequest.url?.scheme == from?.scheme ? newRequest : nil)
    }

    // MARK: small things, each without side effects

    /// This Mac, to the site: a random name of its own, made once.
    static var thisMac: String {
        if let id = UserDefaults.standard.string(forKey: "backupsId") { return id }
        let id = UUID().uuidString
        UserDefaults.standard.set(id, forKey: "backupsId")
        return id
    }

    static func isName(_ n: String) -> Bool { n.range(of: "^backup-[0-9]{8}-[0-9]{6}[a-z0-9-]*\\.json\\.gz\\z", options: .regularExpression) != nil }

    /// Would a browser send this cookie to that address?
    static func goes(_ c: HTTPCookie, to u: URL) -> Bool {
        let host = (u.host ?? "").lowercased(), d = c.domain.lowercased(), path = u.path.isEmpty ? "/" : u.path
        let hostOK = d.hasPrefix(".") ? host == String(d.dropFirst()) || host.hasSuffix(d) : host == d
        let pathOK = path == c.path || path.hasPrefix(c.path.hasSuffix("/") ? c.path : c.path + "/")
        return hostOK && pathOK && (!c.isSecure || u.scheme == "https") && (c.expiresDate.map { $0 > Date() } ?? true)
    }

    /// The copies in a folder, oldest first.
    func held(_ dir: URL) -> [String] { ((try? FileManager.default.contentsOfDirectory(atPath: dir.path)) ?? []).filter(Self.isName).sorted() }

    static func sha256(_ f: URL) -> String {
        guard let h = try? FileHandle(forReadingFrom: f) else { return "" }
        defer { try? h.close() }
        var sum = SHA256()
        while let d = try? h.read(upToCount: 1 << 20), !d.isEmpty { sum.update(data: d) }
        return sum.finalize().map { String(format: "%02x", $0) }.joined()
    }

    /// gzip reads it to the end and its own checksum is right.
    static func reads(_ f: URL) -> Bool {
        let p = Process()
        p.executableURL = URL(fileURLWithPath: "/usr/bin/gzip")
        p.arguments = ["-t"]
        guard let input = try? FileHandle(forReadingFrom: f) else { return false } // by its contents: gzip minds what a file is called
        p.standardInput = input
        p.standardOutput = FileHandle.nullDevice
        p.standardError = FileHandle.nullDevice
        do { try p.run() } catch { return false }
        p.waitUntilExit()
        return p.terminationStatus == 0
    }

    /// Which copies are old enough to go. The dates are in the names (backup-YYYYMMDD-HHMMSS…, UTC).
    static func toRemove(_ names: [String], keeping there: Set<String>, now: Date) -> [String] {
        let sorted = names.filter(isName).sorted()
        let f = DateFormatter()
        f.locale = Locale(identifier: "en_US_POSIX"); f.timeZone = TimeZone(identifier: "UTC"); f.dateFormat = "yyyyMMdd"
        let since = f.string(from: now.addingTimeInterval(-60 * 86400))
        var keep = there.union(sorted.suffix(30)), days: [String: String] = [:], months: [String: String] = [:]
        for n in sorted { // sorted, so the last of a day or month wins
            let day = String(n.dropFirst(7).prefix(8))
            if day >= since { days[day] = n }
            months[String(day.prefix(6))] = n
        }
        keep.formUnion(days.values)
        keep.formUnion(months.values)
        return sorted.filter { !keep.contains($0) }
    }
}
