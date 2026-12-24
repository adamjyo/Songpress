/* SongPress text markup in ChordPro: <b>, <i>, <u>, <s>, <sub>, <sup>, <big>, <small>, <tt> and <span …>, as chordpro.org has
   them in words, comments, headings and chords. This file reads a line of words and chords into its letters, the tags over each
   letter and the chords between them; draws it; and writes it back. Every other file asks this one, so a tag never prints and
   never counts as a letter. Works in the browser (window.SPMarkup) and in node for the tests (module.exports). */
(function (root) {
  'use strict';

  var TAG = /<\s*(\/?)\s*([-\w]+)((?:\s[^>]*|\/)?)>/g; /* "I <3 you" is not one */
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function nameOf(t) { return /^[-\w]+/.exec(t)[0].toLowerCase(); }

  /* words with tags: out.text and out.f grow by them; stack holds the tags open at the time */
  function words(s, out, stack) {
    var last = 0, m;
    function put(t) { for (var i = 0; i < t.length; i++) out.f.push(stack.slice()); out.text += t; }
    TAG.lastIndex = 0;
    while ((m = TAG.exec(s))) {
      put(s.slice(last, m.index)); last = TAG.lastIndex;
      if (/\/\s*$/.test(m[3])) out.fixed = true; /* <sym sharp/>, <img …/>, <strut/>: a thing of its own, not a letter */
      else if (!m[1]) stack.push((m[2] + m[3]).trim().replace(/^(b|i|u|s|sub|sup|big|small|tt)\b/i, function (x) { return x.toLowerCase(); }));
      else if (stack.length && nameOf(stack[stack.length - 1]) === m[2].toLowerCase()) stack.pop(); /* one closed out of turn is passed over, as ChordPro does */
    }
    put(s.slice(last));
  }
  /* a line of words and chords: { text, f: the open tags over each letter, chords: [{ at, name, src }], fixed }. src is the chord as the code has it. */
  function parse(line) {
    var out = { text: '', f: [], chords: [], fixed: false }, re = /\[([^\]]*)\]/g, last = 0, m, stack = [];
    line = String(line == null ? '' : line);
    while ((m = re.exec(line))) {
      words(line.slice(last, m.index), out, stack); last = re.lastIndex;
      out.chords.push({ at: out.text.length, name: strip(m[1]), src: m[1] });
    }
    words(line.slice(last), out, stack);
    return out;
  }
  function strip(s) { return String(s == null ? '' : s).replace(TAG, ''); }

  /* the same for words that hold no chords: a heading, a comment */
  function text(s) { var m = { text: '', f: [], chords: [], fixed: false }; words(String(s == null ? '' : s), m, []); return m; }

  /* walks the letters, calling open(tag), close(tag) and text(s), and chord(c) between letters; what comes out is always nested and closed */
  function walk(m, h) {
    var cur = [], i, k, c = 0, buf = '', len = m.text.length;
    function flush() { if (buf) h.text(buf); buf = ''; }
    function to(t) {
      for (k = 0; k < cur.length && k < t.length && cur[k] === t[k]; k++);
      if (k === cur.length && k === t.length) return;
      flush();
      while (cur.length > k) h.close(cur.pop());
      while (cur.length < t.length) { cur.push(t[cur.length]); h.open(cur[cur.length - 1]); }
    }
    for (i = 0; i <= len; i++) {
      var f = i < len ? m.f[i] || [] : [];
      if (c < m.chords.length && m.chords[c].at <= i) {
        for (k = 0; k < cur.length && k < f.length && cur[k] === f[k]; k++);
        to(cur.slice(0, k)); flush(); /* what ends here ends before the chord, what starts here starts after it */
        while (c < m.chords.length && m.chords[c].at <= i) h.chord(m.chords[c++]);
      }
      to(f);
      if (i < len) buf += m.text.charAt(i);
    }
    flush();
  }
  function write(m, plain) { /* plain: the words of a heading or comment, which stand inside a tag of their own */
    var s = '';
    walk({ text: m.text, f: m.f || [], chords: m.chords || [] }, {
      text: function (t) { s += t; }, open: function (t) { s += '<' + t + '>'; }, close: function (t) { s += '</' + nameOf(t) + '>'; }, chord: function (c) { s += '[' + c.src + ']'; }
    });
    if (plain) return s;
    if (s.charAt(0) === '#') s = ' ' + s; /* chordpro.org: a line that starts with # is a note, not words */
    if (/\\$/.test(s)) s += ' '; /* and one that ends in \ goes on in the next */
    return s;
  }

  /* drawing */
  var STEP = { 'xx-small': 0.41, 'x-small': 0.51, small: 0.8, smaller: 0.8, medium: 1, large: 1.25, larger: 1.25, 'x-large': 1.56, 'xx-large': 1.95 };
  var FAMILY = { sans: 'Arial,Helvetica,sans-serif', 'sans-serif': 'Arial,Helvetica,sans-serif', serif: 'Times,"Times New Roman",serif', monospace: 'Menlo,Consolas,monospace', mono: 'Menlo,Consolas,monospace' };
  var PLAIN = { b: 'font-weight:700', strong: 'font-weight:700', i: 'font-style:italic', emp: 'font-style:italic', u: 'text-decoration:underline', s: 'text-decoration:line-through',
    sub: 'font-size:.8em;position:relative;top:.3em', sup: 'font-size:.8em;position:relative;top:-.3em', big: 'font-size:1.25em', small: 'font-size:.8em', tt: 'font-family:Menlo,Consolas,monospace' };
  function colour(v) { return /^(#[0-9a-f]{3}|#[0-9a-f]{6}|[a-z]{3,20})$/i.test(v) ? v : ''; }
  function attrsOf(t) {
    var out = [], re = /([-\w]+)\s*=\s*(?:"([^"]*)"|'([^']*)'|(\S+))/g, m, s = t.replace(/^[-\w]+/, '');
    while ((m = re.exec(s))) out.push([m[1].toLowerCase(), (m[2] !== undefined ? m[2] : m[3] !== undefined ? m[3] : m[4]).trim(), m[0]]);
    return out;
  }
  function css(t) {
    var n = nameOf(t), out = [];
    if (n !== 'span') return PLAIN[n] || '';
    attrsOf(t).forEach(function (a) {
      var k = a[0], v = a[1], x;
      if (/^(foreground|fgcolor|colou?r)$/.test(k)) { if (colour(v)) out.push('color:' + v); }
      else if (/^(background|bgcolor)$/.test(k)) { if (colour(v)) out.push('background:' + v); }
      else if (/^(size|font_size)$/.test(k)) {
        if (STEP[v.toLowerCase()]) out.push('font-size:' + STEP[v.toLowerCase()] + 'em');
        else if ((x = /^(\d+(?:\.\d+)?)(pt|%)?$/.exec(v))) out.push('font-size:' + x[1] + (x[2] || 'pt'));
      } else if (/^(face|font_face|font_family)$/.test(k)) { if (FAMILY[v.toLowerCase()]) out.push('font-family:' + FAMILY[v.toLowerCase()].replace(/"/g, "'")); }
      else if (/^(weight|font_weight)$/.test(k)) { if (/^(bold|normal)$/i.test(v)) out.push('font-weight:' + (/bold/i.test(v) ? 700 : 400)); }
      else if (/^(style|font_style)$/.test(k)) { if (/^(italic|oblique|normal)$/i.test(v)) out.push('font-style:' + v.toLowerCase()); }
      else if (k === 'underline') { if (/^(single|double)$/i.test(v)) out.push('text-decoration:underline' + (/double/i.test(v) ? ' double' : '')); }
      else if (k === 'overline') { if (/^(single|double)$/i.test(v)) out.push('text-decoration:overline'); }
      else if (k === 'strikethrough') { if (/^(true|1)$/i.test(v)) out.push('text-decoration:line-through'); }
      else if (k === 'rise') { if ((x = /^(-?\d+(?:\.\d+)?)%$/.exec(v))) out.push('position:relative;top:' + -x[1] / 100 + 'em'); }
    });
    return out.join(';');
  }
  /* the HTML of letters from a to b of a line that parse() read; up() changes the letters (capitals for a heading) */
  function draw(m, a, b, up) {
    var h = '';
    walk({ text: m.text.slice(a, b), f: m.f.slice(a, b).map(function (t) { return t.filter(css); }), chords: [] }, {
      text: function (t) { h += esc(up ? up(t) : t); }, open: function (t) { h += '<span style="' + css(t) + '">'; }, close: function () { h += '</span>'; }
    });
    return h;
  }
  /* the HTML of words with no chords in them: a heading, a comment, a chord's name */
  function html(s, up) {
    var m = text(s);
    return draw(m, 0, m.text.length, up);
  }

  /* formatting a run of letters. t is a tag's inside: b, i, span foreground="red"; '' with on false clears everything. */
  var AGAINST = { big: /^(big|small)$/, small: /^(big|small)$/, sub: /^(sub|sup)$/, sup: /^(sub|sup)$/ };
  var KIN = [/^(foreground|fgcolor|colou?r)$/, /^(background|bgcolor)$/, /^(size|font_size)$/, /^(face|font_face|font_family)$/];
  function without(tags, t) {
    if (!t) return [];
    var n = nameOf(t), kin = n === 'span' ? attrsOf(t).map(function (a) { return KIN.filter(function (k) { return k.test(a[0]); })[0]; }).filter(Boolean) : [], out = [];
    tags.forEach(function (x) {
      if (n !== 'span') { if (!(AGAINST[n] || { test: function (y) { return y === n; } }).test(nameOf(x))) out.push(x); return; }
      if (nameOf(x) !== 'span') { out.push(x); return; }
      var all = attrsOf(x), keep = all.filter(function (a) { return !kin.some(function (k) { return k.test(a[0]); }); });
      if (keep.length === all.length) out.push(x); else if (keep.length) out.push('span ' + keep.map(function (a) { return a[2]; }).join(' '));
    });
    return out;
  }
  function set(f, a, b, t, on) {
    for (var i = a; i < b; i++) { f[i] = without(f[i] || [], t); if (on) f[i] = f[i].concat(t); }
  }
  function has(f, a, b, t) {
    if (b <= a) return false;
    for (var i = a; i < b; i++) if ((f[i] || []).indexOf(t) < 0) return false;
    return true;
  }

  var api = { parse: parse, write: write, strip: strip, html: html, draw: draw, set: set, has: has, css: css, text: text, TAG: TAG };
  if (typeof module === 'object' && module.exports) module.exports = api;
  else if (root) root.SPMarkup = api;
}(typeof window !== 'undefined' ? window : null));
