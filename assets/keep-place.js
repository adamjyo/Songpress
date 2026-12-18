/* The Works list keeps your place. Opening a work from the list files where the list was; coming back to that same list
   (Back to Works in the editor, or the work's own page) puts it there again, with the work you were on briefly marked.
   "The same list" is the list the server says it showed (data-sp-list on ul.songpress-list: search, filters, sort, page),
   not its address, because Previous / Next and a delete in the editor add the remembered sort to the address.
   Moving through works in the editor (Previous / Next, or the next work after a delete) updates which work you were on,
   so the list comes back with that work's row where the first one was. The place is kept for this tab (sessionStorage)
   and used once.
   Inline in the list (no attribute) and in the editor (data-sp-work="ID" on the script tag). */
(function (root) {
  'use strict';
  var K = 'sp_listpos', DAY = 864e5;

  function listKey(list, path) { return (path || '') + '|' + ((list && list.getAttribute && list.getAttribute('data-sp-list')) || ''); }
  function workId(href) { var m = /[?&]sp_(?:song|edit)=(\d+)/.exec(href || ''); return m ? m[1] : ''; }
  function load(store) { try { return JSON.parse(store.getItem(K) || 'null'); } catch (e) { return null; } }
  function keep(store, s) { try { store.setItem(K, JSON.stringify(s)); } catch (e) {} }

  /* A work was opened from the list: k the list, y the page's scroll, top where that work's row stood in the window. */
  function filed(store, k, y, id, top, now) { keep(store, { k: k, y: y, id: String(id), cur: String(id), top: top, t: now }); }

  /* The editor is showing work id: that is the row to come back to. Only a place already filed is updated. */
  function opened(store, id, now) { var s = load(store); if (!s || !id) return; s.cur = String(id); s.t = now; keep(store, s); }

  /* Coming back to list k: the filed place, used up, or null when it was filed for another list or long ago. */
  function take(store, k, now) {
    var s = load(store);
    if (!s || s.k !== k || !(now - s.t <= DAY)) return null;
    try { store.removeItem(K); } catch (e) {}
    return s;
  }

  /* Where to scroll: put the row of the work you were on where the opened row stood; without that row, the old scroll. */
  function target(s, rowTop, scrollY) {
    if (rowTop === null || rowTop === undefined || typeof s.top !== 'number') return s.y || 0;
    return Math.max(0, Math.round(scrollY + rowTop - s.top));
  }

  function rowFor(doc, id) {
    if (!id) return null;
    var all = doc.querySelectorAll('.songpress-list a[href*="sp_song=' + id + '"],.songpress-list a[href*="sp_edit=' + id + '"]');
    for (var i = 0; i < all.length; i++) { if (workId(all[i].href) === String(id)) return all[i].closest('li') || all[i]; } // sp_song=1 is not sp_song=12
    return null;
  }

  function boot(win, script) {
    var doc = win.document, store;
    try { store = win.sessionStorage; } catch (e) { return; }
    if (!store) return;
    var work = script && script.getAttribute && script.getAttribute('data-sp-work');
    /* Every page adds the one listener again. A browser ignores the same listener added twice, and while a song plays the
       player bar swaps pages in place and takes away the listeners the old page added, this one included. */
    api.win = win; api.store = store;
    if (!api.click) api.click = function (e) {
      var w = api.win, a = e.target && e.target.closest && e.target.closest('a[href]'), list = a && a.closest('.songpress-list');
      if (!list) return;
      var id = workId(a.href);
      if (!id) return;
      var r = a.closest('li') || a;
      filed(api.store, listKey(list, w.location.pathname), w.scrollY, id, r.getBoundingClientRect().top, Date.now());
    };
    doc.addEventListener('click', api.click, true);
    if (work) { opened(store, work, Date.now()); return; }
    var list = doc.querySelector('.songpress-list');
    if (!list) return;
    var s = take(store, listKey(list, win.location.pathname), Date.now());
    if (!s) return;
    var marked = false;
    function put() {
      var r = rowFor(doc, s.cur) || rowFor(doc, s.id);
      win.scrollTo(0, target(s, r ? r.getBoundingClientRect().top : null, win.scrollY));
      if (r && !marked && r.classList) { marked = true; r.classList.add('sp-was'); win.setTimeout(function () { r.classList.remove('sp-was'); }, 2500); }
    }
    put();
    if (win.requestAnimationFrame) win.requestAnimationFrame(put);
    win.setTimeout(put, 150);
    if (doc.readyState !== 'complete') win.addEventListener('load', put, { once: true }); // covers and fonts can still move the rows
  }

  var api = (root && root.SPKeepPlace) || { K: K, listKey: listKey, workId: workId, filed: filed, opened: opened, take: take, target: target, rowFor: rowFor, boot: boot };
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }
  if (!root || !root.document) return;
  root.SPKeepPlace = api;
  api.boot(root, root.document.currentScript);
})(typeof window !== 'undefined' ? window : null);
