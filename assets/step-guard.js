/* Previous / Next in the works editor (Songpress_Steps::nav): leaving for another work asks first only while this work
   has changes that are not saved. The editor saves as you type, so its autosave knows what is still unsaved and says
   so through form.spUnsaved(); without autosave (a browser with no fetch), anything typed since the last Save counts.
   The arrows come before the form on the page, so the form is looked up when you click, not when this loads.
   The check runs before the player bar's page swap (capture phase), so Cancel really keeps you on the work.
   The question comes from the script tag's data-ask. Loaded inline after the arrows; safe to load more than once
   (the top of the editor is swapped in again after a new work's first save): one question per click. */
(function (root) {
  'use strict';

  function unsaved(form, typed) { return typeof form.spUnsaved === 'function' ? !!form.spUnsaved() : !!typed; }

  /* Called for a click. Returns false when the click must not go on (the person chose to stay). */
  function check(target, form, typed, ask) {
    var a = target && target.closest && target.closest('.spe-stepnav a');
    if (!a || !form || !unsaved(form, typed)) return true;
    return !!ask();
  }

  var api = { unsaved: unsaved, check: check };
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }
  if (!root || !root.document) return;
  var doc = root.document, me = doc.currentScript;
  var q = (me && me.getAttribute && me.getAttribute('data-ask')) || 'You have changes that are not saved. Leave without saving?';
  function formOf(e) { return e.target && e.target.closest ? e.target.closest('.spe-form') : null; }
  doc.addEventListener('input', function (e) { var f = formOf(e); if (f) f.spTyped = true; }, true);
  doc.addEventListener('submit', function (e) { var f = formOf(e); if (f) f.spTyped = false; }, true);
  doc.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.spStepChecked) return;
    e.spStepChecked = true;
    var f = doc.querySelector('.spe-form');
    if (!check(e.target, f, f && f.spTyped, function () { return root.confirm(q); })) e.preventDefault();
  }, true);
})(typeof window !== 'undefined' ? window : null);
