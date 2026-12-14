/* SongPress player engine: one audio element and one queue, shared by Radio on the phone, Radio on the desktop,
   the desktop player bar and the Works list on the desktop. The screens draw; this plays.
   Tracks are keyed by work id: { t: title, b: band, a: art, s: audio, al: album, g: genre, n: number, u: work page, sh: share link }.
   window.SPP.on(fn) tells a screen about every change: fn('track' | 'state' | 'queue' | 'fav' | 'cancel', id). */
(function () {
  'use strict';
  if (window.SPP) return; // loaded once per visit, however many pages bring it
  var C = window.SP_PLAYER || window.SP_RADIO || {}, I = C.i || {};
  var au = window.SPAU; if (!au) { au = window.SPAU = new Audio(); au.preload = 'none'; } // never touch preload on an element that is already playing: iOS can stall it
  var T = {}, ST = {}, subs = [];
  var Q = { base: [], order: [], pos: -1, key: '', name: '', shuffle: false, repeat: 'off' };
  var DK = 'sp_dur', durs = {}; try { durs = JSON.parse(localStorage.getItem(DK) || '{}') || {}; } catch (e) {}

  function emit(kind, id) { subs.slice().forEach(function (f) { try { f(kind, id); } catch (e) { if (window.console) console.error(e); } }); }
  function on(f) { subs.push(f); return function () { var i = subs.indexOf(f); if (i >= 0) subs.splice(i, 1); }; }
  function cfg(c) { if (!c) return; ['ajax', 'n', 'un', 'rn'].forEach(function (k) { if (c[k] && !C[k]) C[k] = c[k]; }); if (c.i) Object.keys(c.i).forEach(function (k) { if (!(k in I)) I[k] = c.i[k]; }); }
  cfg(window.SP_PLAYER); cfg(window.SP_RADIO);
  function add(tracks, states) {
    Object.keys(tracks || {}).forEach(function (k) { T[k] = Object.assign(T[k] || {}, tracks[k]); });
    Object.keys(states || {}).forEach(function (k) { ST[k] = states[k]; });
  }
  function st(id) { return ST[id] || (ST[id] = { avg: 0, n: 0, mine: 0, fav: 0 }); }
  function playable(id) { return !!(T[id] && T[id].s); }
  function post(action, data, nonce) {
    var fd = new FormData(); fd.append('action', action); fd.append('n', nonce || '');
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j || !j.success) throw new Error((j && j.data && j.data.msg) || I.err || 'Error');
      return j.data;
    });
  }
  function logUse(kind, id, detail) { if (!C.un || !C.ajax) return; try { post('songpress_use', { kind: kind, song: id > 0 ? id : 0, detail: detail || '' }, C.un).catch(function () {}); } catch (e) {} }
  function toast(t) { if (!t || !document.body) return; var e = document.createElement('div'); e.className = 'sp-rx-toast'; e.textContent = t; e.setAttribute('role', 'status'); document.body.appendChild(e); setTimeout(function () { e.classList.add('out'); setTimeout(function () { e.remove(); }, 400); }, 2200); }

  /* ---------- the queue ---------- */
  function curId() { return Q.pos >= 0 ? Q.order[Q.pos] : 0; }
  function build(first) {
    Q.order = Q.base.slice();
    if (Q.shuffle) {
      for (var i = Q.order.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)), t = Q.order[i]; Q.order[i] = Q.order[j]; Q.order[j] = t; }
      if (first) { Q.order.splice(Q.order.indexOf(first), 1); Q.order.unshift(first); }
      Q.pos = first ? 0 : Q.pos;
    } else if (first) Q.pos = Q.order.indexOf(first);
  }
  /* play a list: its key (so screens can mark it), its ids in order, the one to start with (or none), shuffled or not */
  function start(key, ids, firstId, shuf, name) {
    var base = ids.filter(playable); if (!base.length) return false;
    Q.base = base; Q.key = key || ''; Q.name = name || ''; Q.shuffle = !!shuf;
    var f = firstId && base.indexOf(firstId) >= 0 ? firstId : (shuf ? base[Math.floor(Math.random() * base.length)] : base[0]);
    build(f); if (!Q.shuffle) Q.pos = Q.order.indexOf(f);
    load(Q.pos);
    return true;
  }
  /* the same, without starting it: what is already playing carries on as part of this list */
  function adopt(key, ids, id, name) {
    Q.base = ids.filter(playable); if (Q.base.indexOf(id) < 0) Q.base.unshift(id);
    Q.key = key || ''; Q.name = name || ''; Q.shuffle = false; build(id); Q.pos = Q.order.indexOf(id);
    claim(); meta(); emit('queue', id);
  }
  function load(pos, quiet) {
    var id = Q.order[pos]; if (!T[id]) return;
    Q.pos = pos; claim(); au.src = T[id].s;
    if (!quiet) { var p = au.play(); if (p && p.catch) p.catch(function () { toast(I.tap); }); }
    logUse('play', id, 'radio');
    meta(); emit('track', id);
  }
  function step(dir, auto) {
    var n = Q.order.length; if (!n) return;
    if (dir < 0 && au.currentTime > 4) { au.currentTime = 0; return; }
    var np = Q.pos + dir;
    if (np >= n) { if (Q.repeat === 'all' || !auto) np = 0; else { window.SPUSERPAUSE = Date.now(); au.pause(); au.currentTime = 0; emit('state'); return; } }
    if (np < 0) np = n - 1;
    load(np);
  }
  function jump(i) { if (i >= 0 && i < Q.order.length) load(i); }
  function play() { if (Q.pos < 0) return; var p = au.play(); if (p && p.catch) p.catch(function () {}); }
  function pause() { window.SPUSERPAUSE = Date.now(); au.pause(); }
  function toggle() { if (Q.pos < 0) return; if (au.paused) play(); else pause(); }
  function setShuffle(v) { Q.shuffle = v; var id = curId(); if (Q.pos >= 0) { if (v) build(id); else { Q.order = Q.base.slice(); Q.pos = Q.order.indexOf(id); } } emit('queue'); }
  function cycleRepeat() { Q.repeat = Q.repeat === 'off' ? 'all' : (Q.repeat === 'all' ? 'one' : 'off'); emit('queue'); }
  /* Play next / play later: a song goes into the queue without changing what is playing */
  function enqueue(id, next) {
    if (!playable(id)) return;
    if (Q.pos < 0) { start('q', [id], id, false); return; }
    var at = next ? Q.pos + 1 : Q.order.length, was = Q.order.indexOf(id);
    if (was === Q.pos) return;
    if (was >= 0) { Q.order.splice(was, 1); if (was < Q.pos) Q.pos--; if (was < at) at--; }
    Q.order.splice(next ? Q.pos + 1 : Math.max(at, Q.pos + 1), 0, id); if (Q.base.indexOf(id) < 0) Q.base.push(id);
    emit('queue');
  }
  function unqueue(i) { if (i === Q.pos || i < 0 || i >= Q.order.length) return; Q.order.splice(i, 1); if (i < Q.pos) Q.pos--; emit('queue'); }
  function reset(keepRepeat) { Q.base = []; Q.order = []; Q.pos = -1; Q.key = ''; Q.name = ''; Q.shuffle = false; if (!keepRepeat) Q.repeat = 'off'; }
  /* another page started its own audio (a session, a recording, a work's own player): the queue lets go and the bar goes away */
  function cancel() {
    if (Q.pos < 0 && !au.src) return;
    try { window.SPUSERPAUSE = Date.now(); au.pause(); } catch (e) {}
    reset(true); try { au.removeAttribute('src'); au.load(); } catch (e) {}
    forget(); emit('cancel');
  }
  /* a list was deleted while it played */
  function drop(key) { if (Q.key !== key) return; pause(); reset(true); emit('cancel'); }
  function seek(frac) { if (au.duration) au.currentTime = au.duration * Math.max(0, Math.min(1, frac)); }
  function volume(v) { if (v == null) return au.volume; au.volume = Math.max(0, Math.min(1, v)); try { localStorage.setItem('sp_vol', String(au.volume)); } catch (e) {} emit('volume'); }
  try { var sv = parseFloat(localStorage.getItem('sp_vol')); if (sv >= 0 && sv <= 1 && au.paused) au.volume = sv; } catch (e) {}
  function dur(id) { return durs[id] || 0; }

  /* favorites: one place, so the bar, Radio and the sheet agree */
  function fav(id, v) {
    if (!id || id < 0) return;
    st(id).fav = v ? 1 : 0; emit('fav', id);
    post('songpress_react', { op: 'fav', song: id, on: v ? 1 : 0 }, C.rn).catch(function (e) { st(id).fav = v ? 0 : 1; emit('fav', id); toast(e.message); });
  }
  document.addEventListener('sprx:change', function (e) { // the sheet (rate, favorite) changed a work
    var d = e.detail || {}, id = +d.id; if (!id) return;
    var s = st(id), was = s.fav; s.avg = d.avg; s.n = d.n; s.mine = d.mine; s.fav = d.fav ? 1 : 0;
    emit(was !== s.fav ? 'fav' : 'rate', id);
  });

  /* ---------- the audio element ---------- */
  au.addEventListener('ended', function () { if (window.SPCTL !== 'radio') return; if (Q.repeat === 'one') { au.currentTime = 0; play(); } else step(1, true); });
  au.addEventListener('error', function () { if (window.SPCTL === 'radio' && Q.pos >= 0 && au.getAttribute('src')) { toast(I.skip); setTimeout(function () { step(1, true); }, 700); } });
  ['play', 'pause'].forEach(function (n) { au.addEventListener(n, function () { if (window.SPCTL !== 'radio') return; if ('mediaSession' in navigator) navigator.mediaSession.playbackState = n === 'play' ? 'playing' : 'paused'; emit('state'); }); });
  au.addEventListener('loadedmetadata', function () { var id = curId(); if (id && au.duration && isFinite(au.duration)) { durs[id] = Math.round(au.duration); try { localStorage.setItem(DK, JSON.stringify(durs)); } catch (e) {} emit('dur', id); } });
  function meta() {
    if (!('mediaSession' in navigator) || !window.MediaMetadata) return;
    var t = T[curId()]; if (!t) return;
    navigator.mediaSession.metadata = new MediaMetadata({ title: t.t, artist: t.b, album: t.al || '', artwork: t.a ? [{ src: t.a }] : [] });
  }
  function bindMS() {
    if (!('mediaSession' in navigator)) return;
    var ms = navigator.mediaSession;
    [['play', play], ['pause', pause], ['nexttrack', function () { step(1); }], ['previoustrack', function () { step(-1); }],
     ['seekto', function (d) { if (d && d.seekTime != null) au.currentTime = d.seekTime; }]].forEach(function (a) { try { ms.setActionHandler(a[0], a[1]); } catch (e) {} });
  }
  function claim() { window.SPCTL = 'radio'; if (window.SPBAN) window.SPBAN.hide(); bindMS(); } // this queue is the one playing now: the phone's Works card steps aside
  bindMS();

  /* ---------- the desktop keeps the queue when a page has to load in full (a saved form, a reload) ---------- */
  var SK = 'sp_pp', leaving = false;
  function save() {
    if (!C.persist || Q.pos < 0 || !au.src) return;
    var keep = {}; Q.order.forEach(function (id) { if (T[id]) keep[id] = T[id]; });
    try { sessionStorage.setItem(SK, JSON.stringify({ T: keep, Q: Q, t: au.currentTime || 0, playing: leaving ? wasPlaying : !au.paused, ts: Date.now() })); } catch (e) {}
  }
  function forget() { try { sessionStorage.removeItem(SK); } catch (e) {} }
  var wasPlaying = false, savedAt = 0;
  au.addEventListener('play', function () { wasPlaying = true; });
  au.addEventListener('pause', function () { if (!leaving) { wasPlaying = false; save(); } });
  au.addEventListener('timeupdate', function () { if (Date.now() - savedAt > 2000) { savedAt = Date.now(); save(); } });
  window.addEventListener('beforeunload', function () { save(); leaving = true; });
  window.addEventListener('pagehide', function () { save(); leaving = true; });
  /* after a full load: put the queue back where it was, and play on if it was playing a moment ago */
  function restore() {
    if (!C.persist || Q.pos >= 0) return false;
    var d = null; try { d = JSON.parse(sessionStorage.getItem(SK) || 'null'); } catch (e) {}
    if (!d || !d.Q || !d.Q.order || d.Q.pos < 0 || Date.now() - d.ts > 6 * 3600 * 1000) return false;
    add(d.T); Object.keys(d.Q).forEach(function (k) { Q[k] = d.Q[k]; });
    var id = curId(); if (!T[id]) { reset(); return false; }
    claim(); au.src = T[id].s; var at = d.t || 0;
    au.addEventListener('loadedmetadata', function f() { au.removeEventListener('loadedmetadata', f); try { au.currentTime = at; } catch (e) {} });
    if (d.playing && Date.now() - d.ts < 90000) { var p = au.play(); if (p && p.catch) p.catch(function () { emit('state'); }); } else { au.preload = 'metadata'; au.load(); }
    meta(); emit('track', id);
    return true;
  }

  window.SPP = {
    au: au, T: T, ST: ST, Q: Q, I: I, C: C,
    on: on, add: add, cfg: cfg, st: st, playable: playable, curId: curId, post: post, toast: toast, logUse: logUse,
    start: start, adopt: adopt, load: load, jump: jump, step: step, play: play, pause: pause, toggle: toggle,
    setShuffle: setShuffle, cycleRepeat: cycleRepeat, enqueue: enqueue, unqueue: unqueue, reset: reset, cancel: cancel, drop: drop,
    seek: seek, volume: volume, dur: dur, fav: fav, claim: claim, meta: meta, restore: restore, save: save,
    playing: function () { return !au.paused && Q.pos >= 0 && window.SPCTL === 'radio'; },
    active: function () { return Q.pos >= 0 && window.SPCTL === 'radio'; }
  };
}());
