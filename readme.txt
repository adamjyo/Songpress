=== SongPress ===
Contributors: adamjyoo
Tags: music, songs, songwriting, catalog, lyrics
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.72.271
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A song catalog manager. Every song and every version under one serial number, a phone catalog, and a profile for each writer.

== Description ==

SongPress keeps your songs in one place. Each song gets a serial number. The original work is four digits, like 0012. Each version adds two more, like 0012-01. Release information lives on versions, not on the original.

* Catalog with search, status and versions
* Writers and splits, linked to user accounts
* Phone catalog and song view with audio and chords (shortcodes `[songpress_catalog]` and `[songpress_profile]`)
* Writers only see the songs they are credited on
* Import from the S&P Catalog SQLite file, with a dry-run report first

SongPress works with WordPress. It is not made or endorsed by WordPress, and it is unrelated to the "Songpress" chord-typesetting program by Luca Allulli (Skeed).

== Installation ==

1. Upload the plugin and activate it.
2. Open SongPress > Import to bring in an existing catalog, or SongPress > Add song.
3. Put `[songpress_catalog]` on a page for the phone catalog.

== Changelog ==

= 0.72.271 =
* Works list: a filter icon after the search bar shows All works or one Status (with how many), next to the Columns icon. Finished and Released are purple in the Registered column. Works with no cover art show the title's initials on a color instead of an empty box. The work number reads quieter than the title. The Registered badges stay as they are.
* Song editor: a bigger title with its status beside it, a green "Saved" check that stays after each save, and tabs (Basics, Release, Publishing, People and splits, Notation, Links, Story and notes, Versions) in place of one long page. The last tab you used opens next time. Fields are a little taller.
* Settings: Look and reading (Text size and Appearance) comes first, on/off choices are switches, and Save Changes stays in reach at the bottom right as you scroll.
* Sessions: bigger bar and time numbers, clips filled with their track's color and a dark waveform, and the back arrow no longer shows a stray "Sessions" word.
* The Pre-production status is now called Demo. Every work that had it is moved to Demo on update, and imports that say Pre-production become Demo.
* Light mode: a warm white page, whiter cards and a darker amber so amber text stays easy to read. Cover initials, the logo and clips keep their colors.

= 0.72.270 =
* Easier to read: a Text size choice (Normal, Large, Extra large) and Appearance (Dark, Light, Match my device) at the top of the Profile page, kept on your account so they follow you to every device and the Mac app. Field labels and help text are bigger and brighter.
* Works list: the Registered column shows named badges (MLC, ASCAP, BMI, CCLI, ISWC, (c), Chords, Links), green with a check when done; tap one to see what it means. A Columns icon next to Bulk edit picks which columns show. In a narrow window, Genre and Writers step aside so titles keep their room. The + for a new work now sits in front of the search bar.
* Search boxes search as you type: no Search button and no Return. They are a lighter color with a magnifier so they are easy to spot.
* Keyboard shortcuts: press ? (or Shortcuts at the bottom of the side menu) for the list; in Sessions it includes the recording keys.
* Ready for new users on their own sites. The first time a site owner opens SongPress on a site with no works, a welcome screen sets up their manager account (name, email, and a password for the Mac app; this account can change every setting from inside SongPress), their band or company, their PRO and IPI, and whether to bring in a list. Skip it any time; sites that already have works never see it.
* Safer updates: a new site gets stable versions only (GitHub releases tagged vX.Y.Z). Sites that already ran SongPress keep getting every change. Switch under Settings > Updates ("Which updates").
* Settings has a Site section (site name and time zone), so a new owner never needs wp-admin.
* Fixed: Save Changes on the Settings page did nothing. The "Check GitHub now" box sat inside the settings form and cut it short.
* Profile page on a Mac: a "Connect the Mac app" button opens the app (0.5.0) with this site's address filled in.
* One site's own band payout data no longer ships inside the plugin; it is kept only on that site. The plugin's author name is now Adam Page.
* Faster: the Health page checks every table with 2 database calls instead of about 75 (100 calls down to 24); the Notes page and every SongPress page make 3 fewer calls (settings that were read every time are now loaded with the rest).

= 0.72.269 =
* One address for every device: /songpress shows the phone view on phones and tablets and the desktop view on computers. The old /app and /desktop addresses (and phone Home Screen icons made from them) now go to /songpress, keeping the rest of the link.
* SongPress now lives at one fixed address, /songpress (for example yoursite.com/songpress). On update the main SongPress page moves there; if a page already holds that address and shows SongPress, it becomes the main page. Links always go there, no longer to whichever page SongPress was last opened on. /desktop and /app still open the app.
* SongPress for Mac 0.4.0: type just the site's name and the app opens /songpress there. Sites you have signed in to are offered in a drop-down when the app opens, and the password is kept in the Mac's Keychain and filled in with Touch ID.

= 0.72.268 =
* Sessions: a check that finds nothing written to any session since the page last had it now stops after the chat and "who is here" (3 small queries instead of 7).
* The work editor reads the works list for Previous / Next once per page instead of up to three times, and no longer reloads every profile after checking bands.
* Works editor: the original work (NNNN) now has Performers too, since it has a recording. They belong to that work only and are not copied to its versions. Producers already on an original work are kept.
* Sessions: each check sends the tracks, takes, people and session details only when something changed. With 40 takes a check that found nothing new was about 24 KB; it is now about 125 bytes. Any change you make, and every 20th check, still brings the whole session.
* Works list: the Registered column reads the registrations, codes and links of the works on the page instead of the whole catalog.
* Faster Works list: each page used to ask the database about 300 separate questions (one per row for the writers, the cover art and the audio file). It now asks about 35. The phone list and Radio went the same way (Radio from about 200 to about 30).
* Every request to the site (each page, each Sessions check, each notification check) no longer runs SongPress's upkeep: the one-time fixes run once after an update, and the "works with no band" fix-up, which wrote to the songs table on every single request, runs once an hour.
* People and Profile pages work out band earnings once per page instead of once per person.
* The hourly update check asks GitHub only for the version number; WordPress's full update check (all plugins) and the auto-updater run only when main really has a newer SongPress.
* The notification badge checks every 60 seconds instead of every 30 (still at once when you come back to the tab).

= 0.72.267 =
* Works list: the LNK tag on the Registered meter turns green only when that version has its own streaming, store or video links. Before, one version with links lit LNK on every version of the work.

= 0.72.266 =
* Sessions work offline. Changes made with no connection (chat, notes and markers, people, a track's or region's settings, renaming, deleting to the pool) and new takes wait on your device and are sent, in order, when the connection is back. Unsent lyrics are kept too and merged with any newer lyrics on your next visit. A session you opened before opens offline with its tracks, and its takes play.
* Sessions: when someone else changed the same take or track while you were offline, your change is not made over theirs: a note says who changed what, with Use mine (or Delete anyway) and Keep theirs. Tracks and takes now count their changes (DB 38).
* SongPress for Mac 0.2.0: pages you opened open again with no connection, from a copy kept on the Mac.

= 0.72.265 =
* Sessions: right-click menus (or press and hold on a phone or tablet). On a region: cut, copy, paste here, duplicate, split here, delete, fade in or out (1 beat or 1 bar), remove fades, loop 4×, stop looping, use this take, mute, rename, loop playback over it and move the playhead there. On an empty lane: paste, add a marker, move the playhead. On a track header: rename, icon, arm, mute, solo, paste, take folder and delete track. On the timeline or a marker: rename, color, set its start or end to the playhead, loop or play the section, delete it, add a marker, turn the loop into a marker and delete all markers.
* Sessions: Logic-style region edges. Drag the top half of a region's right edge to loop it (notches show each repeat). Drag the bottom half of either edge to trim the front or the back. Drag the small handles inside the top corners to fade in and out. Fades and loops play back, bounce and export in stems.
* Sessions: take folders. A track with more than one take shows a ▸ N button in its header that opens its takes in lanes under the track. With Swipe on, drag across part of a take to use that part in the comp (Quick Swipe Comping); click a take to use all of it. The track plays the comp, joined with short crossfades, and the chosen parts are highlighted in the take lanes. The track menu flattens the comp (keeps the comp, sends the unused takes to the Pool) or unpacks the takes to their own tracks.

= 0.72.264 =
* Sessions: markers are sections now. Each one runs from its start to its end, shown as a bar under the bar numbers and a faint band down the lanes. Drag either edge to resize it, drag the middle to move it (it snaps; Alt drags freely), click it to jump to its start, Shift-click it to loop it, and double-click it to rename or remove it. A new marker runs 8 bars, or up to the next marker. Older markers run up to the next marker until you resize them.

= 0.72.263 =
* Sessions: in the new SongPress app for Mac, recording uses every input of your audio interface (all 16 on a Quantum HD8), not the 1 or 2 a browser passes. The app records the armed tracks' inputs itself; the page encodes and uploads the takes as before. In a browser nothing changes.
* SongPress for Mac (apps/native): your site in its own window, with the native recorder. Built and published by GitHub as the mac-v… release; signed ad hoc, so the first open goes through System Settings > Privacy & Security > Open Anyway.

= 0.72.262 =
* Sessions: markers. Press the flag button in the transport (or M) to drop a named marker at the playhead (Intro, Verse, Chorus…). Markers sit in their own strip under the bar numbers, with a dashed line down the lanes. Click one to jump there, drag it to move it (it snaps; Alt drags freely), double-click it to rename it or clear the name to remove it. , and . jump to the previous and next marker. Markers are shared with everyone in the session and save as you go.
* Sessions: a starter's tempo comes from its file name when the name has one ("Long Road 84bpm.wav", "beat_140_BPM.mp3"), ahead of the work's tempo field. Its region is named after the file, with the tempo added when the file name has none ("Night Drive (92 BPM).mp3"), and the file name shows under the starter track's name.
* Sessions: Bounce mixes what you hear to one MP3 and saves it to your computer ("Session name mix 84 BPM.mp3"). It no longer adds a Bounces track.
* Sessions: zoom goes out far enough to show the whole song, however long, and the new Fit button (or Z) does it in one step. The zoom slider moves evenly from the whole song to a few beats, and the grid thins out when zoomed far out.
* Sessions: next to the Interface menu, a note says how many inputs your browser passes from the interface. Chrome and Edge pass at most 2 and Safari 1, whatever the interface has.

= 0.72.261 =
* Radio on the desktop: a new Radio item in the rail opens a full-page player laid out like a music app, with a sidebar (library search, Recent releases, Artists, Albums, All releases, Favorites, your playlists), sortable song lists, album and artist pages, Up Next, and a right-click menu (play next, play later, add to playlist, favorite, rate, go to the artist or album).
* Radio: drag songs into playlists. Drag one song or several picked ones (Cmd or Ctrl-click, Shift-click), an album, an artist, a playlist, a song in Up Next, or the song playing in the player bar onto a playlist in the sidebar or the playlists grid, or onto "+" to start a new playlist with them. Drag songs up and down to reorder your own playlists.
* Player bar: while music plays, a full-width bar runs along the bottom of every desktop page, Radio included, with play controls, the playhead, volume, Up Next, a favorite heart, rating, and add to playlist. The music keeps playing when you change pages or reload, and stops only when a page plays its own audio (a video, a session).
* Works: the play buttons in the Works list and on a work's page use the same player and bar, playing the list in order. The phone Radio uses the same player too.
* Works list: the Registered column is a labeled meter in two rows (MLC, ASC, BMI, CCL; ISW, CR, PRO for ChordPro, LNK for links) with the work's status and what it still needs on a third row.
* Works editor: when you replace a work's audio file, the old file is deleted from the Media Library, unless another work, a session, a profile or a page still uses it.
* Rail: Pitch has an envelope icon, App is now App Usage, Transcriber is now ChordPRO with a chord-chart icon, and Search left the rail (/ and Ctrl+K still open it). Your picture at the top of the rail is your SongPress Profile photo.
* Gravatar is no longer used anywhere: pictures come from SongPress Profiles.
* Fixes: the Pitch page script failed to load; a date field error on some pages.

= 0.72.260 =
* Lyrics: every saved change to the lyrics, chords and lyrics, or ChordPro is kept. "Earlier versions" in the editor shows each one with what changed, and "Bring this back" restores it.
* Writing help: under the lyrics, each line shows its syllable count, and Rhymes suggests rhymes for the word you pick.
* Search: press / or Ctrl+K (Cmd+K on a Mac), or tap Search, to find works, notes, sessions and people you can see.
* Share links: when someone plays a work from its share link, its writers get a notification (at most once an hour per work).
* Sessions: "Split sheet" makes the split agreement from the session's writers and gives each one their signing link.
* Sessions: Stems downloads one WAV per track, all starting at bar 1, in a zip.
* Sessions: cut, copy and paste regions (Ctrl or Cmd + X, C, V). Paste goes at the playhead, on the selected or armed track.
* Sessions: take folders. A track with several takes shows a count; open it to pick which take plays. A new pass over the same spot plays and the takes it covers stay in the folder, muted. Split at the phrases (S) to use the best piece of each.
* Sessions: editing is non-destructive. Deleting or cutting a region, or deleting a track, puts the audio in the session's Pool, where you can put it back on any track. Only "Delete for good" in the Pool removes a file.
* Profile: writers see where their money comes from, by source, and what has been paid to them.
* Phone: the app works offline. Pages you open (lyrics, charts, works) are kept on the device, and "Save offline" on a Radio playlist keeps its songs and their pages. A bar says when you are offline.

= 0.72.259 =
* Phone: Writers and above get "Edit lyrics and notes" on a work they can edit. It opens a full-screen editor for the lyrics, chords and lyrics, ChordPro and notes, with Save and Cancel. If someone else saved the same part meanwhile, your text is kept and you choose.
* Sessions: Delete is now Archive. An archived session leaves the list and its link stops working; Managers find it under Archived sessions to bring it back or delete it for good.
* Sessions ask the server less often when you are alone and idle (every 5 seconds instead of every 1.2), and "who is here" is written every 8 seconds instead of on every check. The MP3 encoder loads the first time something is saved, not with the page.
* Health > Activity log: choose how long the activity and usage logs are kept (forever by default).
* Deleting the plugin with "Delete all SongPress data" on now removes every SongPress table and setting (Media Library files and backups stay).
* Updates come only from the main branch; the update popup lists what changed since your version.
* The WordPress admin menu is one SongPress entry; old admin screens open the same screen in the app.
* The Notes map uses a copy of Leaflet inside the plugin instead of loading it from unpkg.com. The Art studio, Notes, app shell and profile picture scripts are now their own files, so browsers cache them.
* readme.txt keeps the latest changes; the full list is in CHANGELOG.md.

= 0.72.258 =
* Every pull request and every change to main now runs all of SongPress's tests on GitHub (PHP and JavaScript, including the Transcriber test), so a broken change shows up before it reaches your site.

= 0.72.257 =
* Sessions: the Interface menu names the system default plainly ("System default (AirPods)") so it is not mistaken for a separate device. If the browser cannot open the device you picked (unplugged, or in use by another app), Sessions now says so and names the device it is using instead, rather than quietly switching to the default mic. When the browser is listening to a different device than the menu shows, its name appears next to the menu.

= 0.72.256 =
* Sessions have a Starter button next to + Track. It lists the works whose status is Starter; pick one and its audio comes in on a starter track at the top, to write and record over. A session has one starter: picking another replaces it. A session with nothing recorded yet also takes the starter's tempo, time signature and key.
* The starter plays the work's own file. Deleting the starter track never removes that file from the Media Library.
* Database version 33 (marks the starter track).

= 0.72.255 =
* Session track icons are bigger: a large tile at the left of each track header.
* Pan is a knob: drag up or down, scroll, or use the arrow keys; double-click centers it. The volume fader is longer and thicker, in the track's color.

= 0.72.254 =
* Session tracks have icons. Click the icon left of a track's name to pick one: 16 built-in icons (vocals, backing, electric, acoustic, bass, keys, synth, drums, percussion, strings, brass, winds, audio, loop, effects, monitor), a picture you upload, or a photo from a person or band profile. With no icon picked, one is chosen from the track's name.
* Uploaded icons go into the Media Library and are offered again for every track in every session. Everyone in the session sees the same icons.
* Database version 32 (adds the track icon).

= 0.72.253 =
* Sessions has a cleaner studio design. The transport puts play, stop, record and loop together with a large bar and time counter in the middle, your interface and delay on the left, and tempo, Tap, time signature, key, click, drums and count-in on the right. Track headers are simpler: name, R/M/S, input, volume and pan. Each region and its waveform take the track's color. The playhead turns red while recording.
* The mixer is gone: each track's volume and pan are in its header.
* A "Lyrics and chat" button shows or hides the side panel, to give the tracks the full width.

= 0.72.252 =
* Sessions is now a recording studio (DAW) screen. A transport bar has play, stop, record, loop, click, count-in, a bar.beat and time counter, and the session's tempo, time signature and key (shared with everyone). Tracks are stacked as lanes on a bars-and-beats ruler, with a header for each one: name, arm (R), mute (M), solo (S), volume and pan, and a level meter. There is also a mixer with a strip for each track and a master fader.
* Regions (takes) show their waveforms. Drag one to move it, including onto another track, and drag its edges to trim it. Moves snap to the beat or the bar; hold Alt to place freely. S splits a region at the playhead. Zoom with the slider or with + and -. Drag along the ruler to set a loop.
* Each track picks its own input on your audio interface: In 1, In 2 and so on, or a stereo pair such as In 1+2. Arm several tracks and they all record at once, each from its own input (a stereo pair records a stereo take). Each person's choice is remembered on their own device. Recording uses one interface at a time.
* Lyrics, chat (with a count of new messages) and the session's details and people are tabs on the side. On a phone, they sit under the tracks.
* Tap tempo: press Tap (or T) and the whole screen becomes a tap pad. Tap in time with a mouse, trackpad or finger, and the tempo follows. Press any key when you're done.
* Drum loop: press Drums (or D) for a one-bar beat grid with real recorded drums (kick, snare, side stick, hi-hat, open hat, ride, crash, tom, floor tom: GMRockKit from the Hydrogen drum machine, GPL), with harder hits on the beats and the open hat cut by the closed hat. Pick a pattern (Rock, Rock on the ride, Four on the floor, Half-time, Hip-hop, Ballad, Waltz, 6/8) or make your own. It plays with the tracks and while you record, everyone in the session hears the same loop, and it goes into a bounce.
* Low latency: the browser's echo cancellation, noise suppression and auto gain stay off. The delay measurement now covers interfaces too (with a cable from an output to an input), and the screen suggests your interface's direct monitoring, so you hear yourself with no delay.

