/* Checks for the chord sheet with text markup in the chart, and for the marks it carries while it can be typed in.
   Run: node tests/sheet-markup.js */
'use strict';
var L = require('./lib/chordtool.js'), C = L.load(), txt = L.txt;
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
function has(h, s) { return h.indexOf(s) > -1; }
var B = '<span style="font-weight:700">', I = '<span style="font-style:italic">';

/* drawn, never printed */
var h = C.sheet('{title: My <b>Song</b>}\n{composer: <i>Ann</i> Lee}\n{sov: Verse <i>one</i>}\n[G]Jesus <b>lo[C]ves</b> me\n[<i>Am</i>]la\n{c: <b>Softly</b> now}\n{eov}');
check('no tag prints', /&lt;/.test(h), false);
check('bold words, over a chord', has(h, '>G</i><b>Jesus ' + B + 'lo</span></b></span><span class="cb"><i data-c="14">C</i><b>' + B + 'ves</span> me</b>'), true);
check('a chord in italics', has(h, '>' + I + 'Am</span></i>'), true);
check('a comment', has(h, '<p class="sh-note" data-l="5">' + B + 'Softly</span> now</p>'), true);
check('a heading in capitals', has(h, '<h4 data-l="2">VERSE ' + I + 'ONE</span></h4>'), true);
check('the title', has(h, '<h1>My ' + B + 'Song</span></h1>'), true);
check('the writers', txt(h)[1], 'Ann Lee');
check('the chord diagram of a chord with markup', has(h, '>Am<'), true);
check('a second title line, the performer, the copyright', /&lt;/.test(C.sheet('{t: a}\n{st: <b>x</b>}\n{artist: <i>y</i>}\n{arranger: <i>z</i>}\n{key: <b>G</b>}\n{copyright: <b>2020 me</b>}\nla')), false);
check('chords in a comment move, inside their tags', txt(C.sheet('{transpose: 2}\n{c: <b>play [<i>G</i>]</b>}'))[1], 'play [A]');
check('words beside a grid', (C.sheet('{sog}\n<b>A</b> | G . | <i>twice</i>\n{eog}').match(/<span class="gm"[^>]*>.*?<\/span><\/span>/g) || []), ['<span class="gm" style="width:9pt">' + B + 'A</span></span>', '<span class="gm">' + I + 'twice</span></span>']);
check('a copyright line with its mark in bold', /© <span[^>]*>©/.test(C.sheet('{copyright: <b>© 2020 me</b>}\nla')), false);
check('a text block', has(C.sheet('{start_of_textblock}\na <b>b</b> <there>\n{end_of_textblock}'), 'a ' + B + 'b</span> &lt;there&gt;'), true);
check('the look a chart asks for stays round it', has(C.sheet('{textcolour: red}\n<b>la</b>'), '<b style="color:red">' + B + 'la</span></b>'), true);
check('a note above the words, in bold', has(C.sheet('[*<b>Slow</b>]la'), ' class="an">' + B + 'Slow</span></i>'), true);
check('as plain text', C.plain('{title: <b>T</b>}\n{sov: <i>V</i>}\n{c: <u>n</u>}\n<b>ab[<i>G</i>]cd</b>'), 'T\n[V]\n[n]\n  G\nabcd');
check('transposing goes inside the tag', C.transpose('[<b>Am</b>]<i>la[G]la</i>', 2), '[<b>Bm</b>]<i>la[A]la</i>');

/* the same sheet as before for a chart with no tags; and while it can be typed in, only marks are added */
var chart = '{title: T}\n# note\n{sov}\n[G]Jesus [C]loves\n\nplain & simple\n[G] [C]\n{eov}\n{c: hi}\n{soc: label="Go"}\nla\n{eoc}\n{chorus}\n{sot}\ne|--1--|\nB|--2--|\n{eot}';
var plain = C.sheet(chart), edit = C.sheet(chart, { line: -1 });
check('nothing extra in the sheet that prints', /data-v|data-tab|data-by|class="gap" data-l|<h1 data-l/.test(plain), false);
check('the marks are all that is added', edit.replace(/ data-(l|v|tab|by|fl)="[^"]*"/g, ''), plain.replace(/ data-l="[^"]*"/g, ''));
check('each row knows its line', (edit.match(/data-l="\d+"/g) || []).join(' ').replace(/data-l=|"/g, ''), '0 2 3 4 5 6 8 9 10 12 14');
check('a heading the sheet gives', has(edit, '<h4 data-l="2" data-v="Verse 1">'), true);
check('the tab knows its lines', has(edit, 'data-tab="14-15"'), true);
check('an empty line being typed in has room for words', has(C.sheet(chart, { line: 4 }), '<div class="cl" data-l="4"><span class="cb"><i>&nbsp;</i><b>&nbsp;</b></span></div>'), true);
check('a row under {transpose} says how far its chords are moved', C.sheet('{transpose: -1}\n[G]la\n{transpose}\n[G]lo', { line: -1 }).match(/<div class="cl"[^>]*>/g), ['<div class="cl" data-l="1" data-by="-1" data-fl="1">', '<div class="cl" data-l="3">']);
check('each song has a title of its own to type in', C.sheet('{t: A}\nla\n{ns}\n{t: B}\nlo', { line: -1 }).match(/<h1[^>]*>/g), ['<h1 data-l="0">', '<h1 data-l="3">']);
check('the empty line after joined lines', has(C.sheet('la \\\nlo\n', { line: 2 }), 'data-l="2"'), true);
check("a title that is the work's cannot be typed in", has(L.load({ title: 'Work' }).sheet('{title: T}', { line: -1 }), '<h1>Work</h1>'), true);
check('code of another kind is not words', has(C.sheet('{start_of_abc}\nX:1\n{end_of_abc}', { line: -1 }), 'data-l="1"'), false);

console.log(bad ? bad + ' of ' + n + ' checks failed' : 'Sheet markup: all ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
