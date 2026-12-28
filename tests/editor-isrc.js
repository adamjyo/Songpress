/* Checks the note under an ISRC box in the works editor (assets/editor-isrc.js): an ISRC another work has is not saved, so
   the box says so in red, names that work and links to it, and says which number this work keeps. The note goes when the
   number is changed, or when a save no longer refuses it. Uses the real editor page from PHP (tests/editor-page.php) with
   the real autosave script. Run: node tests/editor-isrc.js */
'use strict';
var cp = require('child_process'), path = require('path'), dom = require('./lib/dom.js');
var X = require('../assets/editor-isrc.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var P = JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-page.php')]).toString());
var T = { taken: 'Not saved. This ISRC is already on', kept: 'This work keeps', word: '!' };
var row = { code: 'qz-one-26-00001', work: '0012-01 Made <Up>', url: 'https://site.test/edit/7', kept: '' };

function editor() {
  var pg = dom.page(P.version), f = pg.document.getElementById('spe-form');
  return { page: pg, form: f, box: f.querySelector('input[name="codes[isrc0][value]"]'), upc: f.querySelector('input[name="codes[upc0][value]"]') };
}
function notes(e) { return [].map.call(e.form.querySelectorAll('.spe-isrcmsg'), function (x) { return x.textContent; }); }
function type(e, v) { e.box.value = v; e.box.dispatchEvent(new e.page.window.Event('input', { bubbles: true })); }

var e = editor();
check('the editor has its ISRC box', !!e.box, true);
e.box.value = 'QZ-ONE-26-00001';
X.show(e.form, [row], T);
check('a taken number: a note under its box, naming the work as plain text', notes(e), ['Not saved. This ISRC is already on 0012-01 Made <Up>.']);
var note = e.form.querySelector('.spe-isrcmsg'), a = note && note.querySelector('a');
check('the work is a link to its page', [a && a.getAttribute('href'), a && a.textContent], ['https://site.test/edit/7', '0012-01 Made <Up>']);
check('the note sits in the ISRC box, not in the UPC box', [e.box.closest('label').contains(note), e.upc.closest('label').contains(note)], [true, false]);
check('a screen reader says it, and the box is marked wrong', [note.getAttribute('role'), e.box.getAttribute('aria-invalid')], ['alert', 'true']);
check('what he typed stays in the box', e.box.value, 'QZ-ONE-26-00001');
X.show(e.form, [row], T);
check('the next save that refuses it again shows one note, not two', notes(e).length, 1);
type(e, 'QZ-ONE-26-0000');
check('changing the number takes the note away', [notes(e), e.box.getAttribute('aria-invalid')], [[], 'false']);

e.box.value = 'qzone2600001';
X.show(e.form, [Object.assign({}, row, { kept: 'QZ-ONE-26-00002' })], T);
check('typed over its own number: the note says which one it keeps', notes(e), ['Not saved. This ISRC is already on 0012-01 Made <Up>. This work keeps QZ-ONE-26-00002.']);
X.show(e.form, [], T);
check('a save that refuses nothing takes the note away', notes(e), []);
type(e, 'QZ-ONE-26-00099');
X.show(e.form, [row], T);
check('an answer about a number that is no longer in the box shows nothing', notes(e), []);
X.show(e.form, [Object.assign({}, row, { code: 'QZONE2600099', url: 'javascript:alert(1)' })], T);
check('an address that is not a web page is not linked', [notes(e).length, e.form.querySelectorAll('.spe-isrcmsg a').length], [1, 0]);

/* ---------- the page: the real autosave gets the server's answer and the note shows ---------- */
(function () {
  var g = editor(), w = g.page.window, sent = 0, timers = [], tick = null, say = null;
  var scripts = [].map.call(g.page.document.querySelectorAll('script'), function (s) { return s; });
  var auto = scripts.filter(function (s) { return /songpress_autosave/.test(s.textContent); })[0], mine = scripts.filter(function (s) { return s.hasAttribute('data-sp-isrc'); })[0];
  check('the page prints the script, before the autosave can need it', !!mine && !!auto, true);
  if (!mine || !auto) return;
  w.FormData = function (f) { this.e = dom.sent(f); };
  w.FormData.prototype = { forEach: function (cb) { var s = this; Object.keys(s.e).forEach(function (k) { cb(String(s.e[k]), k); }); }, set: function (k, v) { this.e[k] = v; } };
  w.setTimeout = function (fn) { timers.push(fn); return timers.length; }; w.clearTimeout = function () {}; w.setInterval = function (fn) { tick = fn; return 0; };
  w.location = { href: 'https://site.test/app/', reload: function () {} };
  w.fetch = function () { sent++; return Promise.resolve({ json: function () { return say || { success: true, data: { revision: 4, id: 5, taken: [row] } }; } }); };
  if (!g.form.elements) g.form.elements = { revision: g.form.querySelector('[name=revision]'), song_id: g.form.querySelector('[name=song_id]') };
  g.page.document.currentScript = mine; g.page.run(mine.textContent); g.page.document.currentScript = null;
  g.page.run(auto.textContent);
  type(g, 'QZ-ONE-26-00001');
  timers.splice(0).forEach(function (fn) { fn(); });
  setImmediate(function () { setImmediate(function () { setImmediate(function () {
    check('on the page: one save, and the note shows with the site\'s own words', [sent, notes(g)], [1, ['Not saved. This ISRC is already on 0012-01 Made <Up>.']]);
    check('on the page: the rest was saved, and it says so', /Saved/.test(g.page.document.getElementById('spe-updated').textContent), true);
    var tries = [{ msg: 'No.' }, { msg: 'Another save is finishing.', wait: true }].map(function (d) { return { success: false, data: d }; }), left = [];
    (function next() { // not saved: tried again by itself only when it had to wait for another save
      if (!tries.length) { check('a save that had to wait for another one is tried again by itself, a refused one is not', left, [0, 1]); return done(); }
      say = tries.shift(); type(g, 'QZ-ONE-26-0000' + (8 - tries.length)); timers.splice(0).forEach(function (fn) { fn(); });
      setImmediate(function () { setImmediate(function () { setImmediate(function () { timers = []; tick(); left.push(timers.length); next(); }); }); });
    })();
  }); }); });
  return true;
})() || done();
function done() {
  console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
  process.exit(bad ? 1 : 0);
}
