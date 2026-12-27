/* The play button under the cover art in a work's editor (Art and audio): play and pause, nothing else. The playhead, the
   time and the volume are in the player bar and on the Radio page.
   On the desktop, where the player bar is loaded (window.SPPD), pressing play sends the track to the player bar, so it
   plays there like a song from the Works list and keeps playing as you move around the app. The editor's own audio
   element then only holds the file's address; it never plays, so the bar is not stopped. The button follows the bar
   while the bar plays this file. Without the bar (a phone) the button plays the file in the editor itself.
   Inline in the editor, with data-sp-track='{"id":..,"t":..,"b":..}' and data-sp-i (button labels) on the script tag. */
(function (root) {
  'use strict';
  var PLAY = '<svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>';
  var PAUSE = '<svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg>';
  var FAKE = -1000000; // a work not saved yet has no id: the bar still plays it, without hearts and stars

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
    au.controls = false;
    var w = doc.createElement('div'); w.className = 'spe-ap';
    w.innerHTML = '<button type="button" class="spe-ap-b"></button>';
    p.appendChild(w);
    var b = w.querySelector('.spe-ap-b');
    function src() { return au.getAttribute('src') || ''; }
    function on() { return inBar(P, src()); }
    function ico() { var pl = on() ? P.playing() : !au.paused; b.innerHTML = pl ? PAUSE : PLAY; b.setAttribute('aria-label', pl ? (C.pause || 'Pause') : (C.play || 'Play')); }

    function send() { // start this file in the bar
      var id = +info.id > 0 ? +info.id : FAKE, o = {};
      o[id] = track(info, src(), doc, win); P.add(o);
      P.start('editor:' + id, [id], id, false, info.t || '');
    }
    ico();
    b.addEventListener('click', function (e) {
      e.stopPropagation();
      if (P) { if (on()) P.toggle(); else send(); ico(); return; }
      if (au.paused) au.play(); else au.pause();
    });
    ['play', 'pause', 'ended'].forEach(function (n) { au.addEventListener(n, ico); });
    if (P) {
      var EV = ['play', 'pause', 'ended', 'emptied'];
      var follow = function () {
        if (au.isConnected === false) { EV.forEach(function (n) { P.au.removeEventListener(n, follow); }); return; } // a new file was chosen: this button is gone
        ico();
      };
      EV.forEach(function (n) { P.au.addEventListener(n, follow); });
    }
    return { button: b, inBar: on, ico: ico };
  }

  function boot(win, script) {
    var doc = win.document;
    var env = { win: win, doc: doc, info: parse(script && script.getAttribute('data-sp-track')), i: parse(script && script.getAttribute('data-sp-i')) };
    win.speAP = function (p) { return mk(p, env); }; // the audio box calls this again when a new file is chosen
    [].forEach.call(doc.querySelectorAll('.spe-player'), function (p) { mk(p, env); });
  }

  var api = { mk: mk, boot: boot, bar: bar, track: track, inBar: inBar, FAKE: FAKE };
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }
  if (!root || !root.document) return;
  boot(root, root.document.currentScript);
})(typeof window !== 'undefined' ? window : null);
