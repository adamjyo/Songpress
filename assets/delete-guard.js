/* Delete buttons in the works editor (forms with class spe-del), and Delete selected on the Works list (bulk).
   A delete first takes a full backup, which can take half a minute on a big catalog, so the button must show
   that the delete is under way and must not reset or accept more clicks while it runs.
   Forms with data-confirm="2" need a second click within four seconds (the trash icon in the top bar, and Delete in Versions).
   Texts come from the form: data-again (the "click again" label) and data-busy-text (shown while deleting). */
(function (root) {
  'use strict';
  var WAIT = 4000;

  function label(b) { return (b.querySelector && b.querySelector('.spe-delt')) || b; }

  function remember(b) {
    var t = label(b);
    if (b.dataset.text0 === undefined) { b.dataset.text0 = t.textContent || ''; b.dataset.hid0 = t.hidden ? '1' : ''; }
  }

  function show(b, txt) { var t = label(b); t.textContent = txt; t.hidden = false; }

  function reset(form, timers) {
    var b = form.querySelector('button');
    timers = timers || root;
    if (form.spDelTimer) { timers.clearTimeout(form.spDelTimer); form.spDelTimer = null; }
    form.dataset.busy = '';
    if (!b) return;
    b.dataset.armed = '';
    b.classList.remove('armed');
    b.classList.remove('busy');
    b.removeAttribute('aria-disabled');
    if (b.dataset.text0 !== undefined) { var t = label(b); t.textContent = b.dataset.text0; t.hidden = b.dataset.hid0 === '1'; }
  }

  /* Called on submit. Returns true to let the form go to the server, false to hold it. */
  function guard(form, timers) {
    var b = form.querySelector('button');
    timers = timers || root;
    if (!b) return true;
    if (form.dataset.busy === '1') return false; // already deleting: a second request would only wait behind the first
    remember(b);
    if (form.dataset.confirm === '2' && b.dataset.armed !== '1') {
      b.dataset.armed = '1';
      b.classList.add('armed');
      show(b, form.dataset.again || 'Click again to delete');
      form.spDelTimer = timers.setTimeout(function () { form.spDelTimer = null; if (form.dataset.busy !== '1') reset(form, timers); }, WAIT);
      return false;
    }
    if (form.spDelTimer) { timers.clearTimeout(form.spDelTimer); form.spDelTimer = null; }
    form.dataset.busy = '1';
    b.dataset.armed = '';
    b.classList.add('armed');
    b.classList.add('busy');
    b.setAttribute('aria-disabled', 'true');
    show(b, form.dataset.busyText || 'Deleting…');
    if (root) root.spDeleting = true; // the editor's autosave skips its last save as the page leaves
    return true;
  }

  /* Delete selected on the Works list: one button for all the ticked songs, next to Apply in the same form.
     The first click says how many songs would go, the second deletes them. Only clicks (or Space) count: Enter never deletes.
     The second half of a double-click is not a second click. picked(n) is called whenever the ticks change. */
  function bulk(b, timers, clock) {
    var n = 0, since = 0;
    var f = { dataset: { confirm: '2', busyText: b.dataset.busyText }, querySelector: function () { return b; } };
    clock = clock || Date.now;
    function click(e) {
      if (!n || (b.dataset.armed === '1' && clock() - since < 400)) { e.preventDefault(); return; }
      if (b.dataset.armed !== '1') since = clock();
      f.dataset.again = n === 1 ? b.dataset.one : String(b.dataset.many).replace('%d', n);
      if (!guard(f, timers)) e.preventDefault();
    }
    b.addEventListener('click', click);
    b.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    return {
      picked: function (c) { n = c; if (f.dataset.busy !== '1') reset(f, timers); },
      back: function () { reset(f, timers); }
    };
  }

  var api = { guard: guard, reset: reset, bulk: bulk, WAIT: WAIT };
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }
  if (!root || !root.document || root.SPDeleteGuard) return;
  root.SPDeleteGuard = api;
  var bulks = [];
  api.bulk = function (b) { var x = bulk(b, root); bulks.push(x); return x; };
  root.document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || !f.classList || !f.classList.contains('spe-del')) return;
    if (!guard(f, root)) e.preventDefault();
  });
  root.addEventListener('pageshow', function (e) { // back from the next page: buttons work again
    if (!e.persisted) return;
    root.spDeleting = false;
    [].forEach.call(root.document.querySelectorAll('form.spe-del'), function (f) { reset(f, root); });
    bulks.forEach(function (x) { x.back(); });
  });
})(typeof window !== 'undefined' ? window : null);
