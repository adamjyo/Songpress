/* Checks for the section palette (assets/section-palette.js): the ChordPro each chip puts in, and where it lands.
   Run: node tests/section-palette.js */
'use strict';
var S = require('../assets/section-palette.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var it = S.item;

check('the chips, in order', S.ITEMS.map(function (x) { return x.label; }), ['Verse 1', 'Verse 2', 'Chorus', 'Bridge', 'Verse 3', 'Refrain', 'New column', 'New page']);
check('verse 1 tags', S.block(it('verse1')), '{sov: Verse 1}\n\n{eov}\n');
check('verse 2 tags', S.block(it('verse2')), '{sov: Verse 2}\n\n{eov}\n');
check('verse 3 tags', S.block(it('verse3')), '{sov: Verse 3}\n\n{eov}\n');
check('chorus tags', S.block(it('chorus')), '{soc: Chorus}\n\n{eoc}\n');
check('bridge tags', S.block(it('bridge')), '{sob: Bridge}\n\n{eob}\n');
check('refrain is a labelled verse', S.block(it('refrain')), '{sov: Refrain}\n\n{eov}\n');
check('new column', S.block(it('column')), '{colb}\n');
check('new page', S.block(it('page')), '{np}\n');
check('every start short code has its matching end', S.ITEMS.filter(function (x) { return x.end; }).every(function (x) { return x.end === x.start.replace(/^\{so/, '{eo').replace(/:.*\}/, '}'); }), true);

// every directive on chordpro.org's directives page, with its short code where it has one
var names = S.ALL.map(function (d) { return d.name; });
check('all the groups, in the page order', S.GROUPS.map(function (g) { return g[0]; }).slice(0, 4), ['Preamble', 'Meta-data', 'Formatting', 'Environments']);
['title', 'subtitle', 'artist', 'composer', 'lyricist', 'copyright', 'key', 'tempo', 'time', 'capo', 'comment', 'comment_italic', 'comment_box', 'highlight', 'start_of_chorus', 'chorus', 'start_of_verse', 'start_of_bridge', 'start_of_tab', 'start_of_grid', 'define', 'chord', 'transpose', 'new_page', 'new_physical_page', 'column_break', 'columns', 'textfont', 'chordsize', 'pagetype', 'x_'].forEach(function (d) { check('has ' + d, names.indexOf(d) > -1, true); });
function d(name) { return S.ALL.filter(function (x) { return x.name === name; })[0]; }
check('title writes t', d('title').start, '{t: }');
check('subtitle writes st', d('subtitle').start, '{st: }');
check('comment writes c', d('comment').start, '{c: }');
check('comment_italic writes ci', d('comment_italic').start, '{ci: }');
check('comment_box writes cb', d('comment_box').start, '{cb: }');
check('chorus env writes soc … eoc', [d('start_of_chorus').start, d('start_of_chorus').end], ['{soc}', '{eoc}']);
check('tab env writes sot … eot', [d('start_of_tab').start, d('start_of_tab').end], ['{sot}', '{eot}']);
check('grid env writes sog … eog', [d('start_of_grid').start, d('start_of_grid').end], ['{sog}', '{eog}']);
check('new_page writes np', d('new_page').start, '{np}');
check('new_physical_page writes npp', d('new_physical_page').start, '{npp}');
check('column_break writes colb', d('column_break').start, '{colb}');
check('a directive with no short code keeps its name', d('artist').start, '{artist: }');
r = S.place('a\n', d('title'), 0);
check('a directive that takes a value: cursor after the colon', [r.text, r.caret], ['{t: }\na\n', 4]);
r = S.place('', d('x_'), 0);
check('a custom extension: cursor after x_', r.caret, 3);
check('the all-directives panel lists them all', (S.allHtml().match(/data-sec="d-/g) || []).length, S.ALL.length);

check('snap at a line start stays', S.snap('ab\ncd', 3), 3);
check('snap near the start of a line goes above it', S.snap('abcdef\nxy', 1), 0);
check('snap near the end of a line goes below it', S.snap('abcdef\nxy', 5), 7);
check('snap at the end of the last line', S.snap('abc', 2), 3);
check('snap past the end', S.snap('abc', 99), 3);

var r = S.place('', it('verse1'), 0);
check('into an empty box', r.text, '{sov: Verse 1}\n\n{eov}\n');
check('cursor on the empty line inside', r.caret, '{sov: Verse 1}\n'.length);

var song = '{t: Harbor}\n\nWalking down\nto the water\n';
r = S.place(song, it('chorus'), song.length);
check('at the end, after an empty line already there', r.text, '{t: Harbor}\n\nWalking down\nto the water\n\n{soc: Chorus}\n\n{eoc}\n');
r = S.place('{t: Harbor}\nWalking', it('bridge'), 23);
check('at the end of a last line with no newline', r.text, '{t: Harbor}\nWalking\n\n{sob: Bridge}\n\n{eob}\n');
r = S.place(song, it('verse2'), song.indexOf('Walking') + 2);
check('in the middle of a line, it goes above, with gaps', r.text, '{t: Harbor}\n\n{sov: Verse 2}\n\n{eov}\n\nWalking down\nto the water\n');

var sel = song.indexOf('Walking') + 3, selEnd = song.indexOf('water') + 2;
r = S.place(song, it('verse1'), sel, selEnd);
check('selected lines are wrapped whole', r.text, '{t: Harbor}\n\n{sov: Verse 1}\nWalking down\nto the water\n{eov}\n');
check('cursor after a wrapped section', r.caret, r.text.length);
r = S.place('a\nb\nc', it('chorus'), 2, 4);
check('a selection ending at a line start takes only the lines before it', r.text, 'a\n\n{soc: Chorus}\nb\n{eoc}\n\nc');
r = S.place('a\nb', it('column'), 2, 3);
check('a break does not wrap; it goes above the line', r.text, 'a\n{colb}\nb');
r = S.place('a\n\nb', it('page'), 2);
check('a break on an empty line', r.text, 'a\n{np}\n\nb');

check('drop point: inserted in the middle', S.dropPoint('ab\ncd', 'ab\nXXcd'), 3);
check('drop point: at the end', S.dropPoint('ab', 'abXX'), 2);
check('drop point: nothing changed', S.dropPoint('ab', 'ab'), 2);

// credits picked from the writers and performers lists: one line per person (chordpro.org's composer page)
var top = '{t: Harbor}\n{key: G}\n\n{sov: Verse 1}\nx\n{eov}\n';
r = S.credit(top, 'composer', 'Adam Page');
check('a writer goes under the other details at the top', r.text, '{t: Harbor}\n{key: G}\n{composer: Adam Page}\n\n{sov: Verse 1}\nx\n{eov}\n');
check('cursor at the end of that line', r.caret, '{t: Harbor}\n{key: G}\n{composer: Adam Page}'.length);
r = S.credit(r.text, 'composer', 'Jo Smith');
check('a second writer gets a line of their own under the first', r.text, '{t: Harbor}\n{key: G}\n{composer: Adam Page}\n{composer: Jo Smith}\n\n{sov: Verse 1}\nx\n{eov}\n');
check('a name already there is left alone', S.credit(r.text, 'composer', 'adam page').text, r.text);
check('an older {authors: } line counts: no name doubled', S.credit('{authors: A, B}\n', 'composer', 'b').text, '{authors: A, B}\n');
check('{writers: } counts too, and a new name goes under it', S.credit('{writers: A}\n{key: G}\n', 'composer', 'B').text, '{writers: A}\n{composer: B}\n{key: G}\n');
check('the old Writer choice writes composer', S.credit('{t: X}\n', 'authors', 'Al').text, '{t: X}\n{composer: Al}\n');
check('lyricist', S.credit('{t: X}\n', 'lyricist', 'Al').text, '{t: X}\n{lyricist: Al}\n');
check('performer', S.credit('', 'artist', 'Octobear').text, '{artist: Octobear}\n');
check('no details yet: first line, then a blank row', S.credit('[G]hello', 'composer', 'Al').text, '{composer: Al}\n\n[G]hello');
check('a blank row between the writers and the song', S.credit('{t: X}\n{key: G}\n[G]hello', 'composer', 'Al').text, '{t: X}\n{key: G}\n{composer: Al}\n\n[G]hello');
check('no second blank row when one is there', S.credit('{t: X}\n\n[G]hello', 'composer', 'Al').text, '{t: X}\n{composer: Al}\n\n[G]hello');
check('the cursor stays on the writers line', S.credit('{t: X}\n[G]hello', 'composer', 'Al').caret, '{t: X}\n{composer: Al}'.length);
check('an unknown role does nothing', S.credit('a', 'nope', 'Al').text, 'a');

// a line of tags as the sheet shows them is read as one tag per line (chordpro.org: one directive to a line)
check('standard: a line of tags', S.standard('{time: 4/4} | {tempo: 76} | {key: G}\n[G]la'), '{time: 4/4}\n{tempo: 76}\n{key: G}\n[G]la');
check('standard: without the bars too', S.standard('{time: 4/4} {tempo: 76}'), '{time: 4/4}\n{tempo: 76}');
check('standard: one tag, lyrics and chords are left alone', S.standard('{key: G}\n[G]la | la {x}\n{c: a | b}'), '{key: G}\n[G]la | la {x}\n{c: a | b}');

// the work's details put at the top of the chart, one tag to a line, in the sheet's order
var W = { title: 'Harbor', by: 'Adam Page | Jo Smith', time: '6/8', tempo: '72', key: 'G' };
check('from work: title, writers, time, tempo, the chart\'s key, its other tags, then a blank row',
  S.fromWork('{t: Old}\n{key: A}\n{artist: Octobear}\n{sov: Verse 1}\nx\n{eov}', W),
  '{title: Harbor}\n{composer: Adam Page}\n{composer: Jo Smith}\n{time: 6/8}\n{tempo: 72}\n{key: A}\n{artist: Octobear}\n\n{sov: Verse 1}\nx\n{eov}');
check('from work: an empty chart gets no key', S.fromWork('', W), '{title: Harbor}\n{composer: Adam Page}\n{composer: Jo Smith}\n{time: 6/8}\n{tempo: 72}\n');
check('from work: Adam\'s order from the old one-per-line order',
  S.fromWork('{title: This Wine (Acoustic)}\n{key: G}\n{tempo: 76}\n{time: 4/4}\n{authors: Adam Page}\n\n{c: Intro}', {}),
  '{title: This Wine (Acoustic)}\n{composer: Adam Page}\n{time: 4/4}\n{tempo: 76}\n{key: G}\n\n{c: Intro}');
check('from work: a line of tags is split into its tags',
  S.fromWork('{title: X}\n{authors: Adam Page}\n{time: 4/4} | {tempo: 76} | {key: G}\n\n[G]la', { by: 'Adam Page' }),
  '{title: X}\n{composer: Adam Page}\n{time: 4/4}\n{tempo: 76}\n{key: G}\n\n[G]la');
check('from work: what the work lacks stays as the chart has it',
  S.fromWork('{title: Old}\n{tempo: 90}\n\n[G]la', { title: 'New', tempo: '', key: '' }), '{title: New}\n{tempo: 90}\n\n[G]la');
check('from work: a tempo of 0 is no tempo', S.fromWork('{tempo: 90}\n[G]la', { tempo: '0' }), '{tempo: 90}\n[G]la');
check('from work: the work\'s key alone changes nothing', S.fromWork('{key: A}\n\n[A]la\n{key: B}\n[B]la', { key: 'G' }), '{key: A}\n\n[A]la\n{key: B}\n[B]la');
check('from work: no writer\'s name is lost', S.fromWork('{writers: X}\n{author: Y, Z}\n[G]la', { by: 'Z' }), '{composer: Z}\n{composer: X}\n{composer: Y}\n\n[G]la');
check('from work: running it twice changes nothing more', S.fromWork(S.fromWork('{t: Old}\n[G]la', W), W), S.fromWork('{t: Old}\n[G]la', W));
check('from work: nothing from the work leaves a chart in order alone', S.fromWork('{t: A}\n[G]la', {}), '{t: A}\n[G]la');
check('from work: chord diagrams and comments at the top stay', S.fromWork('{key: G}\n{define: G base-fret 1 frets 3 2 0 0 0 3}\n# note\n{t: A}\n[G]la', { tempo: '80' }), '{t: A}\n{tempo: 80}\n{key: G}\n{define: G base-fret 1 frets 3 2 0 0 0 3}\n# note\n\n[G]la');

// the chart is read as the sheet reads it: every spelling of a tag, and every tag that belongs at the top
check('a name keeps its comma: adding someone else, then the same person', [S.credit('{composer: Sam Smith, Jr.}\n\nla', 'composer', 'Al').text, S.credit('{composer: Sam Smith, Jr.}\n\nla', 'composer', 'sam smith, jr.').text],
  ['{composer: Sam Smith, Jr.}\n{composer: Al}\n\nla', '{composer: Sam Smith, Jr.}\n\nla']);
check('from work: a name keeps its comma', S.fromWork('{composer: Sam Smith, Jr.}\n[G]la', { title: 'X' }), '{title: X}\n{composer: Sam Smith, Jr.}\n\n[G]la');
check('credits: {meta: composer X} and a tag with no colon count', [S.credit('{meta: composer Al}\nla', 'composer', 'Al').text, S.credit('{composer Al}\nla', 'composer', 'Al').text], ['{meta: composer Al}\nla', '{composer Al}\nla']);
check('credits go under every tag at the top, with no blank row among them', S.credit('{t: X}\n{columns: 1}\n{textsize: 12}\n{define: G frets 3 2 0 0 0 3}\n{diagrams: off}\n\nla', 'composer', 'Al').text,
  '{t: X}\n{columns: 1}\n{textsize: 12}\n{define: G frets 3 2 0 0 0 3}\n{diagrams: off}\n{composer: Al}\n\nla');
check('from work: tags such as {columns} and {transpose} stay among the top ones', S.fromWork('{columns: 1}\n{title X}\n{transpose: 2}\n{key: G}\n[G]la', { time: '4/4' }), '{title X}\n{time: 4/4}\n{key: G}\n{columns: 1}\n{transpose: 2}\n\n[G]la');
check('an arranger', S.credit('{t: X}\n', 'arranger', 'Al').text, '{t: X}\n{arranger: Al}\n');
check('the palette offers arranger, and nothing SongPress cannot draw', ['arranger', 'start_of_svg', 'start_of_textblock', 'start_of_abc', 'start_of_ly'].map(function (d) { return names.indexOf(d) > -1; }), [true, true, true, false, false]);

// {copyright: year owner} from the work's Written on year and publishers (0.72.329)
check('from work: one copyright line per publisher, after the key',
  S.fromWork('{title: A}\n{key: G}\n\n[G]la', { copyright: ['2008 Octobear Studios', '2008 Red Beard Music'] }),
  '{title: A}\n{key: G}\n{copyright: 2008 Octobear Studios}\n{copyright: 2008 Red Beard Music}\n\n[G]la');
check('from work: the work\'s copyright lines replace typed ones',
  S.fromWork('{title: A}\n{copyright: (C) 2026 Made Up Co. All rights reserved}\n\n[G]la', { copyright: ['2008 Octobear Studios'] }),
  '{title: A}\n{copyright: 2008 Octobear Studios}\n\n[G]la');
check('from work: a work with no publisher keeps the chart\'s copyright line',
  S.fromWork('{title: A}\n{copyright: 2001 Someone}\n\n[G]la', { title: 'A', copyright: [] }),
  '{title: A}\n{copyright: 2001 Someone}\n\n[G]la');
check('from work: copyright lines move under the key',
  S.fromWork('{copyright: 2001 Someone}\n{title: A}\n{key: G}\n\n[G]la', { tempo: '80' }),
  '{title: A}\n{tempo: 80}\n{key: G}\n{copyright: 2001 Someone}\n\n[G]la');

// the work's CCLI song number, as the standard's {meta: ccli N}, under the copyright lines (0.72.329)
check('from work: the CCLI song number goes under the copyright lines',
  S.fromWork('{title: A}\n{key: G}\n\n[G]la', { copyright: ['2008 Octobear Studios'], ccli: '7012345' }),
  '{title: A}\n{key: G}\n{copyright: 2008 Octobear Studios}\n{meta: ccli 7012345}\n\n[G]la');
check('from work: the work\'s number replaces a {ccli: } or {meta: ccli } line, once',
  S.fromWork('{title: A}\n{ccli: 111}\n{meta: ccli 222}\n\n[G]la', { ccli: '7012345' }),
  '{title: A}\n{meta: ccli 7012345}\n\n[G]la');
check('from work: no number on the work keeps the chart\'s',
  S.fromWork('{title: A}\n{ccli: 111}\n\n[G]la', { title: 'A' }),
  '{title: A}\n{ccli: 111}\n\n[G]la');
check('from work: other {meta} lines stay',
  S.fromWork('{title: A}\n{meta: arranger Bo}\n\n[G]la', { ccli: '5' }),
  '{title: A}\n{meta: ccli 5}\n{meta: arranger Bo}\n\n[G]la');

console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
