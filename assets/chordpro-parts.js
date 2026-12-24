/* The parts of a chord sheet besides words and chords, as chordpro.org has them: chord grids, pictures, text blocks,
   and the fonts, sizes and colours a chart asks for. Each gives the HTML the sheet (assets/chordtool.js) puts in.
   Works in the browser (window.SPParts) and in node for the tests (module.exports). */
(function (root) {
  'use strict';
  var node = typeof module === 'object' && module.exports;
  var TAGS = node ? require('./chordpro-tags.js') : root.SPTags, M = node ? require('./chordpro-markup.js') : root.SPMarkup, CH = node ? require('./chord-shapes.js') : root.SPChords;
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

  /* ---------- chord grids ---------- */

  /* {start_of_grid: shape="4x4" label="Intro"}, or the older {start_of_grid: 4x4 Intro} */
  function gridHead(v) {
    var a = TAGS.attrs(v), m = /^\s*((?:\d+\+)?\d+(?:x\d+)?(?:\+\d+)?)(?=[\s:]|$)[\s:]*(.*)$/i.exec(String(v || ''));
    var s = a ? a.shape || '' : (m ? m[1] : ''), n = /^(?:(\d+)\+)?(\d+)(?:x(\d+))?(?:\+(\d+))?$/i.exec(s);
    return { label: a ? TAGS.label(v) : TAGS.label(m ? m[2] : v), cells: n ? n[2] * (n[3] || 1) : 0 };
  }
  var BAR = /^(:?\|{1,2}[.:]?)(\d+>?|[Ss])?$/;
  function cell(w) { return /^(\.|\/|%%?)$/.test(w) || w.split('~').every(function (c) { return c === '' || c === '/' || c === '.' || !!CH.parse(c) || /^\*/.test(c) || /^n\.?c\.?$/i.test(c); }); }
  /* one row: { left, right (the words beside it), strum, toks: [{ bar, volta } or { cell, at }] } */
  function gridRow(line) {
    var ws = [], re = /\S+/g, m, first = -1, last = -1, r = { left: '', right: '', strum: false, toks: [] };
    while ((m = re.exec(line))) ws.push({ w: m[0], at: m.index, bar: BAR.exec(m[0]) });
    ws.forEach(function (x, i) { if (x.bar) { if (first < 0) first = i; last = i; } });
    if (first < 0) { if (ws.length && ws.every(function (x) { return cell(x.w); })) first = 0; else { r.left = line.trim(); return r; } }
    r.strum = !!(ws[first].bar && /s/i.test(ws[first].bar[2] || ''));
    var end = ws.length, tail = ws.slice(last + 1);
    if (last > -1 && tail.length && !(r.strum || tail.every(function (x) { return cell(x.w); }))) { end = last + 1; r.right = line.slice(tail[0].at).trim(); }
    if (first > 0) r.left = line.slice(0, ws[first].at).trim();
    ws.slice(first, end).forEach(function (x) {
      r.toks.push(x.bar ? { bar: x.bar[1], volta: /^\d/.test(x.bar[2] || '') ? x.bar[2].replace('>', '') : '' } : { cell: x.w, at: x.at });
    });
    return r;
  }
  function mapCell(w, fn) { return w.split('~').map(function (c) { return CH.parse(c) ? fn(c) : c; }).join('~'); }
  /* a row's text with every chord changed by fn; the words beside it and strumming rows stay */
  function gridMap(line, fn) {
    var r = gridRow(line), out = '', at = 0;
    if (!r.strum) r.toks.forEach(function (t) { if (t.cell) { out += line.slice(at, t.at) + mapCell(t.cell, fn); at = t.at + t.cell.length; } });
    return out + line.slice(at);
  }
  function gridChords(line) {
    var out = [], r = gridRow(line);
    if (!r.strum) r.toks.forEach(function (t) { if (t.cell) t.cell.split('~').forEach(function (c) { if (CH.parse(c)) out.push(c); }); });
    return out;
  }
  function stroke(w) { /* dn, d+, ux, ua …: an arrow, and how it is struck */
    var m = /^(up|dn|u|d|x)(\+|a|x|s)*$/i.exec(w);
    if (!m) return w === '.' ? '' : w;
    if (/^x$/i.test(w)) return '\u00d7';
    var rest = w.slice(m[1].length);
    return (/^u/i.test(w) ? '\u2191' : '\u2193') + rest.replace('+', '>').replace('a', '~').replace('s', '.');
  }
  /* the rows of one grid, w points wide, every cell the same width */
  function gridHtml(rows, cells, w, css) {
    var rs = rows.map(function (x) { return { line: x.line, move: x.move, r: gridRow(x.text) }; }), most = cells, bars = 0, L = 0, R = 0;
    rs.forEach(function (x) {
      var n = x.r.toks.filter(function (t) { return t.cell; }).length;
      most = Math.max(most, n); bars = Math.max(bars, x.r.toks.length - n);
      if (x.r.toks.length) { L = Math.max(L, M.strip(x.r.left).length); R = Math.max(R, M.strip(x.r.right).length); }
    });
    L = Math.min(L * 5 + (L ? 4 : 0), w / 4); R = Math.min(R * 5 + (R ? 4 : 0), w / 4);
    var cw = Math.max(4, Math.min(34, Math.floor((w - L - R - bars * 8) / Math.max(1, most) * 10) / 10));
    return rs.map(function (x) {
      var r = x.r, h = '<div class="sh-gr" data-l="' + x.line + '"' + css + '>';
      if (!r.toks.length) return h + (r.left ? '<span class="gm">' + M.html(r.left) + '</span>' : '&nbsp;') + '</div>';
      if (L) h += '<span class="gm" style="width:' + L + 'pt">' + M.html(r.left) + '</span>';
      r.toks.forEach(function (t) {
        if (t.bar) { h += '<span class="gb">' + t.bar.replace('|.', '||') + (t.volta ? '<sup>' + t.volta + '</sup>' : '') + '</span>'; return; }
        var words = r.strum ? stroke(t.cell) : mapCell(t.cell, x.move).split('~').map(function (c) { return c === '.' ? '' : c.replace(/^\*/, ''); }).join(' ');
        h += '<span class="' + (r.strum ? 'gs' : 'gc') + '" style="width:' + cw + 'pt">' + (words ? esc(words) : '&nbsp;') + '</span>';
      });
      return h + (r.right ? '<span class="gm">' + M.html(r.right) + '</span>' : '') + '</div>';
    }).join('');
  }

  /* ---------- pictures ---------- */

  function num(v) { return /^\d+(\.\d+)?(%|pt|px)?$/.test(v || '') ? (/%$/.test(v) ? v : parseFloat(v) + 'pt') : ''; }
  /* a picture on the web (or one made here, a data: address); its own size, in pixels, is in sizes once it has loaded, so the
     pages can be laid out around it. Anything else, such as a file on someone's computer, is left out. */
  function image(v, src, sizes) {
    var a = TAGS.attrs(v), m;
    if (!a) { m = /^\s*(?:"([^"]*)"|'([^']*)'|(\S+))(?:\s+(.*))?$/.exec(String(v || '')); a = (m && m[4] && TAGS.attrs(m[4])) || {}; if (m && !a.src) a.src = m[1] || m[2] || m[3]; }
    src = src || a.src || '';
    if (!/^(https?:\/\/|data:image\/(svg\+xml|png|jpe?g|gif|webp)[;,])\S+$/i.test(src)) return { src: '', html: '' };
    var w = num(a.width), h = num(a.height), own = sizes && sizes[src], sc = String(a.scale || '').split(',').map(function (x) { return /^\d*\.?\d+%?$/.test(x.trim()) ? parseFloat(x) / (/%/.test(x) ? 100 : 1) : 0; });
    if (own && !own.w) return { src: src, html: '' }; /* it could not be loaded */
    var kx = sc[0] || 1, ky = sc[1] || kx;
    if (own && !w && !h) w = Math.round(own.w * 0.75 * kx * 10) / 10 + 'pt';
    var al = /^(left|right|center)$/.test(a.align || '') ? a.align : (/^(0|no|false|off)$/i.test(a.center || '') ? 'left' : 'center');
    var st = [w && 'width:' + w, h && 'height:' + h, own && !(w && h) && 'aspect-ratio:' + own.w * kx + '/' + own.h * ky, a.border && a.border !== '0' && 'border:' + (parseFloat(a.border) || 1) + 'pt solid #000'].filter(Boolean).join(';');
    return { src: src, html: ' style="text-align:' + al + '"><img src="' + esc(src) + '" alt=""' + (st ? ' style="' + st + '"' : '') + '></p>' };
  }

  /* ---------- fonts, sizes and colours ---------- */

  var SIZE = { chord: 9.5, text: 9.5, chorus: 9.5, tab: 8.5, grid: 9.5, title: 19, label: 8.5, footer: 7.5 };
  var FAMILY = [[/^times|^serif/i, "'Times New Roman',Times,serif"], [/^(helvetica|arial|sans)/i, 'Arial,Helvetica,sans-serif'], [/^(courier|mono)/i, "'Courier New',Courier,monospace"]];
  function font(v) {
    var s = String(v).trim(), out = {}, m = /^(.*\S)\s+(\d+(?:\.\d+)?)$/.exec(s);
    if (m) { s = m[1]; out.size = parseFloat(m[2]); }
    if (/[^\w .,-]/.test(s) || /\.\w{3,4}$/.test(s) || !s) return m && !/[^\w .,-]/.test(s) ? out : null; /* a font file on someone's computer */
    if (/bold/i.test(s)) out.weight = '700';
    if (/italic|oblique/i.test(s)) out.style = 'italic';
    s = s.replace(/[-, ]*(bold|italic|oblique|roman|regular)/gi, '').trim();
    var f = FAMILY.filter(function (x) { return x[0].test(s); })[0];
    if (s) out.family = f ? f[1] : "'" + s + "',Arial,sans-serif";
    return out;
  }
  /* what the chart has asked for so far: set(tag name, value) keeps a change (an empty one takes the last away), css(what)
     is the style of that part from there on */
  function look() {
    var st = {};
    function now(k) { var a = st[k] || []; return a[a.length - 1]; }
    return {
      set: function (name, v) {
        var m = /^(chord|text|chorus|tab|grid|title|label|footer|toc)(font|size|colou?r)$/.exec(name), x = null;
        if (!m) return false;
        var k = m[1] + (/^colou?r$/.test(m[2]) ? 'colour' : m[2]);
        if (!String(v).trim()) { if (st[k]) st[k].pop(); return true; }
        if (m[2] === 'font') x = font(v);
        else if (m[2] === 'size') { var z = /^\s*(\d+(?:\.\d+)?)\s*(%|pt)?\s*$/.exec(v); if (z) x = Math.min(200, z[2] === '%' ? (now(k) || SIZE[m[1]] || 9.5) * z[1] / 100 : parseFloat(z[1])); }
        else if (/^\s*(#[0-9a-f]{3,8}|[a-z]+)\s*$/i.test(v)) x = String(v).trim();
        if (x) (st[k] = st[k] || []).push(x);
        return true;
      },
      size: function (k) { return now(k + 'size'); },
      /* what: 'chord', 'text' …; inside a chorus the words take the chorus's own look, and the text's where it has none */
      css: function (k, chorus) {
        var get = function (p) { return (chorus && k === 'text' && now('chorus' + p)) || now(k + p); }, f = get('font') || {}, z = get('size') || f.size, c = get('colour');
        var s = [f.family && 'font-family:' + f.family, f.weight && 'font-weight:' + f.weight, f.style && 'font-style:' + f.style, z && 'font-size:' + Math.round(z * 10) / 10 + 'pt', c && 'color:' + c].filter(Boolean).join(';');
        return s;
      }
    };
  }

  var api = { gridHead: gridHead, gridRow: gridRow, gridMap: gridMap, gridChords: gridChords, gridHtml: gridHtml, image: image, look: look };
  if (node) module.exports = api;
  else if (root) root.SPParts = api;
}(typeof window !== 'undefined' ? window : null));
