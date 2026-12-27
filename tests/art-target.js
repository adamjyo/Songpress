/* Checks that the art tool stays on the work you came from: pressing any project in the list goes straight to it for that work, with no
   question, and a save keeps the page, its address and the next project on that work.
   Runs the real page (tests/art-target.php) and the real script (assets/art.js). Run: node tests/art-target.js */
'use strict';
var cp = require('child_process'), path = require('path'), fs = require('fs'), dom = require('./lib/dom.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var SRC = fs.readFileSync(path.join(__dirname, '../assets/art.js'), 'utf8');
function studio(query, answer) {
  var p = dom.page(cp.execFileSync('php', [path.join(__dirname, 'art-target.php'), 'page', query]).toString()), w = p.window, d = p.document, El = Object.getPrototypeOf(d);
  var pen = new Proxy({}, { get: function (t, k) { return k in t ? t[k] : function () { return { width: 1, addColorStop: function () {} }; }; }, set: function (t, k, v) { t[k] = v; return true; } });
  El.getContext = function () { return pen; }; El.toDataURL = function () { return 'data:image/jpeg;base64,AA=='; }; El.toBlob = function (f) { f({ size: 10 }); };
  El.remove = function () { if (this.parentNode) this.parentNode.removeChild(this); };
  El.removeEventListener = El.scrollIntoView = El.select = function () {};
  Object.defineProperty(El, 'href', { configurable: true, get: function () { return 'https://site.test' + this.getAttribute('href'); }, set: function (v) { this.setAttribute('href', v); } });
  d.body = d.createElement('body'); d.head = d.createElement('head'); d.appendChild(d.body); d.referrer = '';
  var out = { address: '', posts: [], asked: 0, yes: true };
  w.location = { href: 'https://site.test/songs/', origin: 'https://site.test' };
  w.history = { length: 1, replaceState: function (a, b, u) { out.address = u; } };
  w.confirm = function () { out.asked++; return out.yes; };
  w.Image = function () {}; w.URL = URL; w.JSON = JSON; w.Promise = Promise;
  w.FormData = function () { this.f = {}; }; w.FormData.prototype.append = function (k, v) { this.f[k] = v; };
  w.fetch = function (u, o) { var f = o.body.f; if (f.action === 'songpress_art_save') out.posts.push(f); return Promise.resolve({ json: function () { return Promise.resolve({ success: true, data: f.action === 'songpress_art_save' ? answer : { el: [], tpl: [], logo: [] } }); } }); };
  p.run(SRC);
  out.$ = function (id) { return d.getElementById(id); };
  out.row = function (id) { return d.querySelector('#spa-plist li[data-id="' + id + '"]').querySelector('a'); };
  out.press = function (id) { var e = new w.Event('click', { bubbles: true }); out.row(id).dispatchEvent(e); return e.defaultPrevented ? (out.$('spa-ask') ? 'asks' : 'stays') : out.row(id).getAttribute('href'); };
  out.buttons = function () { return out.$('spa-ask').querySelectorAll('button').map(function (b) { return b.textContent; }); };
  return out;
}
function rest() { return new Promise(function (r) { setTimeout(r, 30); }); }

(async function () {
  var p = studio('art=2&for=8');
  check('from a work: pressing another project opens it for that work, with no question', p.press(1), '/songs/?sp_page=art&art=1&for=8');
  check('from a work: nothing to say about its own project', p.$('spa-msg').textContent, '');

  p = studio('art=1&for=8', { id: 4, cover: false, note: 'Saved.', serial: '1305-08', 'for': 8, url: '/songs/?sp_page=art&art=4&for=8' });
  check('a copy: the serial box has the work you came from', p.$('spa-serial').value, '1305-08');
  check('a copy: it says so, and that the other work keeps its own', p.$('spa-msg').textContent, 'This is a copy of "Lantern art" for 1305-08. 1201-01 keeps its own project and cover.');
  p.$('spa-name').value = 'Slow Harbor';
  p.$('spa-save').onclick(); await rest();
  check('a copy: saved as a new project for that work', [p.posts[0].id, p.posts[0].serial, p.posts[0]['for']], [0, '1305-08', 8]);
  check('a copy: the address is the new project, on that work', p.address, '/songs/?sp_page=art&art=4&for=8');
  check('a copy: after the save the next project is for that work too', p.press(3), '/songs/?sp_page=art&art=3&for=8');
  p.$('spa-save').onclick(); await rest();
  check('a copy: the second save updates it', p.posts[1].id, 4);

  p = studio('art=3&for=8');
  check('a copy of a project with no work', p.$('spa-msg').textContent, 'This is a copy of "Loose art" for 1305-08. The project itself stays as it is.');
  p.$('spa-addtext').onclick(); p.yes = false;
  check('art not saved yet: it asks before leaving, and No stays', [p.press(1), p.asked], ['stays', 1]);
  p.yes = true;
  check('art not saved yet: Yes goes on', p.press(1), '/songs/?sp_page=art&art=1&for=8');

  p = studio('art=2&for=8', { id: 2, cover: true, serial: '1406-02', 'for': 9, url: '/songs/?sp_page=art&art=2&for=9' });
  p.$('spa-serial').value = '1406-02';
  check('a serial typed by hand: it asks which work', [p.press(1), p.buttons()[0]], ['asks', 'New project for 1406-02']);
  p.$('spa-save').onclick(); await rest();
  check('a serial typed by hand and saved: that is the work from here', [p.address, p.press(1)], ['/songs/?sp_page=art&art=2&for=9', '/songs/?sp_page=art&art=1&for=9']);
  check('and + makes new art for it', p.$('spa-app').querySelector('.spa-projects').querySelector('.spa-plus').getAttribute('href'), '/songs/?sp_page=art&art=new&for=9');

  p = studio('art=2');
  check('opened on its own: a project still asks first', [p.press(1), p.buttons()], ['asks', ['New project for 1305-08', 'Update the old one', 'Open its work in the Works editor', 'Cancel']]);

  console.log(bad ? bad + ' of ' + n + ' checks failed' : 'art target page: ' + n + ' checks passed');
  process.exit(bad ? 1 : 0);
})();
