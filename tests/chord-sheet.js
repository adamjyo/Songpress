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

/* 5. every copyright line, with the © SongPress adds (0.72.329) */
check('two copyright tags, both at the foot', sheet('{title: A}\n{copyright: 2020 Adam}\n{copyright: 2021 Bob}\nla'), ['A', 'la', '© 2020 Adam', '© 2021 Bob']);
check('the same line twice prints once', sheet('{title: A}\n{copyright: 2020 Adam}\n{copyright: 2020 Adam}\nla'), ['A', 'la', '© 2020 Adam']);

/* 6. {transpose}, {capo}, {columns}, {diagrams} */
check('{transpose} moves the chords and the key', sheet('{title: A}\n{key: G}\n{transpose: 2}\n[G]la [D/F#]lo'), ['A', 'Key - A', 'Ala E/G#lo']);
check('down gives flats, and a letter decides', [sheet('{key: G}\n{transpose: -1}\n[G]la'), sheet('{key: G}\n{transpose: -1s}\n[G]la'), sheet('{key: G}\n{transpose: 1f}\n[G]la'), sheet('{key: E}\n{transpose: 1k}\n[E]la [A]lo'), sheet('{key: G}\n{transpose: 2k}\n[E]la')].map(function (a) { return a.slice(1).join(','); }),
  ['Key - Gb,Gbla', 'Key - F#,F#la', 'Key - Ab,Abla', 'Key - F,Fla Bblo', 'Key - A,F#la']);
check('one {transpose} goes on top of the last, and an empty one takes it away', sheet('{title: A}\n{transpose: 5}\n[C]a\n{transpose: 2}\n[C]b\n{transpose}\n[C]c\n{transpose}\n[C]d\n{transpose: x}\n[C]e').slice(1), ['Key - F', 'Fa', 'Gb', 'Fc', 'Cd', 'Ce'].slice(0));
check('a key few players read is shown as its common one', sheet('{key: C}\n{transpose: 3}\n[C]a')[1], 'Key - Eb');
check('the diagrams are of the chords as shown', /aria-label="A"/.test(T.sheet('{transpose: 2}\n[G]la')) && !/aria-label="G"/.test(T.sheet('{transpose: 2}\n[G]la')), true);
check('plain text: {transpose}', T.plain('{transpose: 2}\n[G]la'), 'A\nla');
check('{capo} stands beside the key', sheet('{title: A}\n{key: G}\n{capo: 2}\n[G]la'), ['A', 'Key - G | Capo - 2', 'Gla']);
check('{capo: 0} is no capo', sheet('{title: A}\n{key: G}\n{capo: 0}\n[G]la')[1], 'Key - G');
check('{columns} is marked on the sections it covers', T.sheet('{columns: 1}\n{sov}\na\n{eov}\n{columns: 3}\n{sov}\nb\n{eov}').match(/data-cols="\d"/g), ['data-cols="1"', 'data-cols="3"']);
check('no {columns}, or two: as before', /data-cols/.test(T.sheet('{sov}\na\n{eov}') + T.sheet('{columns: 2}\n{sov}\na\n{eov}')), false);
function plan(h, c, b, a1, an) { return T.columns(h, c, b || [], a1 || 100, an || 100).map(function (p) { return p.map(function (g) { return g.cols; }); }); }
check('three columns, as even as can be', plan([50, 50, 50, 50, 50, 50], [3, 3, 3, 3, 3, 3]), [[[[0, 1], [2, 3], [4, 5]]]]);
check('one column, then two under it', plan([30, 60, 60], [1, 2, 2]), [[[[0]], [[1], [2]]]]);
check('what does not fit goes to the next page', plan([80, 80, 80], [1, 1, 1]), [[[[0]]], [[[1]]], [[[2]]]]);
check('a break starts the next column, and a page', plan([10, 10, 10], [3, 3, 3], ['', 'col', 'page']), [[[[0], [1], []]], [[[2], [], []]]]);
check('{diagrams: off} and {ng} leave the diagrams out', ['{diagrams: off}', '{ng}', '{no_grid}', '{diagrams: no}'].map(function (d) { return /<svg/.test(T.sheet(d + '\n[G]la')); }), [false, false, false, false]);
check('{g} puts them back', /<svg/.test(T.sheet('{ng}\n{g}\n[G]la')), true);
check('{diagrams: bottom} under the song, top under the heading, right as always', ['bottom', 'below', 'top', 'right', 'on'].map(function (d) { var h = T.sheet('{diagrams: ' + d + '}\n[G]la'); return /sh-rail"/.test(h) ? 'rail' : (h.indexOf('<svg') < h.indexOf('la</b>') ? 'over' : 'under'); }), ['under', 'under', 'over', 'rail', 'rail']);

/* 7. chord grids */
function grid(t) { return (T.sheet(t).match(/<div class="sh-gr"[\s\S]*?<\/div>/g) || []).map(function (r) { return (r.match(/<span class="(\w+)"[^>]*>([\s\S]*?)<\/span>/g) || []).map(function (c) { return c.replace(/<[^>]+>/g, '').replace(/&nbsp;/g, "").replace(/&gt;/g, ">"); }).join(','); }); }
check('a grid has its label and never its shape', sheet('{title: A}\n{sog: shape="4x4" label="Intro"}\n| G . . . |\n{eog}').slice(0, 3), ['A', 'Key - G', 'INTRO']);
check('the older way: shape, then label', sheet('{title: A}\n{sog: 4x4 Intro}\n| G . . . |\n{eog}')[2], 'INTRO');
check('a grid with no label has no heading', /<h4/.test(T.sheet('{title: A}\n{sog: 1+4x2+4}\n| G . | C . |\n{eog}')), false);
check('cells and bars', grid('{sog}\n| G . / . | C~D % |: Am . :|\n{eog}'), ['|,G,,/,,|,C D,%,|:,Am,,:|']);
check('endings and double bars', grid('{sog}\n| G |1 C :|2 D |.\n|| G ||\n{eog}'), ['|,G,|1,C,:|2,D,||', '||,G,||']);
check('words at the sides', grid('{sog}\nA | G . | C . | twice\nCoda | D . | E . |\n{eog}'), ['A,|,G,,|,C,,|,twice', 'Coda,|,D,,|,E,,|']);
check('a row with no closing bar', grid('{sog}\n| G . | C .\n{eog}'), ['|,G,,|,C,']);
check('grid chords move with the song', T.transpose('{sog: 4x4 A}\nA | G . | C~D . | G twice\n|S dn . | up . |\n{eog}\nA | G', 2), '{sog: 4x4 A}\nA | A . | D~E . | G twice\n|S dn . | up . |\n{eog}\nA | G');
check('and with {transpose}', grid('{transpose: 2}\n{sog}\n| G . | C . |\n{eog}'), ['|,A,,|,D,,|']);
check('grid chords have diagrams', /aria-label="Am7"/.test(T.sheet('{sog}\n| Am7 . |\n{eog}')), true);
check('a strumming row prints strokes', grid('{sog}\n| G . . . |\n|S dn up d+ ux |\n{eog}')[1], '|,\u2193,\u2191,\u2193>,\u2191x,|');
check('a grid in a verse stays in the verse', (T.sheet('{sov: Verse 1}\nla\n{sog}\n| G |\n{eog}\nlo\n{eov}').match(/sh-sec/g) || []).length, 1);
check('plain text: a grid', T.plain('{transpose: 2}\n{sog: 4x4}\n| G . | C . |\n{eog}\n{sog: 4x4 Solo}\n| D |\n{eog}'), '| A . | D . |\n[Solo]\n| E |');

/* 8. what only other programs can draw */
var abc = '{title: A}\n{start_of_abc: label="Tune"}\nX:1\nK:G\nGABc\n{end_of_abc}\n{start_of_ly}\n\\relative c4\n{end_of_ly}\nla';
check('ABC and LilyPond code never prints', [sheet(abc), T.plain(abc)], [['A', 'la'], 'A\nla']);
check('a text block prints its words', sheet('{title: A}\n{start_of_textblock: align="center"}\nHi <there>\n[G]\n{end_of_textblock}\nla'), ['A', 'Hi <there>', '[G]', 'la']);
check('a drawing is shown as a picture, not as its code', [/&lt;svg/.test(T.sheet('{start_of_svg}\n<svg width="10" height="10"></svg>\n{end_of_svg}')), /<img[^>]*src="data:image\/svg\+xml/.test(T.sheet('{start_of_svg}\n<svg width="10" height="10"></svg>\n{end_of_svg}'))], [false, true]);

/* 9. pictures, fonts, sizes, colours */
function img(v) { return (/<p class="sh-img"[^>]*>[\s\S]*?<\/p>/.exec(T.sheet('{image: ' + v + '}\nla')) || [''])[0]; }
check('a picture by its web address', img('src="https://x.test/a.png" width=100 height=50'), '<p class="sh-img" data-l="0" style="text-align:center"><img src="https://x.test/a.png" alt="" style="width:100pt;height:50pt"></p>');
check('the older way, with only the address', /<img src="https:\/\/x\.test\/a\.png"/.test(img('https://x.test/a.png')) && /<img src="https:\/\/x\.test\/b\.png"/.test(img('https://x.test/b.png width=50')), true);
check('left, a border, a share of the column', img('"https://x.test/a.png" width=50% align=left border=2').replace(/.*?style="/, ''), 'text-align:left"><img src="https://x.test/a.png" alt="" style="width:50%;border:2pt solid #000"></p>');
check('a picture that is no web address is left out', [img('"logo.png"'), img('src="javascript:alert(1)"'), img('id=x')], ['', '', '']);
check('fonts, sizes and colours', [
  T.sheet('{textsize: 14}\n{chordcolour: red}\n[G]la').match(/<i[^>]*>|<b[^>]*>/g),
  T.sheet('{textsize: 200%}\n{textsize}\n{textfont: Times-BoldItalic}\nla').match(/<b[^>]*>/g)],
  [['<i data-c="0" style="color:red">', '<b style="font-size:14pt">'], ['<b style="font-family:\'Times New Roman\',Times,serif;font-weight:700;font-style:italic">']]);
check('chorus words can look different', T.sheet('{chorusfont: Courier}\n{textcolor: #00f}\n{soc}\nla\n{eoc}\nlo').match(/<b[^>]*>/g), ['<b style="font-family:\'Courier New\',Courier,monospace;color:#00f">', '<b style="color:#00f">']);
check('title, labels and tab', [/<h1 style="font-size:30pt">/, /<h4 data-l="4" style="color:green">/, /<pre class="sh-tab" data-l="6" style="font-size:7pt;color:blue">/].map(function (r) { return r.test(T.sheet('{titlesize: 30}\n{title: A}\n{labelcolour: green}\n{tabsize: 7}\n{sov: V}\n{tabcolour: blue}\n{sot}\ne|-\n{eot}\n{eov}').replace('data-l="7"', 'data-l="6"')); }), [true, true, true]);
check('nothing unsafe gets in through them', /onx|url\(|javascript/.test(T.sheet('{textfont: a";onx="1}\n{textcolour: url(x)}\n{textsize: 1;x}\nla')), false);

/* 10 to 14 */
check('the first {key} is the song\'s, a later one a key change where it stands', sheet('{title: A}\n{key: G}\n{sov: V}\n[G]la\n{key: A}\n[A]lo\n{eov}'), ['A', 'Key - G', 'V', 'Gla', 'Key - A', 'Alo']);
check('transposing down gives flats', [T.transpose('{key: G}\n[G]a [E]b', -1), T.transpose('[G]a', 1)], ['{key: Gb}\n[Gb]a [Eb]b', '[G#]a']);
check('a name keeps its comma', sheet('{title: A}\n{composer: Sam Smith, Jr.}\n{lyricist: Ann Lee; Bo Day}\nla')[1], 'Sam Smith, Jr. | Ann Lee | Bo Day');
check('the older tags still list names with commas', sheet('{title: A}\n{authors: Ann, Bo | Cy}\nla')[1], 'Ann | Bo | Cy');
check('subtitle and performer have their own lines, an arranger stands with the writers', sheet('{title: A}\n{subtitle: B}\n{artist: The C}\n{composer: D}\n{arranger: E}\nla'), ['A', 'B', 'The C', 'D | Arr. E', 'la']);
check('a subtitle that only names a writer prints once', sheet('{title: A}\n{subtitle: D}\n{composer: D}\nla'), ['A', 'D', 'la']);
check('a note above the words has no star, never moves and has no diagram', [sheet('{title: A}\n{transpose: 2}\n[*Slowly]la [*A]lo'), /<svg/.test(T.sheet('[*Slowly]la [*A]lo'))], [['A', 'Slowlyla Alo'], false]);
check('plain text: the note, and joined lines', T.plain('[*Slowly]la \\\n  lo'), 'Slowly\nla lo');
var two = sheet('{title: A}\n{composer: X}\n{key: G}\n{copyright: 2020 X}\n{sov}\n[G]la\n{eov}\n{new_song}\n{title: B}\n{composer: Y}\n{key: D}\n{copyright: 2021 Y}\n{sov}\n[D]lo\n{eov}');
check('{new_song}: each song has its own heading and counts from one', two, ['A', 'X', 'Key - G', 'VERSE 1', 'Gla', 'B', 'Y', 'Key - D', 'VERSE 1', 'Dlo', '© 2020 X', '© 2021 Y']);
check('{new_song} starts a page, and one at the very top changes nothing', [T.sheet('{t: A}\n[G]a\n{ns}\n{t: B}\n[G]b').match(/data-brk="\w+"/g), sheet('{ns}\n{t: A}\n[G]a')], [['data-brk="page"'], ['A', 'Key - G', 'Ga']]);
check('plain text: {new_song}', T.plain('{t: A}\nla\n{ns}\n{t: B}\nlo'), 'A\nla\n\nB\nlo');

/* 16. {define} and {chord} */
check('{chord} shows one diagram where it stands and defines nothing', [sheet('{title: A}\nla\n{chord: Am}\nlo'), (T.sheet('{title: A}\n{chord: G base-fret 1 frets 3 2 0 0 3 3}\n[G]lo').match(/<svg/g) || []).length], [['A', 'la', 'lo'], 2]);
check('the words link back to the code: line and chord', T.sheet('{title: A}\n[G]la [C]lo').match(/data-[lc]="\d+"/g), ['data-l="1"', 'data-c="0"', 'data-c="6"']);
check('joined lines link by line only', T.sheet('{title: A}\n[G]la \\\n[C]lo').match(/data-[lc]="\d+"/g), ['data-l="1"']);

/* the footer's copyright and CCLI lines (0.72.329): the chart's, or else the work's; © once; the Settings text only with no copyright line; CCLI under them */
function foot(t, cfg) { var h = L.load(cfg).sheet(t), m = /<footer class="sh-foot">([\s\S]*?)<\/footer>/.exec(h); return m ? m[1].split('<br>') : []; }
check('the work\'s copyright lines when the chart has none', foot('{title: A}\nla', { copyright: ['2008 Octobear Studios', '2008 Red Beard Music'] }), ['© 2008 Octobear Studios', '© 2008 Red Beard Music']);
check('the chart\'s copyright lines win over the work\'s', foot('{title: A}\n{copyright: (C) 2009 Other}\nla', { copyright: ['2008 Octobear Studios'] }), ['(C) 2009 Other']);
check('the Settings text only with no copyright line', [foot('{title: A}\nla', { publisher: 'All rights reserved.' }), foot('{title: A}\n{copyright: 2008 X}\nla', { publisher: 'All rights reserved.' })], [['All rights reserved.'], ['© 2008 X']]);
check('the CCLI song number under the copyright lines', foot('{title: A}\n{meta: ccli 7012345}\nla', { copyright: ['2008 X'] }), ['© 2008 X', 'CCLI Song # 7012345']);
check('the same CCLI number in the chart and the work prints once', foot('{title: A}\n{ccli: CCLI Song # 7012345}\nla', { ccli: '7012345' }), ['CCLI Song # 7012345']);
check('the work\'s CCLI number alone, and no number no line', [foot('{title: A}\nla', { ccli: '999' }), foot('{title: A}\nla', {})], [['CCLI Song # 999'], ['']]);

/* already right, and to stay so */
check('Adam\'s own style', sheet('{t: Harbor}\n{composer: Ann}\n{composer: Bob}\n{time: 4/4}\n{tempo: 76}\n{key: G}\n\n{sov: Verse 1}\n[G]la\n{eov}\n{colb}\n{soc: Chorus}\nlo\n{eoc}\n{c: x2}'), ['Harbor', 'Ann | Bob', 'Time - 4/4 | Tempo - 76 | Key - G', 'VERSE 1', 'Gla', 'CHORUS', 'lo', 'x2']);
check('a column break and a new page', T.sheet('{sov}\na\n{eov}\n{colb}\n{sov}\nb\n{eov}\n{np}\n{sov}\nc\n{eov}').match(/data-brk="\w+"/g), ['data-brk="col"', 'data-brk="page"']);
check('a bare cb is a column break too', T.sheet('{sov}\na\n{eov}\n{cb}\n{sov}\nb\n{eov}').match(/data-brk="\w+"/g), ['data-brk="col"']);

check('plain text: the chords in a comment move with {transpose}, as on the sheet', T.plain('{transpose: 2}\n{c: play [G], [*soft]}'), '[play [A], [*soft]]');

console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
