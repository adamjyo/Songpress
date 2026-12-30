/* Checks that the works editor greys what its table of fields (includes/class-fields.php) says is the original work's, and only that: a greyed box
   is shown, says where it comes from and is not sent; a box that is the version's own can be typed in; the words beside Unique name what it frees.
   Runs the real page from PHP (tests/editor-page.php fields '<other ticks as JSON>') on tests/lib/dom.js. Run: node tests/editor-fields.js */
'use strict';
var cp = require('child_process'), path = require('path'), dom = require('./lib/dom.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
function arr(x) { return [].slice.call(x); }
function pages(ticks, who) {
  var h = JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-page.php'), 'fields', JSON.stringify(ticks || {}), who || ''], { maxBuffer: 1 << 26 }).toString()), o = {};
  Object.keys(h).forEach(function (k) {
    var p = dom.page(h[k]), f = p.document.querySelector('#spe-form');
    o[k] = { html: h[k], p: p, sent: dom.sent(f),
      all: function (q) { return arr(f.querySelectorAll(q)); },
      panel: function (name) { return p.document.querySelector('[data-panel=' + name + ']'); },
      shared: function (name) { return arr(o[k].panel(name).querySelectorAll('.spe-shared-note')).map(function (x) { return x.textContent; }); },
      notes: function (name) { return arr(o[k].panel(name).querySelectorAll('.spe-inherit-note')).map(function (x) { return x.textContent; }); } };
  });
  return o;
}
var FIELDS = ['release_title', 'alt_titles', 'stage', 'work_type', 'genre', 'musical_key', 'tempo', 'time_signature', 'writing_date', 'release_date', 'album', 'artist', 'format', 'production_date', 'lyrics', 'chords_lyrics', 'chordpro', 'story', 'themes', 'ai_prompt', 'art_prompt', 'notes'];
function closed(v) { // the fields that are on the page and cannot be typed in
  return FIELDS.filter(function (f) { var i = v.all('[name=' + f + ']')[0]; return i && (i.disabled || i.readOnly || i.hasAttribute('disabled') || i.hasAttribute('readonly')); });
}
function people(v) { return arr(v.p.document.querySelectorAll('fieldset.spe-inherit[disabled] .spe-group')).map(function (g) { return g.getAttribute('data-role'); }).sort(); }
var TICK = 'Greyed boxes here come from the original work. Tick Unique beside Release to change them on this version.', THERE = 'Greyed boxes here come from the original work, and are changed there.';
var V = 'version', U = 'version of its own', S = 'original';
var ktt = ['musical_key', 'tempo', 'time_signature'], words = ['lyrics', 'chords_lyrics', 'chordpro'];
var NOKTT = { musical_key: [1, 0, 1, 2], tempo: [1, 0, 1, 2], time_signature: [1, 0, 1, 2] }, KTT = { musical_key: [1, 1, 1, 2], tempo: [1, 1, 1, 2], time_signature: [1, 1, 1, 2] };
var FOLLOWS = { lyrics: [1, 0, 1, 2], chords_lyrics: [1, 0, 1, 2], chordpro: [1, 0, 1, 2], writer: [1, 0, 1, 2], publisher: [1, 0, 1, 2], genre: [1, 1, 1, 1], story: [1, 1, 1, 2], performer: [1, 1, 1, 0], alt_titles: [1, 1, 1, 2], writing_date: [1, 1, 1, 2] };

var a = pages(Object.assign({}, FOLLOWS, NOKTT));
check('greyed on a version: what the table keeps on the original', [closed(a[V]), people(a[V])], [ktt.concat(words), ['publisher', 'writer']]);
check('nothing is greyed on an original, a Unique version or a new work', [S, U, 'new work'].map(function (k) { return closed(a[k]).concat(people(a[k])); }), [[], [], []]);
check('greyed boxes are not sent, except words, which the save leaves out itself', ktt.concat(['genre', 'story']).filter(function (f) { return f in a[V].sent; }), ['genre', 'story']);
check('a line in each part that has greyed boxes, and only there', ['basics', 'release', 'chart', 'story'].map(function (p) { return a[V].notes(p); }), [[], [TICK], [TICK], []]);
check('no such line on a Unique version', ['release', 'chart'].map(function (p) { return a[U].notes(p); }), [[], []]);
check('the tick says what it frees', /title="Unique: this version can have its own writers, publishers, key, tempo, time signature, copyright date, words, charts and publishing numbers\./.test(a[V].html), true);

var b = pages(Object.assign({}, FOLLOWS, KTT));
check('key, tempo and time signature the version\'s own: typed in and sent', [closed(b[V]), ktt.filter(function (f) { return f in b[V].sent; }), b[V].notes('release')], [words, ktt, []]);
check('they are blue, like the other boxes of this version only', ktt.map(function (f) { return !!b[V].all('[name=' + f + ']')[0].closest('.spe-own'); }), [true, true, true]);
var tick = JSON.parse(b[V].p.document.querySelector('#spe-unique').getAttribute('data-sp')), t = b[V].p.document.querySelector('.spe-uniq').getAttribute('title');
check('Unique no longer names them', [t, tick.ask, /[Kk]ey, tempo/.test(b[V].html)], ['Unique: this version can have its own writers, publishers, copyright date, words, charts and publishing numbers. Each one follows the original work until you change it here, and a change here stays on this version. Unticked, they are the same on the original work and its ordinary versions.', 'Untick Unique? This version will take the original work\'s writers, publishers, copyright date, words, charts and publishing numbers again, and what it holds now is kept in its history. Where the original has none, this version keeps what it has.', false]);

var c = pages(Object.assign({}, FOLLOWS, KTT, { genre: [1, 0, 0, 2], story: [1, 0, 1, 2], performer: [1, 0, 1, 2], alt_titles: [1, 0, 0, 2] }));
check('any field can be kept on the original: greyed on a version', [closed(c[V]), people(c[V])], [['alt_titles', 'genre'].concat(words, ['story']), ['performer', 'publisher', 'writer']]);
check('and not sent', ['genre', 'story', 'alt_titles'].filter(function (f) { return f in c[V].sent; }), []);
check('kept there on a Unique version too', [closed(c[U]), people(c[U])], [['alt_titles', 'genre'], []]);
check('its line does not offer the tick where the tick would not help', [c[V].notes('basics'), c[V].notes('release'), c[V].notes('story'), c[U].notes('release')], [[THERE], [THERE], [TICK], [THERE]]);
check('Unique names them all', c[V].p.document.querySelector('.spe-uniq').getAttribute('title'), 'Unique: this version can have its own writers, publishers, performers, copyright date, words, charts, story and publishing numbers. Each one follows the original work until you change it here, and a change here stays on this version. Unticked, they are the same on the original work and its ordinary versions.');

var d = pages({ genre: [0, 1, 1, 0], performer: [0, 1, 1, 0], musical_key: [0, 1, 1, 0], themes: [0, 1, 1, 0] });
check('not ticked for the original: not on its page, and on the version\'s', [S, V].map(function (k) { return ['genre', 'musical_key', 'themes'].map(function (f) { return d[k].all('[name=' + f + ']').length; }).concat(d[k].p.document.querySelectorAll('.spe-group[data-role=performer]').length); }), [[0, 0, 0, 0], [1, 1, 1, 1]]);

/* the table as it is, with nothing changed */
var SHARED = 'Shared: a change here also shows on the original work and its other versions.', FOLLOW = 'These follow the original work until you change them here. What you change stays on this version.';
var UNI = 'Greyed boxes here can\u2019t be changed while Unique is ticked.'.replace('\u2019', "'"), NOT = "Greyed boxes here are shared with the original work, which you can't change.";
var e = pages();
check('a version greys only what is set on the original work', [closed(e[V]), people(e[V])], [['alt_titles', 'writing_date'], []]);
check('a Unique version greys its story as well', [closed(e[U]), people(e[U])], [['alt_titles', 'writing_date', 'story'], []]);
check('and each says why', [e[V].notes('basics'), e[V].notes('story'), e[U].notes('basics'), e[U].notes('story')], [[THERE], [], [THERE], [UNI]]);
check('the box says it too', e[U].all('[name=story]')[0].closest('.spe-field').getAttribute('title'), "Can't be changed while Unique is ticked.");
check('greyed ones are not sent', ['writing_date', 'alt_titles', 'story'].map(function (f) { return [f in e[V].sent, f in e[U].sent]; }), [[false, false], [false, false], [true, false]]);
check('an ordinary version says what is shared with the original, where it is', ['people', 'publishing', 'chart', 'basics', 'release', 'story'].map(function (x) { return e[V].shared(x); }), [[SHARED], [SHARED], [SHARED], [], [], []]);
check('a Unique version says it follows until changed', ['people', 'publishing', 'chart'].map(function (x) { return e[U].shared(x); }), [[FOLLOW], [FOLLOW], [FOLLOW]]);
check('an original and a new work say nothing of it', [S, 'new work'].map(function (k) { return ['people', 'publishing', 'chart'].map(function (x) { return e[k].shared(x).length; }); }), [[0, 0, 0], [0, 0, 0]]);
check('what a version has of its own is blue', ['genre', 'musical_key', 'themes', 'story'].map(function (f) { return !!e[V].all('[name=' + f + ']')[0].closest('.spe-own'); }), [true, true, true, true]);
check('a greyed story is not', !!e[U].all('[name=story]')[0].closest('.spe-own'), false);
check('no Style box anywhere', [S, V, U, 'new work'].map(function (k) { return e[k].all('[name=style]').length; }), [0, 0, 0, 0]);
var serial = function (k) { var f = arr(e[k].p.document.querySelectorAll('.spe-serial-in,.spe-serial-ro'))[0]; return [f.id, f.hasAttribute('readonly'), f.closest('.spe-field').querySelector('.spe-help').textContent]; };
check('the serial number is typed on the original work', serial(S), ['spe-serial', false, 'Type a new number, then press Enter or click outside the box to save it. Esc puts the old number back. A work is a number like 0012, and its versions follow when it changes. A number like 0012-04 makes this a version of 0012.']);
var VHELP = 'Type a new number, then press Enter or click outside the box to save it. Esc puts the old number back. A number like 0012-04 makes this a version of 0012, with that work\'s writers, words and publishing numbers unless this version is Unique. A plain number like 0300 makes it an original work of its own.';
check('and on a version', [serial(V), serial(U)], [['spe-serial', false, VHELP], ['spe-serial', false, VHELP]]);
var ro = arr(pages({}, 'writer')[V].p.document.querySelectorAll('.spe-serial-in,.spe-serial-ro'))[0];
check('a Writer only sees it', [ro.id, ro.hasAttribute('readonly')], ['', true]);

/* somebody who may edit a version but not its original work */
var g = pages({}, 'no-original');
check('they cannot change what is shared', [closed(g[V]), people(g[V])], [['alt_titles', 'writing_date', 'lyrics', 'chords_lyrics', 'chordpro'], ['publisher', 'writer']]);
check('nor the publishing numbers', [g[V].all('.spe-codes input:not([type=hidden])').every(function (i) { return !!i.closest('fieldset[disabled]'); }), Object.keys(g[V].sent).filter(function (k) { return /^codes\[\d+\]|^reg_/.test(k) || k === 'copyright_date'; })], [true, []]);
check('they are told why', [g[V].notes('chart'), g[V].shared('chart'), arr(g[V].panel('publishing').querySelectorAll('fieldset .spe-help')).map(function (x) { return x.textContent; })], [[NOT], [], ["Shared with the original work, which you can't change.", "Shared with the original work, which you can't change."]]);
check('a Unique version of theirs stays open', [closed(g[U]), people(g[U])], [['alt_titles', 'writing_date', 'story'], []]);

/* the name of an audio file fills the tempo, the key and the performer in: never into a greyed box */
function drop(v) {
  v.p.window.fetch = function () { return new Promise(function () {}); };
  var src = arr(v.p.document.querySelectorAll('script')).filter(function (s) { return /function total\(\)/.test(s.textContent); })[0].textContent;
  v.p.run(src.replace('function lib(b)', 'window.spFill=fill;function lib(b)'));
  v.p.window.spFill({ tempo: '106', key: 'G', genre: 'Punk', performer: '' });
  return ['tempo', 'musical_key', 'genre'].map(function (f) { return v.all('[name=' + f + ']')[0].value; });
}
check('a file\'s name fills the version\'s own boxes', drop(b[V]).slice(0, 1).concat(drop(b[V])[2]), ['106', 'Punk']);
check('and leaves greyed ones alone', drop(a[V]), ['', '', 'Punk']);

console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
