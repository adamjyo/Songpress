/* Checks for the editor's delete buttons (assets/delete-guard.js): two clicks on the trash icon, a "Deleting…" state
   that stays while the server takes its backup, no repeat requests, and a reset when you come back.
   Run: node tests/delete-guard.js */
'use strict';
var G = require('../assets/delete-guard.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
// a fake clock: timers run only when we say time has passed
function clock() {
  var now = 0, next = 1, q = {};
  return {
    setTimeout: function (fn, ms) { var id = next++; q[id] = { at: now + ms, fn: fn }; return id; },
    clearTimeout: function (id) { delete q[id]; },
    pass: function (ms) { now += ms; Object.keys(q).forEach(function (id) { if (q[id] && q[id].at <= now) { var f = q[id].fn; delete q[id]; f(); } }); },
    pending: function () { return Object.keys(q).length; }
  };
}
function classes() { var s = {}; return { add: function (c) { s[c] = 1; }, remove: function (c) { delete s[c]; }, contains: function (c) { return !!s[c]; }, list: function () { return Object.keys(s).sort(); } }; }
function button(withSpan, text) {
  var span = withSpan ? { textContent: 'Click again to delete', hidden: true } : null;
  var attrs = {};
  return {
    span: span, dataset: {}, classList: classes(), textContent: text || '',
    querySelector: function (sel) { return sel === '.spe-delt' ? span : null; },
    setAttribute: function (k, v) { attrs[k] = v; }, removeAttribute: function (k) { delete attrs[k]; }, attr: function (k) { return attrs[k]; }
  };
}
function form(b, data) { return { dataset: Object.assign({}, data), querySelector: function (sel) { return sel === 'button' ? b : null; } }; }

// The trash icon in the top bar: two clicks
(function () {
  var c = clock(), b = button(true), f = form(b, { confirm: '2', again: 'Click again to delete', busyText: 'Deleting… saving a backup first' });
  check('first click only arms', [G.guard(f, c), b.dataset.armed, b.span.hidden, b.span.textContent], [false, '1', false, 'Click again to delete']);
  c.pass(1000);
  check('second click within four seconds sends the delete', G.guard(f, c), true);
  check('the button says the delete is under way', [b.span.textContent, b.span.hidden, b.classList.list(), b.attr('aria-disabled')], ['Deleting… saving a backup first', false, ['armed', 'busy'], 'true']);
  c.pass(10000);
  check('it does not go back to a plain trash icon while the server works', [f.dataset.busy, b.span.hidden, b.span.textContent, b.classList.contains('busy')], ['1', false, 'Deleting… saving a backup first', true]);
  check('more clicks while deleting send nothing more', [G.guard(f, c), G.guard(f, c)], [false, false]);
  G.reset(f, c);
  check('coming back to the page makes it a plain button again', [f.dataset.busy, b.dataset.armed, b.span.hidden, b.span.textContent, b.classList.list(), b.attr('aria-disabled')], ['', '', true, 'Click again to delete', [], undefined]);
  check('and it needs two clicks again', G.guard(f, c), false);
})();

// Waiting too long between the two clicks
(function () {
  var c = clock(), b = button(true), f = form(b, { confirm: '2', busyText: 'Deleting…' });
  G.guard(f, c);
  c.pass(4001);
  check('after four seconds the trash icon is plain again', [b.dataset.armed, b.span.hidden, b.classList.list()], ['', true, []]);
  check('so the next click only arms it again', [G.guard(f, c), b.dataset.armed], [false, '1']);
  check('a timer is waiting', c.pending(), 1);
  G.guard(f, c);
  check('the second click stops the timer', c.pending(), 0);
})();

// The Delete button on the Versions tab: one click
(function () {
  var c = clock(), b = button(false, 'Delete this work'), f = form(b, { busyText: 'Deleting…' });
  check('one click sends the delete', G.guard(f, c), true);
  check('its words change while deleting', [b.textContent, b.classList.contains('busy')], ['Deleting…', true]);
  check('a second click sends nothing', G.guard(f, c), false);
  G.reset(f, c);
  check('its words come back', [b.textContent, f.dataset.busy], ['Delete this work', '']);
})();

// A form with no button is left alone
check('no button: the form is not held', G.guard({ dataset: {}, querySelector: function () { return null; } }, clock()), true);

console.log(bad ? bad + ' of ' + n + ' checks failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
