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
function pages(ticks) {
  var h = JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-page.php'), 'fields', JSON.stringify(ticks || {})], { maxBuffer: 1 << 26 }).toString()), o = {};
  Object.keys(h).forEach(function (k) {
    var p = dom.page(h[k]), f = p.document.querySelector('#spe-form');
    o[k] = { html: h[k], p: p, sent: dom.sent(f),
      all: function (q) { return arr(f.querySelectorAll(q)); },
      panel: function (name) { return p.document.querySelector('[data-panel=' + name + ']'); },
      notes: function (name) { return arr(o[k].panel(name).querySelectorAll('.spe-inherit-note')).map(function (x) { return x.textContent; }); } };
  });
  return o;
}
var FIELDS = ['release_title', 'alt_titles', 'stage', 'work_type', 'genre', 'musical_key', 'tempo', 'time_signature', 'writing_date', 'release_date', 'album', 'artist', 'format', 'production_date', 'lyrics', 'chords_lyrics', 'chordpro', 'story', 'style', 'themes', 'ai_prompt', 'art_prompt', 'notes'];
function closed(v) { // the fields that are on the page and cannot be typed in
  return FIELDS.filter(function (f) { var i = v.all('[name=' + f + ']')[0]; return i && (i.disabled || i.readOnly || i.hasAttribute('disabled') || i.hasAttribute('readonly')); });
}
function people(v) { return arr(v.p.document.querySelectorAll('fieldset.spe-inherit[disabled] .spe-group')).map(function (g) { return g.getAttribute('data-role'); }).sort(); }
var TICK = 'Greyed boxes here come from the original work. Tick Unique beside Release to change them on this version.', THERE = 'Greyed boxes here come from the original work, and are changed there.';
var V = 'version', U = 'version of its own', S = 'original';
var ktt = ['musical_key', 'tempo', 'time_signature'], words = ['lyrics', 'chords_lyrics', 'chordpro'];
var NOKTT = { musical_key: [1, 0, 1, 2], tempo: [1, 0, 1, 2], time_signature: [1, 0, 1, 2] }, KTT = { musical_key: [1, 1, 1, 2], tempo: [1, 1, 1, 2], time_signature: [1, 1, 1, 2] };
var FOLLOWS = { lyrics: [1, 0, 1, 2], chords_lyrics: [1, 0, 1, 2], chordpro: [1, 0, 1, 2], writer: [1, 0, 1, 2], publisher: [1, 0, 1, 2], genre: [1, 1, 1, 1], story: [1, 1, 1, 2], performer: [1, 1, 1, 0] };

var a = pages(Object.assign({}, FOLLOWS, NOKTT));
check('greyed on a version: what the table keeps on the original', [closed(a[V]), people(a[V])], [ktt.concat(words), ['publisher', 'writer']]);
check('nothing is greyed on an original, a Unique version or a new work', [S, U, 'new work'].map(function (k) { return closed(a[k]).concat(people(a[k])); }), [[], [], []]);
check('greyed boxes are not sent, except words, which the save leaves out itself', ktt.concat(['genre', 'story']).filter(function (f) { return f in a[V].sent; }), ['genre', 'story']);
check('a line in each part that has greyed boxes, and only there', ['basics', 'release', 'chart', 'story'].map(function (p) { return a[V].notes(p); }), [[], [TICK], [TICK], []]);
check('no such line on a Unique version', ['release', 'chart'].map(function (p) { return a[U].notes(p); }), [[], []]);
check('the tick says what it frees', /title="Unique: this version keeps its own key, tempo, time signature, words, charts, writers and publishers\./.test(a[V].html), true);

var b = pages(Object.assign({}, FOLLOWS, KTT));
check('key, tempo and time signature the version\'s own: typed in and sent', [closed(b[V]), ktt.filter(function (f) { return f in b[V].sent; }), b[V].notes('release')], [words, ktt, []]);
check('they are blue, like the other boxes of this version only', ktt.map(function (f) { return !!b[V].all('[name=' + f + ']')[0].closest('.spe-own'); }), [true, true, true]);
var tick = JSON.parse(b[V].p.document.querySelector('#spe-unique').getAttribute('data-sp')), t = b[V].p.document.querySelector('.spe-uniq').getAttribute('title');
check('Unique no longer names them', [t, tick.ask, /[Kk]ey, tempo/.test(b[V].html)], ['Unique: this version keeps its own words, charts, writers and publishers. Unticked, they come from the original work.', 'Untick Unique? This version will take the original work\'s words, charts, writers and publishers again. Where the original has none, this version keeps what it has. Its own words stay under Earlier versions.', false]);

var c = pages(Object.assign({}, FOLLOWS, KTT, { genre: [1, 0, 0, 2], story: [1, 0, 1, 2], performer: [1, 0, 1, 2], alt_titles: [1, 0, 0, 2] }));
check('any field can be kept on the original: greyed on a version', [closed(c[V]), people(c[V])], [['alt_titles', 'genre'].concat(words, ['story']), ['performer', 'publisher', 'writer']]);
check('and not sent', ['genre', 'story', 'alt_titles'].filter(function (f) { return f in c[V].sent; }), []);
check('kept there on a Unique version too', [closed(c[U]), people(c[U])], [['alt_titles', 'genre'], []]);
check('its line does not offer the tick where the tick would not help', [c[V].notes('basics'), c[V].notes('release'), c[V].notes('story'), c[U].notes('release')], [[THERE], [THERE], [TICK], [THERE]]);
check('Unique names them all', c[V].p.document.querySelector('.spe-uniq').getAttribute('title'), 'Unique: this version keeps its own words, charts, story, writers, publishers and performers. Unticked, they come from the original work.');

var d = pages({ genre: [0, 1, 1, 0], performer: [0, 1, 1, 0], musical_key: [0, 1, 1, 0], themes: [0, 1, 1, 0] });
check('not ticked for the original: not on its page, and on the version\'s', [S, V].map(function (k) { return ['genre', 'musical_key', 'themes'].map(function (f) { return d[k].all('[name=' + f + ']').length; }).concat(d[k].p.document.querySelectorAll('.spe-group[data-role=performer]').length); }), [[0, 0, 0, 0], [1, 1, 1, 1]]);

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
