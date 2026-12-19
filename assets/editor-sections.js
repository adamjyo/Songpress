/* The works editor shows every section on one page: no tabs to switch between and no folded sections to open.
   (From 0.72.271 to 0.72.310 the wide editor showed one tab at a time; before that the lower sections started folded.)
   This only makes sure every section shows, and when the page is opened for one section (data-on on .spe-panels,
   from sp_tab), it scrolls that section into view. Inlined by Songpress_Editor::sections_script() after the
   editor; safe to run more than once. */
(function (root) {
  'use strict';

  /* Opens every section of the editor at `ed`. Returns the section that was asked for (to scroll to), or null. */
  function open(ed) {
    if (!ed || !ed.querySelectorAll) return null;
    if (ed.classList) ed.classList.remove('spe-tabbed');
    [].forEach.call(ed.querySelectorAll('.spe-tabbar'), function (b) { if (b.parentNode) b.parentNode.removeChild(b); });
    [].forEach.call(ed.querySelectorAll('.spe-panel'), function (p) { p.classList.remove('closed'); p.classList.remove('spe-off'); });
    var panels = ed.querySelector('.spe-panels'), want = panels && panels.getAttribute ? (panels.getAttribute('data-on') || '') : '';
    if (!want || want === 'basics' || want === 'media') return null; // Basics is at the top already
    var p = ed.querySelector('.spe-panel[data-panel="' + String(want).replace(/[^a-z0-9_-]/gi, '') + '"]');
    return p || null;
  }

  var api = { open: open };
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }
  if (!root || !root.document) return;
  try { root.sessionStorage.removeItem('spe-tab'); } catch (e) {} // the last tab used, no longer needed
  var p = open(root.document.getElementById('spe'));
  if (p && p.scrollIntoView) p.scrollIntoView({ block: 'start' });
})(typeof window !== 'undefined' ? window : null);
