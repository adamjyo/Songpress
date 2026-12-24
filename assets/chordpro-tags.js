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
  var RAW = /^start_of_(tab)$/; /* what stands in these is printed as typed */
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
    if (name === 'meta') { v = /^([A-Za-z_]\w*)[\s:]+(.*)$/.exec(t.value); if (v) { t.name = v[1].toLowerCase(); t.value = v[2]; } } /* {meta: composer Adam Page} */
    else if (name === 'cb') t.name = t.value ? 'comment_box' : 'column_break'; /* chordpro.org gives cb to both */
    else if (Object.prototype.hasOwnProperty.call(SHORT, name)) t.name = SHORT[name];
    return t;
  }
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

  /* a chart, line by line: { tag } for a tag, { text } for words and chords (an empty line too), { raw: 'tab', text } for
     a line of guitar tab; each with its line number, from 0. Notes (# …) and what is for another instrument are left out. */
  function read(text) {
    var out = [], raw = '', skip = '';
    String(text == null ? '' : text).split(/\r\n|\r|\n/).forEach(function (line, n) {
      if (raw) {
        var e = tag(line);
        if (!e || e.name !== 'end_of_' + raw) { if (!skip) out.push({ raw: raw, text: line, line: n }); return; }
      }
      if (!raw && /^\s*#/.test(line)) return;
      (JOINED.test(line) ? line.match(/\{[^{}\n]*\}/g) : [line]).forEach(function (l) {
        var t = tag(l);
        if (!t) { if (!skip) out.push({ text: l, line: n }); return; }
        if (t.name === 'end_of_' + raw) raw = '';
        if (skip) { if (t.name === 'end_of_' + skip) skip = ''; return; }
        var s = /^start_of_(.+)$/.exec(t.name);
        if (s && RAW.test(t.name)) raw = s[1];
        if (!wanted(t) && !/^end_of_/.test(t.name)) { if (s) skip = s[1]; return; }
        out.push({ tag: t, line: n });
      });
    });
    return out;
  }

  var api = { tag: tag, attrs: attrs, label: label, read: read, wanted: wanted, JOINED: JOINED };
  if (typeof module === 'object' && module.exports) module.exports = api;
  else if (root) root.SPTags = api;
}(typeof window !== 'undefined' ? window : null));
