/* Settings > Register: each song's row saves by itself (its Save button, or Enter), so the list stays where it is.
   Only the boxes that changed are sent, with what they showed before. Leaving for another page of the list saves first. */
(function () {
  'use strict';
  var root = document.getElementById('sprg'); if (!root || root.dataset.on) return; root.dataset.on = '1';

  function boxes(row) { return [].slice.call(row.querySelectorAll('[data-k]')); }
  function val(b) { return b.type === 'checkbox' ? (b.checked ? '1' : '') : b.value.trim(); }
  function was(b) { var w = b.getAttribute('data-was') || ''; return b.type === 'checkbox' ? (w === '1' ? '1' : '') : w; }
  function changed(row) { return boxes(row).filter(function (b) { return val(b) !== was(b); }); }
  function say(row, text, cls) { var p = row.querySelector('.sprg-say'); if (p) { p.textContent = text || ''; p.className = 'sprg-say' + (cls ? ' ' + cls : ''); } }
  function rowOf(el) { return el.closest ? el.closest('.sprg-row') : null; }
  function look(row) {
    var c = changed(row), b = row.querySelector('.sprg-save');
    if (b && !row.busy) b.disabled = !c.length;
    row.classList.toggle('edited', !!c.length);
  }

  function edit(e) {
    var b = e.target, row = rowOf(b), k = b.getAttribute && b.getAttribute('data-k');
    if (!row || !k) return;
    if (b.type === 'checkbox' && b.checked) { // ticked: registered today, unless a day is there
      var d = row.querySelector('[data-k="' + k.replace('_on', '_date') + '"]');
      if (d && !d.value.trim()) { d.value = root.dataset.today; d.dispatchEvent(new Event('change', { bubbles: true })); }
    }
    b.classList.remove('bad'); row.sure = false; say(row, ''); look(row);
  }
  root.addEventListener('input', edit);
  root.addEventListener('change', edit);

  /* The buttons above the list count along: a song that got its last number leaves the counts it was in. */
  function count(before, after) {
    [].forEach.call(root.querySelectorAll('[data-n]'), function (i) {
      var k = i.getAttribute('data-n'), d = (after.indexOf(k) < 0 ? 0 : 1) - (before.indexOf(k) < 0 ? 0 : 1);
      if (d) i.textContent = Math.max(0, parseInt(i.textContent, 10) + d);
    });
  }

  function save(row) {
    var c = changed(row); if (!c.length) return Promise.resolve(true); if (row.busy) return row.busy;
    var b = row.querySelector('.sprg-save'), f = new FormData(), now = {}, old = {};
    c.forEach(function (x) { now[x.getAttribute('data-k')] = val(x); old[x.getAttribute('data-k')] = was(x); });
    f.append('action', 'songpress_register_save'); f.append('_wpnonce', root.dataset.nonce); f.append('family', row.getAttribute('data-fam'));
    f.append('new', JSON.stringify(now)); f.append('was', JSON.stringify(old)); if (row.sure) f.append('sure', '1');
    boxes(row).forEach(function (x) { x.readOnly = true; }); b.disabled = true; row.classList.add('busy'); say(row, '');
    function back(text, at) {
      row.busy = null; row.classList.remove('busy'); boxes(row).forEach(function (x) { x.readOnly = false; if (at && at.indexOf(x.getAttribute('data-k')) >= 0) x.classList.add('bad'); });
      look(row); say(row, text, 'bad'); return false;
    }
    row.busy = fetch(root.dataset.ajax, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (a) {
      var d = (a && a.data) || {};
      if (!a || !a.success) { row.sure = !!d.ask; return back(d.msg || root.dataset.lost, d.at); }
      var t = document.createElement('div'); t.innerHTML = d.row;
      var fresh = t.firstChild, at = document.activeElement && row.contains(document.activeElement) ? document.activeElement.getAttribute('data-k') : '';
      count((row.getAttribute('data-in') || '').split(' '), d['in'] || []);
      row.parentNode.replaceChild(fresh, row);
      if (fresh.getAttribute('data-fam')) say(fresh, root.dataset.saved, 'ok');
      var to = at ? fresh.querySelector('[data-k="' + at + '"]') : null; if (to) to.focus();
      return true;
    }).catch(function () { return back(root.dataset.lost); });
    return row.busy;
  }

  root.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('.sprg-save') : null;
    if (b) { save(rowOf(b)); return; }
    var a = e.target.closest ? e.target.closest('a[href]') : null, open = a ? [].filter.call(root.querySelectorAll('.sprg-row'), function (r) { return changed(r).length; }) : [];
    if (!open.length || e.metaKey || e.ctrlKey || a.target) return;
    e.preventDefault();
    Promise.all(open.map(save)).then(function (ok) {
      var no = ok.indexOf(false);
      if (no < 0) location.href = a.href; else open[no].scrollIntoView({ block: 'center' });
    });
  });
  root.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || e.target.type === 'checkbox' || !e.target.getAttribute('data-k')) return;
    e.preventDefault(); var row = rowOf(e.target); setTimeout(function () { save(row); }, 0); // a typed date is put in order first
  });
  window.addEventListener('beforeunload', function (e) { if (root.querySelector('.sprg-row.edited')) { e.preventDefault(); e.returnValue = ''; } });
})();
