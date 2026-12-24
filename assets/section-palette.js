/* SongPress section palette: chips for Verse 1, Verse 2, Chorus, Bridge, Verse 3, Refrain, New column and New page, and
   under them every directive on chordpro.org's directives page, grouped as that page groups them. Drag one into a
   ChordPro box, or tap it to put it in at the cursor (that is how it works on a phone). Selected lines are wrapped in a
   section. A section always lands on whole lines: dropped in the middle of a line, it goes above or below that line,
   whichever is nearer.
   Every directive is written with its short code where ChordPro has one ({sov: Verse 1} … {eov}, {soc} … {eoc}, {np}),
   and with its full name where it has none. Column break is written {colb}: chordpro.org's directives list gives colb,
   and cb there is comment_box (its column_break page says cb, so SongPress also reads a bare {cb} as a column break).
   ChordPro has no refrain section, so Refrain is a verse labelled Refrain, which every ChordPro reader shows.
   Works in the browser (window.SPSections) and in node for the tests (module.exports). */
(function (root) {
  'use strict';

  var ITEMS = [
    { id: 'verse1', label: 'Verse 1', start: '{sov: Verse 1}', end: '{eov}' },
    { id: 'verse2', label: 'Verse 2', start: '{sov: Verse 2}', end: '{eov}' },
    { id: 'chorus', label: 'Chorus', start: '{soc: Chorus}', end: '{eoc}' },
    { id: 'bridge', label: 'Bridge', start: '{sob: Bridge}', end: '{eob}' },
    { id: 'verse3', label: 'Verse 3', start: '{sov: Verse 3}', end: '{eov}' },
    { id: 'refrain', label: 'Refrain', start: '{sov: Refrain}', end: '{eov}' },
    { id: 'column', label: 'New column', start: '{colb}', end: '' },
    { id: 'page', label: 'New page', start: '{np}', end: '' }
  ];

  /* chordpro.org's directives page, in its order: [full name, short code or '', 'a' if it takes a value, or the end directive of an environment] */
  var GROUPS = [
    ['Preamble', [['new_song', 'ns']]],
    ['Meta-data', [['title', 't', 'a'], ['sorttitle', '', 'a'], ['subtitle', 'st', 'a'], ['artist', '', 'a'], ['sortartist', '', 'a'], ['composer', '', 'a'], ['lyricist', '', 'a'], ['copyright', '', 'a'], ['album', '', 'a'], ['year', '', 'a'], ['key', '', 'a'], ['time', '', 'a'], ['tempo', '', 'a'], ['duration', '', 'a'], ['capo', '', 'a'], ['tag', '', 'a'], ['meta', '', 'a']]],
    ['Formatting', [['comment', 'c', 'a'], ['highlight', '', 'a'], ['comment_italic', 'ci', 'a'], ['comment_box', 'cb', 'a'], ['image', '', 'a']]],
    ['Environments', [['start_of_chorus', 'soc', 'eoc'], ['chorus', ''], ['start_of_verse', 'sov', 'eov'], ['start_of_bridge', 'sob', 'eob'], ['start_of_tab', 'sot', 'eot'], ['start_of_grid', 'sog', 'eog']]],
    ['Delegated environments', [['start_of_abc', '', 'end_of_abc'], ['start_of_ly', '', 'end_of_ly'], ['start_of_svg', '', 'end_of_svg'], ['start_of_textblock', '', 'end_of_textblock']]],
    ['Chord diagrams', [['define', '', 'a'], ['chord', '', 'a']]],
    ['Transposition', [['transpose', '', 'a']]],
    ['Fonts, sizes and colours', [['chordfont', 'cf', 'a'], ['chordsize', 'cs', 'a'], ['chordcolour', '', 'a'], ['chorusfont', '', 'a'], ['chorussize', '', 'a'], ['choruscolour', '', 'a'], ['footerfont', '', 'a'], ['footersize', '', 'a'], ['footercolour', '', 'a'], ['gridfont', '', 'a'], ['gridsize', '', 'a'], ['gridcolour', '', 'a'], ['tabfont', '', 'a'], ['tabsize', '', 'a'], ['tabcolour', '', 'a'], ['labelfont', '', 'a'], ['labelsize', '', 'a'], ['labelcolour', '', 'a'], ['tocfont', '', 'a'], ['tocsize', '', 'a'], ['toccolour', '', 'a'], ['textfont', 'tf', 'a'], ['textsize', 'ts', 'a'], ['textcolour', '', 'a'], ['titlefont', '', 'a'], ['titlesize', '', 'a'], ['titlecolour', '', 'a']]],
    ['Output', [['new_page', 'np'], ['new_physical_page', 'npp'], ['column_break', 'colb'], ['pagetype', '', 'a'], ['diagrams', '', 'a'], ['grid', 'g'], ['no_grid', 'ng'], ['titles', '', 'a'], ['columns', 'col', 'a']]],
    ['Custom extensions', [['x_', '', 'a']]]
  ];
  var ALL = [];
  GROUPS.forEach(function (g) {
    g[1].forEach(function (d) {
      var code = d[1] || d[0], env = d[2] && d[2] !== 'a';
      ALL.push({ id: 'd-' + d[0], group: g[0], name: d[0], label: '{' + code + (d[2] === 'a' ? ': ' : '') + '}', start: '{' + code + (d[2] === 'a' ? ': }' : '}'), end: env ? '{' + d[2] + '}' : '', arg: d[2] === 'a', x: d[0] === 'x_' });
    });
  });
  function item(id) {
    var i;
    for (i = 0; i < ITEMS.length; i++) if (ITEMS[i].id === id) return ITEMS[i];
    for (i = 0; i < ALL.length; i++) if (ALL[i].id === id) return ALL[i];
    return null;
  }

  /* the text an item puts in: a section with an empty line to type in (or the lines it wraps), or a single line */
  function block(it, inner) {
    if (!it.end) return it.start + '\n';
    inner = String(inner || '').replace(/\r\n?/g, '\n').replace(/\n+$/, '');
    return it.start + '\n' + inner + '\n' + it.end + '\n';
  }

  /* where on whole lines a position lands: the start of its line, or the start of the next line, whichever is nearer */
  function snap(text, pos) {
    pos = Math.max(0, Math.min(text.length, pos | 0));
    var ls = text.lastIndexOf('\n', pos - 1) + 1, le = text.indexOf('\n', pos);
    if (le < 0) le = text.length;
    if (pos === ls) return ls;
    return pos - ls <= le - pos ? ls : (le < text.length ? le + 1 : le);
  }

  /* put an item into text at pos (or around the selection a..b). Returns { text, caret }: the caret goes on the empty line
     inside a new section, after the colon of a directive that takes a value, or after what was put in. */
  function place(text, it, a, b) {
    text = String(text || '');
    if (b === undefined) b = a;
    var lo = Math.min(a, b), hi = Math.max(a, b), wrap = it.end && hi > lo && text.slice(lo, hi).trim() !== '';
    var p, q, inner = '';
    if (wrap) {
      p = text.lastIndexOf('\n', lo - 1) + 1; /* whole lines of the selection */
      if (text.charAt(hi - 1) === '\n') q = hi;
      else { q = text.indexOf('\n', hi); q = q < 0 ? text.length : q + 1; }
      inner = text.slice(p, q);
    } else { p = snap(text, a); q = p; }
    var pre = text.slice(0, p), post = text.slice(q), ins = block(it, inner), lead = '', trail = '';
    if (pre !== '' && pre.charAt(pre.length - 1) !== '\n') lead = '\n'; /* at the end of a last line with no newline */
    if (it.end && pre.replace(/\n+$/, '') !== '' && !/\n\n$/.test(lead ? pre + lead : pre)) lead += '\n'; /* an empty line above a section */
    if (it.end && post !== '' && post.charAt(0) !== '\n') trail = '\n'; /* and below it */
    var out = pre + lead + ins + trail + post, caret;
    if (it.end && !wrap) caret = (pre + lead + it.start + '\n').length;
    else if (it.x) caret = (pre + lead).length + 3; /* {x_| */
    else if (it.arg) caret = (pre + lead + it.start).length - 1; /* {title: |} */
    else caret = (pre + lead + ins).length;
    return { text: out, caret: caret };
  }

  /* after the browser has dropped text into the box itself: where it went (the length of what before and after share) */
  function dropPoint(before, after) {
    var n = Math.min(before.length, after.length), i = 0;
    while (i < n && before.charAt(i) === after.charAt(i)) i++;
    return i;
  }

  /* the chips for every directive, grouped, as HTML for the "All ChordPro directives" panel */
  function allHtml() {
    var h = '', g = '';
    ALL.forEach(function (d) {
      if (d.group !== g) { h += (g ? '</div>' : '') + '<h5>' + d.group + '</h5><div class="sp-secpal-row">'; g = d.group; }
      var t = d.name + (d.end ? ' … ' + d.end.slice(1, -1) : '');
      h += '<span class="sp-secpal-chip sp-secpal-code" role="button" tabindex="0" draggable="true" data-sec="' + d.id + '" title="' + t + '">' + (d.end ? d.start + ' … ' + d.end : d.label) + '</span>';
    });
    return h + (g ? '</div>' : '');
  }

  /* chordpro.org: a directive is a line that starts with { and ends with }, one directive to a line (its reference
     program reads "{time: 4/4} | {tempo: 76} | {key: G}" as a single time tag). A line of tags like that, typed the
     way the sheet shows them, is read as those tags, one per line, and written back that way. */
  var JOINED = /^\s*\{[^{}\n]*\}(?:[ \t]*\|?[ \t]*\{[^{}\n]*\})+\s*$/;
  function standard(text) {
    return String(text == null ? '' : text).replace(/\r\n?/g, '\n').split('\n').map(function (l) {
      return JOINED.test(l) ? l.match(/\{[^{}\n]*\}/g).join('\n') : l;
    }).join('\n');
  }

  /* Credits picked from SongPress's writers and performers lists, one ChordPro line per person, as chordpro.org's meta
     page has it: Writer {composer: } (the names show under the title on the sheet), Lyricist {lyricist: }, Performer
     {artist: }. An older chart's {authors: A, B} still counts: a name already there, on any of those lines, is left alone. */
  var CREDIT = { composer: /^(composer|authors?|writers?)$/, authors: /^(composer|authors?|writers?)$/, lyricist: /^lyricist$/, artist: /^artist$/ };
  var HEAD = /^(title|t|sorttitle|subtitle|st|artist|sortartist|authors?|writers?|composer|lyricist|copyright|album|year|key|time|tempo|duration|capo|ccli|ccli_song|iswc|meta)$/;
  var DIR = /^\s*\{\s*([a-z_]+)\s*(?::\s*(.*?))?\s*\}\s*$/i;
  function names(v) { return String(v || '').split(/\s*[,|]\s*/).filter(function (x) { return x !== ''; }); }
  function credit(text, dir, name) {
    text = standard(text);
    name = String(name || '').trim();
    var re = CREDIT[dir];
    if (!re || !name) return { text: text, caret: -1 };
    if (dir === 'authors') dir = 'composer'; /* the old Writer choice */
    var lines = text.split('\n'), i, m, last = -1, mine = -1, pos = 0;
    for (i = 0; i < lines.length; i++) {
      m = DIR.exec(lines[i]);
      if (m && re.test(m[1].toLowerCase())) {
        mine = i;
        if (names(m[2]).some(function (x) { return x.toLowerCase() === name.toLowerCase(); })) {
          for (var j = 0; j <= i; j++) pos += lines[j].length + 1;
          return { text: text, caret: pos - 1 };
        }
      }
    }
    for (i = 0; i < lines.length; i++) { /* the meta lines at the top of the chart (blank lines and # comments among them) */
      if (/^\s*(#.*)?$/.test(lines[i])) continue;
      m = DIR.exec(lines[i]);
      if (m && HEAD.test(m[1].toLowerCase())) { last = i; continue; }
      break;
    }
    if (mine > -1 && mine < last) last = mine; /* under the last line for the same role */
    var add = '{' + dir + ': ' + name + '}';
    lines.splice(last + 1, 0, add);
    if (last + 2 < lines.length && !/^\s*$/.test(lines[last + 2]) && !(DIR.exec(lines[last + 2]) && HEAD.test(DIR.exec(lines[last + 2])[1].toLowerCase()))) lines.splice(last + 2, 0, ''); /* a blank row between the credits and the song */
    for (i = 0; i <= last + 1; i++) pos += lines[i].length + 1;
    if (text === '') lines = [add, ''];
    return { text: lines.join('\n'), caret: pos - 1 };
  }

  /* From work: the work's title, writers, time signature and tempo at the top of the chart, in the sheet's order and one
     tag to a line: title, the writers ({composer: } once per person), time, tempo, then the chart's own key (the key its
     chords are in; the work's key shows on the sheet as the original), then {copyright: year publisher} once per
     publisher on the work, which replace the chart's own copyright lines, then the work's CCLI song number as
     {meta: ccli 1234567}, which replaces a {ccli: } line. The chart's other tags follow as they were. What
     the work leaves empty stays as the chart has it, and the names on an older chart's {authors: } line are kept. */
  function fromWork(text, w) {
    text = standard(text);
    w = w || {};
    var val = function (x) { x = String(x == null ? '' : x).trim(); return x === '0' ? '' : x; };
    var wt = val(w.title), wb = names(w.by), wtime = val(w.time), wtempo = val(w.tempo);
    var lines = text === '' ? [] : text.split('\n'), i, m, end = 0;
    for (i = 0; i < lines.length; i++) { /* the details at the top of the chart */
      if (/^\s*(#.*)?$/.test(lines[i])) continue;
      m = DIR.exec(lines[i]);
      if (m && (HEAD.test(m[1].toLowerCase()) || /^(define|chord)$/i.test(m[1]))) { end = i + 1; continue; }
      break;
    }
    var wc = (w.copyright || []).map(val).filter(Boolean), wn = val(w.ccli).replace(/^#\s*/, '');
    var slot = { title: [], by: [], time: [], tempo: [], key: [], copy: [], ccli: [] }, other = [], had = [];
    lines.slice(0, end).forEach(function (l) {
      var d = DIR.exec(l), k = d ? d[1].toLowerCase() : '';
      if (k === 'title' || k === 't') slot.title.push(l);
      else if (/^(composer|authors?|writers?)$/.test(k)) had = had.concat(names(d[2]));
      else if (k === 'time') slot.time.push(l);
      else if (k === 'tempo') slot.tempo.push(l);
      else if (k === 'key') slot.key.push(l);
      else if (k === 'copyright') slot.copy.push(l);
      else if (k === 'ccli' || k === 'ccli_song' || (k === 'meta' && /^\s*ccli(_song)?[\s:]/i.test(d[2]))) slot.ccli.push(l);
      else if (!/^\s*$/.test(l)) other.push(l);
    });
    if (wt) slot.title = ['{title: ' + wt + '}'];
    if (wtime) slot.time = ['{time: ' + wtime + '}'];
    if (wtempo) slot.tempo = ['{tempo: ' + wtempo + '}'];
    var by = wb.slice();
    had.forEach(function (x) { if (!by.some(function (y) { return y.toLowerCase() === x.toLowerCase(); })) by.push(x); });
    slot.by = by.map(function (x) { return '{composer: ' + x + '}'; });
    if (wc.length) slot.copy = wc.map(function (x) { return '{copyright: ' + x + '}'; }); /* the work's year and publishers replace typed copyright lines */
    if (wn) slot.ccli = ['{meta: ccli ' + wn + '}']; /* the work's CCLI song number, in the standard's form for a name it has no tag of its own for */
    var head = [].concat(slot.title, slot.by, slot.time, slot.tempo, slot.key, slot.copy, slot.ccli, other);
    var rest = lines.slice(end);
    if (!wt && !wb.length && !wtime && !wtempo && !wc.length && !wn && head.join('\n') === lines.slice(0, end).filter(function (l) { return !/^\s*$/.test(l); }).join('\n')) return text; /* nothing to change */
    while (rest.length && /^\s*$/.test(rest[0])) rest.shift();
    return head.join('\n') + (rest.length ? '\n\n' + rest.join('\n') : '\n');
  }

  var api = { fromWork: fromWork, standard: standard, ITEMS: ITEMS, GROUPS: GROUPS, ALL: ALL, item: item, block: block, snap: snap, place: place, dropPoint: dropPoint, allHtml: allHtml, credit: credit };

  /* the browser side: wire a palette (.sp-secpal) to its textarea */
  function attach(pal, ta) {
    if (!pal || !ta || pal.getAttribute('data-sp-on')) return;
    pal.setAttribute('data-sp-on', '1');
    var box = pal.querySelector('.sp-secpal-all-list');
    if (box && !box.firstChild) box.innerHTML = allHtml();
    var dt = pal.querySelector('details[data-open-wide]'); /* open beside the editor on a wide screen, folded on a phone */
    if (dt && root && root.matchMedia && root.matchMedia('(min-width: 861px)').matches) dt.open = true;
    var touched = false, drag = null;
    ta.addEventListener('focus', function () { touched = true; });
    function put(it, a, b, base) {
      var r = place(base === undefined ? ta.value : base, it, a, b);
      ta.value = r.text;
      try { ta.focus({ preventScroll: true }); } catch (e) { ta.focus(); }
      ta.setSelectionRange(r.caret, r.caret);
      ta.dispatchEvent(new Event('input', { bubbles: true }));
    }
    function tap(it) {
      if (!touched) { put(it, ta.value.length); return; } /* the box has not been used yet: add to the end */
      put(it, ta.selectionStart || 0, ta.selectionEnd || 0);
    }
    pal.addEventListener('click', function (e) {
      var c = e.target.closest && e.target.closest('[data-sec]'); if (!c) return;
      var it = item(c.getAttribute('data-sec')); if (it) tap(it);
    });
    pal.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      var c = e.target.closest && e.target.closest('[data-sec]'); if (!c) return;
      e.preventDefault();
      var it = item(c.getAttribute('data-sec')); if (it) tap(it);
    });
    pal.addEventListener('change', function (e) { /* a name picked from the writers or performers list */
      var sel = e.target; if (!sel.matches || !sel.matches('select.sp-secpal-name') || !sel.value) return;
      var role = pal.querySelector('select.sp-secpal-role'), dir = (sel.selectedOptions[0] && sel.selectedOptions[0].getAttribute('data-dir')) || (role ? role.value : 'composer');
      var r = credit(ta.value, dir, sel.value);
      sel.value = '';
      if (r.caret < 0) return;
      ta.value = r.text;
      try { ta.focus({ preventScroll: true }); } catch (x) { ta.focus(); }
      ta.setSelectionRange(r.caret, r.caret);
      ta.dispatchEvent(new Event('input', { bubbles: true }));
    });
    pal.addEventListener('mousedown', function (e) { if (e.target.closest && e.target.closest('[data-sec]') && document.activeElement === ta) e.preventDefault(); }); /* keep the cursor where it is */
    pal.addEventListener('dragstart', function (e) {
      var c = e.target.closest && e.target.closest('[data-sec]'); if (!c) return;
      var it = item(c.getAttribute('data-sec')); if (!it) return;
      drag = { it: it, before: ta.value, text: block(it, '') };
      e.dataTransfer.effectAllowed = 'copy';
      e.dataTransfer.setData('text/plain', drag.text);
      try { e.dataTransfer.setData('application/x-songpress-section', it.id); } catch (x) {}
    });
    pal.addEventListener('dragend', function () { ta.classList.remove('sp-secpal-over'); setTimeout(function () { drag = null; }, 0); });
    ta.addEventListener('dragover', function (e) { if (!drag) return; e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; ta.classList.add('sp-secpal-over'); });
    ta.addEventListener('dragleave', function () { ta.classList.remove('sp-secpal-over'); });
    ta.addEventListener('drop', function () {
      ta.classList.remove('sp-secpal-over');
      if (!drag) return;
      var d = drag; drag = null;
      /* the browser puts the dragged text where the pointer is; then it is moved onto whole lines with the right gaps */
      setTimeout(function () {
        var at = ta.value === d.before ? (ta.selectionStart || 0) : dropPoint(d.before, ta.value);
        put(d.it, Math.min(at, d.before.length), undefined, d.before);
      }, 0);
    });
  }
  api.attach = attach;

  if (typeof module === 'object' && module.exports) module.exports = api;
  else if (root) root.SPSections = root.SPSections || api;
}(typeof window !== 'undefined' ? window : null));
