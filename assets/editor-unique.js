/* The Unique tick beside a version's Release heading. It is saved on its own, never by the autosave: first anything still
   being typed is saved, then the tick, then the page is shown again (in place while music plays) with the version's own
   boxes open or greyed. Unticking asks first, because the version then takes its original's words again. If anything goes
   wrong the tick goes back to what is saved, with a line beside it saying so.
   Inlined by Songpress_Editor::unique_script() after the serial box's script; safe to run more than once. */
(function (root) {
  'use strict';
  var TRIES = 40, WAIT = 250; // up to ten seconds for the autosave to finish

  /* Wires one tick. env: { send(on) -> Promise of the JSON answer, ask(text) -> bool, pending() -> true while the autosave
     still has changes to save, refused() -> true while an ISRC that could not be saved is on the page, kick() asks it to save now, later(fn, ms), revision(n), reload(), say(text, bad), text: {...} }. */
  function bind(box, env) {
    if (!box || box.spUniqueBound) return null;
    box.spUniqueBound = true;
    var T = env.text || {}, was = !!box.checked, busy = false;
    function back(t) { busy = false; box.disabled = false; box.checked = was; env.say(t || '', !!t); }
    function settled(done, late) { // done() once the autosave has nothing left, late() if it never gets there
      var tries = 0;
      (function look() {
        if (!env.pending()) { done(); return; }
        if (tries >= TRIES) { late(); return; }
        if (!tries) env.kick();
        tries++;
        env.later(look, WAIT);
      })();
    }
    function change() {
      if (busy) { box.checked = !box.checked; return; }
      var want = !!box.checked;
      if (want === was) return;
      if (!want && !env.ask(T.ask || '')) { back(''); return; }
      busy = true;
      box.disabled = true;
      env.say(T.saving || 'Saving…', false);
      settled(function () {
        Promise.resolve(env.send(want)).then(function (j) {
          if (!j || !j.success || !j.data) { back((j && j.data && j.data.msg) || T.failed || 'Not changed. Try again.'); return; }
          was = !!j.data.unique;
          box.checked = was;
          env.revision(j.data.revision); // so something typed in this moment still saves
          function stay() { back(T.stuck || 'Saved. Some typing is not saved yet, so this page was left as it is.'); }
          settled(function () { if (env.refused()) { stay(); return; } busy = false; env.reload(); }, stay); // never load the page over unsaved typing, or over an ISRC that was turned away
        }, function () { back(T.failed || 'Not changed. Try again.'); });
      }, function () { back(T.wait || 'Not changed: your last edits are still saving. Try again in a moment.'); });
    }
    box.addEventListener('change', change);
    return { change: change, busy: function () { return busy; } };
  }

  var api = { bind: bind };
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }
  if (!root || !root.document || !root.fetch || !root.FormData) return;
  var d = root.document, box = d.getElementById('spe-unique'), f = d.getElementById('spe-form'), msg = d.getElementById('spe-unique-msg');
  if (!box || box.spUniqueBound) return;
  var C = {};
  try { C = JSON.parse(box.getAttribute('data-sp') || '{}'); } catch (e) {}
  var unsaved = f && f.spUnsaved;
  var w = bind(box, {
    text: C,
    ask: function (t) { return root.confirm(t); },
    say: function (t, bad) { if (msg) { msg.textContent = t; msg.className = 'spe-uniqmsg' + (bad ? ' bad' : ''); } },
    pending: function () { return !!(unsaved && unsaved()); },
    refused: function () { return !!(f && f.querySelector('.spe-isrcmsg')); },
    kick: function () { try { f.dispatchEvent(new root.Event('submit', { cancelable: true })); } catch (e) {} },
    later: function (fn, ms) { root.setTimeout(fn, ms); },
    revision: function (n) { if (f && f.elements.revision && n) f.elements.revision.value = n; },
    send: function (on) {
      var b = new root.FormData();
      b.set('action', 'songpress_unique_ajax');
      b.set('_wpnonce', C.nonce || '');
      b.set('song_id', C.song || '0');
      if (on) b.set('unique', '1');
      return root.fetch(C.ajax, { method: 'POST', body: b, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    },
    reload: function () { if (root.SPGO) root.SPGO(root.location.href, true); else root.location.reload(); } // in place while music plays
  });
  if (f && w) f.spUnsaved = function () { return w.busy() || !!(unsaved && unsaved()); }; // Previous / Next wait for it too
})(typeof window !== 'undefined' ? window : null);
