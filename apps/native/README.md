# SongPress for Mac

Your SongPress site in its own window, with one thing a browser can't do: Sessions records **every input of your
audio interface** (all 16 on a PreSonus Quantum HD8). Browsers pass at most 2 (Chrome, Edge) or 1 (Safari). Everything
else is your site's own pages, signed in as usual, saving to the same WordPress database. The plugin's web pages keep
working in any browser for everyone else.

## Get it

Download `SongPress-mac-<version>.zip` from the repository's Releases (the `mac-v…` release), unzip it and drag
**SongPress** to Applications.

The app is signed "ad hoc", not with an Apple Developer ID, so macOS warns the first time:

1. Open SongPress. macOS says it can't verify the app: click **Done** (or Cancel).
2. Open **System Settings > Privacy & Security**, scroll down to "SongPress was blocked…" and click **Open Anyway**,
   then confirm with your password.
3. On older macOS (12 to 14) you can instead right-click the app, choose **Open**, and confirm.

Alternatively, in Terminal: `xattr -dr com.apple.quarantine /Applications/SongPress.app`.

The first time Sessions turns the input on, macOS asks for the microphone: allow it. To change your answer later:
System Settings > Privacy & Security > Microphone.

On first launch the app asks for your site's address (`https://…`). Change it any time with SongPress > Change Site….

## Recording in Sessions

Open a session and turn the input on. The input menu lists your interfaces with their input count ("Quantum HD8
(16 inputs)"), and each track's input picker offers In 1 to In 16 and the stereo pairs. Arm the tracks and record:
the app captures each armed track's input itself, then the page encodes the takes to MP3 and uploads them exactly as
in a browser. Measure the headphone delay once in the app (the same Measure button); it is kept apart from your
browser's.

## Printing and PDFs

Print / Save PDF buttons (the chord sheet in the work editor, the ChordPRO tool, exports and agreements) open the
Mac's Print window, from 0.7.0. To save a PDF, choose **PDF > Save as PDF** at the bottom left of the Print window.
A chord sheet inside the work editor prints on its own, without the rest of the page.

Command-P prints the page you are on, from 0.8.0.

## Tabs, files, Find and unsaved work

From 0.8.0 these work as in a browser:

- A link that opens a new tab (Export PDF, Print chord sheet, a printable agreement, a PDF in Notes) opens in a tab
  beside the page, which stays as you left it. Command-click opens any SongPress link that way. Command-W closes a tab.
- An export the site sends as a file (CSV, notes) opens the Save window. Before, it was shown as text in place of the page.
- A page with unsaved work, a take still recording or an upload still going asks **Leave** or **Stay** when you follow a
  link, reload, go back, close the tab or window, or quit. The work editor also gets to save the last words you typed.
- **Edit > Find…** (Command-F) finds words on the page; Command-G goes to the next place. Where a page has its own search
  on Command-F (Radio), that one opens.
- Misspelled words are underlined as you type (Edit > Check Spelling While Typing turns it off), and Edit has Paste and
  Match Style.
- The zoom is kept for the next time the app opens. After moving between pages while a song plays, the app opens on the
  page you were really on.

Not in the app: the bell for notifications. Web views on the Mac can't receive them, so the bell stays hidden.

## Sites and signing in

Each time the app opens it asks which site to open. Type just the site's name (like yoursite.com): the app opens SongPress at /songpress there. Sites you have signed in to are in the drop-down (newest first);
**Forget This Site** takes one out of the list along with its saved password.

On the site, the Profile page (in Safari or Chrome on a Mac) has a **Connect the Mac app** button. It opens the app with that
site's address filled in; press Open. (The address is only filled in, never opened by itself, so a link elsewhere can't
move the app to a site you didn't pick.)

When you sign in on the site's sign-in form and it works, the app keeps the user name and password in this Mac's
Keychain (as "SongPress (your site)"). The next time that form shows, Touch ID (or your Mac password) unlocks it and
the form is filled in and sent for you. If that sign-in fails, type it as usual and the new password is kept.
**SongPress > Forget Saved Password** removes it. The first time, macOS may ask to let SongPress use the Keychain: choose
Always Allow.

## Updates

From 0.3.0 the app updates itself: shortly after it opens, and every few hours, it checks the repository's
`mac-v…` releases, and when there is a newer one it offers **Update Now** (or Later, or Skip This Version). It
downloads the zip, checks it is a validly signed SongPress with the same bundle id, swaps it in and reopens. No
"Open Anyway" step, because the app downloads the update itself. It never updates while recording. SongPress > Check
for Updates… checks at once. Keep the app in Applications (or another folder you can write to) so it can replace
itself. Because the app is signed ad hoc, macOS may ask for the microphone again after an update.

The pages themselves never need an app update: they come from your site, so plugin updates show up at once.

## Backups on this Mac

From 0.9.0, with the plugin from the same release or later, the app keeps copies of the site's backups on your Mac by
itself. When a Manager opens any page, and about once an hour while the app stays open, it fetches every backup it
does not have. The site makes a new one when the newest is about a day old. They go in **SongPress Backups** in your
home folder, one folder per site, readable only by you.

- A copy is kept only when it arrives whole: its size and SHA-256 match what the site says, and gzip reads it to the end.
- Nothing is removed here because the site removed its own. Kept: the newest 30, the last of each day for 60 days, and
  the last of each month for good.
- Health > Backups on the site shows when the last copy was made. Its **Copy to this Mac now** and **Show in Finder**
  buttons are also in the SongPress menu. If something goes wrong the app stays quiet, and that line says when no copy
  has arrived for 3 days.
- To use one the site no longer has: Health > Backups > **Use a copy from your Mac**.
- A backup holds people's details and earnings, so keep the folder to yourself. It does not hold audio or pictures from
  the Media Library.

## Your Songwriting Archive

From 0.10.0 a page of your site can ask for your Songwriting Archive, the folder on your Mac that holds a folder for each
song. The app asks you to choose it once and remembers it. A release's kit uses it to find the song's WAV and to save
the finished files in the version's own folder.

- A song's folder is found by the number its name starts with, in the archive or one folder down.
- Pages can read WAVs in the archive and add WAV, JPG and TXT files. They can't reach anything outside it.
- What was there before is never written over, renamed, moved or deleted. When a name is taken, the new file gets a number
  after its name. Only a file the app put there itself, and nobody changed since, is replaced; the older one goes to the
  Trash.
- How folders and files are named is kept in one place in the plugin, `includes/class-archive-names.php`.

## Offline

Every SongPress page that finishes loading in the app is kept on the Mac (the newest 120, in
~/Library/Application Support/SongPress/Pages). With no connection, a page you opened before opens from that copy,
and the window title says "(offline)". In Sessions, changes and new takes made offline wait on the Mac and are sent
when the connection is back (the plugin's outbox, assets/outbox.js); if someone else changed the same take or track
meanwhile, the page asks whether to use yours or keep theirs. Pages you never opened can't open offline.

## Build it yourself

On a Mac with Xcode or the command line tools: `apps/native/build-mac.sh`. It makes `build/SongPress.app` (Apple
silicon and Intel) and the zip. GitHub builds the same zip on every pull request that touches `apps/native`
(the "Mac app" check, zip under the run's artifacts) and publishes it as a release when it reaches main. Bump
`apps/native/VERSION` for a new release.

## iPhone and iPad (later)

The recorder and the bridge (`Sources/Shared`) are written to run on iOS too. Without an Apple Developer account
($99 a year) an iOS app can't be shared: it can only be installed from your own Xcode onto your own devices with a
free personal team, and those installs stop opening after 7 days until you install again. A Mac app has no such limit.

## How it fits together

- `Sources/macOS/AppDelegate.swift`: the window (WKWebView), tabs, menus, downloads (Bounce, Stems), file pickers, page
  dialogs. Links to other sites open in your browser.
- `Sources/macOS/PageWindow.swift`: one page on screen (the window or a tab) and its Find bar.
- `Sources/macOS/Backups.swift`: copies of the site's backups. The site's half is `includes/class-backup-copies.php`.
- `Sources/macOS/SongArchive.swift`: your Songwriting Archive folder: finding a song in it, and adding a release's files.
- `Sources/macOS/Leaving.swift`: the Leave or Stay question on closing and quitting.
- `Tests` and `test-mac.sh`: run the app itself against a pretend site; GitHub does this on every pull request that
  touches `apps/native`.
- `Sources/Shared/Bridge.swift`: gives the site's pages `window.SongPressNative`. Only pages from the site you set up
  get answers. Commands: `devices`, `open`, `record`, `stop`, `read`, `discard`, `close`, `print`, `backups`, `archive`.
- `Sources/Shared/Recorder.swift`: AVAudioEngine on the chosen interface (CoreAudio), levels for the meters, and one
  raw 32-bit float file per recorded input in a temporary folder, removed after upload and when the app quits.
- `assets/session-daw.js` (plugin): uses the bridge when it is there; the browser path is unchanged.
