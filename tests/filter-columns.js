/* Checks for the Filter & columns panel on the Works list (assets/filters.js): the column ticks show and hide columns, are
   kept in this browser and never reload the list; the filters do; and all of it still works after the player bar has put a
   new page in the same window. Run: node tests/filter-columns.js */
'use strict';
var fs = require('fs'), path = require('path'), vm = require('vm');
var SRC = fs.readFileSync(path.join(__dirname, '..', 'assets', 'filters.js'), 'utf8');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}

/* A pretend window. page() puts a Works page in it, as a page load or the player bar's swap does; phone has no panel. */
function tab(saved) {
  var html = {}, store = saved === undefined ? {} : { sp_cols_hidden: saved }, heard = {}, els = {}, asked = [];
  var win = { URL: URL, console: console, setTimeout: setTimeout, clearTimeout: clearTimeout,
    location: { href: 'https://x.test/songpress/' }, history: { state: null, replaceState: function () {} },
    localStorage: { getItem: function (k) { return k in store ? store[k] : null; }, setItem: function (k, v) { store[k] = String(v); } },
    fetch: function (u) { asked.push(u); return new Promise(function () {}); } };
  win.window = win;
  win.document = {
    documentElement: { classList: { toggle: function (c, on) { if (on) html[c] = 1; else delete html[c]; } } },
    addEventListener: function (t, fn) { (heard[t] = heard[t] || []).push(fn); },
    querySelector: function (s) { return els[s] || null; },
    querySelectorAll: function (s) { return s === '.sp-filtcols input' ? els.cols || [] : []; } };
  function inside(chain, o) { o.closest = function (s) { return s.split(', ').some(function (x) { return chain.indexOf(x) !== -1; }) ? els[s] || o : null; }; return o; }
  vm.createContext(win);
  return {
    asked: asked, html: function () { return Object.keys(html).sort(); }, saved: function () { return store.sp_cols_hidden; }, heard: heard,
    page: function (phone) {
      heard.input = heard.change = heard.submit = heard.click = heard.keydown = undefined; // the bar takes the old page's listeners away
      els = { '.songpress-searchbar': {} };
      if (!phone) {
        els.genre = inside(['.sp-filtmenu', '.sp-filt'], { name: 'sp_genre', value: '', focus: function () {} });
        els['.sp-filtmenu'] = { hidden: true, querySelector: function () { return els.genre; }, querySelectorAll: function () { return [els.genre]; } };
        els['.sp-filtbtn'] = inside(['.sp-filtbtn', '.sp-filt'], { a: {}, setAttribute: function (k, v) { this.a[k] = v; }, focus: function () {} });
        els.cols = ['genre', 'inc', 'wr', 'band', 'regs'].map(function (k) { return inside(['.sp-filtcols', '.sp-filtmenu', '.sp-filt'], { value: k, checked: true }); });
      }
      this.script();
    },
    script: function () { vm.runInContext(SRC, win); },
    fire: function (t, target, more) { (heard[t] || []).forEach(function (fn) { fn(Object.assign({ target: target, preventDefault: function () {}, stopImmediatePropagation: function () {} }, more)); }); },
    col: function (k) { return els.cols.filter(function (i) { return i.value === k; })[0]; },
    tick: function (k, on) { var i = this.col(k); i.checked = on; this.fire('change', i); },
    el: function (s) { return els[s]; } };
}

var t = tab('["inc"]');
t.page();
check('a choice saved by an older version still counts', t.html(), ['sp-hc-inc']);
check('its box is not ticked, the others are', ['genre', 'inc', 'wr', 'band', 'regs'].map(function (k) { return t.col(k).checked; }), [true, false, true, true, true]);
t.tick('band', false);
check('unticking hides the column', t.html(), ['sp-hc-band', 'sp-hc-inc']);
check('and is kept', JSON.parse(t.saved()), ['inc', 'band']);
t.tick('inc', true);
check('ticking shows it again', t.html(), ['sp-hc-band']);
check('and is kept too', JSON.parse(t.saved()), ['band']);
check('columns never reload the list', t.asked.length, 0);
t.el('genre').value = 'Folk';
t.fire('change', t.el('genre'));
check('a filter does', t.asked, ['https://x.test/songpress/?sp_genre=Folk']);

function click() { t.fire('click', t.el('.sp-filtbtn')); return !t.el('.sp-filtmenu').hidden; }
check('the button opens the panel', click(), true);
check('and says so', t.el('.sp-filtbtn').a['aria-expanded'], 'true');
check('and closes it', click(), false);
click(); t.fire('keydown', null, { key: 'Escape' });
check('Escape closes it', t.el('.sp-filtmenu').hidden, true);

// with a song in the player bar the next Works page arrives in the same window
t.page();
check('same window: the button still opens the panel', click(), true);
check('same window: the choice is still on', [t.html(), t.col('band').checked], [['sp-hc-band'], false]);
t.tick('wr', false);
check('same window: columns still follow', JSON.parse(t.saved()), ['band', 'wr']);
t.script();
check('one set of listeners per page', t.heard.click.length, 1);

t = tab('["regs"]'); t.page(true);
check('a phone page has no columns to hide', t.html(), []);
check('its search box is still heard', t.heard.input.length, 1);
['nonsense', '{"a":1}', 'null'].forEach(function (s) { t = tab(s); t.page(); check('a broken saved choice shows every column: ' + s, t.html(), []); });

console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
