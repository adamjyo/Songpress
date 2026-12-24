// SongPress for Mac: one page on screen. The app's own window is one, and every page that opens "in a new tab" is another,
// kept as a tab beside it. Each has its own Find bar.
import AppKit
import WebKit

final class PageWindow: NSWindow {
    let page: WKWebView
    let find: FindBar
    var offlineURL: URL? // the page on screen is the kept copy of this address
    var leaving = false  // the person already said to leave this page: don't ask again
    private var watch: [NSKeyValueObservation] = []

    init(page: WKWebView, onChange: @escaping (PageWindow) -> Void) {
        self.page = page
        find = FindBar(page: page)
        super.init(contentRect: NSRect(x: 0, y: 0, width: 1400, height: 900), styleMask: [.titled, .closable, .miniaturizable, .resizable], backing: .buffered, defer: false)
        isReleasedWhenClosed = false
        tabbingMode = .preferred
        tabbingIdentifier = "SongPressPage"
        title = "SongPress"
        contentView = PageArea(page: page, find: find)
        makeFirstResponder(page)
        // pages also change without a reload (while a song plays), so the title and address are watched, not read on load
        watch = [
            page.observe(\.title) { [weak self] _, _ in if let s = self { onChange(s) } },
            page.observe(\.url) { [weak self] _, _ in if let s = self { onChange(s) } },
        ]
    }
}

/// The page, with the Find bar above it while it is open.
final class PageArea: NSView {
    let page: WKWebView, find: FindBar
    init(page: WKWebView, find: FindBar) {
        self.page = page
        self.find = find
        super.init(frame: NSRect(x: 0, y: 0, width: 1400, height: 900))
        addSubview(page)
        addSubview(find)
        find.isHidden = true
        find.onShow = { [weak self] in self?.needsLayout = true }
    }
    required init?(coder: NSCoder) { fatalError("not used") }
    override func layout() {
        super.layout()
        let h: CGFloat = find.isHidden ? 0 : 34
        page.frame = NSRect(x: 0, y: 0, width: bounds.width, height: bounds.height - h)
        find.frame = NSRect(x: 0, y: bounds.height - h, width: bounds.width, height: h)
    }
}

/// Find on the page (Command-F): Return or Command-G for the next place, Shift for the one before, Escape closes it.
final class FindBar: NSView, NSSearchFieldDelegate {
    var onShow: (() -> Void)?
    private weak var page: WKWebView?
    private let field = NSSearchField()
    private let note = NSTextField(labelWithString: "")

    init(page: WKWebView) {
        self.page = page
        super.init(frame: .zero)
        field.placeholderString = "Find on this page"
        field.delegate = self
        field.sendsWholeSearchString = true
        note.textColor = .secondaryLabelColor
        let back = NSButton(title: "‹", target: self, action: #selector(previous(_:)))
        let next = NSButton(title: "›", target: self, action: #selector(nextOne(_:)))
        let done = NSButton(title: "Done", target: self, action: #selector(close(_:)))
        back.toolTip = "Previous"
        next.toolTip = "Next"
        back.setAccessibilityLabel("Previous")
        next.setAccessibilityLabel("Next")
        let row = NSStackView(views: [note, field, back, next, done])
        row.translatesAutoresizingMaskIntoConstraints = false
        addSubview(row)
        NSLayoutConstraint.activate([
            field.widthAnchor.constraint(equalToConstant: 240),
            row.trailingAnchor.constraint(equalTo: trailingAnchor, constant: -10),
            row.centerYAnchor.constraint(equalTo: centerYAnchor),
        ])
    }
    required init?(coder: NSCoder) { fatalError("not used") }

    func open() {
        isHidden = false
        onShow?()
        window?.makeFirstResponder(field)
        field.currentEditor()?.selectAll(nil)
    }

    func go(back: Bool = false) {
        let text = field.stringValue
        guard !text.isEmpty else { if isHidden { open() }; return }
        let c = WKFindConfiguration()
        c.backwards = back
        c.wraps = true
        page?.find(text, configuration: c) { [weak self] r in self?.note.stringValue = r.matchFound ? "" : "Not found" }
    }

    @objc func nextOne(_ s: Any?) { go() }
    @objc func previous(_ s: Any?) { go(back: true) }
    @objc func close(_ s: Any?) {
        isHidden = true
        note.stringValue = ""
        onShow?()
        if let p = page { window?.makeFirstResponder(p) }
    }

    func controlTextDidChange(_ n: Notification) { note.stringValue = "" }
    func control(_ c: NSControl, textView: NSTextView, doCommandBy cmd: Selector) -> Bool {
        switch cmd {
        case #selector(NSResponder.insertNewline(_:)): go(back: NSEvent.modifierFlags.contains(.shift)); return true
        case #selector(NSResponder.cancelOperation(_:)): close(nil); return true
        default: return false
        }
    }
}
