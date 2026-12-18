=== SongPress ===
Contributors: adamjyoo
Tags: music, songs, songwriting, catalog, lyrics
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.72.307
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

= 0.72.307 =
* Works list: going back from the editor returns you to where you were in the list again. Using Previous or Next in the editor, or deleting a work (which opens the next one), wrote your saved sort into the address, so the list no longer recognised itself and started at the top. The list now comes back with the row of the work you were last on where the row you opened was.

= 0.72.306 =
* Editor: Delete this work now shows that it is working. After the second click on the trash icon (or one click on Delete on the Versions tab) the button reads "Deleting… saving a backup first" and stays that way until the next work opens, instead of going back to a plain trash icon after four seconds while the delete was still running. Extra clicks while it runs send nothing more.
* Backups are much faster on a big catalog: each table is read page by page from the last row seen, instead of skipping rows from the start every time. Every delete takes a backup first, so deletes no longer wait about half a minute.
* Editor: a last autosave that arrives after its work was deleted no longer writes credits or other details for the deleted work.

= 0.72.305 =
* Updates are much smaller: seven Python packages (about 77 MB) that were added by mistake in 0.72.268 are gone, and package files can no longer be added to the plugin.
* Backups: a run of deletes no longer pushes out older backups. SongPress keeps the newest 12, the newest 5 that were not taken before a delete, and the last backup of each of the past 7 days. A backup taken before a delete names the work's serial number.
* Editor: the serial number on the Basics tab can no longer be changed by typing, so autosave cannot renumber a work by accident. Its Change button opens Versions > Change serial number.
* Money: bands spelled with different capitals or spaces (like "Adam is Dirt" and "Adam Is Dirt") are counted as one band in Bands and releases, using the band profile's spelling when there is one.
* Money: the people list is far lighter. Each payment has one edit button that opens the shared payment window, in place of its own forms and menus, so a page with years of payments loads much faster.
* People: a name that has a publisher or label profile, like a publishing company, is no longer listed as a writer.
* My songs: a login that is not credited on any works shows a note that points to "Be someone else's account" on the People page, which moves another login's works to it.

= 0.72.304 =
* Versions keep their own changes: editing a version (its lyrics, story, writers, publishers or label) no longer changes the original work or the other versions. A change on the original still reaches each version that had not been changed on its own; a version that has its own words or writers keeps them.
* Money: the cards at the top and Income and accounting now use the same figures. The top shows Income, all time (what your statements brought in), Paid to people and Still owed; Income and accounting shows Earned by people, Paid and Still owed, so Paid and Still owed match in both places. When people's shares add up to more than a stream's statements, a note says which stream, so double-counted money can be found.
* Money: in each person's quarter table a quarter with no income shows $0.00 in the Total row instead of an empty cell, so every row reads in the same columns; a quarter paid a cent short shows the amber partly-paid mark beside the cent still left, instead of a green check.

= 0.72.303 =
* New Calendar page in the side menu: a year of songwriting at a glance, one column per month and a row for each day, with the number of works written that day from each work's Written on date. A work counts once, however many versions it has; archived works are left out. Pick the year from the drop-down (each year shows how many works were written in it) or step with the arrows. Hover a day's number to see its works, and click one to open it in the editor. The top shows the works written that year, the days with writing and the busiest day, and how many works have no Written on date.

= 0.72.302 =
* New "Download the database" button on Settings > Upload / Download: saves every SongPress table, with all its rows, as one .sql file you can keep or load into MySQL with phpMyAdmin. Managers only.

= 0.72.301 =
* Corrections: the tick boxes show in Safari and the Mac app (they were squeezed to nothing), bigger and easier to see; the Value boxes are wider.

= 0.72.300 =
* Corrections: each version in the ISRC drop-down shows its ISRC (or "no ISRC"), status, release date and release title. Each code row also shows what the uploads say: the title and artist there, the quarters, how many lines, and what was paid.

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

