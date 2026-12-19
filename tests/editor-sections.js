/* Checks that the works editor shows every section on one page: no tab bar, no hidden or folded sections, and a
   page opened for one section (sp_tab) scrolls to it. Runs the real inline scripts from PHP (tests/editor-scripts.php)
   in a pretend editor page. Run: node tests/editor-sections.js */
'use strict';
var vm = require('vm'), cp = require('child_process'), path = require('path');
var X = require('../assets/editor-sections.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var S = JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-scripts.php')]).toString());
function body(tag) { var m = /^<script([^>]*)>([\s\S]*)<\/script>$/.exec(tag); return m ? m[2] : ''; }

/* ---------- a small pretend DOM ---------- */
function cls(list) {
  var s = (list || []).slice();
  return {
    contains: function (c) { return s.indexOf(c) > -1; },
    add: function (c) { if (s.indexOf(c) < 0) s.push(c); },
    remove: function (c) { s = s.filter(function (x) { return x !== c; }); },
    toggle: function (c, on) { if (on === undefined) on = s.indexOf(c) < 0; if (on) this.add(c); else this.remove(c); return on; },
    all: function () { return s.slice(); }
  };
}
function el(tag, classes, attrs) {
  var e = { tagName: tag, classList: cls(classes), attrs: attrs || {}, children: [], parentNode: null, listeners: {}, scrolled: 0, hidden: false,
    getAttribute: function (k) { return k in e.attrs ? e.attrs[k] : null; },
    setAttribute: function (k, v) { e.attrs[k] = String(v); },
    addEventListener: function (t, fn) { (e.listeners[t] = e.listeners[t] || []).push(fn); },
    appendChild: function (c) { c.parentNode = e; e.children.push(c); return c; },
    insertBefore: function (c, ref) { c.parentNode = e; var i = e.children.indexOf(ref); e.children.splice(i < 0 ? e.children.length : i, 0, c); return c; },
    removeChild: function (c) { e.children = e.children.filter(function (x) { return x !== c; }); c.parentNode = null; return c; },
    scrollIntoView: function () { e.scrolled++; },
    querySelector: function (s) { return e.querySelectorAll(s)[0] || null; },
    querySelectorAll: function (s) { var out = []; walk(e, function (d) { if (d !== e && match(d, s)) out.push(d); }); return out; },
    closest: function (s) { var d = e; while (d) { if (match(d, s)) return d; d = d.parentNode; } return null; }
  };
  return e;
}
function walk(e, fn) { fn(e); e.children.forEach(function (c) { walk(c, fn); }); }
/* Just the selectors the scripts use: ".a.b", ".a .b.c[data-x]", ".a[data-x=\"y\"]", "h3", "#id". Anything else matches nothing. */
function match(e, sel) {
  var parts = sel.trim().split(/\s+/), last = parts.pop();
  if (!one(e, last)) return false;
  var up = e.parentNode;
  for (var i = parts.length - 1; i >= 0; i--) { while (up && !one(up, parts[i])) up = up.parentNode; if (!up) return false; up = up.parentNode; }
  return true;
}
function one(e, s) {
  var m = /^([a-z0-9]*)((?:\.[\w-]+)*)((?:\[[^\]]+\])*)$/i.exec(s);
  if (!m) return false;
  if (m[1] && e.tagName !== m[1]) return false;
  var cs = m[2].split('.').filter(Boolean);
  for (var i = 0; i < cs.length; i++) if (!e.classList.contains(cs[i])) return false;
  var as = m[3].match(/\[[^\]]+\]/g) || [];
  for (var j = 0; j < as.length; j++) {
    var a = /^\[([\w-]+)(?:=["']?([^"'\]]*)["']?)?\]$/.exec(as[j]); if (!a) return false;
    var v = e.getAttribute(a[1]); if (v === null) return false; if (a[2] !== undefined && v !== a[2]) return false;
  }
  return true;
}

/* The editor's page: Basics and Art and audio side by side, then the other sections; the last four are "adv" ones,
   which used to start folded, and the wide editor used to show one tab at a time. */
var NAMES = [['media', 'simple'], ['basics', 'simple'], ['people', 'simple'], ['publishing', 'simple'], ['release', 'simple'], ['chart', 'simple'], ['codes', 'adv'], ['story', 'adv'], ['money', 'adv'], ['versions', 'adv']];
function page(on, extra) {
  var ed = el('div', ['songpress', 'sp-app', 'sp-editor'], { id: 'spe' });
  var lay = ed.appendChild(el('div', ['spe-layout']));
  var panels = lay.appendChild(el('div', ['spe-panels'], { 'data-on': on || 'basics' }));
  var form = panels.appendChild(el('form', ['spe-form'], { id: 'spe-form' }));
  var hero = form.appendChild(el('div', ['spe-hero']));
  NAMES.forEach(function (x, i) {
    var p = el('section', ['spe-panel', x[1]].concat(extra && extra[x[0]] ? extra[x[0]] : []), { 'data-panel': x[0] });
    p.appendChild(el('h3', [])).textContent = x[0];
    (i < 2 ? hero : form).appendChild(p);
  });
  return ed;
}
function shown(ed) {
  return ed.querySelectorAll('.spe-panel').filter(function (p) { return !p.classList.contains('closed') && !p.classList.contains('spe-off'); }).map(function (p) { return p.getAttribute('data-panel'); });
}
var ALL = NAMES.map(function (x) { return x[0]; });
function win(ed) {
  var removed = [];
  var doc = { getElementById: function (id) { return id === 'spe' ? ed : ed.querySelector('#' + id); }, querySelector: function (s) { return ed.querySelector(s); }, querySelectorAll: function (s) { return ed.querySelectorAll(s); },
    createElement: function (t) { return el(t, []); }, addEventListener: function () {}, body: el('body', []) };
  var w = { document: doc, sessionStorage: { getItem: function () { return 'release'; }, setItem: function () {}, removeItem: function (k) { removed.push(k); } },
    FormData: function () { this.append = function () {}; }, fetch: function () { return new Promise(function () {}); }, Event: function (t) { this.type = t; }, removed: removed,
    setTimeout: setTimeout, clearTimeout: clearTimeout, console: console };
  w.window = w;
  return w;
}
function nm(p) { return p ? p.getAttribute('data-panel') : null; }
function run(code, w) { vm.runInNewContext(code, w); }

/* ---------- the module on its own ---------- */
var ed = page('basics', { codes: ['closed'], story: ['closed'], release: ['spe-off'] });
ed.classList.add('spe-tabbed');
ed.children[0].insertBefore(el('div', ['spe-tabbar']), ed.children[0].children[0]);
check('nothing to scroll to on Basics', nm(X.open(ed)), null);
check('every section shows', shown(ed), ALL);
check('tab bar gone', ed.querySelectorAll('.spe-tabbar').length, 0);
check('not tabbed', ed.classList.contains('spe-tabbed'), false);
check('Versions asked for: that section', nm(X.open(page('versions'))), 'versions');
check('Art and audio asked for: stays at the top', nm(X.open(page('media'))), null);
check('unknown section: stays at the top', nm(X.open(page('lyrics'))), null);
check('odd characters are dropped, not used in a selector', nm(X.open(page('versions"]'))), 'versions');
check('no editor: nothing happens', nm(X.open(null)), null);

/* ---------- the real scripts on a pretend page ---------- */
check('editor script has no tabs', /spe-tabbar|spe-tabbed|spe-off|"closed"/.test(S.editor), false);
check('sections script present', S.sections.indexOf('editor-sections') > -1 || S.sections.indexOf('one page') > -1, true);
var e2 = page('basics'), w2 = win(e2);
run('var CFG={};' + body(S.editor), w2);
run(body(S.sections), w2);
check('after the editor runs: every section shows', shown(e2), ALL);
check('after the editor runs: no tab bar', e2.querySelectorAll('.spe-tabbar').length, 0);
check('after the editor runs: nothing scrolled', e2.querySelectorAll('.spe-panel').map(function (p) { return p.scrolled; }).reduce(function (a, b) { return a + b; }, 0), 0);
check('a last tab remembered from before does not hide anything', shown(e2).length, ALL.length);
check('old last-tab memory cleared', w2.removed, ['spe-tab']);
var e3 = page('story'), w3 = win(e3);
run('var CFG={};' + body(S.editor), w3);
run(body(S.sections), w3);
check('opened for Story and notes: every section shows', shown(e3), ALL);
check('opened for Story and notes: scrolled there once', e3.querySelector('.spe-panel[data-panel="story"]').scrolled, 1);
run(body(S.sections), w3);
check('running twice: still every section', shown(e3), ALL);

/* The serial number's Change button (Managers) opens Versions and goes to the new number box; no tab to click now. */
check('serial Change button no longer looks for a tab', /spe-tabbar/.test(require('fs').readFileSync(path.join(__dirname, '..', 'includes', 'class-editor.php'), 'utf8')), false);

console.log((n - bad) + '/' + n + ' editor sections checks passed');
if (bad) process.exit(1);
