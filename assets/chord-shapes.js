/* SongPress guitar chord shapes: the diagram for a chord name, the SVG that draws it, and the chart's own shapes
   written as ChordPro {define: G base-fret 1 frets 3 2 0 0 0 3}, which win over the built-in ones.
   A shape is { f: six frets from low E to high e (-1 not played, 0 open), base: the starting fret }. With base 1 the
   frets are the real frets; with a higher base, 1 is the starting fret (as in ChordPro's define).
   It also moves chords by half steps, and follows a chart's {transpose}.
   Works in the browser (window.SPChords) and in node for the tests (module.exports). */
(function (root) {
  'use strict';

  var TAGS = typeof module === 'object' && module.exports ? require('./chordpro-tags.js') : root.SPTags;
  var IDX = { C: 0, 'B#': 0, 'C#': 1, Db: 1, D: 2, 'D#': 3, Eb: 3, E: 4, Fb: 4, F: 5, 'E#': 5, 'F#': 6, Gb: 6, G: 7, 'G#': 8, Ab: 8, A: 9, 'A#': 10, Bb: 10, B: 11, Cb: 11 };
  var OPEN = [40, 45, 50, 55, 59, 64]; /* E2 A2 D3 G3 B3 E4 */
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  /* a chord's root, quality and bass note, and any round brackets it is written in; null for words such as [Chorus] or [Fine] */
  function parse(c) {
    var m = /^(\(?)([A-G][#b]?)(.*?)(?:\/([A-G][#b]?))?(\)?)$/.exec(String(c).trim().replace(/\u266f/g, '#').replace(/\u266d/g, 'b'));
    if (!m) return null;
    if (!m[1] && m[5]) { m[3] += m[4] ? '/' + m[4] + ')' : ')'; m[4] = m[5] = ''; } /* the bracket belongs to the quality: Bm(add4) */
    if (/[^\W\d_]/.test(m[3].replace(/maj|min|dim|aug|sus|add|alt|omit|dom|no|ma|mi|b(?=\d)|x(?=\d)|[mMo\u00f8\u0394h]/gi, ''))) return null;
    return { pre: m[1], root: m[2], q: m[3], bass: m[4] || '', post: m[5] };
  }

  /* a chord moved by n half steps; words such as [Chorus] and [*Slowly] stay as they are */
  var SHARP = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'], FLAT = ['C', 'Db', 'D', 'Eb', 'E', 'F', 'Gb', 'G', 'Ab', 'A', 'Bb', 'B'];
  function shift(note, n, fl) { return IDX[note] === undefined ? note : (fl ? FLAT : SHARP)[((IDX[note] + n) % 12 + 12) % 12]; }
  function move(c, n, fl) {
    var p = parse(c);
    return p ? p.pre + shift(p.root, n, fl) + p.q + (p.bass ? '/' + shift(p.bass, n, fl) : '') + p.post : c;
  }
  /* a key as written ("Bb", "A minor"), moved */
  function moveKey(k, n, fl) { return String(k).replace(/^(\s*)([A-Ga-g][#b]?)(?![a-ln-z])/, function (a, sp, r) { return sp + shift(r.charAt(0).toUpperCase() + r.slice(1), n, fl); }); }
  function flatKey(k) { /* a key that is written with flats: F, Bb, Eb, Ab and Db, and their minors */
    var m = /^\s*([A-Ga-g][#b]?)\s*(m(?!aj)|min)?/.exec(k), i = m && IDX[m[1].charAt(0).toUpperCase() + m[1].slice(1)];
    return m && i !== undefined ? [5, 10, 3, 8, 1].indexOf((i + (m[2] ? 3 : 0)) % 12) > -1 : false;
  }
  var COMMON = { 'D#': 'Eb', 'G#': 'Ab', 'A#': 'Bb', 'C#': 'Db' }, COMMONM = { 'A#': 'Bb', Db: 'C#', Gb: 'F#', Ab: 'G#' };
  /* {transpose}, as chordpro.org has it: each goes on top of the ones before, an empty one takes the last away. The way
     to spell is s (sharps), f (flats) or k (as the key asks); with none, down gives flats and up sharps. Every entry of
     TAGS.read gets move(chord) and moveKey(key), as they stand at that line, and by (half steps) and flats. */
  function follow(es) {
    var st = [], key = '';
    es.forEach(function (e) {
      var t = e.tag, m;
      if (t && t.name === 'new_song') { st = []; key = ''; }
      if (t && t.name === 'key') key = t.value;
      if (t && t.name === 'transpose') {
        if (!t.value.trim()) st = st.slice(0, -1);
        else if ((m = /^\s*([-+]?\d+)(?:([s#\u266f])|([fb\u266d])|(k))?\s*$/i.exec(t.value))) {
          var now = st[st.length - 1] || { n: 0, d: '' }, d = m[2] ? 's' : (m[3] ? 'f' : (m[4] ? 'k' : ''));
          var add = parseInt(m[1], 10);
          st = st.concat({ n: now.n + add, d: d || now.d || (add < 0 ? '-' : (add ? '+' : '')) });
        }
      }
      var x = st[st.length - 1] || { n: 0, d: '' }, fl = x.d === 'f' || x.d === '-' || (x.d === 'k' && flatKey(moveKey(key || 'C', x.n)));
      e.by = x.n; e.flats = fl;
      e.move = function (c) { return x.n ? move(c, x.n, fl) : c; };
      e.moveKey = function (k) {
        if (!x.n) return k;
        return moveKey(k, x.n, fl).replace(/^(\s*)([A-G][#b]?)(?=(\s*m(?!aj))?)/, function (a, sp, r, mi) { return sp + ((mi ? COMMONM : COMMON)[r] || r); });
      };
    });
    return es;
  }

  /* the open shapes */
  var G = { C: [-1, 3, 2, 0, 1, 0], D: [-1, -1, 0, 2, 3, 2], E: [0, 2, 2, 1, 0, 0], F: [1, 3, 3, 2, 1, 1], G: [3, 2, 0, 0, 0, 3], A: [-1, 0, 2, 2, 2, 0],
    Am: [-1, 0, 2, 2, 1, 0], Dm: [-1, -1, 0, 2, 3, 1], Em: [0, 2, 2, 0, 0, 0], Fm: [1, 3, 3, 1, 1, 1],
    A7: [-1, 0, 2, 0, 2, 0], B7: [-1, 2, 1, 2, 0, 2], C7: [-1, 3, 2, 3, 1, 0], D7: [-1, -1, 0, 2, 1, 2], E7: [0, 2, 0, 1, 0, 0], G7: [3, 2, 0, 0, 0, 1],
    Cmaj7: [-1, 3, 2, 0, 0, 0], Fmaj7: [-1, -1, 3, 2, 1, 0], Amaj7: [-1, 0, 2, 1, 2, 0], Dmaj7: [-1, -1, 0, 2, 2, 2], Gmaj7: [3, 2, 0, 0, 0, 2], Emaj7: [0, 2, 1, 1, 0, 0],
    Am7: [-1, 0, 2, 0, 1, 0], Dm7: [-1, -1, 0, 2, 1, 1], Em7: [0, 2, 0, 0, 0, 0],
    Asus4: [-1, 0, 2, 2, 3, 0], Dsus4: [-1, -1, 0, 2, 3, 3], Esus4: [0, 2, 2, 2, 0, 0], Gsus4: [3, 3, 0, 0, 1, 3], Csus4: [-1, 3, 3, 0, 1, 1],
    Dsus2: [-1, -1, 0, 2, 3, 0], Asus2: [-1, 0, 2, 2, 0, 0], Esus2: [0, 2, 4, 4, 0, 0],
    Cadd9: [-1, 3, 2, 0, 3, 0], Gadd9: [3, 0, 0, 2, 0, 3], Eadd9: [0, 2, 2, 1, 0, 2], Aadd9: [-1, 0, 2, 4, 2, 0],
    C6: [-1, 3, 2, 2, 1, 0], D6: [-1, -1, 0, 2, 0, 2], E6: [0, 2, 2, 1, 2, 0], G6: [3, 2, 0, 0, 0, 0], A6: [-1, 0, 2, 2, 2, 2],
    Am6: [-1, 0, 2, 2, 1, 2], Dm6: [-1, -1, 0, 2, 0, 1], Em6: [0, 2, 2, 0, 2, 0],
    C9: [-1, 3, 2, 3, 3, 3], E9: [0, 2, 0, 1, 0, 2], G9: [3, -1, 0, 2, 0, 1], A9: [-1, 0, 2, 4, 2, 3],
    A5: [-1, 0, 2, 2, -1, -1], D5: [-1, -1, 0, 2, 3, -1], E5: [0, 2, 2, -1, -1, -1], G5: [3, 5, 5, -1, -1, -1],
    Adim: [-1, 0, 1, 2, 1, -1], Bdim: [-1, 2, 3, 4, 3, -1], Ddim: [-1, -1, 0, 1, 3, 1], Edim: [0, 1, 2, 0, -1, -1],
    Caug: [-1, 3, 2, 1, 1, 0], Eaug: [0, 3, 2, 1, 1, 0], Gaug: [3, 2, 1, 0, 0, 3],
    A7sus4: [-1, 0, 2, 0, 3, 0], D7sus4: [-1, -1, 0, 2, 1, 3], E7sus4: [0, 2, 0, 2, 0, 0],
    Bm7b5: [-1, 2, 3, 2, 3, -1], Em7b5: [0, 1, 2, 0, 3, 0], Am7b5: [-1, 0, 1, 0, 1, -1],
    Bb: [-1, 1, 3, 3, 3, 1] };
  var ALIAS = { min: 'm', mi: 'm', '-': 'm', M7: 'maj7', ma7: 'maj7', 'Δ': 'maj7', 'Δ7': 'maj7', min7: 'm7', mi7: 'm7', '-7': 'm7', sus: 'sus4', '2': 'add9', add2: 'add9', 'ø': 'm7b5', 'ø7': 'm7b5', '+': 'aug', o: 'dim', '°': 'dim', dim7: 'dim7', o7: 'dim7', '°7': 'dim7', '7sus': '7sus4' };
  function qual(q) { return ALIAS[q] !== undefined ? ALIAS[q] : q; }

  /* the movable shapes, frets counted from the barre (1 = the barre fret): E shape (root on low E), A shape (root on A) */
  var BAR = {
    E: { '': [1, 3, 3, 2, 1, 1], m: [1, 3, 3, 1, 1, 1], '7': [1, 3, 1, 2, 1, 1], m7: [1, 3, 1, 1, 1, 1], maj7: [1, 3, 2, 2, 1, 1], sus4: [1, 3, 3, 3, 1, 1], '6': [1, 3, 3, 2, 3, 1], m6: [1, 3, 3, 1, 3, 1], '7sus4': [1, 3, 1, 3, 1, 1], '5': [1, 3, 3, -1, -1, -1], dim7: [1, -1, 0, 1, 0, -1] },
    A: { '': [-1, 1, 3, 3, 3, 1], m: [-1, 1, 3, 3, 2, 1], '7': [-1, 1, 3, 1, 3, 1], m7: [-1, 1, 3, 1, 2, 1], maj7: [-1, 1, 3, 2, 3, 1], sus4: [-1, 1, 3, 3, 4, 1], sus2: [-1, 1, 3, 3, 1, 1], add9: [-1, 2, 1, -1, 2, 2], '6': [-1, 1, 3, 3, 3, 3], m6: [-1, 1, 3, 3, 2, 3], '7sus4': [-1, 1, 3, 1, 4, 1], '5': [-1, 1, 3, 3, -1, -1], '9': [-1, 2, 1, 2, 2, 2], m9: [-1, 2, 0, 2, 2, -1], maj9: [-1, 2, 1, 3, 2, -1], dim: [-1, 1, 2, 3, 2, -1], m7b5: [-1, 1, 2, 1, 2, -1], aug: [-1, 2, 1, 0, 0, -1] }
  };
  /* where the root of each movable shape sits, counted from the barre fret */
  var ROOTAT = { add9: 2, '9': 2, m9: 2, maj9: 2, aug: 2, dim7: 1 };
  function barre(p) {
    var q = qual(p.q), pc = IDX[p.root];
    if (pc === undefined) return null;
    var best = null;
    ['E', 'A'].forEach(function (s) {
      var sh = BAR[s][q]; if (!sh) return;
      var r = (pc - (s === 'E' ? 4 : 9) + 12) % 12, base = r - ((ROOTAT[q] || 1) - 1);
      while (base < 1) base += 12;
      var f = sh.map(function (v) { return v === 0 && base > 1 ? 0 : v; });
      if (f.some(function (v) { return v === 0; }) && base > 1) { /* a shape with a string one fret below the barre */
        f = sh.map(function (v) { return v < 0 ? -1 : v + 1; }); base -= 1;
        if (base < 1) return;
      }
      if (!best || base < best.base) best = { f: f, base: base };
    });
    return best;
  }

  /* slash chords: well-known voicings, else the chord with its bass note put on the low E or A string */
  var SL = { 'G/B': [-1, 2, 0, 0, 0, 3], 'D/F#': [2, -1, 0, 2, 3, 2], 'C/G': [3, 3, 2, 0, 1, 0], 'C/E': [0, 3, 2, 0, 1, 0], 'C/B': [-1, 2, 2, 0, 1, 0], 'C/D': [-1, -1, 0, 0, 1, 0],
    'Am/G': [3, 0, 2, 2, 1, 0], 'Am/E': [0, 0, 2, 2, 1, 0], 'Am/C': [-1, 3, 2, 2, 1, 0], 'Am/F#': [2, 0, 2, 2, 1, 0], 'D/A': [-1, 0, 0, 2, 3, 2], 'D/C': [-1, 3, 0, 2, 3, 2], 'D/E': [0, -1, 0, 2, 3, 2],
    'G/F#': [2, -1, 0, 0, 0, 3], 'G/D': [-1, -1, 0, 0, 0, 3], 'G/A': [-1, 0, 0, 0, 0, 3], 'F/C': [-1, 3, 3, 2, 1, 1], 'F/A': [-1, 0, 3, 2, 1, 1], 'F/G': [3, -1, 3, 2, 1, 1],
    'E/G#': [4, -1, 2, 1, 0, 0], 'E/B': [-1, 2, 2, 1, 0, 0], 'Em/D': [-1, -1, 0, 0, 0, 0], 'Em/B': [-1, 2, 2, 0, 0, 0], 'Em/G': [3, 2, 2, 0, 0, 0],
    'A/E': [0, 0, 2, 2, 2, 0], 'A/C#': [-1, 4, 2, 2, 2, -1], 'A/G': [3, 0, 2, 2, 2, 0], 'Bm/A': [-1, 0, 4, 4, 3, 2], 'Dm/C': [-1, 3, 0, 2, 3, 1], 'Dm/F': [1, -1, 0, 2, 3, 1] };
  function real(L) { return L.f.map(function (v) { return v < 0 ? -1 : (v === 0 ? 0 : (L.base > 1 ? L.base + v - 1 : v)); }); }
  function fromReal(r) {
    var fr = r.filter(function (v) { return v > 0; }), hi = fr.length ? Math.max.apply(null, fr) : 0;
    if (hi <= 4) return { f: r.slice(), base: 1 };
    var base = Math.min.apply(null, fr);
    return { f: r.map(function (v) { return v > 0 ? v - base + 1 : v; }), base: base };
  }
  function tones(r) { var out = []; r.forEach(function (v, i) { if (v >= 0) { var n = (OPEN[i] + v) % 12; if (out.indexOf(n) < 0) out.push(n); } }); return out; }
  function slash(L, bassPc) {
    var r = real(L), want = tones(r), best = null;
    [0, 1, 2].forEach(function (s) {
      for (var b = 0; b <= 12; b++) {
        if ((OPEN[s] + b) % 12 !== bassPc) continue;
        var n = r.slice(), low = OPEN[s] + b, muted = 0;
        for (var i = 0; i < s; i++) n[i] = -1;
        n[s] = b;
        for (i = s + 1; i < 6; i++) if (n[i] >= 0 && OPEN[i] + n[i] < low) { n[i] = -1; muted++; }
        var fr = n.filter(function (v) { return v > 0; });
        if (fr.length && Math.max.apply(null, fr) - Math.min.apply(null, fr) > 3) continue;
        var have = tones(n), lost = want.filter(function (t) { return have.indexOf(t) < 0; }).length;
        if (n.filter(function (v) { return v >= 0; }).length < 4) continue;
        var score = lost * 3 + muted * 2 + s * 1.5 + (fr.length ? Math.abs(b - Math.min.apply(null, fr)) : 0) / 4;
        if (!best || score < best.score) best = { score: score, n: n };
      }
    });
    return best ? fromReal(best.n) : null;
  }

  /* the chart's own shapes: {define: Name base-fret 3 frets x 1 3 3 3 1}, with fingers, display, diagram (off or a colour),
     and copy or copyall another chord; {chord: …} reads the same way */
  var DEF = /^\s*\{\s*(define|chord)\s*:?\s*(\S+)(?:\s+(.*?))?\s*\}\s*$/i;
  var FRETS = /\bfrets\s+((?:[xXnN]|-1|\d+)(?:\s+(?:[xXnN]|-1|\d+)){5})(?=\s|$)/i, FINGERS = /\bfingers\s+((?:-1|-|\d+|[a-z])(?:\s+(?:-1|-|\d+|[a-z])){5})(?=\s|$)/i;
  function word(s, k) { var m = new RegExp('\\b' + k + '\\s+(?:"([^"]*)"|\'([^\']*)\'|(\\S+))', 'i').exec(s); return m ? m[1] || m[2] || m[3] || '' : ''; }
  function def(line) { /* everything the line says */
    var m = DEF.exec(line); if (!m) return null;
    var r = m[3] || '', b = /base-fret\s+(\d+)/i.exec(r), f = FRETS.exec(r), g = FINGERS.exec(r), d = { kind: m[1].toLowerCase(), name: m[2], base: b ? Math.max(1, parseInt(b[1], 10)) : 1 }, w;
    if (f) d.f = f[1].split(/\s+/).map(function (v) { return /^[xXnN]$|^-1$/.test(v) ? -1 : parseInt(v, 10); });
    if (g) d.fingers = g[1].split(/\s+/).map(function (v) { return /^(-1|-|0|[xXnN])$/.test(v) ? '' : v; });
    if ((w = word(r, 'display'))) d.display = w;
    if ((w = word(r, 'diagram'))) d.diagram = w;
    if ((w = word(r, 'copyall') || word(r, 'copy'))) { d.copy = w; d.all = /\bcopyall\b/i.test(r); }
    return d;
  }
  function parseDef(line) { var d = def(line); return d && d.f ? d : null; }
  /* what a line's shape comes to: { f, base, own } with fingers, display, colour and off where it has them; null for none */
  function shapeOf(d, defs) {
    var from = d.copy && lookup(d.copy, defs), out = { f: d.f || (from && from.f), base: d.f ? d.base : (from ? from.base : 1), own: true };
    var no = /^(0|off|false|no|none|null)$/i.test(d.diagram || '');
    if (!out.f && !no) return null;
    out.f = out.f || [-1, -1, -1, -1, -1, -1];
    var g = d.fingers || (!d.f && from && from.fingers); if (g) out.fingers = g;
    var p = d.display || (d.all && from && from.display); if (p) out.display = p;
    if (no) out.off = true;
    else if (/^(#[0-9a-f]{3,8}|[a-z]+)$/i.test(d.diagram || '') && !/^(on|true|yes)$/i.test(d.diagram)) out.colour = d.diagram;
    return out;
  }
  function defsIn(text) {
    var out = {};
    follow(TAGS.read(text)).forEach(function (e) {
      var d = e.tag && e.tag.name === 'define' && def('{define: ' + e.tag.value + '}'), b = d && /^\[(.+)\]$/.exec(d.name), L = d && shapeOf(d, out);
      if (L) out[b ? e.move(b[1]) : d.name] = L;
    });
    return out;
  }
  function chordAt(e) { /* {chord: Am …}: the name and shape to show there */
    var d = def('{chord: ' + e.tag.value + '}'), b = d && /^\[(.+)\]$/.exec(d.name), n = d && (b ? e.move(b[1]) : d.name);
    return d ? { name: n, shape: shapeOf(d, null) || lookup(n, null) } : null;
  }
  function fretsOf(L) { return 'base-fret ' + L.base + ' frets ' + L.f.map(function (v) { return v < 0 ? 'x' : v; }).join(' '); }
  function defLine(name, L) { return '{define: ' + name + ' ' + fretsOf(L) + '}'; }
  /* the same line with new frets: its other words stay, and so do the fingers of the strings that did not change */
  function redef(line, L) {
    var d = def('{define: ' + TAGS.tag(line).value + '}'), was = d.f ? real({ f: d.f, base: d.base }) : [], now = real(L), g = d.fingers && d.f ? d.fingers.map(function (v, i) { return v && now[i] > 0 && was[i] === now[i] ? v : '-'; }) : [];
    var rest = line.replace(/\}\s*$/, '').replace(FINGERS, '').replace(/\bcopy(all)?\s+\S+/i, '').replace(/base-fret\s+\d+/i, '').replace(FRETS, '\u0001').replace(/\s+/g, ' ').trim();
    var put = fretsOf(L) + (/[^-]/.test(g.join('')) ? ' fingers ' + g.join(' ') : '');
    return (rest.indexOf('\u0001') > -1 ? rest.replace('\u0001', put) : rest + ' ' + put) + '}';
  }
  /* put (or take out, with L null) the chart's define line for a chord; a new one goes under the details at the top */
  function setDef(text, name, L) {
    text = String(text || '').replace(/\r\n?/g, '\n');
    var lines = text.split('\n'), at = -1, last = -1, i, t;
    follow(TAGS.read(text)).forEach(function (e) {
      var d = at < 0 && e.tag && e.tag.name === 'define' && def('{define: ' + e.tag.value + '}'), b = d && /^\[(.+)\]$/.exec(d.name);
      if (d && (b ? e.move(b[1]) : d.name) === name) at = e.line;
    });
    if (!L) { if (at > -1) lines.splice(at, 1); return lines.join('\n'); }
    if (at > -1) { lines[at] = redef(lines[at], L); return lines.join('\n'); }
    for (i = 0; i < lines.length; i++) {
      if (/^\s*(#.*)?$/.test(lines[i])) continue;
      t = TAGS.tag(lines[i]);
      if ((t && (TAGS.head(t) || /^(define|chord)$/.test(t.name))) || TAGS.JOINED.test(lines[i])) { last = i; continue; } /* a line of tags counts too */
      break;
    }
    lines.splice(last + 1, 0, defLine(name, L));
    return lines.join('\n');
  }

  /* the shape for a chord: the chart's own first, then the built-in ones */
  function lookup(c, defs) {
    if (defs && defs[c]) return defs[c];
    var p = parse(c); if (!p) return null;
    if (p.bass && p.bass !== p.root) {
      var k = p.root + qual(p.q) + '/' + p.bass;
      if (SL[k]) return fromReal(SL[k]);
      var main = lookup(p.root + p.q, null), bar = barre(p), sl = (main && slash(main, IDX[p.bass])) || (bar && slash(bar, IDX[p.bass]));
      return sl || main;
    }
    var q = qual(p.q), g = G[p.root + q];
    if (!g) { var en = { Cb: 'B', 'B#': 'C', Fb: 'E', 'E#': 'F', 'C#': 'Db', Db: 'C#', 'D#': 'Eb', Eb: 'D#', 'F#': 'Gb', Gb: 'F#', 'G#': 'Ab', Ab: 'G#', 'A#': 'Bb', Bb: 'A#' }[p.root]; if (en) g = G[en + q]; }
    return g ? { f: g, base: 1 } : barre(p);
  }

  /* the diagram: strings low E (left) to high e, five frets, a barre where one finger holds several strings */
  function diagram(name, f, base, own) { /* own: the chart's own shape, for its display name, fingers and colour */
    base = base || 1; own = own || {};
    var ink = own.colour ? ' style="fill:' + esc(own.colour) + '"' : '';
    var s = '<svg viewBox="0 0 60 78" width="60" height="78" role="img" aria-label="' + esc(name) + '"><text x="30" y="11" text-anchor="middle" class="dn">' + esc(own.display || name) + '</text>';
    for (var i = 0; i < 6; i++) s += '<line x1="' + (10 + i * 8) + '" y1="20" x2="' + (10 + i * 8) + '" y2="70" class="ds"/>';
    for (var j = 0; j <= 5; j++) s += '<line x1="10" y1="' + (20 + j * 10) + '" x2="50" y2="' + (20 + j * 10) + '" class="ds' + (j === 0 && base === 1 ? ' nut' : '') + '"/>';
    if (base > 1) s += '<text x="1" y="28" class="dx" style="font-size:7px">' + base + 'fr</text>';
    var bar = barreOf(f);
    if (bar) s += '<line x1="' + (10 + bar[0] * 8) + '" y1="25" x2="' + (10 + bar[1] * 8) + '" y2="25" class="db"' + (own.colour ? ' style="stroke:' + esc(own.colour) + '"' : '') + '/>';
    f.forEach(function (v, i) {
      var x = 10 + i * 8;
      if (v < 0) s += '<text x="' + x + '" y="17" text-anchor="middle" class="dx">x</text>';
      else if (v === 0) s += '<circle cx="' + x + '" cy="15" r="2.4" class="do"/>';
      else if (!(bar && v === 1 && i >= bar[0] && i <= bar[1])) s += '<circle cx="' + x + '" cy="' + (15 + v * 10) + '" r="3.6" class="dd"' + ink + '/>';
      if (own.fingers && own.fingers[i]) s += '<text x="' + x + '" y="77" text-anchor="middle" class="dx" style="font-size:7px">' + esc(own.fingers[i]) + '</text>';
    });
    return s + '</svg>';
  }
  /* a barre: two or more strings on the first fret with every string between them fretted (none open or not played) */
  function barreOf(f) {
    var ones = []; f.forEach(function (v, i) { if (v === 1) ones.push(i); });
    if (ones.length < 2) return null;
    for (var i = ones[0]; i <= ones[ones.length - 1]; i++) if (f[i] < 1) return null;
    return [ones[0], ones[ones.length - 1]];
  }
  var NAMES = ['C', 'C#', 'D', 'Eb', 'E', 'F', 'F#', 'G', 'Ab', 'A', 'Bb', 'B'];
  function notesOf(L) { return real(L).map(function (v, i) { return v < 0 ? null : NAMES[(OPEN[i] + v) % 12]; }); }

  var api = { G: G, BAR: BAR, SL: SL, IDX: IDX, OPEN: OPEN, parse: parse, shift: shift, move: move, moveKey: moveKey, follow: follow, chordAt: chordAt, lookup: lookup, barre: barre, slash: slash, real: real, fromReal: fromReal, diagram: diagram, barreOf: barreOf, parseDef: parseDef, defsIn: defsIn, defLine: defLine, setDef: setDef, notesOf: notesOf };
  if (typeof module === 'object' && module.exports) module.exports = api;
  else if (root) root.SPChords = api;
}(typeof window !== 'undefined' ? window : null));
