/* Checks for the chord sheet, the plain text and transposing (assets/chordtool.js) against the ChordPro standard.
   Run: node tests/chord-sheet.js */
'use strict';
var L = require('./lib/chordtool.js'), T = L.load();
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
function sheet(t) { return L.txt(T.sheet(t)); }

/* 1. labels */
check('a label="…" heading', sheet('{title: A}\n{sov: label="Verse 1"}\nla\n{eov}'), ['A', 'VERSE 1', 'la']);
check('the same without the colon', sheet('{title: A}\n{start_of_verse label="Verse 1"}\nla\n{end_of_verse}'), ['A', 'VERSE 1', 'la']);
check('the older label', sheet('{title: A}\n{sov: Verse 1}\nla\n{eov}'), ['A', 'VERSE 1', 'la']);
check('a label of two lines', sheet('{title: A}\n{sov: label="Verse 1\\nAll"}\nla\n{eov}'), ['A', 'VERSE 1', 'ALL', 'la']);
check('no label: numbered as before', sheet('{title: A}\n{sov}\nla\n{eov}\n{sov}\nlo\n{eov}'), ['A', 'VERSE 1', 'la', 'VERSE 2', 'lo']);
check('the chorus again, with its label', sheet('{title: A}\n{chorus: label="Final"}\n{chorus: Last}\n{chorus}'), ['A', 'FINAL', '(repeat)', 'LAST', '(repeat)', 'CHORUS', '(repeat)']);
check('plain text: labels', T.plain('{title: A}\n{sov: label="Verse 1"}\nla\n{eov}\n{chorus: label="Final"}'), 'A\n[Verse 1]\nla\n[Final]');

/* 2. tags the tool does not know, and tags written with a space */
check('a space in place of the colon', sheet('{title My Song}\n{soc}\nla\n{eoc}'), ['My Song', 'CHORUS 1', 'la']);
check('a number in a section name', sheet('{title: A}\n{start_of_part2}\nla\n{end_of_part2}'), ['A', 'PART2', 'la']);
check('unknown tags never print', sheet('{title: A}\n{whatever 5}\n{+pdf.x: 1}\n{$x}\n{x_other: y}\nla'), ['A', 'la']);
check('a note for guitar prints, one for ukulele does not', sheet('{title: A}\n{comment-guitar: palm mute}\n{comment-ukulele: strum}\nla'), ['A', 'palm mute', 'la']);
check('a shape for ukulele is not a guitar shape', T.sheet('{title: A}\n{define-ukulele: G base-fret 1 frets 0 2 3 2}\n[G]la').indexOf('<svg') > -1, true);
check('plain text: unknown tags', T.plain('{title A}\n{comment-ukulele: x}\n{foo 1}\nla'), 'A\nla');

/* 3. transposing never loses a chord */
check('Cb, E#, Fb and B# up one', T.transpose('[Cb]a [E#]b [Fb]c [B#]d', 1), '[C]a [F#]b [F]c [C#]d');
check('with a bass note', T.transpose('[Cb/Eb]a [C/E#]b', 1), '[C/E]a [C#/F#]b');
check('a key in small letters', T.transpose('{key: g}\n[G]a', 1), '{key: G#}\n[G#]a');
check('a key with a space', T.transpose('{key G}\n{meta: key G}\n[G]a', 1), '{key G#}\n{meta: key G#}\n[G#]a');
check('words in brackets are not chords', T.transpose('[Chorus] [Bridge] [Fine] [*Ad lib] [N.C.] [x]', 2), '[Chorus] [Bridge] [Fine] [*Ad lib] [N.C.] [x]');
check('every kind of chord still moves', T.transpose('[Am7] [Dsus4] [F#m7b5] [Bbmaj9/D] [G7(b9)] [Cadd9] [Edim] [C+] [Bm(add4)] [Dø7] [A-7] [CM7] [D6/9] [G2] [C7#9] [Emi] [Fma7] [E7alt] [Gno3] [C5]', 2),
  '[Bm7] [Esus4] [G#m7b5] [Cmaj9/E] [A7(b9)] [Dadd9] [F#dim] [D+] [C#m(add4)] [Eø7] [B-7] [DM7] [E6/9] [A2] [D7#9] [F#mi] [Gma7] [F#7alt] [Ano3] [D5]');
check('chords in round brackets move and keep them', T.transpose('[(Am)]', 2), '[(Bm)]');
check('nothing in a tab moves', T.transpose('{sot}\ne|-[A]-|\n{eot}\n[A]la', 2), '{sot}\ne|-[A]-|\n{eot}\n[B]la');

/* 4. guitar tab */
var tab = T.sheet('{title: A}\n{sot}\ne|---0---2---|\nB|---1---3---|  <x>\n\n[G]\n{c: x}\n{eot}\n[C]la');
check('a tab prints as typed in one fixed-width block', /<pre class="sh-tab"[^>]*>e\|---0---2---\|\nB\|---1---3---\|  &lt;x&gt;\n\n\[G\]\n\{c: x\}<\/pre>/.test(tab), true);
check('nothing in a tab gets a chord diagram', (tab.match(/<svg/g) || []).length, 1);
check('a tab with a label has a heading', sheet('{title: A}\n{sot: label="Solo"}\ne|-0-|\n{eot}\nla'), ['A', 'SOLO', 'e|-0-|', 'la']);
check('a tab in a verse stays in the verse', (T.sheet('{title: A}\n{sov: Verse 1}\nla\n{sot}\ne|-0-|\n{eot}\nlo\n{eov}').match(/sh-sec/g) || []).length, 1);
check('a long tab is set smaller so it fits its column', (function () { var s = function (k) { return parseFloat(/font-size:([\d.]+)pt/.exec(T.sheet('{sot}\n' + Array(k).join('-') + '\n{eot}'))[1]); }; return s(20) > s(70) && s(70) >= 4.5; }()), true);
check('a tab too wide for its column goes on under itself, broken at a bar line', (function () {
  var bar = '-0--2--3--5--7--5--3--2--0--2|', h = T.sheet('{sot}\ne|' + bar + bar + bar + bar + '\nB|' + bar + bar + bar + bar + '\n{eot}');
  var ls = /<pre[^>]*>([\s\S]*)<\/pre>/.exec(h)[1].split('\n');
  return [ls.length, ls.every(function (l) { return l.length <= 80; }), ls[0].slice(-1), ls[1].slice(-1), ls[2], ls.filter(function (l, i) { return i % 3 === 0; }).join('')];
}()), [5, true, '|', '|', '', 'e|' + Array(5).join('-0--2--3--5--7--5--3--2--0--2|')]);
check('a tab with no end still prints', sheet('{title: A}\n{sot}\ne|-0-|'), ['A', 'e|-0-|']);
check('plain text: a tab as typed', T.plain('{title: A}\n{sot}\ne|-[0]-|\n{eot}\nla'), 'A\ne|-[0]-|\nla');

/* 5. every copyright line, with the © SongPress adds (0.72.327) */
check('two copyright tags, both at the foot', sheet('{title: A}\n{copyright: 2020 Adam}\n{copyright: 2021 Bob}\nla'), ['A', 'la', '© 2020 Adam', '© 2021 Bob']);
check('the same line twice prints once', sheet('{title: A}\n{copyright: 2020 Adam}\n{copyright: 2020 Adam}\nla'), ['A', 'la', '© 2020 Adam']);

/* already right, and to stay so */
check('Adam\'s own style', sheet('{t: Harbor}\n{composer: Ann}\n{composer: Bob}\n{time: 4/4}\n{tempo: 76}\n{key: G}\n\n{sov: Verse 1}\n[G]la\n{eov}\n{colb}\n{soc: Chorus}\nlo\n{eoc}\n{c: x2}'), ['Harbor', 'Ann | Bob', 'Time - 4/4 | Tempo - 76 | Key - G', 'VERSE 1', 'Gla', 'CHORUS', 'lo', 'x2']);
check('a column break and a new page', T.sheet('{sov}\na\n{eov}\n{colb}\n{sov}\nb\n{eov}\n{np}\n{sov}\nc\n{eov}').match(/data-brk="\w+"/g), ['data-brk="col"', 'data-brk="page"']);
check('a bare cb is a column break too', T.sheet('{sov}\na\n{eov}\n{cb}\n{sov}\nb\n{eov}').match(/data-brk="\w+"/g), ['data-brk="col"']);

console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
