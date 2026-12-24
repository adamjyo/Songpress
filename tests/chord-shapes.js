/* Checks for the chord diagrams (assets/chord-shapes.js): the right notes for every chord, slash chords with the
   right bass, barres drawn where one finger holds the strings, and the chart's own {define} lines.
   Run: node tests/chord-shapes.js */
'use strict';
var S = require('../assets/chord-shapes.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}

/* --- every chord name gets a shape that plays only its own notes --- */
var Q = { '': [0, 4, 7], m: [0, 3, 7], '7': [0, 4, 7, 10], m7: [0, 3, 7, 10], maj7: [0, 4, 7, 11], M7: [0, 4, 7, 11], min: [0, 3, 7],
  sus4: [0, 5, 7], sus: [0, 5, 7], sus2: [0, 2, 7], add9: [0, 2, 4, 7], '2': [0, 2, 4, 7], '5': [0, 7], '6': [0, 4, 7, 9], m6: [0, 3, 7, 9],
  '9': [0, 2, 4, 7, 10], m9: [0, 2, 3, 7, 10], maj9: [0, 2, 4, 7, 11], dim: [0, 3, 6], dim7: [0, 3, 6, 9], aug: [0, 4, 8], '7sus4': [0, 5, 7, 10], m7b5: [0, 3, 6, 10] };
var MAYDROP = { '9': [7], '7': [7], m7: [7], maj7: [7], M7: [7], '6': [7], m6: [7], m9: [7], maj9: [7], '7sus4': [7], add9: [7] };
var ROOTS = ['C', 'C#', 'Db', 'D', 'D#', 'Eb', 'E', 'F', 'F#', 'Gb', 'G', 'G#', 'Ab', 'A', 'A#', 'Bb', 'B'];
var BASSES = ['B', 'F#', 'G', 'E', 'A', 'D', 'C', 'G#', 'C#', 'F'];
var wrong = [], total = 0;
function play(c) {
  total++;
  var p = S.parse(c), L = S.lookup(c);
  if (!L) return wrong.push(c + ': no shape');
  if (L.f.length !== 6 || L.base < 1) return wrong.push(c + ': bad shape');
  var R = S.real(L), pcs = [], low = null, lowM = 999;
  R.forEach(function (v, i) { if (v < 0) return; var m = S.OPEN[i] + v; pcs.push(m % 12); if (m < lowM) { lowM = m; low = m % 12; } });
  var root = S.IDX[p.root], bass = p.bass ? S.IDX[p.bass] : root;
  var want = Q[p.q].map(function (x) { return (x + root) % 12; });
  var drop = (MAYDROP[p.q] || []).map(function (x) { return (x + root) % 12; });
  if (p.bass && /7|9/.test(p.q)) drop.push(root); /* a 7th chord over another bass may leave out its root */
  if (p.bass) drop.push((bass + 1) % 12); /* and a note a half step above the bass, which would clash with it */
  var extra = pcs.filter(function (x) { return want.indexOf(x) < 0 && x !== bass; });
  var missing = want.filter(function (x) { return pcs.indexOf(x) < 0 && drop.indexOf(x) < 0; });
  var fr = R.filter(function (v) { return v > 0; });
  if (extra.length) wrong.push(c + ': plays a note that is not in it');
  if (missing.length) wrong.push(c + ': leaves out a note it needs');
  if (low !== bass) wrong.push(c + ': wrong lowest note');
  if (fr.length && Math.max.apply(null, fr) - Math.min.apply(null, fr) > 4) wrong.push(c + ': too wide a stretch');
  if (L.f.some(function (v) { return v > 5; })) wrong.push(c + ': runs off the diagram');
}
ROOTS.forEach(function (r) {
  Object.keys(Q).forEach(function (q) { play(r + q); });
  BASSES.forEach(function (b) { play(r + '/' + b); play(r + 'm/' + b); play(r + '7/' + b); });
});
check('every chord (' + total + ') plays only its own notes, lowest note right', wrong.slice(0, 20), []);

/* --- the ones that were wrong before --- */
function notes(c) { return S.notesOf(S.lookup(c)); }
check('G/B has B in the bass', notes('G/B').filter(Boolean)[0], 'B');
check('D/F# has F# in the bass', notes('D/F#').filter(Boolean)[0], 'F#');
check('C/G has G in the bass', notes('C/G').filter(Boolean)[0], 'G');
check('Am/G has G in the bass', notes('Am/G').filter(Boolean)[0], 'G');
check('C/E has E in the bass', notes('C/E').filter(Boolean)[0], 'E');
check('F is a barre on the first fret', S.barreOf(S.lookup('F').f), [0, 5]);
check('Bm sits at the 2nd fret', S.lookup('Bm').base, 2);
check('B sits at the 2nd fret', S.lookup('B').base, 2);
check('Cm sits at the 3rd fret', S.lookup('Cm').base, 3);
check('Gm sits at the 3rd fret', S.lookup('Gm').base, 3);
check('open G stays open', S.lookup('G'), { f: [3, 2, 0, 0, 0, 3], base: 1 });
check('open C stays open', S.lookup('C'), { f: [-1, 3, 2, 0, 1, 0], base: 1 });
['Cadd9', 'D6', 'E9', 'Bdim', 'Caug', 'Dsus2', 'A7sus4', 'Bm7b5', 'E5', 'Fmaj7', 'Asus'].forEach(function (c) { check(c + ' has a shape', !!S.lookup(c), true); });
check('Db and C# are the same shape', S.lookup('Db'), S.lookup('C#'));

/* --- the barre line on the diagram --- */
check('no barre on an open chord', S.barreOf([3, 2, 0, 0, 0, 3]), null);
check('no barre across an open string', S.barreOf([1, 3, 0, 2, 1, 1]), null);
check('barre on part of the neck', S.barreOf([-1, 1, 3, 3, 3, 1]), [1, 5]);
check('the F diagram draws the barre', /class="db"/.test(S.diagram('F', S.lookup('F').f, 1)), true);
check('a 3fr diagram says 3fr', /3fr</.test(S.diagram('Cm', S.lookup('Cm').f, 3)), true);
check('the diagram is named for screen readers', /role="img" aria-label="Bb"/.test(S.diagram('Bb', S.lookup('Bb').f, 1)), true);
check('the name is escaped', /aria-label="A&lt;b"/.test(S.diagram('A<b', [0, 0, 0, 0, 0, 0], 1)), true);

/* --- the chart's own {define} lines --- */
check('a define is read', S.parseDef('{define: G base-fret 1 frets 3 2 0 0 3 3}'), { kind: 'define', name: 'G', base: 1, f: [3, 2, 0, 0, 3, 3] });
check('x, N and -1 are muted', S.parseDef('{define: D base-fret 1 frets x N -1 2 3 2}').f, [-1, -1, -1, 2, 3, 2]);
check('a define with no frets is not a shape', S.parseDef('{define: G base-fret 1}'), null);
var chart = '{title: Song}\n{key: G}\n{define: G base-fret 1 frets 3 2 0 0 3 3}\n\n[G]Words';
check('the chart\'s own shape wins', S.lookup('G', S.defsIn(chart)), { f: [3, 2, 0, 0, 3, 3], base: 1, own: true });
check('other chords keep the standard shape', S.lookup('C', S.defsIn(chart)), { f: [-1, 3, 2, 0, 1, 0], base: 1 });
check('a define line is written', S.defLine('Bm', { f: [-1, 1, 3, 3, 2, 1], base: 2 }), '{define: Bm base-fret 2 frets x 1 3 3 2 1}');
check('a new define goes under the details at the top',
  S.setDef('{title: Song}\n{key: G}\n\n{soc}\n[C]La\n{eoc}', 'C', { f: [-1, 3, 2, 0, 1, 3], base: 1 }),
  '{title: Song}\n{key: G}\n{define: C base-fret 1 frets x 3 2 0 1 3}\n\n{soc}\n[C]La\n{eoc}');
check('a define is changed in place', S.setDef(chart, 'G', { f: [3, 2, 0, 0, 0, 3], base: 1 }).split('\n')[2], '{define: G base-fret 1 frets 3 2 0 0 0 3}');
check('back to the standard shape takes the line out', S.setDef(chart, 'G', null), '{title: Song}\n{key: G}\n\n[G]Words');
check('a chart with no details gets the define first', S.setDef('[G]Words', 'G', { f: [3, 2, 0, 0, 0, 3], base: 1 }), '{define: G base-fret 1 frets 3 2 0 0 0 3}\n[G]Words');
check('real frets at 3fr', S.real({ f: [-1, 1, 3, 3, 2, 1], base: 3 }), [-1, 3, 5, 5, 4, 3]);
check('real frets back to the diagram', S.fromReal([-1, 3, 5, 5, 4, 3]), { f: [-1, 1, 3, 3, 2, 1], base: 3 });

/* names and tags as chordpro.org has them */
check('Cb, E#, Fb and B# have shapes', ['Cb', 'E#m', 'Fb', 'B#7', 'C/E#'].map(function (c) { return !!S.lookup(c); }), [true, true, true, true, true]);
check('Cb is B', S.lookup('Cb'), S.lookup('B'));
check('words are not chords', ['Chorus', 'Bridge', 'Fine', 'Coda', 'End', 'A cappella', 'D.S.'].map(function (c) { return S.parse(c); }), [null, null, null, null, null, null, null]);
check('a shape written with a space, and one for guitar', [S.defsIn('{define D4 base-fret 1 frets x x 0 2 3 3}'), S.defsIn('{define-guitar: G base-fret 1 frets 3 2 0 0 0 3}')].map(function (d) { return Object.keys(d); }), [['D4'], ['G']]);
check('a shape for ukulele is left alone', S.defsIn('{define-ukulele: G base-fret 1 frets 0 2 3 2 0 0}'), {});

/* fingers, display names, copies (0.72.328) */
var full = '{define: G display "G fat" base-fret 1 frets 3 2 0 0 3 3 fingers 2 1 0 0 3 4 diagram blue}';
check('fingers, a display name and a colour are read', S.parseDef(full), { kind: 'define', name: 'G', base: 1, f: [3, 2, 0, 0, 3, 3], fingers: ['2', '1', '', '', '3', '4'], display: 'G fat', diagram: 'blue' });
check('they are drawn', [/>G fat</, />4</, /fill:blue/].map(function (r) { var L = S.lookup('G', S.defsIn(full)); return r.test(S.diagram('G', L.f, L.base, L)); }), [true, true, true]);
check('an edited shape keeps its name and colour, and the fingers that stayed put', S.setDef(full + '\n[G]la', 'G', { f: [3, 2, 0, 0, 0, 3], base: 1 }), '{define: G display "G fat" base-fret 1 frets 3 2 0 0 0 3 fingers 2 1 - - - 4 diagram blue}\n[G]la');
check('an edit that moves every finger drops them', S.setDef('{define: A base-fret 1 frets x 0 2 2 2 0 fingers - - 1 2 3 -}', 'A', { f: [-1, 0, 1, 1, 1, 0], base: 5 }), '{define: A base-fret 5 frets x 0 1 1 1 0}');
check('copy takes another chord\'s shape', [S.defsIn('{define: Gx copy G}').Gx.f, S.defsIn('{define: X base-fret 1 frets 1 1 1 1 1 1}\n{define: Y copyall X}').Y.f, S.defsIn('{define: Z copy Nope}').Z], [[3, 2, 0, 0, 0, 3], [1, 1, 1, 1, 1, 1], undefined]);
check('a copy that is edited is a shape of its own', S.setDef('{define: Gx copy G}', 'Gx', { f: [3, 2, 0, 0, 3, 3], base: 1 }), '{define: Gx base-fret 1 frets 3 2 0 0 3 3}');
check('a name in brackets moves with {transpose}', Object.keys(S.defsIn('{transpose: 2}\n{define: [G] base-fret 1 frets 3 2 0 0 0 3}\n{define: G base-fret 1 frets 3 2 0 0 0 3}')), ['A', 'G']);
check('a shape can be switched off', S.lookup('G', S.defsIn('{define: G diagram off}')).off, true);
check('{chord} defines nothing', S.defsIn('{chord: G base-fret 1 frets 3 2 0 0 3 3}'), {});
check('a new shape goes under every tag at the top', S.setDef('{title: A}\n{arranger: B}\n{tag: x}\n{transpose: 2}\n\n[G]la', 'G', { f: [3, 2, 0, 0, 0, 3], base: 1 }).split('\n')[4], '{define: G base-fret 1 frets 3 2 0 0 0 3}');
check('chords move by half steps, flats when asked', [S.move('F#m7/C#', -1, true), S.move('Bb', 1), S.move('[x]', 2), S.move('*A', 2)], ['Fm7/C', 'B', '[x]', '*A']);
check('a shape for guitar is edited in place', S.setDef('{define-guitar: G base-fret 1 frets 3 2 0 0 0 3}', 'G', { f: [3, 2, 0, 0, 3, 3], base: 1 }), '{define-guitar: G base-fret 1 frets 3 2 0 0 3 3}');

console.log((n - bad) + '/' + n + ' passed');
process.exit(bad ? 1 : 0);
