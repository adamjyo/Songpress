=== SongPress ===
Contributors: adamjyoo
Tags: music, songs, songwriting, catalog, lyrics
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.72.330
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

= 0.72.330 =
* The chord sheet preview can be typed in, and the code follows as you type; the code still changes the preview. It works in the ChordPro tool, under the ChordPro box in the work editor and in the Transcriber, in the Mac app too. Undo (Command-Z) goes back through both sides in order.
* Chords: click the chord row and add or take away spaces to move a chord. It lands on the letter nearest under it, past the end of the words when it is moved that far. Type a new chord in the row, or change a chord's name. A chord never jumps over its neighbour.
* Words, the title, section headings, comments and guitar tab can be typed in on the sheet as well. Return splits a line and Backspace joins two, and the chords go with their words. Lines nobody touches stay exactly as they were in the code.
* Bold, italic, underline, strikethrough, raised and lowered letters, bigger and smaller, four colors and two highlights: select words or a chord and use the small bar, or Command-B, Command-I and Command-U. They are saved as ChordPro's own markup, such as <b>loves</b>, and show in the preview, print, PDF, .html and on the web page. Plain text, lyrics and exports leave the markup out.
* Saving a work keeps ChordPro markup in its chart. It used to be taken out.
* A line is a hidden note only when # is its very first character, as chordpro.org has it. A line with a space before the # shows.
* The code box stays in view while a long sheet scrolls.

= 0.72.329 =
* Chord sheet: copyright lines follow chordpro.org's {copyright: year owner}. From work writes one {copyright} line for each publisher on the work, with the year from Written on (a full date gives its year), in place of any copyright lines typed in the chart. A version that follows its original work takes the original's year and publishers when it has none of its own. With no Written on date the line is the publisher alone; with no publisher, From work leaves the chart's own copyright lines as they are.
* The footer prints every {copyright} line, each with a © in front unless it already starts with ©, (c) or Copyright. A chart with no {copyright} line shows the work's own publishers and year. The publisher information in Settings > Chord sheet now prints only on a sheet with no copyright line.
* The work's CCLI song number prints in the footer under the copyright lines, as "CCLI Song # 1234567". From work writes it into the chart as {meta: ccli 1234567}, the standard's form for a name it has no tag of its own for, in place of a {ccli: } line; a plain {ccli: } still prints. With a number in both the chart and the work it prints once. No number, no line.

= 0.72.328 =
* Chords can be written as chord grids ({sog} … {eog}), with bar lines and repeats, and they move with the key. {image: …} shows a picture, and the font, size and colour tags change the look of titles, chords and words.
* {transpose: 2} moves the chords from there on, {capo} and {columns: 2} work as on chordpro.org, and {diagrams: off} or {no_grid} hides the chord diagrams. {new_song} starts another song in the same chart, on a new page.
* Down writes flats and Up writes sharps, as ChordPro does. The sharp and flat switch still has the last word. A second {key} further down is shown where the key changes.
* [*text] prints a note above the words, and a line that ends in \ goes on with the next one.
* {artist} is the performer and {arranger} has its own place in Credits. {subtitle} has a line of its own under the title and is no longer read as a writer. The ISWC is written {meta: iswc …}.
* Editing a chord shape keeps its finger numbers and the name it is shown by.
* Save .html is the chord sheet itself. Lyrics leave out tab, grids and code, and name the parts of the song.
* Transcriber: Verse, Chorus, Bridge, Intro and the rest become real sections ({sov: Verse 1} … {eov}) instead of comments, and {time} is written only when the work or the chart says what it is (it always wrote 4/4). Photo to ChordPro writes the same tags.
* ABC and LilyPond are gone from the section list, because SongPress cannot draw their notes. A chart that has them keeps them, and their code no longer prints as lyrics.

= 0.72.326 =
* ChordPro charts follow the ChordPro standard more closely, in the chord sheet, the plain text, the lyrics and the web page.
* Section headings written the standard way, {start_of_verse label="Verse 1"} or {sov: label="Verse 1"}, show as VERSE 1. The older {sov: Verse 1} still works.
* A tag SongPress does not know, or one written with a space ({title My Song}), no longer prints as a line of the song. Tags and sections meant for another instrument ({comment-ukulele: …}) are left out.
* Transposing a chart with Cb, E#, Fb or B# keeps those chords (they turned into [undefined]), and words in brackets such as [Chorus] or [Fine] are left alone.
* Guitar tab ({sot} … {eot}) prints as typed, in letters of one width, small enough for its column. It is never transposed and stays out of the lyrics.
* Every {copyright} line shows at the foot of the page, not only the last one.

= 0.72.325 =
* Chord sheet: the copyright lines are a footer, as in a Word document. Their last line ends 0.6 inch above the bottom of the paper on every page, wherever the lyrics stop, and they repeat on each page of a longer chart. The lyrics and chords stop above them and go on in the next column or on the next page, so nothing runs into them, also where {column_break} or {new_page} sets the columns. A footer of several lines keeps room for all of them. A single section too tall for a whole page makes that page longer rather than lose lines.

= 0.72.324 =
* Chord sheet: the copyright lines sit at the foot of the page, on screen and in print. Printing used to pin them to the window rather than the page, so on a short song they floated well above the bottom. On a chart of several pages they are on page one. They never cover lyrics: on a full page they follow the last line.
* ChordPro tags follow chordpro.org: one tag to a line. From work writes the top of the chart in the sheet's order: {title}, one {composer} per writer, {time}, {tempo}, then the chart's own {key}, with the chart's other tags after them as they were. An older chart gets this order the next time From work is pressed; the names on its {authors} line become {composer} lines, and none is lost.
* The Credits picker's Writer writes {composer: Name}, one line per person (it wrote {authors}). {authors}, {author}, {writers}, {writer}, {composer}, {lyricist} and {meta: composer Name} are all read as writers on the sheet.
* A line of tags typed as the sheet shows them, such as {time: 4/4} | {tempo: 76} | {key: G}, is read as those tags everywhere SongPress reads a chart, and .pro and Copy write it back one tag to a line, so other ChordPro programs read it.

= 0.72.323 =
* Print / Save PDF works in the SongPress Mac app (0.7.0): the work editor's chord sheet, the ChordPRO tool, exports and agreements open the Mac's Print window, where PDF > Save as PDF saves a PDF. The app ignored these buttons before. On an older app, the chord sheet's button says to update it (SongPress > Check for Updates…). A printed chord sheet is transposed the same as on screen.

= 0.72.322 =
* Stats: four totals at the top of the page, as on DistroKid's own stats page: streams over the last 365, 90, 30 and 7 days, with the change from the period before it on the last three. They come from the daily figures imported from the DistroKid stats page and count back from the latest day imported, which is named under them. A total with days missing says how many of its days are in, and shows no change.
* Stats: Plays and sales by month, Streams per day (latest 30 days) and Streams by service are gone. The chart still shows plays and streams by day, week, month and quarter, for each service.

= 0.72.321 =
* Chord sheet and From work: a version now takes the original work's key, tempo and time signature (set in its Basics since 0.72.320). A Unique version keeps its own and takes the original's only where it has none, so the third row (Time | Tempo | Key) and From work's {time} and {tempo} come back. When neither the work nor the chart has a key, the sheet shows the key the chords are in.

= 0.72.320 =
* Works editor: the original work now shows its Key, Tempo and Time signature in Basics. Every version follows them, and also follows the original's lyrics, chords and lyrics, ChordPro chart, writers and publishers, so the chord sheet heading of a version shows the original's key, tempo, time and writers.
* A Unique tick beside a version's Release heading makes that version independent: its key, tempo, time signature, words, charts, writers and publishers become its own, for a rewrite, another artist's cut or a leased song. Its performers, producers and release details were already its own. Nothing on a unique version reaches the original or the other versions, and changes on the original no longer reach it. Unticking it (after a question) takes the original's details again; its own words stay in the lyric history.
* On a version that is not unique, those details show greyed with a note to tick Unique, and the save never changes them. If the chord tool, a session or the phone editor gives a version its own words, chart, key or writers, it is ticked Unique by itself so the change stays on that version.
* The Versions list and the released versions on the original work mark unique versions with a Unique label.
* The older "This version has its own writers" tick is now part of Unique. Versions that had it ticked are unique.
* Once, on update: versions whose key, tempo, time signature, words, charts, writers or publishers already differed from their original's are ticked Unique, so nothing on them is lost (a backup is taken first). Every other version takes the original's values where it had none.

= 0.72.319 =
* Chord sheet: when a chart's chords are in another key than the work, the key now reads "Key - G (Originally Bb)" on the third row (Time - 6/8 | Tempo - 72 | Key - G (Originally Bb)), in place of a separate "Transposed from Bb". When the two are the same key, only the Key shows.

= 0.72.318 =
* Chord sheet: the Key on the third row is the key the chords are in, and it moves with transposing. For a chart that belongs to a work, the work's key is shown after it as "Transposed from Bb" whenever the two differ (Time - 6/8 | Tempo - 72 | Key - G | Transposed from Bb); when they are the same key (Bb and A# count as the same), only the Key shows. The chord key is the chart's own {key}; a chart with no {key} takes it from its chords (the first or last chord, whichever is played more).
* From work no longer writes the work's key into the chart, since the chart's {key} is the key its chords are in. It still writes {t}, {authors}, {time} and {tempo}.

= 0.72.317 =
* Chord sheet heading: the title on the first row, the writers on the second and the time signature, tempo and key on the third, each separated by " | " (Time - 6/8 | Tempo - 72 | Key - G). The chart itself stays in ChordPro; the " | " is only how the sheet shows it. For a chart that belongs to a work, the title, writers, time signature, tempo and key come from the work's information and win over the chart's own; where the work has none (no tempo, say), the chart's own is used. A chart with no work shows its own, and writers written as "A, B" in the chart show as A | B.
* Work editor's ChordPro tool: a From work button in the toolbar puts the work's title, writers, time signature, tempo and key at the top of the chart as ChordPro directives, {t}, {authors}, {time}, {tempo} and {key}, replacing the chart's own lines for those, with a blank row before the song. A key change later in the song is left alone.
* The work's details on the tool's page are now written so a title or chart can never break out of the page's script.

= 0.72.316 =
* Chord sheet: a blank row between the heading (title, writers and key line) and the first section, on the preview, the print and the PDF. It is the same gap whether or not the chart has a key, tempo or time. Picking a writer (or composer, lyricist or performer) in the ChordPro tool also leaves a blank line between the details at the top of the chart and the song.

= 0.72.315 =
* ChordPro tool: three columns. The chart box is on the left, a narrow middle column holds the sections, the short codes and the chord diagrams, and the preview on the right is the printable chord sheet itself, the same page Print chord sheet and Chord sheet (PDF) make for a work. Text in the chart box is smaller to make room. On a phone it is one column: chart box, middle column, then the sheet.
* Sections: drag Verse 1, Verse 2, Chorus, Bridge, Verse 3, Refrain, New column or New page into the chart, or tap one to put it in at the cursor. Select some lines first and the section wraps them. They are written as ChordPro short codes: {sov: Verse 1} … {eov}, {soc: Chorus} … {eoc}, {sob: Bridge} … {eob}, {colb} and {np}. ChordPro has no refrain section, so Refrain is a verse labelled Refrain.
* All ChordPro directives: every directive from chordpro.org is listed by its short code (open on a wide screen) and goes in the same way. ChordPro uses {cb} for both a column break and a comment box, so the tool writes {colb} for a column break; a bare {cb} is read as a column break and {cb: text} as a boxed comment. The chart view, the sheet, the print and the PDF now read the short codes, comment boxes, highlights, {np}/{npp} and {chorus} (a repeat of the chorus).
* Credits: signed in, pick a name from the writers and performers lists to put it in the chart. Writer writes {authors}, Composer {composer}, Lyricist {lyricist} and Performer {artist}; a band always writes {artist}. A second name joins the same line.
* Toolbar: the buttons over the tool are now an icon toolbar in groups (Transpose, Edit, Convert, File, More), with a short caption under each icon (captions fold away on a phone). The Verse, Chorus and Bridge buttons are gone from it, and from the Transcriber's toolbar; they are in the middle column. The help line and the ChordPro reference under the chart box are gone from the tool (the work editor keeps its reference).
* Chord diagrams fixed: slash chords (G/B, D/F#, C/G, Am/G and the rest) were drawn as the plain chord with the wrong bass note; barre chords from the nut (F, Bb, Fm) had no barre line; Cm, Gm, B and Bm were drawn stretched from the nut out to the 5th fret instead of as barres at the 3rd or 2nd fret; and many chords (add9, 6, 9, dim, aug, sus, 7sus4, m7b5, 5 and more) had no diagram. Every chord now plays only its own notes with the right lowest note, which a new test checks for 901 chord names.
* Chord diagrams you can change: tap a diagram in the middle column to open it, tap the strings and frets to change the shape, set the starting fret, and Save to chart. The shape is saved in the chart as a ChordPro {define} line, so the sheet, the print and the PDF use it, and other ChordPro apps read it too. Back to the standard shape takes the line out.

= 0.72.314 =
* ChordPro tool: Photo to ChordPro. A new Photo or file → ChordPro button reads a chord chart, lead sheet or lyric sheet and puts it in the editor as ChordPro: chords in brackets inside the words, the title and other details at the top, and verses, choruses and bridges marked where the page labels them. It takes up to 3 photos for a song that runs over several pages, a PDF (its first 3 pages, drawn as pictures in the browser with PDF.js, which now ships in assets/vendor/pdfjs), a Word file (.docx, whose text is sent) or a Pages file. A Pages file is read from the preview Pages keeps inside it: every page when it holds a PDF preview, otherwise only the first page, so for a Pages file of several pages export it to PDF in Pages first. Old Word files (.doc) are not read. On a phone a Camera button takes the photo straight away. Check the chart against the original, then save it as usual; nothing is saved by itself. It is in the ChordPro tool, the work editor's ChordPro box and the Transcriber, for anyone logged in who can use the Transcriber. It uses Groq's vision model with the same Groq key as the Transcriber (SongPress Settings), so no new key is needed. The pictures or text are made in the browser, sent to Groq to be read and not kept on the site.

= 0.72.313 =
* Phone app: tapping the caret above the bottom tabs now opens the full player for any song playing from the Works list. Songs that are not released yet are not in Radio, so the tap only loaded the Radio page and the full player never opened. Radio now takes the Works list you were playing from as its queue, opens on the song that is playing, and plays the rest of that list after it. The same happens if the page reloads while the song plays.

= 0.72.312 =
* Editor: you can type a new serial number straight into the Serial number box at the top of Basics. Press Enter or click outside the box and it is saved; Esc puts the old number back. A number that is taken, or is not a serial, shows why beside the box and the old number comes back. The Change button and the second box with its Change serial number button in Versions are gone. The number is still saved on its own, not by the autosave, so a number you are halfway through typing is never saved. After a change the page loads again with the new number (in place while music plays in the player bar). Managers and Administrators only, as before.

= 0.72.311 =
* Editor: every section of a work is on one page again, all open, so there are no tabs to switch between. Art and audio and Basics stay side by side at the top, then People and splits, Publishing and Release (Release first on a version), Notation, Links (on a version), Money, Story and notes, and Versions, and you scroll to reach them. Sections that used to start folded (before the tabs came in 0.72.271) now start open too. Saving, Delete, Previous and Next, playing through the player bar and the Works list keeping its place all work as before.

= 0.72.310 =
* Editor: Previous and Next no longer ask "You have changes that are not saved. Leave without saving?" once the work says Saved. They counted any typing as unsaved and only a Save button press cleared it, but the editor saves by itself, so the question kept coming after every autosave. They now ask the autosave, so they ask only while a change is still being saved or could not be saved. They also work the same on a normal page load and while music plays in the player bar, and Cancel now keeps you on the work in both cases (with music playing, Cancel used to move to the next work anyway).
