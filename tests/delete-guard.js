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

// The Delete button in Versions sits in a row with Add a version and Duplicate version: two clicks, and it says what the second one does
(function () {
  var c = clock(), again = 'Click again to delete. This cannot be undone.', b = button(false, 'Delete'), f = form(b, { confirm: '2', again: again, busyText: 'Deleting…' });
  check('one click only asks', [G.guard(f, c), b.textContent, b.classList.contains('armed')], [false, again, true]);
  c.pass(4001);
  check('after four seconds it is plain again', [b.textContent, b.classList.contains('armed')], ['Delete', false]);
  check('so the next click asks again', G.guard(f, c), false);
  check('the second click sends the delete', G.guard(f, c), true);
  check('its words change while deleting', [b.textContent, b.classList.contains('busy')], ['Deleting…', true]);
  check('a second click sends nothing', G.guard(f, c), false);
  G.reset(f, c);
  check('its words come back', [b.textContent, f.dataset.busy], ['Delete', '']);
})();

// Every delete button the editor prints asks twice
(function () {
  var forms = require('fs').readFileSync(require('path').join(__dirname, '../includes/class-editor.php'), 'utf8').match(/<form method="post" class="[^"]*\bspe-del"[^>]*>?/g) || [];
  check('the editor has two delete forms, and both take two clicks', forms.map(function (t) { return t.indexOf('data-confirm="2"') > -1; }), [true, true]);
})();

// Delete selected on the Works list: one button for every ticked song
(function () {
  var c = clock(), now = 0, on = {}, b = button(false, 'Delete selected');
  b.dataset = { one: 'Click again to delete 1 song', many: 'Click again to delete %d songs', busyText: 'Deleting…' };
  b.addEventListener = function (k, fn) { on[k] = fn; };
  var d = G.bulk(b, c, function () { return now; });
  function press(ms) { var held = false; now += ms; c.pass(ms); on.click({ preventDefault: function () { held = true; } }); return held ? 'held' : 'sent'; }
  function key(k) { var held = false; on.keydown({ key: k, preventDefault: function () { held = true; } }); return held; }
  check('bulk: nothing ticked, nothing happens', [press(0), b.textContent], ['held', 'Delete selected']);
  d.picked(33);
  check('bulk: the first click says how many', [press(0), b.textContent, b.classList.contains('armed')], ['held', 'Click again to delete 33 songs', true]);
  check('bulk: the second half of a double-click does not delete', press(150), 'held');
  check('bulk: the second click deletes', [press(800), b.textContent], ['sent', 'Deleting…']);
  check('bulk: more clicks send nothing more', press(800), 'held');
  d.picked(32);
  check('bulk: ticks changed while deleting do not bring it back', [b.textContent, press(800)], ['Deleting…', 'held']);
  d.back(); d.picked(1);
  check('bulk: one song', [press(800), b.textContent], ['held', 'Click again to delete 1 song']);
  d.picked(2);
  check('bulk: other ticks, and it starts over', [b.textContent, press(800), b.textContent], ['Delete selected', 'held', 'Click again to delete 2 songs']);
  c.pass(4001);
  check('bulk: after four seconds too', [b.textContent, press(0)], ['Delete selected', 'held']);
  check('bulk: Enter never deletes', [key('Enter'), key(' ')], [true, false]);
})();

// A form with no button is left alone
check('no button: the form is not held', G.guard({ dataset: {}, querySelector: function () { return null; } }, clock()), true);

console.log(bad ? bad + ' of ' + n + ' checks failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
