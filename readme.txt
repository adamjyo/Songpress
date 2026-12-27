=== SongPress ===
Contributors: adamjyoo
Tags: music, songs, songwriting, catalog, lyrics
Requires at least: 6.2
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 0.72.337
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

= 0.72.337 =
* Works: the Filter and columns buttons are now one, Filter & columns. Its panel has the filters, and under them the columns to show. Your saved columns stay as they were, and the number on the button still counts the filters that are on.
* Works: the Filter button, the list following the search box, and the explanations on the Registered badges no longer stop working when you come back to Works while a song plays in the player bar.

= 0.72.336 =
* A new look for every page, dark blue with your gold accent: Bebas Neue for headings and labels, Archivo for titles and fields, IBM Plex Mono for lyrics and ChordPro, square corners and a blue band at the top of each page. Light mode, Large and Extra large text, tablet and phone follow it. The fonts come with the plugin.
* Menu: Works, Notes, Radio, Sessions, Money and Stats, then More with Calendar, Pitch, ChordPRO and App Usage. Your name is at the bottom and opens My page, Shortcuts, Settings and Log out; the notification bell is beside it.
* Works: one Filter button filters by status, writer, band, genre, year and registration, together with the search. The list follows as you pick, the filter stays when you open a work and come back, and Export catalog and Bulk edit use it.
* Works without cover art show a coloured tile with their first letters in place of the faded logo.
* Works editor: the versions are under the cover art, and the long help texts show only while you are in the field.
* Artwork: create is on the left and delete on the right. On a computer the tools on artwork, audio, credits, payments and expenses show on mouse over or with the Tab key; on a tablet or phone they always show.
* Money: each writer's card holds their payments inside its quarterly table, with a delete icon that takes two clicks. The separate list of payments is gone, and the + beside Paid records a payment.
* Phone: the Previous and Next buttons of the tour are no longer behind the bottom tabs, and the song card is no longer squeezed.

= 0.72.335 =
* Works editor: the audio under the cover art is one play button. The playhead and the time are gone from there, because the song plays in the player bar and on the Radio page, which have both. Dropping an audio file on the editor still adds or replaces it, and the trash button still removes it.

= 0.72.334 =
* Works editor: Lyrics, Chords and lyrics and ChordPro are three columns side by side, lined up and equally tall, each with its syllable line under it. The chord sheet stays full width below them. In a narrow window or on a phone they stay under each other. In its column Chords and lyrics scrolls sideways instead of wrapping, so chords stay over their words, and the letters in the three boxes are one size smaller (13 instead of 14) so more of a line fits.

= 0.72.333 =
* Works editor: Versions is now the list of versions and one row of buttons: Add a version, Duplicate version and Delete. The long explanations and the Serial number part are gone; the Serial number box in Basics has the same help beside it.
* Delete in Versions takes two clicks, like the trash icon at the top. The first click turns it red and says that a delete cannot be undone, and on an original work that its versions stay.

= 0.72.332 =
* Works editor: Notation is shorter. The Rhymes button, the Sections chips, Credits, All ChordPro directives and ChordPro reference are gone from under the boxes. The line that counts syllables stays. The ChordPro tool keeps its sections, credits and directives, and the phone editor and Sessions keep Rhymes.

= 0.72.331 =
* Works editor: an original work with no release of its own shows the empty cover art frame, the same as any other work without a cover, with the reason inside it. It used to show only a line of text. Covers still belong to versions, so a picture dropped on that work is not uploaded and the reason shows.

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
