/* SongPress section palette: chips for Verse 1, Verse 2, Chorus, Bridge, Verse 3, Refrain, New column and New page that
   can be dragged into a ChordPro box, or tapped to go in at the cursor (that is how it works on a phone). Selected lines
   are wrapped in the section. A section always lands on whole lines: dropped in the middle of a line, it goes above or
   below that line, whichever is nearer.
   The tags are the official ChordPro ones that CCLI SongSelect's ChordPro files are read with: labelled sections such as
   {start_of_verse: Verse 1} … {end_of_verse}, {start_of_chorus: Chorus}, {start_of_bridge: Bridge}, {column_break} and
   {new_page}. ChordPro has no refrain section, so Refrain is a verse labelled Refrain, which every ChordPro reader shows.
   Works in the browser (window.SPSections) and in node for the tests (module.exports). */
(function (root) {
  'use strict';

  var ITEMS = [
    { id: 'verse1', label: 'Verse 1', start: '{start_of_verse: Verse 1}', end: '{end_of_verse}' },
    { id: 'verse2', label: 'Verse 2', start: '{start_of_verse: Verse 2}', end: '{end_of_verse}' },
    { id: 'chorus', label: 'Chorus', start: '{start_of_chorus: Chorus}', end: '{end_of_chorus}' },
    { id: 'bridge', label: 'Bridge', start: '{start_of_bridge: Bridge}', end: '{end_of_bridge}' },
    { id: 'verse3', label: 'Verse 3', start: '{start_of_verse: Verse 3}', end: '{end_of_verse}' },
    { id: 'refrain', label: 'Refrain', start: '{start_of_verse: Refrain}', end: '{end_of_verse}' },
    { id: 'column', label: 'New column', start: '{column_break}', end: '' },
    { id: 'page', label: 'New page', start: '{new_page}', end: '' }
  ];
  function item(id) { for (var i = 0; i < ITEMS.length; i++) if (ITEMS[i].id === id) return ITEMS[i]; return null; }

  /* the text an item puts in: a section with an empty line to type in (or the lines it wraps), or a single break line */
  function block(it, inner) {
    if (!it.end) return it.start + '\n';
    inner = String(inner || '').replace(/\r\n?/g, '\n').replace(/\n+$/, '');
    return it.start + '\n' + inner + '\n' + it.end + '\n';
  }

  /* where on whole lines a position lands: the start of its line, or the start of the next line, whichever is nearer */
  function snap(text, pos) {
    pos = Math.max(0, Math.min(text.length, pos | 0));
    var ls = text.lastIndexOf('\n', pos - 1) + 1, le = text.indexOf('\n', pos);
    if (le < 0) le = text.length;
    if (pos === ls) return ls;
    return pos - ls <= le - pos ? ls : (le < text.length ? le + 1 : le);
  }

  /* put an item into text at pos (or around the selection a..b). Returns { text, caret }: the caret goes on the empty line
     inside a new section, or after what was put in. */
  function place(text, it, a, b) {
    text = String(text || '');
    if (b === undefined) b = a;
    var lo = Math.min(a, b), hi = Math.max(a, b), wrap = it.end && hi > lo && text.slice(lo, hi).trim() !== '';
    var p, q, inner = '';
    if (wrap) {
      p = text.lastIndexOf('\n', lo - 1) + 1; /* whole lines of the selection */
      if (text.charAt(hi - 1) === '\n') q = hi;
      else { q = text.indexOf('\n', hi); q = q < 0 ? text.length : q + 1; }
      inner = text.slice(p, q);
    } else { p = snap(text, a); q = p; }
    var pre = text.slice(0, p), post = text.slice(q), ins = block(it, inner), lead = '', trail = '';
    if (pre !== '' && pre.charAt(pre.length - 1) !== '\n') lead = '\n'; /* at the end of a last line with no newline */
    if (it.end && pre.replace(/\n+$/, '') !== '' && !/\n\n$/.test(lead ? pre + lead : pre)) lead += '\n'; /* an empty line above a section */
    if (it.end && post !== '' && post.charAt(0) !== '\n') trail = '\n'; /* and below it */
    var out = pre + lead + ins + trail + post, caret;
    if (it.end && !wrap) caret = (pre + lead + it.start + '\n').length;
    else caret = (pre + lead + ins).length;
    return { text: out, caret: caret };
  }

  /* after the browser has dropped text into the box itself: where it went (the length of what before and after share) */
  function dropPoint(before, after) {
    var n = Math.min(before.length, after.length), i = 0;
    while (i < n && before.charAt(i) === after.charAt(i)) i++;
    return i;
  }

  var api = { ITEMS: ITEMS, item: item, block: block, snap: snap, place: place, dropPoint: dropPoint };

  /* the browser side: wire a palette (.sp-secpal) to its textarea */
  function attach(pal, ta) {
    if (!pal || !ta || pal.getAttribute('data-sp-on')) return;
    pal.setAttribute('data-sp-on', '1');
    var touched = false, drag = null;
    ta.addEventListener('focus', function () { touched = true; });
    function put(it, a, b, base) {
      var r = place(base === undefined ? ta.value : base, it, a, b);
      ta.value = r.text;
      try { ta.focus({ preventScroll: true }); } catch (e) { ta.focus(); }
      ta.setSelectionRange(r.caret, r.caret);
      ta.dispatchEvent(new Event('input', { bubbles: true }));
    }
    function tap(it) {
      if (!touched) { put(it, ta.value.length); return; } /* the box has not been used yet: add to the end */
      put(it, ta.selectionStart || 0, ta.selectionEnd || 0);
    }
    pal.addEventListener('click', function (e) {
      var c = e.target.closest && e.target.closest('[data-sec]'); if (!c) return;
      var it = item(c.getAttribute('data-sec')); if (it) tap(it);
    });
    pal.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      var c = e.target.closest && e.target.closest('[data-sec]'); if (!c) return;
      e.preventDefault();
      var it = item(c.getAttribute('data-sec')); if (it) tap(it);
    });
    pal.addEventListener('mousedown', function (e) { if (e.target.closest && e.target.closest('[data-sec]') && document.activeElement === ta) e.preventDefault(); }); /* keep the cursor where it is */
    pal.addEventListener('dragstart', function (e) {
      var c = e.target.closest && e.target.closest('[data-sec]'); if (!c) return;
      var it = item(c.getAttribute('data-sec')); if (!it) return;
      drag = { it: it, before: ta.value, text: block(it, '') };
      e.dataTransfer.effectAllowed = 'copy';
      e.dataTransfer.setData('text/plain', drag.text);
      try { e.dataTransfer.setData('application/x-songpress-section', it.id); } catch (x) {}
    });
    pal.addEventListener('dragend', function () { ta.classList.remove('sp-secpal-over'); setTimeout(function () { drag = null; }, 0); });
    ta.addEventListener('dragover', function (e) { if (!drag) return; e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; ta.classList.add('sp-secpal-over'); });
    ta.addEventListener('dragleave', function () { ta.classList.remove('sp-secpal-over'); });
    ta.addEventListener('drop', function () {
      ta.classList.remove('sp-secpal-over');
      if (!drag) return;
      var d = drag; drag = null;
      /* the browser puts the dragged text where the pointer is; then it is moved onto whole lines with the right gaps */
      setTimeout(function () {
        var at = ta.value === d.before ? (ta.selectionStart || 0) : dropPoint(d.before, ta.value);
        put(d.it, Math.min(at, d.before.length), undefined, d.before);
      }, 0);
    });
  }
  api.attach = attach;

  if (typeof module === 'object' && module.exports) module.exports = api;
  else if (root) root.SPSections = root.SPSections || api;
}(typeof window !== 'undefined' ? window : null));
