/* The serial number box at the top of Basics, for Managers and Administrators: type a new number straight into it.
   It is saved on its own when you leave the box or press Enter, never by the autosave, so a number you are halfway
   through typing is never saved. Escape, or an empty box, puts the old number back. A number that is taken, or is not
   a serial, is refused with a message beside the box and the old number comes back. After a change the page is
   loaded again, because a new number can move the work into another family (its Versions list and heading change).
   Inlined by Songpress_Editor::serial_script() after the autosave script; safe to run more than once. */
(function (root) {
  'use strict';

  function clean(v) { return String(v == null ? '' : v).trim(); }

  /* What leaving the box should do: 'same' (nothing changed), 'empty' (put the old number back) or 'save'. */
  function plan(was, now) {
    now = clean(now);
    if (!now) return 'empty';
    return now === clean(was) ? 'same' : 'save';
  }

  /* Wires one serial box. env: { send(serial) -> Promise of the JSON answer, pending() -> true while the autosave still
     has changes to save, kick() asks the autosave to save now, later(fn, ms), reload(), say(text, bad), text: {...} }. */
  function bind(input, env) {
    if (!input || input.spSerialBound) return null;
    input.spSerialBound = true;
    var T = env.text || {}, was = clean(input.getAttribute('data-was') || input.value), busy = false;
    function say(t, bad) { if (env.say) env.say(t || '', !!bad); }
    function back(t) { input.value = was; say(t, !!t); }
    function commit() {
      if (busy) return;
      var p = plan(was, input.value);
      if (p !== 'save') { input.value = was; if (p === 'empty') say('', false); return; }
      var want = clean(input.value), tries = 0;
      busy = true;
      say(T.saving || 'Saving…', false);
      function go() {
        if (env.pending && env.pending() && tries < 40) { // let the rest of the work save first, so the reload loses nothing
          if (!tries && env.kick) env.kick();
          tries++;
          env.later(go, 250);
          return;
        }
        Promise.resolve(env.send(want)).then(function (j) {
          busy = false;
          if (j && j.success && j.data && j.data.serial) {
            var s = clean(j.data.serial);
            input.value = s;
            if (s === was) { say('', false); return; } // "12" for 0012: the same number
            was = s;
            input.setAttribute('data-was', s);
            say(T.saved || 'Saved', false);
            env.reload();
            return;
          }
          var m = (j && j.data && j.data.msg) || T.failed || 'Not saved.';
          if (j && j.data && j.data.serial) was = clean(j.data.serial);
          back(m);
        }, function () { busy = false; back(T.offline || 'Not saved. Check the connection and try again.'); });
      }
      go();
    }
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); commit(); }
      else if (e.key === 'Escape') { e.preventDefault(); back(''); }
    });
    input.addEventListener('change', commit);
    input.addEventListener('blur', commit);
    return { commit: commit, busy: function () { return busy; }, was: function () { return was; } };
  }

  var api = { plan: plan, bind: bind };
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }
  if (!root || !root.document || !root.fetch || !root.FormData) return;
  var d = root.document, input = d.getElementById('spe-serial'), f = d.getElementById('spe-form'), msg = d.getElementById('spe-serial-msg');
  if (!input || input.spSerialBound) return;
  var C = {};
  try { C = JSON.parse(input.getAttribute('data-sp') || '{}'); } catch (e) {}
  var autosaveUnsaved = f && f.spUnsaved, w;
  w = bind(input, {
    text: C,
    say: function (t, bad) { if (!msg) return; msg.textContent = t; msg.className = 'spe-serialmsg' + (bad ? ' bad' : ''); },
    pending: function () { return !!(autosaveUnsaved && autosaveUnsaved()); },
    kick: function () { try { f.dispatchEvent(new root.Event('submit', { cancelable: true })); } catch (e) {} },
    later: function (fn, ms) { root.setTimeout(fn, ms); },
    send: function (serial) {
      var b = new root.FormData();
      b.set('action', 'songpress_set_serial_ajax');
      b.set('_wpnonce', C.nonce || '');
      b.set('song_id', input.getAttribute('data-song') || '0');
      b.set('serial', serial);
      return root.fetch(C.ajax, { method: 'POST', body: b, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    },
    reload: function () { if (root.SPGO) root.SPGO(root.location.href, true); else root.location.reload(); } // in place while music plays
  });
  if (f && w) f.spUnsaved = function () { return w.busy() || !!(autosaveUnsaved && autosaveUnsaved()); }; // Previous / Next wait for it too
})(typeof window !== 'undefined' ? window : null);
