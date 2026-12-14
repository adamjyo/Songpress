/* SongPress Radio on the desktop: a music app laid out like a desktop music player.
   Player on top (transport, the display with the song and its progress, volume, Up Next), a sidebar with search, the library
   (Recent releases, Artists, Albums, All releases, Favorites) and the playlists, and the song table in the middle.
   It plays through the shared engine (player.js), the same one the phone's Radio and the desktop's bottom bar use. */
(function () {
  'use strict';
  var C = window.SP_RADIO, root = document.getElementById('sp-rdd'), SPP = window.SPP;
  if (!C || !root || !SPP) return;
  if (window.SPRDD_DESTROY) { try { window.SPRDD_DESTROY(); } catch (e) {} }
  SPP.cfg(C); SPP.add(C.tracks, C.st);
  var I = C.i, T = SPP.T, L = C.lists, Q = SPP.Q, au = SPP.au, alive = true, H = document.documentElement;
  H.classList.add('sp-rdd-on');

  /* ---------- helpers ---------- */
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  var P = {
    play: '<path d="M7 4l13 8-13 8z"/>', pause: '<path d="M6 4h4v16H6zM14 4h4v16h-4z"/>',
    next: '<path d="M4 5l9 7-9 7zM13 5l9 7-9 7z"/>', prev: '<path d="M20 5l-9 7 9 7zM11 5l-9 7 9 7z"/>',
    shuffle: '<path d="M16 3h5v5M4 20L21 3M21 16v5h-5M15 15l6 6M4 4l5 5"/>',
    repeat: '<path d="M17 2l4 4-4 4M3 11V9a3 3 0 013-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 01-3 3H3"/>',
    heart: '<path d="M20.8 5.6a5.2 5.2 0 00-7.4 0L12 7l-1.4-1.4a5.2 5.2 0 00-7.4 7.4L12 21.8l8.8-8.8a5.2 5.2 0 000-7.4z"/>',
    star: '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>',
    queue: '<path d="M4 6h12M4 12h12M4 18h8M18 15V5l3 1"/><circle cx="16" cy="18" r="2"/>',
    more: '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>', plus: '<path d="M12 5v14M5 12h14"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>', mic: '<path d="M12 3a3 3 0 00-3 3v6a3 3 0 006 0V6a3 3 0 00-3-3zM5 11a7 7 0 0014 0M12 18v3"/>',
    album: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2.5"/>', note: '<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>',
    list: '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>', grid: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    share: '<path d="M4 12v7a2 2 0 002 2h12a2 2 0 002-2v-7M16 6l-4-4-4 4M12 2v14"/>', x: '<path d="M6 6l12 12M18 6L6 18"/>', chev: '<path d="M9 5l7 7-7 7"/>',
    vol0: '<path d="M4 9v6h4l5 4V5L8 9z"/><path d="M17 9l4 6M21 9l-4 6"/>', vol1: '<path d="M4 9v6h4l5 4V5L8 9zM16 9a4 4 0 010 6"/>', vol2: '<path d="M4 9v6h4l5 4V5L8 9zM16 8a5 5 0 010 8M18.5 5a9 9 0 010 14"/>',
    radio: '<circle cx="12" cy="12" r="2"/><path d="M8 8a5.7 5.7 0 000 8M16 8a5.7 5.7 0 010 8M5 5a10 10 0 000 14M19 5a10 10 0 010 14"/>', link: '<path d="M10 14a5 5 0 007 0l3-3a5 5 0 00-7-7l-1 1M14 10a5 5 0 00-7 0l-3 3a5 5 0 007 7l1-1"/>'
  };
  function svg(n, size, fill) { return '<svg width="' + (size || 18) + '" height="' + (size || 18) + '" viewBox="0 0 24 24" fill="' + (fill || 'none') + '" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + P[n] + '</svg>'; }
  function ico(n, size, fill) { var s = el('span', 'ic'); s.innerHTML = svg(n, size, fill); return s; }
  function btn(cls, label, icon, size, fill) { var b = el('button', cls); b.type = 'button'; if (label) { b.setAttribute('aria-label', label); b.title = label; } if (icon) b.innerHTML = svg(icon, size, fill); return b; }
  function tbtn(cls, label, icon) { var b = el('button', cls); b.type = 'button'; if (icon) b.appendChild(ico(icon, 16, icon === 'play' ? 'currentColor' : 'none')); b.appendChild(document.createTextNode(label)); return b; }
  function fmt(t) { t = Math.max(0, Math.floor(t || 0)); return Math.floor(t / 60) + ':' + ('0' + (t % 60)).slice(-2); }
  function hue(id) { return (Math.abs(id) * 47) % 360; }
  function radioPost(d) { return SPP.post('songpress_radio', d, C.n); }
  var toast = SPP.toast, st = SPP.st;
  function byK(k) { for (var i = 0; i < L.length; i++) if (L[i].k === k) return L[i]; return null; }
  function count(n) { return n === 1 ? I.song1 : n + ' ' + I.songs; }
  function low(s) { return String(s || '').toLowerCase(); }
  function playable(id) { return !!(T[id] && T[id].s); }
  function allIds() { return Object.keys(T).map(Number).filter(function (id) { return id > 0 && playable(id); }); }
  function editable() { return L.filter(function (l) { return l.id && l.edit; }); }
  function art(id, cls) {
    var t = T[id], a = el('span', cls || 'rdd-art');
    if (t && t.a) { var im = document.createElement('img'); im.src = t.a; im.alt = ''; im.loading = 'lazy'; a.appendChild(im); }
    else { a.textContent = '♫'; a.style.background = 'hsl(' + hue(id) + ' 30% 28%)'; }
    return a;
  }
  function mosaic(ids, cls) {
    var c = el('span', 'rdd-mosaic ' + (cls || '')), with_art = ids.filter(function (id) { return T[id] && T[id].a; });
    if (with_art.length < 4) { if (with_art.length) c.appendChild(art(with_art[0], 'rdd-mo1')); else { c.classList.add('empty'); c.appendChild(ico('note', 40)); } return c; }
    c.classList.add('four'); with_art.slice(0, 4).forEach(function (id) { c.appendChild(art(id, 'rdd-mo')); }); return c;
  }
  function tile(icon, cls) { var c = el('span', 'rdd-mosaic rdd-tile ' + (cls || '')); c.appendChild(ico(icon, 64, icon === 'heart' ? 'currentColor' : 'none')); return c; }
  function copy(url) {
    if (navigator.clipboard) navigator.clipboard.writeText(url).then(function () { toast(I.copied); }, function () { window.prompt('', url); });
    else window.prompt('', url);
  }
  function mt(id) { var s = st(id), t = T[id] || {}; return { id: id, title: t.t, fav: s.fav, avg: s.avg, n: s.n, mine: s.mine, share: t.sh || '' }; }
  function go(u) { if (window.SPGO) window.SPGO(u); else location.href = u; }

  /* ---------- the frame ---------- */
  root.innerHTML = '';
  var body = el('div', 'rdd-body'), side = el('nav', 'rdd-side'), main = el('div', 'rdd-main'), next = el('aside', 'rdd-next');
  side.setAttribute('aria-label', I.radio); main.setAttribute('tabindex', '-1'); next.hidden = true; next.setAttribute('aria-label', I.queue);
  body.appendChild(side); body.appendChild(main); body.appendChild(next); root.appendChild(body);
  /* the player is the bar along the bottom, the same one every page has; its Up Next button opens the panel on the right here */
  function toggleNext(open) { if (open === '?') return !next.hidden; next.hidden = open === undefined ? !next.hidden : !open; if (!next.hidden) drawNext(); paint(); return !next.hidden; }
  window.SPRDD_NEXT = toggleNext;

  /* ---------- the sidebar ---------- */
  var view = { v: 'list', k: 'new' }, VK = 'sp_rdd_view', sort = { col: '', dir: 1 }, sel = 0;
  try { var kv = JSON.parse(localStorage.getItem(VK) || 'null'); if (kv && kv.v) view = kv; } catch (e) {}
  if (C.open) view = { v: 'list', k: C.open }; // opened from a shared link
  if (view.v === 'list' && !byK(view.k)) view = { v: 'list', k: 'new' };
  var sq = el('input', 'rdd-search'); sq.type = 'search'; sq.placeholder = I.searchlib || I.search; sq.setAttribute('aria-label', I.searchlib || I.search);
  var sqw = el('label', 'rdd-sq'); sqw.appendChild(ico('search', 14)); sqw.appendChild(sq);
  var sqT = 0;
  sq.addEventListener('input', function () { clearTimeout(sqT); sqT = setTimeout(function () { var q = sq.value.trim(); if (q) show({ v: 'search', q: q }, true); else if (view.v === 'search') show({ v: 'list', k: 'new' }); }, 140); });
  sq.addEventListener('keydown', function (e) { if (e.key === 'Escape') { sq.value = ''; if (view.v === 'search') show({ v: 'list', k: 'new' }); } else if (e.key === 'Enter') { var q = sq.value.trim(); if (q) show({ v: 'search', q: q }); } });
  var newForm = el('form', 'rdd-newpl'), newIn = el('input'); newIn.type = 'text'; newIn.maxLength = C.max; newIn.placeholder = I.name; newIn.setAttribute('aria-label', I.newpl); newForm.appendChild(newIn); newForm.hidden = true;
  newIn.addEventListener('keydown', function (e) { if (e.key === 'Escape') { newForm.hidden = true; newIn.value = ''; } });
  newIn.addEventListener('blur', function () { if (!newIn.value.trim()) newForm.hidden = true; });
  newForm.addEventListener('submit', function (e) { e.preventDefault(); var n = newIn.value.trim(); if (!n) return; newIn.disabled = true; createList(n).then(function (l) { newIn.disabled = false; newIn.value = ''; newForm.hidden = true; show({ v: 'list', k: l.k }); }).catch(function (er) { newIn.disabled = false; toast(er.message); }); });
  function createList(name, firstSong) {
    return radioPost({ op: 'create', name: name }).then(function (d) {
      var l = { k: 'p' + d.id, id: d.id, name: name, shared: 0, mine: true, by: '', edit: true, ids: [] }; L.push(l);
      if (firstSong) return addTo(l, firstSong).then(function () { return l; }); // one song or a list of them
      drawSide(); return l;
    });
  }
  function sItem(label, icon, v, extra) {
    var b = el('button', 'rdd-si'); b.type = 'button'; b.appendChild(ico(icon, 16, icon === 'heart' ? 'currentColor' : 'none')); b.appendChild(el('span', 'lb', label));
    if (extra) b.appendChild(extra);
    var on = view.v === v.v && (v.v !== 'list' || view.k === v.k); if (on) { b.classList.add('on'); b.setAttribute('aria-current', 'page'); }
    b.addEventListener('click', function () { sq.value = ''; show(v); });
    return b;
  }
  function drawSide() {
    side.innerHTML = ''; side.appendChild(sqw);
    var lib = el('div', 'rdd-sg'); lib.appendChild(el('h4', '', I.library || 'Library'));
    lib.appendChild(sItem(byK('new').name, 'clock', { v: 'list', k: 'new' }));
    lib.appendChild(sItem(I.artists || 'Artists', 'mic', { v: 'artists' }));
    lib.appendChild(sItem(I.albums || 'Albums', 'album', { v: 'albums' }));
    lib.appendChild(sItem(byK('all').name, 'note', { v: 'list', k: 'all' }));
    lib.appendChild(sItem(byK('fav').name, 'heart', { v: 'list', k: 'fav' }));
    side.appendChild(lib);
    var pls = el('div', 'rdd-sg'), h = el('h4', '', I.builtin), add = btn('rdd-sadd', I.newpl, 'plus', 14);
    add.addEventListener('click', function () { newForm.hidden = false; newIn.focus(); }); dropNew(add);
    h.appendChild(add); pls.appendChild(h);
    pls.appendChild(sItem(I.allpl || 'All Playlists', 'grid', { v: 'playlists' }));
    pls.appendChild(newForm);
    L.filter(function (l) { return l.id || l.link; }).sort(function (a, b) { return (b.mine ? 1 : 0) - (a.mine ? 1 : 0); }).forEach(function (l) {
      var it = sItem(l.name, 'list', { v: 'list', k: l.k }, l.shared ? ico('share', 12) : null);
      if (l.by) it.title = I.by + ' ' + l.by;
      if (l.id && l.edit) dropTarget(it, l);
      pls.appendChild(it);
    });
    side.appendChild(pls);
  }
  /* drag and drop into playlists: songs (one or several picked rows), albums, artists, playlists, Up Next and the song
     playing in the bottom bar can all be dragged onto a playlist in the sidebar or the grid, or onto "+" to start a new one */
  function dragging() { var d = window.SPDRAG; return d && d.ids && d.ids.length ? d : null; }
  var ghost = null;
  function dragSrc(node, get) {
    node.draggable = true;
    node.addEventListener('dragstart', function (e) {
      if (e.target !== node && e.target.closest && e.target.closest('[draggable="true"]') !== node) return;
      var d = get(); if (!d || !d.ids.length) { e.preventDefault(); return; }
      window.SPDRAG = d; node.classList.add('drag'); H.classList.add('rdd-dragging');
      try {
        e.dataTransfer.setData('text/plain', d.name || ''); e.dataTransfer.effectAllowed = 'copyMove';
        if (ghost) ghost.remove(); ghost = el('div', 'rdd-ghost'); ghost.appendChild(art(d.ids[0], 'rdd-gart')); ghost.appendChild(el('b', '', d.ids.length > 1 ? count(d.ids.length) : (d.name || '')));
        document.body.appendChild(ghost); e.dataTransfer.setDragImage(ghost, 18, 18);
      } catch (x) {}
    });
    node.addEventListener('dragend', function () { window.SPDRAG = null; node.classList.remove('drag'); H.classList.remove('rdd-dragging'); if (ghost) { ghost.remove(); ghost = null; } });
  }
  function dropOn(node, fn) {
    var n = 0;
    node.addEventListener('dragenter', function (e) { if (!dragging()) return; e.preventDefault(); n++; node.classList.add('drop'); });
    node.addEventListener('dragover', function (e) { if (!dragging()) return; e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; });
    node.addEventListener('dragleave', function () { if (--n <= 0) { n = 0; node.classList.remove('drop'); } });
    node.addEventListener('drop', function (e) { n = 0; node.classList.remove('drop'); var d = dragging(); if (!d) return; e.preventDefault(); e.stopPropagation(); window.SPDRAG = null; fn(d); });
  }
  function dropTarget(node, l) { dropOn(node, function (d) { addTo(l, d.ids); }); }
  function dropNew(node) { // a new playlist named after what was dropped, with those songs in it
    dropOn(node, function (d) { createList(String(d.name || I.newpl).slice(0, C.max || 80), d.ids).then(function (l) { show({ v: 'list', k: l.k }); }).catch(function (e) { toast(e.message); }); });
  }
  function addTo(l, ids) {
    ids = [].concat(ids).filter(function (id, i, a) { return T[id] && a.indexOf(id) === i; });
    var fresh = ids.filter(function (id) { return l.ids.indexOf(id) < 0; });
    if (!fresh.length) { toast((I.already || 'Already in') + ' ' + l.name); return Promise.resolve(); }
    var done = 0;
    return fresh.reduce(function (p, id) { return p.then(function () { return radioPost({ op: 'add', id: l.id, song: id }).then(function () { l.ids.push(id); done++; }); }); }, Promise.resolve())
      .catch(function (e) { toast(e.message); })
      .then(function () { if (!done) return; toast((I.addedto || 'Added to') + ' ' + l.name + (done > 1 ? ' · ' + count(done) : '')); drawSide(); if (view.v === 'list' && view.k === l.k) redraw(); else if (view.v === 'playlists') redraw(); });
  }

  /* ---------- views ---------- */
  function keep() { try { if (view.v !== 'search') localStorage.setItem(VK, JSON.stringify(view)); } catch (e) {} }
  function show(v, typing) { view = v; sort = { col: '', dir: 1 }; sel = 0; keep(); drawSide(); draw(); if (!typing) main.scrollTop = 0; }
  function redraw() { var y = main.scrollTop; draw(); main.scrollTop = y; }
  function draw() {
    main.innerHTML = ''; rowsById = {};
    if (view.v === 'list') { var l = byK(view.k); if (l) drawList(l); else { view = { v: 'list', k: 'new' }; drawList(byK('new')); } }
    else if (view.v === 'artists') drawGrid('artists');
    else if (view.v === 'albums') drawGrid('albums');
    else if (view.v === 'playlists') drawGrid('playlists');
    else if (view.v === 'artist' || view.v === 'album') drawGroup(view.v, view.name);
    else if (view.v === 'search') drawSearch(view.q);
    paint();
  }
  function head(o) { // the big header: art, kind, name, a line under it, and its buttons
    var h = el('header', 'rdd-head'); h.appendChild(o.art);
    if (o.ids && o.ids.length) dragSrc(o.art, function () { return { ids: o.ids.slice(), name: o.name || '' }; }); // drag the whole album, artist or list
    var tx = el('div', 'rdd-htx'); tx.appendChild(el('small', 'rdd-kind', o.kind || ''));
    tx.appendChild(o.title); if (o.sub) tx.appendChild(el('p', 'rdd-hsub', o.sub)); if (o.meta) tx.appendChild(el('p', 'rdd-hmeta', o.meta));
    var acts = el('div', 'rdd-hacts'); (o.acts || []).forEach(function (b) { if (b) acts.appendChild(b); }); tx.appendChild(acts);
    h.appendChild(tx); return h;
  }
  function playBtns(key, ids, name) {
    var pb = tbtn('rdd-btn pri', I.play, 'play'), sb = tbtn('rdd-btn', I.shuffle, 'shuffle');
    pb.disabled = sb.disabled = !ids.filter(playable).length;
    pb.addEventListener('click', function () { SPP.start(key, ids, 0, false, name); });
    sb.addEventListener('click', function () { SPP.start(key, ids, 0, true, name); });
    return [pb, sb];
  }
  function totalLine(ids) {
    var n = ids.length, sec = 0, all = true; ids.forEach(function (id) { var d = SPP.dur(id); if (d) sec += d; else all = false; });
    return count(n) + (all && n && sec ? ', ' + (sec >= 3600 ? Math.floor(sec / 3600) + ' ' + (I.hr || 'hr') + ' ' : '') + Math.round((sec % 3600) / 60) + ' ' + (I.min || 'min') : '');
  }

  function drawList(l) {
    var ids = l.ids.filter(function (id) { return T[id]; }), canEdit = !!(l.id && l.edit);
    var a = l.k === 'fav' ? tile('heart', 'fav') : l.k === 'new' ? tile('clock', 'new') : l.k === 'all' ? tile('note', 'all') : mosaic(ids);
    var t = el('h1', 'rdd-h1', l.name);
    if (canEdit) { t.classList.add('editable'); t.title = I.rename || I.name; t.addEventListener('click', function () { rename(l, t); }); }
    var sub = l.k === 'all' ? I.allsub : l.k === 'new' ? I.newsub : l.k === 'fav' ? I.favsub : (l.by ? I.by + ' ' + l.by : '');
    var acts = playBtns(l.k, ids, l.name);
    if (window.SPOffline && window.SPOffline.ok && l.k !== 'all') acts.push(window.SPOffline.button(function () { return l.ids.map(function (id) { var x = T[id]; return x && x.s ? { audio: x.s, page: x.u } : null; }).filter(Boolean); }, 'rdd-btn'));
    if (l.link) {
      var sv = tbtn('rdd-btn', I.savepl, 'plus');
      sv.addEventListener('click', function () {
        sv.disabled = true;
        radioPost({ op: 'save', tok: l.tok }).then(function (d) {
          var nl = byK('p' + d.id); if (!nl) { nl = { k: 'p' + d.id, id: d.id, name: d.name, shared: 0, mine: true, by: '', edit: true, ids: d.ids }; L.push(nl); }
          toast(I.saved); show({ v: 'list', k: nl.k });
        }).catch(function (e) { sv.disabled = false; toast(e.message); });
      });
      acts.push(sv);
    }
    if (l.id && (l.mine || canEdit)) { var mb = btn('rdd-btn rdd-round', I.more, 'more', 18, 'currentColor'); mb.addEventListener('click', function (e) { listMenu(l, e); }); acts.push(mb); }
    main.appendChild(head({ art: a, kind: l.id || l.link ? (I.playlist || 'Playlist') : (I.library || 'Library'), title: t, sub: sub, meta: totalLine(ids) + (l.shared ? ' · ' + I.sharedtag : ''), acts: acts, ids: ids, name: l.name }));
    if (!ids.length) main.appendChild(el('p', 'rdd-empty', canEdit ? I.emptyedit : (l.k === 'fav' ? I.emptyfav : I.empty)));
    else main.appendChild(table(ids, { key: l.k, name: l.name, list: l, reorder: canEdit }));
    if (canEdit) main.appendChild(picker(l));
  }
  function rename(l, h) {
    var inp = el('input', 'rdd-h1 rdd-rename'); inp.type = 'text'; inp.value = l.name; inp.maxLength = C.max; inp.setAttribute('aria-label', I.name);
    h.replaceWith(inp); inp.focus(); inp.select();
    var done = false;
    function fin(save) {
      if (done) return; done = true; var v = inp.value.trim();
      if (!save || !v || v === l.name) { redraw(); return; }
      radioPost({ op: 'rename', id: l.id, name: v }).then(function () { l.name = v; drawSide(); redraw(); }).catch(function (e) { toast(e.message); redraw(); });
    }
    inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') fin(true); else if (e.key === 'Escape') fin(false); });
    inp.addEventListener('blur', function () { fin(true); });
  }
  function listMenu(l, ev) {
    var items = [];
    if (l.edit) items.push({ label: I.rename || I.name, fn: function () { var h = main.querySelector('.rdd-h1'); if (h) rename(l, h); } });
    if (l.edit) items.push({ label: I.share, check: !!l.shared, fn: function () { var on = !l.shared; radioPost({ op: 'share', id: l.id, on: on ? 1 : 0 }).then(function () { l.shared = on ? 1 : 0; drawSide(); redraw(); }).catch(function (e) { toast(e.message); }); } });
    if (l.mine) {
      items.push({ label: I.sharelink, fn: function () { radioPost({ op: 'link', id: l.id }).then(function (d) { copy(d.url); }).catch(function (e) { toast(e.message); }); } });
      items.push({ label: I.linkoff, fn: function () { radioPost({ op: 'unlink', id: l.id }).then(function () { toast(I.linkoffdone); }).catch(function (e) { toast(e.message); }); } });
    }
    if (l.edit) { items.push('-'); items.push({ label: I.del, danger: true, fn: function () {
      if (!window.confirm((I.delask || 'Delete this playlist?') + '\n' + l.name)) return;
      radioPost({ op: 'delete', id: l.id }).then(function () { L.splice(L.indexOf(l), 1); SPP.drop(l.k); show({ v: 'playlists' }); }).catch(function (e) { toast(e.message); });
    } }); }
    menu(items, ev);
  }

  /* ---------- the song table ---------- */
  var rowsById = {}, cols = [['t', I.title || 'Title'], ['b', I.artist || 'Artist'], ['al', I.album || 'Album'], ['g', I.genre || 'Genre'], ['dur', I.time || 'Time']];
  function val(id, c) { if (c === 'dur') return SPP.dur(id) || 0; return low(T[id][c]); }
  function table(ids0, o) {
    var ids = ids0.slice();
    if (sort.col) ids.sort(function (a, b) { var x = val(a, sort.col), y = val(b, sort.col); return (x > y ? 1 : x < y ? -1 : 0) * sort.dir; });
    var w = el('div', 'rdd-tbl'), hd = el('div', 'rdd-tr rdd-th'); hd.setAttribute('role', 'row');
    hd.appendChild(el('span', 'c-n', '#'));
    cols.forEach(function (c) {
      var b = el('button', 'c-' + c[0], c[1]); b.type = 'button'; if (sort.col === c[0]) { b.classList.add('on'); b.appendChild(el('i', '', sort.dir > 0 ? ' ▲' : ' ▼')); }
      b.addEventListener('click', function () { sort = sort.col === c[0] ? (sort.dir > 0 ? { col: c[0], dir: -1 } : { col: '', dir: 1 }) : { col: c[0], dir: 1 }; redraw(); });
      hd.appendChild(b);
    });
    hd.appendChild(el('span', 'c-x', '')); w.appendChild(hd);
    var box = el('div', 'rdd-rows'); box.setAttribute('role', 'grid'); w.appendChild(box);
    var reorder = o.reorder && !sort.col;
    ids.forEach(function (id, i) { box.appendChild(row(id, i, ids, o, reorder)); });
    if (reorder) sorter(box, o.list);
    return w;
  }
  function row(id, i, ids, o, reorder) {
    var t = T[id], r = el('div', 'rdd-tr rdd-row'); r.setAttribute('data-id', id); r.setAttribute('role', 'row'); r.tabIndex = -1; r.draggable = true;
    var n = el('span', 'c-n'), pl = btn('rdd-rp', I.play + ' ' + t.t, 'play', 12, 'currentColor'), eq = el('span', 'rdd-eq'); eq.innerHTML = '<i></i><i></i><i></i>';
    n.appendChild(el('em', '', String(i + 1))); n.appendChild(pl); n.appendChild(eq); r.appendChild(n);
    var tc = el('span', 'c-t'); tc.appendChild(art(id, 'rdd-tart')); var tt = el('span', 'tt'); tt.appendChild(el('b', '', t.t || 'Untitled')); if (t.n) tt.appendChild(el('small', '', t.n)); tc.appendChild(tt);
    if (st(id).fav) { var hh = ico('heart', 12, 'currentColor'); hh.className = 'ic rdd-fh'; hh.title = I.fav; tc.appendChild(hh); }
    r.appendChild(tc);
    var bc = el('span', 'c-b'), bl = el('button', 'rdd-lnk', t.b || ''); bl.type = 'button'; bl.addEventListener('click', function (e) { e.stopPropagation(); if (t.b) show({ v: 'artist', name: t.b }); }); bc.appendChild(bl); r.appendChild(bc);
    var ac = el('span', 'c-al'), alb = albumOf(id), ab = el('button', 'rdd-lnk', alb.name); ab.type = 'button'; ab.addEventListener('click', function (e) { e.stopPropagation(); show({ v: 'album', name: alb.key }); }); ac.appendChild(ab); r.appendChild(ac);
    r.appendChild(el('span', 'c-g', t.g || ''));
    r.appendChild(el('span', 'c-dur', SPP.dur(id) ? fmt(SPP.dur(id)) : ''));
    var mb = btn('rdd-rm', I.more, 'more', 16, 'currentColor'); mb.addEventListener('click', function (e) { e.stopPropagation(); pick(r); menuFor(id, o, e); });
    var x = el('span', 'c-x'); x.appendChild(mb); r.appendChild(x);
    function playIt() { if (Q.key === o.key && SPP.curId() === id && SPP.active()) { SPP.play(); return; } SPP.start(o.key, ids, id, Q.shuffle && Q.key === o.key, o.name); }
    pl.addEventListener('click', function (e) { e.stopPropagation(); playIt(); });
    r.addEventListener('click', function (e) { pick(r, e); });
    r.addEventListener('dblclick', function (e) { if (e.target.closest('.rdd-lnk, .rdd-rm')) return; playIt(); });
    r.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); playIt(); }
      else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); var s = e.key === 'ArrowDown' ? r.nextElementSibling : r.previousElementSibling; if (s) { pick(s); s.focus(); } }
      else if ((e.key === 'Delete' || e.key === 'Backspace') && o.list && o.list.edit && o.list.id) { e.preventDefault(); removeFrom(o.list, id); }
    });
    r.addEventListener('contextmenu', function (e) { e.preventDefault(); pick(r, e); menuFor(id, o, e); });
    dragSrc(r, function () { // the picked rows when this one is among them, else just this one
      var box = r.parentNode, ps = r.classList.contains('sel') && box ? [].map.call(box.querySelectorAll('.rdd-row.sel'), function (x) { return +x.getAttribute('data-id'); }) : [];
      return ps.length > 1 ? { ids: ps, name: '' } : { ids: [id], name: t.t || '' };
    });
    (rowsById[id] = rowsById[id] || []).push(r);
    return r;
  }
  var anchor = null;
  function pick(r, e) { // click picks one; Cmd/Ctrl-click adds or takes away one; Shift-click picks a run
    var box = r.parentNode, rs = [].slice.call(box.querySelectorAll('.rdd-row'));
    if (e && (e.metaKey || e.ctrlKey)) { r.classList.toggle('sel'); anchor = r; }
    else if (e && e.shiftKey && anchor && anchor.parentNode === box) {
      var a = rs.indexOf(anchor), b = rs.indexOf(r), lo = Math.min(a, b), hi = Math.max(a, b);
      [].forEach.call(main.querySelectorAll('.rdd-row.sel'), function (x) { x.classList.remove('sel'); });
      rs.slice(lo, hi + 1).forEach(function (x) { x.classList.add('sel'); });
    } else {
      if (e && e.type === 'contextmenu' && r.classList.contains('sel')) { r.focus({ preventScroll: true }); return; }
      [].forEach.call(main.querySelectorAll('.rdd-row.sel'), function (x) { x.classList.remove('sel'); }); r.classList.add('sel'); anchor = r;
    }
    sel = +r.getAttribute('data-id'); r.focus({ preventScroll: true });
  }
  /* drag a row up or down in your own playlist */
  function sorter(box, l) {
    var moving = null;
    box.addEventListener('dragstart', function (e) { moving = e.target.closest && e.target.closest('.rdd-row'); if (moving && box.querySelectorAll('.rdd-row.sel').length > 1 && moving.classList.contains('sel')) moving = null; });
    box.addEventListener('dragover', function (e) {
      if (!moving) return; e.preventDefault();
      var rs = [].filter.call(box.querySelectorAll('.rdd-row'), function (x) { return x !== moving; }), before = null;
      for (var i = 0; i < rs.length; i++) { var b = rs[i].getBoundingClientRect(); if (e.clientY < b.top + b.height / 2) { before = rs[i]; break; } }
      if (before) { if (moving.nextSibling !== before) box.insertBefore(moving, before); } else if (box.lastChild !== moving) box.appendChild(moving);
    });
    box.addEventListener('drop', function (e) { if (moving) e.preventDefault(); });
    box.addEventListener('dragend', function () {
      if (!moving) return; moving = null;
      var o = [].map.call(box.querySelectorAll('.rdd-row'), function (x) { return +x.getAttribute('data-id'); });
      [].forEach.call(box.querySelectorAll('.rdd-row .c-n em'), function (x, i) { x.textContent = String(i + 1); });
      if (o.join() === l.ids.join()) return; l.ids = o;
      radioPost({ op: 'order', id: l.id, ids: o.join(',') }).catch(function (er) { toast(er.message); });
    });
  }
  function removeFrom(l, id) {
    radioPost({ op: 'remove', id: l.id, song: id }).then(function () { l.ids = l.ids.filter(function (x) { return x !== id; }); drawSide(); redraw(); }).catch(function (e) { toast(e.message); });
  }
  /* add works to your playlist, as on the phone: a search under the list */
  function picker(l) {
    var w = el('section', 'rdd-pick'); w.appendChild(el('h3', '', I.addworks));
    var q = el('input', 'rdd-pq'); q.type = 'search'; q.placeholder = I.search; q.setAttribute('aria-label', I.search); w.appendChild(q);
    var ul = el('div', 'rdd-plist'); w.appendChild(ul);
    function fill() {
      ul.innerHTML = ''; var s = low(q.value.trim()), n = 0;
      (byK('all').ids.concat(allIds())).filter(function (id, i, a) { return a.indexOf(id) === i; }).forEach(function (id) {
        if (n >= 40 || l.ids.indexOf(id) >= 0 || !T[id]) return; var t = T[id];
        if (s && low([t.t, t.b, t.al, t.g, t.n].join(' ')).indexOf(s) < 0) return;
        n++; var r = el('div', 'rdd-prow'); r.appendChild(art(id, 'rdd-tart')); var tx = el('span', 'tt'); tx.appendChild(el('b', '', t.t)); tx.appendChild(el('small', '', [t.b, t.al].filter(Boolean).join(' — '))); r.appendChild(tx);
        var a = tbtn('rdd-btn sm', I.add || 'Add', 'plus'); a.addEventListener('click', function () { a.disabled = true; addTo(l, id); }); r.appendChild(a); ul.appendChild(r);
      });
      if (!n) ul.appendChild(el('p', 'rdd-empty', I.nomore));
    }
    q.addEventListener('input', fill); fill(); return w;
  }

  /* ---------- artists, albums, playlists ---------- */
  function albumOf(id) { var t = T[id], a = String(t.al || '').trim(); return a ? { key: 'a:' + low(a), name: a } : { key: 's:' + id, name: (t.t || '') + ' – ' + (I.single || 'Single') }; }
  function face(x, ids) { // the band's own photo when it has one, else a cover of theirs
    var f = C.faces && C.faces[x]; if (f) { var a = el('span', 'rdd-mosaic rdd-round1'), im = document.createElement('img'); im.src = f; im.alt = ''; im.loading = 'lazy'; a.appendChild(im); return a; }
    return art(ids.filter(function (id) { return T[id].a; })[0] || ids[0], 'rdd-mosaic rdd-round1');
  }
  function groups(kind) {
    var m = {}, out = [];
    allIds().forEach(function (id) {
      var t = T[id], k, name;
      if (kind === 'artists') { name = String(t.b || '').trim(); if (!name) return; k = low(name); }
      else { var al = albumOf(id); k = al.key; name = al.name; }
      if (!m[k]) { m[k] = { key: k, name: name, ids: [], by: t.b || '' }; out.push(m[k]); }
      m[k].ids.push(id);
    });
    return out.sort(function (a, b) { return a.name.localeCompare(b.name); });
  }
  function card(cover, name, sub, round, fn, ids, l) {
    var c = el('button', 'rdd-card' + (round ? ' round' : '')); c.type = 'button'; c.appendChild(cover); c.appendChild(el('b', '', name)); if (sub) c.appendChild(el('small', '', sub));
    c.addEventListener('click', fn);
    if (ids && ids.length) dragSrc(c, function () { return { ids: ids.slice(), name: name }; });
    if (l && l.id && l.edit) dropTarget(c, l);
    return c;
  }
  function drawGrid(kind) {
    var h = el('div', 'rdd-ghead'); h.appendChild(el('h1', 'rdd-h1', kind === 'artists' ? (I.artists || 'Artists') : kind === 'albums' ? (I.albums || 'Albums') : (I.allpl || 'All Playlists'))); main.appendChild(h);
    var g = el('div', 'rdd-grid');
    if (kind === 'playlists') {
      var nb = el('button', 'rdd-card newcard'); nb.type = 'button'; var nc = el('span', 'rdd-mosaic rdd-tile'); nc.appendChild(ico('plus', 48)); nb.appendChild(nc); nb.appendChild(el('b', '', I.newpl));
      nb.addEventListener('click', function () { newForm.hidden = false; newIn.focus(); }); dropNew(nb); g.appendChild(nb);
      L.filter(function (l) { return l.id || l.link; }).forEach(function (l) { g.appendChild(card(mosaic(l.ids), l.name, count(l.ids.length) + (l.by ? ' · ' + l.by : ''), false, function () { show({ v: 'list', k: l.k }); }, l.ids, l)); });
    } else {
      var gs = groups(kind);
      if (!gs.length) main.appendChild(el('p', 'rdd-empty', I.empty));
      gs.forEach(function (x) {
        var cov = kind === 'artists' ? face(x.name, x.ids) : mosaic(x.ids);
        g.appendChild(card(cov, x.name, kind === 'artists' ? count(x.ids.length) : x.by, kind === 'artists', function () { show({ v: kind === 'artists' ? 'artist' : 'album', name: kind === 'artists' ? x.name : x.key }); }, x.ids));
      });
    }
    main.appendChild(g);
  }
  function drawGroup(kind, key) {
    var x = null; groups(kind + 's').forEach(function (g) { if (g.key === (kind === 'artist' ? low(key) : key)) x = g; });
    if (!x) { show({ v: kind + 's' }); return; }
    var k = kind + ':' + x.key, ids = x.ids.slice().sort(function (a, b) { return String(T[b].d || '').localeCompare(String(T[a].d || '')); });
    var cov = kind === 'artist' ? face(x.name, x.ids) : mosaic(ids);
    var yr = kind === 'album' ? String((T[ids[0]].d || '')).slice(0, 4) : '';
    var back = el('button', 'rdd-back'); back.type = 'button'; back.textContent = '‹ ' + (kind === 'artist' ? (I.artists || 'Artists') : (I.albums || 'Albums')); back.addEventListener('click', function () { show({ v: kind + 's' }); });
    main.appendChild(back);
    main.appendChild(head({ art: cov, kind: kind === 'artist' ? (I.artist || 'Artist') : (I.album || 'Album'), title: el('h1', 'rdd-h1', x.name), sub: kind === 'album' ? [x.by, yr].filter(Boolean).join(' · ') : '', meta: totalLine(ids), acts: playBtns(k, ids, x.name), ids: ids, name: x.name }));
    main.appendChild(table(ids, { key: k, name: x.name }));
  }
  function drawSearch(q) {
    var s = low(q), h = el('div', 'rdd-ghead'); h.appendChild(el('h1', 'rdd-h1', (I.results || 'Results for') + ' “' + q + '”')); main.appendChild(h);
    var ids = allIds().filter(function (id) { var t = T[id]; return low([t.t, t.b, t.al, t.g, t.n].join(' ')).indexOf(s) >= 0; });
    var ars = groups('artists').filter(function (g) { return low(g.name).indexOf(s) >= 0; }).slice(0, 12);
    var als = groups('albums').filter(function (g) { return g.key.charAt(0) === 'a' && low(g.name).indexOf(s) >= 0; }).slice(0, 12);
    var pls = L.filter(function (l) { return (l.id || l.link) && low(l.name).indexOf(s) >= 0; });
    if (!ids.length && !ars.length && !als.length && !pls.length) { main.appendChild(el('p', 'rdd-empty', I.noresults || I.nomore)); return; }
    if (ids.length) { main.appendChild(el('h2', 'rdd-h2', I.songsh || 'Songs')); main.appendChild(table(ids.slice(0, 100), { key: 'search:' + s, name: q })); }
    function strip(title, list, fn) { if (!list.length) return; main.appendChild(el('h2', 'rdd-h2', title)); var g = el('div', 'rdd-grid small'); list.forEach(function (x) { g.appendChild(fn(x)); }); main.appendChild(g); }
    strip(I.artists || 'Artists', ars, function (x) { return card(face(x.name, x.ids), x.name, count(x.ids.length), true, function () { show({ v: 'artist', name: x.name }); }, x.ids); });
    strip(I.albums || 'Albums', als, function (x) { return card(mosaic(x.ids), x.name, x.by, false, function () { show({ v: 'album', name: x.key }); }, x.ids); });
    strip(I.builtin, pls, function (l) { return card(mosaic(l.ids), l.name, count(l.ids.length), false, function () { show({ v: 'list', k: l.k }); }, l.ids, l); });
  }

  /* ---------- menus ---------- */
  var openMenu = null;
  function closeMenu() { if (openMenu) { openMenu.remove(); openMenu = null; } }
  function menu(items, ev, sub) {
    if (!sub) closeMenu();
    var m = el('div', 'rdd-menu'); m.setAttribute('role', 'menu');
    items.forEach(function (it) {
      if (it === '-') { m.appendChild(el('hr')); return; }
      var b = el('button', 'rdd-mi' + (it.danger ? ' danger' : '') + (it.sub ? ' has' : '')); b.type = 'button'; b.setAttribute('role', 'menuitem');
      b.appendChild(el('span', 'ck', it.check ? '✓' : '')); b.appendChild(el('span', 'lb', it.label)); if (it.sub) b.appendChild(ico('chev', 12));
      if (it.sub) {
        var child = null;
        b.addEventListener('mouseenter', function () { [].forEach.call(m.querySelectorAll('.rdd-menu'), function (x) { x.remove(); }); child = menu(it.sub(), null, true); m.appendChild(child); child.style.left = (m.offsetWidth - 4) + 'px'; child.style.top = (b.offsetTop - 6) + 'px'; });
        b.addEventListener('click', function (e) { e.stopPropagation(); b.dispatchEvent(new Event('mouseenter')); });
      } else b.addEventListener('click', function () { closeMenu(); it.fn(); });
      m.appendChild(b);
    });
    if (sub) { m.classList.add('sub'); return m; }
    document.body.appendChild(m); openMenu = m;
    var x = ev && ev.clientX != null ? ev.clientX : 200, y = ev && ev.clientY != null ? ev.clientY : 200;
    var w = m.offsetWidth, h = m.offsetHeight;
    m.style.left = Math.max(6, Math.min(x, window.innerWidth - w - 180)) + 'px'; m.style.top = Math.max(6, Math.min(y, window.innerHeight - h - 8)) + 'px';
    return m;
  }
  document.addEventListener('pointerdown', function (e) { if (openMenu && !openMenu.contains(e.target)) closeMenu(); }, true);
  window.addEventListener('blur', closeMenu); main.addEventListener('scroll', closeMenu);
  function menuFor(id, o, ev) {
    var t = T[id], s = st(id), items = [];
    items.push({ label: I.play, fn: function () { if (o) SPP.start(o.key, o.list ? o.list.ids : [id], id, false, o.name); else SPP.toggle(); } });
    items.push({ label: I.playnext || 'Play Next', fn: function () { SPP.enqueue(id, true); toast(I.queued || I.queue); } });
    items.push({ label: I.playlater || 'Play Later', fn: function () { SPP.enqueue(id, false); toast(I.queued || I.queue); } });
    items.push('-');
    if (id > 0) items.push({ label: I.addpl || 'Add to Playlist', sub: function () {
      var sub = editable().map(function (l) { return { label: l.name, check: l.ids.indexOf(id) >= 0, fn: function () { addTo(l, id); } }; });
      if (sub.length) sub.push('-');
      sub.push({ label: I.newpl + '…', fn: function () { var n = window.prompt(I.newpl, ''); if (n && n.trim()) createList(n.trim(), id).then(function (l) { show({ v: 'list', k: l.k }); }).catch(function (e) { toast(e.message); }); } });
      return sub;
    } });
    if (id > 0) items.push({ label: s.fav ? I.unfav : I.fav, fn: function () { SPP.fav(id, !s.fav); } });
    if (id > 0 && window.SPRX) items.push({ label: I.rate + (s.mine ? ' (' + s.mine + '★)' : '') + '…', fn: function () { window.SPRX.open(mt(id), 'rate'); } });
    items.push('-');
    if (t.b) items.push({ label: I.goartist || 'Go to Artist', fn: function () { show({ v: 'artist', name: t.b }); } });
    items.push({ label: I.goalbum || 'Go to Album', fn: function () { show({ v: 'album', name: albumOf(id).key }); } });
    if (t.u) items.push({ label: I.openwork || 'Open the work', fn: function () { go(t.u); } });
    if (t.sh) items.push({ label: I.sharesong || 'Copy song link', fn: function () { copy(t.sh); } });
    if (o && o.list && o.list.edit && o.list.id) { items.push('-'); items.push({ label: I.removefrom || I.remove, danger: true, fn: function () { removeFrom(o.list, id); } }); }
    menu(items, ev);
  }

  /* ---------- Up Next ---------- */
  function drawNext() {
    next.innerHTML = ''; var h = el('div', 'rdd-nh'); h.appendChild(el('h3', '', I.queue)); var x = btn('rdd-nx', I.close, 'x', 16); x.addEventListener('click', function () { toggleNext(false); }); h.appendChild(x); next.appendChild(h);
    if (Q.pos < 0) { next.appendChild(el('p', 'rdd-empty', I.nothing)); return; }
    if (Q.name) next.appendChild(el('p', 'rdd-nfrom', (I.from || 'Playing from') + ' ' + Q.name));
    var ul = el('div', 'rdd-nl');
    Q.order.forEach(function (id, i) {
      if (!T[id]) return;
      var r = el('div', 'rdd-ni' + (i === Q.pos ? ' on' : '') + (i < Q.pos ? ' past' : ''));
      var b = el('button', 'rdd-ngo'); b.type = 'button'; b.appendChild(art(id, 'rdd-tart')); var tx = el('span', 'tt'); tx.appendChild(el('b', '', T[id].t || 'Untitled')); tx.appendChild(el('small', '', T[id].b || '')); b.appendChild(tx);
      b.addEventListener('click', function () { SPP.jump(i); }); r.appendChild(b);
      dragSrc(r, function () { return { ids: [id], name: T[id].t || '' }; });
      if (i !== Q.pos) { var rm = btn('rdd-nrm', I.remove, 'x', 12); rm.addEventListener('click', function () { SPP.unqueue(i); }); r.appendChild(rm); }
      ul.appendChild(r);
    });
    next.appendChild(ul);
    var on = ul.querySelector('.on'); if (on) ul.scrollTop = Math.max(0, on.offsetTop - ul.offsetTop - 8);
  }

  /* ---------- keep every part in step with the player ---------- */
  var shown = -1;
  function paint(force) {
    if (!alive) return;
    var id = SPP.active() ? SPP.curId() : 0, playing = SPP.playing();
    if (force || shown !== id) { shown = id; if (!next.hidden) drawNext(); }
    root.classList.toggle('with-next', !next.hidden);
    if (window.SPPB_PAINT) window.SPPB_PAINT();
    [].forEach.call(main.querySelectorAll('.rdd-row'), function (r) {
      var me = !!id && +r.getAttribute('data-id') === id && (Q.key === r.closest('.rdd-tbl').getAttribute('data-key') || true);
      r.classList.toggle('on', me); r.classList.toggle('playing', me && playing);
    });
  }
  var unsub = SPP.on(function (kind, id) {
    if (!alive) return;
    if (kind === 'fav' && id) {
      var f = byK('fav'), i = f.ids.indexOf(id), on = !!st(id).fav;
      if (on && i < 0) f.ids.unshift(id); else if (!on && i >= 0) f.ids.splice(i, 1);
      if (view.v === 'list' && view.k === 'fav') redraw(); else (rowsById[id] || []).forEach(function (r) { var tc = r.querySelector('.c-t'), h = tc.querySelector('.rdd-fh'); if (on && !h) { h = ico('heart', 12, 'currentColor'); h.className = 'ic rdd-fh'; tc.appendChild(h); } else if (!on && h) h.remove(); });
    }
    if (kind === 'dur' && id) (rowsById[id] || []).forEach(function (r) { var c = r.querySelector('.c-dur'); if (c) c.textContent = fmt(SPP.dur(id)); });
    if ((kind === 'queue' || kind === 'cancel') && !next.hidden) drawNext();
    paint(kind === 'track' || kind === 'cancel');
  });
  document.addEventListener('keydown', function (e) {
    if (!alive || e.defaultPrevented) return;
    var tg = e.target, typing = tg && (tg.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(tg.tagName));
    if (e.key === 'Escape') closeMenu();
    if ((e.metaKey || e.ctrlKey) && (e.key === 'f' || e.key === 'F')) { e.preventDefault(); sq.focus(); sq.select(); return; }
    if (typing) return;
    if (e.key === ' ' && !(tg && tg.tagName === 'BUTTON')) { e.preventDefault(); SPP.toggle(); }
    else if ((e.metaKey || e.ctrlKey) && e.key === 'ArrowRight') { e.preventDefault(); SPP.step(1); }
    else if ((e.metaKey || e.ctrlKey) && e.key === 'ArrowLeft') { e.preventDefault(); SPP.step(-1); }
  });
  function destroy() { if (!alive) return; alive = false; unsub(); closeMenu(); H.classList.remove('sp-rdd-on'); window.SPRDD_DESTROY = null; if (window.SPRDD_NEXT === toggleNext) window.SPRDD_NEXT = null; if (window.SPPB_PAINT) window.SPPB_PAINT(); }
  window.SPRDD_DESTROY = destroy;
  document.addEventListener('sp:leave', destroy);

  drawSide(); draw(); paint(true);
}());
