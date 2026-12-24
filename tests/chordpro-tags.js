/* Checks for the ChordPro reader every part of the ChordPro tool shares (assets/chordpro-tags.js), against the
   ChordPro standard (chordpro.org). Run: node tests/chordpro-tags.js */
'use strict';
var T = require('../assets/chordpro-tags.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
function nv(l) { var t = T.tag(l); return t && [t.name, t.value]; }

// what counts as a tag, and its name and value
check('name and value', nv('{title: My Song}'), ['title', 'My Song']);
check('a space in place of the colon', nv('{title My Song}'), ['title', 'My Song']);
check('names in any case, spaces around', nv('  { Title :  My Song }  '), ['title', 'My Song']);
check('no value', nv('{eoc}'), ['end_of_chorus', '']);
check('a number in the name', nv('{start_of_part2: Part 2}'), ['start_of_part2', 'Part 2']);
check('a value with a colon in it', nv('{c: note: loud}'), ['comment', 'note: loud']);
check('short codes read as their full names', ['{t: a}', '{st: a}', '{ci: a}', '{soc}', '{sov}', '{sob}', '{sot}', '{sog}', '{eog}', '{np}', '{colb}', '{col: 2}', '{ns}'].map(function (l) { return T.tag(l).name; }),
  ['title', 'subtitle', 'comment_italic', 'start_of_chorus', 'start_of_verse', 'start_of_bridge', 'start_of_tab', 'start_of_grid', 'end_of_grid', 'new_page', 'column_break', 'columns', 'new_song']);
check('cb with words is a comment box, a bare cb a column break', [nv('{cb: x}'), nv('{cb}')], [['comment_box', 'x'], ['column_break', '']]);
check('meta names the item', nv('{meta: composer Adam Page}'), ['composer', 'Adam Page']);
check('meta with a space', nv('{meta composer Adam Page}'), ['composer', 'Adam Page']);
check('a lyric is no tag', [T.tag('[G]la {x}'), T.tag('{a} word {b}'), T.tag('la')], [null, null, null]);
check('a word in braces is a tag nobody knows', nv('{$x 1}'), ['', '']);
check('a tag for an instrument', (function (t) { return [t.name, t.sel, t.not, t.value]; }(T.tag('{comment-guitar: mute}'))), ['comment', 'guitar', false, 'mute']);
check('a tag for all but an instrument', (function (t) { return [t.name, t.sel, t.not]; }(T.tag('{soc-piano!}'))), ['start_of_chorus', 'piano', true]);

// labels: the standard's label="…" and the older plain text
check('label with a colon', T.label('label="Verse 1"'), 'Verse 1');
check('label with single quotes', T.label("label='Verse 1'"), 'Verse 1');
check('curly quotes, as a Mac types them', T.label('label=\u201cVerse 1\u201d'), 'Verse 1');
check('label of one word needs no quotes', T.label('label=Outro'), 'Outro');
check('label among other attributes', T.label('cc="D G" label="Verse 1"'), 'Verse 1');
check('attributes and no label', T.label('cc="D G"'), '');
check('the older plain label', T.label('Verse 1'), 'Verse 1');
check('a plain label with a = in it', T.label('Verse 1 = loud'), 'Verse 1 = loud');
check('\\n in a label starts a new line', T.label('label="Verse 1\\nAll"'), 'Verse 1\nAll');
check('attributes', T.attrs('shape="4x4" label="Intro"'), { shape: '4x4', label: 'Intro' });
check('plain text has no attributes', T.attrs('Verse 1'), null);

// reading a chart
function kinds(t) { return T.read(t).map(function (e) { return e.tag ? e.tag.name + (e.tag.value ? '=' + e.tag.value : '') : (e.raw ? e.raw + ':' : '') + e.text; }); }
check('notes are left out, tags and lines come in order', kinds('# x\n{t: A}\n[G]la\n\n[C]lo'), ['title=A', '[G]la', '', '[C]lo']);
check('a # that is not first on its line is words, as in the standard', kinds(' #1 hit\n\t# x'), [' #1 hit', '\t# x']);
check('a line of tags is its tags', kinds('{time: 4/4} | {key: G}'), ['time=4/4', 'key=G']);
check('a tab is as typed until its end', kinds('{sot}\ne|--0--|\n{c: x}\n# y\n[G]\n{eot}\n[G]la'), ['start_of_tab', 'tab:e|--0--|', 'tab:{c: x}', 'tab:# y', 'tab:[G]', 'end_of_tab', '[G]la']);
check('tags for another instrument are left out', kinds('{comment-ukulele: x}\n{define-ukulele: G frets 0 2 3 2}\n[G]la'), ['[G]la']);
check('tags for guitar are read', kinds('{comment-guitar: x}\n{comment-piano!: y}\n{comment-guitar!: z}'), ['comment=x', 'comment=y']);
check('a section for another singer or instrument is left out whole', kinds('{sov-ukulele}\n[G]la\n{c: x}\n{eov-ukulele}\n[C]lo'), ['[C]lo']);
check('the same with a plain end tag', kinds('{start_of_verse-soprano}\n[G]la\n{end_of_verse}\n[C]lo'), ['[C]lo']);
check('each entry knows its line in the chart', T.read('# a\n{t: A}\n[G]la').map(function (e) { return e.line; }), [1, 2]);

// joined lines, and sections that are not words (0.72.328)
check('a line ending in \\ goes on in the next one', T.read('[G]la \\\n   [C]lo\nli').map(function (e) { return [e.text, e.line, e.to]; }), [['[G]la [C]lo', 0, 1], ['li', 2, undefined]]);
check('a tag can go on too', kinds('{title: My \\\nSong}\n[G]la'), ['title=My Song', '[G]la']);
check('three lines in one, and a \\ on the last line goes', kinds('a\\\nb\\\nc\\'), ['abc']);
check('a tab keeps its \\', kinds('{sot}\na\\\nb\n{eot}'), ['start_of_tab', 'tab:a\\', 'tab:b', 'end_of_tab']);
check('code for other programs is kept apart from the words', kinds('{start_of_abc}\nX:1\n[G]\n# y\n{end_of_abc}\n{start_of_ly}\nc4\n{end_of_ly}\n{start_of_svg}\n<svg>\n{end_of_svg}\n{start_of_textblock}\nHi\n{end_of_textblock}\nla'),
  ['start_of_abc', 'abc:X:1', 'abc:[G]', 'abc:# y', 'end_of_abc', 'start_of_ly', 'ly:c4', 'end_of_ly', 'start_of_svg', 'svg:<svg>', 'end_of_svg', 'start_of_textblock', 'textblock:Hi', 'end_of_textblock', 'la']);
check('the lines of a chord grid say so, tags and notes in it are read', T.read('{sog}\n| G . |\n# x\n{c: y}\n{eog}\nla').map(function (e) { return e.tag ? e.tag.name : [!!e.grid, e.text]; }), ['start_of_grid', [true, '| G . |'], 'comment', 'end_of_grid', [false, 'la']]);
check('the tags that stand at the top of a chart', ['{t: a}', '{arranger: a}', '{tag: a}', '{transpose: 2}', '{meta: anything b}', '{columns: 2}', '{ccli: 1}', '{textsize: 12}', '{c: a}', '{soc}', '{define: X}', '{colb}'].map(function (l) { return T.head(T.tag(l)); }),
  [true, true, true, true, true, true, true, true, false, false, false, false]);

console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
