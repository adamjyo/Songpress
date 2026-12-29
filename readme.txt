=== SongPress ===
Contributors: adamjyoo
Tags: music, songs, songwriting, catalog, lyrics
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.72.372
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

= 0.72.372 =
* New on Upload / Download: Registration files. SongPress fills in The MLC's and SoundExchange's own forms with your released songs, for you to upload yourself.
* It shows what each song is missing first, such as an IPI number or an ISRC, with a link to add it.
* For ASCAP, which has no file upload for a writer that we could find, each song gets a sheet to copy from, in the order of its form.
* Once a file is uploaded, one press marks its songs In progress. The Publishing guide links to all three.

= 0.72.371 =
* New: a release kit for DistroKid. Every song that isn't out yet has a Release button in the Works list. It asks which version when there is more than one, checks that nothing DistroKid asks for is missing, and lists every answer in the order of DistroKid's form, each with a Copy button.
* You sign in to DistroKid, drop in the files, paste the answers and submit. SongPress does nothing on DistroKid's site. What is yours to decide, such as language, explicit words, AI and its terms, is listed but never answered for you.
* From version 0.10.0 the SongPress app for Mac saves the kit in your Songwriting Archive. It asks for that folder once, finds the song by its number and the version's own folder in it, and offers the WAV that is there. The cover at 3000 x 3000 and the answers are saved beside it, and Show in Finder opens the folder with the files selected. Choose SongPress > Check for Updates… to get that version.
* When the version's folder has no WAV, you pick one from the song's folder or add one. A copy with the version's details in it goes in the version's folder. Nothing that is already in your archive is changed, renamed or moved.
* Publishing guide: a Release it step, between registering with your society and adding the ISRC, opens the kit. The Release section in the editor links to it too.
* Album art: covers are now saved at 3000 x 3000.

= 0.72.370 =
* New: the Publishing guide, in the menu beside Registrations. It asks eight short questions, then shows for every finished or released song the one thing to do next, so songs get registered and paid. The free steps come first.
* Joining: a walk-through for ASCAP, BMI, The MLC, SoundExchange, your own publishing name and societies in other countries. Each says who it is for, what it costs, what to have ready and what to do. Joining, signing, ID checks, tax and bank details and paying are always yours to do, on their own site.
* Writers: choose a society for each writer, or say that they have none or that you don't know. A song goes to your own society when you wrote on it, otherwise to the first writer's.
* Copyright in plain words: a song is protected for free once it is written down or recorded, registering it is optional, and what it costs if you want it. It is never listed as something still to do.
* On a song, Publishing now shows its next step, with a link to all its steps and its details ready to copy into a form. I've sent it marks the same In progress that Registrations has.
* First set-up: Other opens a box for a society that is not in the list, and IMRO is added. The questions of the guide follow.
* Nothing in your catalog changes by itself. The songs, writers and registrations you have are read as they are.

= 0.72.369 =
* Suno is an AI tool, not a performer. Once, after the update, it is taken off as performer, writer, publisher and artist on works and versions, and off your lists of artists, people and publishers. Nobody is put in its place, so a version it stood on alone has no performer. SongPress makes a backup first, and changes nothing if the backup can't be made.
* It isn't added again: not from an audio file's name, a session, a form or an import. An audio file named with Suno still fills in the tempo, key and genre, and keeps its name. If you type Suno where a person or a company goes, a short note says why it isn't listed.
* Works where Suno has a share of the money are left for you, because taking it off changes who gets paid. Settings, Health lists what was taken off and what is left, with a button that takes Suno off the rest and works the money out again. It makes a backup first, and payments you already recorded stay.

= 0.72.368 =
* Backups: copies now go to your Mac by themselves. From version 0.9.0 the SongPress app for Mac fetches every backup it does not have while it is open, about once an hour and right after a new one is made. They go in the SongPress Backups folder in your home folder, readable only by you. Choose SongPress > Check for Updates… to get that version.
* A new backup is made when the newest is about a day old and the app asks, so there is a fresh one every day you use SongPress.
* Health, Backups shows when the last copy was made and on which Mac, and Health's checks have a line for it. It says so when there is no copy yet, or none for 3 days. Each backup that is also on a Mac is marked.
* Two buttons in the app: Copy to this Mac now, and Show in Finder. Both are also in the SongPress menu.
* Use a copy from your Mac: puts a backup back in the list on the server, where you can restore it or bring back one work from it. The whole file is checked first, and it is kept at least a week.
* What a backup holds, and what it does not, is written there: audio and pictures in the Media Library, statement files and their lines, the activity log, song history and settings are not in it. Only Managers can fetch or add one, as with Download.

= 0.72.367 =
* Registrations, SoundExchange: a box takes the catalog file that SoundExchange gives a rights owner (a CSV). SongPress matches it to your works by ISRC and first shows how many it would mark, and which ISRCs in the file are on no work here. One press then marks the matches Registered, with SoundExchange's own number (the SXID) as the reference.
* What you wrote stays: a recording marked In progress is only changed if you tick that box, and a reference number, a note or a day already there is never replaced. A recording that isn't in the file is left as it is.
* The file is about the rights owner's side only, and the screen says so: the featured artist registers separately. Songs and money are not touched, and the payee number in the file is not kept.

= 0.72.366 =
* Works: each field can be edited where your list has it ticked: on the original work, on a version, or on a Unique version. What you enter carries down to the versions and never back up, apart from what they share.
* Shared both ways between the original work and its versions that are not Unique: writers, publishers and their shares, lyrics, chords and charts, the ASCAP, ISWC, BMI, MLC, CCLI and copyright numbers, and their dates. Change them on either and the others have it. When shares change this way, songwriter money already loaded is split again by them, as it is when you change them on the original.
* A Unique version follows each of those until you change it there. From then on that one item is the version's own, and nothing it changes goes back to the original. Registrations stay one status per song.
* Release: genre, key, tempo and time signature are each version's own. A version has the original's until you change it there, with no need to tick Unique. The key of a version's chord sheet is the version's.
* Title, other titles and the date written are changed on the original work only, and a version's serial number is given to it. Boxes that can't be changed where you are have a dashed outline. The story of a Unique version is the original's. The Style box is off the screens, and what was in it is kept.
* Once, after the update: a key, tempo or time signature that 0.72.350 replaced on a version goes back, unless you have changed it since. SongPress makes a backup first, and changes nothing if the backup can't be made.
* Once, after that: versions made before this take the original's writers, words, publishers and numbers. What only a version had goes to the original first, and a blank on the original never clears a version. Another backup is made first. Settings, Health, Versions sharing one set with their original lists each version and what it had before.
* A new version starts with the original's performers. Performers on versions you already have are not changed.
* Work editor: when another save of the same work is still finishing, the page tries again by itself.

= 0.72.365 =
* Registrations has a SoundExchange list. SoundExchange pays for recordings, not songs, so every ISRC has its own line there: not filed, in progress or registered, with the days, a reference number and a note. The other registries still have one status for the whole song.
* Tick several recordings, or the whole page, to mark them all at once. If the ISRC moves to another version, its status goes with it.
* A version's Release section shows where its recording stands beside the ISRC, and a press opens its line. Released versions with no ISRC are listed too, since they can't be filed until they have one.
* Everything starts as not filed. Songs, ISRCs, the other registrations and all money stay exactly as they were. The list is in SongPress backups, and it can be saved as a CSV with the other downloads.

= 0.72.364 =
* Agreements: a signed agreement is marked Out of date when the song's writers or shares have changed since, and its screen says what changed: who was added, who is gone, whose share moved. On a publishing agreement the publishers count too. What people signed is kept word for word, and nobody is emailed.
* Agreements lists the ones out of date first, each with a Make a new one button. The mark goes when the song matches again, or when everybody has signed the new one.
* One signature is enough to be marked, and then SongPress says not to send the links that are left. One that nobody has signed says Song has changed, and is not counted.
* No false alarms from 50 and 50.00, capitals, spaces or a different order, or from a person renamed in People. An agreement whose song is gone, or whose writers can't be read, says Can't be checked.
* Agreements is back in the menu, under More, with the number out of date. There was no link to it in the app any more.

= 0.72.363 =
* Registrations: a new button, Nothing received yet, lists your released songs with no money so far from MLC, from ASCAP, or from either, on the statements you have loaded. Each song is listed once, with all its versions counted together, and opens from its line. Its registration shows beside it, with what to do next.
* A song too new to have been paid is listed apart, with the first statement to look for it on. A song whose writers and publishers all belong to another society isn't counted as missing from ASCAP. Songs taken down are left out.
* When a statement has money under the song's code, or a title almost the same as the song's, that isn't counted for it, or another song has the same title, the list says so. It also says how many statement titles match no song.
* The list only shows. It changes nothing and registers nothing.

= 0.72.362 =
* Release: a cover's mechanical license can have an end date. The button for it shows on a version once a license is noted, the date can stay empty, and the notes you have stay as they are. Like the license, it belongs to that version alone: a new or duplicated version starts without one, and it never goes onto the original work.
* Cover licenses, a new page under More once a version has a license: what has ended, what ends in the next 60 days, what ends later, and licenses with no end date. The number on it is how many have ended or end soon.
* Notifications gets a notice 60 days before a license ends, 14 days before, and once it has ended, each only once. Several on one day make one notice, and a new date starts over. A license with no end date gets none.
* Merging versions never puts one license's end date on another license. The Works CSV has the date in a last column, license_end_date.

= 0.72.361 =
* Money and People: a Summary button for each person opens one page to print or save as a PDF. It shows what they earned, what you paid them and what is still owed. Choose a quarter, a year or all time at the top, or another person.
* The page lists the money by where it came from, by quarter for a year and by year for all time, and each payment with its date. A payment counts in the quarter it was paid for, even when it was sent later, and the page says so.
* The figures are the Money screen's own. Only people who may open Money can open a summary: Managers and Administrators. Nothing is sent to anyone.

= 0.72.360 =
* Media: a picture used in an album art project now counts as in use. It says "Used in an art project", is left out of "Not used anywhere", and can't be deleted there. This covers every picture on the project, hidden layers too, and its finished picture.
* The same goes for pictures kept in the art tool as saved elements, band logos and templates. To let one go, take it out of the art tool first.

= 0.72.353 =
* Work editor: each version now says, in one small line at the top of its Release section, what is still needed for release: ISRC, cover art, audio, performing artist, genre, release date, and writers' splits that add up to 100%. When nothing is missing it says that. The line changes as you fill things in.
* An outside cover is asked for its mechanical license instead of the writers' splits. A co-published version is also asked for its publishers, and for their shares to add up to 100% once each has one.
* A version that is already out says so, and lists only what is not in SongPress. A version that was taken down, and an original work, show no such line.
* It is only a note. It never stops a save, and it changes nothing in a work.

= 0.72.352 =
* Works: an original work keeps the UPC and DistroKid numbers it holds when you save it. A version that became the original (0.72.345) had kept them, but the next save of its page took them off. They have no box of their own there: the page lists them under Release information on this work, and only Remove release info takes them off.
* New release numbers still go on a version, not on the original. An original that was copied from a version with an ISRC has none, as before.
* Once, after the update: numbers that a save had already taken off are put back. SongPress reads them from the backup it made before the originals, or from the work's history, and makes a new backup first. It changes nothing if that backup can't be made. A number you have since typed on a version of the same song stays there. Settings, Health, UPC and DistroKid numbers put back lists every work that got one, and names any it could not check.

= 0.72.350 =
* Once, after the update: no version in Works is marked Unique any more. SongPress makes a backup first, and changes nothing if the backup can't be made. It waits until every version that can have an original work has one, and leaves any that still have none as they are.
* A version then follows its original work's key, tempo, time signature, words, chart, writers and publishers. Where the original had none of these and a version did, the original takes the version's first, so nothing goes blank. Songwriter money on a version whose writers or shares change is split again by the original's. The same goes for versions that just got an original work.
* A version whose publishers are not the original's keeps them, as Publishers of this version in its Release section. It is not marked Co-published or Outside cover for you.
* Settings, Health, Unique turned off lists every version that changed. Each version's own screen keeps everything it held before, whole.

= 0.72.349 =
* Work editor: a version can be marked Co-published or Outside cover, in its Release section. Only the two buttons show until you use them.
* Publishers of this version: name, IPI, society (ASCAP, BMI and so on), share, the writers they publish, and who administers for them when it is somebody else. A new publisher joins your Publishers list.
* Outside cover: who owns the recording, and the mechanical license. Performing artist now takes a name that is not in the list yet: choose Someone new at the end of it.
* These are notes about that version. They do not change the original, do not tick Unique, and do not change how income is split. They show in the work's history and in the CSV export.

= 0.72.348 =
* Work editor: the Unique tick on a version now shows as a real checkbox beside Release, in the dark and light looks. A style meant for the text boxes had squeezed it to no width. It saves the moment you click it, and music keeps playing.
* A version is Unique only when you tick it. Saving, copying a version, a writing session, the phone editor, a transcribed chart and the one-time catch-up of 0.72.320 no longer tick it for you. Versions already ticked are not changed by this update.
* A version that is not Unique has its original work's key, tempo, time signature, words, charts, writers and publishers. The phone editor shows those words read-only there, and a session or a transcribed chart says to tick Unique first. Nothing typed is lost: a version's own words are kept under Earlier versions, and a blank on the original never wipes what a version has.

= 0.72.347 =
* Works: one ISRC, one work. If you type an ISRC another work already has, that number is not saved, and a note under the box names the work that has it, with a link. Everything else you typed is saved, and the work keeps its own number. Hyphens, spaces and small letters make no difference.
* Works: the same goes for Corrections and for bringing one work back from a backup: a taken number is left out, and the message says which work has it.
* Health: ISRCs on more than one work are listed as they are right now, with each work's sales. Press Keep it here on the right one: the number comes off the others, and its DistroKid sales and money go to that work. A backup is taken first.
* Once, after a backup: an ISRC typed twice on one work is kept once, and an original that shares its own version's ISRC gives it up to that version, with that number's sales. Health lists what changed. Every other repeat waits for you.

= 0.72.345 =
* Works: every version now has an original work. Once, after this update, SongPress takes a backup and then goes through the works that have versions but no original. A version without an ISRC becomes the original itself and keeps its audio, cover and release details. When every version has an ISRC, the lowest-numbered one is copied to make the original, without the release details, and the version stays as it is. If the backup cannot be written, nothing is changed and Health says so.
* Health: a list of every work this changed, with the number each version had before and the name of the backup.

