/* Checks what the album art tool says after a save: Save project keeps the art but leaves the work's cover alone, and says so.
   Also checks that nothing the page scrolls to is left behind the player bar, which covers the bottom of the window while a
   song plays. Runs the real assets/art.js on a stand-in page. Run: node tests/art-save.js */
'use strict';
var fs = require('fs'), path = require('path'), vm = require('vm');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var file = function (f) { return fs.readFileSync(path.join(__dirname, '..', f), 'utf8'); };

/* ---------- a page just real enough for the tool to start on ---------- */
var weigh = function () { return 10; }, drawn = [];
function open(answer, max) {
  var byId = {}, sent = [];
  var ctx2d = new Proxy({}, { get: function (t, k) { return k in t ? t[k] : (k === 'measureText' ? function () { return { width: 1 }; } : function () { return { addColorStop: function () {}, data: [] }; }); }, set: function (t, k, v) { t[k] = v; return true; } });
  function el(tag) {
    var e = { tagName: (tag || 'div').toUpperCase(), style: { setProperty: function () {} }, dataset: {}, children: [], value: '', textContent: '', innerHTML: '', hidden: false, files: [],
      classList: { add: function () {}, remove: function () {}, toggle: function () {}, contains: function () { return false; } },
      addEventListener: function () {}, removeEventListener: function () {}, appendChild: function (c) { e.children.push(c); return c; }, insertBefore: function (c) { return c; }, remove: function () {},
      setAttribute: function () {}, getAttribute: function () { return null; }, removeAttribute: function () {}, querySelector: function () { return el(); }, querySelectorAll: function () { return []; },
      closest: function () { return null; }, focus: function () {}, click: function () {}, scrollIntoView: function () {}, getBoundingClientRect: function () { return { left: 0, top: 0, width: 400, height: 400 }; },
      getContext: function () { return ctx2d; }, toDataURL: function () { return 'data:image/jpeg;base64,AA=='; }, toBlob: function (cb, type) { var b = { size: weigh(e.width, type), px: e.width, type: type }; drawn.push(b.px + ' ' + b.type); cb(b); } };
    Object.defineProperty(e, 'firstChild', { get: function () { return e.children[0] || (e.children[0] = el()); } });
    Object.defineProperty(e, 'lastChild', { get: function () { return e.children[1] || (e.children[1] = el()); } });
    Object.defineProperty(e, 'parentNode', { get: function () { return e._p || (e._p = el()); } });
    return e;
  }
  var doc = { getElementById: function (id) { return byId[id] || (byId[id] = el()); }, createElement: el, querySelector: function () { return el(); }, querySelectorAll: function () { return []; }, addEventListener: function () {}, removeEventListener: function () {}, body: el(), head: el(), referrer: '' };
  doc.getElementById('spa-cfg').textContent = JSON.stringify({ id: 0, name: 'Paper Lanterns', serial: '9001-01', ajax: '/ajax', nonce: 'n', upload: 'u', max: max || 0, list: '/songpress/?sp_page=art', prov: '', layers: [{ type: 'canvas', name: 'Canvas', color: '#000', visible: 1, opacity: 1, x: 0, y: 0, w: 100, h: 100 }] });
  function FD() { this.d = {}; } FD.prototype.append = function (k, v) { this.d[k] = v; }; FD.prototype.set = FD.prototype.append;
  var win = { addEventListener: function () {}, confirm: function () { return true; }, prompt: function () { return ''; } };
  var box = { window: win, document: doc, location: { href: 'http://x/', origin: 'http://x', search: '' }, history: { length: 1, replaceState: function () {}, back: function () {} }, navigator: {}, FormData: FD, Image: function () {}, URL: { createObjectURL: function () { return 'blob:x'; }, revokeObjectURL: function () {} }, URLSearchParams: URLSearchParams, setTimeout: setTimeout, clearTimeout: clearTimeout, console: console,
    fetch: function (u, o) {
      var d = (o && o.body && o.body.d) || {}; if (d.action === 'songpress_art_save') sent.push(d);
      var j = d.action === 'songpress_art_save' ? { success: true, data: answer } : d.action === 'songpress_art_lookup' ? { success: true, data: { serial: '9001-01', title: 'Paper Lanterns' } } : { success: true, data: { el: [], tpl: [], logo: [] } };
      return Promise.resolve({ ok: true, json: function () { return Promise.resolve(j); } });
    } };
  vm.createContext(box); vm.runInContext(file('assets/art.js'), box);
  return { $: doc.getElementById, sent: sent };
}
function rest() { return new Promise(function (r) { setTimeout(r, 30); }); }

(async function () {
  var note = 'Project saved. The cover of 9001-01 was not changed. To put this art on it, press Apply to serial.';
  var p = open({ id: 5, cover: false, note: note, url: '/a' });
  p.$('spa-save').onclick(); await rest();
  check('Save project: the picture goes along, the cover is not asked for', [p.sent.length, !!(p.sent[0] || {}).file, 'set_cover' in (p.sent[0] || {})], [1, true, false]);
  check('Save project: it says that the cover was not changed', p.$('spa-msg').textContent, note);
  p = open({ id: 5, cover: false, url: '/a' });
  p.$('spa-save').onclick(); await rest();
  check('Save project with no work: just saved', p.$('spa-msg').textContent, 'Saved.');

  /* ---------- the size of a finished cover ---------- */
  async function apply(max, w) {
    weigh = w; var q = open({ id: 5, cover: true, url: '/a' }, max); drawn = [];
    q.$('spa-serial').value = '9001-01'; q.$('spa-type').value = 'image/png'; q.$('spa-cover').onclick(); await rest(); await rest();
    return [q.sent.map(function (d) { return d.file && [d.file.px, d.file.type, d.set_cover]; }), q.$('spa-msg').textContent];
  }
  check('a cover is saved at 3000 x 3000', await apply(0, function () { return 5e6; }), [[[3000, 'image/png', '1']], 'Saved, and set as the cover of 9001-01 Paper Lanterns.']);
  check('a PNG that is very heavy at that size becomes a JPEG of the same size', (await apply(0, function (x, t) { return t === 'image/png' ? 2e7 : 2e6; }))[0], [[3000, 'image/jpeg', '1']]);
  check('only past what the server takes is it made smaller, and it says so', await apply(1e6, function (x, t) { return x * x * (t === 'image/png' ? 2 : 0.2); }), [[[1920, 'image/jpeg', '1']], 'Saved, and set as the cover of 9001-01 Paper Lanterns (shrunk to 1920px to fit this server\'s upload limit).']);
  weigh = function () { return 10; }; p = open({ id: 5, cover: false, url: '/a' }); drawn = []; p.$('spa-save').onclick(); await rest();
  check('Save project alone keeps its small picture', drawn, ['1000 image/png']);
  drawn = []; p.$('spa-down').onclick(); await rest();
  check('Download is 3000 x 3000', drawn[0], '3000 image/png');

  /* ---------- the player bar ---------- */
  var css = file('assets/songpress.css');
  var room = (/html\.sp-pb-on body\{padding-bottom:([^}]+)\}/.exec(css) || [])[1], pad = (/html\.sp-pb-on\{[^}]*scroll-padding-bottom:([^;}]+)/.exec(css) || [])[1];
  check('what the page scrolls to stops above the player bar', [!!room, pad], [true, room]);

  console.log(bad ? '\n' + bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
  process.exit(bad ? 1 : 0);
}());
