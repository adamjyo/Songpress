/* SongPress offline: registers the service worker on app pages (it keeps the pages you open), shows a bar when the
   connection is gone, and lets Radio save a playlist's songs and their pages on this device. */
(function (root) {
  'use strict';
  var me = document.currentScript, I = {};
  try { I = JSON.parse(me.getAttribute('data-i') || '{}'); } catch (e) {}
  var ok = 'serviceWorker' in navigator && 'caches' in root;
  if (ok) navigator.serviceWorker.register(me.getAttribute('data-sw'), { scope: me.getAttribute('data-scope') || '/' }).catch(function () {});

  var bar = null;
  function paint() {
    if (navigator.onLine) { if (bar) { bar.remove(); bar = null; } return; }
    if (bar) return;
    bar = document.createElement('div');
    bar.className = 'sp-offbar';
    bar.setAttribute('role', 'status');
    bar.textContent = I.off || 'Offline';
    document.body.appendChild(bar);
  }
  root.addEventListener('online', paint);
  root.addEventListener('offline', paint);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', paint); else paint();

  var AUDIO = 'sp-audio', PAGES = 'sp-pages';
  function abs(u) { try { return new URL(u, location.href).href.split('#')[0]; } catch (e) { return u; } }
  /* items: [{ audio: url, page: url }] */
  function has(items) {
    if (!ok || !items.length) return Promise.resolve(false);
    return caches.open(AUDIO).then(function (c) {
      return Promise.all(items.map(function (it) { return it.audio ? c.match(abs(it.audio), { ignoreVary: true }) : Promise.resolve(true); }));
    }).then(function (l) { return l.every(Boolean); });
  }
  function save(items, step) {
    if (!ok) return Promise.reject(new Error(I.nosw || ''));
    var n = 0, bad = 0;
    return Promise.all([caches.open(AUDIO), caches.open(PAGES)]).then(function (cs) {
      return items.reduce(function (p, it) {
        return p.then(function () {
          var jobs = [];
          if (it.audio) jobs.push(cs[0].match(abs(it.audio), { ignoreVary: true }).then(function (m) {
            if (m) return;
            return fetch(abs(it.audio), { mode: 'cors', credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error(); return cs[0].put(abs(it.audio), r); });
          }));
          if (it.page) jobs.push(fetch(abs(it.page), { credentials: 'same-origin' }).then(function (r) { if (r.ok && !r.redirected) return cs[1].put(abs(it.page), r); }));
          return Promise.all(jobs).catch(function () { bad++; }).then(function () { n++; if (step) step(n, items.length); });
        });
      }, Promise.resolve());
    }).then(function () { return bad; });
  }
  function drop(items) {
    if (!ok) return Promise.resolve();
    return caches.open(AUDIO).then(function (c) { return Promise.all(items.map(function (it) { return it.audio ? c.delete(abs(it.audio), { ignoreVary: true }) : null; })); });
  }
  /* A button that saves a list for offline, or removes it again. */
  function button(make, cls) {
    var b = document.createElement('button');
    b.type = 'button'; b.className = cls || '';
    if (!ok) { b.hidden = true; return b; }
    var on = false;
    function show(t) { b.textContent = t || (on ? '✓ ' + (I.saved || '') : (I.save || '')); b.classList.toggle('on', on); }
    show(I.save);
    has(make()).then(function (y) { on = y; show(); });
    b.addEventListener('click', function () {
      var items = make();
      if (on) {
        if (!root.confirm(I.remove || '')) return;
        drop(items).then(function () { on = false; show(); });
        return;
      }
      b.disabled = true;
      save(items, function (i, all) { show((I.saving || '%1$s / %2$s').replace('%1$s', i).replace('%2$s', all)); }).then(function (bad) {
        b.disabled = false; on = !bad; show(bad ? (I.some || '').replace('%s', bad) : null);
      }).catch(function () { b.disabled = false; show(); });
    });
    return b;
  }
  root.SPOffline = { ok: ok, has: has, save: save, drop: drop, button: button };
})(window);
