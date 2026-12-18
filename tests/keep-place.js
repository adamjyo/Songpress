/* Checks for keeping your place in the Works list (assets/keep-place.js): open a work, move through works in the editor
   (Previous / Next, or the next work after a delete), go back, and the list comes back where you were.
   Run: node tests/keep-place.js */
'use strict';
var P = require('../assets/keep-place.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
function store() { var m = {}; return { getItem: function (k) { return k in m ? m[k] : null; }, setItem: function (k, v) { m[k] = String(v); }, removeItem: function (k) { delete m[k]; }, raw: m }; }

/* A pretend browser tab: a page of 300 rows, 60px each, under a 100px header, in an 800px window. */
var ROW = 60, HEAD = 100;
function tab(ss) {
  var win = { sessionStorage: ss, scrollY: 0, location: { pathname: '/songpress/' }, timers: [], frames: [], loads: [],
    scrollTo: function (x, y) { win.scrollY = Math.max(0, Math.min(y, win.document.height - 800)); },
    setTimeout: function (fn, ms) { if (ms < 1000) win.timers.push(fn); }, // the 2.5s unmark never runs here
    requestAnimationFrame: function (fn) { win.frames.push(fn); },
    addEventListener: function (t, fn) { if (t === 'load') win.loads.push(fn); },
    settle: function () { [win.frames, win.timers, win.loads].forEach(function (q) { while (q.length) q.shift()(); }); } };
  win.document = { readyState: 'loading', height: 0, list: null, clicks: [],
    addEventListener: function (t, fn) { if (t === 'click' && win.document.clicks.indexOf(fn) === -1) win.document.clicks.push(fn); }, // like a browser: the same listener once
    querySelector: function (sel) { return sel === '.songpress-list' ? win.document.list : null; },
    querySelectorAll: function (sel) {
      var m = /sp_song=(\d+)/.exec(sel), out = [];
      if (!m || !win.document.list) return out;
      win.document.list.rows.forEach(function (r) { if (r.a.href.indexOf('sp_song=' + m[1]) !== -1) out.push(r.a); });
      return out;
    } };
  return win;
}
/* Show the Works list: listKey is what the server writes as data-sp-list, ids the works in row order. */
function showList(win, query, listKey, ids) {
  var list = { getAttribute: function (k) { return k === 'data-sp-list' ? listKey : null; }, rows: [] };
  ids.forEach(function (id, i) {
    var li = { id: id, classList: { s: {}, add: function (c) { this.s[c] = 1; }, remove: function (c) { delete this.s[c]; } },
      getBoundingClientRect: function () { return { top: HEAD + i * ROW - win.scrollY }; } };
    li.a = { href: 'https://site.test/songpress/' + query + (query ? '&' : '?') + 'sp_song=' + id, li: li,
      closest: function (s) { return s === 'a[href]' ? li.a : s === '.songpress-list' ? list : s === 'li' ? li : null; } };
    list.rows.push(li);
  });
  win.document.list = list;
  win.document.height = HEAD + ids.length * ROW;
  win.scrollY = 0;
  P.boot(win, null);
  win.settle();
  return list;
}
function showEditor(win, id) { win.document.list = null; win.scrollY = 0; P.boot(win, { getAttribute: function (k) { return k === 'data-sp-work' ? String(id) : null; } }); }
function click(win, list, id) {
  var r = list.rows.filter(function (x) { return x.id === id; })[0];
  win.document.clicks.forEach(function (fn) { fn({ target: r.a }); });
}
function rowTop(win, list, id) { var r = list.rows.filter(function (x) { return x.id === id; })[0]; return r ? r.getBoundingClientRect().top : null; }
function marked(list) { return list.rows.filter(function (r) { return r.classList.s['sp-was']; }).map(function (r) { return r.id; }); }
var ids = []; for (var i = 1; i <= 300; i++) ids.push(i);
var KEY = '||all|100|1|title|asc'; // the server's name for "all works, sorted by title"

var ss = store(), w = tab(ss);
// straight there and back
var L = showList(w, '', KEY, ids);
w.scrollTo(0, 3000);
click(w, L, 55);
showEditor(w, 55);
L = showList(w, '', KEY, ids);
check('straight back: same scroll', w.scrollY, 3000);
check('straight back: the work is marked', marked(L), [55]);
check('the place is used once', ss.getItem(P.K), null);

// the bug: Next twice in the editor adds the remembered sort to the address; the list is still the same list
w.scrollTo(0, 3000);
click(w, L, 55);
var before = rowTop(w, L, 55);
showEditor(w, 55); showEditor(w, 56); showEditor(w, 57);
L = showList(w, '?sp_sort=title', KEY, ids);
check('after Next: the list keeps its place, not the top', w.scrollY > 0, true);
check('after Next: the row of the work you were on is where the opened row was', rowTop(w, L, 57), before);
check('after Next: that work is marked', marked(L), [57]);

// a delete: the work is gone and the editor opened the next one
w.scrollTo(0, 3000);
click(w, L, 58);
before = rowTop(w, L, 58);
showEditor(w, 59);
L = showList(w, '?sp_sort=title', KEY, ids.filter(function (x) { return x !== 58; }));
check('after a delete: the next work sits where the deleted one was', rowTop(w, L, 59), before);
L = showList(w, '', KEY, ids);

// a work outside this page of the list: the old scroll
w.scrollTo(0, 3000);
click(w, L, 56);
showEditor(w, 999);
L = showList(w, '', KEY, ids);
check('next work not on this page: back to the old scroll', w.scrollY, 3000);

// another list (a search) starts at the top
w.scrollTo(0, 3000);
click(w, L, 56);
showEditor(w, 56);
L = showList(w, '?sp_q=harbor', 'harbor||all|100|1|title|asc', ids);
check('a different list starts at the top', w.scrollY, 0);
check('a different list marks nothing', marked(L), []);

// with a song in the player bar, pages swap in place and each swap takes away the old page's listeners
function swapTo(win, show) { win.document.clicks = []; return show(); }
L = showList(w, '', KEY, ids);
w.scrollTo(0, 3000);
click(w, L, 60);
swapTo(w, function () { showEditor(w, 60); });
L = swapTo(w, function () { return showList(w, '', KEY, ids); });
check('player bar: first trip back keeps the place', w.scrollY, 3000);
w.scrollTo(0, 6000);
click(w, L, 120);
swapTo(w, function () { showEditor(w, 120); });
L = swapTo(w, function () { return showList(w, '', KEY, ids); });
check('player bar: second trip back keeps the place too, not the top', w.scrollY, 6000);
check('player bar: second trip marks the work', marked(L), [120]);
w.scrollTo(0, 9000);
click(w, L, 170);
swapTo(w, function () { showEditor(w, 170); showEditor(w, 171); });
L = swapTo(w, function () { return showList(w, '?sp_sort=serial', KEY, ids); });
check('player bar: third trip, after Next, lands on the next work', marked(L), [171]);
check('one listener per page, not one per visit', w.document.clicks.length, 1);

// pure parts
check('sp_song=1 is not sp_song=12', P.workId('https://x/?sp_song=12&a=1'), '12');
check('target without the row falls back to the scroll', P.target({ y: 500, top: 300 }, null, 0), 500);
check('target puts the row back where it was', P.target({ y: 500, top: 300 }, 1300, 0), 1000);
var s2 = store();
P.opened(s2, 5, Date.now());
check('the editor files nothing on its own', s2.getItem(P.K), null);
P.filed(s2, 'k', 10, 3, 200, 1000);
check('a place older than a day is not used', P.take(s2, 'k', 1000 + 864e5 + 1), null);
check('the list key reads data-sp-list', P.listKey({ getAttribute: function () { return 'a|b'; } }, '/p/'), '/p/|a|b');

console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
