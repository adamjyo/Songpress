import Foundation
import WebKit
import CryptoKit

/// Offline for the Mac app: every site page that finishes loading is kept as a web archive (the page with its
/// pictures, styles and scripts); when a page can't be reached, the last kept copy opens instead. This works
/// whether or not the page's own offline worker (the plugin's service worker) runs inside the app. The newest
/// 120 pages are kept, in Application Support/SongPress/Pages.
final class PageStore {
    static let keep = 120
    let dir: URL

    init() {
        let base = FileManager.default.urls(for: .applicationSupportDirectory, in: .userDomainMask).first ?? FileManager.default.temporaryDirectory
        dir = base.appendingPathComponent("SongPress/Pages", isDirectory: true)
        try? FileManager.default.createDirectory(at: dir, withIntermediateDirectories: true)
    }

    private func file(_ url: URL) -> URL {
        var s = url.absoluteString
        if let h = s.firstIndex(of: "#") { s = String(s[..<h]) }
        let d = SHA256.hash(data: Data(s.utf8)).map { String(format: "%02x", $0) }.joined()
        return dir.appendingPathComponent(d + ".webarchive")
    }

    func save(_ wv: WKWebView) {
        guard let url = wv.url else { return }
        let to = file(url)
        wv.createWebArchiveData { r in
            guard case .success(let data) = r, !data.isEmpty else { return }
            DispatchQueue.global(qos: .utility).async {
                try? data.write(to: to, options: .atomic)
                self.trim()
            }
        }
    }

    func saved(_ url: URL) -> Data? { try? Data(contentsOf: file(url)) }

    func clear() { try? FileManager.default.removeItem(at: dir); try? FileManager.default.createDirectory(at: dir, withIntermediateDirectories: true) }

    private func trim() {
        let fm = FileManager.default
        guard let l = try? fm.contentsOfDirectory(at: dir, includingPropertiesForKeys: [.contentModificationDateKey]) else { return }
        if l.count <= Self.keep { return }
        let sorted = l.sorted { a, b in
            let da = (try? a.resourceValues(forKeys: [.contentModificationDateKey]).contentModificationDate) ?? .distantPast
            let db = (try? b.resourceValues(forKeys: [.contentModificationDateKey]).contentModificationDate) ?? .distantPast
            return da < db
        }
        sorted.prefix(l.count - Self.keep).forEach { try? fm.removeItem(at: $0) }
    }

    /// Errors that mean "no connection" rather than "this page is broken".
    static func isOffline(_ e: Error) -> Bool {
        let n = e as NSError
        guard n.domain == NSURLErrorDomain else { return false }
        return [NSURLErrorNotConnectedToInternet, NSURLErrorCannotFindHost, NSURLErrorCannotConnectToHost, NSURLErrorTimedOut,
                NSURLErrorNetworkConnectionLost, NSURLErrorDNSLookupFailed, NSURLErrorInternationalRoamingOff, NSURLErrorDataNotAllowed].contains(n.code)
    }
}
