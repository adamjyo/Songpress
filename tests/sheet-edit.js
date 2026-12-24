/* Checks for editing on the chord sheet (assets/sheet-edit.js): where a moved chord lands in the code, and what typing in
   the sheet writes. The letters are as wide as they print, in Arial. Run: node tests/sheet-edit.js */
'use strict';
var M = require('../assets/chordpro-markup.js'), E = require('../assets/sheet-edit.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
/* Arial, in thousandths of the letter size, from the space to ~ */
var ARIAL = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015,
  667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333,
  556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];
var BOLD = { G: 778, C: 722, D: 722, A: 722, B: 722, E: 667, F: 611, m: 889, a: 556, j: 278, '#': 556, '/': 278 };
var core = E.core({
  widths: function (m) { var w = [0], i; for (i = 0; i < m.text.length; i++) w.push(w[i] + (ARIAL[m.text.charCodeAt(i) - 32] || 556)); return w; },
  name: function (s) { return s.split('').reduce(function (a, c) { return a + (BOLD[c] || 556); }, 0); },
  space: 278, pad: 550
});
function row(l) { return core.row(l); }
/* press keys in the chord row: '|' in the pattern of steps is a list of [before which chord, what] */
function spaces(r, i, k) { /* k spaces typed (or, below 0, taken away) just before chord i, one key at a time */
  var at = core.chords(r).spans[i].a, s;
  for (s = 0; s < Math.abs(k); s++) at = k > 0 ? core.editChords(r, at, at, ' ') : core.editChords(r, at - 1, at, '');
  return r;
}
function code(r) { return core.line(r); }

/* ---- moving chords with spaces ---- */
var r = row('[G]Jesus [C]loves me [D]this');
check('the chords stand in a line of their own, over their letters', core.chords(r).text, 'G' + ' '.repeat(8) + 'C' + ' '.repeat(13) + 'D');
spaces(r, 1, 3);
check('three spaces before C carry it, and D after it, to the right', code(r).indexOf('[G]Jesus lo[C]ves me'), 0);
spaces(r, 2, 4);
check("Adam's example", code(r), '[G]Jesus lo[C]ves me this  [D]');
spaces(r, 2, -4); spaces(r, 1, -3);
check('taking the same spaces away puts the code back', code(r), '[G]Jesus [C]loves me [D]this');
r = row('[G]Jesus [C]loves me [D]this'); core.editChords(r, 9, 9, '   ');
check('pasting three spaces is typing three', code(r).indexOf('[G]Jesus lo[C]ves me'), 0);
check('small steps add up', (function () { var a = []; r = row('[C]mmm'); for (var i = 0; i < 4; i++) { spaces(r, 0, 1); a.push(code(r)); } return a; }()), ['[C]mmm', '[C]mmm', 'm[C]mm', 'm[C]mm']);
r = row('[G]a[C]b'); spaces(r, 1, -6);
check('a chord stops at the one before it, both on one letter', code(r), '[G][C]ab');
check('and the chord after moves only as far', code(spaces(row('[G]a[C]bcd[D]e'), 1, -6)), '[G][C]abc[D]de');
check('a chord in the middle of a word', code(spaces(row('Ha[G]llelujah'), 0, 2)), 'Hall[G]elujah');
check('the first chord back to the start', code(spaces(row('Ha[G]llelujah'), 0, -9)), '[G]Hallelujah');
check('past the end, spaces hold the chord', code(spaces(row('[G]me[D]'), 1, 2)), '[G]me  [D]');
check('and go when it comes back', code(spaces(row('[G]me  [D]'), 1, -2)), '[G]me[D]');
check('the same chord twice', code(spaces(row('[G]one [G]two'), 1, 2)), '[G]one t[G]wo');
r = row('[G] [C] [D]'); spaces(r, 1, 1);
check('a line of chords: one space moves what is seen', /^\[G\] {5,6}\[C\] {4,6}\[D\]$/.test(code(r)), true);
check('a line of chords: back together', code(spaces(row('[G] [C]'), 1, -1)), '[G][C]');
check('tags in the words do not move a chord', code(spaces(row('[G]Jesus <b>[C]loves</b> me'), 1, 3)), '[G]Jesus <b>lo[C]ves</b> me');
check('a line nobody moved a chord on is left as it is', code(row('  [G]a <i>b</b>[C]  ')), '  [G]a <i>b</b>[C]  ');
check('a space inside a chord does nothing', (function () { r = row('[Am]la'); core.editChords(r, 1, 1, ' '); return code(r); }()), '[Am]la');

/* ---- typing chords ---- */
function chord(l, a, b, s) { r = row(l); core.editChords(r, a, b, s); return code(r); }
check('adding to a name', chord('[G]la', 1, 1, 'm'), '[Gm]la');
check('a name changed keeps its place', chord('[G]Jesus [C]loves', 9, 10, 'Am'), '[G]Jesus [Am]loves');
check('small letters are taken', chord('[G]Jesus [C]loves', 9, 10, 'am'), '[G]Jesus [Am]loves');
check('a chord taken out leaves the others', chord('[G]one [C]two [D]three', 5, 6, '').replace(/\[D\]/, '|'), '[G]one two |three');
check('a chord typed over the words', chord('Jesus loves', 0, 0, 'G'), '[G]Jesus loves');
check('a chord typed further along', (function () { r = row('[G]Jesus loves me'); core.tail(r, 8); core.editChords(r, 9, 9, 'C'); return code(r); }()), '[G]Jesus [C]loves me');
check('two chords pasted', chord('Jesus loves me', 0, 0, 'G        C'), '[G]Jesus [C]loves me');
check('brackets and braces cannot get into a name', chord('[G]la', 1, 1, ']{m}'), '[Gm]la');
check('all chords selected and taken out', chord('[G]one [C]two', 0, 6, ''), 'one two');
check('a chord keeps its formatting when moved', code(spaces(row('[<b>C</b>]mmm'), 0, 3)), 'm[<b>C</b>]mm');
check('and when renamed', chord('[<b>C</b>]la', 1, 1, 'm'), '[<b>Cm</b>]la');
check('a note above the words is typed without its star', core.chords(row('[*Slow]la [G]lo')).text.replace(/ +/, ' '), 'Slow G');
check('and may hold spaces', chord('[*Slow]la', 4, 4, ' x'), '[*Slow x]la');
check('it stays a note when it is typed over', chord('[*Slow]la', 0, 4, 'Go'), '[*Go]la');
check('and keeps its formatting', chord('[*<b>Slow</b>]la', 4, 4, 'ly'), '[*<b>Slowly</b>]la');
check('a note typed new, one key at a time', (function () { r = row('la'); var at = 0; '*Slow'.split('').forEach(function (c) { at = core.editChords(r, at, at, c); }); return [code(r), at]; }()), ['[*Slow]la', 4]);

/* ---- typing words ---- */
function words(l, a, b, s) { r = row(l); core.editWords(r, a, b, s); return code(r); }
check('a chord stays with its letter', words('[G]Jesus [C]loves', 3, 3, 'xx'), '[G]Jesxxus [C]loves');
check('typed right before a chord', words('[G]Jesus [C]loves', 6, 6, 'so '), '[G]Jesus so [C]loves');
check('typed at the start', words('[G]Jesus', 0, 0, 'O '), 'O [G]Jesus');
check('a word typed over keeps its chord', words('[G]Jesus [C]loves me', 6, 11, 'saves'), '[G]Jesus [C]saves me');
check('a word taken out and typed again keeps its chord', (function () {
  r = row('[G]Jesus [C]loves me'); for (var i = 11; i > 6; i--) core.editWords(r, i - 1, i, ''); 'saves'.split('').forEach(function (c, k) { core.editWords(r, 6 + k, 6 + k, c); }); return code(r);
}()), '[G]Jesus [C]saves me');
check('taking out the space before a chord does not carry it off', (function () { r = row('Jesus [C]loves'); core.editWords(r, 5, 6, ''); core.editWords(r, 5, 5, ' '); return code(r); }()), 'Jesus [C]loves');
check('chords inside what is taken out are kept', words('[G]Jesus [C]loves [D]me', 4, 14, ''), '[G]Jesu[C][D]');
check('words typed after the last one slide under a chord that waits there', words('this  [D]', 4, 4, ' now'), 'this [D]now');
check('words under a line of chords', words('[G]    [C]', 0, 0, 'Jesus loves me'), '[G]Je[C]sus loves me');
check('typed after a chord at the end', words('love[D]', 4, 4, 'ly'), 'love[D]ly');
check('mending the last word leaves the chord after it', (function () { r = row('me[D]'); core.editWords(r, 1, 2, ''); core.editWords(r, 1, 1, 'y'); return code(r); }()), 'my[D]');
check('a space typed at the end is kept while typing', words('la', 2, 2, ' '), 'la ');
check('a pasted chord is a chord', words('la', 1, 1, '[Am]x[Bb]'), 'l[Am]x[Bb]a');
check('other brackets and braces become round ones', words('la', 2, 2, ' [2x] {c: hi}'), 'la (2x) (c: hi)');
check('a line that starts with a space and # can be typed in', words(' #1', 3, 3, ' la'), ' #1 la');
check('a line cannot turn into a note', words('la', 0, 0, '#1 '), ' #1 la');
check('nor a tag', words('la', 2, 2, ' <b>x</b>'), 'la \u2039b>x\u2039/b>');
check('typing inside bold is bold', words('<b>ab</b>c', 1, 1, 'x'), '<b>axb</b>c');
check('typing after bold carries on bold', words('<b>ab</b>c', 2, 2, 'x'), '<b>abx</b>c');

/* ---- lines ---- */
check('Enter', core.split(row('[G]Jesus [C]loves'), 6), ['[G]Jesus ', '[C]loves']);
check('Enter at the end keeps the last chord', core.split(row('this  [D]'), 6), ['this  [D]', '']);
check('Enter at the start', core.split(row('[G]Jesus'), 0), ['', '[G]Jesus']);
check('bold goes over the break', core.split(row('<b>abcd</b>'), 2), ['<b>ab</b>', '<b>cd</b>']);
check('two lines joined', core.join(row('[G]Jesus '), row('[C]loves')), '[G]Jesus [C]loves');

/* ---- headings, comments, title ---- */
function text(l, a, b, s) { var x = row(l); if (!x) return x; core.editWords(x, a, b, s); return code(x); }
check('a heading, plain form', text('{sov: Verse 1}', 7, 7, 'b'), '{sov: Verse 1b}');
check('a heading, label form', text('{start_of_verse: label="Verse 1"}', 0, 5, 'Part'), '{start_of_verse: label="Part 1"}');
check('other attributes stay', text('{sog shape="4x4" label="Intro"}', 5, 5, ' 2'), '{sog shape="4x4" label="Intro 2"}');
check('a heading the chart leaves out', (function () { var x = core.row('{soc}', 'Chorus 1'); core.editWords(x, 6, 8, ''); return [x.m.text, code(x)]; }()), ['Chorus', '{soc: label="Chorus"}']);
check('a heading nobody changed stays left out', code(core.row('{soc}', 'Chorus 1')), '{soc}');
check('a heading emptied', text('{sov: Verse 1}', 0, 7, ''), '{sov}');
check('a comment', text('{c: Softly}', 6, 6, ' now'), '{c: Softly now}');
check('a comment with braces', text('{comment: x}', 1, 1, ' {y}'), '{comment: x (y)}');
check('a quote in a label', text('{sov: label="A"}', 1, 1, '"'), '{sov: label="A\\""}');
check('the title', text('{title: Amazing}', 7, 7, ' Grace'), '{title: Amazing Grace}');
check('what the sheet does not show is no row', ['{key: G}', '{define: G x}', '# note', '{x} | {y}', 'a<sym sharp/>b', 'goes on \\'].map(function (l) { return row(l); }), [null, null, null, null, null, null]);

check('a chord typed right against the next, then a space between them', (function () { var x = row('[G]Jesus [C]loves'), at = core.chords(x).spans[1].a; 'Am7 '.split('').forEach(function (c) { at = core.editChords(x, at, at, c); }); var q = core.chords(x); return [x.m.chords.map(function (c) { return c.name; }), at === q.spans[2].a]; }()), [['G', 'Am7', 'C'], true]);
check('a space in the middle of one chord does nothing', (function () { var x = row('[Am7]la'); core.editChords(x, 2, 2, ' '); return code(x); }()), '[Am7]la');

/* ---- formatting ---- */
function fmt(l, part, a, b, t, on) { var x = row(l); core.format(x, part, a, b, t, on); return code(x); }
check('bold words, over a chord', fmt('[G]Jesus [C]loves me', 'w', 6, 11, 'b', true), '[G]Jesus [C]<b>loves</b> me');
check('and off again', fmt('[G]Jesus [C]<b>loves</b> me', 'w', 6, 11, 'b', false), '[G]Jesus [C]loves me');
check('a chord takes the tag round its whole name', fmt('[Am7]la [G]la', 'c', 1, 2, 'i', true), '[<i>Am7</i>]la [G]la');
check('formatted already or not', [core.formatted(row('[<b>G</b>]a<b>b</b>'), 'c', 0, 1, 'b'), core.formatted(row('[G]a<b>b</b>'), 'w', 1, 2, 'b'), core.formatted(row('[G]a<b>b</b>'), 'w', 0, 2, 'b')], [true, true, false]);
check('all formatting off', fmt('[<b>G</b>]a <span foreground="red"><i>b</i></span>', 'w', 0, 3, '', false), '[<b>G</b>]a b');
check('a row with an unnamed chord is left alone', row('[]lead'), null);
check('typing on at the end of bold words is bold', (function () { var x = row('<b>ab</b>'); core.editWords(x, 2, 2, 'c'); return code(x); }()), '<b>abc</b>');

/* ---- transposed: the sheet shows A where the code has G ---- */
var up = E.core({ widths: function (m) { return m.text.split('').reduce(function (a) { a.push(a[a.length - 1] + 500); return a; }, [0]); }, name: function (s) { return s.length * 500; }, space: 278, pad: 550,
  show: function (c) { return { G: 'A', C: 'D', D: 'E' }[c] || c; }, hide: function (c) { return { A: 'G', D: 'C', E: 'D' }[c] || c; } });
r = up.row('[G]one [C]two');
check('the sheet shows its own key', up.chords(r).text.replace(/ +/, ' '), 'A D');
var at = up.chords(r).spans[1]; up.editChords(r, at.a, at.b, 'E');
check('and a chord typed there is written in the key of the code', up.line(r), '[G]one [D]two');

console.log(bad ? bad + ' of ' + n + ' checks failed' : 'Sheet editing: all ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
