/* SongPress: writing on the chord sheet itself. The preview beside a chart can be typed in, and the chart follows, as
   ChordPro (chordpro.org). The first half works out what an edit means: it knows nothing of the page, only how wide letters
   are, and node tests it (module.exports). The second half is the page: the cursor, the keys, the mouse.

   Where a chord goes: a line of chords is typed like any line of text. A space typed before a chord carries it, and the
   chords after it, one space to the right on the paper; the code gets it in front of the letter it now stands over. Past
   the last word the words get spaces after them, as many as it takes to reach the chord. */
(function (root) {
  'use strict';

  var node = typeof module === 'object' && module.exports;
  var M = node ? require('./chordpro-markup.js') : root.SPMarkup, T = node ? require('./chordpro-tags.js') : root.SPTags;
  var CHORD = /^\(?[A-G][#b]?(?:maj|min|dim|aug|sus|add|omit|alt|no|m|M|\d|[+\u00b0\u00f8o^#b(),\-])*(?:\/[A-G][#b]?)?\)?$/;
  var NOTE = /^(title|comment|comment_italic|comment_box|highlight)$/;
  function blank(s) { return /^\s*$/.test(s); }
  function same(x) { return x; }
  function reps(n) { return n > 0 ? new Array(n + 1).join(' ') : ''; }

  /* o.widths(m): how far each letter of a line stands from its start, one more than there are letters. o.name(s, note): the width of
     a chord's name, or of a note above the words. o.space, o.pad: a space, and the room the sheet keeps after a chord. o.show / o.hide: a chord as the
     sheet shows it (transposed) and back. */
  function core(o) {
    var sp = o.space, moved = o.show || same, hide = o.hide || same;
    function star(s) { return s.charAt(0) === '*' && s.length > 1; } /* [*Slowly]: a note above the words, shown without its star */
    function show(s) { return star(s) ? s.slice(1) : moved(s); }
    function wide(s) { return o.name(show(s), star(s)); }

    /* ---- a line of the chart that can be typed in; null for one that can't. drawn: the heading the sheet gives a section the chart leaves without one ---- */
    function row(line, drawn) {
      line = String(line);
      if (T.JOINED.test(line)) return null;
      var t = T.tag(line), m, p, a, r;
      if (!t) {
        if (line.charAt(0) === '#') return null;
        m = M.parse(line);
        return m.fixed || /\\$/.test(line) /* it goes on in the next line */ || m.chords.some(function (c) { return !c.name; }) ? null : { kind: 'words', m: m, src: line };
      }
      p = /^(\s*\{\s*[\w-]+!?)(\s*:\s*|\s*)(.*?)(\s*\}\s*)$/.exec(line);
      if (!p || /^\s*\{\s*meta\b/i.test(line)) return null;
      r = { src: line, head: p[1], mid: p[2], tail: 0, end: p[4], form: 'plain', value: p[3] };
      if (NOTE.test(t.name)) { r.kind = t.name === 'title' ? 'title' : 'note'; r.m = M.text(p[3]); }
      else if (/^(start_of_\w+|chorus)$/.test(t.name)) {
        a = T.attrs(p[3]); r.kind = 'label';
        var l = T.label(p[3]);
        if (/\n/.test(l)) return null;
        if (a) r.form = a.label === undefined ? 'more' : 'attr'; else if (!p[3]) r.form = 'none';
        r.m = M.text(l || drawn || '');
      } else return null;
      return r.m.fixed ? null : r;
    }
    function line(r) {
      if (!r.dirty) return r.src;
      if (r.kind === 'words') return M.write(r.m);
      var v = M.write(r.m, true), q = 'label="' + v.replace(/(["\\])/g, '\\$1') + '"', re = /(^|\s)label=("(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|\S+)/i;
      if (r.kind === 'label') {
        if (blank(v)) v = r.form === 'attr' ? r.value.replace(re, '').trim() : r.form === 'more' ? r.value : '';
        else if (r.form === 'attr') v = r.value.replace(/[\u201c\u201d]/g, '"').replace(re, function (x, a) { return a + q; });
        else if (r.form === 'more') v = r.value + ' ' + q;
        else if (r.form === 'none' || T.attrs(v)) v = q;
      }
      if (blank(v)) return r.head + r.end;
      return r.head + (r.mid || ': ') + v + r.end;
    }

    /* ---- where the chords stand ---- */
    function trimmed(s) { return s.replace(/\s+$/, '').length; }
    /* each chord's place on the paper. Past the last word, where chords would run into each other, the sheet keeps them apart, and so does this. */
    function places(r) {
      var m = r.m, w = o.widths(m), end = trimmed(m.text), prev = -1, x;
      return m.chords.map(function (c, i) {
        x = c.x === undefined ? w[c.at] : c.x;
        if (i && c.at >= end) x = Math.max(x, prev + wide(m.chords[i - 1].name) + o.pad);
        return (prev = x);
      });
    }
    /* how far each chord stands to the right of the letter it goes in front of */
    function lefts(r) { var w = o.widths(r.m), x = places(r); return r.m.chords.map(function (c, i) { return c.x === undefined ? 0 : x[i] - w[c.at]; }); }
    /* the chords as a line of text: names with spaces between, as on the sheet */
    function chords(r) {
      var x = places(r), s = '', spans = [], was = 0;
      r.m.chords.forEach(function (c, i) {
        var nm = show(c.name);
        s += reps(Math.max(i ? 1 : 0, Math.round((x[i] - was) / sp)));
        spans.push({ a: s.length, b: s.length + nm.length }); s += nm;
        was = x[i] + wide(c.name);
      });
      return { text: s + reps(r.tail || 0), spans: spans, x: x };
    }
    /* put every chord that has a place on the paper in front of the letter there. base: the words, when they have just changed. */
    function settle(r, base) {
      var m = r.m, end = trimmed(m.text), had = m.chords.some(function (c) { return c.at > end; }), t = base !== undefined ? base : had ? m.text.slice(0, end) : m.text, need = 0;
      m.text = t; m.f = m.f.slice(0, t.length);
      var w = o.widths(m), last = w[t.length], tiny = sp * 0.02;
      m.chords.forEach(function (c) {
        if (c.x === undefined) { need = Math.max(need, c.at - t.length); return; }
        if (c.x <= last + tiny) { for (c.at = t.length; c.at > 0 && w[c.at] > c.x + tiny; c.at--); }
        else { c.at = t.length + Math.ceil((c.x - last) / sp - 0.02); need = Math.max(need, c.at - t.length); }
      });
      m.text = t + reps(need);
      while (m.f.length < m.text.length) m.f.push([]);
      r.dirty = true;
    }
    /* chord j and those after it, d to the right */
    function shift(r, j, d) {
      var cs = r.m.chords, x = d > 0 ? places(r) : (function (w) { return cs.map(function (c) { return c.x === undefined ? w[c.at] : c.x; }); }(o.widths(r.m)));
      if (d < 0) d = Math.min(0, Math.max(d, (j ? x[j - 1] : 0) - x[j]));
      if (!d) return;
      for (var i = j; i < cs.length; i++) cs[i].x = x[i] + d;
      settle(r);
    }

    /* ---- typing in the chords: s to e of chords(r).text becomes ins. Gives back where the cursor goes. ---- */
    function named(old, name) {
      if (old && star(old.name) && name.charAt(0) !== '*') name = '*' + name;
      name = name.replace(/^(\(?)([a-g])(?=$|[#b\d\/(]|m|sus|dim|aug|add)/, function (a, p, l) { return p + l.toUpperCase(); }).replace(/\/([a-g])(?=[#b]?\)?$)/, function (a, l) { return '/' + l.toUpperCase(); });
      name = name.charAt(0) === '*' ? name : hide(name);
      var was = old ? old.name : '', now = name;
      if (star(was) && star(name) && old.src.charAt(0) === '*') { was = was.slice(1); now = name.slice(1); } /* [*<b>Slowly</b>] */
      return { at: 0, name: name, src: was && old.src !== old.name && old.src.split(was).length === 2 ? old.src.replace(was, function () { return now; }) : name };
    }
    function editChords(r, s, e, ins) {
      var now = chords(r), sps = now.spans, cs = r.m.chords, i, j, d;
      ins = ins.replace(/\]\s*\[/g, ' ').replace(/[\t\r\n\u00a0]/g, ' ');
      var note = null;
      sps.forEach(function (q, k) { if (q.a < s && q.b >= e && cs[k].name.charAt(0) === '*') note = k; });
      if (s === e && ins && blank(ins) && note === null) { /* a space inside a name parts two chords; one chord it leaves alone */
        for (j = 0; j < sps.length; j++) if (s > sps[j].a && s < sps[j].b) break;
        if (j < sps.length && !(CHORD.test(now.text.slice(sps[j].a, s)) && CHORD.test(now.text.slice(s, sps[j].b)))) return s;
      } else j = sps.length;
      if (j === sps.length && blank(ins) && blank(now.text.slice(s, e)) && note === null) { /* nothing but spaces: the chords after them move */
        for (j = 0; j < sps.length && sps[j].a < e; j++);
        d = ins.length - (e - s);
        if (j === sps.length) { r.tail = Math.max(0, (r.tail || 0) + d); return s + ins.length; }
        i = sps[j].a - e;
        shift(r, j, d * sp);
        now = chords(r).spans;
        return Math.max(j ? now[j - 1].b : 0, now[j].a - i);
      }
      var hit = [];
      sps.forEach(function (q, k) { if (q.b >= s && q.a <= e) hit.push(k); });
      var f = hit[0], l = hit[hit.length - 1], a = hit.length ? Math.min(s, sps[f].a) : s, b = hit.length ? Math.max(e, sps[l].b) : e;
      for (j = 0; j < sps.length && sps[j].b < a; j++); /* the first chord not before the change */
      var mid = now.text.slice(a, s) + ins + now.text.slice(e, b), at = s - a + ins.length, px = j ? now.x[j - 1] + wide(cs[j - 1].name) : 0, pc = j ? sps[j - 1].b : 0;
      var out = [], re = note !== null ? /^[\s\S]+$/g : /\S+/g, q, caret = null, over = l === undefined ? j : l + 1, stop = over < cs.length ? now.x[over] : Infinity;
      function put(c) { return Math.min(px + (c - pc) * sp, stop); }
      while ((q = re.exec(mid))) {
        var clean = q[0].replace(/[\[\]{}<>]/g, ''), o0 = q.index, o1 = o0 + q[0].length, old = null, c;
        if (!clean) continue;
        if (f !== undefined && !o0 && sps[f].a === a) old = f;
        else if (l !== undefined && o1 === mid.length && sps[l].b === b) old = l;
        c = old !== null && show(cs[old].name) === clean ? cs[old] : named(old === null ? null : cs[old], clean);
        c.x = old !== null ? now.x[old] : put(a + o0);
        if (at >= o0 && at <= o1) caret = [out.length, Math.max(0, q[0].slice(0, at - o0).replace(/[\[\]{}<>]/g, '').length - (star(clean) && star(c.name) ? 1 : 0))];
        out.push(c); px = c.x + wide(c.name); pc = a + o1;
        if (at > o1) caret = null;
      }
      var cx = caret ? 0 : (function () { /* the cursor stands between chords */
        var k, bx = j ? now.x[j - 1] + wide(cs[j - 1].name) : 0, bc = j ? sps[j - 1].b : 0, m2, r2 = /\S+/g;
        for (k = 0; (m2 = r2.exec(mid)) && m2.index + m2[0].length <= at && out[k]; k++) { bx = out[k].x + wide(out[k].name); bc = a + m2.index + m2[0].length; }
        return bx + (a + at - bc) * sp;
      }());
      r.tail = over < cs.length ? 0 : now.text.length - b + (/\s*$/.exec(mid)[0].length);
      cs.splice.apply(cs, [j, over - j].concat(out));
      settle(r);
      now = chords(r);
      if (caret) return now.spans[j + caret[0]].a + caret[1];
      for (i = 0; i < cs.length && now.x[i] <= cx - sp / 2; i++);
      q = i ? now.spans[i - 1].b + Math.max(0, Math.round((cx - now.x[i - 1] - wide(cs[i - 1].name)) / sp)) : Math.round(cx / sp);
      if (i < cs.length) return Math.min(q, now.spans[i].a);
      r.tail = Math.max(r.tail, q - now.text.length + r.tail);
      return q;
    }
    /* room after the last chord for the cursor to stand in, k spaces of it */
    function tail(r, k) { r.tail = k; }

    /* ---- typing in the words ---- */
    function editWords(r, s, e, ins, f) {
      var m = r.m, t = m.text, add = [], w, x, rest = blank(t.slice(e)), end = trimmed(t), len, tag = r.kind !== 'words';
      ins = ins.replace(/[\t\r\n]+/g, ' ').replace(/\u00a0/g, ' ');
      if (!tag) {
        var clean = '', at = 0, re = /\[([^\[\]]*)\]/g, q;
        while ((q = re.exec(ins))) if (CHORD.test(q[1])) { clean += ins.slice(at, q.index); at = re.lastIndex; add.push({ at: s + clean.length, name: hide(q[1]), src: hide(q[1]) }); }
        ins = (clean + ins.slice(at)).replace(/\[/g, '(').replace(/\]/g, ')');
      }
      ins = ins.replace(/\{/g, '(').replace(/\}/g, ')');
      len = ins.length; f = f || m.f[s > 0 ? s - (s < e ? 0 : 1) : 0] || [];
      x = rest && !tag ? places(r) : [];
      m.chords.forEach(function (c, i) {
        delete c.x;
        if (rest && c.at >= e && (c.at > end || c.at === e) && !(c.at === e && e > s && c.at <= end) && !(c.at === e && c.hold === false)) { c.x = x[i]; return; } /* it waits after the last word: the words slide under it */
        if (c.at < s || (c.at === s && (e > s || c.hold))) { if (c.at === s && e > s) c.hold = true; return; }
        if (c.at < e) { c.at = s; c.hold = true; return; } /* its letter is gone: it stays where it was */
        if (c.at === e && e > s) c.hold = false;
        c.at += len - (e - s);
      });
      var fs = []; for (w = 0; w < len; w++) fs.push(f.slice());
      m.f = m.f.slice(0, s).concat(fs, m.f.slice(e));
      m.text = t.slice(0, s) + ins + t.slice(e);
      add.forEach(function (c) { m.chords.push(c); });
      m.chords = m.chords.map(function (c, i) { return [c, i]; }).sort(function (a, b) { return a[0].at - b[0].at || a[1] - b[1]; }).map(function (c) { return c[0]; });
      m.text = m.text.replace(M.TAG, function (g) { return '\u2039' + g.slice(1); }); /* typed on the sheet, <b> is letters, not a tag */
      r.dirty = true;
      s += len;
      if (tag) return s;
      if (x.length && m.chords.some(function (c) { return c.x !== undefined; })) {
        settle(r, m.text.slice(0, s));
        m.chords.sort(function (a, b) { return a.at - b.at; });
      }
      if (m.text.charAt(0) === '#' && !(m.chords[0] && !m.chords[0].at)) { /* # first would make the line a note */
        m.text = ' ' + m.text; m.f.unshift([]); m.chords.forEach(function (c) { c.at++; }); s++;
      }
      if (/\\$/.test(m.text)) { m.text += ' '; m.f.push([]); }
      return s;
    }
    /* the cursor went elsewhere: chords settle on their letters */
    function rest(r) { r.tail = 0; r.m.chords.forEach(function (c) { delete c.x; delete c.hold; }); }

    /* ---- formatting: t is a tag's inside (b, i, span foreground="red"), or '' with on false for none at all. A chord takes it round its whole name. ---- */
    function over(r, a, b) { var q = chords(r).spans; return r.m.chords.filter(function (c, i) { return q[i].a < b && q[i].b > a; }); }
    function format(r, part, a, b, t, on) {
      if (part === 'w') M.set(r.m.f, a, b, t, on);
      else over(r, a, b).forEach(function (c) { var m = M.text(c.src); M.set(m.f, 0, m.text.length, t, on); c.src = M.write(m, true); });
      r.dirty = true;
    }
    function formatted(r, part, a, b, t) {
      if (part === 'w') return M.has(r.m.f, a, b, t);
      var cs = over(r, a, b);
      return cs.length > 0 && cs.every(function (c) { var m = M.text(c.src); return M.has(m.f, 0, m.text.length, t); });
    }

    /* ---- whole lines ---- */
    function cut(m, a, b, cs) { return M.write({ text: m.text.slice(a, b), f: m.f.slice(a, b), chords: cs.map(function (c) { return { at: Math.min(c.at, b) - a, src: c.src, name: c.name }; }) }); }
    function split(r, at) {
      var m = r.m, over = blank(m.text.slice(at)) ? [] : m.chords.filter(function (c) { return c.at >= at; }), left = m.chords.filter(function (c) { return over.indexOf(c) < 0; });
      if (blank(m.text.slice(at))) return [cut(m, 0, left.length ? m.text.length : at, left), ''];
      return [cut(m, 0, at, left), cut(m, at, m.text.length, over)];
    }
    function join(a, b) {
      var n = a.m.text.length;
      return M.write({ text: a.m.text + b.m.text, f: a.m.f.concat(b.m.f), chords: a.m.chords.concat(b.m.chords.map(function (c) { return { at: c.at + n, src: c.src, name: c.name }; })) });
    }

    return { row: row, line: line, show: show, chords: chords, places: places, lefts: lefts, editChords: editChords, editWords: editWords, tail: tail, rest: rest, format: format, formatted: formatted, split: split, join: join, isChord: function (s) { return CHORD.test(s); } };
  }

  /* ======================== the page: cursor, keys and mouse ======================== */
  var CSS = '.se-in{position:absolute;width:2px;height:12px;padding:0;margin:0;border:0;opacity:0;resize:none;overflow:hidden;white-space:pre;font:12px Arial;outline:0;pointer-events:none}'
    + '.se-layer{position:absolute;left:0;top:0;width:0;height:0}.se-caret{position:absolute;width:1.5px;margin-left:-.5px;background:#c2410c;animation:se-blink 1.06s step-end infinite;pointer-events:none}.se-caret.se-away{animation:none;opacity:.35}'
    + '@keyframes se-blink{50%{opacity:0}}.se-sel{position:absolute;background:rgba(59,130,246,.3);pointer-events:none}'
    + '.se-rule{position:absolute;left:0;top:0;visibility:hidden;white-space:pre;pointer-events:none}'
    + '.se-bar{position:absolute;display:flex;gap:1px;align-items:center;padding:3px;border-radius:8px;background:#1f2228;box-shadow:0 3px 14px rgba(0,0,0,.45);z-index:5}'
    + '.se-bar button{min-width:26px;height:26px;padding:0 5px;border:0;border-radius:5px;background:transparent;color:#eee;font:13px/1 Arial,sans-serif;cursor:pointer}.se-bar button:hover{background:#3a3f49}.se-bar button.on{background:#f5a524;color:#111}'
    + '.se-bar .se-dot{min-width:20px;padding:0}.se-bar .se-dot span{display:block;width:13px;height:13px;margin:auto;border-radius:50%;border:1px solid rgba(255,255,255,.45)}.se-bar .se-dot.se-hi span{border-radius:3px}.se-bar i.se-gap{width:1px;height:18px;margin:0 3px;background:#4b515c}'
    + '.se-tip{position:absolute;max-width:230px;padding:6px 9px;border-radius:7px;background:#1f2228;color:#fff;font:12px/1.35 Arial,sans-serif;box-shadow:0 3px 14px rgba(0,0,0,.45);z-index:6;pointer-events:none}'
    + '.se-tab{position:absolute;box-sizing:content-box;margin:0;padding:0;border:0;outline:1.5px solid #f5a524;background:#fff;color:#000;resize:none;overflow:hidden;white-space:pre;transform-origin:0 0}'
    + '.se-on .cl,.se-on h1[data-l],.se-on h4[data-l],.se-on .sh-note[data-l],.se-on [data-tab]{cursor:text}.se-on .gap{position:relative}.se-on .gap::after{content:"";position:absolute;left:0;right:0;top:-2px;bottom:-2px}'
    + '@media print{.se-in,.se-layer,.se-bar,.se-tip,.se-tab{display:none!important}}';
  var TOOLS = [['b', 'B', 'Bold (\u2318B)', 'font-weight:700'], ['i', 'I', 'Italic (\u2318I)', 'font-style:italic'], ['u', 'U', 'Underline (\u2318U)', 'text-decoration:underline'], ['s', 'S', 'Strikethrough', 'text-decoration:line-through'], 0,
    ['sup', 'x\u00b2', 'Superscript'], ['sub', 'x\u2082', 'Subscript'], ['big', 'A+', 'Bigger'], ['small', 'A\u2212', 'Smaller'], 0,
    ['span foreground="red"', '#ff0000', 'Red'], ['span foreground="blue"', '#0000ff', 'Blue'], ['span foreground="green"', '#008000', 'Green'], ['span foreground="grey"', '#808080', 'Grey'],
    ['span background="yellow"', '#ffff00', 'Yellow highlight', 'hi'], ['span background="cyan"', '#00ffff', 'Blue highlight', 'hi'], 0, ['', '\u2715', 'Remove all formatting']];

  var ROWS = '.cl,.gap,h1[data-l],h4[data-l],.sh-note[data-l],[data-tab]'; /* what may be typed in */

  /* o.box: the element around the sheet; o.sheet: the sheet, drawn by o.paint(chart, line the cursor is in); o.show, o.hide: as
     for core(), given also how far the chart's own {transpose} moves the row, and whether it spells with flats. Gives back a function that takes each message from the page around, and says whether it dealt with it. */
  function page(o) {
    var win = root, doc = win.document, box = o.box, sheet = o.sheet, on = false, text = '', sent = [], act = null, layer, ta, rulerW, rulerC, bar = null, tipEl = null, tabEl = null, drag = null, before = null, composing = false, goal = null, known = {};
    function el(tag, cls, up) { var e = doc.createElement(tag); if (cls) e.className = cls; (up || box).appendChild(e); return e; }
    function linesOf() { return text.split('\n'); }
    function post(m) { win.parent.postMessage(m, win.location.origin); }

    /* ---- how wide things are, at the size the sheet prints ---- */
    function font(ruler, from) {
      var cs = win.getComputedStyle(from);
      ['fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'letterSpacing', 'fontKerning'].forEach(function (k) { ruler.style[k] = cs[k]; });
      return cs;
    }
    function measure(e) {
      var out = [0], all = nodes(e), range = doc.createRange(), left = e.getBoundingClientRect().left, i, k;
      for (i = 0; i < all.length; i++) for (k = 1; k <= all[i].length; k++) { range.setStart(all[i], k - 1); range.setEnd(all[i], k); out.push(range.getBoundingClientRect().right - left); }
      return out;
    }
    function nodes(e) { var w = doc.createTreeWalker(e, 4 /* text */), out = [], x; while ((x = w.nextNode())) out.push(x); return out; }
    function width(ruler, html) { var k = (ruler === rulerC ? 'c' : 'w') + html; if (known[k] === undefined) { ruler.innerHTML = html; known[k] = ruler.getBoundingClientRect().width; } return known[k]; }
    var C = null;
    function ready(row) { /* the sizes the row itself is drawn in */
      var b = row.querySelector('.cb b') || sheet.querySelector('.cb b'), i = row.querySelector('.cb i[data-c]:not(.an)') || row.querySelector('.cb i:not(.an)') || sheet.querySelector('.cb i:not(.an)'), pad = 7, key, by = +row.getAttribute('data-by') || 0, fl = row.hasAttribute('data-fl');
      if (b) font(rulerW, b);
      if (i) pad = parseFloat(font(rulerC, i).paddingRight) || 0;
      key = rulerW.style.cssText + rulerC.style.cssText + pad + '/' + by + fl;
      if (C && C.key === key) return C;
      known = {};
      C = core({
        widths: function (m) { var h = M.draw(m, 0, m.text.length); if (!h) return [0]; var k = 'W' + h; if (!known[k]) { rulerW.innerHTML = h; known[k] = measure(rulerW); } return known[k]; },
        name: function (s, note) { return note ? width(rulerC, '<span style="font-weight:400;font-style:italic">' + M.html(s) + '</span>') : width(rulerC, M.html(s)); }, space: width(rulerW, ' '), pad: pad,
        show: function (c) { return o.show(c, by, fl); }, hide: function (c) { return o.hide(c, by); }
      });
      C.key = key; C.space = width(rulerW, ' ');
      return C;
    }
    function scale() { return sheet.getBoundingClientRect().width / sheet.offsetWidth || 1; }

    /* ---- the row on the sheet and the row in the chart ---- */
    function rowEl(n) { return sheet.querySelector('[data-l="' + n + '"]'); }
    function capitals(s) { var u = s.toUpperCase(); return u.length === s.length ? u : s; }
    /* the blocks a line of words and chords is drawn in, as renderLine makes them */
    function blocks(m) {
      var cs = m.chords, out = [{ a: 0, b: cs.length ? cs[0].at : m.text.length, c: -1 }];
      cs.forEach(function (c, i) { out.push({ a: c.at, b: i + 1 < cs.length ? cs[i + 1].at : m.text.length, c: i }); });
      if (out.length > 1 && out[0].a === out[0].b) out.shift();
      return out;
    }
    /* the row for an element, or null when it is not one to type in: what is drawn has to be just what the code says */
    function rowOf(e) {
      var n = +e.getAttribute('data-l'), l = linesOf()[n], K = ready(e), r = l === undefined ? null : K.row(e.classList.contains('gap') ? '' : l, e.getAttribute('data-v') || ''), ok;
      if (!r) return null;
      if (e.classList.contains('gap')) return r;
      if (r.kind === 'words') {
        var cells = e.querySelectorAll('.cb'), bs = blocks(r.m);
        ok = e.classList.contains('cl') && cells.length === bs.length && bs.every(function (b, i) {
          var w = cells[i].querySelector('b').textContent, c = cells[i].querySelector('i').textContent;
          return (w === r.m.text.slice(b.a, b.b) || (b.a === b.b && /^\u00a0?$/.test(w))) && (b.c < 0 ? /^\u00a0?$/.test(c) : c === K.show(r.m.chords[b.c].name));
        });
      } else ok = e.textContent === (r.kind === 'label' ? capitals(r.m.text) : r.m.text) || (r.kind === 'title' && !r.m.text);
      return ok ? r : null;
    }

    /* ---- where a letter is drawn, in the window ---- */
    function letters(e) { return { e: e, all: nodes(e) }; }
    function letterRect(L, k) {
      for (var i = 0; i < L.all.length; i++) { if (k < L.all[i].length) { var g = doc.createRange(); g.setStart(L.all[i], k); g.setEnd(L.all[i], k + 1); return g.getBoundingClientRect(); } k -= L.all[i].length; }
      return null;
    }
    function edge(L, k, len) { /* the left side of letter k, or the right side of the last */
      var q = len ? letterRect(L, Math.min(k, len - 1)) : null;
      return q ? (k < len ? q.left : q.right) : L.e.getBoundingClientRect().left;
    }
    function cellsOf(e) { return [].slice.call(e.querySelectorAll('.cb')).map(function (c) { return { i: c.querySelector('i'), b: c.querySelector('b') }; }); }
    function heldAt(r, k) { return r.m.chords.some(function (c) { return c.at === k && c.hold; }); }
    function wordPos(e, r, k) {
      var L, q;
      if (r.kind !== 'words') { L = letters(e); q = e.getBoundingClientRect(); return { x: edge(L, k, r.m.text.length), top: q.top, bottom: q.bottom }; }
      var bs = blocks(r.m), cells = cellsOf(e), at = -1, hold = heldAt(r, k);
      bs.forEach(function (b, i) { if (k > b.a && k < b.b) at = i; });
      if (at < 0 && !hold) bs.forEach(function (b, i) { if (at < 0 && b.b === k && b.a < k) at = i; });
      if (at < 0) bs.forEach(function (b, i) { if (b.a === k) at = hold || at < 0 ? i : at; });
      if (at < 0) at = bs.length - 1;
      L = letters(cells[at].b); q = L.e.getBoundingClientRect();
      return { x: edge(L, k - bs[at].a, bs[at].b - bs[at].a), top: q.top, bottom: q.bottom };
    }
    function names(e, r) { /* each chord: its left and right on the sheet, and the element */
      var cells = cellsOf(e), out = [];
      blocks(r.m).forEach(function (b, i) { if (b.c > -1) { var L = letters(cells[i].i), n = L.e.textContent.length, q = L.e.getBoundingClientRect(); out.push({ L: L, n: n, left: edge(L, 0, n), right: edge(L, n, n), top: q.top, bottom: q.bottom }); } });
      return out;
    }
    function chordPos(e, r, k) {
      var K = C, sp = K.space * scale(), q = K.chords(r).spans, ns = names(e, r), i, first = cellsOf(e)[0].i.getBoundingClientRect(), x;
      for (i = 0; i < q.length && q[i].b < k; i++);
      if (i < q.length && k >= q[i].a) return { x: edge(ns[i].L, k - q[i].a, ns[i].n), top: ns[i].top, bottom: ns[i].bottom };
      var from = i ? { c: q[i - 1].b, x: ns[i - 1].right, top: ns[i - 1].top, bottom: ns[i - 1].bottom } : { c: 0, x: first.left, top: first.top, bottom: first.bottom };
      if (i < q.length && Math.abs(ns[i].top - from.top) < 2) x = from.x + (k - from.c) * Math.max(0, ns[i].left - from.x) / (q[i].a - from.c);
      else x = from.x + (k - from.c) * sp;
      return { x: x, top: from.top, bottom: from.bottom };
    }
    function pos(k) { return act.part === 'c' ? chordPos(act.e, act.r, k) : wordPos(act.e, act.r, k); }

    /* ---- which letter is under the pointer ---- */
    function near(L, len, x) { var k, best = 0, d = Infinity, v; for (k = 0; k <= len; k++) { v = Math.abs(edge(L, k, len) - x); if (v < d) { d = v; best = k; } } return best; }
    function hitWord(e, r, x, y) {
      if (r.kind !== 'words') return { k: near(letters(e), r.m.text.length, x), hold: false };
      var bs = blocks(r.m), cells = cellsOf(e), best = null;
      cells.forEach(function (c, i) {
        var q = c.b.getBoundingClientRect(), len = bs[i].b - bs[i].a, L = letters(c.b), k = near(L, len, x), dx = Math.abs(edge(L, k, len) - x), dy = y === undefined ? 0 : y < q.top - 30 ? q.top - y : y > q.bottom ? y - q.bottom : 0, d = dy * 1000 + dx;
        if (!best || d < best.d - 0.01 || (d < best.d + 0.01 && k === 0 && bs[i].c > -1)) best = { d: d, k: bs[i].a + k, hold: k === 0 && bs[i].c > -1 };
      });
      return best;
    }
    function hitChord(e, r, x, y) {
      var q = C.chords(r).spans, ns = names(e, r), sp = C.space * scale(), first = cellsOf(e)[0].i.getBoundingClientRect(), i, near1, set = ns.map(function (n, j) { return j; });
      if (ns.length && y !== undefined) { near1 = Math.min.apply(null, ns.map(function (n) { return Math.abs((n.top + n.bottom) / 2 - y); })); set = set.filter(function (j) { return Math.abs((ns[j].top + ns[j].bottom) / 2 - y) < near1 + 3; }); }
      for (i = 0; i < set.length; i++) {
        var n = ns[set[i]], s = q[set[i]], p = i ? ns[set[i - 1]].right : first.left, c = set[i] ? q[set[i] - 1].b : 0;
        if (x < n.left) return i || !set[i] ? c + Math.round(Math.max(0, x - p) / Math.max(0.1, n.left - p) * (s.a - c)) : s.a;
        if (x <= n.right) return s.a + near(n.L, n.n, x);
      }
      var last = set.length ? set[set.length - 1] : -1, from = last < 0 ? { x: first.left, c: 0 } : { x: ns[last].right, c: q[last].b }, k = from.c + Math.max(0, Math.round((x - from.x) / sp));
      if (last < q.length - 1) return Math.min(k, q[last + 1].a);
      C.tail(r, k - from.c); /* past the last chord: room to type the next one there */
      return k;
    }

    /* ---- drawing the cursor and what is selected ---- */
    function dress() { /* after each time the sheet is drawn */
      if (!act) { clear(); return; }
      act.e = rowEl(act.n);
      if (!act.e) { act = null; clear(); return; }
      ready(act.e);
      if (act.r.kind !== 'words') act.e.innerHTML = M.draw(act.r.m, 0, act.r.m.text.length, act.r.kind === 'label' ? capitals : null) || '&nbsp;';
      else { /* a chord between two letters stands between them until the cursor leaves the row */
        var cells = cellsOf(act.e), w = act.r.m.chords.some(function (c) { return c.x !== undefined; }) && C.lefts(act.r);
        blocks(act.r.m).forEach(function (b, i) { if (w && b.c > -1 && Math.abs(w[b.c]) > 0.2) { cells[i].i.style.position = 'relative'; cells[i].i.style.left = w[b.c] + 'px'; } });
      }
      sync(); caret(true);
    }
    function clear() { if (layer) { layer.innerHTML = ''; hideBar(); } }
    function value() { return act.part === 'c' ? C.chords(act.r).text : act.r.m.text; }
    function sync() {
      if (composing) return; /* the letter being made is still in the text box alone */
      var v = value();
      if (ta.value !== v) ta.value = v;
      act.a = Math.min(act.a, v.length); act.b = Math.min(act.b, v.length);
      var a = Math.min(act.a, act.b), b = Math.max(act.a, act.b);
      if (ta.selectionStart !== a || ta.selectionEnd !== b) ta.setSelectionRange(a, b, act.b < act.a ? 'backward' : 'forward');
      before = { v: v, a: a, b: b };
    }
    function caret(show) {
      layer.innerHTML = '';
      if (!act) return;
      var z = box.getBoundingClientRect(), a = Math.min(act.a, act.b), b = Math.max(act.a, act.b), p = pos(act.b), d;
      if (a !== b) {
        var x0 = null, was = null, k, q;
        for (k = a; k <= b; k++) { /* one bar for each stretch on a line */
          q = pos(k);
          if (was && Math.abs(q.top - was.top) > 2) { rect(x0, was, z); x0 = null; }
          if (!x0) x0 = q;
          was = q;
        }
        rect(x0, was, z);
      } else { d = el('div', 'se-caret' + (away() ? ' se-away' : ''), layer); d.style.cssText = 'left:' + (p.x - z.left) + 'px;top:' + (p.top - z.top) + 'px;height:' + (p.bottom - p.top) + 'px'; }
      ta.style.left = Math.max(0, p.x - z.left) + 'px'; ta.style.top = (p.top - z.top) + 'px'; ta.style.height = (p.bottom - p.top) + 'px';
      if (show && !away()) ta.scrollIntoView({ block: 'nearest', inline: 'nearest' });
      if (a !== b && !drag) showBar(p, z); else if (a === b) hideBar();
    }
    function rect(p, q, z) { var d = el('div', 'se-sel', layer); d.style.cssText = 'left:' + (p.x - z.left) + 'px;top:' + (p.top - z.top) + 'px;width:' + Math.max(1, q.x - p.x) + 'px;height:' + (p.bottom - p.top) + 'px'; }
    function away() { return doc.activeElement !== ta || !doc.hasFocus(); }
    function focus(t) { /* Safari and the Mac app leave the page around the frame thinking its own text box still has the cursor */
      try { var d = win.parent.document, a = d.activeElement; if (a !== win.frameElement) { if (a && a.blur) a.blur(); win.frameElement.focus({ preventScroll: true }); } } catch (e) {}
      if (doc.activeElement !== t) t.focus({ preventScroll: true });
    }
    function here() { /* the keys go to the sheet, not to the page around it */
      try { if (win.parent.document.activeElement !== win.frameElement) return false; } catch (e) {}
      return doc.activeElement === ta || !!tabEl;
    }

    /* ---- going from row to row ---- */
    function leave(quiet) {
      if (!act) return;
      var r = act.r, again = !r.src.trim() || r.dirty || r.m.chords.some(function (c) { return c.x !== undefined; });
      C.rest(r); act = null;
      if (again && !quiet) { o.paint(text, -1); }
      clear();
    }
    function enter(n, part, a, b, hold) {
      if (act && act.n !== n) leave();
      var e = rowEl(n), r;
      if (!act) {
        if (!e || e.classList.contains('gap')) { o.paint(text, n); e = rowEl(n); }
        r = e && rowOf(e);
        if (!r) return false;
        act = { n: n, r: r, e: e };
      }
      act.part = act.r.kind === 'words' && part === 'c' ? 'c' : 'w'; act.f = null;
      if (act.part === 'c') { var end = C.chords(act.r), need = Math.max(a, b === undefined ? a : b) - end.text.length + (act.r.tail || 0); if (need > (act.r.tail || 0)) C.tail(act.r, need); }
      act.a = a; act.b = b === undefined ? a : b;
      keep(hold);
      dress();
      if (act) { focus(ta); caret(true); }
      return !!act;
    }
    function keep(hold) { if (act.part === 'w') act.r.m.chords.forEach(function (c) { if (hold && c.at === act.b) c.hold = true; else delete c.hold; }); }
    function rows() { return [].slice.call(sheet.querySelectorAll(ROWS)).filter(function (e) { return !e.classList.contains('gap') && !e.hasAttribute('data-tab'); }); }
    function goTo(e, part, x) { /* the place nearest x on another row */
      var n = +e.getAttribute('data-l'), r, h;
      if (act && act.n === n) r = act.r; else { r = rowOf(e); if (!r) return false; }
      ready(e);
      if (r.kind !== 'words') part = 'w';
      if (part === 'c') return enter(n, 'c', hitChord(e, r, x));
      h = hitWord(e, r, x);
      return enter(n, 'w', h.k, h.k, h.hold);
    }
    function vertical(d) {
      var x = goal === null ? pos(act.b).x : goal, all = rows(), i = all.indexOf(act.e), ok = false;
      if (act.r.kind === 'words' && (d < 0) === (act.part === 'w')) ok = goTo(act.e, d < 0 ? 'c' : 'w', x);
      else for (i += d; i >= 0 && i < all.length && !ok; i += d) ok = goTo(all[i], d < 0 ? 'w' : 'c', x);
      goal = x;
    }

    /* ---- a change ---- */
    function where() { return act ? [act.n, act.part, act.a, act.b] : null; }
    function send(from) { sent.push(text); if (sent.length > 60) sent.shift(); post({ spSheetEdit: text, at: where(), from: from }); }
    function commit(from) { var ls = linesOf(); ls[act.n] = C.line(act.r); text = ls.join('\n'); o.paint(text, act.n); dress(); send(from); }
    /* the lines from n on, how many of them, become others, and the cursor goes to one of them */
    function lines(n, count, to, go, part, k, hold) {
      var ls = linesOf(), from = where(); ls.splice.apply(ls, [n, count].concat(to));
      act = null; text = ls.join('\n');
      o.paint(text, go);
      if (!enter(go, part || 'w', k, k, hold)) clear();
      send(from);
    }
    function type(s, e, ins, f) {
      if (act.part === 'c') act.a = act.b = C.editChords(act.r, s, e, ins);
      else act.a = act.b = C.editWords(act.r, s, e, ins, f || act.f || undefined);
      act.f = null;
    }
    function typed() { /* what happened in the text box, seen from before and after */
      if (!act || composing) return;
      var v = ta.value, k = ta.selectionStart, old = before.v, s, e, m;
      if (v === old) { selected(); return; }
      s = Math.min(before.a, k); e = old.length - (v.length - k);
      if (e < s || old.slice(0, s) !== v.slice(0, s) || old.slice(e) !== v.slice(k)) {
        m = Math.min(v.length, old.length);
        for (s = 0; s < m && v.charAt(s) === old.charAt(s); s++);
        for (k = 0; k < m - s && v.charAt(v.length - 1 - k) === old.charAt(old.length - 1 - k); k++);
        e = old.length - k; k = v.length - k;
      }
      goal = null;
      m = [act.n, act.part, before.a, before.b];
      type(s, e, v.slice(s, k));
      commit(m);
    }
    function selected() { /* the cursor moved in the text box */
      if (!act || composing || doc.activeElement !== ta || !before || ta.value !== before.v) return;
      var a = ta.selectionStart, b = ta.selectionEnd, back = ta.selectionDirection === 'backward', was = act.b;
      if (a === before.a && b === before.b && (a === b || back === (act.b < act.a))) return;
      act.a = back ? b : a; act.b = back ? a : b; act.f = null; goal = null;
      if (a === b) keep(was > act.b); /* coming from the right: in front of the letter its chord stands over */
      before.a = a; before.b = b;
      caret(true);
    }

    /* ---- keys ---- */
    function prevEnd() { /* the cursor at the start of a line: join it to the one above */
      var n = act.n, ls = linesOf(), r = act.r, p;
      if (r.kind !== 'words' || !n) return false;
      if (n > 1 && /\\$/.test(ls[n - 2])) return false; /* the line above belongs to the one over it */
      if (!ls[n - 1].trim()) { lines(n - 1, 1, [], n - 1, 'w', 0, true); return true; }
      p = C.row(ls[n - 1]);
      if (!r.m.text.trim() && !r.m.chords.length) { /* an empty line goes */
        var all = rows(), i = all.indexOf(act.e), up = all[i - 1], q = up && rowOf(up);
        if (!q) return false;
        lines(n, 1, [], +up.getAttribute('data-l'), 'w', q.m.text.length); return true;
      }
      if (!p || p.kind !== 'words' || !rowEl(n - 1)) return false;
      lines(n - 1, 2, [C.join(p, r)], n - 1, 'w', p.m.text.length, true);
      return true;
    }
    function nextUp() {
      var n = act.n, ls = linesOf(), r = act.r, p;
      if (r.kind !== 'words' || n + 1 >= ls.length) return false;
      if (!ls[n + 1].trim()) { lines(n + 1, 1, [], n, 'w', act.b); return true; }
      p = C.row(ls[n + 1]);
      if (!p || p.kind !== 'words' || !rowEl(n + 1)) return false;
      lines(n, 2, [C.join(r, p)], n, 'w', r.m.text.length);
      return true;
    }
    function newline() {
      var r = act.r;
      if (act.part === 'c') { vertical(1); return; }
      if (r.kind === 'title') { vertical(1); return; }
      if (r.kind !== 'words') { lines(act.n + 1, 0, [''], act.n + 1, 'w', 0); return; }
      if (act.a !== act.b) type(Math.min(act.a, act.b), Math.max(act.a, act.b), '');
      lines(act.n, 1, C.split(r, act.b), act.n + 1, 'w', 0, true);
    }
    function key(e) {
      if (!act || composing || e.isComposing || e.keyCode === 229) return;
      var k = e.key, cmd = (e.metaKey || e.ctrlKey) && !e.altKey, one = act.a === act.b, len = ta.value.length, done = true, low = String(k).toLowerCase();
      selected();
      if (cmd && low === 'z') post(e.shiftKey ? { spRedo: 1 } : { spUndo: 1 });
      else if (cmd && low === 'y' && e.ctrlKey) post({ spRedo: 1 });
      else if (cmd && (low === 'b' || low === 'i' || low === 'u')) format(low);
      else if (k === 'Enter') newline();
      else if ((k === 'ArrowUp' || k === 'ArrowDown') && !cmd && !e.shiftKey && !e.altKey) { var g = goal; vertical(k === 'ArrowUp' ? -1 : 1); if (g !== null) goal = g; }
      else if (k === 'Backspace' && one && act.b === 0) prevEnd();
      else if (k === 'Delete' && one && act.b === len && act.part === 'w') nextUp();
      else if ((k === 'ArrowLeft' || k === 'ArrowRight') && one && !cmd && !e.shiftKey && !e.altKey && act.b === (k === 'ArrowLeft' ? 0 : len)) {
        var all = rows(), d = k === 'ArrowLeft' ? -1 : 1, i = all.indexOf(act.e) + d, r = null, part = act.part;
        for (; i >= 0 && i < all.length && !(r = rowOf(all[i])); i += d);
        if (r) { if (r.kind !== 'words') part = 'w'; enter(+all[i].getAttribute('data-l'), part, d > 0 ? 0 : part === 'c' ? C.chords(r).text.length : r.m.text.length); }
        goal = null;
      } else if (k === 'Escape') { ta.blur(); leave(); }
      else done = false;
      if (done) e.preventDefault();
    }

    /* ---- formatting ---- */
    function format(t) {
      if (!act) return;
      var a = Math.min(act.a, act.b), b = Math.max(act.a, act.b), f;
      if (a === b) { /* nothing selected: for what is typed next */
        if (act.part === 'c') return;
        f = [(act.f || act.r.m.f[b > 0 ? b - 1 : 0] || []).slice()];
        M.set(f, 0, 1, t, !!t && !M.has(f, 0, 1, t)); act.f = f[0];
        return;
      }
      C.format(act.r, act.part, a, b, t, !!t && !C.formatted(act.r, act.part, a, b, t));
      commit(where());
    }
    function showBar(p, z) {
      if (!bar) {
        bar = el('div', 'se-bar');
        TOOLS.forEach(function (t) {
          if (!t) { el('i', 'se-gap', bar); return; }
          var b = el('button', /^#/.test(t[1]) ? 'se-dot' + (t[3] ? ' se-hi' : '') : '', bar);
          b.type = 'button'; b.title = t[2]; b.setAttribute('aria-label', t[2]); b.setAttribute('data-t', t[0]);
          if (/^#/.test(t[1])) el('span', '', b).style.background = t[1]; else { b.textContent = t[1]; if (t[3]) b.style.cssText = t[3]; }
        });
        bar.addEventListener('mousedown', function (e) { e.preventDefault(); e.stopPropagation(); });
        bar.addEventListener('click', function (e) { var b = e.target.closest('button'); if (b) format(b.getAttribute('data-t')); });
      }
      bar.style.display = '';
      var a = Math.min(act.a, act.b), b = Math.max(act.a, act.b), y = act.e.getBoundingClientRect().top - z.top - bar.offsetHeight - 6;
      [].forEach.call(bar.querySelectorAll('button'), function (x) { var t = x.getAttribute('data-t'); x.classList.toggle('on', !!t && C.formatted(act.r, act.part, a, b, t)); });
      bar.style.left = Math.max(4, Math.min(pos(a).x - z.left - 10, z.width - bar.offsetWidth - 4)) + 'px';
      bar.style.top = (y < 2 ? p.bottom - z.top + 8 : y) + 'px';
    }
    function hideBar() { if (bar) bar.style.display = 'none'; }

    /* ---- pasting ---- */
    var KEEP = { B: 'b', STRONG: 'b', I: 'i', EM: 'i', U: 'u', S: 's', STRIKE: 's', DEL: 's', SUB: 'sub', SUP: 'sup' };
    /* the runs of text in pasted HTML, line by line, with the formatting ChordPro has a tag for */
    function runs(html) {
      var d = new win.DOMParser().parseFromString(html, 'text/html'), out = [[]];
      function br() { out.push([]); }
      function walk(n, f) {
        [].forEach.call(n.childNodes, function (c) {
          if (c.nodeType === 3) { var s = c.nodeValue.replace(/[\s\u00a0]+/g, ' '); if (s && (s !== ' ' || out[out.length - 1].length)) out[out.length - 1].push([s, f]); return; }
          if (c.nodeType !== 1 || /^(STYLE|SCRIPT|HEAD|TITLE|META)$/.test(c.tagName)) return;
          if (c.tagName === 'BR') { br(); return; }
          var g = f.slice(), st = c.style || {}, block = /^(P|DIV|LI|H[1-6]|TR|BLOCKQUOTE|PRE|UL|OL|TABLE)$/.test(c.tagName);
          function add(t, yes) { var a = [g]; M.set(a, 0, 1, t, yes); g = a[0]; }
          if (KEEP[c.tagName]) add(KEEP[c.tagName], !(c.tagName === 'B' && /^(normal|400)$/.test(st.fontWeight)));
          if (/^(bold|bolder|[6-9]00)$/.test(st.fontWeight)) add('b', true); else if (/^(normal|400)$/.test(st.fontWeight)) add('b', false);
          if (/italic|oblique/.test(st.fontStyle)) add('i', true);
          if (/underline/.test(st.textDecoration || st.textDecorationLine)) add('u', true);
          if (/line-through/.test(st.textDecoration || st.textDecorationLine)) add('s', true);
          if (block && out[out.length - 1].length) br();
          walk(c, g);
          if (block && out[out.length - 1].length) br();
        });
      }
      walk(d.body, []);
      while (out.length > 1 && !out[out.length - 1].length) out.pop();
      return out;
    }
    function paste(e) {
      if (!act) return;
      var d = e.clipboardData, plain = d ? d.getData('text/plain').replace(/\r\n?/g, '\n') : '', html = d ? d.getData('text/html') : '', ls;
      e.preventDefault(); selected();
      if (!plain && !html) return;
      ls = html && act.part === 'w' && /<(b|strong|i|em|u|s|strike|del|sub|sup)\b|font-weight|font-style|text-decoration/i.test(html) ? runs(html) : null;
      if (!ls || (plain && ls.map(function (l) { return l.map(function (x) { return x[0]; }).join(''); }).join('').replace(/\s/g, '') !== plain.replace(/\s/g, ''))) ls = plain.split('\n').map(function (l) { return [[l, undefined]]; });
      var a = Math.min(act.a, act.b), b = Math.max(act.a, act.b), r = act.r, from = where();
      function into(row, at, l) { l.forEach(function (x) { at = C.editWords(row, at, at, x[0], x[1]); }); return at; }
      if (act.part === 'c' || r.kind !== 'words' || ls.length === 1) {
        if (act.part === 'c') type(a, b, plain.replace(/\n/g, ' '));
        else { if (a !== b) C.editWords(r, a, b, ''); act.a = act.b = into(r, a, [].concat.apply([], ls.map(function (l, i) { return i ? [[' ', undefined]].concat(l) : l; }))); act.f = null; }
        commit(from); return;
      }
      if (a !== b) C.editWords(r, a, b, '');
      var two = C.split(r, a), first = C.row(two[0]), out = [], last, k;
      into(first, first.m.text.length, ls[0]); out.push(C.line(first));
      ls.slice(1, -1).forEach(function (l) { var x = C.row(''); into(x, 0, l); out.push(C.line(x)); });
      last = C.row(two[1]) || C.row(''); last.m.chords.forEach(function (c) { if (!c.at) c.hold = false; });
      k = into(last, 0, ls[ls.length - 1]); out.push(C.line(last));
      lines(act.n, 1, out, act.n + out.length - 1, 'w', k);
    }

    /* ---- the mouse ---- */
    function tip(e, s) {
      var z = box.getBoundingClientRect();
      if (tipEl) tipEl.remove();
      var t = tipEl = el('div', 'se-tip'); t.textContent = s;
      t.style.left = Math.max(4, Math.min(e.clientX - z.left, z.width - t.offsetWidth - 6)) + 'px'; t.style.top = (e.clientY - z.top + 14) + 'px';
      win.setTimeout(function () { t.remove(); }, 2600);
    }
    function nearest(x, y) { /* the row a click beside the words belongs to */
      var best = null, d = Infinity;
      [].forEach.call(sheet.querySelectorAll(ROWS), function (e) {
        var q = e.getBoundingClientRect(), dx = x < q.left ? q.left - x : x > q.right ? x - q.right : 0, dy = y < q.top ? q.top - y : y > q.bottom ? y - q.bottom : 0, v = dy + dx * 3;
        if (v < d) { d = v; best = e; }
      });
      return best;
    }
    function down(e) {
      if (e.button || (bar && bar.contains(e.target)) || (tabEl && tabEl.contains(e.target))) return;
      closeTab();
      var t = e.target.closest ? e.target : e.target.parentNode, row = t.closest('[data-l],[data-tab]'), x = e.clientX, y = e.clientY, n, r, part, h, again;
      e.preventDefault();
      if (!row && t.closest('.sh-head,h1,.sh-sub,.sh-by,.sh-mt')) { tip(e, "This comes from the work's information, or from its own line in the code."); return; }
      if (!row && t.closest('.sh-rail,.sh-chd')) { tip(e, 'Chord shapes are changed with {define} in the code.'); return; }
      if (!row && t.closest('.sh-foot')) { tip(e, 'The lines at the foot are changed in the code.'); return; }
      if (!row && t.closest('.sh-note')) { tip(e, '(repeat) stands for the chorus above, so change it there.'); return; }
      row = row || nearest(x, y);
      if (!row) { var ls = linesOf(); if (!ls[ls.length - 1].trim()) enter(ls.length - 1, 'w', 0); else lines(ls.length, 0, [''], ls.length, 'w', 0); return; }
      if (row.hasAttribute('data-tab')) { openTab(row); return; }
      n = +row.getAttribute('data-l'); goal = null;
      if (row.classList.contains('gap')) { enter(n, 'w', 0); return; }
      again = act && act.n === n;
      if (!again) { leave(); row = rowEl(n); }
      r = again ? act.r : row && rowOf(row);
      if (!r) { tip(e, 'This line can only be changed in the code.'); return; }
      ready(row);
      part = 'w';
      if (r.kind === 'words') {
        var c = cellsOf(row).map(function (q) { var a = q.i.getBoundingClientRect(), b = q.b.getBoundingClientRect(); return { d: Math.max(0, a.top - y, y - b.bottom) * 1000 + Math.max(0, b.left - x, x - Math.max(a.right, b.right)), c: y < b.top + 1 }; }).sort(function (a, b) { return a.d - b.d; })[0];
        if (c.c) part = 'c';
      }
      h = part === 'c' ? { k: hitChord(row, r, x, y) } : hitWord(row, r, x, y);
      if (e.shiftKey && again && act.part === part) { act.b = h.k; sync(); caret(); }
      else enter(n, part, h.k, h.k, h.hold);
      if (!act) return;
      if (e.detail === 2) word(h.k); else if (e.detail > 2) { act.a = 0; act.b = act.part === 'c' ? ta.value.replace(/\s+$/, '').length : ta.value.length; sync(); caret(); }
      drag = { n: n, part: part }; hideBar();
    }
    function word(k) {
      var v = ta.value, a = k, b = k, w = /[^\s.,;:!?"()\u2014\u201c\u201d]/;
      if (act.part === 'c') w = /\S/;
      while (a > 0 && w.test(v.charAt(a - 1))) a--;
      while (b < v.length && w.test(v.charAt(b))) b++;
      act.a = a; act.b = b; sync(); caret();
    }
    function move(e) {
      if (!drag || !act) return;
      if (!(e.buttons & 1)) { up(); return; }
      if (e.detail > 1) return;
      var was = act.r.tail, k = act.part === 'c' ? hitChord(act.e, act.r, e.clientX) : hitWord(act.e, act.r, e.clientX, act.r.kind === 'words' ? undefined : e.clientY).k;
      if (act.part === 'c') { C.tail(act.r, was || 0); k = Math.min(k, ta.value.length); }
      if (k !== act.b && Math.abs(k - act.a) + Math.abs(act.b - act.a) > 0) { act.b = k; sync(); caret(); }
    }
    function up() { if (drag) { drag = null; if (act) caret(); } }

    /* ---- guitar tab: its lines as they are in the chart, in a box of their own ---- */
    function openTab(pre) {
      var q = pre.getAttribute('data-tab').split('-').map(Number), z = box.getBoundingClientRect(), b = pre.getBoundingClientRect(), cs = win.getComputedStyle(pre), sc = scale(), count = q[1] - q[0] + 1;
      leave();
      pre = sheet.querySelector('[data-tab="' + q.join('-') + '"]') || pre;
      tabEl = el('textarea', 'se-tab'); tabEl.spellcheck = false; tabEl.setAttribute('aria-label', 'Guitar tab');
      tabEl.value = linesOf().slice(q[0], q[1] + 1).join('\n');
      ['fontFamily', 'fontSize', 'lineHeight'].forEach(function (k) { tabEl.style[k] = cs[k]; });
      tabEl.style.left = (b.left - z.left) + 'px'; tabEl.style.top = (b.top - z.top) + 'px'; tabEl.style.width = pre.offsetWidth + 'px'; tabEl.style.transform = 'scale(' + sc + ')';
      function size() { tabEl.style.height = 'auto'; tabEl.style.height = Math.max(tabEl.scrollHeight, pre.offsetHeight) + 'px'; }
      size();
      tabEl.addEventListener('input', function () {
        var to = tabEl.value.split('\n').map(function (l) { return T.tag(l) ? l.replace(/\{/g, '(').replace(/\}/g, ')') : l; }), ls = linesOf();
        ls.splice.apply(ls, [q[0], count].concat(to)); count = to.length;
        text = ls.join('\n'); size(); send();
      });
      tabEl.addEventListener('keydown', function (e) {
        if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'z') { e.preventDefault(); post(e.shiftKey ? { spRedo: 1 } : { spUndo: 1 }); }
        else if (e.key === 'Escape') { e.preventDefault(); closeTab(); }
      });
      tabEl.addEventListener('blur', function () { win.setTimeout(function () { if (tabEl && doc.activeElement !== tabEl) closeTab(); }, 0); });
      focus(tabEl);
    }
    function closeTab() { if (!tabEl) return; var t = tabEl; tabEl = null; t.remove(); o.paint(text, act ? act.n : -1); dress(); }

    /* ---- starting, and what the page around says ---- */
    function start() {
      if (on) return;
      on = true;
      el('style', '', doc.head).textContent = CSS;
      sheet.classList.add('se-on');
      rulerW = el('span', 'se-rule'); rulerC = el('span', 'se-rule');
      layer = el('div', 'se-layer');
      ta = el('textarea', 'se-in'); ta.setAttribute('aria-label', 'Chord sheet'); ta.spellcheck = false; ta.tabIndex = -1;
      ['autocapitalize', 'autocorrect', 'autocomplete'].forEach(function (k) { ta.setAttribute(k, 'off'); });
      ta.addEventListener('keydown', key);
      ta.addEventListener('input', typed);
      ta.addEventListener('paste', paste);
      ta.addEventListener('beforeinput', function (e) {
        if (e.inputType === 'historyUndo' || e.inputType === 'historyRedo') { e.preventDefault(); post(e.inputType === 'historyUndo' ? { spUndo: 1 } : { spRedo: 1 }); }
        else if (/^insert(Line|Para)/.test(e.inputType)) e.preventDefault();
      });
      ta.addEventListener('compositionstart', function () { composing = true; });
      ta.addEventListener('compositionend', function () { composing = false; win.setTimeout(typed, 0); });
      ta.addEventListener('keyup', selected); ta.addEventListener('select', selected);
      doc.addEventListener('selectionchange', selected);
      ta.addEventListener('focus', function () { if (act) caret(); });
      ta.addEventListener('blur', function () { win.setTimeout(blurred, 0); });
      box.addEventListener('mousedown', down); doc.addEventListener('mousemove', move); doc.addEventListener('mouseup', up);
      win.addEventListener('resize', function () { if (act) caret(); });
      win.addEventListener('beforeprint', function () { closeTab(); leave(); });
    }
    function blurred() { /* to the code beside it: the row is done with. To another app: the cursor waits. */
      if (!act || (doc.activeElement === ta && doc.hasFocus())) return;
      if (here()) caret(); else { leave(); ta.blur(); }
    }
    function hear(m) {
      if (m.spEdit) { start(); if (text) again(); return true; }
      if (typeof m.spChart !== 'string') return false;
      var t = m.spChart.replace(/\r\n?/g, '\n'), i;
      if (!on) { text = t; return false; }
      if (!m.spForce && !composing) {
        if (t === text) { sent = []; return true; }
        if ((i = sent.lastIndexOf(t)) > -1) { sent.splice(0, i + 1); return true; } /* its own typing, coming back */
      }
      var mine = here(), was = !!act;
      if (tabEl) { tabEl.remove(); tabEl = null; }
      text = t; sent = []; act = null;
      o.paint(text, -1); clear();
      if (m.spForce && mine) {
        var at = m.spAt, e = at && rowEl(at[0]);
        if (at && enter(at[0], at[1], at[2], at[3], true)) return true;
        for (i = m.spLine; i >= 0 && !(e = rowEl(i)); i--);
        if (e && !e.classList.contains('gap')) { var r = rowOf(e); if (r) enter(i, 'w', r.m.text.length); }
        if (!act && was) focus(ta);
      }
      return true;
    }
    function again() { o.paint(text, act ? act.n : -1); if (on) dress(); } /* the sheet was drawn by someone else, or in another key */
    api.again = function () { if (on) again(); };
    hear.dress = function () { if (on) dress(); };
    hear.again = function () { if (!on) return false; known = {}; again(); return true; };
    return hear;
  }

  var api = { core: core, page: page };
  if (node) module.exports = api; else root.SPSheetEdit = api;
}(typeof window !== 'undefined' ? window : null));
