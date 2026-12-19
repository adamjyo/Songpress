/* SongPress desktop player bar, and the page moves that keep it playing.
   The bar runs the full width of the window while a song is loaded, on every page but Radio (Radio has its own player on top).
   Moving around the app swaps the page in place instead of reloading it, so the music never stops; it stops only when
   a page starts audio of its own (a session, a recording, the ChordPRO tool). A work's editor plays through the bar (assets/editor-player.js). Loaded once, before the page. */
(function () {
  'use strict';
  var SPP = window.SPP; if (!SPP || window.SPPD) return;
  window.SPPD = 1;
  var I = SPP.I, C = window.SP_PLAYER || {}, au = SPP.au, T = SPP.T, Q = SPP.Q;

  /* ---------- whose is it: a page's listeners and timers go when the page goes ----------
     Everything a page's own scripts set up on the window, the document or the shared audio element, and every timer they
     start, is noted with the page it belongs to. Swapping the page takes those away, so nothing from an old page keeps running. */
  var page = 1, cur = null, recs = [], timers = {};
  function inPage(n) { return !!(n && n.closest && n.closest('main.sp-main, nav.sp-side')); }
  function gen() { if (cur !== null) return cur; var s = document.currentScript; return s && inPage(s) ? page : 0; }
  function within(fn, g) { return function () { var p = cur; cur = g; try { return typeof fn === 'function' ? fn.apply(this, arguments) : fn.handleEvent.apply(fn, arguments); } finally { cur = p; } }; }
  var EP = window.EventTarget && EventTarget.prototype, oAdd = EP.addEventListener, oRem = EP.removeEventListener;
  function tracked(t) { return t === window || t === document || t === au; }
  function capOf(o) { return !!(o === true || (o && typeof o === 'object' && o.capture)); }
  EP.addEventListener = function (type, fn, opt) {
    var g = gen();
    if (!fn || !g || !tracked(this)) return oAdd.call(this, type, fn, opt);
    var cap = capOf(opt);
    for (var i = 0; i < recs.length; i++) { var r = recs[i]; if (r.t === this && r.type === type && r.fn === fn && r.cap === cap) return; }
    var w = within(fn, g); recs.push({ g: g, t: this, type: type, fn: fn, cap: cap, w: w });
    return oAdd.call(this, type, w, opt);
  };
  EP.removeEventListener = function (type, fn, opt) {
    if (tracked(this)) {
      var cap = capOf(opt);
      for (var i = 0; i < recs.length; i++) { var r = recs[i]; if (r.t === this && r.type === type && r.fn === fn && r.cap === cap) { recs.splice(i, 1); return oRem.call(this, type, r.w, opt); } }
    }
    return oRem.call(this, type, fn, opt);
  };
  var oST = window.setTimeout, oSI = window.setInterval, oRAF = window.requestAnimationFrame, oThen = Promise.prototype.then;
  window.setTimeout = function (fn, ms) {
    var g = gen(); if (!g || typeof fn !== 'function') return oST.apply(window, arguments);
    var args = [].slice.call(arguments, 2), id = oST.call(window, function () { delete timers['t' + id]; var p = cur; cur = g; try { fn.apply(window, args); } finally { cur = p; } }, ms);
    timers['t' + id] = g; return id;
  };
  window.setInterval = function (fn, ms) {
    var g = gen(); if (!g || typeof fn !== 'function') return oSI.apply(window, arguments);
    var args = [].slice.call(arguments, 2), id = oSI.call(window, function () { var p = cur; cur = g; try { fn.apply(window, args); } finally { cur = p; } }, ms);
    timers['i' + id] = g; return id;
  };
  if (oRAF) window.requestAnimationFrame = function (fn) {
    var g = gen(); if (!g || typeof fn !== 'function') return oRAF.call(window, fn);
    var id = oRAF.call(window, function (ts) { delete timers['r' + id]; var p = cur; cur = g; try { fn(ts); } finally { cur = p; } });
    timers['r' + id] = g; return id;
  };
  Promise.prototype.then = function (a, b) { // a page's fetch().then(...) chain stays that page's
    var g = gen(); if (!g) return oThen.call(this, a, b);
    return oThen.call(this, typeof a === 'function' ? within(a, g) : a, typeof b === 'function' ? within(b, g) : b);
  };
  function sweep(g) {
    recs = recs.filter(function (r) { if (r.g !== g) return true; try { oRem.call(r.t, r.type, r.w, r.cap); } catch (e) {} return false; });
    Object.keys(timers).forEach(function (k) {
      if (timers[k] !== g) return; var id = +k.slice(1);
      if (k[0] === 't') clearTimeout(id); else if (k[0] === 'i') clearInterval(id); else if (window.cancelAnimationFrame) cancelAnimationFrame(id);
      delete timers[k];
    });
  }
  /* the old page's "leaving" handlers get their say: a page with unsaved work can ask first */
  function leave() {
    var asked = false;
    recs.forEach(function (r) {
      if (r.g !== page || r.t !== window || r.type !== 'beforeunload') return;
      var ev = { type: 'beforeunload', returnValue: '', preventDefault: function () { asked = true; } };
      try { r.w.call(window, ev); } catch (e) {} if (ev.returnValue) asked = true;
    });
    if (asked && !window.confirm(I.leave || 'Leave this page? Changes you made may not be saved.')) return false;
    try { document.dispatchEvent(new Event('sp:leave')); } catch (e) {}
    return true;
  }

  /* ---------- moving between pages without a reload ---------- */
  var paths = {}; paths[location.pathname] = 1;
  function learn() { [].forEach.call(document.querySelectorAll('nav.sp-side a[href]'), function (a) { try { var u = new URL(a.href, location.href); if (u.origin === location.origin) paths[u.pathname] = 1; } catch (e) {} }); }
  learn();
  function ok(u) {
    if (u.origin !== location.origin || !paths[u.pathname]) return false;
    if (/wp-admin|wp-login|wp-json|xmlrpc|\.(pdf|zip|csv|png|jpe?g|gif|webp|mp3|wav|m4a|json|xml)(\?|$)/i.test(u.pathname)) return false;
    if (u.searchParams.has('sp_export') || u.searchParams.has('action')) return false;
    return true;
  }
  var lastKey = location.pathname + location.search, navId = 0;
  try { if (!history.state) history.replaceState({ spd: 1 }, '', location.href); } catch (e) {}
  function runAll(list, i, done) {
    if (i >= list.length) { done(); return; }
    var o = list[i], ty = (o.getAttribute('type') || '').toLowerCase();
    if (ty && !/javascript|ecmascript|module/.test(ty)) { runAll(list, i + 1, done); return; }
    var n = document.createElement('script');
    [].forEach.call(o.attributes, function (a) { if (!/^(src|defer|async)$/.test(a.name)) n.setAttribute(a.name, a.value); });
    if (o.getAttribute('src')) { n.async = false; n.onload = n.onerror = function () { runAll(list, i + 1, done); }; n.src = o.getAttribute('src'); o.parentNode.replaceChild(n, o); }
    else { n.textContent = o.textContent; o.parentNode.replaceChild(n, o); runAll(list, i + 1, done); }
  }
  function swap(html, url, push) {
    var d = new DOMParser().parseFromString(html, 'text/html'), nm = d.querySelector('main.sp-main'), nn = d.querySelector('nav.sp-side');
    var om = document.querySelector('main.sp-main'), on = document.querySelector('nav.sp-side');
    if (!nm || !nn || !om || !on) return false;
    if (!leave()) return true;
    sweep(page); page++;
    nm = document.importNode(nm, true); nn = document.importNode(nn, true);
    on.parentNode.replaceChild(nn, on); om.parentNode.replaceChild(nm, om);
    if (d.title) document.title = d.title;
    if (push) { try { history.pushState({ spd: 1 }, '', url); } catch (e) {} }
    lastKey = location.pathname + location.search; learn();
    window.scrollTo(0, 0);
    window.SPNAVAT = Date.now();
    var scripts = [].slice.call(nn.querySelectorAll('script')).concat([].slice.call(nm.querySelectorAll('script')));
    runAll(scripts, 0, function () {
      if (window.SPRX && window.SPRX.rescan) { try { window.SPRX.rescan(); } catch (e) {} }
      document.dispatchEvent(new Event('sp:swapped'));
      paintRows(); frames();
    });
    return true;
  }
  function go(url, push) {
    var my = ++navId; window.SPNAVAT = Date.now(); document.documentElement.classList.add('sp-pd-busy');
    fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'songpress' } }).then(function (r) {
      if (!r.ok || r.redirected && !ok(new URL(r.url))) return Promise.reject(new Error('page'));
      return r.text();
    }).then(function (h) {
      if (my !== navId) return;
      document.documentElement.classList.remove('sp-pd-busy');
      if (!swap(h, url, push)) location.href = url;
    }).catch(function () { if (my === navId) location.href = url; });
  }
  window.SPGO = function (u, stay) { var x = new URL(u, location.href); if (SPP.active() && ok(x)) go(x.href, !stay); else if (stay && x.href === location.href) location.reload(); else location.href = x.href; }; // the rail's "where you were" links use this; stay: load the same page again without a new history entry (the editor after a serial change)
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || !SPP.active()) return;
    var a = e.target.closest && e.target.closest('a[href]'); if (!a || !inPage(a)) return;
    if ((a.target && a.target !== '_self') || a.hasAttribute('download') || a.getAttribute('onclick')) return;
    var h = a.getAttribute('href'); if (!h || h.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(h)) return;
    var u; try { u = new URL(a.href, location.href); } catch (x) { return; }
    if (!ok(u)) return;
    if (u.pathname + u.search === location.pathname + location.search && u.hash) return;
    e.preventDefault(); go(u.href, true);
  });
  document.addEventListener('submit', function (e) {
    var f = e.target; if (e.defaultPrevented || !SPP.active() || !inPage(f) || (f.getAttribute('method') || 'get').toLowerCase() !== 'get' || (f.target && f.target !== '_self')) return;
    var u = new URL(f.getAttribute('action') || location.href, location.href); if (!ok(u)) return;
    var q = new URLSearchParams(new FormData(f)); u.search = ''; q.forEach(function (v, k) { u.searchParams.append(k, v); });
    e.preventDefault(); go(u.href, true);
  });
  window.addEventListener('popstate', function () {
    if (location.pathname + location.search === lastKey) return;
    if (SPP.active() && ok(new URL(location.href))) go(location.href, false); else location.reload();
  });

  /* ---------- a page that plays its own audio takes over: the bar lets go ---------- */
  function mine(ev) { var t = ev.target; if (t && t !== au && /^(AUDIO|VIDEO)$/.test(t.tagName || '') && !t.hasAttribute('data-sp-bar')) SPP.cancel(); }
  document.addEventListener('play', mine, true);
  function frames() { [].forEach.call(document.querySelectorAll('main.sp-main iframe'), hook); }
  function hook(f) { try { var d = f.contentDocument; if (d && !d.__spp) { d.__spp = 1; d.addEventListener('play', mine, true); } } catch (e) {} } // the ChordPRO tool runs in a frame
  document.addEventListener('load', function (e) { if (e.target && e.target.tagName === 'IFRAME') hook(e.target); }, true);

  /* ---------- the Works list and a work page: their play buttons feed the same queue ---------- */
  var fake = {}, fakeN = 0;
  function collect() {
    return [].map.call(document.querySelectorAll('main.sp-main .songpress-play[data-src]'), function (b) {
      var li = b.closest('li') || b.closest('.songpress-song') || b.parentNode, ti = li.querySelector('.songpress-title') || li.querySelector('h2'), ar = li.querySelector('.songpress-bandicon') || li.querySelector('.songpress-genre-line'), im = li.querySelector('img.songpress-thumb') || li.querySelector('img.songpress-cover');
      var id = +(li.getAttribute('data-rx-song') || li.getAttribute('data-sp-id') || 0); if (!id) { var ck = li.querySelector('.songpress-pick'); id = ck ? +ck.value : 0; }
      var src = b.getAttribute('data-src'); if (!id) id = fake[src] || (fake[src] = -(++fakeN));
      var lk = li.querySelector('a[href*="sp_song"]');
      var t = { t: ti ? ti.textContent.trim() : '', b: b.getAttribute('data-by') || (ar ? (ar.getAttribute('title') || ar.textContent).trim() : ''), a: im ? im.getAttribute('src') : '', s: src };
      if (lk) t.u = lk.href; else if (li.classList.contains('songpress-song')) t.u = location.href;
      var o = {}; o[id] = Object.assign({}, T[id] || {}, t); SPP.add(o);
      return { id: id, btn: b };
    });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.songpress-play[data-src]'); if (!b || !inPage(b)) return;
    e.preventDefault(); e.stopPropagation();
    var list = collect(), hit = null; list.forEach(function (it) { if (it.btn === b) hit = it; });
    if (!hit) return;
    if (SPP.active() && SPP.curId() === hit.id) { SPP.toggle(); return; }
    var head = document.querySelector('main.sp-main h2'), name = document.querySelector('.songpress-song') ? (T[hit.id] && T[hit.id].t) : (I.works || 'Works');
    SPP.start('works:' + location.pathname + location.search, list.map(function (it) { return it.id; }), hit.id, false, name || (head ? head.textContent.trim() : ''));
  }, true);
  function paintRows() {
    var id = SPP.curId(), t = id ? T[id] : null, playing = SPP.playing();
    [].forEach.call(document.querySelectorAll('main.sp-main .songpress-play[data-src]'), function (b) {
      var me = !!t && b.getAttribute('data-src') === t.s; b.classList.toggle('on', me && playing); b.classList.toggle('sp-pb-cur', me);
    });
  }

  /* ---------- the bar ---------- */
  var P = {
    play: '<path d="M7 4l13 8-13 8z"/>', pause: '<path d="M6 4h4v16H6zM14 4h4v16h-4z"/>',
    next: '<path d="M4 5l9 7-9 7zM13 5l9 7-9 7z"/>', prev: '<path d="M20 5l-9 7 9 7zM11 5l-9 7 9 7z"/>',
    shuffle: '<path d="M16 3h5v5M4 20L21 3M21 16v5h-5M15 15l6 6M4 4l5 5"/>',
    repeat: '<path d="M17 2l4 4-4 4M3 11V9a3 3 0 013-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 01-3 3H3"/>',
    heart: '<path d="M20.8 5.6a5.2 5.2 0 00-7.4 0L12 7l-1.4-1.4a5.2 5.2 0 00-7.4 7.4L12 21.8l8.8-8.8a5.2 5.2 0 000-7.4z"/>',
    star: '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>',
    addpl: '<path d="M3 6h12M3 12h12M3 18h8M18 14v8M14 18h8"/>',
    queue: '<path d="M4 6h12M4 12h12M4 18h8M18 15V5l3 1"/><circle cx="16" cy="18" r="2"/>',
    radio: '<circle cx="12" cy="12" r="2"/><path d="M8 8a5.7 5.7 0 000 8M16 8a5.7 5.7 0 010 8M5 5a10 10 0 000 14M19 5a10 10 0 010 14"/>',
    vol0: '<path d="M4 9v6h4l5 4V5L8 9z"/><path d="M17 9l4 6M21 9l-4 6"/>', vol1: '<path d="M4 9v6h4l5 4V5L8 9zM16 9a4 4 0 010 6"/>', vol2: '<path d="M4 9v6h4l5 4V5L8 9zM16 8a5 5 0 010 8M18.5 5a9 9 0 010 14"/>',
    x: '<path d="M6 6l12 12M18 6L6 18"/>'
  };
  function svg(n, size, fill) { return '<svg width="' + (size || 18) + '" height="' + (size || 18) + '" viewBox="0 0 24 24" fill="' + (fill || 'none') + '" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + P[n] + '</svg>'; }
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function btn(cls, label, icon, size, fill) { var b = el('button', cls); b.type = 'button'; b.setAttribute('aria-label', label); b.title = label; b.innerHTML = svg(icon, size, fill); return b; }
  function fmt(t) { t = Math.max(0, Math.floor(t || 0)); return Math.floor(t / 60) + ':' + ('0' + (t % 60)).slice(-2); }
  function hue(id) { return ((Math.abs(id) * 47) % 360); }

  var bar = el('div', 'sp-pbar'); bar.setAttribute('role', 'region'); bar.setAttribute('aria-label', I.player || 'Player'); bar.hidden = true;
  var bArt = el('button', 'pb-art'); bArt.type = 'button'; bArt.setAttribute('aria-label', I.openradio || 'Open in Radio'); bArt.title = I.openradio || 'Open in Radio';
  var bT = el('a', 'pb-t'), bB = el('span', 'pb-b');
  var bHeart = btn('pb-ic pb-heart', I.fav, 'heart'), bStar = btn('pb-ic pb-star', I.rate, 'star'), bAdd = btn('pb-ic', I.addpl || 'Add to playlist', 'addpl');
  var bSh = btn('pb-ic pb-opt', I.shuffle, 'shuffle'), bPv = btn('pb-ic pb-tr', I.prev, 'prev', 20, 'currentColor'), bPP = btn('pb-pp', I.play, 'play', 20, 'currentColor'), bNx = btn('pb-ic pb-tr', I.next, 'next', 20, 'currentColor'), bRp = btn('pb-ic pb-opt', I.rpoff, 'repeat');
  var tE = el('span', 'pb-tm', '0:00'), tR = el('span', 'pb-tm', '0:00'), seek = el('input', 'pb-seek'); seek.type = 'range'; seek.min = 0; seek.max = 1000; seek.value = 0; seek.setAttribute('aria-label', I.pos);
  var bQ = btn('pb-ic pb-opt', I.queue, 'queue'), bVol = btn('pb-ic', I.vol, 'vol2'), vol = el('input', 'pb-vol'); vol.type = 'range'; vol.min = 0; vol.max = 100; vol.setAttribute('aria-label', I.vol);
  var bRadio = btn('pb-ic pb-radio', I.openradio || 'Open in Radio', 'radio'), bX = btn('pb-ic pb-x', I.stop || 'Stop', 'x', 16);
  var qBox = el('div', 'pb-q'); qBox.hidden = true;
  (function () {
    var l = el('div', 'pb-l'), tx = el('div', 'pb-tx'); tx.appendChild(bT); tx.appendChild(bB); l.appendChild(bArt); l.appendChild(tx);
    var acts = el('div', 'pb-acts'); acts.appendChild(bHeart); acts.appendChild(bStar); acts.appendChild(bAdd); l.appendChild(acts);
    var c = el('div', 'pb-c'), ct = el('div', 'pb-ctl'); [bSh, bPv, bPP, bNx, bRp].forEach(function (b) { ct.appendChild(b); }); c.appendChild(ct);
    var sk = el('div', 'pb-sk'); sk.appendChild(tE); sk.appendChild(seek); sk.appendChild(tR); c.appendChild(sk);
    var r = el('div', 'pb-r'); [bQ, bVol, vol, bRadio, bX].forEach(function (b) { r.appendChild(b); });
    bar.appendChild(l); bar.appendChild(c); bar.appendChild(r); bar.appendChild(qBox);
  })();
  function mount() { if (!bar.parentNode && document.body) document.body.appendChild(bar); }
  mount(); if (!bar.parentNode) document.addEventListener('DOMContentLoaded', function () { mount(); ui(true); });

  function radio() { if (window.SPRDD_NEXT) { window.SPRDD_NEXT(true); return; } var u = C.radio || ''; if (u) window.SPGO(u); } // on Radio itself: show Up Next
  /* drag the song that is playing onto a playlist in Radio's sidebar */
  bArt.draggable = true;
  bArt.addEventListener('dragstart', function (e) { var id = SPP.curId(); if (!(id > 0) || !T[id]) { e.preventDefault(); return; } window.SPDRAG = { ids: [id], name: T[id].t || '' }; try { e.dataTransfer.setData('text/plain', T[id].t || ''); e.dataTransfer.effectAllowed = 'copy'; } catch (x) {} });
  bArt.addEventListener('dragend', function () { window.SPDRAG = null; });
  bArt.addEventListener('click', radio); bRadio.addEventListener('click', radio);
  bT.addEventListener('click', function (e) { var t = T[SPP.curId()]; if (!t || !t.u) { e.preventDefault(); return; } e.preventDefault(); window.SPGO(t.u); });
  bPP.addEventListener('click', SPP.toggle); bNx.addEventListener('click', function () { SPP.step(1); }); bPv.addEventListener('click', function () { SPP.step(-1); });
  bSh.addEventListener('click', function () { SPP.setShuffle(!Q.shuffle); }); bRp.addEventListener('click', SPP.cycleRepeat);
  bX.addEventListener('click', function () { SPP.cancel(); });
  function mt(id) { var s = SPP.st(id), t = T[id] || {}; return { id: id, title: t.t, fav: s.fav, avg: s.avg, n: s.n, mine: s.mine, share: t.sh || '' }; }
  bHeart.addEventListener('click', function () { var id = SPP.curId(); if (id > 0) SPP.fav(id, !SPP.st(id).fav); });
  bStar.addEventListener('click', function () { var id = SPP.curId(); if (id > 0 && window.SPRX) window.SPRX.open(mt(id), 'rate'); });
  bAdd.addEventListener('click', function () { var id = SPP.curId(); if (id > 0 && window.SPRX) window.SPRX.open(mt(id), 'list'); });
  var seeking = false;
  seek.addEventListener('input', function () { seeking = true; if (au.duration) { tE.textContent = fmt(au.duration * seek.value / 1000); tR.textContent = '-' + fmt(au.duration * (1 - seek.value / 1000)); } paintSeek(seek.value / 10); });
  seek.addEventListener('change', function () { SPP.seek(seek.value / 1000); seeking = false; });
  vol.value = Math.round(au.volume * 100);
  vol.addEventListener('input', function () { SPP.volume(vol.value / 100); });
  var before = 1; bVol.addEventListener('click', function () { if (au.volume > 0) { before = au.volume; SPP.volume(0); } else SPP.volume(before || 1); });
  bQ.addEventListener('click', function () { if (window.SPRDD_NEXT) { qBox.hidden = true; window.SPRDD_NEXT(); return; } qBox.hidden = !qBox.hidden; if (!qBox.hidden) drawQueue(); paint(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !qBox.hidden) { qBox.hidden = true; paint(); } });
  document.addEventListener('pointerdown', function (e) { if (!qBox.hidden && !qBox.contains(e.target) && !bQ.contains(e.target)) { qBox.hidden = true; paint(); } }, true);

  function art(id, cls) {
    var t = T[id], a = el('span', cls);
    if (t && t.a) { var im = document.createElement('img'); im.src = t.a; im.alt = ''; a.appendChild(im); } else { a.textContent = '♫'; a.style.background = 'hsl(' + hue(id) + ' 30% 28%)'; }
    return a;
  }
  function drawQueue() {
    qBox.innerHTML = ''; var h = el('div', 'pb-qh'); h.appendChild(el('b', '', I.queue)); if (Q.name) h.appendChild(el('small', '', I.from ? I.from + ' ' + Q.name : Q.name)); qBox.appendChild(h);
    var ul = el('div', 'pb-ql');
    Q.order.forEach(function (id, i) {
      if (!T[id]) return;
      var r = el('div', 'pb-qi' + (i === Q.pos ? ' on' : '') + (i < Q.pos ? ' past' : ''));
      var go = el('button', 'pb-qgo'); go.type = 'button'; go.appendChild(art(id, 'pb-qart')); var tx = el('span', 'tx'); tx.appendChild(el('b', '', T[id].t || 'Untitled')); tx.appendChild(el('small', '', T[id].b || '')); go.appendChild(tx);
      go.addEventListener('click', function () { SPP.jump(i); }); r.appendChild(go);
      if (i !== Q.pos) { var x = btn('pb-qx', I.remove || 'Remove', 'x', 14); x.addEventListener('click', function () { SPP.unqueue(i); }); r.appendChild(x); }
      ul.appendChild(r);
    });
    qBox.appendChild(ul);
    var on = ul.querySelector('.on'); if (on) ul.scrollTop = Math.max(0, on.offsetTop - 8);
  }
  function paintSeek(p) { seek.style.setProperty('--p', p + '%'); }
  function tick() {
    var d = au.duration || 0, c = au.currentTime || 0, p = d ? c / d * 100 : 0;
    if (!seeking) { seek.value = Math.round(p * 10); tE.textContent = fmt(c); tR.textContent = d ? '-' + fmt(d - c) : '0:00'; paintSeek(p); }
  }
  var shown = 0;
  function paint() {
    var on = function (b, v) { b.classList.toggle('on', !!v); b.setAttribute('aria-pressed', v ? 'true' : 'false'); };
    on(bSh, Q.shuffle); bSh.title = Q.shuffle ? I.shon : I.shoff;
    on(bRp, Q.repeat !== 'off'); bRp.title = Q.repeat === 'one' ? I.rpone : (Q.repeat === 'all' ? I.rpall : I.rpoff); bRp.setAttribute('aria-label', bRp.title); bRp.classList.toggle('one', Q.repeat === 'one');
    on(bQ, window.SPRDD_NEXT ? window.SPRDD_NEXT('?') : !qBox.hidden);
    var playing = SPP.playing(); bPP.innerHTML = svg(playing ? 'pause' : 'play', 20, 'currentColor'); bPP.setAttribute('aria-label', playing ? I.pause : I.play); bPP.title = bPP.getAttribute('aria-label');
    var v = au.volume; bVol.innerHTML = svg(v === 0 || au.muted ? 'vol0' : (v < 0.5 ? 'vol1' : 'vol2')); vol.value = Math.round(v * 100); vol.style.setProperty('--p', Math.round(v * 100) + '%');
    var id = SPP.curId(), s = id > 0 ? SPP.st(id) : null;
    bHeart.hidden = bStar.hidden = bAdd.hidden = !(id > 0);
    if (s) { on(bHeart, s.fav); bHeart.innerHTML = svg('heart', 18, s.fav ? 'currentColor' : 'none'); bHeart.title = s.fav ? I.unfav : I.fav; bHeart.setAttribute('aria-label', bHeart.title); on(bStar, s.mine); bStar.innerHTML = svg('star', 18, s.mine ? 'currentColor' : 'none'); }
    bStar.hidden = bStar.hidden || !window.SPRX; bAdd.hidden = bAdd.hidden || !window.SPRX;
  }
  function ui(force) {
    var id = SPP.curId(), t = SPP.active() && id ? T[id] : null;
    bar.hidden = !t; document.documentElement.classList.toggle('sp-pb-on', !!t);
    if (!t) { qBox.hidden = true; paintRows(); return; }
    if (force || shown !== id) {
      shown = id; bArt.innerHTML = ''; bArt.appendChild(art(id, 'pb-pic')); bT.textContent = t.t || 'Untitled'; bT.href = t.u || '#'; bB.textContent = [t.b, t.al].filter(Boolean).join(' — ');
      if (!qBox.hidden) drawQueue();
    }
    paint(); tick(); paintRows();
  }
  window.SPPB_PAINT = paint;
  SPP.on(function (kind) { if (kind === 'queue' && !qBox.hidden) drawQueue(); ui(kind === 'track'); });
  au.addEventListener('timeupdate', tick); au.addEventListener('loadedmetadata', tick); au.addEventListener('volumechange', paint);
  document.addEventListener('sp:swapped', function () { ui(); });

  /* a page that loaded in full (a saved form, a reload) picks the queue back up where it was */
  SPP.restore();
  ui(true);
}());
