/* SongPress ChordPro tool. Runs only in this browser: it reads and writes no database and sends nothing anywhere. */
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var ed = $('ct-text'), pv = $('ct-preview'), diag = $('ct-diagrams');
  var SHARP = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'];
  var FLAT = ['C', 'Db', 'D', 'Eb', 'E', 'F', 'Gb', 'G', 'Ab', 'A', 'Bb', 'B'];
  var T = window.SPTags, CH = window.SPChords, diagram = CH.diagram, IDX = CH.IDX; /* assets/chordpro-tags.js reads the chart, assets/chord-shapes.js the chords */
  var useFlats = false;
  var TR = { n: 0, fl: false }; /* sheet view: semitones to transpose by, and whether to spell with flats */
  (function () { var q = /[?&]tr=(-?\d+)/.exec(location.search); if (q) TR.n = parseInt(q[1], 10) || 0; TR.fl = /[?&]fl=1/.test(location.search); }());

  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

  function shift(note, n) {
    if (IDX[note] === undefined) return note;
    var i = (IDX[note] + n) % 12; if (i < 0) i += 12;
    return (useFlats ? FLAT : SHARP)[i];
  }
  function transChord(c, n) {
    var p = CH.parse(c);
    if (!p) return c;
    return p.pre + shift(p.root, n) + p.q + (p.bass ? '/' + shift(p.bass, n) : '') + p.post;
  }
  /* two ways of writing the same key (Bb and A#, Am and A minor) */
  function sameKey(a, b) {
    var re = /^\s*([A-G][#b]?)\s*(m(?!aj)|min|minor)?/i, x = re.exec(String(a || '')), y = re.exec(String(b || ''));
    if (!x || !y) return String(a || '').trim().toLowerCase() === String(b || '').trim().toLowerCase();
    var nx = IDX[x[1].charAt(0).toUpperCase() + x[1].slice(1)], ny = IDX[y[1].charAt(0).toUpperCase() + y[1].slice(1)];
    return nx === ny && !!x[2] === !!y[2];
  }
  /* a chart with no {key}: the key its chords are in, taken as the first or last chord (a song nearly always starts or ends on it), whichever is played more */
  function keyOf(t) {
    var cs = [];
    chordList(t).forEach(function (c) { var p = CH.parse(c); if (p) cs.push(p.root + (/^m(?!aj)/.test(p.q) ? 'm' : '')); });
    if (!cs.length) return '';
    var a = cs[0], z = cs[cs.length - 1];
    if (a === z) return a;
    var n = function (c) { return cs.filter(function (x) { return x === c; }).length; };
    return n(z) > n(a) ? z : a;
  }
  /* every chord and the {key}, moved by n semitones; guitar tab stays as typed */
  function transText(t, n) {
    var tab = {};
    T.read(t).forEach(function (e) { if (e.raw) tab[e.line] = 1; });
    return t.split('\n').map(function (l, i) {
      if (tab[i]) return l;
      return l.replace(/\[([^\]]+)\]/g, function (a, c) { return '[' + transChord(c, n) + ']'; })
        .replace(/(\{\s*(?:meta\s*[:\s]\s*)?(?:key|k)\s*[:\s]\s*)([A-G][#b]?)(?=[^a-z]|m|$)/gi, function (a, h, r) { return h + shift(r.charAt(0).toUpperCase() + r.slice(1).toLowerCase(), n); });
    }).join('\n');
  }

  /* render */
  function renderLine(line) {
    var segs = [], re = /\[([^\]]*)\]/g, last = 0, m, chord = '';
    while ((m = re.exec(line))) {
      segs.push([chord, line.slice(last, m.index)]);
      chord = m[1]; last = re.lastIndex;
    }
    segs.push([chord, line.slice(last)]);
    if (segs.length === 2 && segs[0][0] === '' && segs[0][1] === '' && segs[1][0] === '') return '<div class="cl"><span class="cb"><i></i><b>' + esc(segs[1][1]) + '</b></span></div>';
    return '<div class="cl">' + segs.filter(function (s) { return s[0] !== '' || s[1] !== ''; }).map(function (s) {
      return '<span class="cb"><i>' + (s[0] ? esc(s[0]) : '&nbsp;') + '</i><b>' + (s[1] === '' ? '&nbsp;' : esc(s[1])) + '</b></span>';
    }).join('') + '</div>';
  }
  /* chordpro.org: one directive to a line. A line of tags such as "{time: 4/4} | {tempo: 76} | {key: G}" is read as
     those tags, one per line, and .pro and Copy write them that way (assets/section-palette.js has the same). */
  var JOINED = /^\s*\{[^{}\n]*\}(?:[ \t]*\|?[ \t]*\{[^{}\n]*\})+\s*$/;
  function std(text) {
    return String(text == null ? '' : text).replace(/\r\n?/g, '\n').split('\n').map(function (l) { return JOINED.test(l) ? l.match(/\{[^{}\n]*\}/g).join('\n') : l; }).join('\n');
  }
  /* the heading a section has when the chart gives it none: {start_of_pre_chorus} is Pre chorus */
  function secName(k) { return k.replace(/^start_of_/, '').replace(/_/g, ' ').replace(/^./, function (c) { return c.toUpperCase(); }); }
  function lines(s) { return esc(s).replace(/\n/g, '<br>'); }
  function render(text) {
    var out = [], tab = false, open = false;
    function end() { if (open) out.push('</section>'); open = false; }
    T.read(text).forEach(function (e) {
      if (e.raw) { out.push((tab ? '\n' : '<pre class="tab">') + esc(e.text)); tab = true; return; }
      if (tab) { out.push('</pre>'); tab = false; }
      if (e.tag) {
        var k = e.tag.name, a = e.tag.value;
        if (k === 'title') out.push('<h1>' + esc(a) + '</h1>');
        else if (/^(subtitle|artist|authors?|writers?|composer|lyricist)$/.test(k)) out.push('<p class="sub">' + esc(a) + '</p>');
        else if (k === 'key' || k === 'capo' || k === 'tempo' || k === 'time') out.push('<span class="meta">' + esc(secName(k)) + ': ' + esc(a) + '</span> ');
        else if (/^(comment|comment_italic|comment_box|highlight)$/.test(k)) out.push('<p class="comment">' + esc(a) + '</p>');
        else if (k === 'chorus') out.push('<p class="comment">' + lines(T.label(a) || 'Chorus') + '</p>');
        else if (k === 'start_of_tab') { if (T.label(a)) out.push('<h4>' + lines(T.label(a)) + '</h4>'); }
        else if (/^start_of_/.test(k)) { end(); open = true; out.push('<section class="sec ' + esc(secName(k).toLowerCase()) + '"><h4>' + lines(T.label(a) || secName(k)) + '</h4>'); }
        else if (/^end_of_/.test(k) && k !== 'end_of_tab') end();
        return;
      }
      if (e.text.trim() === '') { out.push('<div class="gap"></div>'); return; }
      out.push(renderLine(e.text));
    });
    if (tab) out.push('</pre>');
    end();
    return out.join('');
  }

  /* guitar tab, as typed, in letters of one width, small enough for a column w points wide. A line too long even at the
     smallest size goes on under itself, all six strings together, at a bar line where there is one. */
  function tabHtml(ls, w) {
    var most = Math.floor(w / (5 * 0.61)), out = [], grp = [], long = 1;
    function flush() {
      var len = Math.max.apply(null, grp.map(function (l) { return l.length; }).concat(0));
      while (len > most) {
        var at = most, k;
        for (k = most; k > most / 2; k--) if (grp.every(function (l) { return l.length < k || l.charAt(k - 1) === '|'; })) { at = k; break; }
        out = out.concat(grp.map(function (l) { return l.slice(0, at); }), '');
        grp = grp.map(function (l) { return l.slice(at); }); len -= at;
      }
      out = out.concat(grp); grp = [];
    }
    ls.forEach(function (l) { l = l.replace(/\t/g, '    ').replace(/\s+$/, ''); if (l === '') { flush(); out.push(''); } else grp.push(l); });
    flush();
    out.forEach(function (l) { long = Math.max(long, l.length); });
    return '<pre class="sh-tab" style="font-size:' + Math.min(8.5, Math.floor(w / (long * 0.61) * 10) / 10) + 'pt">' + esc(out.join('\n')) + '</pre>';
  }

  function copyMark(l) { l = String(l).trim(); return /^(©|\(c\)|copyright\b)/i.test(l) ? l : '© ' + l; }
  /* SongSelect-style printable sheet: title block, key | tempo | time, two columns, numbered sections, chords bold over the words, CCLI line at the foot */
  function buildSheet(text) {
    var meta = { title: '', by: [], credits: [], key: '', tempo: '', time: '', ccli: '', iswc: '', copy: [] }, secs = [], cur = null, counts = {}, loose = [];
    var pending = '';
    function open(label) { cur = { label: label, lines: [], brk: pending }; pending = ''; secs.push(cur); }
    function add(html) { (cur || (open(''), cur)).lines.push(html); }
    /* the chord diagrams first: they take room from the columns, which sets how large a tab can be */
    var rail = '', nd = 0, defs = CH.defsIn(text);
    chordsIn(text).forEach(function (c) { var f = CH.lookup(c, defs); if (f) { rail += '<figure>' + diagram(c, f.f, f.base) + '</figure>'; nd++; } });
    var colw = nd > 9 ? 190 : (nd ? 214 : 240), tab = null, tabsec = false; /* points */
    function tabEnd() { if (tab) { while (tab.length && !tab[tab.length - 1].trim()) tab.pop(); if (tab.length) add(tabHtml(tab, colw)); } tab = null; }
    T.read(text).forEach(function (e) {
      if (e.raw) { (tab = tab || []).push(e.text); return; }
      tabEnd();
      if (e.tag) {
        var k = e.tag.name, a = e.tag.value;
        if (k === 'title') meta.title = a;
        else if (/^(authors?|writers?|subtitle|artist|composer|lyricist|words|music)$/.test(k)) { a.split(/\s*[,|]\s*/).forEach(function (x) { if (x) meta.by.push(x); }); } /* one name at a time, shown with " | " between */
        else if (k === 'key') meta.key = a;
        else if (k === 'tempo') meta.tempo = a;
        else if (k === 'time') meta.time = a;
        else if (k === 'ccli' || k === 'ccli_song') meta.ccli = a.replace(/^(ccli\s*)?(song\s*)?(#|no\.?|number)?\s*/i, ''); /* {meta: ccli 1234567}, the standard's form, or a plain {ccli: } */
        else if (k === 'iswc') meta.iswc = a;
        else if (k === 'copyright') { if (a && meta.copy.indexOf(a) < 0) meta.copy.push(a); }
        else if (k === 'column_break') { pending = 'col'; if (cur && cur.lines.length) open(''); } /* chordpro.org gives cb to both column_break and comment_box: a bare {cb} is a break, {cb: text} a box */
        else if (/^(new_page|new_physical_page)$/.test(k)) { pending = 'page'; if (cur && cur.lines.length) open(''); }
        else if (/^(comment|comment_italic|comment_box|highlight)$/.test(k)) add('<p class="sh-note' + (k === 'comment_box' ? ' sh-box' : '') + '">' + esc(a) + '</p>');
        else if (k === 'chorus') { var lc = T.label(a) || 'Chorus'; cur = null; open(lc); add('<p class="sh-note">' + esc('(repeat)') + '</p>'); cur = null; }
        else if (k === 'start_of_tab') { tabsec = !!T.label(a); if (tabsec) open(T.label(a)); }
        else if (k === 'end_of_tab') { if (tabsec) cur = null; tabsec = false; }
        else if (/^start_of_/.test(k)) {
          var kind = secName(k), label = T.label(a);
          if (!label) { counts[kind] = (counts[kind] || 0) + 1; label = kind + (/^(verse|chorus|bridge|prechorus|pre chorus|tag|refrain|part)$/i.test(kind) ? ' ' + counts[kind] : ''); }
          open(label);
        } else if (/^end_of_/.test(k)) cur = null;
        return;
      }
      if (e.text.trim() === '') { if (cur && !cur.lines.length) return; if (!cur) return; add('<div class="gap"></div>'); return; }
      add(renderLine(e.text));
    });
    tabEnd();
    var C = window.SP_SHEET || {}; /* a chart that belongs to a work: the work's details win, and the chart's fill what the work leaves empty */
    if (C.title) meta.title = C.title;
    if (C.by) meta.by = String(C.by).split(/\s*[,|]\s*/).filter(Boolean);
    if (C.key) { /* the Key is the key the chords are in (the chart's own {key}, moved with any transposing); the work's key is the original */
      if (!meta.key) meta.key = keyOf(text) || (function () { var km = /^([A-G][#b]?)(.*)$/.exec(C.key); return TR.n && km ? shift(km[1], TR.n) + km[2] : C.key; }());
      meta.orig = String(C.key).trim();
    }
    if (!meta.key) meta.key = keyOf(text); /* no key on the work or in the chart: the key the chords are in */
    if (C.tempo && String(C.tempo) !== '0') meta.tempo = C.tempo;
    if (C.time) meta.time = C.time;
    meta.by = meta.by.filter(function (x, i, a) { return a.indexOf(x) === i; });
    var firstC = 0, by = meta.by.join(' | '), mt = [];
    if (meta.time) mt.push('Time - ' + meta.time); /* the third row: time signature, tempo, key */
    if (meta.tempo) mt.push('Tempo - ' + meta.tempo);
    if (meta.key) mt.push('Key - ' + meta.key + (meta.orig && !sameKey(meta.orig, meta.key) ? ' (Originally ' + meta.orig + ')' : ''));
    var num = (meta.ccli || C.ccli) ? 'CCLI Song # ' + (meta.ccli || C.ccli) : ((meta.iswc || C.iswc) ? 'ISWC ' + (meta.iswc || C.iswc) : '');
    var foot = [];
    /* copyright lines: the chart's {copyright: year owner} tags, or with none the work's own (Written on year and publishers);
       each gets a © on the sheet unless it already starts with ©, (c) or Copyright. The publisher information in Settings
       prints only on a sheet with no copyright line. */
    var cps = meta.copy.length ? meta.copy : (C.copyright || []);
    cps.forEach(function (l) { foot.push(esc(copyMark(l))); });
    if (!cps.length && C.publisher) C.publisher.split(/\r?\n/).forEach(function (l) { if (l.trim()) foot.push(esc(l.trim())); });
    if (num) foot.push(esc(num)); /* the CCLI song number (or with none the ISWC) under the copyright lines, once: the chart's, or else the work's */
    var h = '<header class="sh-head">' + (C.logo ? '<img class="sh-logo" src="' + esc(C.logo) + '" alt="">' : '') + '<h1>' + esc(meta.title || 'Untitled') + '</h1>' + (by ? '<p class="sh-by">' + esc(by) + '</p>' : '') + (mt.length ? '<p class="sh-mt">' + esc(mt.join(' | ')) + '</p>' : '') + '</header><div class="sh-cols">';
    secs.forEach(function (sc, i) {
      h += '<section class="sh-sec"' + (sc.brk ? ' data-brk="' + sc.brk + '"' : '') + (!firstC && /^chorus/i.test(sc.label) && (firstC = i + 1) ? ' data-chorus="1"' : '') + '>' + (sc.label ? '<h4>' + lines(sc.label.toUpperCase()) + '</h4>' : '') + sc.lines.join('') + '</section>';
    });
    h += '</div>' + (nd ? '<aside class="sh-rail' + (nd > 9 ? ' sh-rail2' : '') + '" aria-label="Chord diagrams">' + rail + '</aside>' : '') + '<footer class="sh-foot">' + foot.join('<br>') + '</footer>';
    return h;
  }

  /* Pages of two columns of whole sections, laid out by hand so no browser can split a section and strand a line or two in column two. Each page is 9.9in tall, the letter page less its .5in print margins and a tenth more, so the copyright lines are a footer, as in Word: their last line ends .6in above the bottom of the paper on every page, wherever the lyrics stop, and the lyrics stop above them. Page one: the second column starts after the first chorus when everything fits on the page, otherwise the most even split. A longer song fills column one, then column two, then the next page. */
  var PAGE = 950.4; /* 9.9in at 96px to the inch */
  function layoutSheet(sh) {
    var cols = sh.querySelector('.sh-cols');
    if (!cols || sh.querySelector('.sh-page')) return;
    var secs = [].slice.call(cols.querySelectorAll('.sh-sec'));
    if (!secs.length) { makePages(sh, [cols], []); return; }
    var old = sh.style.cssText, hidden = sh.offsetHeight === 0;
    if (hidden) sh.style.cssText = 'display:block;position:absolute;left:-9999px;top:0;width:816px;padding:48px 58px 72px;box-sizing:border-box;transform:none';
    var wrap = document.createElement('div');
    var A = document.createElement('div'); A.className = 'sh-col';
    var rail = sh.querySelector('.sh-rail');
    var G = document.createElement('div'); G.className = 'sh-cols' + (rail ? ' sh-has-rail' + (rail.classList.contains('sh-rail2') ? ' sh-rail2w' : '') : ''); G.appendChild(A);
    var B0 = document.createElement('div'); B0.className = 'sh-col'; G.appendChild(B0);
    if (rail) G.appendChild(rail);
    cols.parentNode.replaceChild(wrap, cols); wrap.appendChild(G);
    secs.forEach(function (x) { A.appendChild(x); });
    var hs = secs.map(function (x) { return x.offsetHeight + 21; });
    var head = sh.querySelector('.sh-head'), foot = sh.querySelector('.sh-foot');
    var fr = foot && foot.textContent.trim() ? foot.offsetHeight + 14 : 0, room = PAGE - fr; /* the footer keeps its own room on every page, however many lines it has */
    var avail1 = room - (head ? head.offsetHeight + 36 : 0) /* the heading and the blank row under it */, availN = room;
    var ch = -1; secs.forEach(function (x, i) { if (ch < 0 && x.getAttribute('data-chorus')) ch = i; });
    var total = hs.reduce(function (a, b) { return a + b; }, 0);
    function range(i, j) { var t = 0; for (var k = i; k < j; k++) t += hs[k]; return t; }
    function range0(i, j) { var r = []; for (var k = i; k < j; k++) r.push(k); return r; }
    var plan = [], tall = []; /* pages: [[colA indexes], [colB indexes]] */
    var explicit = secs.some(function (x) { return x.getAttribute('data-brk'); });
    var pick = -1;
    if (!explicit) {
      if (total <= avail1) pick = secs.length; /* everything fits in the first column: leave it there */
      else if (secs.length > 1) {
        if (ch > -1 && ch < secs.length - 1 && range(0, ch + 1) <= avail1 && range(ch + 1, secs.length) <= avail1) pick = ch + 1;
        else { var bm = 1e9; for (var k = 1; k < secs.length; k++) { var m = Math.max(range(0, k), range(k, secs.length)); if (m <= avail1 && m < bm) { bm = m; pick = k; } } }
      }
    }
    if (pick > -1) plan.push([range0(0, pick), range0(pick, secs.length)]);
    else {
      /* fill column one, then column two, then a new page; {column_break} starts the next column (or page) and {new_page} a page, and a column the chart breaks still never runs into the footer */
      var pg, c, used;
      var next = function () { pg = [[], []]; plan.push(pg); c = 0; used = 0; };
      next();
      secs.forEach(function (x, i) {
        var b = x.getAttribute('data-brk'), any = pg[0].length || pg[1].length;
        if (b === 'page' && any) next();
        else if (b === 'col' && any) { if (c === 0 && pg[0].length) { c = 1; used = 0; } else next(); }
        var cap = plan.length === 1 ? avail1 : availN;
        if (used + hs[i] > cap && pg[c].length) { if (c === 0) { c = 1; used = 0; } else next(); }
        pg[c].push(i); used += hs[i];
        if (used > (plan.length === 1 ? avail1 : availN)) tall[plan.length - 1] = 1; /* one section taller than a whole page: that page grows rather than lose lines */
      });
    }
    var groups = plan.map(function (pg, pi) {
      var g = document.createElement('div'); g.className = 'sh-cols' + (!pi && rail ? ' sh-has-rail' + (rail.classList.contains('sh-rail2') ? ' sh-rail2w' : '') : '');
      pg.forEach(function (ixs) { var c = document.createElement('div'); c.className = 'sh-col'; ixs.forEach(function (k) { c.appendChild(secs[k]); }); g.appendChild(c); });
      if (!pi && rail) g.appendChild(rail);
      return g;
    });
    wrap.parentNode.removeChild(wrap);
    makePages(sh, groups, tall, fr);
    if (hidden) sh.style.cssText = old;
  }
  /* each page: the heading on page one, that page's columns, and the copyright lines as its footer */
  function makePages(sh, groups, tall, fr) {
    var head = sh.querySelector('.sh-head'), foot = sh.querySelector('.sh-foot');
    var book = document.createElement('div'); book.className = 'sh-book';
    sh.insertBefore(book, sh.firstChild);
    groups.forEach(function (g, i) {
      var p = document.createElement('div'); p.className = 'sh-page' + (tall[i] ? ' sh-tall' : '');
      if (tall[i] && fr) p.style.paddingBottom = fr + 'px'; /* a page that grows keeps the footer under its last line */
      if (!i && head) p.appendChild(head);
      p.appendChild(g);
      if (foot) p.appendChild(i ? foot.cloneNode(true) : foot);
      book.appendChild(p);
    });
  }
  function printSheet() {
    /* the SongPress Mac app prints from 0.7.0; an older one ignores the request, so say how to get it */
    var nat = null;
    try { nat = window.top.SongPressNative; } catch (e) {}
    if (nat && nat.app === 'mac' && !nat.print) { alert('To print or save a PDF, update the SongPress app first: choose SongPress > Check for Updates…, then Update Now.'); return; }
    var box = document.getElementById('ct-sheet');
    if (!box) { box = document.createElement('div'); box.id = 'ct-sheet'; document.body.appendChild(box); }
    box.innerHTML = buildSheet(TR.n ? transText(ed.value, TR.n) : ed.value); /* as transposed on screen */
    layoutSheet(box);
    document.body.classList.add('ct-printing');
    var done = function () { document.body.classList.remove('ct-printing'); window.removeEventListener('afterprint', done); };
    window.addEventListener('afterprint', done);
    window.print();
  }

  /* chords over lyrics to ChordPro */
  function isChordLine(l) {
    var t = l.trim().split(/\s+/).filter(Boolean);
    return t.length > 0 && t.every(function (x) { return /^[A-G][#b]?(m|maj|min|dim|aug|sus|add|M)?\d*(sus\d|add\d|\+|°|ø)?(\/[A-G][#b]?)?$/.test(x); });
  }
  function convert(text) {
    var lines = text.split(/\r\n|\r|\n/), out = [];
    for (var i = 0; i < lines.length; i++) {
      if (isChordLine(lines[i]) && i + 1 < lines.length && !isChordLine(lines[i + 1]) && lines[i + 1].trim() !== '') {
        var ch = lines[i], ly = lines[i + 1], pos = [], re = /\S+/g, m;
        while ((m = re.exec(ch))) pos.push([m.index, m[0]]);
        var res = '', last = 0;
        pos.forEach(function (p) {
          var at = Math.min(p[0], ly.length);
          res += ly.slice(last, at) + '[' + p[1] + ']'; last = at;
        });
        out.push(res + ly.slice(last)); i++;
      } else if (isChordLine(lines[i])) {
        out.push(lines[i].trim().split(/\s+/).map(function (c) { return '[' + c + ']'; }).join(' '));
      } else out.push(lines[i]);
    }
    return out.join('\n');
  }
  /* ChordPro to chords over lyrics (plain text) */
  function toPlain(text) {
    var out = [];
    T.read(text).forEach(function (e) {
      if (e.raw) { out.push(e.text); return; }
      if (e.tag) {
        var k = e.tag.name, a = e.tag.value, l = T.label(a).replace(/\n/g, ' ');
        if (k === 'title') out.push(a);
        else if (/^(comment|comment_italic|comment_box|highlight)$/.test(k)) out.push('[' + a + ']');
        else if (k === 'chorus') out.push('[' + (l || 'Chorus') + ']');
        else if (k === 'start_of_tab') { if (l) out.push('[' + l + ']'); }
        else if (/^start_of_/.test(k)) out.push('[' + (l || secName(k)) + ']');
        return;
      }
      var line = e.text;
      var re = /\[([^\]]*)\]/g, last = 0, m, chords = '', words = '';
      while ((m = re.exec(line))) {
        words += line.slice(last, m.index); last = re.lastIndex;
        while (chords.length < words.length) chords += ' ';
        chords += m[1] + ' ';
      }
      words += line.slice(last);
      if (chords.trim()) out.push(chords.replace(/\s+$/, ''));
      out.push(words);
    });
    return out.join('\n');
  }

  /* guitar chord diagrams: assets/chord-shapes.js (the built-in shapes and the chart's own {define} lines) */
  function chordList(text) { /* in order, from the words and the comments; not from tab */
    var list = [], re = /\[([^\]]+)\]/g, m;
    T.read(text).forEach(function (e) {
      var l = e.text !== undefined ? (e.raw ? '' : e.text) : (/^(comment|comment_italic|comment_box|highlight)$/.test(e.tag.name) ? e.tag.value : '');
      while ((m = re.exec(l))) list.push(m[1]);
    });
    return list;
  }
  function chordsIn(text) { /* once each; (Am) is Am */
    var seen = {};
    return chordList(text).map(function (c) { return c.replace(/^\((.+)\)$/, '$1'); }).filter(function (c) { return seen['=' + c] ? false : (seen['=' + c] = true); });
  }


  function update() {
    var t = ed.value;
    pv.innerHTML = render(t);
    var cs = chordsIn(t), h = '', defs = CH.defsIn(t), dged = !!$('ct-dged');
    cs.forEach(function (c) {
      var f = CH.lookup(c, defs);
      if (dged) h += '<button type="button" class="ct-dg' + (f && f.own ? ' ct-dgown' : '') + '" data-dg="' + esc(c) + '" title="' + esc('Change the ' + c + ' diagram') + '">' + diagram(c, f ? f.f : [-1, -1, -1, -1, -1, -1], f ? f.base : 1) + '</button>';
      else if (f) h += '<figure>' + diagram(c, f.f, f.base) + '</figure>';
    });
    if (diag) diag.innerHTML = $('ct-showdiag').checked ? h : '';
    if (document.body.getAttribute('data-embed') !== '1' && document.body.getAttribute('data-sheetview') !== '1') { try { localStorage.setItem('songpress_chordtool', t); } catch (e) {} }
    if (sf) { clearTimeout(sfT); sfT = setTimeout(sendSheet, 120); }
  }
  /* the preview is the printable sheet in a frame (the sheet view), fed the chart as it is typed */
  var sf = $('ct-sheetframe'), sfReady = false, sfT = 0;
  function sendSheet() { if (sf && sfReady && sf.contentWindow) sf.contentWindow.postMessage({ spChart: ed.value }, location.origin); }
  if (sf) window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || !e.data || e.source !== sf.contentWindow) return;
    if (e.data.spSheetReady) { sfReady = true; sendSheet(); }
    if (typeof e.data.spSheetH === 'number') sf.style.height = Math.max(420, e.data.spSheetH) + 'px';
  });

  /* the chord diagram editor: tap a chord in the middle column, change its shape, and it is saved in the chart as
     {define: Name base-fret N frets …}, which the sheet, print and PDF use in place of the built-in shape */
  var dg = $('ct-dged'), dgName = '', dgF = null, dgBase = 1;
  function dgDraw() {
    var w = 170, h = 214, x0 = 25, gx = 24, y0 = 44, gy = 32, s = '<svg viewBox="0 0 ' + w + ' ' + h + '" width="' + w + '" height="' + h + '" class="ct-dgsvg">';
    for (var i = 0; i < 6; i++) s += '<line x1="' + (x0 + i * gx) + '" y1="' + y0 + '" x2="' + (x0 + i * gx) + '" y2="' + (y0 + 5 * gy) + '" class="ds"/>';
    for (var j = 0; j <= 5; j++) s += '<line x1="' + x0 + '" y1="' + (y0 + j * gy) + '" x2="' + (x0 + 5 * gx) + '" y2="' + (y0 + j * gy) + '" class="ds' + (j === 0 && dgBase === 1 ? ' nut' : '') + '"/>';
    if (dgBase > 1) s += '<text x="' + (x0 + 5 * gx + 8) + '" y="' + (y0 + gy / 2 + 4) + '" class="dx" style="font-size:12px">' + dgBase + 'fr</text>';
    var bar = CH.barreOf(dgF);
    if (bar) s += '<line x1="' + (x0 + bar[0] * gx) + '" y1="' + (y0 + gy / 2) + '" x2="' + (x0 + bar[1] * gx) + '" y2="' + (y0 + gy / 2) + '" class="db" style="stroke-width:16"/>';
    dgF.forEach(function (v, i) {
      var x = x0 + i * gx;
      if (v < 0) s += '<text x="' + x + '" y="' + (y0 - 12) + '" text-anchor="middle" class="dx" style="font-size:15px">x</text>';
      else if (v === 0) s += '<circle cx="' + x + '" cy="' + (y0 - 17) + '" r="6" class="do" style="stroke-width:2"/>';
      else if (!(bar && v === 1 && i >= bar[0] && i <= bar[1])) s += '<circle cx="' + x + '" cy="' + (y0 + (v - 0.5) * gy) + '" r="9" class="dd"/>';
      s += '<rect class="hit" data-s="' + i + '" data-f="0" x="' + (x - gx / 2) + '" y="0" width="' + gx + '" height="' + y0 + '"><title>' + 'String ' + (6 - i) + ': open or not played' + '</title></rect>';
      for (var k = 1; k <= 5; k++) s += '<rect class="hit" data-s="' + i + '" data-f="' + k + '" x="' + (x - gx / 2) + '" y="' + (y0 + (k - 1) * gy) + '" width="' + gx + '" height="' + gy + '"/>';
    });
    $('ct-dggrid').innerHTML = s + '</svg>';
    $('ct-dgbase').textContent = dgBase;
    var nn = CH.notesOf({ f: dgF, base: dgBase }).filter(function (x) { return x; });
    $('ct-dgtones').textContent = nn.length ? 'Notes, low to high: ' + nn.join(' ') : 'No strings played';
  }
  function dgOpen(name) {
    var defs = CH.defsIn(ed.value), L = CH.lookup(name, defs) || { f: [-1, -1, -1, -1, -1, -1], base: 1 };
    dgName = name; dgF = L.f.slice(); dgBase = L.base || 1;
    $('ct-dgname').textContent = name;
    $('ct-dgreset').hidden = !(defs[name]);
    dgDraw();
    if (dg.showModal) dg.showModal(); else dg.setAttribute('open', '');
  }
  if (dg) {
    if (diag) diag.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-dg]'); if (b) dgOpen(b.getAttribute('data-dg')); });
    $('ct-dggrid').addEventListener('click', function (e) {
      var r = e.target.closest && e.target.closest('.hit'); if (!r) return;
      var i = +r.getAttribute('data-s'), f = +r.getAttribute('data-f');
      if (f === 0) dgF[i] = dgF[i] === 0 ? -1 : 0;
      else dgF[i] = dgF[i] === f ? 0 : f;
      dgDraw();
    });
    dg.addEventListener('click', function (e) {
      var b = e.target.closest && e.target.closest('[data-dgbase]'); if (!b) return;
      dgBase = Math.max(1, Math.min(20, dgBase + parseInt(b.getAttribute('data-dgbase'), 10))); dgDraw();
    });
    dg.addEventListener('close', function () {
      var v = dg.returnValue; dg.returnValue = '';
      if (v === 'save') setText(CH.setDef(ed.value, dgName, { f: dgF, base: dgBase }));
      else if (v === 'reset') setText(CH.setDef(ed.value, dgName, null));
    });
  }

  /* actions */
  function setText(t) { ed.value = t; update(); }
  function insert(s) {
    var a = ed.selectionStart, b = ed.selectionEnd;
    ed.value = ed.value.slice(0, a) + s + ed.value.slice(b);
    ed.selectionStart = ed.selectionEnd = a + s.length; ed.focus(); update();
  }
  function download(name, text, type) {
    var b = new Blob([text], { type: type || 'text/plain' }), a = document.createElement('a');
    a.href = URL.createObjectURL(b); a.download = name; document.body.appendChild(a); a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  }
  function titleOf() { var m = ''; T.read(ed.value).forEach(function (e) { if (!m && e.tag && e.tag.name === 'title') m = e.tag.value; }); return (m || 'song').replace(/[^\w\- ]+/g, '').trim() || 'song'; }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ct]'); if (!b) return;
    var a = b.getAttribute('data-ct');
    if (a === 'up') setText(transText(ed.value, 1));
    else if (a === 'down') setText(transText(ed.value, -1));
    else if (a === 'convert') setText(convert(ed.value));
    else if (a === 'plain') { $('ct-plain').value = toPlain(ed.value); $('ct-plainbox').hidden = false; }
    else if (a === 'closeplain') $('ct-plainbox').hidden = true;
    else if (a === 'save') download(titleOf() + '.pro', std(ed.value));
    else if (a === 'savetxt') download(titleOf() + '.txt', toPlain(ed.value));
    else if (a === 'savehtml') download(titleOf() + '.html', '<!doctype html><meta charset="utf-8"><title>' + esc(titleOf()) + '</title><style>' + document.getElementById('ct-printcss').textContent + '</style><div class="chart">' + pv.innerHTML + '</div>', 'text/html');
    else if (a === 'print') printSheet();
    else if (a === 'clear') { if (!ed.value || window.confirm('Clear the chart?')) setText(''); }
    else if (a === 'sample') setText(SAMPLE);
    else if (a === 'fromwork' && window.SPSections) setText(window.SPSections.fromWork(ed.value, window.SP_SHEET || {}));
    else if (a === 'chord') insert('[]');
    else if (a === 'copy') { var t = ed.value; if (navigator.clipboard) navigator.clipboard.writeText(std(t)).catch(function () { ed.select(); }); else ed.select(); }
  });
  $('ct-open').addEventListener('change', function () {
    var f = this.files[0]; if (!f) return;
    var r = new FileReader(); r.onload = function () { setText(String(r.result)); }; r.readAsText(f); this.value = '';
  });
  $('ct-flats').addEventListener('change', function () { useFlats = this.checked; });
  $('ct-showdiag').addEventListener('change', update);
  $('ct-size').addEventListener('input', function () { pv.style.fontSize = this.value + 'px'; });
  $('ct-cols').addEventListener('change', function () { pv.style.columnCount = this.value; });
  ed.addEventListener('input', update);

  var SAMPLE = '{title: Harbor Lights}\n{artist: Example}\n{key: G}\n\n{start_of_verse}\n[G]Walking down to the [D]water at night\n[Em]Every window [C]glowing gold\n{end_of_verse}\n\n{start_of_chorus}\n[C]Harbor lights, [G]take me home\n[D]Harbor lights, [G]I am not alone\n{end_of_chorus}\n';
  window.SPChordTool = { convert: convert, SAMPLE: SAMPLE, sheet: buildSheet, plain: toPlain, transpose: transText, preview: render }; /* for the photo reader (photochart.js) and the tests */
  var embedded = document.body.getAttribute('data-embed') === '1';
  var saved = '';
  if (!embedded) { try { saved = localStorage.getItem('songpress_chordtool') || ''; } catch (e) {} }
  ed.value = embedded ? '' : (saved || SAMPLE);
  update();
  if (embedded) {
    /* inside the song editor: take the text it sends, give it back only on Use in song */
    window.addEventListener('message', function (e) {
      if (e.origin !== location.origin || !e.data || e.data.type !== 'ct-load') return;
      ed.value = String(e.data.text || ''); update(); ed.focus();
    });
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-ct]'); if (!b) return;
      var a = b.getAttribute('data-ct'), p = window.parent;
      if (a === 'usesong') p.postMessage({ type: 'ct-save', text: ed.value }, location.origin);
      else if (a === 'cancelsong') p.postMessage({ type: 'ct-cancel' }, location.origin);
      else if (a === 'direct') p.postMessage({ type: 'ct-direct' }, location.origin);
    });
    window.parent.postMessage({ type: 'ct-ready' }, location.origin);
  }
  /* sheet view: the printable sheet shown on screen, fed by the work editor */
  if (document.body.getAttribute('data-sheetview') === '1') {
    var sh = document.getElementById('ct-sheet');
    if (!sh) { sh = document.createElement('div'); sh.id = 'ct-sheet'; document.body.appendChild(sh); }
    var fit = function () {
      var vw = document.documentElement.clientWidth, narrow = false; /* always the standard letter page, two columns */
      document.body.classList.toggle('ct-narrow', narrow);
      var sc = narrow ? 1 : Math.min(1, (vw - 16) / 816);
      sh.style.transform = narrow ? 'none' : 'scale(' + sc + ')';
      var hh = Math.ceil(sh.offsetHeight * sc);
      document.getElementById('ct-sheetbox').style.height = hh + 'px';
      window.parent.postMessage({ spSheetH: hh + 16 }, location.origin);
    };
    var paint = function (t) { ed.value = t; useFlats = TR.fl; sh.innerHTML = buildSheet(TR.n ? transText(t, TR.n) : t); layoutSheet(sh); fit(); };
    window.addEventListener('message', function (e) {
      if (e.origin !== location.origin || !e.data) return;
      if (typeof e.data.spTranspose === 'number') { TR.n = e.data.spTranspose; TR.fl = !!e.data.spFlats; paint(ed.value); return; }
      if (typeof e.data.spChart !== 'string') return;
      paint(e.data.spChart);
    });
    window.addEventListener('resize', fit);
    var pb = document.getElementById('ct-sheet-print');
    if (pb) pb.addEventListener('click', function () { printSheet(); });
    var auto = window.SP_SHEET && typeof window.SP_SHEET.chart === 'string';
    paint(auto ? window.SP_SHEET.chart : '');
    if (auto && /[?&]print=1/.test(location.search)) setTimeout(printSheet, 400);
    window.parent.postMessage({ spSheetReady: 1 }, location.origin);
  }
})();
