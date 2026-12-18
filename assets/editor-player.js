/* The audio player in a work's editor (Art and audio): play and pause, a playhead you can drag, and the length,
   built from the plain audio element so it looks the same in every browser.
   On the desktop, where the player bar is loaded (window.SPPD), pressing play sends the track to the player bar, so it
   plays there like a song from the Works list and keeps playing as you move around the app. The editor's own audio
   element then only reads the file's length; it never plays, so the bar is not stopped. The editor's player follows
   the bar while the bar plays this file: its button, playhead and time show the bar's, and dragging the playhead moves
   the bar. Without the bar (a phone) the editor's player plays the file itself, as before.
   Inline in the editor, with data-sp-track='{"id":..,"t":..,"b":..}' and data-sp-i (button labels) on the script tag. */
(function (root) {
  'use strict';
  var PLAY = '<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>';
  var PAUSE = '<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg>';
  var FAKE = -1000000; // a work not saved yet has no id: the bar still plays it, without hearts and stars

  function fmt(s) { if (!isFinite(s) || s < 0) s = 0; var m = Math.floor(s / 60), x = Math.floor(s % 60); return m + ':' + (x < 10 ? '0' : '') + x; }
  function parse(s) { try { return JSON.parse(s || '{}') || {}; } catch (e) { return {}; } }

  /* the player bar, when this page has one: the engine plus the desktop bar */
  function bar(win) { return win && win.SPPD && win.SPP && win.SPP.au && win.SPP.start ? win.SPP : null; }

  /* what the bar shows for this work: title, band, cover (as the editor shows it now), the file, and the way back here */
  function track(info, src, doc, win) {
    var t = { t: info.t || '', b: info.b || '', s: src };
    var im = doc && doc.querySelector && doc.querySelector('#spe .spe-media[data-field=art] .spe-prev img');
    if (im && im.getAttribute('src')) t.a = im.getAttribute('src');
    if (win && win.location && win.location.href) t.u = win.location.href;
    return t;
  }

  /* is this file the one in the bar right now? */
  function inBar(P, src) { return !!(P && src && P.active() && P.au.getAttribute('src') === src); }

  function mk(p, env) {
    var au = p.querySelector('audio'); if (!au || p.querySelector('.spe-ap')) return null;
    var win = env.win, doc = env.doc, C = env.i || {}, info = env.info || {}, P = bar(win);
    au.controls = false; au.preload = 'metadata';
    var w = doc.createElement('div'); w.className = 'spe-ap';
    w.innerHTML = '<button type="button" class="spe-ap-b"></button><input type="range" class="spe-ap-r" min="0" max="1000" value="0" step="1"><span class="spe-ap-t">0:00 / 0:00</span>';
    p.appendChild(w);
    var b = w.querySelector('.spe-ap-b'), r = w.querySelector('.spe-ap-r'), t = w.querySelector('.spe-ap-t'), drag = false;
    r.setAttribute('aria-label', C.head || 'Playhead');
    function src() { return au.getAttribute('src') || ''; }
    function on() { return inBar(P, src()); }
    function el() { return on() ? P.au : au; } // whose time and length to show
    function playing() { return on() ? P.playing() : !au.paused; }
    function ico() { var pl = playing(); b.innerHTML = pl ? PAUSE : PLAY; b.setAttribute('aria-label', pl ? (C.pause || 'Pause') : (C.play || 'Play')); }
    function upd() {
      var e = el(), d = e.duration;
      if (!isFinite(d) || !(d > 0)) d = au.duration; // the bar is still loading: show the length the editor already read
      t.textContent = fmt(on() ? e.currentTime : au.currentTime) + ' / ' + fmt(d);
      if (!drag && isFinite(d) && d > 0) r.value = Math.round((on() ? e.currentTime : au.currentTime) / d * 1000);
    }
    function both() { ico(); upd(); }

    function send() { // start this file in the bar, from where the playhead is
      var id = +info.id > 0 ? +info.id : FAKE, at = au.currentTime || 0, o = {};
      o[id] = track(info, src(), doc, win); P.add(o);
      if (!P.start('editor:' + id, [id], id, false, info.t || '')) return;
      if (at > 0.5) {
        var B = P.au, f = function () { B.removeEventListener('loadedmetadata', f); if (B.getAttribute('src') === src()) { try { B.currentTime = at; } catch (e) {} } };
        if (B.readyState >= 1) f(); else B.addEventListener('loadedmetadata', f);
      }
    }
    both();
    b.addEventListener('click', function (e) {
      e.stopPropagation();
      if (P) { if (on()) P.toggle(); else send(); both(); return; }
      if (au.paused) au.play(); else au.pause();
    });
    ['play', 'pause', 'ended', 'timeupdate', 'loadedmetadata', 'durationchange'].forEach(function (n) { au.addEventListener(n, both); });
    if (P) {
      var gone = function () { ['play', 'pause', 'ended', 'timeupdate', 'loadedmetadata', 'durationchange', 'emptied'].forEach(function (n) { P.au.removeEventListener(n, follow); }); };
      var follow = function () { if (au.isConnected === false) { gone(); return; } both(); }; // a new file was chosen: this player is gone
      ['play', 'pause', 'ended', 'timeupdate', 'loadedmetadata', 'durationchange', 'emptied'].forEach(function (n) { P.au.addEventListener(n, follow); });
    }
    r.addEventListener('input', function (e) {
      e.stopPropagation(); drag = true;
      var x = el(), d = x.duration;
      if (isFinite(d) && d > 0) { x.currentTime = r.value / 1000 * d; t.textContent = fmt(x.currentTime) + ' / ' + fmt(d); }
    });
    r.addEventListener('change', function (e) { e.stopPropagation(); drag = false; });
    r.addEventListener('click', function (e) { e.stopPropagation(); });
    return { button: b, range: r, time: t, inBar: on, ico: ico, upd: upd };
  }

  function boot(win, script) {
    var doc = win.document;
    var env = { win: win, doc: doc, info: parse(script && script.getAttribute('data-sp-track')), i: parse(script && script.getAttribute('data-sp-i')) };
    win.speAP = function (p) { return mk(p, env); }; // the audio box calls this again when a new file is chosen
    [].forEach.call(doc.querySelectorAll('.spe-player'), function (p) { mk(p, env); });
  }

  var api = { mk: mk, boot: boot, bar: bar, track: track, inBar: inBar, fmt: fmt, FAKE: FAKE };
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }
  if (!root || !root.document) return;
  boot(root, root.document.currentScript);
})(typeof window !== 'undefined' ? window : null);
