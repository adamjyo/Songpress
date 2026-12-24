/* Checks for text markup (assets/chordpro-markup.js): reading, drawing and writing <b>, <i>, <span …> as chordpro.org has them.
   Run: node tests/chordpro-markup.js */
'use strict';
var M = require('../assets/chordpro-markup.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
function back(l) { return M.write(M.parse(l)); }

/* reading */
var p = M.parse('[G]Jesus <b>lo[C]ves</b> me');
check('the words, without chords or tags', p.text, 'Jesus loves me');
check('a tag does not count when a chord is placed', p.chords.map(function (c) { return [c.at, c.name]; }), [[0, 'G'], [8, 'C']]);
check('the letters a tag covers', p.f.map(function (x) { return x.join('+'); }).join(','), ',,,,,,b,b,b,b,b,,,');
check('a chord with its own markup', M.parse('[<b>Am</b>]la').chords[0].name, 'Am');
check('a line with nothing to it', M.parse(''), { text: '', f: [], chords: [], fixed: false });
check('a picture or symbol in a line cannot be retyped', [M.parse('a<sym sharp/>b').fixed, M.parse('a<sym sharp/>b').text], [true, 'ab']);
check('a tag closed out of turn is passed over, as ChordPro does', M.parse('<b>a</i>b</b>c').f, [['b'], ['b'], []]);
check('a heart is not a tag', M.parse('I <3 you').text, 'I <3 you');
check('strip', M.strip('<span foreground="red">Red</span> <i>x</i>'), 'Red x');

/* writing it back */
['[G]Jesus [C]loves me [D]this', '[G]Jesus <b>lo[C]ves</b> me', '<b>a<i>b</i></b>c', '[<b>Am</b>]la[G]', '<span foreground="red" size="120%">Red [C]rose</span>s', 'this  [D]', '[G][C]lord', '[G]  [C]  [D]', '[*Slowly]la'].forEach(function (l) {
  check('comes back the same: ' + l, back(l), l);
});
check('tags crossing each other are written nested', back('<b>a<i>b</b>c</i>'), '<b>a<i>bc</i></b>');
check('a tag left open is closed', back('<b>a'), '<b>a</b>');
check('a chord stands before the tag its word opens', back('<b>[C]loves</b>'), '[C]<b>loves</b>');
check('a line may not start with #, which makes it a note', M.write({ text: '#1 song', f: [], chords: [] }), ' #1 song');
check('nor end in \\, which joins the next line to it', M.write({ text: 'a\\', f: [], chords: [] }), 'a\\ ');
check('a chord first keeps the # as it is', M.write({ text: '#1', f: [], chords: [{ at: 0, name: 'G', src: 'G' }] }), '[G]#1');

/* drawing */
check('plain words are only escaped', M.html('a & <3 b'), 'a &amp; &lt;3 b');
check('bold and italic', M.html('a<b>b<i>c</i></b>'), 'a<span style="font-weight:700">b<span style="font-style:italic">c</span></span>');
check('a colour by name or number', [M.html('<span foreground="red">x</span>'), M.html('<span color="#00ff00">x</span>')], ['<span style="color:red">x</span>', '<span style="color:#00ff00">x</span>']);
check('nothing but a colour gets through', M.html('<span foreground="red;background:url(x)">x</span>'), 'x');
check('sizes', [M.html('<span size="120%">x</span>'), M.html('<span size="20">x</span>'), M.html('<span size="x-large">x</span>'), M.html('<big>x</big>')],
  ['<span style="font-size:120%">x</span>', '<span style="font-size:20pt">x</span>', '<span style="font-size:1.56em">x</span>', '<span style="font-size:1.25em">x</span>']);
check('tags it does not know are hidden', M.html('<foo>a</foo><sym sharp/>b'), 'ab');
check('capitals for a heading, not for its tags', M.html('Verse <b>one</b>', function (s) { return s.toUpperCase(); }), 'VERSE <span style="font-weight:700">ONE</span>');

/* turning formatting on and off */
function fmt(l, a, b, t, on) { var m = M.parse(l); M.set(m.f, a, b, t, on); return M.write(m); }
check('bold on across a chord', fmt('[G]Jesus [C]loves me', 3, 11, 'b', true), '[G]Jes<b>us [C]loves</b> me');
check('bold off in the middle', fmt('<b>abc</b>', 1, 2, 'b', false), '<b>a</b>b<b>c</b>');
check('italic inside bold', fmt('<b>abc</b>', 1, 2, 'i', true), '<b>a<i>b</i>c</b>');
check('a colour takes the place of another', fmt('<span foreground="red">ab</span>', 0, 1, 'span foreground="blue"', true), '<span foreground="blue">a</span><span foreground="red">b</span>');
check('a colour leaves the size in the same tag', fmt('<span foreground="red" size="120%">ab</span>', 0, 2, 'span foreground="blue"', true), '<span size="120%"><span foreground="blue">ab</span></span>');
check('smaller undoes larger', fmt('<big>a</big>', 0, 1, 'small', true), '<small>a</small>');
check('raised undoes lowered', fmt('<sub>a</sub>', 0, 1, 'sup', true), '<sup>a</sup>');
check('all of it off', fmt('<b>a<span size="20">b</span></b>', 0, 2, '', false), 'ab');
check('has', [M.has(M.parse('<b>ab</b>c').f, 0, 2, 'b'), M.has(M.parse('<b>ab</b>c').f, 0, 3, 'b')], [true, false]);

console.log(bad ? bad + ' of ' + n + ' checks failed' : 'ChordPro markup: all ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
