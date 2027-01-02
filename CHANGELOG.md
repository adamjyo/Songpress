# SongPress changelog

Every version, newest first. readme.txt keeps only the latest twenty.

## 0.72.394
* Settings has a Tools tab. Reconcile, Corrections, Merge songs and Fix numbers are on it, in a row under the Settings tabs, and no longer have a tab each. Later tools that put something right go there too.
* Each tool works as before, and links to it still open it. You see only the tools you may open, and no Tools tab when there are none.

## 0.72.393
* Settings > Front-end pages lists SongPress once. The second line, marked Missing, was left over from the old /app address, and Create any missing pages no longer makes a page for it.
* /app and /desktop still open SongPress, and so do old phone Home Screen icons made from them. A page already at one of those addresses stays where it is.

## 0.72.392
* Settings has a new page, Register: every song that still misses its ASCAP, BMI, ISWC or MLC number, released songs first, 50 to a page. CCLI is not on it.
* Each song has boxes for the ASCAP, BMI and ISWC numbers with one registration date and one tick, and a box for the MLC number with its own date and tick. Ticked means it was registered that day; the number can come later. Ticking without a date puts today in.
* A number typed there goes into the work itself, and its versions and Money follow as they do from the editor. When all four numbers are in, the song leaves the list.
* The ticks and dates are the ones SongPress already had: the ASCAP date and MLC date in the editor, and In progress on Registrations.
* Buttons show only the songs with no ASCAP, BMI, ISWC or MLC number, the ones where only BMI is missing, and the ones that are registered and wait for a number. Entries without a title are kept apart.
* A number that can't be right is not saved, and a number another song already has is asked about first.

## 0.72.391
* The name you pick for a writer, performer, producer or publisher is the one that is saved. On a new person, going through the list by typing could show one name and save the name just before it: Emily Schatz became Eden Viles after Done. The list kept its places wrong for a moment, and the Mac app was not told about the second name.
* Done now always takes the name the list shows, and so does leaving the page.

## 0.72.390
* When you change a work, Money follows by itself. People and shares already did that in the save. Now a changed title, Other title, ISRC, or ASCAP, MLC or CCLI number does it too: the kept statement lines that name the old or the new one are looked at again, for that song only. It happens a minute after the last save, or as soon as you open Money, Health or a song.
* A statement line only moves when it is certain which song it is for: one song has that number, that ISRC or that title. Otherwise it stays where it is. Money is never counted twice and never lost, and a deleted song's money stays out.
* Taking every performer or every writer off a song takes their lines out of Money. Before, the people you took off stayed there. Put them back and they are owed the same again. A song that never had anyone credited keeps what the old catalog had.
* Adding a song, an Other title or an ISRC for a song on Health's list of songs that are not in SongPress counts its money without uploading the statement again.
* The same goes for Fix numbers, the works lists on Reconcile and Merge songs, and their Undo.
* An MLC song code now finds the song when no ISRC or title does.
* Performer shares, Settings > Earnings and recorded payments are not touched, and nothing is worked out again for works you do not change.

## 0.72.389
* Money: the totals at the top right no longer print over each other. Each one is as wide as its own label and amount, and when the window is narrow or the text is large they go under the page title. The Writing calendar's totals do the same.

## 0.72.388
* Works > Bulk edit: the Show delete tick box is gone. Delete selected asks for a second click on the same button, and says how many songs are ticked. After four seconds, or when you tick something else, it starts over. Enter never deletes.
* One backup is made before all the ticked songs are deleted. Before, Delete selected made none. Without a backup nothing is deleted.
* A new song gets the lowest empty number, also one before the newest song. Songs, versions, archived songs and merged songs that Undo can bring back hold their number.
* A new song takes nothing over from a deleted song that had its number. Agreements on a song are found by the song, not by the number on them.
* A deleted song brought back from a backup gets its own number if it is still free, and otherwise the lowest empty one. The song that has the number now is not touched.

## 0.72.387
* The search on Works also finds songs by their numbers: ASCAP, ISWC, BMI, MLC, CCLI, copyright, ISRC, UPC and DistroKid. Type a number with or without its dots, dashes and spaces.
* At least five characters of the number are needed, so looking for a serial number still shows only that song. Words are searched as before.

## 0.72.386
* Money > Old MLC money lists the MLC money the old catalog had from before the first MLC statement: by song, with the quarters and the people, and what people have earned, been paid and are owed before and after. It opens from Money and from the songs behind the difference.
* One press takes it out, on people's side and on the songs' own. A backup is made first and nothing is taken out without one. There is an undo.
* Only quarters before the first statement that count as paid in full are in it, so what people are owed stays. Statements, other income, performer shares and settings are not touched, and nothing is taken out until you press it.

## 0.72.385
* A band's part of its DistroKid money is now what came in less what its performers were actually given for that song and quarter. Before, it was worked out from today's performer shares, so after a share or the default changed, the same money could go to a performer and to the band, and Money warned that people's shares add up to more than the statements.
* Nothing stored is changed: performers, writers, their shares and Settings > Earnings stay as they are. Only the part of the person who collects for a band is worked out anew, and it is never less than nothing.
* Changing a performer share or the default leaves what a band already got as it is, until that song's money is worked out again.

## 0.72.384
* Reconcile's message to The MLC asks for a merge only when the song codes are the same song: they are saved on one song in SongPress under one of its titles, or the title and the ISWC or ISRC both match. Before, songs that only shared an ISWC were merged too, and The MLC often has one song's ISWC on another.
* Different songs under one ISWC have a list of their own. The message asks The MLC to keep them apart, and says which song the ISWC belongs to and what the others should have.
* Codes saved on more than one song, and codes that may or may not be a duplicate, are listed on the page to check and stay out of the message. An ISWC that more than one of your songs holds is no longer sent as a correction.

## 0.72.383
* Settings has a Fix numbers tab. It loads a list of ISWC, ASCAP, MLC and CCLI numbers to put right: replace one, fill in a missing one, take one off, or add a second one.
* Every change is shown first, with what the song has now and what it becomes. A line that no longer fits its song is left out and says why, and a number another song would have too is never ticked for you.
* A backup is taken before the changes are made, versions follow their original, and the whole load has an Undo that leaves what was changed since as it is.

## 0.72.382
* Settings has a Merge songs tab, for the same song entered twice. It finds songs that share an ISWC, MLC, ASCAP or CCLI number, however the number is written, and merges the newer into the older. The older song keeps its number, title, writers and shares; a newer title spelled another way goes to its Other titles, and income, versions with their ISRC, links, notes and sessions move over.
* Pairs where something does not fit (a different title, another MLC number, only the MLC number the same, a version, words or a recording of its own) are listed apart, side by side, and are merged one at a time or not at all.
* A backup is taken before each merge, and each merge has an Undo that leaves what was changed since as it is.
* Corrections shows the closest song SongPress has beside each song it would add, by its numbers first, then by its title. A song whose number a work already has is not added again unless you say it is a new song.
* Corrections puts an MLC number under MLC and an ASCAP number under ASCAP when a song is in both lists.

## 0.72.381
* The pages that open to be printed have a Close button: Export catalog, Export selected, My Catalog, a work's PDF, a person's earnings summary and the printable agreement. It closes the page and shows SongPress behind it. When the page is the only window, it goes back to the screen you came from. It is not printed.

## 0.72.380
* The MLC's newer statement files load, the ones with a line for each work. They name no payment date, so SongPress takes the month paid from the newest usage month in the file, and the money goes in the quarter The MLC paid it.
* Each month of MLC money counts once, whether it comes in the newer file, the older detailed one or both. Loading one month leaves the quarter's other months as they are.
* When a load lowers a quarter's MLC money, or two files disagree about a month, the result says so with both amounts.

## 0.72.379
* CCLI's own CSV files load, the plain and the .normalized kind. Every line is checked as credits times credit value, and a statement that comes as a PDF and a CSV counts once. CCLI's manifest files are recognized and no longer named as unread.
* CCLI's Account Activity is read on your computer for which regions are still unpaid. Bank and address lines are never sent, kept or shown.
* Money from a CCLI region that has not paid yet shows on the song as an estimate in US dollars, marked est., with the original amount beside it. It is in no total and makes no shares for anyone.
* When such a payment arrives, type the dollars you received on Reconcile. It then counts as income and the shares are made from it. There is an undo.
* The estimate uses the European Central Bank's rate for the last day the statement covers. If SongPress cannot reach it, you can type a rate.
* Reconcile lists older CCLI money that no statement accounts for, with a button that removes it after a backup.

## 0.72.378
* ASCAP's own statement files load: the domestic and the international kind, writer and publisher. Songs are matched by ASCAP work ID first, then by title.
* CCLI's payout packages load as they come. Each Owner Statement is matched by CCLI song number first and must add up to its own total. The Earnings Summary, Account Activity and manifest files are recognized, not needed and never kept.
* The files for one quarter add up, also when they are loaded at different times, and the same statement counts once, whatever its name. DistroKid and MLC load as before.
* CCLI money in other currencies is listed on Reconcile with its currency and is not counted as dollars.
* A warning at the top of Reconcile, Money and Upload / Download names every statement file that was not read and why. It stays until the file is read or you dismiss it.
* New on Reconcile: Read the files already on the server. It reads the ASCAP and CCLI files SongPress kept from earlier uploads and shows what they hold before you save anything. A file SongPress cannot tell is now kept too, so a later version can read it.

## 0.72.377
* Deleting a work now takes its money off both sides, what the statements brought in and people's shares of it, so the two keep matching. Before, people's shares stayed behind. A work that was released and then taken down keeps all of its income: mark it Taken Down instead of deleting it.
* Bringing a deleted work back from a backup brings back people's shares too, not only the statement money, and never counts them twice.
* When people's shares add up to more than the statements, the message on Money has a new link, See the songs behind this. It lists each song with people's shares, statements, the difference and its likely reason. The list only shows figures and changes none.

## 0.72.376
* The Serial number box works on versions again, for Managers and Administrators. Type a new number and press Enter, just as on an original work.
* A number like 0012-04 makes it a version of 0012, and it takes that work's words, writers, publishers and publishing numbers. A Unique version keeps its own.
* A plain number like 0300 makes the version an original work of its own. It keeps its words, writers, publishers and numbers.
* A number that is taken is still refused, with a message beside the box.

## 0.72.375
* The ChordPro tool has a drop spot above the chart, in the works editor and on its own page. Drag in up to 3 pictures or a Pages file, and they are read into the chart just as with the Photo or file button. PDF and Word files work too.
* A file let go anywhere else in the tool is read the same way, and never closes the page or becomes the song's cover by accident.
* A page can no longer keep an old copy of SongPress's stylesheet, or of the ChordPro tool's own files, after an update.

## 0.72.374
* The works editor has two download icons: one on the cover saves the album art at full size, and one beside the play button saves the MP3. Files are named after the work, like 2546-01 Rest Awhile.mp3 and 2546-01 Rest Awhile cover.jpg.
* Each icon is there only while the work has that file. A file that is a link to another site opens in your browser instead.

## 0.72.373
* Sharing a song: the link shows the song's cover, and the SongPress logo when the song has no cover. Until now a song without one could show the WordPress logo.
* The shared page has SongPress's own small icon too, in the browser tab and when it is saved to a phone's Home Screen.

## 0.72.372
* New on Upload / Download: Registration files. SongPress fills in The MLC's and SoundExchange's own forms with your released songs, for you to upload yourself.
* It shows what each song is missing first, such as an IPI number or an ISRC, with a link to add it.
* For ASCAP, which has no file upload for a writer that we could find, each song gets a sheet to copy from, in the order of its form.
* Once a file is uploaded, one press marks its songs In progress. The Publishing guide links to all three.

## 0.72.371
* New: a release kit for DistroKid. Every song that isn't out yet has a Release button in the Works list. It asks which version when there is more than one, checks that nothing DistroKid asks for is missing, and lists every answer in the order of DistroKid's form, each with a Copy button.
* You sign in to DistroKid, drop in the files, paste the answers and submit. SongPress does nothing on DistroKid's site. What is yours to decide, such as language, explicit words, AI and its terms, is listed but never answered for you.
* From version 0.10.0 the SongPress app for Mac saves the kit in your Songwriting Archive. It asks for that folder once, finds the song by its number and the version's own folder in it, and offers the WAV that is there. The cover at 3000 x 3000 and the answers are saved beside it, and Show in Finder opens the folder with the files selected. Choose SongPress > Check for Updates… to get that version.
* When the version's folder has no WAV, you pick one from the song's folder or add one. A copy with the version's details in it goes in the version's folder. Nothing that is already in your archive is changed, renamed or moved.
* Publishing guide: a Release it step, between registering with your society and adding the ISRC, opens the kit. The Release section in the editor links to it too.
* Album art: covers are now saved at 3000 x 3000.

## 0.72.370
* New: the Publishing guide, in the menu beside Registrations. It asks eight short questions, then shows for every finished or released song the one thing to do next, so songs get registered and paid. The free steps come first.
* Joining: a walk-through for ASCAP, BMI, The MLC, SoundExchange, your own publishing name and societies in other countries. Each says who it is for, what it costs, what to have ready and what to do. Joining, signing, ID checks, tax and bank details and paying are always yours to do, on their own site.
* Writers: choose a society for each writer, or say that they have none or that you don't know. A song goes to your own society when you wrote on it, otherwise to the first writer's.
* Copyright in plain words: a song is protected for free once it is written down or recorded, registering it is optional, and what it costs if you want it. It is never listed as something still to do.
* On a song, Publishing now shows its next step, with a link to all its steps and its details ready to copy into a form. I've sent it marks the same In progress that Registrations has.
* First set-up: Other opens a box for a society that is not in the list, and IMRO is added. The questions of the guide follow.
* Nothing in your catalog changes by itself. The songs, writers and registrations you have are read as they are.

## 0.72.369
* Suno is an AI tool, not a performer. Once, after the update, it is taken off as performer, writer, publisher and artist on works and versions, and off your lists of artists, people and publishers. Nobody is put in its place, so a version it stood on alone has no performer. SongPress makes a backup first, and changes nothing if the backup can't be made.
* It isn't added again: not from an audio file's name, a session, a form or an import. An audio file named with Suno still fills in the tempo, key and genre, and keeps its name. If you type Suno where a person or a company goes, a short note says why it isn't listed.
* Works where Suno has a share of the money are left for you, because taking it off changes who gets paid. Settings, Health lists what was taken off and what is left, with a button that takes Suno off the rest and works the money out again. It makes a backup first, and payments you already recorded stay.

## 0.72.368
* Backups: copies now go to your Mac by themselves. From version 0.9.0 the SongPress app for Mac fetches every backup it does not have while it is open, about once an hour and right after a new one is made. They go in the SongPress Backups folder in your home folder, readable only by you. Choose SongPress > Check for Updates… to get that version.
* A new backup is made when the newest is about a day old and the app asks, so there is a fresh one every day you use SongPress.
* Health, Backups shows when the last copy was made and on which Mac, and Health's checks have a line for it. It says so when there is no copy yet, or none for 3 days. Each backup that is also on a Mac is marked.
* Two buttons in the app: Copy to this Mac now, and Show in Finder. Both are also in the SongPress menu.
* Use a copy from your Mac: puts a backup back in the list on the server, where you can restore it or bring back one work from it. The whole file is checked first, and it is kept at least a week.
* What a backup holds, and what it does not, is written there: audio and pictures in the Media Library, statement files and their lines, the activity log, song history and settings are not in it. Only Managers can fetch or add one, as with Download.

## 0.72.367
* Registrations, SoundExchange: a box takes the catalog file that SoundExchange gives a rights owner (a CSV). SongPress matches it to your works by ISRC and first shows how many it would mark, and which ISRCs in the file are on no work here. One press then marks the matches Registered, with SoundExchange's own number (the SXID) as the reference.
* What you wrote stays: a recording marked In progress is only changed if you tick that box, and a reference number, a note or a day already there is never replaced. A recording that isn't in the file is left as it is.
* The file is about the rights owner's side only, and the screen says so: the featured artist registers separately. Songs and money are not touched, and the payee number in the file is not kept.

## 0.72.366
* Works: each field can be edited where your list has it ticked: on the original work, on a version, or on a Unique version. What you enter carries down to the versions and never back up, apart from what they share.
* Shared both ways between the original work and its versions that are not Unique: writers, publishers and their shares, lyrics, chords and charts, the ASCAP, ISWC, BMI, MLC, CCLI and copyright numbers, and their dates. Change them on either and the others have it. When shares change this way, songwriter money already loaded is split again by them, as it is when you change them on the original.
* A Unique version follows each of those until you change it there. From then on that one item is the version's own, and nothing it changes goes back to the original. Registrations stay one status per song.
* Release: genre, key, tempo and time signature are each version's own. A version has the original's until you change it there, with no need to tick Unique. The key of a version's chord sheet is the version's.
* Title, other titles and the date written are changed on the original work only, and a version is given its serial number (from 0.72.376 a Manager can change it). Boxes that can't be changed where you are have a dashed outline. The story of a Unique version is the original's. The Style box is off the screens, and what was in it is kept.
* Once, after the update: a key, tempo or time signature that 0.72.350 replaced on a version goes back, unless you have changed it since. SongPress makes a backup first, and changes nothing if the backup can't be made.
* Once, after that: versions made before this take the original's writers, words, publishers and numbers. What only a version had goes to the original first, and a blank on the original never clears a version. Another backup is made first. Settings, Health, Versions sharing one set with their original lists each version and what it had before.
* A new version starts with the original's performers. Performers on versions you already have are not changed.
* Work editor: when another save of the same work is still finishing, the page tries again by itself.

## 0.72.365
* Registrations has a SoundExchange list. SoundExchange pays for recordings, not songs, so every ISRC has its own line there: not filed, in progress or registered, with the days, a reference number and a note. The other registries still have one status for the whole song.
* Tick several recordings, or the whole page, to mark them all at once. If the ISRC moves to another version, its status goes with it.
* A version's Release section shows where its recording stands beside the ISRC, and a press opens its line. Released versions with no ISRC are listed too, since they can't be filed until they have one.
* Everything starts as not filed. Songs, ISRCs, the other registrations and all money stay exactly as they were. The list is in SongPress backups, and it can be saved as a CSV with the other downloads.

## 0.72.364
* Agreements: a signed agreement is marked Out of date when the song's writers or shares have changed since, and its screen says what changed: who was added, who is gone, whose share moved. On a publishing agreement the publishers count too. What people signed is kept word for word, and nobody is emailed.
* Agreements lists the ones out of date first, each with a Make a new one button. The mark goes when the song matches again, or when everybody has signed the new one.
* One signature is enough to be marked, and then SongPress says not to send the links that are left. One that nobody has signed says Song has changed, and is not counted.
* No false alarms from 50 and 50.00, capitals, spaces or a different order, or from a person renamed in People. An agreement whose song is gone, or whose writers can't be read, says Can't be checked.
* Agreements is back in the menu, under More, with the number out of date. There was no link to it in the app any more.

## 0.72.363
* Registrations: a new button, Nothing received yet, lists your released songs with no money so far from MLC, from ASCAP, or from either, on the statements you have loaded. Each song is listed once, with all its versions counted together, and opens from its line. Its registration shows beside it, with what to do next.
* A song too new to have been paid is listed apart, with the first statement to look for it on. A song whose writers and publishers all belong to another society isn't counted as missing from ASCAP. Songs taken down are left out.
* When a statement has money under the song's code, or a title almost the same as the song's, that isn't counted for it, or another song has the same title, the list says so. It also says how many statement titles match no song.
* The list only shows. It changes nothing and registers nothing.

## 0.72.362
* Release: a cover's mechanical license can have an end date. The button for it shows on a version once a license is noted, the date can stay empty, and the notes you have stay as they are. Like the license, it belongs to that version alone: a new or duplicated version starts without one, and it never goes onto the original work.
* Cover licenses, a new page under More once a version has a license: what has ended, what ends in the next 60 days, what ends later, and licenses with no end date. The number on it is how many have ended or end soon.
* Notifications gets a notice 60 days before a license ends, 14 days before, and once it has ended, each only once. Several on one day make one notice, and a new date starts over. A license with no end date gets none.
* Merging versions never puts one license's end date on another license. The Works CSV has the date in a last column, license_end_date.

## 0.72.361
* Money and People: a Summary button for each person opens one page to print or save as a PDF. It shows what they earned, what you paid them and what is still owed. Choose a quarter, a year or all time at the top, or another person.
* The page lists the money by where it came from, by quarter for a year and by year for all time, and each payment with its date. A payment counts in the quarter it was paid for, even when it was sent later, and the page says so.
* The figures are the Money screen's own. Only people who may open Money can open a summary: Managers and Administrators. Nothing is sent to anyone.

## 0.72.360
* Media: a picture used in an album art project now counts as in use. It says "Used in an art project", is left out of "Not used anywhere", and can't be deleted there. This covers every picture on the project, hidden layers too, and its finished picture.
* The same goes for pictures kept in the art tool as saved elements, band logos and templates. To let one go, take it out of the art tool first.

## 0.72.353
* Work editor: each version now says, in one small line at the top of its Release section, what is still needed for release: ISRC, cover art, audio, performing artist, genre, release date, and writers' splits that add up to 100%. When nothing is missing it says that. The line changes as you fill things in.
* An outside cover is asked for its mechanical license instead of the writers' splits. A co-published version is also asked for its publishers, and for their shares to add up to 100% once each has one.
* A version that is already out says so, and lists only what is not in SongPress. A version that was taken down, and an original work, show no such line.
* It is only a note. It never stops a save, and it changes nothing in a work.

## 0.72.352
* Works: an original work keeps the UPC and DistroKid numbers it holds when you save it. A version that became the original (0.72.345) had kept them, but the next save of its page took them off. They have no box of their own there: the page lists them under Release information on this work, and only Remove release info takes them off.
* New release numbers still go on a version, not on the original. An original that was copied from a version with an ISRC has none, as before.
* Once, after the update: numbers that a save had already taken off are put back. SongPress reads them from the backup it made before the originals, or from the work's history, and makes a new backup first. It changes nothing if that backup can't be made. A number you have since typed on a version of the same song stays there. Settings, Health, UPC and DistroKid numbers put back lists every work that got one, and names any it could not check.

## 0.72.351
* Works: when a version is released under another title, that title is added to its original work's Other titles, on a line of its own. Capitals and extra spaces make no difference: a title that is already the work's title or in Other titles is not added again. Nothing is ever taken out of Other titles, and what you typed there stays as it is.
* A title goes in about a minute after you stop typing it, or right away when you open the original. While the original's page is open it waits up to half an hour, so that page can still save. A title you take out of Other titles stays out, unless a version's release title changes.
* Once, after the update: the same for every version already in Works. SongPress makes a backup first, and changes nothing if the backup can't be made. Settings, Health, Release titles added to Other titles lists every work that got one, and marks a title another work has too.
* Search in Works finds the original by these titles, and a royalty statement line with no ISRC that uses one now finds the work. A work with that very title still comes first.

## 0.72.350
* Once, after the update: no version in Works is marked Unique any more. SongPress makes a backup first, and changes nothing if the backup can't be made. It waits until every version that can have an original work has one, and leaves any that still have none as they are.
* A version then follows its original work's key, tempo, time signature, words, chart, writers and publishers. Where the original had none of these and a version did, the original takes the version's first, so nothing goes blank. Songwriter money on a version whose writers or shares change is split again by the original's. The same goes for versions that just got an original work.
* A version whose publishers are not the original's keeps them, as Publishers of this version in its Release section. It is not marked Co-published or Outside cover for you.
* Settings, Health, Unique turned off lists every version that changed. Each version's own screen keeps everything it held before, whole.

## 0.72.349
* Work editor: a version can be marked Co-published or Outside cover, in its Release section. Only the two buttons show until you use them.
* Publishers of this version: name, IPI, society (ASCAP, BMI and so on), share, the writers they publish, and who administers for them when it is somebody else. A new publisher joins your Publishers list.
* Outside cover: who owns the recording, and the mechanical license. Performing artist now takes a name that is not in the list yet: choose Someone new at the end of it.
* These are notes about that version. They do not change the original, do not tick Unique, and do not change how income is split. They show in the work's history and in the CSV export.

## 0.72.348
* Work editor: the Unique tick on a version now shows as a real checkbox beside Release, in the dark and light looks. A style meant for the text boxes had squeezed it to no width. It saves the moment you click it, and music keeps playing.
* A version is Unique only when you tick it. Saving, copying a version, a writing session, the phone editor, a transcribed chart and the one-time catch-up of 0.72.320 no longer tick it for you. Versions already ticked are not changed by this update.
* A version that is not Unique has its original work's key, tempo, time signature, words, charts, writers and publishers. The phone editor shows those words read-only there, and a session or a transcribed chart says to tick Unique first. Nothing typed is lost: a version's own words are kept under Earlier versions, and a blank on the original never wipes what a version has.

## 0.72.347
* Works: one ISRC, one work. If you type an ISRC another work already has, that number is not saved, and a note under the box names the work that has it, with a link. Everything else you typed is saved, and the work keeps its own number. Hyphens, spaces and small letters make no difference.
* Works: the same goes for Corrections and for bringing one work back from a backup: a taken number is left out, and the message says which work has it.
* Health: ISRCs on more than one work are listed as they are right now, with each work's sales. Press Keep it here on the right one: the number comes off the others, and its DistroKid sales and money go to that work. A backup is taken first.
* Once, after a backup: an ISRC typed twice on one work is kept once, and an original that shares its own version's ISRC gives it up to that version, with that number's sales. Health lists what changed. Every other repeat waits for you.

## 0.72.345
* Works: every version now has an original work. Once, after this update, SongPress takes a backup and then goes through the works that have versions but no original. A version without an ISRC becomes the original itself and keeps its audio, cover and release details. When every version has an ISRC, the lowest-numbered one is copied to make the original, without the release details, and the version stays as it is. If the backup cannot be written, nothing is changed and Health says so.
* Health: a list of every work this changed, with the number each version had before and the name of the backup.

## 0.72.344
* Art studio: it opens on the work you came from. After making art for one work, the next work's art tool could still show the last work's serial.
* Art studio: from a work, any project you open is for that work. Another work's project opens as a copy, without the question that used to come first, so that work keeps its own project and cover. To change that work's own art, open the art tool from it.

## 0.72.343
* Art studio: Google pictures now come from Nano Banana 3, about 3.7 cents a picture. Google plans to stop the model used before it on March 15, 2027. Your key and the three square pictures per press stay the same.
* Art studio: when Google is slow, a press stops after two minutes and keeps the pictures it has already made.

## 0.72.342
* Art studio: Save project now says that the work's cover was not changed, and that Apply to serial puts the art on it. It used to say only "Saved."
* Art studio: Apply to serial on an original work with no release of its own no longer says that the cover was set. It says that the cover goes on one of its versions.
* While a song plays, what a page brings into view stops above the player bar instead of behind it.

## 0.72.341
* Work editor: Publishers, Writers, Performers and Producers show only the people who are there, each on a card with their picture or initials and the IPI and share they have, and an Add button. A group with nobody in it is just its name and the button; no more blank fields.
* Click a card to change the person, IPI or share, or to remove them. Add opens one empty card, and closing it without a name leaves nothing behind. Changes save as before. Writers, Performers and Producers sit side by side, blue still means this version only, and a version that follows the original shows its people without buttons.
* Changing a person in a row now takes the new person's own IPI instead of keeping the last one's, and the last publisher or writer on a Unique version can be removed.

## 0.72.339
* Art studio: Apply to serial sets the cover in one press. The second box, with Replace cover and Cancel, is gone. The message names the work that got the cover, a serial no work has is still refused, and pressing again while it works does nothing. The picture it replaces stays in the Media Library.

## 0.72.338
* Works: the Filter and columns buttons are now one, Filter & columns. Its panel has the filters, and under them the columns to show. Your saved columns stay as they were, and the number on the button still counts the filters that are on.
* Works: the Filter button, the list following the search box, and the explanations on the Registered badges no longer stop working when you come back to Works while a song plays in the player bar.

## 0.72.337
* Works: page numbers beside the arrows at the top right. Click a number to go straight to that page; the page you are on is gold. The dots between the numbers open a menu of the pages they stand for. Your search, filters, sort and Show count stay on.

## 0.72.336
* A new look for every page, dark blue with your gold accent: Bebas Neue for headings and labels, Archivo for titles and fields, IBM Plex Mono for lyrics and ChordPro, square corners and a blue band at the top of each page. Light mode, Large and Extra large text, tablet and phone follow it. The fonts come with the plugin.
* Menu: Works, Notes, Radio, Sessions, Money and Stats, then More with Calendar, Pitch, ChordPRO and App Usage. Your name is at the bottom and opens My page, Shortcuts, Settings and Log out; the notification bell is beside it.
* Works: one Filter button filters by status, writer, band, genre, year and registration, together with the search. The list follows as you pick, the filter stays when you open a work and come back, and Export catalog and Bulk edit use it.
* Works without cover art show a coloured tile with their first letters in place of the faded logo.
* Works editor: the versions are under the cover art, and the long help texts show only while you are in the field.
* Artwork: create is on the left and delete on the right. On a computer the tools on artwork, audio, credits, payments and expenses show on mouse over or with the Tab key; on a tablet or phone they always show.
* Money: each writer's card holds their payments inside its quarterly table, with a delete icon that takes two clicks. The separate list of payments is gone, and the + beside Paid records a payment.
* Phone: the Previous and Next buttons of the tour are no longer behind the bottom tabs, and the song card is no longer squeezed.

## 0.72.335
* Works editor: the audio under the cover art is one play button. The playhead and the time are gone from there, because the song plays in the player bar and on the Radio page, which have both. Dropping an audio file on the editor still adds or replaces it, and the trash button still removes it.

## 0.72.334
* Works editor: Lyrics, Chords and lyrics and ChordPro are three columns side by side, lined up and equally tall, each with its syllable line under it. The chord sheet stays full width below them. In a narrow window or on a phone they stay under each other. In its column Chords and lyrics scrolls sideways instead of wrapping, so chords stay over their words, and the letters in the three boxes are one size smaller (13 instead of 14) so more of a line fits.

## 0.72.333
* Works editor: Versions is now the list of versions and one row of buttons: Add a version, Duplicate version and Delete. The long explanations and the Serial number part are gone; the Serial number box in Basics has the same help beside it.
* Delete in Versions takes two clicks, like the trash icon at the top. The first click turns it red and says that a delete cannot be undone, and on an original work that its versions stay.

## 0.72.332
* Works editor: Notation is shorter. The Rhymes button, the Sections chips, Credits, All ChordPro directives and ChordPro reference are gone from under the boxes. The line that counts syllables stays. The ChordPro tool keeps its sections, credits and directives, and the phone editor and Sessions keep Rhymes.

## 0.72.331
* Works editor: an original work with no release of its own shows the empty cover art frame, the same as any other work without a cover, with the reason inside it. It used to show only a line of text. Covers still belong to versions, so a picture dropped on that work is not uploaded and the reason shows.

## 0.72.330
* The chord sheet preview can be typed in, and the code follows as you type; the code still changes the preview. It works in the ChordPro tool, under the ChordPro box in the work editor and in the Transcriber, in the Mac app too. Undo (Command-Z) goes back through both sides in order.
* Chords: click the chord row and add or take away spaces to move a chord. It lands on the letter nearest under it, past the end of the words when it is moved that far. Type a new chord in the row, or change a chord's name. A chord never jumps over its neighbour.
* Words, the title, section headings, comments and guitar tab can be typed in on the sheet as well. Return splits a line and Backspace joins two, and the chords go with their words. Lines nobody touches stay exactly as they were in the code.
* Bold, italic, underline, strikethrough, raised and lowered letters, bigger and smaller, four colors and two highlights: select words or a chord and use the small bar, or Command-B, Command-I and Command-U. They are saved as ChordPro's own markup, such as <b>loves</b>, and show in the preview, print, PDF, .html and on the web page. Plain text, lyrics and exports leave the markup out.
* Saving a work keeps ChordPro markup in its chart. It used to be taken out.
* A line is a hidden note only when # is its very first character, as chordpro.org has it. A line with a space before the # shows.
* The code box stays in view while a long sheet scrolls.

## 0.72.329
* Chord sheet: copyright lines follow chordpro.org's {copyright: year owner}. From work writes one {copyright} line for each publisher on the work, with the year from Written on (a full date gives its year), in place of any copyright lines typed in the chart. A version that follows its original work takes the original's year and publishers when it has none of its own. With no Written on date the line is the publisher alone; with no publisher, From work leaves the chart's own copyright lines as they are.
* The footer prints every {copyright} line, each with a © in front unless it already starts with ©, (c) or Copyright. A chart with no {copyright} line shows the work's own publishers and year. The publisher information in Settings > Chord sheet now prints only on a sheet with no copyright line.
* The work's CCLI song number prints in the footer under the copyright lines, as "CCLI Song # 1234567". From work writes it into the chart as {meta: ccli 1234567}, the standard's form for a name it has no tag of its own for, in place of a {ccli: } line; a plain {ccli: } still prints. With a number in both the chart and the work it prints once. No number, no line.

## 0.72.328
* Chords can be written as chord grids ({sog} … {eog}), with bar lines and repeats, and they move with the key. {image: …} shows a picture, and the font, size and colour tags change the look of titles, chords and words.
* {transpose: 2} moves the chords from there on, {capo} and {columns: 2} work as on chordpro.org, and {diagrams: off} or {no_grid} hides the chord diagrams. {new_song} starts another song in the same chart, on a new page.
* Down writes flats and Up writes sharps, as ChordPro does. The sharp and flat switch still has the last word. A second {key} further down is shown where the key changes.
* [*text] prints a note above the words, and a line that ends in \ goes on with the next one.
* {artist} is the performer and {arranger} has its own place in Credits. {subtitle} has a line of its own under the title and is no longer read as a writer. The ISWC is written {meta: iswc …}.
* Editing a chord shape keeps its finger numbers and the name it is shown by.
* Save .html is the chord sheet itself. Lyrics leave out tab, grids and code, and name the parts of the song.
* Transcriber: Verse, Chorus, Bridge, Intro and the rest become real sections ({sov: Verse 1} … {eov}) instead of comments, and {time} is written only when the work or the chart says what it is (it always wrote 4/4). Photo to ChordPro writes the same tags.
* ABC and LilyPond are gone from the section list, because SongPress cannot draw their notes. A chart that has them keeps them, and their code no longer prints as lyrics.

## 0.72.326
* ChordPro charts follow the ChordPro standard more closely, in the chord sheet, the plain text, the lyrics and the web page.
* Section headings written the standard way, {start_of_verse label="Verse 1"} or {sov: label="Verse 1"}, show as VERSE 1. The older {sov: Verse 1} still works.
* A tag SongPress does not know, or one written with a space ({title My Song}), no longer prints as a line of the song. Tags and sections meant for another instrument ({comment-ukulele: …}) are left out.
* Transposing a chart with Cb, E#, Fb or B# keeps those chords (they turned into [undefined]), and words in brackets such as [Chorus] or [Fine] are left alone.
* Guitar tab ({sot} … {eot}) prints as typed, in letters of one width, small enough for its column. It is never transposed and stays out of the lyrics.
* Every {copyright} line shows at the foot of the page, not only the last one.

## 0.72.325
* Chord sheet: the copyright lines are a footer, as in a Word document. Their last line ends 0.6 inch above the bottom of the paper on every page, wherever the lyrics stop, and they repeat on each page of a longer chart. The lyrics and chords stop above them and go on in the next column or on the next page, so nothing runs into them, also where {column_break} or {new_page} sets the columns. A footer of several lines keeps room for all of them. A single section too tall for a whole page makes that page longer rather than lose lines.

## 0.72.324
* Chord sheet: the copyright lines sit at the foot of the page, on screen and in print. Printing used to pin them to the window rather than the page, so on a short song they floated well above the bottom. On a chart of several pages they are on page one. They never cover lyrics: on a full page they follow the last line.
* ChordPro tags follow chordpro.org: one tag to a line. From work writes the top of the chart in the sheet's order: {title}, one {composer} per writer, {time}, {tempo}, then the chart's own {key}, with the chart's other tags after them as they were. An older chart gets this order the next time From work is pressed; the names on its {authors} line become {composer} lines, and none is lost.
* The Credits picker's Writer writes {composer: Name}, one line per person (it wrote {authors}). {authors}, {author}, {writers}, {writer}, {composer}, {lyricist} and {meta: composer Name} are all read as writers on the sheet.
* A line of tags typed as the sheet shows them, such as {time: 4/4} | {tempo: 76} | {key: G}, is read as those tags everywhere SongPress reads a chart, and .pro and Copy write it back one tag to a line, so other ChordPro programs read it.

## 0.72.323
* Print / Save PDF works in the SongPress Mac app (0.7.0): the work editor's chord sheet, the ChordPRO tool, exports and agreements open the Mac's Print window, where PDF > Save as PDF saves a PDF. The app ignored these buttons before. On an older app, the chord sheet's button says to update it (SongPress > Check for Updates…). A printed chord sheet is transposed the same as on screen.

## 0.72.322
* Stats: four totals at the top of the page, as on DistroKid's own stats page: streams over the last 365, 90, 30 and 7 days, with the change from the period before it on the last three. They come from the daily figures imported from the DistroKid stats page and count back from the latest day imported, which is named under them. A total with days missing says how many of its days are in, and shows no change.
* Stats: Plays and sales by month, Streams per day (latest 30 days) and Streams by service are gone. The chart still shows plays and streams by day, week, month and quarter, for each service.

## 0.72.321
* Chord sheet and From work: a version now takes the original work's key, tempo and time signature (set in its Basics since 0.72.320). A Unique version keeps its own and takes the original's only where it has none, so the third row (Time | Tempo | Key) and From work's {time} and {tempo} come back. When neither the work nor the chart has a key, the sheet shows the key the chords are in.

## 0.72.320
* Works editor: the original work now shows its Key, Tempo and Time signature in Basics. Every version follows them, and also follows the original's lyrics, chords and lyrics, ChordPro chart, writers and publishers, so the chord sheet heading of a version shows the original's key, tempo, time and writers.
* A Unique tick beside a version's Release heading makes that version independent: its key, tempo, time signature, words, charts, writers and publishers become its own, for a rewrite, another artist's cut or a leased song. Its performers, producers and release details were already its own. Nothing on a unique version reaches the original or the other versions, and changes on the original no longer reach it. Unticking it (after a question) takes the original's details again; its own words stay in the lyric history.
* On a version that is not unique, those details show greyed with a note to tick Unique, and the save never changes them. If the chord tool, a session or the phone editor gives a version its own words, chart, key or writers, it is ticked Unique by itself so the change stays on that version.
* The Versions list and the released versions on the original work mark unique versions with a Unique label.
* The older "This version has its own writers" tick is now part of Unique. Versions that had it ticked are unique.
* Once, on update: versions whose key, tempo, time signature, words, charts, writers or publishers already differed from their original's are ticked Unique, so nothing on them is lost (a backup is taken first). Every other version takes the original's values where it had none.

## 0.72.319
* Chord sheet: when a chart's chords are in another key than the work, the key now reads "Key - G (Originally Bb)" on the third row (Time - 6/8 | Tempo - 72 | Key - G (Originally Bb)), in place of a separate "Transposed from Bb". When the two are the same key, only the Key shows.

## 0.72.318
* Chord sheet: the Key on the third row is the key the chords are in, and it moves with transposing. For a chart that belongs to a work, the work's key is shown after it as "Transposed from Bb" whenever the two differ (Time - 6/8 | Tempo - 72 | Key - G | Transposed from Bb); when they are the same key (Bb and A# count as the same), only the Key shows. The chord key is the chart's own {key}; a chart with no {key} takes it from its chords (the first or last chord, whichever is played more).
* From work no longer writes the work's key into the chart, since the chart's {key} is the key its chords are in. It still writes {t}, {authors}, {time} and {tempo}.

## 0.72.317
* Chord sheet heading: the title on the first row, the writers on the second and the time signature, tempo and key on the third, each separated by " | " (Time - 6/8 | Tempo - 72 | Key - G). The chart itself stays in ChordPro; the " | " is only how the sheet shows it. For a chart that belongs to a work, the title, writers, time signature, tempo and key come from the work's information and win over the chart's own; where the work has none (no tempo, say), the chart's own is used. A chart with no work shows its own, and writers written as "A, B" in the chart show as A | B.
* Work editor's ChordPro tool: a From work button in the toolbar puts the work's title, writers, time signature, tempo and key at the top of the chart as ChordPro directives, {t}, {authors}, {time}, {tempo} and {key}, replacing the chart's own lines for those, with a blank row before the song. A key change later in the song is left alone.
* The work's details on the tool's page are now written so a title or chart can never break out of the page's script.

## 0.72.316
* Chord sheet: a blank row between the heading (title, writers and key line) and the first section, on the preview, the print and the PDF. It is the same gap whether or not the chart has a key, tempo or time. Picking a writer (or composer, lyricist or performer) in the ChordPro tool also leaves a blank line between the details at the top of the chart and the song.

## 0.72.315
* ChordPro tool: three columns. The chart box is on the left, a narrow middle column holds the sections, the short codes and the chord diagrams, and the preview on the right is the printable chord sheet itself, the same page Print chord sheet and Chord sheet (PDF) make for a work. Text in the chart box is smaller to make room. On a phone it is one column: chart box, middle column, then the sheet.
* Sections: drag Verse 1, Verse 2, Chorus, Bridge, Verse 3, Refrain, New column or New page into the chart, or tap one to put it in at the cursor. Select some lines first and the section wraps them. They are written as ChordPro short codes: {sov: Verse 1} … {eov}, {soc: Chorus} … {eoc}, {sob: Bridge} … {eob}, {colb} and {np}. ChordPro has no refrain section, so Refrain is a verse labelled Refrain.
* All ChordPro directives: every directive from chordpro.org is listed by its short code (open on a wide screen) and goes in the same way. ChordPro uses {cb} for both a column break and a comment box, so the tool writes {colb} for a column break; a bare {cb} is read as a column break and {cb: text} as a boxed comment. The chart view, the sheet, the print and the PDF now read the short codes, comment boxes, highlights, {np}/{npp} and {chorus} (a repeat of the chorus).
* Credits: signed in, pick a name from the writers and performers lists to put it in the chart. Writer writes {authors}, Composer {composer}, Lyricist {lyricist} and Performer {artist}; a band always writes {artist}. A second name joins the same line.
* Toolbar: the buttons over the tool are now an icon toolbar in groups (Transpose, Edit, Convert, File, More), with a short caption under each icon (captions fold away on a phone). The Verse, Chorus and Bridge buttons are gone from it, and from the Transcriber's toolbar; they are in the middle column. The help line and the ChordPro reference under the chart box are gone from the tool (the work editor keeps its reference).
* Chord diagrams fixed: slash chords (G/B, D/F#, C/G, Am/G and the rest) were drawn as the plain chord with the wrong bass note; barre chords from the nut (F, Bb, Fm) had no barre line; Cm, Gm, B and Bm were drawn stretched from the nut out to the 5th fret instead of as barres at the 3rd or 2nd fret; and many chords (add9, 6, 9, dim, aug, sus, 7sus4, m7b5, 5 and more) had no diagram. Every chord now plays only its own notes with the right lowest note, which a new test checks for 901 chord names.
* Chord diagrams you can change: tap a diagram in the middle column to open it, tap the strings and frets to change the shape, set the starting fret, and Save to chart. The shape is saved in the chart as a ChordPro {define} line, so the sheet, the print and the PDF use it, and other ChordPro apps read it too. Back to the standard shape takes the line out.

## 0.72.314
* ChordPro tool: Photo to ChordPro. A new Photo or file → ChordPro button reads a chord chart, lead sheet or lyric sheet and puts it in the editor as ChordPro: chords in brackets inside the words, the title and other details at the top, and verses, choruses and bridges marked where the page labels them. It takes up to 3 photos for a song that runs over several pages, a PDF (its first 3 pages, drawn as pictures in the browser with PDF.js, which now ships in assets/vendor/pdfjs), a Word file (.docx, whose text is sent) or a Pages file. A Pages file is read from the preview Pages keeps inside it: every page when it holds a PDF preview, otherwise only the first page, so for a Pages file of several pages export it to PDF in Pages first. Old Word files (.doc) are not read. On a phone a Camera button takes the photo straight away. Check the chart against the original, then save it as usual; nothing is saved by itself. It is in the ChordPro tool, the work editor's ChordPro box and the Transcriber, for anyone logged in who can use the Transcriber. It uses Groq's vision model with the same Groq key as the Transcriber (SongPress Settings), so no new key is needed. The pictures or text are made in the browser, sent to Groq to be read and not kept on the site.

## 0.72.313
* Phone app: tapping the caret above the bottom tabs now opens the full player for any song playing from the Works list. Songs that are not released yet are not in Radio, so the tap only loaded the Radio page and the full player never opened. Radio now takes the Works list you were playing from as its queue, opens on the song that is playing, and plays the rest of that list after it. The same happens if the page reloads while the song plays.

## 0.72.312
* Editor: you can type a new serial number straight into the Serial number box at the top of Basics. Press Enter or click outside the box and it is saved; Esc puts the old number back. A number that is taken, or is not a serial, shows why beside the box and the old number comes back. The Change button and the second box with its Change serial number button in Versions are gone. The number is still saved on its own, not by the autosave, so a number you are halfway through typing is never saved. After a change the page loads again with the new number (in place while music plays in the player bar). Managers and Administrators only, as before.

## 0.72.311
* Editor: every section of a work is on one page again, all open, so there are no tabs to switch between. Art and audio and Basics stay side by side at the top, then People and splits, Publishing and Release (Release first on a version), Notation, Links (on a version), Money, Story and notes, and Versions, and you scroll to reach them. Sections that used to start folded (before the tabs came in 0.72.271) now start open too. Saving, Delete, Previous and Next, playing through the player bar and the Works list keeping its place all work as before.

## 0.72.310
* Editor: Previous and Next no longer ask "You have changes that are not saved. Leave without saving?" once the work says Saved. They counted any typing as unsaved and only a Save button press cleared it, but the editor saves by itself, so the question kept coming after every autosave. They now ask the autosave, so they ask only while a change is still being saved or could not be saved. They also work the same on a normal page load and while music plays in the player bar, and Cancel now keeps you on the work in both cases (with music playing, Cancel used to move to the next work anyway).

## 0.72.309
* Editor: the play button in Art and audio now plays the track in the player bar on the desktop, like a song from the Works list, so it keeps playing as you move around the app. Before, the editor played the file on its own, which stopped and hid the player bar. While the bar plays that file, the editor's player shows the same play or pause, time and playhead, and dragging the playhead moves the bar. On a phone the editor still plays the file itself.

## 0.72.308
* Works list: going back from the editor keeps your place while a song is playing in the player bar too. The app swaps pages in place to keep the music going, and that swap removed the part that notes where you were in the list, so from the second trip on the list started at the top.

## 0.72.307
* Works list: going back from the editor returns you to where you were in the list again. Using Previous or Next in the editor, or deleting a work (which opens the next one), wrote your saved sort into the address, so the list no longer recognised itself and started at the top. The list now comes back with the row of the work you were last on where the row you opened was.

## 0.72.306
* Editor: Delete this work now shows that it is working. After the second click on the trash icon (or one click on Delete on the Versions tab) the button reads "Deleting… saving a backup first" and stays that way until the next work opens, instead of going back to a plain trash icon after four seconds while the delete was still running. Extra clicks while it runs send nothing more.
* Backups are much faster on a big catalog: each table is read page by page from the last row seen, instead of skipping rows from the start every time. Every delete takes a backup first, so deletes no longer wait about half a minute.
* Editor: a last autosave that arrives after its work was deleted no longer writes credits or other details for the deleted work.

## 0.72.305
* Updates are much smaller: seven Python packages (about 77 MB) that were added by mistake in 0.72.268 are gone, and package files can no longer be added to the plugin.
* Backups: a run of deletes no longer pushes out older backups. SongPress keeps the newest 12, the newest 5 that were not taken before a delete, and the last backup of each of the past 7 days. A backup taken before a delete names the work's serial number.
* Editor: the serial number on the Basics tab can no longer be changed by typing, so autosave cannot renumber a work by accident. Its Change button opens Versions > Change serial number.
* Money: bands spelled with different capitals or spaces (like "Adam is Dirt" and "Adam Is Dirt") are counted as one band in Bands and releases, using the band profile's spelling when there is one.
* Money: the people list is far lighter. Each payment has one edit button that opens the shared payment window, in place of its own forms and menus, so a page with years of payments loads much faster.
* People: a name that has a publisher or label profile, like a publishing company, is no longer listed as a writer.
* My songs: a login that is not credited on any works shows a note that points to "Be someone else's account" on the People page, which moves another login's works to it.

## 0.72.304
* Versions keep their own changes: editing a version (its lyrics, story, writers, publishers or label) no longer changes the original work or the other versions. A change on the original still reaches each version that had not been changed on its own; a version that has its own words or writers keeps them.
* Money: the cards at the top and Income and accounting now use the same figures. The top shows Income, all time (what your statements brought in), Paid to people and Still owed; Income and accounting shows Earned by people, Paid and Still owed, so Paid and Still owed match in both places. When people's shares add up to more than a stream's statements, a note says which stream, so double-counted money can be found.
* Money: in each person's quarter table a quarter with no income shows $0.00 in the Total row instead of an empty cell, so every row reads in the same columns; a quarter paid a cent short shows the amber partly-paid mark beside the cent still left, instead of a green check.

## 0.72.303
* New Calendar page in the side menu: a year of songwriting at a glance, one column per month and a row for each day, with the number of works written that day from each work's Written on date. A work counts once, however many versions it has; archived works are left out. Pick the year from the drop-down (each year shows how many works were written in it) or step with the arrows. Hover a day's number to see its works, and click one to open it in the editor. The top shows the works written that year, the days with writing and the busiest day, and how many works have no Written on date.

## 0.72.302
* New "Download the database" button on Settings > Upload / Download: saves every SongPress table, with all its rows, as one .sql file you can keep or load into MySQL with phpMyAdmin. Managers only.

## 0.72.301
* Corrections: the tick boxes show in Safari and the Mac app (they were squeezed to nothing), bigger and easier to see; the Value boxes are wider.

## 0.72.300
* Corrections: each version in the ISRC drop-down shows its ISRC (or "no ISRC"), status, release date and release title. Each code row also shows what the uploads say: the title and artist there, the quarters, how many lines, and what was paid.

## 0.72.299

* New Settings > Corrections tab: everything Reconcile found in your uploads that your works lack, ready to fix. Codes (ISRC, ISWC, MLC song code, ASCAP work ID, CCLI number) can be edited before applying; an ISRC goes on the version you pick, or on a new Released version. Songs not in SongPress become a new work with their codes, or an Other title of the work number you type. Only ticked rows change, a backup is taken first, and each change is written to the work's history. Reconcile links to it.

## 0.72.298

* Load a whole folder on Reconcile: pick the folder with all your statements and works lists (subfolders too). SongPress tells each file apart by its columns and name (DistroKid, MLC, ASCAP and CCLI statements; ASCAP, MLC and CCLI works lists), sends the files a few at a time, fixes codes from the works lists, saves the money and reconciles, all with a progress bar. Files it cannot tell are skipped and listed; a quarter in a file name (2025 Q3) is used for PDFs and files without dates.
* CCLI works list (Reconcile step 5): CCLI's song number is taken as the right one; missing numbers are added and different ones corrected on every version. Titles CCLI lists under more than one number are listed as likely duplicates.
* New "In your uploads but not in SongPress": songs on any kept statement or works list that match no work (with where they were found, codes and money), and codes the uploads give a work that it lacks (ISRC, ISWC, MLC song code, ASCAP work ID, CCLI number). Nothing is added for you.

## 0.72.297

* Reconcile step 4 takes the works list from the MLC Portal (all works, CSV or TSV): song code, title, ISWC and ISRCs, kept whole like statements. It says what The MLC holds now, so the duplicate check covers works that never paid, and its ISWCs win over older statement lines. A new works list replaces the last one.

## 0.72.296

* Reconcile shows progress: loading statements, Rebuild from kept statements and Reconcile everything run step by step (one source quarter at a time, then each check) with a progress bar, the step being done, and time left. Uploads show how much of the files has been sent. If a run stops, Reconcile offers Continue.
* ISWCs from your ASCAP works list (Reconcile, step 3): load the Works export from ASCAP Member Access. ASCAP's ISWC is taken as the right one: works without one get it, works with a different one are corrected on every version, and the ASCAP work ID is filled in where missing (backup first). Titles not found, and ASCAP titles used by more than one work, are listed. The list is kept whole like statements.
* The MLC message also asks to correct the ISWC on the song code that is kept when it differs from SongPress's.

## 0.72.295

* Statements are kept whole: every line of every DistroKid, MLC, ASCAP and CCLI statement you load is stored with all of its columns (also ones SongPress does not use yet), its file name and line number, and the file itself is kept in SongPress's private folder. Loading a quarter again replaces that quarter's lines.
* Reconcile has "Rebuild from kept statements": it redoes the money from the stored lines, as if every statement were loaded again, then reconciles. No re-uploading after fixing titles, ISRCs or Other titles. The Reconcile table shows how many lines each source keeps.
* Statement columns with a repeated or blank header, and cells past the header row, are no longer dropped.

## 0.72.294

* New Settings > Reconcile page. Step 1 loads statements again, several files at once (pick the source, choose all its files); each quarter replaces what that source held, so reloading everything is safe. Step 2, Reconcile everything, takes a backup and runs every money check on the whole catalog: DistroKid lines to the work holding their ISRC, ISRCs learned by versions, songwriter money for another song's title to Misc income, leftover versions merged into their release. Then it lists what is left for you.
* Duplicate works at The MLC: MLC uploads now keep each line's MLC Song Code and ISWC. Reconcile lists works that appear under more than one song code (same ISWC, or the same SongPress work) and codes whose ISWC is missing or differs from SongPress, with a ready-to-copy message to The MLC saying which code to keep, which to merge and which ISWCs to correct. Reload your MLC statements once to fill it.
* Statement uploads on Upload / Download also take several files at once; their lines load together, so files for the same quarter add up.
* The old catalog file import (S&P Catalog .sqlite) is removed: the Import screen, the setup step, the whole-database loader and the importers behind them. Data already brought in stays in the database.

## 0.72.293

* Leftover versions are cleaned up once on update (backup first): a version with money but no ISRC, no store lines, no audio and no edits, in a song where exactly one other version is the release, is merged into that release (0013-02 into 0013-01): its money moves over and it is deleted.

## 0.72.292

* Statement uploads keep the song title each statement used on people's lines, so the Money tab's "Song titles on the statements" and the Misc income check see the real statement titles from now on (before, they saved the work's own title).

## 0.72.291

* Misc income: songwriter money (MLC, ASCAP, CCLI) credited to a work whose title is not the song named on the statement is taken off that work and kept as Misc income, so it still counts in your totals but belongs to no work. On update, once (backup first), from the statement titles already saved; then on every upload, a line whose ISRC points to a work with another title goes to Misc. Settings > Health shows Misc income by source and what was taken off which work. People's paid shares are not changed.

## 0.72.290

* Settings > Health lists the songs on MLC, ASCAP, CCLI and DistroKid statements that are not in SongPress, by source with their money and quarters (MLC open first). It covers statement uploads from now on, and lines from the old catalog file whose song title matched no work. Once a song is added (or the title is put under Other titles on the right work), old lines link to it, and uploading that statement again counts the money.

## 0.72.289

* ISRCs are now the rule for sales money. On update, once (backups first): a version 0.72.285 made for an original's ISRC is merged into the version whose DistroKid sales already carry that ISRC (0013-02 into 0013-01), money, codes and links moving over. Then every DistroKid line goes to the work holding its ISRC, with its money and people's shares; a version with no ISRC gets the one on its sales; an original's lines go to its only version without an ISRC. ISRCs on DistroKid statements that no work holds, and ISRCs typed on more than one work, are listed on Settings > Health under ISRC check, with a Check ISRCs now button. The check also runs after every DistroKid statement upload.

## 0.72.288

* Song editor: a new Money tab (for people who may see money) shows where a work's money came from: totals by source and by quarter, the song titles the statements used, and each DistroKid store line with its ISRC. A DistroKid line whose ISRC no version of the song has is marked in red: it was matched by title alone.

## 0.72.287

* Works list: a work whose status is Taken Down shows Taken Down in red, even when it has a release date or an ISRC. Before, its release date made it show Released.

## 0.72.286

* Songwriter royalties (MLC, ASCAP, BMI, CCLI) stay on the original work. They are the song's own money, matched by title, not a release's. 0.72.285 had moved them onto versions as if they were sales, and made a new version for money alone (like 0013-02). On update, once (backup first): those royalties go back to their original, and a version 0.72.285 made that is then left with no ISRC, no money and no edits is removed (what it held is kept in the original's history). Only DistroKid sales money now counts as a release's money. An original with its release info removed shows its versions' income plus its own royalties.

## 0.72.285

* Original works (NNNN) no longer hold release information or money. On update, once for the whole catalog (a backup is taken first, then it works through the catalog a batch at a time): an original's own ISRC that no other work has becomes a new version holding that release (album, dates, cover, ISRC, UPC, DistroKid, links, marked Released), and the money recorded on the original moves to it. An ISRC another work already has is not duplicated; it is only taken off the original, and the original's money goes to the version in the family with that ISRC. Then the original is cleared: no cover, and its income is the total of its versions. The Remove release info button does the same for one work, and its list now shows any money recorded on the original. Totals are in the Activity log.

## 0.72.284

* Song editor: a version can have writers of its own (rare: a cover of an outside song). Under Writers in a version's People and splits, tick "This version has its own writers": its writers and publishers stop following the other versions, so you can change them there alone, and changes on other versions no longer reach it. Lyrics, label and everything else stay shared. Untick to take the work's shared writers again. A duplicate of such a version keeps its own writers.

## 0.72.283

* Covers are no longer borrowed: a work shows only its own cover (no more showing another version's cover or an Art studio picture), so only releases have covers. Released versions (a release date, Released status, or an ISRC) that were showing their original work's cover get that cover saved on them once, so they keep it. Removing release info from an original gives its cover only to released versions. The editor's borrowed-cover note from 0.72.282 is gone.

## 0.72.282

* Works list: coming back from a work (its page or the editor, by the Back button or the browser's back) puts the list where it was, scrolled to the same place, with the work you opened briefly outlined.
* Song editor: a version with no cover of its own now shows, faded, the cover the Works list shows for it (another version's, or an Art studio picture), with a note saying where it comes from. Drop a picture to give it its own.

## 0.72.281

* Original works (NNNN) can have their release information removed: the editor's Release section lists what an original still holds from the old catalog (album, release date, cover, ISRC, links) with a Remove release info button (click twice). Afterwards the original shows no cover (the faded SongPress logo) and its Works list income is the total of its versions (-01, -02 ...). A version that was showing the original's cover keeps it, and when there is only one version, what it is missing moves onto it. Everything removed is written to the work's history.

## 0.72.280

* Sessions: "+ Track" is now "+", with a Duplicate track button beside it (copies the track you last clicked, or the selected region's track: its look, level and every region, over the same files). Duplicate track is also in the track's right-click menu.
* A starter's track is named after its audio file's full name (e.g. "0005-02 The Mystery Is Me 2008 Suno (106bpm) G (Punk)"); hover a track name to read all of it.

## 0.72.279

* Release heading: the Create a version button is now a plain "+" (its name shows on hover).

## 0.72.278

* Release WAV buttons: the "Press Update" and "Updated..." notes are gone; the buttons say it.

## 0.72.277

* Release WAV tools sit beside the Release heading of a version: Upload .wav (drop or click), Update, then Download .wav and Download .mp3. Update puts the version's details and cover into the WAV in your browser (it is never uploaded or kept in WordPress) and writes them into the version's own MP3 right away.

## 0.72.276

* Works write their details into their audio. A minute after a save, the version's MP3 in the Media Library gets ID3 tags: title, performer, band, album, writers, publishers, genre, tempo, key, year, ISRC, ISWC, UPC, the SongPress number, the lyrics and the cover art. Anything already in the file that the work has nothing for (Suno lyrics, comments, links) is kept, and the sound itself is untouched. Every download carries the tags.
* Release WAV (Release section of a version): drop or choose the release WAV and a tagged copy (the same details and cover, as LIST INFO and id3 chunks) is saved to your Downloads folder. The WAV is never uploaded or kept in WordPress.

## 0.72.275

* Audio file names fill in the work: a name or tag like "0005 The Mystery Is Me [2008] Suno | 106bpm | G (Punk)" gives performer Suno, tempo 106, key G and genre Punk (brackets ignored). Adding audio in the song editor fills Tempo, Key, Genre and a Performer; a Sessions starter takes its tempo and key from its file. Bounce in Sessions now asks for the file's name and where to save it (Chrome and Edge show the Save window; the Mac app 0.6.0 asks for every download; other browsers ask for the name and use their download folder).

## 0.72.274

* Registered badges: rest the mouse on one to see what it stands for (MLC: The MLC Serial Number, ASC: ASCAP ID #, BMI: Broadcast Music, Inc. #, CCL: Christian Copyright Licensing International, ISW: International Standard Musical Work Code, CR: Copyright, PRO: ChordPro Format, LNK: Streaming Links), with the number when there is one. The "needs ..." list under the badges is gone; the dark badges show what is missing.

## 0.72.273

* Registered badges are back to their short names (MLC ASC BMI CCL / ISW CR PRO LNK) with no check marks; a done badge is just green.

## 0.72.272

* Works with no cover of their own show one SongPress already has for them: the newest picture made for that work in the Art studio, or else the cover of the original work or another version of the same song. Nothing is saved; set a cover to change it.
* A work with no cover at all shows a faded SongPress logo.

## 0.72.271

* Works list: a filter icon after the search bar shows All works or one Status (with how many), next to the Columns icon. Finished and Released are purple in the Registered column. Works with no cover art no longer show an empty box. The work number reads quieter than the title. The Registered badges stay as they are.
* Song editor: a bigger title with its status beside it, a green "Saved" check that stays after each save, and tabs (Basics, Release, Publishing, People and splits, Notation, Links, Story and notes, Versions) in place of one long page. The last tab you used opens next time. Fields are a little taller.
* Settings: Look and reading (Text size and Appearance) comes first, on/off choices are switches, and Save Changes stays in reach at the bottom right as you scroll.
* Sessions: bigger bar and time numbers, clips filled with their track's color and a dark waveform, and the back arrow no longer shows a stray "Sessions" word.
* The Pre-production status is now called Demo. Every work that had it is moved to Demo on update, and imports that say Pre-production become Demo.
* Light mode: a warm white page, whiter cards and a darker amber so amber text stays easy to read. Cover initials, the logo and clips keep their colors.

## 0.72.270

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

## 0.72.269

* One address for every device: /songpress shows the phone view on phones and tablets and the desktop view on computers. The old /app and /desktop addresses (and phone Home Screen icons made from them) now go to /songpress, keeping the rest of the link.
* SongPress now lives at one fixed address, /songpress (for example redbeardandcompany.com/songpress). On update the main SongPress page moves there; if a page already holds that address and shows SongPress, it becomes the main page. Links always go there, no longer to whichever page SongPress was last opened on. /desktop and /app still open the app.
* SongPress for Mac 0.4.0: type just the site's name and the app opens /songpress there. Sites you have signed in to are offered in a drop-down when the app opens, and the password is kept in the Mac's Keychain and filled in with Touch ID.

## 0.72.268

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

## 0.72.267

* Works list: the LNK tag on the Registered meter turns green only when that version has its own streaming, store or video links. Before, one version with links lit LNK on every version of the work.

## 0.72.266

* Sessions work offline. Changes made with no connection (chat, notes and markers, people, a track's or region's settings, renaming, deleting to the pool) and new takes wait on your device and are sent, in order, when the connection is back. Unsent lyrics are kept too and merged with any newer lyrics on your next visit. A session you opened before opens offline with its tracks, and its takes play.
* Sessions: when someone else changed the same take or track while you were offline, your change is not made over theirs: a note says who changed what, with Use mine (or Delete anyway) and Keep theirs. Tracks and takes now count their changes (DB 38).
* SongPress for Mac 0.2.0: pages you opened open again with no connection, from a copy kept on the Mac.

## 0.72.265

* Sessions: right-click menus (or press and hold on a phone or tablet). On a region: cut, copy, paste here, duplicate, split here, delete, fade in or out (1 beat or 1 bar), remove fades, loop 4×, stop looping, use this take, mute, rename, loop playback over it and move the playhead there. On an empty lane: paste, add a marker, move the playhead. On a track header: rename, icon, arm, mute, solo, paste, take folder and delete track. On the timeline or a marker: rename, color, set its start or end to the playhead, loop or play the section, delete it, add a marker, turn the loop into a marker and delete all markers.
* Sessions: Logic-style region edges. Drag the top half of a region's right edge to loop it (notches show each repeat). Drag the bottom half of either edge to trim the front or the back. Drag the small handles inside the top corners to fade in and out. Fades and loops play back, bounce and export in stems.
* Sessions: take folders. A track with more than one take shows a ▸ N button in its header that opens its takes in lanes under the track. With Swipe on, drag across part of a take to use that part in the comp (Quick Swipe Comping); click a take to use all of it. The track plays the comp, joined with short crossfades, and the chosen parts are highlighted in the take lanes. The track menu flattens the comp (keeps the comp, sends the unused takes to the Pool) or unpacks the takes to their own tracks.

## 0.72.264

* Sessions: markers are sections now. Each one runs from its start to its end, shown as a bar under the bar numbers and a faint band down the lanes. Drag either edge to resize it, drag the middle to move it (it snaps; Alt drags freely), click it to jump to its start, Shift-click it to loop it, and double-click it to rename or remove it. A new marker runs 8 bars, or up to the next marker. Older markers run up to the next marker until you resize them.

## 0.72.263

* Sessions: in the new SongPress app for Mac, recording uses every input of your audio interface (all 16 on a Quantum HD8), not the 1 or 2 a browser passes. The app records the armed tracks' inputs itself; the page encodes and uploads the takes as before. In a browser nothing changes.
* SongPress for Mac (apps/native): your site in its own window, with the native recorder. Built and published by GitHub as the mac-v… release; signed ad hoc, so the first open goes through System Settings > Privacy & Security > Open Anyway.

## 0.72.262

* Sessions: markers. Press the flag button in the transport (or M) to drop a named marker at the playhead (Intro, Verse, Chorus…). Markers sit in their own strip under the bar numbers, with a dashed line down the lanes. Click one to jump there, drag it to move it (it snaps; Alt drags freely), double-click it to rename it or clear the name to remove it. , and . jump to the previous and next marker. Markers are shared with everyone in the session and save as you go.
* Sessions: a starter's tempo comes from its file name when the name has one ("Long Road 84bpm.wav", "beat_140_BPM.mp3"), ahead of the work's tempo field. Its region is named after the file, with the tempo added when the file name has none ("Night Drive (92 BPM).mp3"), and the file name shows under the starter track's name.
* Sessions: Bounce mixes what you hear to one MP3 and saves it to your computer ("Session name mix 84 BPM.mp3"). It no longer adds a Bounces track.
* Sessions: zoom goes out far enough to show the whole song, however long, and the new Fit button (or Z) does it in one step. The zoom slider moves evenly from the whole song to a few beats, and the grid thins out when zoomed far out.
* Sessions: next to the Interface menu, a note says how many inputs your browser passes from the interface. Chrome and Edge pass at most 2 and Safari 1, whatever the interface has.

## 0.72.261

* Radio on the desktop: a new Radio item in the rail opens a full-page player laid out like a music app, with a sidebar (library search, Recent releases, Artists, Albums, All releases, Favorites, your playlists), sortable song lists, album and artist pages, Up Next, and a right-click menu (play next, play later, add to playlist, favorite, rate, go to the artist or album).
* Radio: drag songs into playlists. Drag one song or several picked ones (Cmd or Ctrl-click, Shift-click), an album, an artist, a playlist, a song in Up Next, or the song playing in the player bar onto a playlist in the sidebar or the playlists grid, or onto "+" to start a new playlist with them. Drag songs up and down to reorder your own playlists.
* Player bar: while music plays, a full-width bar runs along the bottom of every desktop page, Radio included, with play controls, the playhead, volume, Up Next, a favorite heart, rating, and add to playlist. The music keeps playing when you change pages or reload, and stops only when a page plays its own audio (a video, a session).
* Works: the play buttons in the Works list and on a work's page use the same player and bar, playing the list in order. The phone Radio uses the same player too.
* Works list: the Registered column is a labeled meter in two rows (MLC, ASC, BMI, CCL; ISW, CR, PRO for ChordPro, LNK for links) with the work's status and what it still needs on a third row.
* Works editor: when you replace a work's audio file, the old file is deleted from the Media Library, unless another work, a session, a profile or a page still uses it.
* Rail: Pitch has an envelope icon, App is now App Usage, Transcriber is now ChordPRO with a chord-chart icon, and Search left the rail (/ and Ctrl+K still open it). Your picture at the top of the rail is your SongPress Profile photo.
* Gravatar is no longer used anywhere: pictures come from SongPress Profiles.
* Fixes: the Pitch page script failed to load; a date field error on some pages.

## 0.72.260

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

## 0.72.259

* Phone: Writers and above get "Edit lyrics and notes" on a work they can edit. It opens a full-screen editor for the lyrics, chords and lyrics, ChordPro and notes, with Save and Cancel. If someone else saved the same part meanwhile, your text is kept and you choose.
* Sessions: Delete is now Archive. An archived session leaves the list and its link stops working; Managers find it under Archived sessions to bring it back or delete it for good.
* Sessions ask the server less often when you are alone and idle (every 5 seconds instead of every 1.2), and "who is here" is written every 8 seconds instead of on every check. The MP3 encoder loads the first time something is saved, not with the page.
* Health > Activity log: choose how long the activity and usage logs are kept (forever by default).
* Deleting the plugin with "Delete all SongPress data" on now removes every SongPress table and setting (Media Library files and backups stay).
* Updates come only from the main branch; the update popup lists what changed since your version.
* The WordPress admin menu is one SongPress entry; old admin screens open the same screen in the app.
* The Notes map uses a copy of Leaflet inside the plugin instead of loading it from unpkg.com. The Art studio, Notes, app shell and profile picture scripts are now their own files, so browsers cache them.
* readme.txt keeps the latest changes; the full list is in CHANGELOG.md.

## 0.72.258

* Every pull request and every change to main now runs all of SongPress's tests on GitHub (PHP and JavaScript, including the Transcriber test), so a broken change shows up before it reaches your site.

## 0.72.257

* Sessions: the Interface menu names the system default plainly ("System default (AirPods)") so it is not mistaken for a separate device. If the browser cannot open the device you picked (unplugged, or in use by another app), Sessions now says so and names the device it is using instead, rather than quietly switching to the default mic. When the browser is listening to a different device than the menu shows, its name appears next to the menu.

## 0.72.256

* Sessions have a Starter button next to + Track. It lists the works whose status is Starter; pick one and its audio comes in on a starter track at the top, to write and record over. A session has one starter: picking another replaces it. A session with nothing recorded yet also takes the starter's tempo, time signature and key.
* The starter plays the work's own file. Deleting the starter track never removes that file from the Media Library.
* Database version 33 (marks the starter track).

## 0.72.255

* Session track icons are bigger: a large tile at the left of each track header.
* Pan is a knob: drag up or down, scroll, or use the arrow keys; double-click centers it. The volume fader is longer and thicker, in the track's color.

## 0.72.254

* Session tracks have icons. Click the icon left of a track's name to pick one: 16 built-in icons (vocals, backing, electric, acoustic, bass, keys, synth, drums, percussion, strings, brass, winds, audio, loop, effects, monitor), a picture you upload, or a photo from a person or band profile. With no icon picked, one is chosen from the track's name.
* Uploaded icons go into the Media Library and are offered again for every track in every session. Everyone in the session sees the same icons.
* Database version 32 (adds the track icon).

## 0.72.253

* Sessions has a cleaner studio design. The transport puts play, stop, record and loop together with a large bar and time counter in the middle, your interface and delay on the left, and tempo, Tap, time signature, key, click, drums and count-in on the right. Track headers are simpler: name, R/M/S, input, volume and pan. Each region and its waveform take the track's color. The playhead turns red while recording.
* The mixer is gone: each track's volume and pan are in its header.
* A "Lyrics and chat" button shows or hides the side panel, to give the tracks the full width.

## 0.72.252

* Sessions is now a recording studio (DAW) screen. A transport bar has play, stop, record, loop, click, count-in, a bar.beat and time counter, and the session's tempo, time signature and key (shared with everyone). Tracks are stacked as lanes on a bars-and-beats ruler, with a header for each one: name, arm (R), mute (M), solo (S), volume and pan, and a level meter. There is also a mixer with a strip for each track and a master fader.
* Regions (takes) show their waveforms. Drag one to move it, including onto another track, and drag its edges to trim it. Moves snap to the beat or the bar; hold Alt to place freely. S splits a region at the playhead. Zoom with the slider or with + and -. Drag along the ruler to set a loop.
* Each track picks its own input on your audio interface: In 1, In 2 and so on, or a stereo pair such as In 1+2. Arm several tracks and they all record at once, each from its own input (a stereo pair records a stereo take). Each person's choice is remembered on their own device. Recording uses one interface at a time.
* Lyrics, chat (with a count of new messages) and the session's details and people are tabs on the side. On a phone, they sit under the tracks.
* Tap tempo: press Tap (or T) and the whole screen becomes a tap pad. Tap in time with a mouse, trackpad or finger, and the tempo follows. Press any key when you're done.
* Drum loop: press Drums (or D) for a one-bar beat grid with real recorded drums (kick, snare, side stick, hi-hat, open hat, ride, crash, tom, floor tom: GMRockKit from the Hydrogen drum machine, GPL), with harder hits on the beats and the open hat cut by the closed hat. Pick a pattern (Rock, Rock on the ride, Four on the floor, Half-time, Hip-hop, Ballad, Waltz, 6/8) or make your own. It plays with the tracks and while you record, everyone in the session hears the same loop, and it goes into a bounce.
* Low latency: the browser's echo cancellation, noise suppression and auto gain stay off. The delay measurement now covers interfaces too (with a cable from an output to an input), and the screen suggests your interface's direct monitoring, so you hear yourself with no delay.

## 0.72.251

* Sessions: Make it a work. One button turns a session into a new work in the Works list: its title, lyrics (and a chord chart when the lyrics carry [chords]), the session's audio (a bounce, for example), the writing date, the notes, and the people in it as writers with their IPI and shares. The session stays, linked to the work. Once linked, the button updates that work instead: lyrics and audio are replaced, writers are replaced with the people in the session, and publishers and labels are kept. The chat says when it happened.

## 0.72.250

* Sessions are now multitrack. Every take is a track on a shared timeline with its waveform: drag it to slide it, drag its ends to trim, M mutes it for everyone, S solos it just for you, and a volume slider. Changes show for everyone in the session.
* Play all the tracks together, lined up to the millisecond (allowing for the MP3 format's own 23 ms start delay and each take's headphone delay).
* Overdub and punch-in: recording starts at the playhead while the other tracks play, and the click stays on the song's beats.
* Bounce to one MP3: mixes the tracks you hear (kept from clipping). A mix by the session's starter or a Manager becomes the session's audio, which goes with it into the work.
* Database: track columns on songpress_session_takes (offset, trims, volume, mute, rate, mix).

## 0.72.249

* Sessions: record from any input in the browser, on the desktop or on a phone. Pick the input, and the channel of a multi-input audio interface; watch the level; set a tempo, a click and a count-in; press Record (or R).
* Headphone delay: AirPods and other Bluetooth headphones play late, so takes would land behind the beat. Press Measure once for each pair of headphones and input (8 clicks; hold an AirPod to the mic, or tap along), and every take is moved to line up with the click. Until then the browser's own estimate is used, and wireless headphones get a reminder.
* Each take is saved as an MP3 in the Media Library, kept with the session, and posted in the chat with a player. Takes can be renamed or deleted by the person who recorded them, the session's starter, or a Manager. A take that could not be saved stays on the page to try again or download.
* Sessions on the phone: a Sessions tab along the bottom, and a one-column layout with a large Record button.
* New table: songpress_session_takes.

## 0.72.248

* Sessions are live. Start one with a name and it opens straight away. Everyone in it sees the lyrics, notes and chat change within about a second, and a "Here now" strip shows who has it open and whether they are writing lyrics or a message.
* Two people can type in the lyrics at the same time: their changes are merged, and if both change the same words, both versions are kept.
* Each person's words are colored in the lyrics, as in the old S&P sessions, and names are colored in the chat and the people list. A box turns the colors off. Old S&P sessions with colored lyrics keep their colors.
* The chat shows lyric changes as small lines ("changed ... to ..."), which can be hidden.
* The starter of a session and Managers set the people, IPI and share, and copy a join link. A new link stops the old one.
* Someone who opens the join link is asked to log in or make an account. A new account gets a login, a person profile and the Contributor class, and joins the session. Name and email must not already belong to someone.
* Contributors can now use the writing sessions they are invited to (they cannot start one). Sessions has its own place in the side menu, and sessions open on phones too.

## 0.72.247

* Settings: the tabs along the top have icons, drawn like the rail's (Settings and People use the rail's own).
* Settings: Backups and the Activity log are now sections of the Health tab, Earnings is a section of the Settings tab, and Export CSV is a button on Upload / Download. Their old addresses still open the right page.

## 0.72.246

* Media tab: "Used in SongPress" no longer locks a file. Files only named in an art project, note or pitch can be deleted. Still locked: the cover or audio of a work, profile photos, the sheet logo, the site logo and icon, and files named in a page or post.

## 0.72.245

* Media tab: featured images are no longer locked, so they can be deleted there. Still locked: the cover or audio of a work, profile photos, the sheet logo, the site logo and icon, and files named in SongPress text or in a page or post.

## 0.72.244

* Media tab: a "per page" drop-down (100, 200, 300, 500 or 1000 files; 100 to start), and up to 1000 files can be deleted in one go.

## 0.72.243

* New Settings > Media tab: browse the WordPress media folder as a grid (filter by type, by in use or not used, by file name, and sort), tick files and delete many at once. Files used by a work, a profile photo, the sheet logo, the site logo or a page are locked and can't be deleted there. A file name that appears in SongPress text (art projects, notes, pitches) also counts as in use. Deleting is permanent.

## 0.72.242

* Deleting an original work no longer deletes its versions. Delete removes only the work you pick; the versions stay with their serial numbers.
* A fresh backup is now saved before every work delete (not rate-limited).
* Backups: "Bring back one work" puts a deleted work, and any of its missing versions, back from a backup by serial number without touching anything else. Song history is not in backups and does not come back.

## 0.72.241

* Works editor: hovering the audio player shows the full file name. It updates when you choose or drop a different file, and goes back to the drop hint when the audio is removed.

## 0.72.240

* Works: the page row (‹ 1–100 of N › and Export catalog) is now locked to the top with the search bar, so both stay in view while the list scrolls.

## 0.72.239

* Settings page redesign: Notifications and Cover art pictures are now cards, key fields are narrow and dark with Save and Remove beside them, and the other fields and file pickers on the page match instead of stretching across it in white.

## 0.72.238

* Settings > Cover art pictures: only the key box for the chosen picture service is shown, so a key can't be pasted into the wrong service's box.

## 0.72.237

* Art tool: fixed "Add your key for this service in Settings first" showing after the key was saved. The studio no longer judges the key from the page it loaded; the server checks the saved key when you press Make three.

## 0.72.236

* Art tool: Google Nano Banana (Gemini image) is now a picture service in the AI panel. Add a Google Gemini key in Settings (from Google AI Studio, billing on); each request returns three pictures, which are kept like the other services' results.

## 0.72.235

* Works editor: the serial number in Basics can be edited by Managers and Administrators. Change it and leave the field; it is saved with everything else, the page refreshes with the new number, and a number that is taken is refused with a message while the rest of your edits are kept. Writers and Contributors still see it read-only.

## 0.72.234

* Works list: the Registered column now has a Links chip after ChPro. Green when any version of the work has a streaming, store or video link filled in, red when none do.

## 0.72.233

* Works editor: the serial number is now always the first field in Basics, above the Title or Release title. On a saved work it is shown for reference; on a new work you can type one or leave it blank to get the next.

## 0.72.232

* Works editor: a version now shows its sections in this order: Art and audio with Basics, Release, Publishing, People and splits, Notation, Links, then the rest. A new work and an original work keep the order they had.

## 0.72.231

* Works editor: deleting a work or version now opens the next one in the same list (same search, filter and sort as the Next arrow), or the one before it if it was the last. It goes back to the list only when nothing is left.

## 0.72.230

* Art tool: the Size choice is gone. Covers and downloads are always 1000 x 1000.

## 0.72.229

* Fix: album art made in the art tool did not become the work's cover when the picture was bigger than the server's upload limit. The picture was dropped, and the tool said "Add the work's serial" even though one was entered. The tool now shrinks the cover until it fits, says so, and shows a plain message if the server still refuses it.
* Fix: going Back to a works editor now reloads it, so a cover set in the art tool shows right away instead of the old page.

## 0.72.228

* Fix: when you add a new work, the heading, New version, Duplicate and Share buttons now appear as soon as the work first saves, without reloading the page.

## 0.72.227

* A person who is also a band of their own (a band whose payee is the person with the same name, like Reagan Barnett) now shows in People and in the Writers, Performers and Producers drop-downs. Other band names are still kept out of those lists.

## 0.72.226

* In the works editor, DistroKid and UPC moved from Publishing to the Release section, right after the ISRC. Saved values are untouched.

## 0.72.225

* Fix: old WordPress Contributor accounts brought in from the previous setup are still made Writers, not the new Contributor class.

## 0.72.224

* New class, Contributor: everything a Viewer has, plus editing on the desktop the works they are credited on. Contributors cannot change who is credited.
* Viewers (and anyone not signed in) now get the phone app only, even in a full browser: no side rail, a phone-width column with the bottom tabs.
* Writers now create new works and credit other writers and contributors, and use the album art tool. They see the works list and editor, but not money, stats, people or settings. A Writer is credited on the works they make, so they can always reopen them.
* Administrators get a bell in the phone app with a count of unread notifications. It opens the list of what users did and asked for.
* The class ladder, top to bottom: Administrator, Manager, Writer, Contributor, Viewer.

## 0.72.223

* Managers can make setup and password links again, on the desktop. The People tab and its tools stay out of the phone app for them; that is for Administrators.

## 0.72.222

* New top user class, Administrator. It has everything a Manager has, plus it gets the alerts from users (password set, password help, and anything added later) on the phone and the desktop app.
* New People tab in the phone app menu for Administrators: press Share link to make a one-time setup or password-reset link and send it from your phone, or email it. Links work once and lapse in a week.
* Only an Administrator can make another Administrator, and no one can make a link for another Administrator. WordPress administrators are Administrators automatically. Managers no longer make links or get alerts.

## 0.72.221

* Album art: the Generate window now has an Earlier pictures section with every AI picture you have made, newest first, 24 at a time. Press one to see it larger, add it to the art, or drag it onto the square. Pressing one also brings back the description you used (kept from now on)

## 0.72.220

* Album art: new Remove text tool (the sparkle brush). Paint over text an AI added to a picture and lift: the area is rebuilt from the picture around it, smooth where the picture is smooth and with its grain put back. Undo brings the text back
* Album art: the first stroke after picking a drawing tool is no longer lost while the picture loads

## 0.72.219

* Playlists can be shared by link, including with people who have no account. Open one of your playlists in the phone app and tap Share link; the link opens a simple page with a player. "Turn off the public link" (in edit mode) stops it
* Someone who has the app and opens the link lands in Radio, with the usual player, and can tap Save to my playlists to keep a copy
* The carets also hide while a song is paused

## 0.72.218

* The carets (top and above the tab bar) and the popup are hidden when no song is loaded

## 0.72.217

* The popup widget stays tucked away until you tap the caret at the top: it no longer appears when you switch views or a new song starts. Flick it up to hide it again
* Flick the full player down to close it
* Picking a song on the Radio page opens it in the full player

## 0.72.216

* The popup widget is orange like the Works player, and the caret at the top brings it back. A new up caret just above the bottom tab bar, on every phone screen, opens the full player
* The full player works for every song with audio, including unreleased songs and songs with no art
* When a song has no band, the writers' names are shown
* Orange full-player styling matches the Works player

## 0.72.215

* Playlists: a song can now be added to a playlist you have just created, right away. Before, the new playlist did not accept it until the menu was closed and opened again.

## 0.72.214

* Phone: the song menu (Favorite, Rate, Add to playlist, Share) is no longer cut off by the bottom tab bar; it now opens above it.

## 0.72.213

* The editor section "Lyrics and chords" is now called "Notation".

## 0.72.212

* The date picker no longer closes when you use the month arrows (it now opens outside the field label, so Safari cannot treat the click as a click on the date box).

## 0.72.211

* The Scheduled checkbox now sits beside the Release date label, styled like the registration ticks (grey, gold when checked).

## 0.72.210

* Date boxes: the calendar and × now attach even when the date script loads before the form (it also watches for fields added later).

## 0.72.209

* Date boxes holding old free-text dates (like "Dec 2025") now get the calendar and the × too, so they can be cleared.

## 0.72.208

* Work editor: every date box has a × to clear it, and the calendar has a Clear button.

## 0.72.207

* Work page: the "+ Version" button is now a plus icon (new version), with a copy icon beside it that duplicates this version as the next one.

## 0.72.206

* Registration ticks: a ticked box gets a gold outline and gold check with an empty inside (green when the field has a number).

## 0.72.205

* The registration ticks are grey, gold when ticked, and green once the field has a number.

## 0.72.204

* Publishing: the in-progress tick sits right beside each label, and Copyright no. has one too (the Works list gets a Copyright tag: red, gold while in progress, green once the number is entered).

## 0.72.203

* Publishing: two rows of six. Row one: ASCAP, ISWC, BMI, MLC, CCLI, Copyright no. Row two: ASCAP date, MLC date, CCLI date and Copyright date under their own registry, with blanks under ISWC and BMI.

## 0.72.202

* Publishing: CCLI registration date.

## 0.72.201

* Publishing: ASCAP registration date and MLC registration date fields.

## 0.72.200

* Work editor: Copyright date moved from Basics to Publishing, to the right of Copyright no.

## 0.72.199

* Work ID is gone: it was the same number as ASCAP. Existing Work IDs are moved into ASCAP once (a duplicate of the ASCAP number is dropped), the Work ID box is removed, and imports put it in ASCAP.

## 0.72.198

* The registration-in-progress tick beside each publishing number is now drawn as a gold box that shows on the dark theme.

## 0.72.197

* Work editor: a tick beside ISWC, ASCAP, BMI, MLC and CCLI marks that registration as in progress, which turns its tag gold in the Works list (green once the number is entered). For Managers.

## 0.72.196

* Even splits are whole percents: an uneven split gives the extra points to the first names (3 = 34/33/33, 6 = 17/17/17/17/16/16).

## 0.72.195

* Work editor: the even split for writers and publishers now follows every change (adding a row, picking or changing any name, removing a row), not just the first.

## 0.72.194

* Work editor: removing a writer or publisher now re-splits the shares for the people left.

## 0.72.193

* Work editor: writer and publisher shares fill in as even splits while you enter names (1 = 100%, 2 = 50% each, 3 = 33.34/33.33/33.33). Typing a share yourself stops the automatic split for that list; works already saved are not changed when opened.

## 0.72.192

* Work page: a "+ Version" button to the right of the serial number at the top makes a new version of the work.

## 0.72.191

* Publishers and labels already credited on your works are added once to People > Publishers / Labels, so they all show in the drop-downs.

## 0.72.190

* A People entry now has a Class box (Person, Publisher, Label), so a publisher or label entered as a person can be moved to its own list.

## 0.72.189

* A publisher or label typed on a song is added to People > Publishers / Labels (as that class, never a person), so it shows in the drop-down from then on.

## 0.72.188

* The four classes stay apart: renaming a person only changes their writer, performer and producer credits (never a publisher or label with the same name), and the credit drop-downs never offer a band, publisher or label as a person, or a person as a publisher or label.

## 0.72.187

* Credits: the Publishers and Labels drop-downs say "+ New publisher…" / "+ New label…" instead of "Someone new". Publishers and labels are their own classes and are never made into people.

## 0.72.186

* Credits: the Publishers and Labels drop-downs now also list companies already used on your songs, or set as an artist's publisher, not only People entries.

## 0.72.185

* New work: a Serial number box (for editors), empty for the next number or your own, like 0300 or 0012-04.

## 0.72.184

* New App screen, next to Stats: who does what in the app. Per-person plays, ratings, favorites, playlists, shares and edits; which songs are played and by whom; ratings, playlists, shares, edits and latest activity, for 7, 30, 90 days or all time. The phone-app panel and top-rated list no longer sit at the bottom of Stats.

## 0.72.183

* Stats: the Clear button now clears the search (the page address was carrying it along).

## 0.72.183

* Fixes the "Allowed memory size exhausted" crashes (stats import, payments, band clear): the safety backup taken before big changes loaded every table into memory at once. It now writes the backup a slice at a time, and restoring reads it a slice at a time, so it no longer depends on how big the catalog is. Older backups still restore.

## 0.72.183

* Stats: search the DistroKid statements. Words, "phrases", OR, -exclude, and fields (artist:, writer:, genre:, store:, year:, quarter:, from:/to:, streams>N, income>N). The chart (month and quarter), the totals, income by store and a table of works all follow the search. Daily and weekly figures are not kept per song, so they are not searchable.

## 0.72.183

* Transcriber: its heading row is now the page's own, in the same place as every other page; the tool sits in a frame under it.

## 0.72.183

* Transcriber toolbar restyled as one grouped toolbar: flat icon buttons on a single bar with dividers between groups, and the display options as its second strip.

## 0.72.183

* Transcriber: the icon toolbar (and display options) now sit under the four steps, directly above the chart editor.

## 0.72.183

* Transcriber: "A tool for creating ChordPro charts for CCLI and personal use." sits beside the heading; the icon toolbar moved to the next row.

## 0.72.183

* Transcriber: steps 1 (recording) and 2 (lyrics) sit side by side, 3 (what it heard) and 4 (put the chart in a work) side by side below; step 3 is always visible with a note instead of appearing only after a run.

## 0.72.183

* Stats: the "Plays and sales reported…" line is now part of the heading row itself, right after "Stats".

## 0.72.183

* Money: "Money in and out by quarter" sits inline with the Money heading.

## 0.72.183

* Pitch: the explanation sits inline with the heading.

## 0.72.183

* Notes: the note tally now sits right after the heading.

## 0.72.183

* Notes: the heading row shows how many notes are in the library.

## 0.72.183

* Heading rows fixed at one height and centred, and the Notes heading carries the same page padding, so the heading lands in the same spot on Works, Notes, Pitch and the rest.

## 0.72.183

* Every desktop page now has its heading row at the same height and position (tab strips moved under the heading), so the heading stays put when you open another page.

## 0.72.183

* Works: the + button sits level with the Search button; Export catalog moved to the right end of the page row.

## 0.72.183

* People moved into Settings: it is now a tab beside Backups, Health and the rest, and the rail item (with its password-request badge) is Settings.

## 0.72.183

* Transcriber: a "Transcriber" heading and an icon toolbar (transpose, chord, verse/chorus/bridge, convert, open, save, print, copy, example, clear) on one row; hover for the names.

## 0.72.183

* Stats: the "Plays and sales reported on DistroKid statements…" line sits inline with the heading.

## 0.72.183

* Money: Earned / Paid out / Expenses totals now sit inline with the heading.

## 0.72.183

* Notes (desktop) now has its "Notes" heading row like every other page.

## 0.72.183

* Desktop pages share one top row: Back button first (person, writing session and agreement pages), then the heading. Earnings and Notifications use the same top row.

## 0.72.183

* Works (desktop): the "Works" heading now matches every other page and sits inline on the top line with Show / search.

## 0.72.183

* Works list pager reads "< 1–100 of 107 >": arrows either side of the count of total search results.

## 0.72.183

* Works list (desktop): Previous / Next now sit under the search bar and always show.

## 0.72.183

* Works list top line (desktop): "Show [100] of N", then the search bar with a Search button on the far right.

## 0.72.183

* Works list (desktop): Previous / Next page buttons with a range count, to the left of the search bar.

## 0.72.183

* Works list (desktop): a thin Income column after Genre with each work's total income (an original work counts all its versions). Shown only to people who can see Money.

## 0.72.155

* Money: a person's card shows every quarter from their first to the newest, even a quarter with no income (shown as $0.00, dimmed), instead of leaving it off.

## 0.72.154

* Money: every quarter through 2025 Q4 is paid in full for everyone (writers, performers and bands), so no earlier quarter leaves a remainder or a negative. Only payments after 2025 Q4 count; old "Correction" lines are ignored. The band-payout cleanup is no longer needed and is gone.

## 0.72.153

* Fix: "Band payouts to clear" no longer deletes a whole payment. Each 2025 Q4 and Q1 payment keeps the person's own earlier pay (from the accounting sheet) and only the cumulative band payout is taken off.

## 0.72.152

* Money: every quarter of band income up to 2025 Q4 shows a paid-in-full tick on each person's card, with a note saying so; rounding no longer hides a tick.

## 0.72.151

* Money: every quarter of band income up to 2025 Q4 shows a paid-in-full tick on each person's card, with a note saying so; rounding no longer hides a tick.

## 0.72.150

* Money: band income through 2025 Q4 counts as paid in full (shown paid on each person's quarter rows); only later quarters are new income. "Band payouts to clear" lists and removes the cumulative band payments so nothing is counted twice.

## 0.72.149

* Money: "Payments entered twice" lists a misspelt name (like Mack Buts beside Mack Butts) whose every payment repeats the other name's, and removes it with one button. Never offered for a name in the catalog or earnings.

## 0.72.148

* Fix: Download CSV (and any form that goes by GET) sent you to the home page. A browser drops the address's query string on a GET form, so the door's mark was lost. The door now also accepts any SongPress action name, and every such form carries the mark.

## 0.72.147

* Money: the people cards are in alphabetical order.

## 0.72.146

* Money: a second ring with every band as a segment (same hover breakdown); click a band to load it into the release ring. Band ring on the left, drop-down and releases on the right.

## 0.72.145

* Money: the band ring shows every release (100+ is fine), hover a segment for its release info, a searchable list beside it, bigger centre text fit.

## 0.72.144

* Money: a Band drop-down with a ring chart of that band's releases. Total made in the centre; hover a segment for its percentage, cash income and streams.

## 0.72.143

* Works list: the Registered column is narrower and its chips stack into two rows; the Title column is narrower too, and the Writers column keeps room for its faces.

## 0.72.142

* Stats: hovering (or tapping) a bar now pops up a breakdown for that period: the total, then each service with its streams or income and its share, largest first. The line under the chart still shows the same figures.

## 0.72.141

* Works list: the writers stay on one line. Faces after the first overlap a little instead of wrapping, so rows with several writers are no taller than the rest.

## 0.72.140

* Works list: the original work (the number with no dash, like 2510) no longer shows Released or Scheduled anywhere in its row; only its versions (2510-01 and so on) do. The data itself is untouched.

## 0.72.139

* Works list: the Released badge under the title is back. It shows when the release date has come (or the work has an ISRC and no later release is scheduled), and is left off while a release is still scheduled.

## 0.72.138

* Works list: the status chip beside the registries shows Scheduled (gold) while a release is set for a later date or the Scheduled box is ticked, and Released (green) once the release date has come. The small Released tag under the title (which went by ISRC) is gone.

## 0.72.137

* Art studio pictures: "no text" (and "without lettering", "no logo", and the like) is now taken out of the description before it is sent, because picture models draw whatever a prompt names even after "no". Cover mode asks for a purely pictorial scene instead, and AI Horde also gets a text-free exclusion list.

## 0.72.136

* The picture service and its keys moved from the Art studio to Settings (section "Cover art pictures"). FLUX.2 dev on Together AI is now the default. Generate in the studio just uses what Settings says and links there.

## 0.72.135

* The cover art tool now opens in the same window, beside the rail, instead of a new one. A Back button above the name returns to the work (or the page you came from), asking first if there are unsaved changes.

## 0.72.134

* Art studio: removed the layer name, the "Drag on the square" note and the "Position and size" heading from the right-hand panel (the position fields stay); the Layers list now runs the height of the screen with the settings below it; the scrollbar no longer sits on top of the delete buttons.

## 0.72.133

* Art studio: Together AI is back in the Generate menu next to OpenAI (each keeps its own saved key), so credit already bought at Together can be used once third-party sharing is switched on there.

## 0.72.132

* Art studio: Together AI needs third-party data sharing switched on for every image model, so Generate now uses OpenAI GPT Image instead (your own OpenAI key, low quality 1024 px, three versions per press). AI Horde stays as the free option.

## 0.72.131

* Art studio: a Together refusal that is not about the key (for example third-party data sharing not enabled) now shows Together's own message instead of saying the key was refused.

## 0.72.130

* Art studio: the saved Together key is shown as its first and last four characters and length so it can be compared with the one on Together's site; a key with spaces or odd characters is refused instead of being quietly trimmed.

## 0.72.129

* Art studio: Together AI requests go to api.together.ai (the address their current docs use; the old .xyz address could drop the key), and a refused key now shows Together's own reason.

## 0.72.128

* Art studio: Together AI no longer serves FLUX.1 Schnell, so Generate now offers Juggernaut Lightning Flux (about 0.2 cents a picture) and FLUX.2 dev (about 1.5 cents), three versions per press. The same Together key works.

## 0.72.127

* Art studio: the Generate panel shows the plugin version, always shows the Together AI key box when Together is chosen, and starts on Together AI each time.

## 0.72.126

* Art studio: AI pictures now come from Together AI FLUX.1 Schnell (about 0.3 cents a picture; paste your Together key once), three versions per press. AI Horde stays as the free option. Press a picture to see it larger (Add to top layer / Use as background); dragging one onto the square now puts it on the top layer so you can see it.

## 0.72.125

* Art studio: AI pictures no longer use Pollinations, which puts its logo on free pictures. The choices are now AI Horde (free, no key, no watermark; the default) and Hugging Face FLUX.1 (free token, no watermark).

## 0.72.124

* Art studio: pick the picture service in Generate: Pollinations (free, no key), AI Horde (free, no key, volunteer GPUs, may queue) or Hugging Face FLUX.1 (free token, saved on the site).

## 0.72.123

* Art studio: AI pictures now use Pollinations, a free service that needs no key (xAI and its key box are gone). It makes one picture at a time, about every 45 seconds; each is kept in the Media Library and can be dragged onto the square.

## 0.72.122

* Art studio: a new project made from an older one is added to the work you are on: it takes that work's serial and title instead of the old one's.

## 0.72.121

* Art studio: opening another project from the list now asks first. New project starts as a copy that keeps the serial; Update the old one opens it as before; Open its work in the Works editor jumps to that work.

## 0.72.120

* Art studio: double-click text on the square to type directly; clicking through transparent parts of a picture now selects the text under it; the selected layer stays draggable; Alt-click picks the layer underneath.

## 0.72.119

* Art studio: Band logos is now its own set made for the art. Press + (or drop pictures on the list) to upload several; press one to add it as an editable layer, double-click to rename, × to remove. The pictures on People are no longer mixed in.

## 0.72.118

* Art studio: a Band logos section lists every band picture from People (and each artist's brand logo). Press one to add it as a layer you can move, scale, crop and delete. Add title and band also adds the band's logo.
* Art studio: the old catalog's saved layers (album labels, band tags, text) come across as Elements when you load the old catalog file again on Upload / Download. Ones already brought over are not added twice.

## 0.72.117

* Art studio, rebuilt on the old studio's layout: projects, elements and templates on the left; tools beside the square; layers with picture thumbnails, eye and delete on the right (drag to reorder, double-click to rename).
* Art studio text panel: fonts shown in their own face (Rubik Dirt, Frijole, Klee One, Noto JP, Zen Antique and more), size, colour, bold, italic, all caps, shadow, align, vertical align and direction.
* Art studio: Elements keeps a layer to reuse, Templates keeps a set of layers to lay over other art, undo and redo for every change (Cmd/Ctrl+Z), Flip, grid, safe area, small-size preview, arrow-key nudging, drop or paste pictures on the square.
* Art studio Generate opens a window with four pictures; drag one onto the square or press it to put it on the back layer.
* Art studio output: PNG, JPEG or WebP at 1000, 2000 or 3000 px; Download is named with the serial and title; Apply to serial shows the cover it will replace first. Add title and band fills in text from the serial.

## 0.72.116

* Health: now catches every crash during a SongPress request (including ones in WordPress or other plugins, time limits and memory limits), warnings inside SongPress, and requests that came close to a limit. Each entry shows what the request was, how long it ran and its memory use. Keeps the last 30.

## 0.72.115

* DistroKid stats import: TikTok and other services are named correctly even when the saved page does not list them.

## 0.72.114

* Date boxes: a calendar button opens a small calendar inside the page. It closes when you pick a day, press Today or Close, click elsewhere or press Esc.

## 0.72.113

* Date boxes: removed the calendar button that left a picker stuck open in Safari. Dates are typed or pasted.

## 0.72.112

* Notes: Created shows only the date. Every date box in Notes and the works editor takes pasted dates in common formats (3/4/2026, Nov 5, 2026, 5 November 2026, 2026-11-05) and keeps a small button for the calendar picker.

## 0.72.111

* Notes: pasting an image or file works anywhere in the open note, whether the cursor is in the text, the title or the media window.

## 0.72.110

* Notes: pasting an image into the media window now works in Safari (the drop area takes keyboard focus when it opens).

## 0.72.109

* Notes: removed the "Find unreadable data" and "Build daily logs" buttons. Daily logs still build automatically.

## 0.72.108

* Notes: the image button opens a media window. Drag and drop, paste, search WordPress media (images and PDFs) or browse for several files at once. Images and PDFs sit in compact tiles, two or three per row.

## 0.72.107

* Notes: a PDF shows as a small thumbnail of its whole first page (click it to open the PDF) instead of a scrolling window.

## 0.72.106

* Notes: a PDF in a note now shows its first page as a preview, with an Open the PDF link above it.

## 0.72.105

* Notes: image and PDF previews no longer overlap the next line; audio keeps its embedded player.

## 0.72.104

* Notes: images and PDFs now work like audio: uploaded to the Media Library and shown as a preview in the note (a picture, or an Open-the-PDF row), saved as normal links.

## 0.72.103

* Notes: the image button also takes a PDF; it is saved to the Media Library and linked in the note.

## 0.72.102

* Notes: the audio search narrows as you type (every word must be in the title or file name), and a slow earlier search can no longer overwrite the newer list.

## 0.72.101

* Notes: the list and calendar no longer stay empty when the address points to a note that was deleted; the page drops it and opens the first note.

## 0.72.100

* Daily logs now also draw on the older records: wrote, worked on and released days, written, produced and release dates on each song, expenses and registration start dates.

## 0.72.99

* Notes: a daily log note for every day with activity (new songs and versions, edits, releases, scheduling, payments, other actions). Write below the "Your notes" line and it is kept. "Build daily logs" rebuilds them.
* Works editor: a Scheduled box beside the release date stamps the date and time of the click.

## 0.72.98

* "Remove imported notes" now leaves notes whose title is a date (the previous project) and removes only imported song-titled notes.

## 0.72.97

* "Remove imported notes" now shows how many notes it would remove and how many stay, and saves a copy of the removed notes first.

## 0.72.96

* Fixed a crash when using "Remove imported notes".

## 0.72.95

* Upload / Notes: a "Remove imported notes" button deletes notes added from note files so they can be imported again; notes from the old software stay.

## 0.72.94

* Notes import (.bear, .md, .txt, zip): skips zip and binary files and strips unreadable scrap lines from imported notes.

## 0.72.93

* Notes: the unreadable-data cleanup never empties a note; a note that is nothing but scraps is left as it is.

## 0.72.92

* Notes: the unreadable-data scan now also finds notes full of short plain-letter scraps (like "o6", "DA4", "y_nF!") and removes those lines.

## 0.72.91

* Notes: the unreadable-data scan now shows "X of N notes checked" and example note titles.

## 0.72.90

* Notes: Find unreadable data is now at the bottom of the tag list on the left, where it cannot be hidden.

## 0.72.89

* Notes: Find unreadable data now catches notes that are really file bytes (zip files read as text), including the short scraps the first version missed, and it sits under Songs mentioned instead of in the toolbar.

## 0.72.88

* Notes: a Find unreadable data button under the tag list finds lines of file bytes that got into notes (the thousands of garbled lines that made them slow), counts them, and removes them on request. The original of each cleaned note stays under Earlier versions. Imports now skip such lines.

## 0.72.87

* Notes: opening a note is much faster. Pointing at a note in the list reads it ahead of the click, and clicking a result cancels the search that was still running so it no longer holds up the request.

## 0.72.86

* Desktop Works list: the Status column is gone. The status now shows as a chip in the Registered column, in place of Released (green finished or released, gold still being worked on, red taken down). People who do not manage registrations see just the status chip.

## 0.72.85

* Desktop Works list: a Registered column (registry chips, Released, ChPro) to the left of Status, for those who manage registrations. ChordPro is shortened to ChPro. Fixed the column alignment after the Label column was removed.

## 0.72.84

* Registrations: each work also shows Released and ChordPro chips (green or red), with their totals.

## 0.72.83

* The desktop Works list no longer shows the Label column.

## 0.72.82

* Uploads that hit a fatal error are written down and the reason shows at the top of Upload / Download (statements, files, pictures), instead of only WordPress's "critical error". Uploads also ask for more time and memory.

## 0.72.81

* Adding a person no longer gives a login ending in a number (adam.page2). A leftover old-system account holding the name steps aside (renamed name-old) and the new person gets the plain login; a live account of someone else gets a letter suffix, never a number.

## 0.72.80

* Remove background: says to choose a photo first, retries on the slower CPU mode if the fast mode fails, and shows the real error if it still cannot run.

## 0.72.79

* The picture maker is open by default on a person's profile edit page, above the plain upload.

## 0.72.78

* Picture maker: its script is printed with the tool, so Choose a photo works on the desktop profile edit page.

## 0.72.77

* The profile picture maker now shows on a person's profile edit page, under Photo.

## 0.72.76

* Profile picture maker uses the old Make icon layout: the photo in a colored circle at the top, the name in the same color under it, plus a darkness slider. Small round faces show just the circle.

## 0.72.75

* Profile picture zoom can shrink the photo (down to half) so the name shows.

## 0.72.74

* Profile picture maker rebuilt on the old catalog's Make icon tool: upload a photo, remove the background, set it in a colored circle (swatches or any color) over the person's name. The name is in the tool and can be edited.

## 0.72.73

* Desktop People: a person's page now has the profile picture maker (photo, background removal, zoom, name strip), so managers can make a picture for anyone.

## 0.72.72

* Producers now pick from People like writers and performers do, without bands in the list.

## 0.72.71

* Writer, publisher and performer drop-downs no longer list bands.

## 0.72.70

* Nikki Sanders and Nikki Braby were the same person: on update, Sanders is merged into Braby (credits, earnings, payments, profile) once, and the Audit log records it.

## 0.72.69

* A person's name changing anywhere (People screen or the WordPress profile) now carries to every credit, their earnings and their payments, so renames are never missed.

## 0.72.68

* Phone: music comes first. Going to the home screen, switching apps or locking the phone no longer pauses the music (undoing 0.72.59): it keeps playing with lock-screen controls, like any music app. Closing the app still stops it.

## 0.72.67

* Phone Radio: the player no longer has its own edge-swipe code. The phone's back swipe (iPhone edge swipe, Android back) is one history step and the player owns it, so back always lands on the Radio playlist view; the in-app swipe gesture elsewhere now starts just inside the screen edge so the two never both fire.

## 0.72.66

* Phone: the last tap always wins. Tapping Works while Radio was still loading used to be ignored and then the slow Radio page landed on top of it. An earlier page is now cancelled when you tap again.

## 0.72.65

* Phone Radio: each song row shows the band and the genre together on one line under the title ("The Redbeard Demo's · Pop"), for every song.

## 0.72.64

* Phone Radio: the band-under-the-title (and no genre) applies only to releases. Anything that is not released yet keeps its genre, as before.

## 0.72.63

* Phone Radio: song rows no longer show the genre; the band (the Artist on the work) shows under the title instead.

## 0.72.62

* Phone Radio: a back swipe from the full-screen player always closes just the player and lands on the playlist view, with the music still playing. The player's own back step is only popped when it really is the current one, and leaving it another way (a tab, another track source) no longer leaves a ghost step behind.

## 0.72.61

* Phone: fixed tapping the bottom tabs stopping the music. The helper that lets tabs switch screens without reloading had been lost in an earlier update, so every tab tap reloaded the whole app. Tapping the tab you are already on now just refreshes it in place.

## 0.72.60

* Phone: opening Radio while a song plays no longer touches the audio. The player no longer resets the element's preload setting (which can stall it on iPhone), a playing track is never restarted from a saved position, and the player script now loads on the Profile screen too.

## 0.72.59

* Phone: the music plays only while the app is on screen. Swiping up to the home screen, switching apps or locking the phone stops it and clears the lock-screen player.

## 0.72.58

* Phone: closing or quitting the app stops the music and clears the lock-screen player. Switching to the home screen or locking the phone still keeps it playing.

## 0.72.57

* Phone: tapping a bottom tab or a link now leaves the full-screen player behind (the music carries on). Audio only stops when you press pause or start another track: a pause nobody asked for right after a screen change is undone, and a failed page load no longer reloads the app while music is playing.

## 0.72.56

* Phone Radio: the down-arrow at the top of the full-screen player is gone; swipe back from the left edge to close it.

## 0.72.55

* Phone Radio: the mini player now sits at the top and tucks itself away a few seconds after it appears (new track, play or pause) or after you touch it. A small tab at the top brings it back.

## 0.72.54

* Phone: one audio player for the whole app. A song keeps playing when you open Radio (it carries on in the Radio player, no restart), when you leave Radio (the mini player stays at the bottom), and across every other screen. It only changes when you start another track; starting one on the Works list stops Radio's queue and the other way round.

## 0.72.53

* The Help icon in the bottom tabs moved to the far right (Works, Radio, Profile, Help).

## 0.72.52

* Phone Radio: the full-screen player is a layer over Radio. A back swipe (from the left edge, or the system back) closes it and lands on Radio instead of the view before.

## 0.72.51

* Phone Radio: the full-screen player now ends above the bottom tabs, so Works / Help / Profile stay visible and tappable while it is open.

## 0.72.50

* Phone: switching tabs at the bottom (Works, Profile) no longer stops the music. The tabs remember where you were in each section, and that jump now goes through the same in-page swap. Radio still opens as its own page and carries on with what was playing.

## 0.72.49

* Phone: swiping back (or any move inside the app) no longer stops the music. Every move now stays in one page from the start, so the browser's own back swipe works with the player instead of reloading.

## 0.72.48

* Phone profile: a search box above your works list that filters as you type (title, number, or your role).

## 0.72.47

* Phone: search updates the Works list as you type (about a quarter second after you pause), without a page reload, so the player keeps playing. The address keeps your search, so going back returns to the same results.

## 0.72.46

* Phone: the back arrow is gone. Swipe right from the left edge of the screen to go back (a work goes to Works; Profile goes to Works). The page follows your finger and goes back past about a thumb-width.

## 0.72.45

* Phone: the player keeps playing while you move around the app (Works, a work, Profile, back). Links and search forms swap the page in place instead of reloading, so the audio is never cut off; it only changes when you play another track. Radio still opens as its own page.

## 0.72.44

* The player at the top of the phone app shows the SongPress seal logo instead of the "Sp" letters.

## 0.72.43

* Phone: the work page has no separate player bar any more. The album art is the play button and plays through the radio bar at the bottom (tap again to pause).

## 0.72.42

* A work page: the Written / Performed row (small photos with the names beside them) now sits inside the header card, under the album art and title.

## 0.72.41

* Phone: the back arrow moved into the top bar, before the picture, on a work and on the profile (no more separate Back line). On a work the Written / Performed line now sits above the streaming links.

## 0.72.40

* A work page is less busy: the band name replaces the genre under the title; streaming links (centred) sit above the player; writers and performers are one compact line with small overlapping photos; the favourite / rate / playlist buttons are smaller. The lyrics / ChordPro tabs are unchanged below.

## 0.72.39

* The chord sheet Print / Save PDF now lives in the Share menu (phone and editor), next to Export PDF. It only shows when the work has ChordPro, and the phone link follows the transpose.

## 0.72.38

* Phone app: Export PDF is in the Share menu of a work (next to Copy link).

## 0.72.37

* Works editor: Export PDF moved into the Share popup (next to Copy link), and the separate icon is gone.

## 0.72.36

* Works editor: an Export PDF button (download icon) beside Share in the top bar of a saved work.

## 0.72.35

* Exports: earnings to date per release (the works list and a work's Releases table, with a total). An original work shows the total of its releases. People who can see money get the full income; Export my Catalog shows only your own share. Band payments are not counted.

## 0.72.34

* Desktop works list: Export catalog now sits under the + button. Phone app: Export my Catalog button on the profile opens the same catalog list for the works you are credited on.

## 0.72.33

* Works list PDF: more publishing and release detail. Writers and publishers show their splits, and every code (ISWC, CCLI, MLC, ISRC, UPC and the rest) is listed, with band, album, type, key and time signature.

## 0.72.32

* Export PDF. On a work (desktop): an Export PDF link opens a clean page with the title, writers and splits, publishers, codes, lyrics and a Releases table. On the Works list: Export PDF for the current list (search, status and sort kept, up to 500), and Export selected PDF for ticked songs. Both open a page with a Print / Save PDF button.

## 0.72.31

* Time signatures that a spreadsheet had turned into dates (3/4 became March 4) are put back once on update (March 4 -> 3/4). The Audit log shows how many, and any others left.

## 0.72.30

* Works editor: Time signature is a dropdown (4/4, 3/4, 2/4, 2/2, 6/8, 12/8, 9/8, 3/8, 5/4, 7/4, 5/8, 7/8, 6/4, 3/2). A value a work already has is kept in the list.

## 0.72.29

* Works editor: Released is back in the Status dropdown on every work, originals included.

## 0.72.28

* Works editor: the Chord sheet (PDF) section is hidden until there is ChordPro text, and appears as soon as you type some.

## 0.72.27

* Settings: the Updates section is now at the top.

## 0.72.26

* Works editor: Lyrics added to the Type choices (Raw, Studio, AI, Live, Lyrics).

## 0.72.25

* Works editor: an original work always shows as a work (Basics with Genre, no release title or Release fields), even if it still has release details from before. A version turned into a work is cleaned up once on update (this also covers ones made with the earlier button).

## 0.72.24

* A version whose serial is changed to a plain number now becomes a real work: its release name becomes the title, the release name, band, album and release date are cleared (kept as a line in the private notes), and the editor shows it as a work. Works already changed this way are fixed once on update.

## 0.72.23

* Works list (desktop): a song with an ISRC number shows a small Released tag under its title.

## 0.72.22

* Works editor: new Type field in Basics (Raw, Studio, AI, Live). Each version has its own; a new version starts blank.

## 0.72.21

* Fix for 0.72.20: a new version reliably starts with the work's genre.

## 0.72.20

* Works editor: Genre is now in Basics on an original work, and a new version starts with the work's genre (it can still be changed per version).

## 0.72.19

* Works editor: the Labels section and the explanatory help texts under People, Publishing, Release, Lyrics and chords and the ChordPro box are removed. The chord sheet note is gone too.

## 0.72.18

* All record label credits are deleted from the database, once, when this version loads (the Audit log shows how many). Take a backup first if you may want them back.

## 0.72.17

* Works editor: the Status choices are just the writing stages (Idea, Starter, Pre-production, Production, Post-production, Finished, Released, Taken down). The older statuses are no longer offered; a work that has one still shows it.

## 0.72.16

* Works editor: Status and Writing stage are one field called Status. The writing stage wins when a work has one; the choices are the stages plus the older statuses. The Works list and work page show it.

## 0.72.15

* Works editor: the separate Artist dropdown is gone (it repeated Performing artist or band; the catalog owner is still kept in the background). Every field can be cleared.

## 0.72.14

* Works editor: Status and Artist have a blank choice at the top, so they can be cleared (Writing stage already could).

## 0.72.13

* Works editor: Duplicate version button (Versions panel). Makes a full copy of a version as the next version of the work.

## 0.72.12

* Works editor: the serial number can be changed (Versions panel). A plain number like 0300 makes a version its own work; 0012-04 makes a song a version of 0012. Taken numbers are refused.

## 0.72.10

* Works editor: cover art is shown whole in its square box instead of being cropped.

## 0.72.9

* Desktop: the play button in the Works list plays again (it still shows no drop-down player).

## 0.72.8

* Desktop: the Radio page and menu item and the drop-down player banner are removed. The phone app keeps both.

## 0.72.7

* Earnings: a share of 0, or taking someone off a work, now removes their money for that work (before, the old amounts stayed). Works nobody is credited on keep their old-catalog amounts.

## 0.72.6

* Earnings: a change to a work's writers or shares now also reaches the earnings booked to its releases. Before, the money was worked out before the new shares had been copied to the releases, so it used the old ones.

## 0.72.5

* Earnings: unmatched old-catalog lines for a work are replaced when its money is worked out again; every credit change is logged (how many quarter lines were redone); the Recalculate button now covers every source and release.

## 0.72.4

* Earnings: saving a work's credits (writers, performers, shares) works that work's money out again at once for every quarter and every source, across all its releases.

## 0.72.3

* Payments CSV: an optional add column adds a line to what is already paid that quarter (once, by its note).

## 0.72.2

* Upload: "Payments from a spreadsheet (CSV)". Adds payments that are missing, keeps ones already there, and lists any that differ without changing them.

## 0.72.1

* Profile: a profile picture maker. Choose a photo, remove its background (in the browser), pick a backdrop, zoom and drag, and save. The name strip is fixed: first name and last initial.

## 0.72.0

* Profile: a "My information" section where a signed-in person edits their own email, phone, birthday, address, website, IPI, PRO and bio. Saves through admin-ajax. Adds birthday and address columns (database 27).

## 0.71.11

* People: the Tidy logins button posts through admin-ajax (admin-post is blocked on some hosts).

## 0.71.10

* Logins never get a number on the end. When a new person's login is held by a leftover account from the old system (not an admin, no SongPress class), that account is renamed name-old and the login goes to the new person.

## 0.71.9

* People: a username that another account already uses asks for confirmation, then moves to this person; the other account is renamed to name-old.

## 0.71.8

* People: the editor has a Username field, so a manager can set a login directly. The form now posts through admin-ajax (admin-post is blocked on some hosts).

## 0.71.7

* Profile: Quarterly income shows the writer's share only (band income is left out).

## 0.71.6

* Profile: the list below the cards shows released songs only, matching the Releases card.

## 0.71.5

* Profile: Works counts one per work number (NNNN) again, and the header uses the same number as the card.

## 0.71.4

* Profile: Releases also counts songs with a release date on or before today, not only those whose status says Released.

## 0.71.3

* Profile: two cards. Works counts original works only (NNNN, never versions). Releases counts released songs.

## 0.71.2

* Profile: the list is releases, not works. Each release is listed on its own with its serial (like 0002-01); an original work only appears when it has no releases. The counts say "releases" too.

## 0.71.1

* Profile: the count of works now includes every release (version) of the works you wrote. A writer is credited on the original work and that credit carries to all its releases, so the old count only saw the originals.

## 0.71.0

* People: "Be someone else's account". Logged in as one WordPress user but filed in SongPress under another login (for example adamjyo and adam.page)? Type the SongPress login and press Take over (twice, to confirm). Its credits, class, playlists, favorites and ratings move to the login you are using, and your login takes that person's name, in the app and on desktop.

## 0.70.4

* People and band icons (the user icon in the top bar, the Profile picture, and the icons on works and lists) are shown as they are, no longer cut into a circle. A person with no photo shows their initials in a rounded square.

## 0.70.3

* Player banner: the logo is the plain "Sp" mark in the card's text color, no circle around it.

## 0.70.2

* Profile: your works were missing (Works 0, Credited on 0 songs) because only credits linked to your login were counted. Credits typed in by your name now count too, and your Songs list on the profile fills in.

## 0.70.1

* Work page: the Share button beside the player is gone for signed-in people (Share is in the top corner). Visitors on a shared link keep it.

## 0.70.0

* Work page: the album art and the song info (serial and status, title, genre) are now one card. The band, the writers and the performers sit centered under it, each in its own labelled group with names under the icons.

## 0.69.8

* Work page on phones: the Share, Favorite, Rate and Playlist buttons under the player are now four equal, centered buttons with one-word labels (your rating shows as "4 / 5"). The extra Back link is gone; the Works link above the work does that job.

## 0.69.7

* Radio: songs in a list now show the serial number above the title, the genre after the title, and the band name below it.

## 0.69.6

* Radio: "Everything" is now "All releases": every released song with audio, newest first (works with no release date, or one in the future, are left out).

## 0.69.5

* Radio: song titles and artists in a list could blend into the card on some themes (the theme's own button colour won). Radio buttons now always use the app's text colours.

## 0.69.4

* A song playing from the Works list or a work page carries on when you tap Radio: Radio opens on the Now Playing page with the same song, at the same place.

## 0.69.3

* {authors: Adam Page} (or writers) now shows just the names, once, under the title on the sheet. It no longer adds a second "Authors" line, and the work's own writers line is not repeated beside it.

## 0.69.2

* Transcriber: choosing a work is now a search box. Type a serial number or part of a title and pick from the list that appears.

## 0.69.1

* The slide-down player hides itself after a few seconds (any touch on it keeps it open). A small tab in the top middle, in the accent color, brings it back.

## 0.69.0

* Transcriber: a new step, "Put the chart in a work". Search your works, pick one and the ChordPro is saved into it (a work that already has a chart is only replaced after a second press). Opening the Transcriber with ?song=ID preselects that work.
* Transcriber: the right side now shows the printable chord sheet (the same one the work editor and Print / Save PDF use) instead of the plain preview. The Word timing service text and the chord-chip strip are gone.
* Chord sheet and PDF: guitar chord diagrams run down the right side. Chords without a stored shape (C#m, G#m, F#, Gm7 and so on) get a barre shape with its fret number.
* ChordPro: new {authors: } and {writers: } lines (also {author: } and {writer: }). They show as a small heading with the names beside it, on the sheet, in the tool and in works.

## 0.68.2

* Transcriber: when the words could not be timed (no timing key, nothing tapped), the chart no longer comes out with no chords. The lines are spread evenly over the recording and the chords are placed from that, with a note that it is approximate.

## 0.68.1

* The player banner is now a flat card in the app accent color, closer to the reference design.
* On phones, each bottom tab remembers where you were in it (a search, an open work, the playlist you were viewing in Radio), like the desktop menu does. Tapping the tab you are already on starts it over.
* A Back link sits at the top of a work page on phones.

## 0.68.0

* New Help tab on the phone: an animated, ten-step walk-through (search, play, swipe, press and hold, rate, Radio, the player, add to Home Screen, alerts) with Next, Previous and a close button. It opens once the first time someone opens the app after this update, and any time from the Help tab. Starts, finishes and skips are counted in the usage log.
* Songs played from Works or a work page now play in a banner that slides down from the top: art, title, artist, our logo, and back, pause and forward. Swipe it up to hide it.
* The phone Works list and work page now show the bottom tab bar.

## 0.67.0

* Radio redesigned. A list of playlists (Everything, Recent releases, Favorites, yours, and ones shared with you), a playlist page that looks like Works with Play, Shuffle and Edit (add, remove, drag to reorder, rename, share, delete), a mini player, and a Now Playing page with shuffle, repeat, a heart to favorite, a star to rate, volume and an Up next list. Favorites is a playlist of the songs you hearted. Recent releases is the 25 newest released songs. The music keeps playing while you move between lists. New: a usage log (plays, ratings, favorites, playlists, shares) shown at the bottom of Stats.

## 0.66.0

* Rate any work with stars, including visitors on a public share link. Favorite works. Swipe a song to the left (or press and hold) for Favorite, Rate, Add to playlist and Share. The same buttons sit above the streaming links on a work page.

## 0.65.0

* New: Radio. Playlists of works that have audio, played one after another with previous/next, shuffle, a seek bar and lock-screen controls. Make a playlist on the phone or the desktop, add and remove works, reorder them, and share it with everyone who can see those works. "Everything" plays every work with audio, shuffled.
* The phone now has a row of icons along the bottom: Works, Radio, Profile. Radio is also in the desktop rail under Works.

## 0.64.4

* The Transcriber now opens inside the app with the rail beside it (on a phone it still opens as its own page).

## 0.64.3

* The word timing key now lives in Settings (Word timing), where only managers can see, replace or remove it. The Transcriber page only says whether one is saved.

## 0.64.2

* Transcriber now has its own item in the rail, and the Transcriber page has a Back to SongPress link.

## 0.64.1

* Transcriber: until a key is saved, the setup box for word timing sits at the top of the page, open, so it is easy to find.

## 0.64.0

* New: the Transcriber. A WordPress page called Transcriber (made for you) that listens to a recording and writes the ChordPro. The key, tempo and chords are found in the browser; the words are timed by the free Groq Whisper service (paste a free key once, no card) and matched to your lyrics, so each chord lands on the word it falls on. If you skip the service you can tap the lines in instead.
* A new waveform button beside the ChordPro button in the work editor opens the Transcriber over the work and puts the chart into the song with Use in song.

## 0.63.145

* Fix: the page a login link opens was blank (a broken placeholder in its greeting). It now shows "Choose your password". Added a test so this cannot return.

## 0.63.144

* People: names that are bands no longer appear in the Everyone list (unless someone has a login under that name).

## 0.63.143

* People: the button on each row is now "Copy login link". It makes a one-time link and copies a ready-to-send message to the clipboard instead of opening the person page.

## 0.63.142

* People: "Alerts to your phone" is now a collapsed section with a one-line summary, and a compact grid of names when opened.

## 0.63.141

* People: deleting a person no longer refuses when they have credits or earnings. Their credits stay on the songs.

## 0.63.140

* People: every person now has a Login link section (and a Login link button on their row) to send or copy a password link; people without a login or class are told what to do first.

## 0.63.139

* People: a trash can on every person in the list (and on their page). Press it once to arm it, again to delete. It removes their profile and their SongPress access; their login is kept. A person who is credited on songs or has earnings, a manager, and you yourself cannot be deleted.

## 0.63.138

* Fix: buttons in People (Save changes and others), Notes, Sessions, Pitch and Settings no longer drop you on the home page. The address they send you back to was being read from the page the form was handled on (the site's front door); it now comes from the form's own return address, the page you were on, or the app page.

## 0.63.137

* A ChordPro reference sits under the ChordPro box in the work editor and in the ChordPro tool: every directive with its short form and what it does. Tap one to put it in the box at the cursor.

## 0.63.136

* Chord sheet follows the ChordPro standard for breaks: {column_break} (or {colb}) starts the next column, a second one starts a new page, and {new_page} (or {np}) starts a page. When a chart has any of them, those breaks are used instead of the automatic layout.

## 0.63.135

* Chord sheet: if everything fits in the first column, it stays in the first column.

## 0.63.134

* Chord sheet: the two columns are laid out by whole sections, so a section is never split and no stray lines are left in column two. If the song fits the page, column two starts after the first chorus (or at the most even section break); a longer song fills column one, then column two, then the next page.

## 0.63.133

* Chord sheet: when the song fits on the page, the second column starts right after the first chorus. Longer songs flow as before.

## 0.63.132

* The chord sheet is always the standard letter page with two columns of song sections, on phones too (it is scaled to fit the screen). The one-column phone layout is gone.

## 0.63.131

* Work page: a transpose tool sits above the chord sheet (down or up a half step, the key shown in the middle, a sharp/flat switch and a reset). It only appears with the ChordPro sheet and hides on the other lyric tabs. Print and share carry the transposed key, and the print and share links now open the sheet as a preview first.

## 0.63.130

* Work page: when a work has ChordPro, the chart is shown as the printable chord sheet (the PDF layout) at the top of the lyrics, with a print icon (print or Save as PDF) and a share icon (sends a link to the sheet). On phones the sheet reflows to one column at full size; printing keeps the two-column page.

## 0.63.129

* Fix: the Chord sheet publisher information and logo now save as soon as you change them. Before, they only saved if you pressed Save changes at the bottom of Settings, so leaving the page lost them.

## 0.63.128

* The work editor shows the printable chord sheet under the ChordPro box ("Chord sheet (PDF)"), updating as you type, with a Print / Save PDF button.

## 0.63.127

* New Settings > Chord sheet: publisher information (printed on the bottom line) and a branding logo (top right of the sheet). The bottom line shows the work's CCLI number, or its ISWC when there is no CCLI number. Opened from a work, the ChordPro tool reads those numbers from the work (or its original).

## 0.63.126

* ChordPro tool: Print / Save PDF now makes a SongSelect-style sheet: title, writers, Key | Tempo | Time, two columns, numbered section headings (VERSE 1, CHORUS 1...), bold chords over the words, and a CCLI Song # line at the foot. Use {artist}, {composer}, {key}, {tempo}, {time} and {ccli: 123456} in the chart. Intro, instrumental, outro and tag sections are recognised.

## 0.63.125

* Streaming icons no longer sit on white circles; the logos show on their own.

## 0.63.124

* Work page: the streaming icons are centered in one full-width row directly above the player.

## 0.63.123

* The streaming icons are copied into the WordPress Media Library (titled "SongPress streaming icon: ...") the first time a signed-in user with upload rights opens a page that shows them, and are served from there from then on. Google's address is only a fallback until that import works.

## 0.63.122

* Streaming icons now use each service's own icon from Google's free favicon service, on a white circle. The first letter shows if one cannot load.

## 0.63.121

* Streaming icons use the services' own logo marks (loaded from the Simple Icons set on jsDelivr) in white on each service colour. If a logo cannot load, the first letter shows instead.

## 0.63.120

* Work page on phones: streaming icons are bigger, sit in one row under the writers (above the player) with white letters, and the band and writer icons are 64px.

## 0.63.119

* Desktop works editor back to how it was: no streaming widget and the original icon sizes. The widget and larger icons stay on phones.

## 0.63.118

* The streaming widget above the editor player is always shown, with a hint until the version has links.

## 0.63.117

* The work page in the app now shows the streaming icons above its player, and the band and writer icons there are larger (48px).

## 0.63.116

* Fix: the streaming icons above the player now appear (the script ran before the Links section existed).

## 0.63.115

* Band and credit icons in the works editor are larger (44px).

## 0.63.114

* A row of streaming icons (Spotify, Apple Music, Amazon and so on) now sits above the player, built from the version's Links. Tap one to open that service, in its app on a phone. It updates as links are pasted or edited.

## 0.63.113

* Paste links from DistroKid now keeps the web addresses hidden behind the names (Spotify, Apple Music...) when you paste copied page text. If only names come through, it says so.

## 0.63.112

* Writers, publishers and performers are now drop-downs filled from People (and Publishers), with the profile icon beside each. "+ Someone new…" lets you type a name that is not in the list. Choosing a writer fills their IPI.

## 0.63.111

* Works editor: the Performing artist or band drop-down shows the band's icon (its photo, or its initials) beside the name, and changes as you pick.

## 0.63.110

* Bands and Artists are now one list. The Artists tab is gone: every band on the Bands tab is also an artist, and every existing artist gets a band page (matched by name, nothing is deleted). A band's page has a Catalog settings section with what the Artists page had: usual writer and publisher, logo, default art, accent color, footer, PRO and radio link. Songs keep their artist.

## 0.63.109

* Works editor: Performing artist or band is now a drop-down filled from the bands and artists lists. A value a work already has stays in the list.

## 0.63.108

* Works editor: the ISRC is now entered with the Release details, not under Publishing.

## 0.63.107

* Works editor: the audio player is now a clear play/pause button, a draggable playhead and the time and length, the same in every browser.

## 0.63.106

* Works editor: the cover art and audio column is wider and the audio player has room for its full controls (scrubber and time), not just the play button.

## 0.63.105

* Works editor: the note about tinted fields now sits beside the Basics heading instead of under it.

## 0.63.104

* Works editor: removed the Cover art and Audio labels above the boxes. The palette icon stays at the right of the cover art.

## 0.63.103

* Works editor: the audio player loads the track length up front so the full player with its playhead shows, and the delete icon is on the right.

## 0.63.102

* Works editor: removed the Choose another and Remove links under cover art and audio (dropping a file in replaces it). A trash can icon now sits to the left of the audio track, and in the corner of the cover art, to remove it.

## 0.63.101

* A new version takes the lowest version number not in use, starting at -01, so a gap left by a deleted version is filled first.

## 0.63.100

* Works editor: a Create a version button beside the Release heading.

## 0.63.99

* Works editor, Links: new "Paste links from DistroKid" box. Paste the HyperFollow text and the Spotify, Apple Music, iTunes, Amazon (and other) links are added to that version, skipping DistroKid's own page links and ones already there.

## 0.63.98

* Works editor: the Open the ChordPro tool button is now a music note icon in the accent color, beside the ChordPro label.

## 0.63.97

* Works editor: performers now have a Share % box, like writers and producers. Leave it blank to use the default performer share from Settings > Earnings (it shows as the grey hint).

## 0.63.96

* Works editor: writers (and other credits) show two per row on wide screens, one per row on narrow ones.

## 0.63.95

* Works list: sorting by Serial now sorts as numbers (then by version), so 2450 comes before 2509 and 2515.

## 0.63.94

* Works editor: the delete button turns into a red "Click again to delete" button instead of a pop-up. It resets after four seconds if you do not click.

## 0.63.93

* The works editor's Save button is removed from the page itself.

## 0.63.92

* Fix: the Save button in the works editor is now really hidden (autosave was already on).

## 0.63.91

* The Cover art tool button is now an artist's palette icon in the accent color.

## 0.63.90

* Works editor saves as you type. There is no Save button; a green "Updated" shows in its place for three seconds after each save. A new work is created as soon as it has a title (or is a Starter).

## 0.63.89

* A work whose Writing stage is Starter no longer needs a title. Writing stage now shows on every work, including a new one.

## 0.63.88

* Writing stage choices: Idea, Starter, Pre-production, Production, Post-production, Finished, Released, Taken down.

## 0.63.87

* Works editor: Writing stage is now a drop-down (Starter, Idea, Draft, Demo, Recorded, Mixed, Finished, plus any stage a work already has). A work whose stage is Starter is named Starter in the Works list.

## 0.63.86

* Fix: the Settings buttons in the app (Check GitHub now, save settings, create pages and others) did nothing and dropped you on the homepage, because their handlers were only loaded inside wp-admin. They now load for the app's own form address too.

## 0.63.85

* Settings screens in the app: buttons such as Check GitHub now return to the app instead of the site homepage.

## 0.63.84

* Works list: the total number of works in the system shows after "Show 100 works".

## 0.63.83

* The phone test now also reaches the phones of whoever gets alerts, and names the person and device for each answer.

## 0.63.82

* Settings > Notifications: separate test buttons for your computer and your phone, plus the alert test. A device is told apart as phone or computer once its bell has been turned off and on again.

## 0.63.81

* The notification test now lists every device it tried with the push service's answer, so a device that refuses can be seen.

## 0.63.80

* The notification test now names the devices it reached (for example iPhone, Home Screen app, or Mac, Safari), so you can see where it went. Turn the bell off and on again on a device to give it a name.

## 0.63.79

* iPhone directions now start from the menu icon at the left end of Safari's address bar, as on current iOS.

## 0.63.78

* Add to Home Screen directions now match current iOS Safari: three dots, Share, Add to Home Screen, keep Open as Web App on.

## 0.63.77

* On phones, an amber bar at the top of the app offers Add to Home Screen (with steps for iPhone and Android). It disappears once SongPress runs as a Home Screen app, and can be dismissed for a week.

## 0.63.76

* Turning on notifications now shows a clear step-by-step panel: how to add SongPress to the iPhone Home Screen, where to allow notifications in the phone's settings, and what to check if nothing appears.

## 0.63.75

* The notification test buttons (Settings and People) work in place and show the answer beside the button instead of loading the homepage.

## 0.63.74

* Notifications: Done (and Mark all done) now update the list in place, without reloading the page.

## 0.63.73

* On a computer, the blocked-notifications message now says how to allow them in the browser, and a failed turn-on shows the real reason.

## 0.63.72

* The app's Works list (and the work page when there is no release title) shows the genre, not the style.

## 0.63.71

* The phone menu is gone. The notifications bell now sits to the right of your name on the Works list.
* New Notifications section in the desktop rail with a count badge for ones not dealt with. Mark each done, or all at once. The badge updates live, and alerts are pushed to adam.page's phone.

## 0.63.70

* A version with no release title yet now shows the work's name (in grey italics) with its style, on the phone cards and at the top of the work, instead of "No release title".

## 0.63.69

* Phones: a menu button (bottom right) opens the full menu as a drawer, so Settings, People and Log out can be reached in the app on a phone.
* The notifications bell now sits to the right of your name in the menu: a bell with a slash when off, solid amber when on. Tap it to turn notifications on or off.

## 0.63.68

* Settings: a Notifications box with "Send a test to my phone" and "Send a test alert". It shows whether the signing key is ready and how many phones are on, and when a test does not arrive it says why (no phone turned on, key missing, or what the phone's push service answered).

## 0.63.67

* People: "Alerts to your phone". Choose who gets a phone notification when something happens that you would otherwise only see on the desktop (someone forgot their password, or chose one from a link). Until you choose, alerts go to adam.page, or to every Manager if there is no such login. A "Send a test alert" button checks it.

## 0.63.66

* Money: each person's card now scrolls sideways through the quarters (oldest on the left, opening at the newest). The labels on the left and the All time column on the right stay in view. Tap a Paid or Left amount to record or edit a payment, as before.

## 0.63.65

* Login page: "Forgot my password". The person enters their username or email; every Manager is notified on their phone and sees a "Forgot their password" box at the top of People (plus a count on the People menu item) with Send a password link, Email it and Dismiss.
* Password links are made for one person only and the page greets them by name. The link comes ready to paste into a text message ("Hi Abby, here is your personal SongPress link...").
* People: Send a notification now lists everyone who has notifications on, says who has not, and each person's page has its own Send box.

## 0.63.64

* The app can be saved to a phone's Home Screen and send notifications (Android, and iPhone with iOS 16.4 or later). Each person turns them on from the bell in the app menu; a test is sent when they do. People are told when a payment is recorded for them.
* People: "Send a notification" lets a Manager message one person or everyone who turned notifications on.

## 0.63.63

* People: send a password link. On a person's page, "Send a password link" makes a one-time link (copy it, or email it when they have an address). It opens a page where they choose their own password and signs them in; the same link works when someone forgets their password. It lapses after a week.
* People: "Bring old accounts across" brings the old plugin's usernames and passwords over, so earlier users can sign in. Writers and contributors become Writers, members become Viewers.
* The old addresses work: /desktop and /app both open the app (pages are made, or taken over if the old plugin left them), and old ?swp_view= links land on the matching screen.

## 0.63.62

* Settings > Earnings: shows how earnings are worked out and lets you change the numbers. Set the default performer share and whether bands pay out less their performers, recalculate DistroKid splits, and check any person song by song, with each performer share editable in place. Changes go in the activity log.

## 0.63.61

* Money: a new Bands section under the persons. Each band shows its DistroKid money by quarter, less the performers' shares, with a Pays to box. Whoever you pick sees that money on their card as Band. Payees from the old catalog are brought across.

## 0.63.60

* Activity log: every payment recorded, edited (what changed, old to new) or removed, and every expense added or removed, is now written to the log with the person, quarter, amount and date.

## 0.63.59

* Money: each person card now lists every quarter down the page (newest first) in a box that scrolls up and down, with a sticky heading and an All time row. Click a Paid amount to edit or remove that payment; click Left or an empty Paid to record one for that quarter. The quarters picker now sets the chart.

## 0.63.58

* Money: edit a payment from its history (pencil icon): change the quarter, amount (negative for a correction), date and note. Moving it to a quarter that already has a payment for that person folds the two together.

## 0.63.57

* Money: old payment lines are brought across from the rows already stored when you update (no new upload needed), so Paid and Left on the person blocks fill in.
* Money: a Quarters picker on the person blocks and the chart: last 8, any single year, or every quarter.

## 0.63.56

* Works list: the sort you chose is remembered with your account, so the list, Back to Works and Previous / Next in the editor all use it. Click the active heading a third time to go back to the default order.

## 0.63.55

* Works editor: a sticky top bar with Back to Works, Previous and Next, Share, Delete (asks first) and Save, all as icons. The old Save bar at the bottom is gone.

## 0.63.54

* Works editor: Save stays on the work (and keeps the list search for Previous and Next).
* Rail items remember where you were: leave Works or Notes and clicking it again returns to the work or note you had open, with its search. Clicking the item you are already on starts it over. Notes keep the open note and search in the address.

## 0.63.53

* Works editor: Previous and Next buttons at the top, with where you are in the list ("3 of 41"). They follow the list you came from, including its search, status filter and sort. Unsaved changes ask before you leave.

## 0.63.52

* Money: DistroKid statements now credit each performer their performer share (25% when none is stored, as the old catalog did) instead of dividing the whole statement among them; quarters credited the old way are worked out again once on update.
* Money: the old catalog "Q4 correction" payment lines now come across (as corrections on that year Q4).

## 0.63.51

* Money: payment lines from the old catalog (paid_entry) now come across as paid, so what each person is owed is no longer overstated. Loading the catalog again also fixes lines imported earlier as unpaid.

## 0.63.50

* Money chart is now one bar per quarter: income above the zero line (kept part in stream colors, the part that went out in translucent grey, total on top), payouts and expenses below it, with the net shown when a quarter ran at a loss.

## 0.63.49

* Money chart now shows money out too: each quarter has a second column of payouts and expenses beside the income column.

## 0.63.48

* Money: all earnings by quarter is now a stacked column chart, each income stream a part of the column, with a legend, totals on the columns, hover amounts and a table view.

## 0.63.47

* Money: the all-earnings-by-quarter table at the top uses the same layout as each person's block (quarters across, streams down, a Total row).

## 0.63.46

* Money: income and accounting are one section, a block per person: streams by quarter, Total with paid checks, Paid and Left rows, a Record a payment button and history, a summary strip and a find box.

## 0.63.45

* Money: income table lists each person on a header row, their streams beneath, then a Total row (with the paid checks). Accounting is now a summary strip plus a card per person with a progress bar, what is owed, a Record a payment button and the payment history.

## 0.63.44

* Money: the income table now shows each person's quarters broken down by income stream (DistroKid, MLC, ASCAP, CCLI, Band) by default, with a Totals only switch.

## 0.63.43

* Money: each person's photo (or initials) sits to the left of their name in the income and accounting tables.

## 0.63.42

* Money: tidier layout for the Pay forms, and the paid check no longer shows its hidden label as visible text.

## 0.63.41

* Money: in the income table a green check marks each person and quarter that has been paid in full; an amber check means partly paid (hover for the amounts).

## 0.63.40

* Bands: a "Paid to (payee)" field on each band's page. That band's DistroKid earnings (every song released under the band) now show in Money as a Band income stream for the payee, in the income table, in Accounting (owed to date), and in the payee's own earnings.

## 0.63.39

* Money (was Stats) on the desktop menu: an income table with every person by quarter across all streams (switch to see each stream), and an Accounting table showing earned, paid and owed to date per person, with a Pay form that records a payment against any quarter and a payment history you can undo.

## 0.63.38

* Every SongPress button, upload and download that used wp-admin/admin-post.php now goes through the site's own address instead (some hosts block admin-post.php for front-end sign-ins, so uploads such as DistroKid statements quietly did nothing). Same handlers and permission checks.

## 0.63.37

* Activity log: note changes are recorded with what moved (title/date/place/etc. old → new, characters added and removed); a stretch of autosaves folds into one entry. Browser note imports are logged too.

## 0.63.36

* Notes: no Save button; notes save as you type (about a second after you pause, and when you leave the page). Typing during a save is never lost.

## 0.63.35

* Notes: the list loads a slim version of each note (preview and tags); a note's full text loads when you open it, body search and export ask the server. The page is less than half the size.

## 0.63.34

* Notes: saving, deleting and pinning now go through admin-ajax (sites that block admin-post.php could not delete); delete is one click; select mode has Delete selected and Select all shown.

## 0.63.33

* Notes: the list shows the newest 150 and loads more on request, so thousands of notes no longer freeze the page.

## 0.63.32

* Notes: the screen no longer runs out of memory with thousands of notes (it reads and packs them in small slices).

## 0.63.31

* Notes import: "Continue now" and the server-folder import no longer use admin-post.php (blocked on some sites); they run through admin-ajax with a live progress bar and carry on by themselves.

## 0.63.30

* Notes import: Bear links to other notes and people (bear://…) are cleaned down to their words, and a key of ? or tempo of ?bpm is left blank.

## 0.63.29

* Notes import from a folder on the server: put the notes (or a zip) in the incoming folder shown on the Notes upload panel with FTP or the host's file manager, and press Import. No browser upload involved.

## 0.63.28

* Notes import: choose one zip of all the notes. A zip is one file for the browser, so there is no limit on how many files it can open at once, and the server reads it 150 notes at a time.

## 0.63.27

* Notes import: every file is read into the browser first (retrying a few times for files that only download when opened, such as ones kept in iCloud or Dropbox), so unreadable files are named up front instead of failing mid-import.

## 0.63.26

* Notes import: if the server stops on a note, the Notes upload panel names that file.

## 0.63.25

* Notes import: the rest between batches of 200 is 2 seconds.

## 0.63.24

* Notes import: a file the server refuses as an upload is sent again as plain text in an ordinary form field, which gets past upload filters and firewalls; only a file that fails both ways is skipped and named.

## 0.63.23

* Notes import: the files go in batches of 200, with a 30 second rest between batches and the batch number on the progress bar.

## 0.63.22

* Notes import: a file the server will not take no longer stops the import. A batch that fails is resent one file at a time; the file at fault is skipped and named at the end. Pictures embedded in a note's text (which can make one note several megabytes) are removed before sending.

## 0.63.21

* Notes import: when a batch is refused, the message now shows what the server actually answered.

## 0.63.20

* Notes import: sends 10 files at a time, pauses 10 seconds after every 100 files, and if the server stumbles it waits and tries that batch again (up to 4 times) before stopping.

## 0.63.19

* Notes import: the browser now sends the files 20 at a time (or 4 MB at a time) and shows a progress bar, so thousands of files never meet the server's limit on files or size per upload. A batch that fails says where it stopped; notes already added are kept.

## 0.63.18

* Notes import: if the server stops an import (a blank page), the reason and the server's limits are shown on the Notes upload panel next time; an upload over the server's size limit now says so; the panel shows the largest upload this server takes.

## 0.63.17

* Notes import: big imports (thousands of notes) no longer run in one request. The files are staged on disk and imported in short steps with a progress bar and a Cancel button; a note that fails is skipped instead of stopping the import, and non-UTF-8 files are converted.

## 0.63.16

* Notes: the Position line (here, clear and the coordinates) is hidden; the map stays.

## 0.63.15

* Notes: a small calendar above the search. Days that have notes carry a dot; click a day to show only that day's notes, click it again to clear.

## 0.63.14

* Notes: the export button above the list opens a menu with the open or selected notes as .md, all as .md, .bear or .textbundle, and the Days, Map and ChordPro tool pages.

## 0.63.13

* Notes: the page is locked in place and only the columns scroll (tags, list, note, details).

## 0.63.12

* Notes: the Days, Map, ChordPro tool and export links at the bottom of the details panel are gone; the location map is shown there instead, and clicking it sets the note's position. Fixes the map, which the audio change in 0.63.11 had broken.

## 0.63.11

* Notes: an audio link now takes two rows, not three or more. The long address is kept out of the text (it is saved with the note as before) and the pencil on the player changes it.

## 0.63.10

* Notes: the audio block shows the name above a slimmer player.

## 0.63.9

* Notes: an audio link shows its player right where the link is, covering the link text. Press the pencil on the player (or click into the link) to edit the link.

## 0.63.8

* Notes: audio players sit at the top of the note, where they are always in view (they used to sit below the whole text).

## 0.63.7

* Notes: audio links get a player even when the link is split over two lines, and any link to an mp3, wav, m4a, ogg or flac file becomes a player.

## 0.63.6

* Updates: the check reads the version from GitHub's API first (fresh within a minute of a push) and falls back to the raw file, which GitHub can serve up to five minutes late.

## 0.63.5

* Notes: the audio box drops in at the cursor, and the audio is inserted there.

## 0.63.4

* Notes: the audio button opens a box. Drop audio files on it to add them to WordPress media, or click it to search the Media Library or upload. Inserted audio links show a player under the note and in preview.

## 0.63.3

* Works list: the length dropdown sits in front of the search. Notices such as Deleted 5 songs pop in and fade away. Deleting no longer asks for confirmation.

## 0.63.2

* Works list: choose how many works to show, 100 to 1000 in steps of 100 (replaces the All registrations and All agreements buttons, which stay in the sidebar).

## 0.63.1

* Works list: bulk edit is off until you press Bulk edit (remembered), and its Delete selected button stays hidden until you tick Show delete.

## 0.63.0

* Works list: tick works (or the box at the top for all) and a bar appears to set their Status, Genre, Style, Band or Themes in one go, or delete them (Managers). Works you cannot edit are skipped, and so are fields that do not apply to an original work.

## 0.62.1

* Delete: a deleted work's serial number is never given to a new work. Expenses, activity and pitches are kept but unlinked, its pitch kit and (for a whole work) its registrations go with it, and the audit log files it under Works. A version's button now says Delete this version.

## 0.62.0

* Works can be deleted. In a work's editor, under Versions, Managers get a Delete section with a confirm box. Deleting an original work also deletes its versions; deleting a version removes only that version. Earnings already paid stay on the books.

## 0.61.4

* Updates: nothing is remembered. Every look at GitHub is a fresh one, and opening Plugins or Updates always makes one.

## 0.61.3

* Updates: opening Plugins or Updates always checks GitHub afresh (at most once a minute); SongPress also checks every hour and installs a newer version by itself. A Settings checkbox turns automatic installing off.

## 0.61.2

* Loading a whole database file now also fills the screens (notes, statements, payouts, art, agreements, registrations, photos). A new button fills them from rows already stored, with no new upload.

## 0.61.1

* Uploading audio no longer also saves the picture embedded in the file as a second Media Library item. Only the audio and its name are kept.

## 0.61.0

* Settings: a tool to load a whole old database (a SQLite file or an .sql dump). Every table and row is stored in SongPress's own database, even where no screen uses it yet. Works in short steps that continue by itself, and skips rows already stored.

## 0.60.0

* Upload / Download: one catalog upload does it all. After the songs are in, the same file also brings the photos and bios, statements, notes, ratings, art, agreements and registrations. The separate photos and catalog options are gone.

## 0.59.3

* Profile: each song shows what the signed-in person has earned from it, not the song's total.

## 0.59.2

* Works list: shorter search hint so it fits on a phone.

## 0.59.1

* Search: every song search (works list, admin list, pitch picker) finds writers, performers, artist, title, serial number, lyrics, style and theme.

## 0.59.0

* Profile: a quarterly income chart under the Works and Released cards, and a list of the songs the person wrote or performed with what each has made on DistroKid.
* Shared songs stay readable without logging in; the works list and profile still need a login.

## 0.58.0

* Work view: ChordPro, Chords and lyrics and Lyrics are tabs that switch the chart in place; a share icon sits at the far right of the top bar.

## 0.57.1

* Work view: nothing is shown under the chart any more (the donate link no longer follows it).

## 0.57.0

* Work view: the audio player runs the full width of the screen under the cover art and title. Only an original work shows the work name; a version shows its release title. The authors are one row of icons under the artist (writers only, no names, swipe sideways if there are many), and the credits block under the chart is gone.

## 0.56.3

* The work view has the cover art on the left, with the title, artist and audio player to its right.

## 0.56.2

* Phone works list: the cover art is on the left of each card and is a player (a play symbol shows on works with audio). Tapping anywhere else on the card opens the work.

## 0.56.1

* Phone works list: only an original work shows the work name. A version shows its release title, or "No release title" if it has none.

## 0.56.0

* Phones: the works list is a stack of cards. Each card has the cover art on the right, and on the left the work number, then the release title (the work title if there is none), then the artist, with the style at the far right of the artist line.

## 0.55.0

* The work view has the title, the artist and the audio player on the left and the cover art in the top right corner. Under it comes the best chart the work has: ChordPro, then chords and lyrics, then lyrics (the other levels stay one tap away). Credits move below the chart.

## 0.54.0

* Phones: the top of the page is the person's picture and name, and tapping it opens the profile (which has a "Works" link back). Under it comes the search box and the works list, with no column headings, no "Works" title and no Works/Profile tabs along the bottom.

## 0.53.1

* Phones: the Share button stays on the title row, the cover art box is a sensible size, and writer rows give the name its own room with IPI on a second line.

## 0.53.0

* A Share button replaces "View song" at the top right of the work editor. It opens a popup with the work's public link: copy it, or send it with your device's share sheet where one exists. The link shows the song only, never splits, codes, notes or money.

## 0.52.4

* The "View song" link is removed from the work editor.

## 0.52.3

* The Art and audio card and the Basics card are the same height. On the original work, Other titles grows to fill the space.

## 0.52.2

* The empty audio box shows an empty player instead of a description. Click it, or drop a file on it, to add audio.

## 0.52.1

* A "Cover art tool" button sits to the right of the Cover art label and opens the Art studio for that work in a new tab.

## 0.52.0

* Cover art is a drop box: drop an image on it or click it to pick one. Audio is a player box: drop a file on it or click it to choose from the WordPress Media Library. The upload buttons and link boxes are gone.

## 0.51.0

* Cover art and an audio player now sit at the top left, beside Basics, on every work, the original work included. On a phone they stack above Basics.

## 0.50.0

* The Share section is gone. Every song is shareable: each one has its public link from the moment it is made, and songs that had none get one on update. The link shows the song only, never splits, codes, notes or money.

## 0.49.0

* The Lists screen is gone. Statuses are the built-in set. The genre dropdown offers the built-in genres plus every genre typed on any work: a new one appears as soon as a work has it and disappears when no work does. Nothing to maintain.

## 0.48.4

* History now records when a new version is created (on the song it came from and on the version itself), when a release is scheduled (a future release date is set), and when a song is marked Released.
* Dropdowns are the same height, width and text size as the other fields.
* A version shows four writer rows, one performer and one producer unless more are filled in.

## 0.48.3

* The Status and Genre dropdowns now also offer the options from the old work editor (Starter, Scrapped, Scratch, Studio Demo, Pre Production, Production, Post Production, Taken Down, Outside; and Folk, Country, Pop, Rock, Americana, R&B, Hip-Hop, Gospel, Jazz, Electronic, Soundtrack, Other). No other dropdown changed.

## 0.48.2

* The heading of a version shows the work title again, not the release title. The release title stays in its own field.

## 0.48.1

* The date fields in the work editor (written on, copyright date, release date, produced on) open a calendar picker. A date that is old free text rather than YYYY-MM-DD stays a text box so it is never blanked.

## 0.48.0

* On a version, the top field is now "Release title" (the name of that release, often different from the work title). The work title itself is set on the original work and is the same on every version. The heading shows the release title when there is one.
* Works are never archived: every work is active. The archive buttons, notices and Archived tab are gone, and any work marked archived becomes active once, on update.

## 0.47.3

* Every version now carries the original work's title. A title a version had of its own moves to its Release title when that is empty, so no name is lost. A hint under the title on a version says renaming changes every version.
* Fix: the one-time catch-ups from 0.43.1 (clear copied per-version fields) only ran when the plugin was activated, not when it updated. They now run on update, together with the title change.

## 0.47.2

* DistroKid and UPC numbers now belong to versions, like the ISRC. They show on versions (tinted), not on the original work; they are not copied to new versions or synced between versions.

## 0.47.1

* The work editor no longer has the row of buttons (Registrations, Agreements, Pitch, Art studio, ChordPro tool) under the title. The serial number (NNNN-VV) is now the same size as the title and sits in line with it.

## 0.47.0

* On a version, the fields that belong to that version only (status, writing stage, release, art and audio, performers, producers, DistroKid and ISRC, links, style, prompts, private notes) are tinted blue, with a small key at the top. Shared fields keep the normal colour.

## 0.46.4

* Choosing a writer from the People list also fills in their picture (or initials), next to their IPI.
* The ChordPro tool now opens with whatever is in the ChordPro box every time, not only the first time. Before, opening it a second time without reloading the page showed the earlier text.

## 0.46.3

* DistroKid numbers are no longer shared between versions. In the old catalog 93 works have a different DistroKid number on each version, and syncing would have overwritten them. The original work can still hold its own DistroKid number; each version keeps its own, like the ISRC. Everything else shared stays shared.

## 0.46.2

* Publishing numbers now also list Copyright no., Work ID and UPC. A second number of the same kind gets its own field labelled "Alt" (Alt 2 for a third). Writers start with four rows and sit closer together.

## 0.46.1

* Publishing numbers are always listed, empty or not: ISWC, ASCAP, BMI, MLC, CCLI and DistroKid (plus the ISRC on versions). No more "Add a code". Any other code already saved is kept.

## 0.46.0

* Writer names are a pick list from the People table (you can still type a new name). Choosing a person fills in their IPI. Writer, IPI and share sit on one line, two writers to a row when the page is wide enough.

## 0.45.1

* Writers are laid out two to a row, each with name, share and IPI. The Account box is gone; a writer who was already linked to an account stays linked when you save.

## 0.45.0

* New Publishing card right under People and splits: publishing numbers (ISWC, ASCAP, BMI, MLC, CCLI, DistroKid and so on), then publishers and labels. Links now have their own card on versions only.
* On the original work, the Release card lists the released versions, each linked, with a short summary (date, artist, album, genre, key, tempo).

## 0.44.4

* The left rail stays put while the page scrolls, even when the theme wraps the page in something that would carry it away (a transform or similar): if the rail moves, the app lifts itself out of that wrapper.

## 0.44.3

* The original work's Codes and links card now opens by default, with the publishing numbers (ASCAP, BMI, MLC, CCLI, ISWC, DistroKid, UPC and others). All of them are shared by every version except the ISRC. A DistroKid number found on a version moves up to the original once.

## 0.44.2

* Artist is now chosen on each version, in the Release card next to the performing artist or band. The original work no longer shows it.

## 0.44.1

* The original work's People card now says its people are shared by every version.

## 0.44.0

* The original work (NNNN) now holds only the shared details: title, other titles, written on, copyright date, lyrics, chords, ChordPro, story, themes, writers, publishers, labels and ISWC/CCLI/MLC codes. Its editor no longer shows release, audio, art, style, prompts, notes, performers, producers or links.
* Saving any of those shared details, on the original or on a version, copies them to every other version of the song. Each version keeps its own per-version fields. History records "Shared details updated".

## 0.43.1

* One-time catch-up for existing versions: a per-version field that is still identical to the original work (style, prompts, notes, release details, audio, art and so on) is cleared; anything edited in the version is kept. Versions with no labels get the original's labels. Runs once on update.

## 0.43.0

* New versions now share only: title, other titles, written on, copyright date, lyrics, chords, ChordPro, story, themes, writers, publishers, labels and ISWC/CCLI/MLC codes. Status, writing stage, artist, release details, audio, art, style, prompts, private notes, performers, producers, ISRC/DistroKid codes, links and the pitch kit start fresh for each version.

## 0.42.0

* Work editor: Release is now its own open card after People and splits, holding everything that belongs to one version (release title and date, album, band, genre, key, tempo, time signature, format, produced on). A new version now starts with those, plus audio and art, empty; the title, lyrics, chords, story and writers carry over.

## 0.41.0

* Work editor simplified to one scrolling page of cards, like the old catalog: Basics, People and splits, Art and audio and Lyrics and chords are open; Release, Codes and links, Story and notes and Versions and sharing fold away until you click them. The side tabs are gone and the tools (Registrations, Agreements, Pitch, Art studio, ChordPro) sit in one row under the title.

## 0.40.1

* "Songs" is now "Works" everywhere (list heading, tabs, back links, Activity). The Works list has All registrations and All agreements buttons.

## 0.40.0

* Pitch: the rail shows a count of follow-ups that are due. A band reuses its bio across songs. A logged pitch can be changed to a different place or recipient. Logged pitches appear in the Activity log.

## 0.39.0

* Pitch: paid routes are back (Play MPE, Groover and others), and every place carries a badge: green Free, amber Free + paid, red Paid. Free ones are listed first.

## 0.38.3

* Pitch: every route is now one an independent can use directly. Removed Play MPE (label servicing), Pandora AMP and the DistroKid/YouTube entry (need an existing account).

## 0.38.2

* Pitch: removed Apple Music Pitch and Amazon Music for Artists (they need an artist profile you already have access to).

## 0.38.1

* Pitch: removed Spotify for Artists, since only artists who already have access can use it.

## 0.38.0

* Pitch rebuilt around a "Pitch a song" button. A four-step popup walks you through it: pick the work, add the files (upload a WAV, bio or photo, or search the Media Library) and bio, check publisher and rights, then pick where to send it and get the exact words to paste. The page itself now tracks your pitches, follow-ups and outcomes. Plain-language help on every step, drawn from Spotify, college radio and sync-library guidelines.

## 0.37.0

* New Pitch page in the rail: where to pitch (radio, playlists, worship, sync), ready-to-send radio, Spotify and email copy plus a one-sheet built from each work, and a pitch log with follow-up dates and outcomes. A Pitch button is also in the work editor.

## 0.36.3

* Rail: the subtitle fits on one line.

## 0.36.2

* Rail: the logo has the title "SongPress" and the subtitle "A songwriting and publishing" beside it.

## 0.36.1

* "Update now" in the WordPress settings updates in place and shows "Updated to version X" right there, instead of taking you to the plugin update screen. If WordPress cannot do it that way (for example it needs FTP details), the message says why and links to the usual update screen.

## 0.36.0

* Signing in now opens the works list, whichever app page you were on (a link to something specific, such as one song or a screen, still opens that).

## 0.35.7

* Rail: the page you are on is shown in the accent colour instead of a box around it.

## 0.35.6

* Rail: fixed a bug where the rail was only as tall as its links, so Settings and Log out did not reach the bottom. It is now exactly the height of the window.

## 0.35.5

* Rail: it is now the whole left edge of the window, full height, fixed in place while the page scrolls, with no box or shadow around it.

## 0.35.4

* Rail: Settings and Log out stay pinned to the bottom of the window (the rail now fits the window exactly, including under the WordPress toolbar).

## 0.35.3

* Rail: the extra gaps between links are gone.

## 0.35.2

* Rail: Settings sits at the bottom, just above Log out.

## 0.35.1

* "Money" is now called "Stats" in the rail, on its page and in the activity log.

## 0.35.0

* Settings now holds Activity log, Upload / Download and Export CSV as tabs beside Lists, Backups and Health. Their rail entries are gone.

## 0.34.0

* People now holds Bands, Labels, Publishers, Artists and Link writers as sections along the top. Their separate rail entries are gone.

## 0.33.0

* Every writer becomes a person with a login automatically. Writers from an import, or typed into a song, get their account without any button: a background top-up runs after an import, and checks about once an hour that no writer is left without one. The Create accounts button is gone; the Link writers tab now just reports progress and still lets you link a writer to an account you already have.

## 0.32.0

* Link writers is now a tab on the People screen instead of its own rail entry.

## 0.31.1

* The Rights entry is gone from the rail; Registrations and Agreements are reached from the buttons at the top of a work's editor.

## 0.31.0

* A work's editor has Registrations and Agreements buttons at the top: Registrations opens just that work's registrations; Agreements opens that work's agreements with the new-agreement form already filled in for it. Both have a "Show all" link. The Rights entry stays in the rail.

## 0.30.0

* Rail: Registrations and Agreements share one entry, "Rights", with the two as tabs.

## 0.29.0

* Sessions and Art studio are out of the rail (nothing is deleted; sessions are paused). The Art studio opens from an "Art studio" button at the top of a work's editor: its latest art project, or a new one for that work.

## 0.28.0

* The ChordPro tool is no longer in the rail; open it from the "ChordPro tool" button at the top of a work's editor (it loads that work's ChordPro and saves back to it). The editor's back link now reads "Works".

## 0.27.1

* Rail: the top link shows the signed-in person's name instead of "Profile".

## 0.27.0

* Rail: Profile is first, with your own picture beside it; "Songs" is now "Works", with Notes directly under it.

## 0.26.0

* Lists, Backups and Health now live inside Settings as tabs, so the rail is shorter. Their addresses and everything they do are unchanged.

## 0.25.0

* Notes: earlier versions (a copy of the note is kept before changes, at most every five minutes, newest 30; Restore puts it back in the editor); a position for each note, set on a small map by clicking, with "here" for your current location; author chips that filter the list, with the known authors suggested as you type; the image and audio buttons upload from your computer into the Media Library (Shift-click to paste an address instead); a Focus button (Esc to leave) that hides everything but the note; a link to the ChordPro tool.

## 0.24.0

* Art studio: Fill (bucket), Gradient, Rectangle, Ellipse (filled or outline), Select (drag a box; Delete clears it and later strokes stay inside it) and Pick colour join the Brush and Eraser. All work on drawing or picture layers and can be undone.

## 0.23.0

* Art studio: Brush and Eraser (size, flow, colour, undo, pen pressure) draw on a picture layer or on a new "+ Drawing" layer; drawings are saved to your Media Library when you save the project. "Make a picture with AI" sends your description (prefilled from the song's art prompt) to xAI with the key you paste in (stored on the site, never shown again), shows four pictures, and the one you click is added to the Media Library and the art.

## 0.22.0

* Backups (Managers): every SongPress table is saved to one compressed file in a private folder. One is taken for you before the risky things (loading the old catalog, uploading a statement, tidying or renaming logins, importing notes, deleting a session, agreement or artwork, starting fresh), at most every ten minutes, and you can "Back up now" by hand. Download any of them, or restore one; restoring first saves how things are now so it can be undone. The newest 15 are kept. The activity log and song history are never rewound.
* Health (Managers): checks that the plugin and database are up to date, every table exists, the server has what SongPress needs (zip, SQLite driver, compression, memory, upload size, a writable private folder), the pages exist, GitHub updates work, and when the last backup was. Fatal errors from the plugin are noted (last ten) with where they happened.

## 0.20.0

* Notes export for Bear: "Notes as Bear TextBundles" (Upload / Download, and "All for Bear (.textbundle)" on the Notes page) saves each note as a .textbundle folder in a zip, ready for Bear's File > Import. Each file carries the note's created time so Bear's "keep original creation and modification date" import option can use it. Importing that zip back into SongPress works too.

## 0.19.0

* Activity log (Managers only): a new rail page showing who did what and when across the app: song changes, notes, people and logins, money, sessions, uploads and downloads, agreements, registrations, art and sign-ins. Filter by area or person, search, page through, and download as CSV. Entries are never edited or removed.

## 0.15.0

* Notes looks and works like the old notes app again: a tag column (#'s, All, Pinned, Archived), a dated list with search, a large title and writing area with the floating toolbar (bold, italic, heading, list, link, ChordPro block, image, audio, preview, pin, archive, delete), and a details panel (date, created, location, authors, key, tempo, kind, songs mentioned, add a tag). Notes autosave. The + ↓ ↑ ☑ ↕ ▤ buttons add, import, export as .md, select several, sort and hide the tag column. Days and Map stay as links in the details panel.

## 0.14.0

* Notes: the "Created" date and time of a note can be changed when you edit it (the "Date" field is still the day the note is about). Notes loaded from the old catalog now keep their original creation time.
* Notes export as .bear: "Notes as Bear files" (and "Export all as .bear" on the Notes page) saves each note in the Bear layout (title, authors, "key | tempo | date", then the note), zipped. They import straight back.

## 0.13.0

* Notes import: on Upload / Download, "Notes" takes one or more .bear, .md or .txt files, a zip of them, or an old notes .json export. A Bear note reads its title, authors and "key | tempo | date" line; .md files can carry front matter (title, date, kind, pinned, key, tempo, authors, place). Files already loaded are skipped, and a note naming one song with ^0378 is linked to it.
* Notes export: "Notes as Markdown files" downloads every note as a .md file in a zip (front matter keeps the key, tempo, authors and place, so they import straight back). Both are linked from the top of the Notes page.

## 0.12.0

* The lyric process: every work has three levels, ChordPro, then chords and lyrics, then lyrics. A level left blank falls back to the highest level that is filled in, stepped down (ChordPro becomes chords over the words, then plain lyrics). The song editor shows what each blank level is using, and a song page can switch between the levels.
* Clicking into the ChordPro box in the song editor opens the ChordPro tool in a popup, loaded with that song's chart. "Use in song" puts the result back; "Type in the song form instead" lets you type directly. The tool still never touches the database.

## 0.11.0

* New ChordPro tool, a standalone page that anyone can open without logging in (yoursite/?sp_chordpro=1), linked from the rail and from the login screen. Write or paste ChordPro and see the chart with chords above the words. Transpose up or down (sharps or flats), turn chords-over-words text into ChordPro or back, insert verse/chorus/bridge sections, see guitar chord diagrams, set size and columns, open and save .pro, .txt and .html files, and print. It works in the browser only and never touches the catalog database. It also stands in for the desktop Songpress chord-sheet program as a web page, and the login screen points people looking for that program to it.

## 0.10.0

* Notes keeps the old notes app's other views: Days (what you wrote, worked on and released each day, with links to the songs, from the old catalog's activity history) and Map (notes that have a position, on an OpenStreetMap map).

## 0.9.0

* Journal is now Notes, the old S&P Catalog notes app: dated notes with kind, title, place, key, tempo and authors, pinning, archiving and search (authors too). The old notes load from the catalog file with their key, tempo, authors and map position, including notes loaded earlier.
* Write ^0378 or #0378-02 in a note to link the song. A note that names exactly one song is linked to it; opening a note lists the songs it mentions.
* Downloads: "Notes" replaces "Work journal" and includes the new fields.

## 0.8.0

* New Sessions in the rail: writing sessions with a date, time, place, the people in them (any number, with IPI and share), notes, lyrics, an audio link and a chat. A session can point at a song by serial.
* Managers see every session; a writer sees the sessions they are in. Chat and editing are for the desktop app.
* "Load the catalog file" on Upload / Download also brings across the old sessions, their writers and their chat (lyric changes read plainly).

## 0.7.2

* Tidy logins also replaces a leftover account from the old app that holds the plain login (it has no SongPress class), so abby.russ2 becomes abby.russ even then.

## 0.7.1

* People shows a "Tidy logins" button when logins end in a number (abby.russ2). It renames them to the plain first.last, or merges them into the plain account when it is the same person. Different people with the same name, and administrators, are left alone.
* New writers whose plain login already belongs to the same person now use that account instead of getting a number.

## 0.7.0

* Members and People are now one: a single People screen (and rail item). A person is a profile and a login together: photo, bio and IPI, plus class and password. People without a login can be given one; logins show on the list.
* Each person has an earnings report: all time and per source (ASCAP, MLC, DistroKid as a performer, CCLI), per quarter, and top songs. The list shows what each person has earned.
* Rename a person and their login together (first.last), with credits and earnings following the new name. Open your own person, check the name, and save to change adamjyo to adam.page; you will sign in again with the new login and the same password.
* DistroKid statements now go to the song's performers; ASCAP, MLC and CCLI go to the writers by their splits.
* Bands, Labels and Publishers keep their own lists.

## 0.6.0

* New Upload / Download page in the rail replaces every upload form in the app. Pick what you are uploading from a dropdown and its tool appears: Works, the old catalog file, photos and bios, the DistroKid stats page, and statements from DistroKid, MLC, ASCAP and CCLI (CSV or TSV; CCLI PDFs too where the server has pdftotext).
* Statements are matched to songs by ISRC, then title, saved per song, quarter and source (replacing what that source held for the quarter), and each writer's share is worked out from the credits. Lines with no matching song are reported, not lost silently.
* Downloads: pick a table (catalog, credits, earnings, earnings by person, payouts, expenses, streams, store figures, journal, ratings, registrations, agreements) and save it as a CSV.
* The Money, Stats and People screens now link to this page instead of carrying their own upload forms.

## 0.5.0

* New Registrations in the rail (Managers, desktop): for every work, where it stands at MLC, ASCAP, BMI, CCLI and for its ISWC. Green when the work has the code, gold when you mark it in progress (with the day it started, a reference number and a note), red when not filed.
* Filters: In progress, Waiting 30+ days, Released but not filed, All works. Marking never changes the song.
* "Load money" also brings across the old catalog's in-progress chips (about 380 on your file). The old catalog did not keep the dates they started, so those show no day count until you add one.

## 0.4.0

* New Agreements in the rail (Managers, desktop): cowriter split confirmations and publishing agreements, written from the song's writers, IPIs, splits, publisher, ISWC and copyright number.
* Every signer gets a private link to copy and send; they open it without logging in, type their name and tick a box. Nobody is emailed. A signature, once made, never changes. A printable page shows who signed and when.
* "Load money" also brings your old agreements across; their old signing and print links keep working.

## 0.3.1

* Writers, Bands, Labels and Publishers are now separate lists, each with its own entry in the left rail. They never appear together. A writer can also be an author and a band can also be an artist, but each profile belongs to one list.
* New Labels list, and a Labels group on the song editor for the label a song is released on.

## 0.3.0

* New Art studio in the rail (Managers, desktop): layered cover art on a square canvas. Add text, boxes, circles and pictures; drag to move, drag the corner to resize; reorder, hide, duplicate and delete layers; fonts load from Google Fonts by name.
* "Save and make cover" renders the square (up to 3000 px), adds it to the Media Library and sets it as the song's art. "Download PNG" saves a copy.
* "Load money" also brings your 25 old art projects across with their layers and previews, including vertical (stacked) text.

## 0.2.2

* Stats now opens with the chart from the old plugin: stacked by store or service, streams or income, per day, week, month and quarter. Income comes from DistroKid statements (monthly and quarterly); daily and weekly come from the daily stream estimates.
* Stats has the DistroKid stats-page importer: choose the HTML you save from DistroKid and the daily streams are added or updated. Days it does not cover are kept.

## 0.2.1

* New Journal in the rail (Managers, desktop): dated notes with search, pin, archive and edit; a title that starts with a serial links the entry to its song.
* "Load money" on the Money page now also brings across your old work journal (1,600+ entries) and song ratings. Entries already here are kept.
* Stats shows the top rated songs.

## 0.2.0

* New Money and Stats in the rail (Managers, desktop): earnings by quarter and source (DistroKid, MLC, ASCAP, CCLI), top songs, payouts with paid dates, expenses, plays by month, streams per day, income by store.
* Load money once from your old catalog file (Money, bottom of page). Payouts and expenses you enter are never replaced by a later load.
* Writers see My earnings on their Profile.

## 0.1.25

* Phones and tablets only view songs; adding and editing is for the desktop app. The song editor shows every section on desktop.
* The left rail now has every tool: Members, People, Artists, Import, Link writers, Settings and Export CSV, all opening inside the app instead of WordPress admin.

## 0.1.24

* Opening a song opens the editor (for people who can edit it). A View song link shows the read-only page.

## 0.1.23

* Members moved into the SongPress app and no email is used anywhere for logins: a Manager creates the login (firstname.lastname), sets or changes the password, and copies a ready-made invitation with a link, username and password. The login screen asks for a username only and has no email password reset. SongPress never sends email to members.

## 0.1.22

* Song editor now lives in the SongPress app (+ button, and an Edit button on every song). Phones get a short form: title, status, cover art, audio, lyrics, writers. Wide screens get every section as a tab: basics (genre, stage, key, tempo, time signature, other titles), people and splits, art and audio, lyrics and chords, release, codes and links, story and notes, and versions, sharing, archive and history.

## 0.1.21

* Faster updates: GitHub is re-checked every 10 minutes (was 12 hours), and opening the Plugins or Updates screen re-checks when that has run out.

## 0.1.20

* Album art and icons are 75px (56px on phones).

## 0.1.19

* Album art and writer/band icons are all the same size: 100px (56px on phones).

## 0.1.18

* Update check bypasses GitHub's 5-minute file cache so new versions show up right away.

## 0.1.17

* Song list fills the whole width, serial numbers like 1862-01 no longer wrap, and versions with no title of their own show the original work's title.

## 0.1.16

* People page: "Load photos from catalog file" fills in photos and bios for people, bands and publishers from your old catalog.sqlite without touching songs. Band bios now come from the bio column.

## 0.1.15

* Column headers (No., Title, Genre, Writers, Band, Status) sort the whole list; click again to reverse.

## 0.1.14

* Each song row: album art that plays the linked audio, number, title, genre, writer icons, band icon, status.

## 0.1.13

* Removed the status buttons under the search; added a + button at the right end of the search bar to add a song.

## 0.1.12

* Songs are a plain full-width list (serial, title, artist, status), not cards.

## 0.1.11

* The page holding the catalog now opens as its own full-screen SongPress app (sidebar, no theme header or footer).
* Logged-out visitors see the SongPress login screen; a wrong password returns to it with a message.

## 0.1.10

* Sturdier layout in themes that fight it: the logo sits beside the title, content uses the full width of the panel, and the Songs and Profile tabs move to the top in wide boxes.

## 0.1.9

* Layout follows the width of the column the page puts it in (not the browser window), so it no longer cramps inside a narrow theme column.
* Theme-proofing: no underlines, no monospace fonts, no bullets, and the logo stays beside the title.

## 0.1.8

* Use /desktop also frees the address from a Media Library file that holds it, clears WordPress's old-address redirect, and says so if it still cannot get the address.

## 0.1.7

* Use /desktop now frees the address when a trashed page is holding it, and names the page when a live one is.

## 0.1.6

* Settings shows each SongPress page's real address and offers one click to put it at /desktop or /my-songs.

## 0.1.5

* Updates are found on GitHub without publishing a release: a higher version number in songpress.php on the main branch counts as an update. Published releases still work.

## 0.1.4

* The main page now lives at /desktop (an existing /catalog page created by SongPress is moved there once).

## 0.1.3

* Desktop layout: wide catalog grid, song page with cover on the left and chart on the right, tabs along the top. Phones keep the single column.

## 0.1.2

* Front end restyled to the designed dark look with the amber accent. It no longer picks up white text from the site theme.
* Phone catalog has status filters, the logo header and Songs and Profile tabs.

## 0.1.1

* Fixes a critical error on activation (pages are now created after WordPress has started).
* Settings has an update panel: installed and latest version, Check GitHub now, Update now.
* Multiple artists (bands and labels), with people, band and publisher photos and profiles.

## 0.1.0

* First milestone: tables, serial numbers, roles, catalog screens, import with dry run, phone catalog and profile.

