/* Checks Apply to serial in the Art studio: one press looks the work up and sets its cover, with no second question.
   Runs the real page (tests/art-page.php) and the real script (assets/art.js) on a small stand-in for the browser.
   Run: node tests/art-apply.js */
'use strict';
var vm = require('vm'), fs = require('fs'), cp = require('child_process'), path = require('path');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var HTML = cp.execFileSync('php', [path.join(__dirname, 'art-page.php')]).toString();
var SRC = fs.readFileSync(path.join(__dirname, '../assets/art.js'), 'utf8');
var IDS = HTML.match(/\bid="[^"]+"/g).map(function (s) { return s.slice(4, -1); });
var CFG = /<script type="application\/json" id="spa-cfg">([\s\S]*?)<\/script>/.exec(HTML)[1];

/* The page: an element for every id the server drew and for nothing else, so a script that reaches for a missing one fails. */
function studio(answers) {
  var els = {}, posts = [];
  function el(id) {
    var kids = [];
    return { id: id, value: '', textContent: '', innerHTML: '', className: '', hidden: false, disabled: false, checked: false, style: {}, firstChild: null, parentNode: { style: {} }, children: kids,
      classList: { add: function () {}, remove: function () {}, toggle: function () {} },
      addEventListener: function () {}, setAttribute: function () {}, getAttribute: function () { return null; }, removeAttribute: function () {},
      appendChild: function (c) { kids.push(c); return c; }, insertBefore: function (c) { kids.unshift(c); return c; }, remove: function () {},
      querySelector: function () { return el(''); }, querySelectorAll: function () { return []; }, closest: function () { return null; }, focus: function () {}, scrollIntoView: function () {},
      getContext: function () { return new Proxy({}, { get: function (t, k) { return k in t ? t[k] : function () { return { width: 1, addColorStop: function () {} }; }; }, set: function (t, k, v) { t[k] = v; return true; } }); },
      toBlob: function (f, type) { f({ size: 10, type: type }); }, toDataURL: function () { return 'data:image/jpeg;base64,AA=='; } };
  }
  IDS.forEach(function (i) { els[i] = el(i); });
  els['spa-cfg'].textContent = CFG;
  function Form() { this.f = {}; }
  Form.prototype.append = function (k, v) { this.f[k] = v; };
  var win = {
    console: console, JSON: JSON, Promise: Promise, setTimeout: setTimeout, clearTimeout: clearTimeout, setInterval: function () {}, clearInterval: function () {},
    FormData: Form, Image: function () {}, URL: { createObjectURL: function () { return 'blob:x'; }, revokeObjectURL: function () {} },
    location: { href: 'https://site.test/songs/?sp_page=art', origin: 'https://site.test' }, history: { length: 1, replaceState: function () {} }, addEventListener: function () {},
    fetch: function (url, o) {
      var f = o.body.f; posts.push(f);
      var a = answers(f, posts.length);
      return a === 'offline' ? Promise.reject(new Error('offline')) : new Promise(function (r) { setTimeout(function () { r({ json: function () { return Promise.resolve(a); } }); }, f.set_cover ? 40 : 0); });
    }
  };
  win.window = win;
  win.document = { getElementById: function (i) { return els[i] || null; }, createElement: function () { return el(''); }, querySelector: function () { return null; }, querySelectorAll: function () { return []; },
    addEventListener: function () {}, head: el('head'), body: el('body'), referrer: '' };
  vm.runInNewContext(SRC, win);
  return { els: els, posts: posts, press: function () { els['spa-cover'].onclick(); }, wait: function () { return new Promise(function (r) { setTimeout(r, 120); }); },
    sent: function () { return posts.map(function (f) { return f.action.replace('songpress_art_', '') + (f.set_cover ? ' cover ' + f.serial : ''); }); } };
}
function site(f) {
  if (f.action === 'songpress_art_lookup') {
    if (f.serial === '9999') { return { success: false, data: { message: 'No work has that serial.' } }; }
    return { success: true, data: { serial: '1201-01', title: 'Paper Lanterns', band: 'The Tin Foxes' } };
  }
  if (f.action === 'songpress_art_save') { return { success: true, data: { id: 4, cover: !!f.set_cover, url: 'https://site.test/songs/?art=4' } }; }
  return { success: true, data: { el: [], tpl: [], logo: [] } };
}
var CONFIRM = IDS.filter(function (i) { return i.indexOf('spa-confirm') === 0; });

(async function () {
  check('the page has no second question', [CONFIRM, /Replace cover/.test(HTML)], [[], false]);

  var s = studio(site);
  await s.wait(); s.posts.length = 0;
  s.press(); await s.wait();
  check('one press looks the work up and sets its cover', s.sent(), ['lookup', 'save cover 1201-01']);
  check('the message names the work that got the cover', s.els['spa-msg'].textContent, 'Saved, and set as the cover of 1201-01 Paper Lanterns.');

  s = studio(site); await s.wait(); s.posts.length = 0;
  s.els['spa-serial'].value = '1201-1';
  s.press(); await s.wait();
  check('a serial typed short is written in full before the save', [s.sent(), s.els['spa-serial'].value], [['lookup', 'save cover 1201-01'], '1201-01']);

  s = studio(site); await s.wait(); s.posts.length = 0;
  s.els['spa-serial'].value = '9999';
  s.press(); await s.wait();
  check('a serial no work has: said so, nothing saved', [s.sent(), s.els['spa-msg'].textContent], [['lookup'], 'No work has that serial.']);

  s = studio(site); await s.wait(); s.posts.length = 0;
  s.els['spa-serial'].value = ' ';
  s.press(); await s.wait();
  check('no serial: asks for it, nothing sent', [s.sent(), /^Type the work's serial first/.test(s.els['spa-msg'].textContent)], [[], true]);

  s = studio(site); await s.wait(); s.posts.length = 0;
  s.press(); s.press();
  await new Promise(function (r) { setTimeout(r, 15); }); // the cover is on its way to the site
  s.press(); await s.wait();
  check('pressing again while it works sets the cover once', s.sent(), ['lookup', 'save cover 1201-01']);
  s.press(); await s.wait();
  check('and the button works again afterwards', s.sent().length, 4);

  s = studio(function (f, i) { return f.action === 'songpress_art_lookup' ? 'offline' : site(f); }); await s.wait(); s.posts.length = 0;
  s.press(); await s.wait();
  check('no connection: said so, nothing saved', [s.sent(), s.els['spa-msg'].textContent], [['lookup'], 'Could not reach the site. The cover was not changed.']);
  s.press(); await s.wait();
  check('no connection: the button can be pressed again', s.sent(), ['lookup', 'lookup']);

  s = studio(site); await s.wait(); s.posts.length = 0;
  s.els['spa-save'].onclick(); await s.wait();
  check('Save project still leaves the cover alone', [s.sent(), s.els['spa-msg'].textContent], [['save'], 'Saved.']);

  console.log(bad ? bad + ' of ' + n + ' checks failed' : 'art-apply: ' + n + ' checks passed');
  process.exit(bad ? 1 : 0);
})();
