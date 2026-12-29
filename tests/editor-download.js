/* Checks the two download icons in the works editor: the album art and the MP3. Each shows only while its box holds a file, follows a
   file that is added or removed on the page, saves the picture as it was uploaded, and names the file after the work.
   Runs the real boxes and the editor's own script from PHP (tests/editor-scripts.php). Run: node tests/editor-download.js */
'use strict';
var vm = require('vm'), cp = require('child_process'), path = require('path');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var S = JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-scripts.php')]).toString());

function el(at) {
  return { at: at || {}, hidden: false, style: {}, getAttribute: function (k) { return k in this.at ? this.at[k] : null; }, setAttribute: function (k, v) { this.at[k] = String(v); }, removeAttribute: function (k) { delete this.at[k]; delete this[k]; }, appendChild: function () {}, innerHTML: '', title: '' };
}
/* one box as PHP drew it: its field, the work's name, and the file in the icon */
function box(html, base) {
  var p = { '.spe-dl': el({ 'data-file': /class="spe-dl[^>]*data-file="([^"]*)"/.exec(html)[1] }), 'input[type=hidden]': el(), '.spe-clr': el(), "input[name$='_url']": el(), '.spe-prev': el(), '.spe-rm': el() };
  p['.spe-rm'].closest = function (s) { return s === '.spe-media' ? b : null; };
  p['.spe-dl'].hidden = / hidden>/.test(/<a class="spe-dl[^>]*>/.exec(html)[0]);
  var b = el({ 'data-field': /data-field="([^"]*)"/.exec(html)[1], 'data-base': base === undefined ? /data-base="([^"]*)"/.exec(html)[1] : base });
  b.p = p; b.querySelector = function (s) { return p[s] || null; };
  return b;
}
function open(art, audio, reply) {
  var on = {}, root = { addEventListener: function (t, fn) { (on[t] = on[t] || []).push(fn); }, classList: { add: function () {}, remove: function () {} },
    querySelector: function (s) { return s === '.spe-media[data-field=art]' ? art : s === '.spe-media[data-field=audio]' ? audio : null; } };
  var win = { document: { getElementById: function (i) { return i === 'spe' ? root : null; }, createElement: function () { return el(); } }, location: { href: 'https://site.test/app/?sp_edit=5', host: 'site.test', origin: 'https://site.test' },
    URL: URL, Promise: Promise, FormData: function () { this.append = function () {}; }, fetch: function () { return Promise.resolve({ json: function () { return Promise.resolve({ success: true, data: reply }); } }); } };
  win.window = win;
  vm.runInNewContext(S.editor.replace(/^<script[^>]*>|<\/script>$/g, ''), win);
  return on;
}
function icon(b) { var a = b.p['.spe-dl']; if (!a.hidden && a.onclick) a.onclick(); return a.hidden ? null : [a.href, a.at.download, a.title, a.target || '']; }
var MP3 = S.audio.song, BASE = '2546-01 Rest Awhile';

/* as the page opens */
var art = box(S.covers.version_cover), au = box(MP3, BASE);
open(art, au);
check('the art: the picture as it was uploaded, named after the version', icon(art), ['https://site.test/up/art-7-original.png', BASE + ' cover.png', 'Download the album art', '']);
check('the MP3, named after the version', icon(au), ['https://site.test/up/song.mp3', BASE + '.mp3', 'Download the MP3', '']);
au.setAttribute('data-base', '2546-01 Rest a While');
check('a title that was changed since counts', icon(au)[1], '2546-01 Rest a While.mp3');
var a0 = box(S.covers.version), m0 = box(S.audio.none, BASE);
open(a0, m0);
check('no files, no icons', [icon(a0), icon(m0)], [null, null]);
check('a work with no release of its own has no art icon', /spe-dl/.test(S.covers.no_release), false);

/* a file kept somewhere else, and other spellings of this site */
function from(u, base) { var b = box(MP3.replace(/data-file="[^"]*"/, 'data-file="' + u + '"'), base === undefined ? BASE : base); open(box(S.covers.version), b); return icon(b); }
check('a link to another site opens in the browser, and the icon says so', [from('https://files.test/a.mp3')[0], from('https://files.test/a.mp3')[3], /another site/.test(from('https://files.test/a.mp3')[2])], ['https://files.test/a.mp3', '_blank', true]);
check('www and http are still this site', from('http://www.site.test/up/a.mp3'), ['https://site.test/up/a.mp3', BASE + '.mp3', 'Download the MP3', '']);
check('a WAV is not called an MP3', from('https://site.test/up/a.wav').slice(1, 3), [BASE + '.wav', 'Download the audio']);
check('a work not saved yet: the file keeps its own name', from('https://site.test/up/My%20song.mp3', '')[1], 'My song.mp3');

/* added and removed on the page */
function wait() { return new Promise(function (r) { setTimeout(r, 5); }); }
function drop(on, name) { on.drop.forEach(function (fn) { fn({ dataTransfer: { types: ['Files'], files: [{ name: name, type: '' }] }, preventDefault: function () {} }); }); return wait(); }
function remove(on, b) { on.click.forEach(function (fn) { fn({ target: { closest: function (s) { return s === '.spe-rm' ? b.p['.spe-rm'] : null; } }, preventDefault: function () {} }); }); }
var on1 = open(a0, m0, { field: 'art', id: 9, thumb: 'https://site.test/up/new-150.jpg', url: 'https://site.test/up/new-scaled.jpg', full: 'https://site.test/up/new.jpg', name: 'new.jpg' });
drop(on1, 'new.jpg').then(function () {
  check('a cover dropped on the page: its icon comes, at full size', icon(a0).slice(0, 2), ['https://site.test/up/new.jpg', BASE + ' cover.jpg']);
  check('and the audio icon stays away', icon(m0), null);
  remove(on1, a0);
  check('Remove takes the icon away', icon(a0), null);
  var on2 = open(a0, m0, { field: 'audio', id: 10, url: 'https://site.test/up/new.mp3', name: 'new.mp3', info: {} });
  return drop(on2, 'new.mp3').then(function () {
    check('an MP3 dropped on the page: its icon comes', icon(m0).slice(0, 2), ['https://site.test/up/new.mp3', BASE + '.mp3']);
    remove(on2, m0);
    check('and goes with it', icon(m0), null);
  });
}).then(function () {
  console.log(bad ? bad + ' of ' + n + ' checks failed' : 'editor-download: ' + n + ' checks passed');
  process.exit(bad ? 1 : 0);
});
