=== SongPress ===
Contributors: adamjyoo
Tags: music, songs, songwriting, catalog, lyrics
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.72.299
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

= 0.72.299 =
* New Settings > Corrections tab: everything Reconcile found in your uploads that your works lack, ready to fix. Codes (ISRC, ISWC, MLC song code, ASCAP work ID, CCLI number) can be edited before applying; an ISRC goes on the version you pick, or on a new Released version. Songs not in SongPress become a new work with their codes, or an Other title of the work number you type. Only ticked rows change, a backup is taken first, and each change is written to the work's history. Reconcile links to it.

= 0.72.298 =
* Load a whole folder on Reconcile: pick the folder with all your statements and works lists (subfolders too). SongPress tells each file apart by its columns and name (DistroKid, MLC, ASCAP and CCLI statements; ASCAP, MLC and CCLI works lists), sends the files a few at a time, fixes codes from the works lists, saves the money and reconciles, all with a progress bar. Files it cannot tell are skipped and listed; a quarter in a file name (2025 Q3) is used for PDFs and files without dates.
* CCLI works list (Reconcile step 5): CCLI's song number is taken as the right one; missing numbers are added and different ones corrected on every version. Titles CCLI lists under more than one number are listed as likely duplicates.
* New "In your uploads but not in SongPress": songs on any kept statement or works list that match no work (with where they were found, codes and money), and codes the uploads give a work that it lacks (ISRC, ISWC, MLC song code, ASCAP work ID, CCLI number). Nothing is added for you.

= 0.72.297 =
* Reconcile step 4 takes the works list from the MLC Portal (all works, CSV or TSV): song code, title, ISWC and ISRCs, kept whole like statements. It says what The MLC holds now, so the duplicate check covers works that never paid, and its ISWCs win over older statement lines. A new works list replaces the last one.

= 0.72.296 =
* Reconcile shows progress: loading statements, Rebuild from kept statements and Reconcile everything run step by step (one source quarter at a time, then each check) with a progress bar, the step being done, and time left. Uploads show how much of the files has been sent. If a run stops, Reconcile offers Continue.
* ISWCs from your ASCAP works list (Reconcile, step 3): load the Works export from ASCAP Member Access. ASCAP's ISWC is taken as the right one: works without one get it, works with a different one are corrected on every version, and the ASCAP work ID is filled in where missing (backup first). Titles not found, and ASCAP titles used by more than one work, are listed. The list is kept whole like statements.
* The MLC message also asks to correct the ISWC on the song code that is kept when it differs from SongPress's.

= 0.72.295 =
* Statements are kept whole: every line of every DistroKid, MLC, ASCAP and CCLI statement you load is stored with all of its columns (also ones SongPress does not use yet), its file name and line number, and the file itself is kept in SongPress's private folder. Loading a quarter again replaces that quarter's lines.
* Reconcile has "Rebuild from kept statements": it redoes the money from the stored lines, as if every statement were loaded again, then reconciles. No re-uploading after fixing titles, ISRCs or Other titles. The Reconcile table shows how many lines each source keeps.
* Statement columns with a repeated or blank header, and cells past the header row, are no longer dropped.

= 0.72.294 =
* New Settings > Reconcile page. Step 1 loads statements again, several files at once (pick the source, choose all its files); each quarter replaces what that source held, so reloading everything is safe. Step 2, Reconcile everything, takes a backup and runs every money check on the whole catalog: DistroKid lines to the work holding their ISRC, ISRCs learned by versions, songwriter money for another song's title to Misc income, leftover versions merged into their release. Then it lists what is left for you.
* Duplicate works at The MLC: MLC uploads now keep each line's MLC Song Code and ISWC. Reconcile lists works that appear under more than one song code (same ISWC, or the same SongPress work) and codes whose ISWC is missing or differs from SongPress, with a ready-to-copy message to The MLC saying which code to keep, which to merge and which ISWCs to correct. Reload your MLC statements once to fill it.
* Statement uploads on Upload / Download also take several files at once; their lines load together, so files for the same quarter add up.
* The old catalog file import (S&P Catalog .sqlite) is removed: the Import screen, the setup step, the whole-database loader and the importers behind them. Data already brought in stays in the database.

= 0.72.293 =
* Leftover versions are cleaned up once on update (backup first): a version with money but no ISRC, no store lines, no audio and no edits, in a song where exactly one other version is the release, is merged into that release (0013-02 into 0013-01): its money moves over and it is deleted.

= 0.72.292 =
* Statement uploads keep the song title each statement used on people's lines, so the Money tab's "Song titles on the statements" and the Misc income check see the real statement titles from now on (before, they saved the work's own title).

= 0.72.291 =
* Misc income: songwriter money (MLC, ASCAP, CCLI) credited to a work whose title is not the song named on the statement is taken off that work and kept as Misc income, so it still counts in your totals but belongs to no work. On update, once (backup first), from the statement titles already saved; then on every upload, a line whose ISRC points to a work with another title goes to Misc. Settings > Health shows Misc income by source and what was taken off which work. People's paid shares are not changed.

= 0.72.290 =
* Settings > Health lists the songs on MLC, ASCAP, CCLI and DistroKid statements that are not in SongPress, by source with their money and quarters (MLC open first). It covers statement uploads from now on, and lines from the old catalog file whose song title matched no work. Once a song is added (or the title is put under Other titles on the right work), old lines link to it, and uploading that statement again counts the money.

= 0.72.289 =
* ISRCs are now the rule for sales money. On update, once (backups first): a version 0.72.285 made for an original's ISRC is merged into the version whose DistroKid sales already carry that ISRC (0013-02 into 0013-01), money, codes and links moving over. Then every DistroKid line goes to the work holding its ISRC, with its money and people's shares; a version with no ISRC gets the one on its sales; an original's lines go to its only version without an ISRC. ISRCs on DistroKid statements that no work holds, and ISRCs typed on more than one work, are listed on Settings > Health under ISRC check, with a Check ISRCs now button. The check also runs after every DistroKid statement upload.

= 0.72.288 =
* Song editor: a new Money tab (for people who may see money) shows where a work's money came from: totals by source and by quarter, the song titles the statements used, and each DistroKid store line with its ISRC. A DistroKid line whose ISRC no version of the song has is marked in red: it was matched by title alone.

= 0.72.287 =
* Works list: a work whose status is Taken Down shows Taken Down in red, even when it has a release date or an ISRC. Before, its release date made it show Released.

= 0.72.286 =
* Songwriter royalties (MLC, ASCAP, BMI, CCLI) stay on the original work. They are the song's own money, matched by title, not a release's. 0.72.285 had moved them onto versions as if they were sales, and made a new version for money alone (like 0013-02). On update, once (backup first): those royalties go back to their original, and a version 0.72.285 made that is then left with no ISRC, no money and no edits is removed (what it held is kept in the original's history). Only DistroKid sales money now counts as a release's money. An original with its release info removed shows its versions' income plus its own royalties.

= 0.72.285 =
* Original works (NNNN) no longer hold release information or money. On update, once for the whole catalog (a backup is taken first, then it works through the catalog a batch at a time): an original's own ISRC that no other work has becomes a new version holding that release (album, dates, cover, ISRC, UPC, DistroKid, links, marked Released), and the money recorded on the original moves to it. An ISRC another work already has is not duplicated; it is only taken off the original, and the original's money goes to the version in the family with that ISRC. Then the original is cleared: no cover, and its income is the total of its versions. The Remove release info button does the same for one work, and its list now shows any money recorded on the original. Totals are in the Activity log.

= 0.72.284 =
* Song editor: a version can have writers of its own (rare: a cover of an outside song). Under Writers in a version's People and splits, tick "This version has its own writers": its writers and publishers stop following the other versions, so you can change them there alone, and changes on other versions no longer reach it. Lyrics, label and everything else stay shared. Untick to take the work's shared writers again. A duplicate of such a version keeps its own writers.

= 0.72.283 =
* Covers are no longer borrowed: a work shows only its own cover (no more showing another version's cover or an Art studio picture), so only releases have covers. Released versions (a release date, Released status, or an ISRC) that were showing their original work's cover get that cover saved on them once, so they keep it. Removing release info from an original gives its cover only to released versions. The editor's borrowed-cover note from 0.72.282 is gone.

= 0.72.282 =
* Works list: coming back from a work (its page or the editor, by the Back button or the browser's back) puts the list where it was, scrolled to the same place, with the work you opened briefly outlined.
* Song editor: a version with no cover of its own now shows, faded, the cover the Works list shows for it (another version's, or an Art studio picture), with a note saying where it comes from. Drop a picture to give it its own.

= 0.72.281 =
* Original works (NNNN) can have their release information removed: the editor's Release section lists what an original still holds from the old catalog (album, release date, cover, ISRC, links) with a Remove release info button (click twice). Afterwards the original shows no cover (the faded SongPress logo) and its Works list income is the total of its versions (-01, -02 ...). A version that was showing the original's cover keeps it, and when there is only one version, what it is missing moves onto it. Everything removed is written to the work's history.

= 0.72.280 =
* Sessions: "+ Track" is now "+", with a Duplicate track button beside it (copies the track you last clicked, or the selected region's track: its look, level and every region, over the same files). Duplicate track is also in the track's right-click menu.
* A starter's track is named after its audio file's full name (e.g. "0005-02 The Mystery Is Me 2008 Suno (106bpm) G (Punk)"); hover a track name to read all of it.
