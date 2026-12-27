/* Checks the cover art box in the works editor: every work shows the square frame, with or without a cover. A work or
   version that can have a cover gets a frame you drop a picture on. An original work with no release of its own gets the
   same frame, empty, with the reason in it: covers belong to its versions, so a picture dropped there is not uploaded.
   Runs the real boxes and the editor's own script from PHP (tests/editor-scripts.php). Run: node tests/editor-cover.js */
'use strict';
var vm = require('vm'), cp = require('child_process'), path = require('path');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var S = JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-scripts.php')]).toString());
var NOTE = 'This work has no release of its own, so it has no cover. Each version has its own.';

/* ---------- the box ---------- */
function frame(html) { var m = /<div class="([^"]*\bspe-prev\b[^"]*)"[^>]*>([\s\S]*?)<\/div>/.exec(html); return m ? { cls: m[1].split(' '), inside: m[2] } : null; }
Object.keys(S.covers).forEach(function (k) {
  var f = frame(S.covers[k]);
  check(k + ': has the square frame', !!f && f.cls.indexOf('spe-dz') > -1, true);
});
['original', 'version', 'new_work'].forEach(function (k) {
  check(k + ': no cover, so the frame is empty and takes a picture', [(frame(S.covers[k]) || {}).inside, /type="file"/.test(S.covers[k])], ['', true]);
});
check('version with a cover: the picture is in the frame', (frame(S.covers.version_cover) || {}).inside, '<img src="https://site.test/art-7.jpg" alt="">');
check('no release: the frame says why it is empty', (frame(S.covers.no_release) || {}).inside, NOTE);
check('no release: nothing to pick, remove or send with the form', /<input|<button|data-field/.test(S.covers.no_release), false);

/* ---------- dropping a file on the editor ---------- */
function drop(file, noRelease) {
  var on = {}, sent = [], msg = { textContent: '' }, note = { textContent: NOTE };
  var root = { addEventListener: function (t, fn) { (on[t] = on[t] || []).push(fn); }, classList: { add: function () {}, remove: function () {} },
    querySelector: function (s) { return s === '.spe-nocover' && noRelease ? note : null; } };
  var win = { document: { getElementById: function (id) { return id === 'spe' ? root : id === 'spe-msg' ? msg : null; } },
    FormData: function () { this.append = function () {}; }, fetch: function () { sent.push(file.name); return new Promise(function () {}); }, Promise: Promise };
  win.window = win;
  vm.runInNewContext(S.editor.replace(/^<script[^>]*>|<\/script>$/g, ''), win);
  on.drop.forEach(function (fn) { fn({ dataTransfer: { types: ['Files'], files: [file] }, preventDefault: function () {} }); });
  return new Promise(function (res) { setImmediate(function () { res([sent, msg.textContent]); }); });
}
var pic = { name: 'cover.png', type: 'image/png' }, mp3 = { name: 'song.mp3', type: 'audio/mpeg' };
drop(pic, true).then(function (r) {
  check('no release: a dropped picture is not uploaded, and the reason shows', r, [[], NOTE]);
  return drop(mp3, true);
}).then(function (r) {
  check('no release: dropped audio still uploads', r, [['song.mp3'], 'Uploading song.mp3...']);
  return drop(pic, false);
}).then(function (r) {
  check('any other work: a dropped picture uploads', r, [['cover.png'], 'Uploading cover.png...']);
  console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
  process.exit(bad ? 1 : 0);
});
