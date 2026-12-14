// SongPress for Mac: your SongPress site in a window, with a native recorder for every input of your interface.
import AppKit

Recorder.discardAll() // takes left behind by a crash
let app = NSApplication.shared
let delegate = AppDelegate()
app.delegate = delegate
app.setActivationPolicy(.regular)
app.run()
