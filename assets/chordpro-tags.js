/* SongPress ChordPro reader: the one place that says what a tag is, following chordpro.org. The chord sheet, the chord
   shapes and the ChordPro tool all read a chart with it (Songpress_ChordPro::read in PHP is the same).
   A tag is a whole line in braces: a name, then a colon or a space, then its value: {title: My Song}, {title My Song}.
   A name can end in -guitar, or in -ukulele! for "all but": SongPress charts are for guitar, so tags and sections for
   anything else are left out, as ChordPro leaves them out. A tag nobody knows is never printed.
   Works in the browser (window.SPTags) and in node for the tests (module.exports). */
(function (root) {
  'use strict';

  var FOR = 'guitar';
  var SHORT = { t: 'title', st: 'subtitle', c: 'comment', ci: 'comment_italic', soc: 'start_of_chorus', eoc: 'end_of_chorus', sov: 'start_of_verse', eov: 'end_of_verse',
    sob: 'start_of_bridge', eob: 'end_of_bridge', sot: 'start_of_tab', eot: 'end_of_tab', sog: 'start_of_grid', eog: 'end_of_grid', np: 'new_page', npp: 'new_physical_page',
    colb: 'column_break', col: 'columns', ns: 'new_song', g: 'grid', ng: 'no_grid', cf: 'chordfont', cs: 'chordsize', tf: 'textfont', ts: 'textsize' };
  /* what stands in these is kept as typed: guitar tab and text blocks print, code for other programs (ABC, LilyPond, SVG) does not */
  var RAW = /^start_of_(tab|abc|ly|svg|textblock)$/;
  /* the tags that say something about the whole song, which stand at the top of a chart */
  var HEAD = /^(title|sorttitle|subtitle|artist|sortartist|authors?|writers?|composer|lyricist|arranger|copyright|album|year|key|time|tempo|duration|capo|tag|ccli|ccli_song|iswc|transpose|columns|diagrams|titles|pagetype|\w+(font|size|colou?r))$/;
  /* chordpro.org: one tag to a line. A line of tags such as "{time: 4/4} | {tempo: 76} | {key: G}", typed the way the
     sheet shows them, is read as those tags. */
  var JOINED = /^\s*\{[^{}\n]*\}(?:[ \t]*\|?[ \t]*\{[^{}\n]*\})+\s*$/;

  /* the tag a line holds: { name (in full, small letters), value, sel, not }, or null when the line is words */
  function tag(line) {
    var m = /^\s*\{(.*)\}\s*$/.exec(String(line == null ? '' : line)), i, deep = 0, v;
    if (!m) return null;
    for (i = 0; i < m[1].length; i++) { if (m[1].charAt(i) === '{') deep++; else if (m[1].charAt(i) === '}' && --deep < 0) return null; } /* {a} word {b} */
    var d = /^\s*(\w+)(?:-([\w-]+)(!)?)?\s*(?:(?::|\s)\s*(.*?))?\s*$/.exec(m[1]);
    if (!d) return { name: '', value: '', sel: '', not: false };
    var name = d[1].toLowerCase(), t = { name: name, value: d[4] || '', sel: (d[2] || '').toLowerCase(), not: !!d[3] };
    if (name === 'meta') { v = /^([A-Za-z_]\w*)[\s:]+(.*)$/.exec(t.value); if (v) { t.name = v[1].toLowerCase(); t.value = v[2]; } t.meta = true; } /* {meta: composer Sam Smith} */
    else if (name === 'cb') t.name = t.value ? 'comment_box' : 'column_break'; /* chordpro.org gives cb to both */
    else if (Object.prototype.hasOwnProperty.call(SHORT, name)) t.name = SHORT[name];
    return t;
  }
  function head(t) { return !!t && (!!t.meta || HEAD.test(t.name)); }
  function wanted(t) { return !t.sel || (t.sel === FOR) !== t.not; }

  /* the attributes of a value: shape="4x4" label="Intro" gives { shape: '4x4', label: 'Intro' }; null when it is plain words */
  var ATTR = '([A-Za-z_][\\w:-]*)=(?:"((?:\\\\.|[^"\\\\])*)"|\'((?:\\\\.|[^\'\\\\])*)\'|(\\S+))';
  var ATTRS = new RegExp('^\\s*' + ATTR + '(?:\\s+' + ATTR + ')*\\s*$');
  function attrs(v) {
    v = String(v || '').replace(/[\u201c\u201d]/g, '"').replace(/=\s*\u2018([^\u2019]*)\u2019/g, "='$1'");
    if (!ATTRS.test(v)) return null;
    var out = {}, re = new RegExp(ATTR, 'g'), m;
    while ((m = re.exec(v))) out[m[1].toLowerCase()] = m[4] !== undefined ? m[4] : (m[2] !== undefined ? m[2] : m[3]).replace(/\\(["'\\])/g, '$1');
    return out;
  }
  /* a section's heading: label="Verse 1", or the older plain Verse 1; \n in it starts a new line */
  function label(v) {
    var a = attrs(v);
    return (a ? a.label || '' : String(v || '')).replace(/\\n/g, '\n');
  }

  /* a chart, line by line: { tag } for a tag, { text } for words and chords (an empty line too), { grid: true, text } for a
     row of a chord grid, { raw: 'tab', text } for a line kept as typed; each with its line number, from 0. A line that ends
     in \ goes on in the next one: such an entry has the number of its last line too, as to. Notes (# …) and what is for
     another instrument are left out. */
  function read(text) {
    var out = [], raw = '', skip = '', grid = false, ls = String(text == null ? '' : text).split(/\r\n|\r|\n/), n, line, at;
    function put(e) { e.line = at; if (n > at) e.to = n; out.push(e); }
    for (n = 0; n < ls.length; n++) {
      line = ls[n]; at = n;
      if (raw) {
        var e = tag(line);
        if (!e || e.name !== 'end_of_' + raw) { if (!skip) put({ raw: raw, text: line }); continue; }
      }
      while (/\\$/.test(line)) { line = line.slice(0, -1); if (n + 1 >= ls.length) break; line += ls[++n].replace(/^\s+/, ''); }
      if (!raw && line.charAt(0) === '#') continue;
      (JOINED.test(line) ? line.match(/\{[^{}\n]*\}/g) : [line]).forEach(function (l) {
        var t = tag(l);
        if (!t) { if (!skip) put(grid ? { grid: true, text: l } : { text: l }); return; }
        if (t.name === 'end_of_' + raw) raw = '';
        if (skip) { if (t.name === 'end_of_' + skip) skip = ''; return; }
        var s = /^start_of_(.+)$/.exec(t.name);
        if (s && RAW.test(t.name)) raw = s[1];
        if (!wanted(t) && !/^end_of_/.test(t.name)) { if (s) skip = s[1]; return; }
        if (s || /^end_of_/.test(t.name)) grid = t.name === 'start_of_grid';
        put({ tag: t });
      });
    }
    return out;
  }

  /* the people in a credit. Each has a tag of their own, and a name may hold a comma ({composer: Sam Smith, Jr.}); only the
     older tags ({authors: }, {writers: } …) list names with commas between them */
  function names(k, v) { return String(v || '').trim().split(/^(authors?|writers?|words|music)$/.test(k) ? /\s*[,|;]\s*/ : /\s*\|\s*|\s*;\s+/).filter(function (x) { return x !== ''; }); }

  var api = { names: names, tag: tag, attrs: attrs, label: label, read: read, wanted: wanted, head: head, JOINED: JOINED };
  if (typeof module === 'object' && module.exports) module.exports = api;
  else if (root) root.SPTags = api;
}(typeof window !== 'undefined' ? window : null));
