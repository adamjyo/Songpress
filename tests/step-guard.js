/* Checks for Previous / Next in the works editor (assets/step-guard.js with the editor's autosave): once the autosave
   says Saved, moving to another work goes straight there; while a change is still unsaved it asks first, and Cancel
   keeps you on the work even while the player bar swaps pages in place.
   Runs the real inline scripts from PHP (tests/editor-scripts.php). Run: node tests/step-guard.js */
'use strict';
var vm = require('vm'), cp = require('child_process'), path = require('path'), fs = require('fs');
var G = require('../assets/step-guard.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var S = JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-scripts.php')]).toString());
function body(tag) { var m = /^<script([^>]*)>([\s\S]*)<\/script>$/.exec(tag); return m ? { attrs: m[1], code: m[2] } : null; }

/* ---------- the module on its own ---------- */
var link = { closest: function (s) { return s === '.spe-stepnav a' ? link : null; } };
var other = { closest: function () { return null; } };
var asked = 0, yes = function () { asked++; return true; }, no = function () { asked++; return false; };
check('autosave says saved: no question', [G.check(link, { spUnsaved: function () { return false; } }, true, no), asked], [true, 0]);
check('autosave says unsaved: asks, Cancel stays', [G.check(link, { spUnsaved: function () { return true; } }, false, no), asked], [false, 1]);
check('autosave says unsaved: OK leaves', [G.check(link, { spUnsaved: function () { return true; } }, false, yes), asked], [true, 2]);
check('no autosave: typing counts', [G.check(link, {}, true, no), asked], [false, 3]);
check('no autosave, nothing typed: no question', [G.check(link, {}, false, no), asked], [true, 3]);
check('other clicks never ask', [G.check(other, { spUnsaved: function () { return true; } }, true, no), asked], [true, 3]);

/* ---------- a pretend editor page running the real scripts ---------- */
function page(opts) {
  opts = opts || {};
  var now = 0, q = [], nextId = 1, fetches = [];
  var fields = { title: 'Old title', lyrics: '', revision: '1', song_id: '5', _wpnonce: 'n', action: 'songpress_save' };
  function ls() { var m = {}; return { m: m, add: function (t, fn, cap) { (m[t] = m[t] || []).push({ fn: fn, cap: !!cap }); } }; }
  var fl = ls(), dl = ls(), wl = ls();
  var elements = {};
  Object.keys(fields).forEach(function (k) { Object.defineProperty(elements, k, { get: function () { return { get value() { return fields[k]; }, set value(v) { fields[k] = v; } }; } }); });
  var form = { closest: function (s) { return s === '.spe-form' ? form : null; }, fields: fields, elements: elements, parentNode: { appendChild: function () {} }, addEventListener: function (t, fn) { fl.add(t, fn); },
    fire: function (t) { (fl.m[t] || []).forEach(function (r) { r.fn({ type: t, target: form, preventDefault: function () {} }); }); } };
  var status = { hidden: true, className: '', textContent: '' };
  var current = null;
  var doc = {
    getElementById: function (id) { return id === 'spe-form' ? form : id === 'spe-updated' ? status : null; },
    querySelector: function (s) { return s === '.spe-form' && P.parsed ? form : null; },
    addEventListener: function (t, fn, cap) { dl.add(t, fn, cap === true || !!(cap && cap.capture)); },
    get currentScript() { return current; }
  };
  function FormData(f) { var e = []; Object.keys(f.fields).forEach(function (k) { e.push([k, f.fields[k]]); }); this.e = e; }
  FormData.prototype.forEach = function (cb) { this.e.forEach(function (p) { cb(p[1], p[0]); }); };
  FormData.prototype.set = function (k, v) { this.e = this.e.filter(function (p) { return p[0] !== k; }); this.e.push([k, v]); };
  var win = {
    document: doc, FormData: FormData, confirms: 0, answer: false,
    confirm: function () { win.confirms++; return win.answer; },
    addEventListener: function (t, fn) { wl.add(t, fn); },
    fetch: function (url, o) {
      var p = {}; p.promise = new Promise(function (res) { p.res = res; }); fetches.push(p);
      return p.promise;
    },
    setTimeout: function (fn, ms) { var id = nextId++; q.push({ id: id, at: now + ms, fn: fn }); return id; },
    clearTimeout: function (id) { q = q.filter(function (t) { return t.id !== id; }); },
    setInterval: function () { return 0; },
    history: { replaceState: function () {} }, location: { href: 'https://site.test/songpress/?sp_edit=5', reload: function () {} },
    navigator: {}, URL: URL
  };
  win.window = win;
  var ctx = vm.createContext(win);
  function run(tag) { var b = body(tag); current = { getAttribute: function (k) { var m = new RegExp(k + '="([^"]*)"').exec(b.attrs); return m ? m[1] : null; } }; vm.runInContext(b.code, ctx); current = null; }
  var P; P = {
    parsed: opts.parsed !== false, win: win, form: form, status: status, fetches: fetches, run: run,
    type: function (k, v) { fields[k] = v; P.fireDoc('input', { closest: function (s) { return s === '.spe-form' ? form : null; } }); form.fire('input'); },
    fireDoc: function (t, target) { var e = { type: t, target: target, preventDefault: function () {} }; (dl.m[t] || []).forEach(function (r) { r.fn(e); }); },
    pass: function (ms) { now += ms; q.slice().forEach(function (t) { if (t.at <= now) { q = q.filter(function (x) { return x !== t; }); t.fn(); } }); },
    answer: function (ok) { var p = fetches.shift(); p.res({ json: function () { return Promise.resolve(ok ? { success: true, data: { revision: '2' } } : { success: false, data: { msg: 'no' } }); } }); return new Promise(function (r) { setImmediate(r); }); },
    /* a click on the Next arrow: capture listeners first, then the player bar's own page-swap listener (bubble), as in a browser */
    next: function () {
      var e = { type: 'click', target: link, defaultPrevented: false, preventDefault: function () { e.defaultPrevented = true; } };
      (dl.m.click || []).filter(function (r) { return r.cap; }).forEach(function (r) { r.fn(e); });
      (dl.m.click || []).filter(function (r) { return !r.cap; }).forEach(function (r) { r.fn(e); });
      return e;
    }
  };
  if (opts.bar) dl.add('click', function (e) { if (e.defaultPrevented) return; e.preventDefault(); e.bar = true; }, false); // the player bar, loaded before the page
  return P;
}
function left(e) { return !!e.bar || !e.defaultPrevented; } // the bar swapped the page, or the browser followed the link

(async function () {
  check('guard script comes from PHP', !!body(S.guard), true);
  check('guard asks in the editor\'s words', /data-ask="You have changes that are not saved\. Leave without saving\?"/.test(S.guard), true);
  check('guard is assets/step-guard.js', body(S.guard).code, fs.readFileSync(path.join(__dirname, '../assets/step-guard.js'), 'utf8'));

  /* 1. Adam's case: type, the autosave says Saved, then Next goes straight to the next work */
  var p = page(); p.run(S.guard); p.run(S.autosave);
  p.type('title', 'New title');
  p.pass(1200); check('autosave sent', p.fetches.length, 1);
  await p.answer(true);
  check('shows Saved', p.status.textContent, '\u2713 Saved');
  var r = p.next();
  check('saved work: no question', p.win.confirms, 0);
  check('saved work: Next goes on', left(r), true);

  /* 2. a change not saved yet asks first; Cancel stays */
  p = page(); p.run(S.guard); p.run(S.autosave);
  p.type('title', 'Typed just now');
  r = p.next();
  check('unsaved change: asks', p.win.confirms, 1);
  check('unsaved change: Cancel stays', left(r), false);

  /* 3. a save that failed still asks */
  p = page(); p.run(S.guard); p.run(S.autosave);
  p.type('lyrics', 'la la'); p.pass(1200); await p.answer(false);
  r = p.next();
  check('failed save: asks', p.win.confirms, 1);

  /* 4. with music in the player bar (pages swap in place): saved goes on, Cancel stays */
  p = page({ bar: true }); p.run(S.guard); p.run(S.autosave);
  p.type('title', 'New'); p.pass(1200); await p.answer(true);
  r = p.next();
  check('bar, saved: no question', p.win.confirms, 0);
  check('bar, saved: the bar moves on', !!r.bar, true);
  p = page({ bar: true }); p.run(S.guard); p.run(S.autosave);
  p.type('title', 'New');
  r = p.next();
  check('bar, unsaved: asks', p.win.confirms, 1);
  check('bar, unsaved, Cancel: the bar does not move', !!r.bar, false);

  /* 5. a new work's first save swaps the top of the editor in again, running the guard twice: still one question */
  p = page(); p.run(S.guard); p.run(S.autosave); p.run(S.guard);
  p.type('title', 'x');
  p.next();
  check('guard loaded twice: one question', p.win.confirms, 1);
  p = page(); p.run(S.guard); p.run(S.autosave);
  p.type('title', 'x'); p.pass(1200); await p.answer(true); p.run(S.guard);
  p.next();
  check('guard loaded again after a save: no question', p.win.confirms, 0);

  /* 6. a normal page load: the arrows' script runs before the form is on the page */
  p = page({ parsed: false }); p.run(S.guard); p.parsed = true; p.run(S.autosave);
  p.type('title', 'x'); p.pass(1200); await p.answer(true);
  p.next(); check('guard before the form, saved: no question', p.win.confirms, 0);
  p.type('title', 'y'); p.next(); check('guard before the form, unsaved: asks', p.win.confirms, 1);

  /* 7. no autosave (a browser without fetch): anything typed asks */
  p = page(); p.run(S.guard);
  p.next(); check('no autosave, nothing typed: no question', p.win.confirms, 0);
  p.type('title', 'x'); p.next(); check('no autosave, typed: asks', p.win.confirms, 1);

  console.log(n + ' checks, ' + bad + ' failed');
  process.exit(bad ? 1 : 0);
})();
