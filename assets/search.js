/* SongPress search: one box for works, notes, sessions and people. Opens with / or Ctrl+K (Cmd+K), or any
   [data-sp-search] button. Results come from admin-ajax (songpress_search), each only what you could open anyway. */
(function () {
  'use strict';
  var C = window.SP_SEARCH;
  if (!C || typeof document === 'undefined') return;
  var T = C.t || {}, box = null, input, list, items = [], at = 0, timer = 0, seq = 0;

  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }

  function build() {
    box = el('div', 'sp-sx'); box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true'); box.hidden = true;
    var card = el('div', 'sp-sx-card');
    input = el('input', 'sp-sx-in'); input.type = 'search'; input.placeholder = T.ph; input.setAttribute('aria-label', T.ph); input.autocomplete = 'off';
    list = el('div', 'sp-sx-list'); list.setAttribute('role', 'listbox');
    card.appendChild(input); card.appendChild(list); card.appendChild(el('p', 'sp-sx-hint', T.hint));
    box.appendChild(card); document.body.appendChild(box);
    box.addEventListener('click', function (e) { if (e.target === box) close(); });
    input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(go, 180); });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
      else if (e.key === 'Enter') { e.preventDefault(); if (items[at]) location.href = items[at].url; }
      else if (e.key === 'Escape') { close(); }
    });
  }

  function paint(res) {
    list.textContent = ''; items = res; at = 0;
    if (!res.length) { if (input.value.trim()) list.appendChild(el('p', 'sp-sx-none', T.none)); return; }
    res.forEach(function (r, i) {
      var a = el('a', 'sp-sx-item'); a.href = r.url; a.setAttribute('role', 'option');
      a.appendChild(el('span', 'sp-sx-kind sp-sx-' + r.kind, (T.kinds || {})[r.kind] || r.kind));
      var tx = el('span', 'sp-sx-tx'); tx.appendChild(el('b', '', r.title)); if (r.sub) tx.appendChild(el('small', '', r.sub)); a.appendChild(tx);
      a.addEventListener('mousemove', function () { at = i; mark(); });
      list.appendChild(a);
    });
    mark();
  }
  function mark() { Array.prototype.forEach.call(list.querySelectorAll('.sp-sx-item'), function (a, i) { a.classList.toggle('on', i === at); a.setAttribute('aria-selected', i === at ? 'true' : 'false'); if (i === at) a.scrollIntoView({ block: 'nearest' }); }); }
  function move(d) { if (!items.length) return; at = (at + d + items.length) % items.length; mark(); }

  function go() {
    var q = input.value.trim(), me = ++seq;
    if (q.length < 2) { paint([]); return; }
    var f = new FormData(); f.append('action', 'songpress_search'); f.append('n', C.n); f.append('q', q);
    fetch(C.ajax, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      if (me !== seq) return; // a newer search is on its way
      paint((j && j.success && j.data.results) || []);
    }).catch(function () {});
  }

  function open() { if (!box) build(); box.hidden = false; input.focus(); input.select(); }
  function close() { if (box) box.hidden = true; }

  document.addEventListener('keydown', function (e) {
    var t = e.target, typing = t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable);
    if ((e.key === 'k' || e.key === 'K') && (e.metaKey || e.ctrlKey)) { e.preventDefault(); open(); }
    else if (e.key === '/' && !typing && !e.metaKey && !e.ctrlKey && !e.altKey) { e.preventDefault(); open(); }
  });
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-sp-search]'); if (b) { e.preventDefault(); open(); } });
})();
