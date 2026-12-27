/* The Works list follows its Filter & columns panel, its chips and its search box as you change them, with no page load.
   Without this script the filters still work: Done sends them as an ordinary form.
   Once per page, not once per window: with a song in the player bar the next page arrives in the same window, and the
   old page's listeners are taken away with it (assets/pbar.js). */
(function () {
  function $(s, r) { return (r || document).querySelector(s); }
  var bar = $('.songpress-searchbar'), t = 0, seq = 0, KEY = 'sp_cols_hidden';
  if (!bar || bar.spLive) return;
  bar.spLive = 1;
  function up(n, s) { return n && n.closest ? n.closest(s) : null; }

  /* The hidden columns, kept in this browser. Put on before the list draws, so nothing jumps. */
  function hidden() {
    try { var h = JSON.parse(localStorage.getItem(KEY) || '[]'); return Array.isArray(h) ? h : []; } catch (x) { return []; }
  }
  function column(k, show) { document.documentElement.classList.toggle('sp-hc-' + k, !show); }
  [].forEach.call(document.querySelectorAll('.sp-filtcols input'), function (i) {
    i.checked = hidden().indexOf(i.value) < 0;
    column(i.value, i.checked);
  });
  function keep(i) {
    var h = hidden().filter(function (k) { return k !== i.value; });
    if (!i.checked) h.push(i.value);
    column(i.value, i.checked);
    try { localStorage.setItem(KEY, JSON.stringify(h)); } catch (x) {}
  }

  function open(v, back) {
    var m = $('.sp-filtmenu'), b = $('.sp-filtbtn');
    if (!m || !b) return;
    m.hidden = !v;
    b.setAttribute('aria-expanded', v ? 'true' : 'false');
    if (v) { var s = $('select', m); if (s) s.focus(); } else if (back) b.focus();
  }

  /* Read the list at this address and put it in place. The panel stays open, so its own fields are only brought up to date. */
  function load(u) {
    var n = ++seq;
    u.searchParams.delete('sp_song');
    u.searchParams.delete('sp_pg');
    return fetch(u.href, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.text() : Promise.reject(); }).then(function (h) {
      if (n !== seq) return;
      var d = new DOMParser().parseFromString(h, 'text/html');
      if (!$('.songpress-list', d) || !$('.songpress-list')) return;
      ['.songpress-list', '.songpress-pager', '.sp-chips', '.songpress-len'].forEach(function (s) {
        var a = $(s, d), o = $(s);
        if (a && o) o.parentNode.replaceChild(document.importNode(a, true), o);
      });
      ['.sp-filtcount', '.sp-filtn', '.sp-filtclear'].forEach(function (s) {
        var a = $(s, d), o = $(s);
        if (!a || !o) return;
        o.textContent = a.textContent; o.hidden = a.hidden;
        if (a.getAttribute('href')) o.setAttribute('href', a.getAttribute('href'));
      });
      ['sp_return', '_wp_http_referer'].forEach(function (k) { // a bulk edit comes back to the works on screen now
        var a = $('#songpress-bulk [name=' + k + ']', d), o = $('#songpress-bulk [name=' + k + ']');
        if (a && o) o.value = a.value;
      });
      var nb = $('.sp-filtbtn', d), ob = $('.sp-filtbtn');
      if (nb && ob) ob.classList.toggle('on', nb.classList.contains('on'));
      [].forEach.call(document.querySelectorAll('.sp-filtmenu select'), function (o) {
        var a = $('.sp-filtmenu select[name="' + o.name + '"]', d);
        if (a) { o.value = a.value; o.classList.toggle('on', o.value !== ''); }
      });
      var na = d.querySelectorAll('.songpress-colhead a'), oa = document.querySelectorAll('.songpress-colhead a');
      [].forEach.call(oa, function (a, i) { if (na[i]) a.setAttribute('href', na[i].getAttribute('href')); });
      try { history.replaceState(history.state, '', u.href); } catch (x) {}
      if (window.SPRX && SPRX.rescan) SPRX.rescan();
      document.dispatchEvent(new Event('sp:swapped'));
    }).catch(function () {});
  }

  function search(i) {
    var u = new URL(location.href), q = i.value.trim();
    if (q) u.searchParams.set('sp_q', q); else u.searchParams.delete('sp_q');
    load(u);
  }
  function pick(m) {
    var u = new URL(location.href);
    [].forEach.call(m.querySelectorAll('select'), function (s) {
      if (s.value) u.searchParams.set(s.name, s.value); else u.searchParams.delete(s.name);
    });
    load(u);
  }

  document.addEventListener('input', function (e) {
    var i = e.target;
    if (!i || i.name !== 'sp_q' || !up(i, '.songpress-search')) return;
    clearTimeout(t);
    t = setTimeout(function () { search(i); }, 260);
  });
  document.addEventListener('change', function (e) {
    var m = up(e.target, '.sp-filtmenu');
    if (up(e.target, '.sp-filtcols')) keep(e.target); else if (m) pick(m);
  });
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || !f.classList) return;
    if (f.classList.contains('songpress-search')) {
      e.preventDefault(); e.stopImmediatePropagation();
      var i = $('[name=sp_q]', f);
      clearTimeout(t); search(i); i.blur();
    } else if (f.classList.contains('sp-filtmenu')) {
      e.preventDefault(); e.stopImmediatePropagation();
      open(false, true);
    }
  }, true);
  document.addEventListener('click', function (e) {
    if (up(e.target, '.sp-filtbtn')) { open($('.sp-filtmenu').hidden, true); return; }
    var a = up(e.target, '.sp-chip, .sp-filtclear');
    if (a && !e.metaKey && !e.ctrlKey && !e.shiftKey) { e.preventDefault(); load(new URL(a.href, location.href)); return; }
    if (!up(e.target, '.sp-filt') && $('.sp-filtmenu') && !$('.sp-filtmenu').hidden) open(false);
  }, true);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && $('.sp-filtmenu') && !$('.sp-filtmenu').hidden) open(false, true);
  });
})();
