// SongPress app: the bridge between the site's pages and the native recorder. The page sees window.SongPressNative
// (made by the script below, at document start, in the main frame only) and calls SongPressNative.call(cmd, args),
// which returns a Promise. Only pages from the site the app was set up for get answers.
import Foundation
import WebKit
import AVFoundation
#if os(macOS)
import CoreAudio
#endif

final class Bridge: NSObject, WKScriptMessageHandlerWithReply {
    let recorder = Recorder()
    weak var webView: WKWebView?
    var siteHost: () -> String?

    static let appVersion: String = (Bundle.main.object(forInfoDictionaryKey: "CFBundleShortVersionString") as? String) ?? "0"

    static var script: String {
        #if os(macOS)
        let platform = "mac"
        #else
        let platform = "ios"
        #endif
        return """
        (function () {
          if (window.SongPressNative) return;
          var h = window.webkit && window.webkit.messageHandlers && window.webkit.messageHandlers.songpress;
          if (!h) return;
          window.SongPressNative = {
            app: '\(platform)', version: '\(appVersion)', audio: true,
            call: function (cmd, args) { return h.postMessage({ cmd: String(cmd), args: args || {} }); },
            onLevels: null, onDevices: null,
            _levels: function (a) { if (this.onLevels) try { this.onLevels(a); } catch (e) {} },
            _devices: function () { if (this.onDevices) try { this.onDevices(); } catch (e) {} }
          };
          document.documentElement.classList.add('sp-native-app');
        })();
        """
    }

    init(siteHost: @escaping () -> String?) {
        self.siteHost = siteHost
        super.init()
        recorder.onLevels = { [weak self] lv in
            let list = lv.map { String(format: "%.4f", $0) }.joined(separator: ",")
            self?.webView?.evaluateJavaScript("window.SongPressNative&&SongPressNative._levels([\(list)])", completionHandler: nil)
        }
        #if os(macOS)
        var addr = AudioObjectPropertyAddress(mSelector: kAudioHardwarePropertyDevices, mScope: kAudioObjectPropertyScopeGlobal, mElement: kAudioObjectPropertyElementMain)
        AudioObjectAddPropertyListenerBlock(AudioObjectID(kAudioObjectSystemObject), &addr, DispatchQueue.main) { [weak self] _, _ in
            self?.webView?.evaluateJavaScript("window.SongPressNative&&SongPressNative._devices()", completionHandler: nil)
        }
        #endif
    }

    /// Two host names for the same site: equal once lowercased and without a leading "www.".
    static func sameSite(_ a: String?, _ b: String?) -> Bool {
        func bare(_ h: String?) -> String? {
            guard var x = h?.lowercased(), !x.isEmpty else { return nil }
            if x.hasPrefix("www.") { x.removeFirst(4) }
            return x
        }
        guard let x = bare(a), let y = bare(b) else { return false }
        return x == y
    }

    static func install(on config: WKWebViewConfiguration, bridge: Bridge) {
        let ucc = config.userContentController
        ucc.addUserScript(WKUserScript(source: script, injectionTime: .atDocumentStart, forMainFrameOnly: true))
        ucc.addScriptMessageHandler(bridge, contentWorld: .page, name: "songpress")
    }

    /// A new page: the old page's input and any take it left behind are let go.
    func pageChanged() { recorder.close() }

    func userContentController(_ ucc: WKUserContentController, didReceive message: WKScriptMessage, replyHandler: @escaping (Any?, String?) -> Void) {
        let host = message.frameInfo.securityOrigin.host
        guard message.frameInfo.isMainFrame, Self.sameSite(host, siteHost()) else {
            replyHandler(nil, "This page is not from your SongPress site.")
            return
        }
        guard let body = message.body as? [String: Any], let cmd = body["cmd"] as? String else { replyHandler(nil, "Bad request."); return }
        let args = body["args"] as? [String: Any] ?? [:]
        func fail(_ e: Error) { replyHandler(nil, (e as? LocalizedError)?.errorDescription ?? e.localizedDescription) }
        switch cmd {
        case "devices":
            #if os(macOS)
            replyHandler(recorder.devices(), nil)
            #else
            replyHandler(["inputs": [], "output": ""], nil)
            #endif
        case "open":
            Self.askForMic { ok in
                guard ok else { replyHandler(nil, "SongPress is not allowed to use the microphone. Allow it in System Settings > Privacy & Security > Microphone."); return }
                do { replyHandler(try self.recorder.open(uid: args["id"] as? String), nil) } catch { fail(error) }
            }
        case "close":
            recorder.close(); replyHandler(true, nil)
        case "record":
            let chans = (args["channels"] as? [Any] ?? []).compactMap { ($0 as? NSNumber)?.intValue }
            recorder.record(chans: chans) { r in
                switch r { case .success(let v): replyHandler(v, nil); case .failure(let e): fail(e) }
            }
        case "stop":
            do { replyHandler(try recorder.stop(), nil) } catch { fail(error) }
        case "read":
            let id = args["take"] as? String ?? ""
            let k = (args["k"] as? NSNumber)?.intValue ?? 0, from = (args["from"] as? NSNumber)?.intValue ?? 0, count = (args["count"] as? NSNumber)?.intValue ?? 0
            do { replyHandler(try recorder.read(take: id, k: k, from: from, count: count), nil) } catch { fail(error) }
        case "discard":
            recorder.discard(take: args["take"] as? String ?? ""); replyHandler(true, nil)
        case "version":
            replyHandler(Self.appVersion, nil)
        default:
            replyHandler(nil, "Unknown request: \(cmd)")
        }
    }

    static func askForMic(_ done: @escaping (Bool) -> Void) {
        switch AVCaptureDevice.authorizationStatus(for: .audio) {
        case .authorized: done(true)
        case .notDetermined: AVCaptureDevice.requestAccess(for: .audio) { ok in DispatchQueue.main.async { done(ok) } }
        default: done(false)
        }
    }
}
