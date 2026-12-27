/* The note under an ISRC box in the works editor when another work already has that number. One ISRC belongs to one work, so
   the number is not saved, and the note says which work has it, with a link. Everything else on the page is saved as usual.
   The autosave (Songpress_Editor::autosave_script()) calls SPISRC.show() after every save with the numbers it left out, so
   the note goes by itself once a save takes the number, and at once when the number in the box is changed.
   Inlined by Songpress_Editor::isrc_script() before the autosave script; safe to run more than once. */
(function (root) {
  'use strict';

  function norm(v) { return String(v == null ? '' : v).toUpperCase().replace(/[^A-Z0-9]/g, ''); } // as Songpress_Isrc::norm()

  function clear(input) {
    var m = input.closest('label').querySelector('.spe-isrcmsg');
    if (m) m.parentNode.removeChild(m);
    if (input.getAttribute('aria-invalid')) input.setAttribute('aria-invalid', 'false');
  }

  function add(input, row, T) {
    var d = input.ownerDocument, m = d.createElement('small'), link = /^https?:\/\//.test(row.url || ''), w = d.createElement(link ? 'a' : 'b');
    function put(t) { var s = d.createElement('span'); s.textContent = t; m.appendChild(s); }
    m.className = 'spe-serialmsg bad spe-isrcmsg';
    m.setAttribute('role', 'alert');
    w.textContent = row.work || '';
    if (link) w.setAttribute('href', row.url);
    put(T.taken + ' ');
    m.appendChild(w);
    put('.' + (row.kept ? ' ' + T.kept + ' ' + row.kept + '.' : ''));
    input.closest('label').appendChild(m);
    input.setAttribute('aria-invalid', 'true');
    if (input.spIsrcBound) return;
    input.spIsrcBound = true;
    input.addEventListener('input', function () { clear(input); });
  }

  /* form: the works editor's form; taken: the numbers the save left out, as { code, work, url, kept }; T: the words. */
  function show(form, taken, T) {
    [].forEach.call(form.querySelectorAll('input[name^="codes[isrc"]'), function (i) {
      if (!/\[value\]$/.test(i.name)) return;
      clear(i);
      var c = norm(i.value), row = c && (taken || []).filter(function (r) { return norm(r.code) === c; })[0];
      if (row) add(i, row, T);
    });
  }

  if (typeof module === 'object' && module.exports) { module.exports = { show: show }; return; }
  if (!root || !root.document) return;
  var me = root.document.currentScript, T = {};
  try { T = JSON.parse((me && me.getAttribute('data-sp-isrc')) || '{}'); } catch (e) {}
  root.SPISRC = { show: function (form, taken) { show(form, taken, T); } };
})(typeof window !== 'undefined' ? window : null);
