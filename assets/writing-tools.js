/* SongPress writing tools, for every place lyrics are written (the work editor, the phone editor, Sessions):
   - a line under the box with the syllables in the line you are on, and, in the phone editor and Sessions, rhymes for
     the word you are on (or have selected), asked of the Datamuse word service only when you press Rhymes (only that
     one word is sent);
   - in the work editor, "Earlier versions" of the words: compare any kept version with the words now, and bring it back.
   The syllable and diff maths is exported for tests/writing-tools.js. */
(function (root) {
  'use strict';

  /* ---------- maths (no page needed) ---------- */

  function syllables(word) {
    var w = String(word || '').toLowerCase().replace(/[^a-z]/g, '');
    if (!w) return 0;
    if (w.length <= 3) return 1;
    w = w.replace(/(?:[^laeiouy]es|[^laeiouy]ed|[^laeiouy]e)$/, '').replace(/^y/, '');
    var m = w.match(/[aeiouy]+/g);
    return Math.max(1, m ? m.length : 1);
  }

  /* ChordPro chords ([G]) and section tags ({chorus}) are not sung. A line that is only chords counts nothing. */
  function lineSyllables(line) {
    var t = String(line || '').replace(/\[[^\]]*\]/g, '').replace(/\{[^}]*\}/g, '').replace(/<\/?[a-z][^<>]*>/gi, ''); /* chords, tags and <b> are not sung */
    if (/^\s*([A-G][#b]?(m|maj|min|sus|dim|aug|add)?\d*(\/[A-G][#b]?)?\s*)+$/.test(t)) return 0; // a chord line in "chords and lyrics"
    var n = 0;
    (t.match(/[A-Za-z']+/g) || []).forEach(function (w) { n += syllables(w); });
    return n;
  }

  /* Line diff (longest common subsequence): [['=',line],['-',line],['+',line]...] from a to b. */
  function diff(a, b) {
    a = String(a || '').split('\n'); b = String(b || '').split('\n');
    var n = a.length, m = b.length, i, j, L = [];
    for (i = 0; i <= n; i++) { L.push(new Array(m + 1).fill(0)); }
    for (i = n - 1; i >= 0; i--) for (j = m - 1; j >= 0; j--) L[i][j] = a[i] === b[j] ? L[i + 1][j + 1] + 1 : Math.max(L[i + 1][j], L[i][j + 1]);
    var out = []; i = 0; j = 0;
    while (i < n && j < m) {
      if (a[i] === b[j]) { out.push(['=', a[i]]); i++; j++; }
      else if (L[i + 1][j] >= L[i][j + 1]) { out.push(['-', a[i]]); i++; }
      else { out.push(['+', b[j]]); j++; }
    }
    while (i < n) out.push(['-', a[i++]]);
    while (j < m) out.push(['+', b[j++]]);
    return out;
  }

  var M = { syllables: syllables, lineSyllables: lineSyllables, diff: diff };
  if (typeof module !== 'undefined' && module.exports) { module.exports = M; return; }
  root.SPWriting = M;
  if (typeof document === 'undefined') return;

  /* ---------- the helper line under each lyrics box ---------- */

  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }

  function wordAt(ta) {
    var v = ta.value, s = ta.selectionStart, e = ta.selectionEnd;
    if (e > s) return v.slice(s, e).replace(/[^A-Za-z']/g, '');
    var a = s, b = s;
    while (a > 0 && /[A-Za-z']/.test(v[a - 1])) a--;
    while (b < v.length && /[A-Za-z']/.test(v[b])) b++;
    return v.slice(a, b).replace(/^'+|'+$/g, '');
  }

  function attach(ta) {
    if (ta.getAttribute('data-sp-wt')) return;
    ta.setAttribute('data-sp-wt', '1');
    var rhymes = !ta.classList.contains('spe-chart'); /* the works editor's boxes have the syllables only */
    var bar = el('div', 'sp-wt'), info = el('span', 'sp-wt-info'), btn = el('button', 'sp-wt-btn', 'Rhymes'), out = el('div', 'sp-wt-out');
    btn.type = 'button';
    bar.appendChild(info); if (rhymes) bar.appendChild(btn);
    var after = ta.parentNode.classList && ta.parentNode.classList.contains('spl-ink') ? ta.parentNode : ta;
    if (rhymes) after.parentNode.insertBefore(out, after.nextSibling);
    after.parentNode.insertBefore(bar, after.nextSibling);
    function paint() {
      var v = ta.value, at = ta.selectionStart || 0, ln = v.slice(0, at).split('\n').length, line = v.split('\n')[ln - 1] || '';
      var w = rhymes ? wordAt(ta) : '';
      info.textContent = 'Line ' + ln + ': ' + lineSyllables(line) + ' syllables' + (w ? ' · "' + w + '"' : '');
      btn.disabled = !w;
    }
    ['keyup', 'click', 'select', 'input', 'focus'].forEach(function (ev) { ta.addEventListener(ev, paint); });
    btn.addEventListener('click', function () {
      var w = wordAt(ta);
      if (!w) return;
      out.textContent = '…';
      Promise.all([
        fetch('https://api.datamuse.com/words?rel_rhy=' + encodeURIComponent(w) + '&max=40').then(function (r) { return r.json(); }),
        fetch('https://api.datamuse.com/words?rel_nry=' + encodeURIComponent(w) + '&max=20').then(function (r) { return r.json(); })
      ]).then(function (res) {
        out.textContent = '';
        var add = function (label, list) {
          if (!list.length) return;
          var p = el('p', 'sp-wt-row'); p.appendChild(el('b', '', label + ' '));
          list.forEach(function (x) {
            var c = el('button', 'sp-wt-word', x.word + (x.numSyllables ? ' (' + x.numSyllables + ')' : ''));
            c.type = 'button';
            c.addEventListener('click', function () { if (navigator.clipboard) navigator.clipboard.writeText(x.word); c.classList.add('copied'); });
            p.appendChild(c);
          });
          out.appendChild(p);
        };
        add('Rhymes', res[0]); add('Near', res[1]);
        if (!res[0].length && !res[1].length) out.textContent = 'No rhymes found for "' + w + '".';
      }).catch(function () { out.textContent = 'Rhymes could not be loaded (no connection?).'; });
    });
    paint();
  }

  function scan() {
    Array.prototype.forEach.call(document.querySelectorAll('textarea.spe-chart[name="lyrics"], textarea.spe-chart[name="chords_lyrics"], #spe-chordpro, .songpress-pedit textarea[name="lyrics"], .songpress-pedit textarea[name="chords_lyrics"], .songpress-pedit textarea[name="chordpro"], #spl-lyrics'), attach);
  }

  /* ---------- earlier versions (work editor) ---------- */

  function versions(btn) {
    var C = JSON.parse(btn.getAttribute('data-cfg') || '{}'), T = C.t || {};
    var box = el('div', 'sp-lv'), card = el('div', 'sp-lv-card'), head = el('div', 'sp-lv-head'), list = el('div', 'sp-lv-list'), view = el('div', 'sp-lv-view');
    head.appendChild(el('h3', '', T.title));
    var x = el('button', 'spe-btn', T.close); x.type = 'button'; head.appendChild(x);
    card.appendChild(head); card.appendChild(el('p', 'spe-help', T.diff)); var body = el('div', 'sp-lv-body'); body.appendChild(list); body.appendChild(view); card.appendChild(body);
    box.appendChild(card); document.body.appendChild(box);
    function close() { box.remove(); }
    x.addEventListener('click', close);
    box.addEventListener('click', function (e) { if (e.target === box) close(); });
    list.textContent = T.loading;
    var f = new FormData(); f.append('action', 'songpress_lyric_versions'); f.append('n', C.n); f.append('song', C.song);
    fetch(C.ajax, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
      list.textContent = '';
      var vs = (j && j.success && j.data.versions) || [];
      if (!vs.length) { list.textContent = T.none; return; }
      vs.forEach(function (v) {
        var b = el('button', 'sp-lv-item'); b.type = 'button';
        b.appendChild(el('b', '', (T.fields || {})[v.field] || v.field)); b.appendChild(el('span', '', v.when)); b.appendChild(el('small', '', v.who));
        b.addEventListener('click', function () {
          Array.prototype.forEach.call(list.children, function (c) { c.classList.toggle('on', c === b); });
          var ta = document.querySelector('textarea[name="' + v.field + '"]');
          view.textContent = '';
          var pre = el('pre', 'sp-lv-diff');
          diff(v.body, ta ? ta.value : '').forEach(function (d) { var s = el('span', d[0] === '-' ? 'del' : d[0] === '+' ? 'add' : '', (d[0] === '=' ? '  ' : d[0] + ' ') + d[1] + '\n'); pre.appendChild(s); });
          view.appendChild(pre);
          if (ta) {
            var use = el('button', 'spe-save', T.use); use.type = 'button';
            use.addEventListener('click', function () {
              ta.value = v.body;
              ta.dispatchEvent(new Event('input', { bubbles: true })); ta.dispatchEvent(new Event('change', { bubbles: true }));
              view.appendChild(el('p', 'spe-help', T.used));
            });
            view.insertBefore(use, pre);
          }
        });
        list.appendChild(b);
      });
      if (list.firstChild) list.firstChild.click();
    }).catch(function () { list.textContent = T.none; });
  }

  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('.spe-lv-open'); if (b) versions(b); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scan); else scan();
})(typeof window !== 'undefined' ? window : this);
