/* SongPress ChordPro tool. Runs only in this browser: it reads and writes no database and sends nothing anywhere. */
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var ed = $('ct-text'), diag = $('ct-diagrams');
  var T = window.SPTags, M = window.SPMarkup, CH = window.SPChords, P = window.SPParts, diagram = CH.diagram, IDX = CH.IDX; /* assets/chordpro-tags.js reads the chart, assets/chordpro-markup.js the <b> and <i> in its words, assets/chord-shapes.js the chords, assets/chordpro-parts.js has grids, pictures and fonts */
  var useFlats = false;
  var TR = { n: 0, fl: false }; /* sheet view: semitones to transpose by, and whether to spell with flats */
  (function () { var q = /[?&]tr=(-?\d+)/.exec(location.search); if (q) TR.n = parseInt(q[1], 10) || 0; TR.fl = /[?&]fl=1/.test(location.search); }());

  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

  /* two ways of writing the same key (Bb and A#, Am and A minor) */
  function sameKey(a, b) {
    var re = /^\s*([A-G][#b]?)\s*(m(?!aj)|min|minor)?/i, x = re.exec(String(a || '')), y = re.exec(String(b || ''));
    if (!x || !y) return String(a || '').trim().toLowerCase() === String(b || '').trim().toLowerCase();
    var nx = IDX[x[1].charAt(0).toUpperCase() + x[1].slice(1)], ny = IDX[y[1].charAt(0).toUpperCase() + y[1].slice(1)];
    return nx === ny && !!x[2] === !!y[2];
  }
  /* a chart with no {key}: the key its chords are in, taken as the first or last chord (a song nearly always starts or ends on it), whichever is played more */
  function keyOf(list) {
    var cs = [];
    list.forEach(function (c) { var p = CH.parse(c); if (p) cs.push(p.root + (/^m(?!aj)/.test(p.q) ? 'm' : '')); });
    if (!cs.length) return '';
    var a = cs[0], z = cs[cs.length - 1];
    if (a === z) return a;
    var n = function (c) { return cs.filter(function (x) { return x === c; }).length; };
    return n(z) > n(a) ? z : a;
  }
  /* a chord as written between its brackets, moved: in [<b>Am</b>] the name inside the tag */
  function mvIn(c, move) { var nm = M.strip(c); return nm !== c && nm ? c.replace(nm, function () { return move(nm); }) : move(c); }
  /* every chord and the {key}, moved by n semitones; guitar tab and other code stay as typed. Flats when asked for, and
     when going down, unless fl says which. */
  function transText(t, n, fl) {
    var raw = {}, grid = {}, mv;
    if (fl === undefined) fl = useFlats || n < 0;
    mv = function (c) { return CH.move(c, n, fl); };
    T.read(t).forEach(function (e) { if (e.raw) raw[e.line] = 1; else if (e.grid) grid[e.line] = 1; });
    return t.split('\n').map(function (l, i) {
      if (raw[i]) return l;
      if (grid[i]) l = P.gridMap(l, mv);
      return l.replace(/\[([^\]]+)\]/g, function (a, c) { return '[' + mvIn(c, mv) + ']'; })
        .replace(/(\{\s*(?:meta\s*[:\s]\s*)?(?:key|k)\s*[:\s]\s*)([A-G][#b]?)(?=[^a-z]|m|$)/gi, function (a, h, r) { return h + CH.shift(r.charAt(0).toUpperCase() + r.slice(1).toLowerCase(), n, fl); });
    }).join('\n');
  }

  /* render */
  /* a line of words and chords: chords over the words. It links back to the chart: data-l is the line's number and
     data-c where the chord stands in it (not when lines are joined). A [*note] is words, not a chord. cc and tc are the
     look of the chords and of the words. */
  function renderLine(e, cc, tc, edit) {
    var line = e.text, m = M.parse(line), segs = [], re = /\[[^\]]*\]/g, last = 0, chord = '', at = -1;
    m.chords.forEach(function (c) {
      segs.push([chord, M.draw(m, last, c.at), at]);
      chord = c.src; at = re.exec(line).index; last = c.at;
    });
    segs.push([chord, M.draw(m, last, m.text.length), at]);
    segs = segs.filter(function (s, i) { return s[0] !== '' || s[1] !== '' || (!i && segs.length === 1); });
    var b = '<b' + sty(tc) + '>';
    return '<div class="cl"' + link(e) + (edit && e.by ? ' data-by="' + e.by + '"' + (e.flats ? ' data-fl="1"' : '') : '') + '>' + segs.map(function (s) {
      var c = s[0], note = c.charAt(0) === '*';
      return '<span class="cb"><i' + (c && e.to === undefined ? ' data-c="' + s[2] + '"' : '') + (note ? ' class="an"' : '') + (c ? sty(cc) : '') + '>' + (c ? M.html(note ? c.slice(1) : mvIn(c, e.move)) || '&nbsp;' : '&nbsp;') + '</i>' + b + (s[1] || '&nbsp;') + '</b></span>';
    }).join('') + '</div>';
  }
  function sty(css) { return css ? ' style="' + esc(css) + '"' : ''; }
  function link(e) { return ' data-l="' + e.line + '"'; }
  /* chordpro.org: one directive to a line. A line of tags such as "{time: 4/4} | {tempo: 76} | {key: G}" is read as
     those tags, one per line, and .pro and Copy write them that way (assets/section-palette.js has the same). */
  var JOINED = /^\s*\{[^{}\n]*\}(?:[ \t]*\|?[ \t]*\{[^{}\n]*\})+\s*$/;
  function std(text) {
    return String(text == null ? '' : text).replace(/\r\n?/g, '\n').split('\n').map(function (l) { return JOINED.test(l) ? l.match(/\{[^{}\n]*\}/g).join('\n') : l; }).join('\n');
  }
  /* the heading a section has when the chart gives it none: {start_of_pre_chorus} is Pre chorus */
  /* a comment, with the chords in it moved by any {transpose} */
  function noteText(e) { return e.tag.value.replace(/\[([^\]]+)\]/g, function (x, c) { return '[' + mvIn(c, e.move) + ']'; }); }
  function secName(k) { return k.replace(/^start_of_/, '').replace(/_/g, ' ').replace(/^./, function (c) { return c.toUpperCase(); }); }
  function lines(s, up) { return M.html(s, up).replace(/\n/g, '<br>'); }
  var OTHER = /<(?!\s*\/?\s*(?:b|strong|i|emp|u|s|sub|sup|big|small|tt|span|sym|img|strut)\b)/gi; /* in a text block, a < that starts no tag of ChordPro's is a letter */
  function block(s) { return lines(s.replace(OTHER, '\ue000')).replace(/\ue000/g, '&lt;'); }
  function capitals(s) { return s.toUpperCase(); }
  /* guitar tab, as typed, in letters of one width, small enough for a column w points wide. A line too long even at the
     smallest size goes on under itself, all six strings together, at a bar line where there is one. */
  function tabHtml(ls, w, at, css, size) {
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
    return '<pre class="sh-tab" data-l="' + at + '" style="font-size:' + Math.min(size || 8.5, Math.floor(w / (long * 0.61) * 10) / 10) + 'pt' + (css ? ';' + esc(css) : '') + '">' + esc(out.join('\n')) + '</pre>';
  }

  function copyMark(l) { l = String(l).trim(); return /^(?:<[^<>]*>)*(©|\(c\)|copyright\b)/i.test(l) ? l : '© ' + l; }
  var NOTE = /^(comment|comment_italic|comment_box|highlight)$/, CODE = /^start_of_(abc|ly|svg)$/;
  var SIZES = {}; /* the pictures seen so far, by address: { w, h } in pixels, 0 for one that would not load */
  var seenImgs = [];
  function width(cols, nd) { /* a column, in points */
    if (cols === 2) return nd > 9 ? 190 : (nd ? 214 : 240);
    return Math.floor((525 - (nd > 9 ? 118 : (nd ? 68 : 0)) - 24 * (cols - 1)) / cols);
  }

  /* SongSelect-style printable sheet: title block, time | tempo | key, two columns, numbered sections, chords bold over the words, CCLI line at the foot */
  /* edit: { line } on a sheet that can be typed in (assets/sheet-edit.js), line being the one the cursor is in. It gets marks to
     find its way by, and room on that line when it is empty; without edit the sheet is as it prints. */
  function buildSheet(text, edit) {
    var es = CH.follow(T.read(text)), song, songs = [], secs = [], cur = null, counts, cols = 0, look;
    var pending = '', copy = [], mode = 'right', anyCols = false;
    function begin() { song = { title: '', sub: [], by: [], arr: [], artist: [], key: '', tempo: '', time: '', capo: '', ccli: '', iswc: '', chords: [], left: '' }; songs.push(song); counts = {}; look = P.look(); }
    function open(label, e) { cur = { label: label, line: e ? e.line : -1, css: look.css('label'), lines: [], brk: pending, cols: cols }; pending = ''; secs.push(cur); }
    function add(html) { (cur || (open(''), cur)).lines.push(html); }
    begin();
    /* the chord diagrams first: they take room from the columns, which sets how large a tab can be */
    var figs = '', nd = 0, defs = CH.defsIn(text);
    es.forEach(function (e) {
      if (!e.tag) return;
      if (e.tag.name === 'diagrams') { var dv = e.tag.value.trim().toLowerCase(); mode = /^(0|off|false|null|no|none)$/.test(dv) ? '' : (/^(bottom|below)$/.test(dv) ? 'bottom' : (dv === 'top' ? 'top' : 'right')); }
      else if (e.tag.name === 'no_grid') mode = '';
      else if (e.tag.name === 'grid') mode = 'right';
    });
    if (mode) chordsIn(text).forEach(function (c) { var f = CH.lookup(c, defs); if (f && !f.off) { figs += '<figure>' + diagram(c, f.f, f.base, f) + '</figure>'; nd++; } });
    var side = mode === 'right' ? nd : 0, raw = null, own = false, chor = false;
    function colw() { return width(cols || 2, side); }
    function rawEnd() { /* a tab, a text block, a drawing or a grid has come to its end */
      var r = raw; raw = null;
      if (!r) return;
      if (r.kind === 'grid') { while (r.rows.length && !r.rows[r.rows.length - 1].text.trim()) r.rows.pop(); if (r.rows.length) add(P.gridHtml(r.rows, r.cells, colw(), sty(look.css('grid')))); return; }
      var ls = r.rows.map(function (x) { return x.text; });
      while (ls.length && !ls[ls.length - 1].trim()) ls.pop();
      if (!ls.length) return;
      if (r.kind === 'tab') add(tabHtml(ls, colw(), r.rows[0].line, look.css('tab').replace(/;?font-size:[^;]+/, '').replace(/^;/, ''), look.size('tab')).replace(/^<pre/, edit ? '<pre data-tab="' + r.rows[0].line + '-' + r.rows[ls.length - 1].line + '"' : '<pre'));
      else if (r.kind === 'textblock') { var al = (T.attrs(r.head) || {}).align; add('<div class="sh-text" data-l="' + r.rows[0].line + '"' + sty([/^(left|center|right)$/.test(al || '') ? 'text-align:' + al : '', look.css('text')].filter(Boolean).join(';')) + '>' + block(ls.join('\n')) + '</div>'); }
      else if (r.kind === 'svg') picture(r.head, r.rows[0].line, 'data:image/svg+xml,' + encodeURIComponent(ls.join('\n')));
    }
    function picture(v, line, src) {
      var p = P.image(v, src, SIZES);
      if (p.src && !SIZES[p.src]) seenImgs.push(p.src);
      if (p.html) add('<p class="sh-img" data-l="' + line + '"' + p.html);
    }
    function change(k, v, e) { add('<p class="sh-note"' + link(e) + '>' + esc(k + ' - ' + v) + '</p>'); }
    function music() { return song.on || !!cur; }
    es.forEach(function (e, i) {
      if (e.raw || e.grid) {
        if (raw && raw.kind !== (e.raw || 'grid')) rawEnd();
        if (e.grid && !raw) raw = { kind: 'grid', rows: [], cells: song.cells || 0 };
        (raw = raw || { kind: e.raw, rows: [], head: '' }).rows.push(e);
        if (e.grid) { P.gridChords(e.text).forEach(function (c) { song.chords.push(e.move(c)); }); starts(e); }
        return;
      }
      if (e.tag && /^start_of_(tab|textblock|svg|abc|ly)$/.test(e.tag.name)) { rawEnd(); raw = { kind: e.tag.name.slice(9), rows: [], head: e.tag.value }; }
      else rawEnd();
      if (e.tag) {
        var k = e.tag.name, a = e.tag.value;
        if (/^(artist|arranger|authors?|writers?|composer|lyricist|words|music|key|tempo|time|capo|titles|ccli|ccli_song|iswc)$/.test(k)) a = M.strip(a);
        if (k === 'title') { song.title = a; song.titleAt = e.line; song.tcss = look.css('title'); }
        else if (k === 'subtitle') { if (a) song.sub.push(a); }
        else if (k === 'artist') song.artist = song.artist.concat(T.names(k, a));
        else if (k === 'arranger') song.arr = song.arr.concat(T.names(k, a));
        else if (/^(authors?|writers?|composer|lyricist|words|music)$/.test(k)) song.by = song.by.concat(T.names(k, a)); /* shown with " | " between */
        else if (k === 'key') { if (!song.key) { song.key = a; song.xkey = e; } else if (music()) change('Key', e.moveKey(a), e); }
        else if (k === 'tempo') { if (!song.tempo) song.tempo = a; else if (music()) change('Tempo', a, e); }
        else if (k === 'time') { if (!song.time) song.time = a; else if (music()) change('Time', a, e); }
        else if (k === 'capo') { if (!song.capo) song.capo = a; else if (music()) change('Capo', a, e); }
        else if (k === 'titles') song.align = /^(center|right)$/.test(a) ? a : '';
        else if (k === 'ccli' || k === 'ccli_song') song.ccli = a.replace(/^(ccli\s*)?(song\s*)?(#|no\.?|number)?\s*/i, ''); /* {meta: ccli 1234567}, the standard's form, or a plain {ccli: } */
        else if (k === 'iswc') song.iswc = a;
        else if (k === 'copyright') { if (a && copy.indexOf(a) < 0) copy.push(a); }
        else if (k === 'columns') { var nc = Math.max(1, Math.min(6, parseInt(a, 10) || 2)); if (nc !== (cols || 2)) { cols = nc; anyCols = true; if (cur) { if (cur.lines.length) open(''); else cur.cols = cols; } } }
        else if (k === 'new_song') {
          if (!secs.length && !song.title) return;
          cur = null; chor = false; pending = 'page'; begin();
          open(''); cur.song = song; cur = null;
        }
        else if (k === 'image') picture(a, e.line);
        else if (k === 'chord') { var one = CH.chordAt(e); if (one && one.shape) { var fig = '<figure>' + diagram(one.name, one.shape.f, one.shape.base, one.shape) + '</figure></div>', ll = cur && cur.lines, z = ll ? ll.length - 1 : -1; if (z > -1 && /^<div class="sh-chd"/.test(ll[z])) ll[z] = ll[z].replace(/<\/div>$/, '') + fig; else add('<div class="sh-chd"' + link(e) + '>' + fig); } }
        else if (k === 'column_break') { pending = 'col'; if (cur && cur.lines.length) open(''); } /* chordpro.org gives cb to both column_break and comment_box: a bare {cb} is a break, {cb: text} a box */
        else if (/^(new_page|new_physical_page)$/.test(k)) { pending = 'page'; if (cur && cur.lines.length) open(''); }
        else if (NOTE.test(k)) { if (a) add('<p class="sh-note' + (k === 'comment_box' ? ' sh-box' : '') + '"' + link(e) + '>' + M.html(noteText(e)) + '</p>'); }
        else if (k === 'chorus') { var lc = T.label(a) || 'Chorus'; cur = null; open(lc, e); add('<p class="sh-note">' + esc('(repeat)') + '</p>'); cur = null; }
        else if (CODE.test(k)) return; /* code for other programs: only a drawing can be shown, as a picture */
        else if (/^start_of_(tab|grid|textblock)$/.test(k)) { /* one with a label is a part of its own, one without stays in the verse it stands in */
          var gh = k === 'start_of_grid' ? P.gridHead(a) : null, gl = gh ? gh.label : T.label(a);
          if (gh) { song.cells = gh.cells || song.cells; raw = { kind: 'grid', rows: [], cells: song.cells || 0 }; }
          own = !!gl; if (own) open(gl, e);
        }
        else if (/^end_of_(tab|grid|textblock)$/.test(k)) { if (own) cur = null; own = false; }
        else if (/^end_of_(abc|ly|svg)$/.test(k) || look.set(k, a)) return;
        else if (/^start_of_/.test(k)) {
          var kind = secName(k), label = T.label(a);
          if (!label) { counts[kind] = (counts[kind] || 0) + 1; label = kind + (/^(verse|chorus|bridge|prechorus|pre chorus|tag|refrain|part)$/i.test(kind) ? ' ' + counts[kind] : ''); }
          chor = k === 'start_of_chorus'; open(label, e);
        } else if (/^end_of_/.test(k)) { cur = null; chor = false; }
        return;
      }
      if (e.text.trim() === '' && edit && edit.line === e.line) { add(renderLine({ line: e.line, text: '', move: e.move, by: e.by, flats: e.flats }, look.css('chord'), look.css('text', chor), edit)); return; }
      if (e.text.trim() === '') { if (cur && !cur.lines.length) return; if (!cur) return; add('<div class="gap"' + (edit ? link(e) : '') + '></div>'); return; }
      starts(e);
      chordsOf(e).forEach(function (c) { song.chords.push(c); });
      add(renderLine(e, look.css('chord'), look.css('text', chor), edit));
    });
    rawEnd();
    function starts(e) { if (!song.on) { song.on = true; if (song.key) song.xkey = e; } } /* the key as it sounds when the song begins */
    var C = window.SP_SHEET || {}, first = songs[0]; /* a chart that belongs to a work: the work's details win, and the chart's fill what the work leaves empty */
    songs.forEach(function (s) { if (s.key) s.key = s.xkey.moveKey(s.key); });
    if (C.title) { first.title = C.title; first.plain = true; first.artist = []; }
    if (C.by) first.by = String(C.by).split(/\s*[,|]\s*/).filter(Boolean);
    if (C.key) { /* the Key is the key the chords are in (the chart's own {key}, moved with any transposing); the work's key is the original */
      if (!first.key) first.key = keyOf(first.chords) || CH.moveKey(C.key, TR.n, TR.fl);
      first.orig = String(C.key).trim();
    }
    if (C.tempo && String(C.tempo) !== '0') first.tempo = C.tempo;
    if (C.time) first.time = C.time;
    function heading(s) { /* the title, any second title line, the performer, the writers, then time signature, tempo, key and capo */
      var uniq = function (x, i, a) { return a.indexOf(x) === i; }, mt = [], h = '';
      if (!s.key) s.key = keyOf(s.chords); /* no key on the work or in the chart: the key the chords are in */
      var by = s.by.filter(uniq).concat(s.arr.filter(uniq).map(function (x) { return 'Arr. ' + x; })).join(' | ');
      if (s.time) mt.push('Time - ' + s.time);
      if (s.tempo) mt.push('Tempo - ' + s.tempo);
      if (s.key) mt.push('Key - ' + s.key + (s.orig && !sameKey(s.orig, s.key) ? ' (Originally ' + s.orig + ')' : ''));
      if (s.capo && !/^\s*0\s*$/.test(s.capo)) mt.push('Capo - ' + s.capo);
      s.sub.concat(s.artist.length ? [s.artist.filter(uniq).join(' | ')] : []).forEach(function (x) { if (s.by.indexOf(M.strip(x)) < 0) h += '<p class="sh-sub">' + M.html(x) + '</p>'; });
      return '<h1' + (edit && !s.plain && s.titleAt !== undefined ? ' data-l="' + s.titleAt + '"' : '') + sty(s.tcss) + '>' + (s.plain ? esc(s.title) : M.html(s.title) || 'Untitled') + '</h1>' + h + (by ? '<p class="sh-by">' + esc(by) + '</p>' : '') + (mt.length ? '<p class="sh-mt">' + esc(mt.join(' | ')) + '</p>' : '');
    }
    var firstC = 0, num = (first.ccli || C.ccli) ? 'CCLI Song # ' + (first.ccli || C.ccli) : ((first.iswc || C.iswc) ? 'ISWC ' + (first.iswc || C.iswc) : '');
    var foot = [];
    /* copyright lines: the chart's {copyright: year owner} tags, or with none the work's own (Written on year and publishers);
       each gets a © on the sheet unless it already starts with ©, (c) or Copyright. The publisher information in Settings
       prints only on a sheet with no copyright line. */
    var cps = copy.length ? copy : (C.copyright || []);
    cps.forEach(function (l) { foot.push(copy.length ? M.html(copyMark(l)) : esc(copyMark(l))); });
    if (!cps.length && C.publisher) C.publisher.split(/\r?\n/).forEach(function (l) { if (l.trim()) foot.push(esc(l.trim())); });
    if (num) foot.push(esc(num)); /* the CCLI song number (or with none the ISWC) under the copyright lines, once: the chart's, or else the work's */
    if (mode === 'bottom' && nd) { cur = null; open(''); add('<div class="sh-chd">' + figs + '</div>'); }
    var h = '<header class="sh-head"' + sty(first.align ? 'text-align:' + first.align : '') + '>' + (C.logo ? '<img class="sh-logo" src="' + esc(C.logo) + '" alt="">' : '') + heading(first) + (mode === 'top' && nd ? '<div class="sh-chd">' + figs + '</div>' : '') + '</header><div class="sh-cols">';
    secs.forEach(function (sc, i) {
      h += '<section class="sh-sec' + (sc.song ? ' sh-song' : '') + '"' + (sc.brk ? ' data-brk="' + sc.brk + '"' : '') + (anyCols ? ' data-cols="' + (sc.cols || 2) + '"' : '') + (!firstC && /^chorus/i.test(M.strip(sc.label)) && (firstC = i + 1) ? ' data-chorus="1"' : '') + '>' + (sc.label ? '<h4' + (sc.line < 0 ? '' : ' data-l="' + sc.line + '"' + (edit ? ' data-v="' + esc(sc.label) + '"' : '')) + sty(sc.css) + '>' + lines(sc.label, capitals) + '</h4>' : '') + (sc.song ? heading(sc.song) : '') + sc.lines.join('') + '</section>';
    });
    h += '</div>' + (side ? '<aside class="sh-rail' + (nd > 9 ? ' sh-rail2' : '') + '" aria-label="Chord diagrams">' + figs + '</aside>' : '') + '<footer class="sh-foot"' + sty(look.css('footer')) + '>' + foot.join('<br>') + '</footer>';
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
    var wide = secs.map(function (x) { return +x.getAttribute('data-cols') || 0; }), banded = wide.some(Boolean); /* the chart sets its own {columns} */
    if (banded) secs.forEach(function (x, i) { x.style.width = Math.floor((700 - (rail ? (rail.classList.contains('sh-rail2') ? 157 : 91) : 0) - 32 * (wide[i] - 1)) / wide[i]) + 'px'; });
    var hs = secs.map(function (x) { return x.offsetHeight + 21; });
    var head = sh.querySelector('.sh-head'), foot = sh.querySelector('.sh-foot');
    var fr = foot && foot.textContent.trim() ? foot.offsetHeight + 14 : 0, room = PAGE - fr; /* the footer keeps its own room on every page, however many lines it has */
    var avail1 = room - (head ? head.offsetHeight + 36 : 0) /* the heading and the blank row under it */, availN = room;
    var ch = -1; secs.forEach(function (x, i) { if (ch < 0 && x.getAttribute('data-chorus')) ch = i; });
    var total = hs.reduce(function (a, b) { return a + b; }, 0);
    function range(i, j) { var t = 0; for (var k = i; k < j; k++) t += hs[k]; return t; }
    function range0(i, j) { var r = []; for (var k = i; k < j; k++) r.push(k); return r; }
    if (banded) {
      var pages = planColumns(hs, wide, secs.map(function (x) { return x.getAttribute('data-brk') || ''; }), avail1, availN);
      secs.forEach(function (x) { x.style.width = ''; });
      wrap.parentNode.removeChild(wrap);
      makePages(sh, pages.map(function (pg, pi) {
        var g = document.createElement('div'), all = g;
        pg.forEach(function (b) {
          var d = document.createElement('div'); d.className = 'sh-cols'; d.style.gridTemplateColumns = 'repeat(' + b.cols.length + ',minmax(0,1fr))'; d.style.columnGap = '24pt';
          b.cols.forEach(function (ixs) { var c = document.createElement('div'); c.className = 'sh-col'; ixs.forEach(function (k) { c.appendChild(secs[k]); }); d.appendChild(c); });
          g.appendChild(d);
        });
        if (!pi && rail) {
          all = document.createElement('div'); all.style.cssText = 'display:grid;column-gap:22pt;grid-template-columns:minmax(0,1fr) ' + (rail.classList.contains('sh-rail2') ? 128 : 62) + 'px';
          all.appendChild(g); all.appendChild(rail);
        }
        return all;
      }), pages.map(function (pg) { return pg.tall; }), fr);
      if (hidden) sh.style.cssText = old;
      return;
    }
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
  /* Where the sections go when the chart sets {columns}: hs their heights, wide how many columns each is set in, brks its
     break. Sections with the same number stand together, under what is already on the page: as even as they can be when
     more follows them or they need it, in the first column when they fit there, and on to the next column and page when
     they are too long. Gives pages of { cols: [[section numbers] for each column] }. */
  function planColumns(hs, wide, brks, avail1, availN) {
    var pages = [], pg, y, i = 0;
    function page() { pg = []; pages.push(pg); y = 0; }
    function cap() { return pages.length === 1 ? avail1 : availN; }
    function even(from, to, n, most) { /* the fewest points tall that n columns can hold it in, or null */
      var best = null, lims = [], a, b, t;
      for (a = from; a < to; a++) for (t = 0, b = a; b < to; b++) { t += hs[b]; if (t <= most) lims.push(t); }
      lims.sort(function (p, q) { return p - q; });
      for (a = 0; a < lims.length && !best; a++) {
        var cols = [[]], used = 0;
        for (b = from; b < to; b++) { if (used + hs[b] > lims[a] && cols[cols.length - 1].length) { cols.push([]); used = 0; } used += hs[b]; if (used > lims[a]) cols.length = 99; cols[cols.length - 1] = cols[cols.length - 1] || []; cols[cols.length - 1].push(b); }
        if (cols.length <= n) best = { cols: cols, h: lims[a] };
      }
      return best;
    }
    function put(cols, n, h) { while (cols.length < n) cols.push([]); pg.push({ cols: cols }); y += h; }
    page();
    while (i < hs.length) {
      var n = wide[i], j = i, sum = 0, k;
      if (brks[i] === 'page' && pg.length) page();
      while (j < hs.length && wide[j] === n && (j === i || !brks[j])) sum += hs[j++];
      var plain = j >= hs.length || wide[j] !== n; /* no break inside these */
      if (pg.length && y + hs[i] > cap()) page();
      var room = cap() - y, one = plain && j >= hs.length && sum <= room, ev = plain && !one && even(i, j, n, room);
      if (one || ev) { put(one ? [hs.slice(i, j).map(function (x, q) { return i + q; })] : ev.cols, n, one ? sum : ev.h); i = j; continue; }
      while (j < hs.length && wide[j] === n) j++;
      var cols = [[]], used = 0, high = 0;
      for (k = i; k < j; k++) {
        var any = cols.length > 1 || cols[0].length, turn = brks[k] === 'page' && any, step = (brks[k] === 'col' && any) || (used + hs[k] > cap() - y && cols[cols.length - 1].length);
        if (turn || (step && cols.length === n)) { put(cols, n, high); page(); cols = [[]]; used = high = 0; }
        else if (step) { cols.push([]); used = 0; }
        cols[cols.length - 1].push(k); used += hs[k]; high = Math.max(high, used);
        if (used > cap() - y) pg.tall = 1; /* one section taller than a page: the page grows */
      }
      put(cols, n, high); i = j;
    }
    return pages;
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
    var done = function () { document.body.classList.remove('ct-printing'); window.removeEventListener('afterprint', done); if (window.SPSheetEdit && window.SPSheetEdit.again) window.SPSheetEdit.again(); };
    withPictures(function () {
      box.innerHTML = buildSheet(TR.n ? transText(ed.value, TR.n, TR.fl) : ed.value); /* as transposed on screen */
      layoutSheet(box);
    }, function () {
      document.body.classList.add('ct-printing');
      window.addEventListener('afterprint', done);
      window.print();
    });
  }
  /* draw, then draw again once the pictures it needs have loaded, since the pages are laid out around their sizes; then
     go on. A chart with no pictures is drawn once and goes on at once. */
  function withPictures(draw, then) {
    seenImgs = []; draw();
    var want = seenImgs.filter(function (u, i, a) { return a.indexOf(u) === i; }), left = want.length, over = false, go = function () { if (!over || !then) draw(); if (!over && then) then(); over = true; };
    if (!left) { if (then) then(); return; }
    want.forEach(function (u) {
      var im = new Image(), end = function (w, h) { SIZES[u] = { w: w, h: h }; if (!--left) go(); };
      im.onload = function () { end(im.naturalWidth || 300, im.naturalHeight || 150); }; im.onerror = function () { end(0, 0); }; im.src = u;
    });
    setTimeout(function () { if (!over) go(); }, 4000); /* a slow picture does not hold up printing */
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
    CH.follow(T.read(text)).forEach(function (e) {
      if (e.raw) { if (/^(tab|textblock)$/.test(e.raw)) out.push(e.text); return; }
      if (e.grid) { out.push(P.gridMap(e.text, e.move)); return; }
      if (e.tag) {
        var k = e.tag.name, a = e.tag.value, l = M.strip(T.label(a)).replace(/\n/g, ' ');
        if (k === 'title') out.push(M.strip(a));
        else if (k === 'new_song') { if (out.length) out.push(''); }
        else if (NOTE.test(k)) { if (a) out.push('[' + M.strip(noteText(e)) + ']'); }
        else if (k === 'chorus') out.push('[' + (l || 'Chorus') + ']');
        else if (k === 'start_of_grid') { if (P.gridHead(a).label) out.push('[' + M.strip(P.gridHead(a).label).replace(/\n/g, ' ') + ']'); }
        else if (/^start_of_(tab|textblock)$/.test(k)) { if (l) out.push('[' + l + ']'); }
        else if (/^start_of_/.test(k) && !CODE.test(k)) out.push('[' + (l || secName(k)) + ']');
        return;
      }
      var line = M.strip(e.text);
      var re = /\[([^\]]*)\]/g, last = 0, m, chords = '', words = '';
      while ((m = re.exec(line))) {
        words += line.slice(last, m.index); last = re.lastIndex;
        while (chords.length < words.length) chords += ' ';
        chords += e.move(m[1]).replace(/^\*/, '') + ' ';
      }
      words += line.slice(last);
      if (chords.trim()) out.push(chords.replace(/\s+$/, ''));
      out.push(words);
    });
    return out.join('\n');
  }
  /* guitar chord diagrams: assets/chord-shapes.js (the built-in shapes and the chart's own {define} lines) */
  function chordsOf(e) { /* one entry's chords, as they sound with any {transpose}: from words, chord grids and comments, not from tab */
    if (e.grid) return P.gridChords(e.text).map(e.move);
    var l = e.tag ? (NOTE.test(e.tag.name) ? e.tag.value : '') : (e.raw ? '' : e.text), list = [], re = /\[([^\]*][^\]]*)\]/g, m;
    while ((m = re.exec(l))) list.push(e.move(M.strip(m[1])));
    return list;
  }
  function chordsIn(text) { /* once each, in order; (Am) is Am */
    var seen = {}, list = [];
    CH.follow(T.read(text)).forEach(function (e) { list = list.concat(chordsOf(e)); });
    return list.map(function (c) { return c.replace(/^\((.+)\)$/, '$1'); }).filter(function (c) { return seen['=' + c] ? false : (seen['=' + c] = true); });
  }

  function update() {
    var t = ed.value;
    var cs = chordsIn(t), h = '', defs = CH.defsIn(t), dged = !!$('ct-dged');
    cs.forEach(function (c) {
      var f = CH.lookup(c, defs);
      if (dged) h += '<button type="button" class="ct-dg' + (f && f.own ? ' ct-dgown' : '') + '" data-dg="' + esc(c) + '" title="' + esc('Change the ' + c + ' diagram') + '">' + diagram(c, f ? f.f : [-1, -1, -1, -1, -1, -1], f ? f.base : 1, f) + '</button>';
      else if (f) h += '<figure>' + diagram(c, f.f, f.base, f) + '</figure>';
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

  /* the preview can be typed in too: assets/sheet-link.js takes what is typed there into the chart, and keeps one Undo for both */
  var both = sf && window.SPSheetLink ? window.SPSheetLink.host(sf, ed) : null;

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
  function setText(t) { ed.value = t; update(); if (both) both.note(); }
  function insert(s) {
    var a = ed.selectionStart, b = ed.selectionEnd;
    ed.value = ed.value.slice(0, a) + s + ed.value.slice(b);
    ed.selectionStart = ed.selectionEnd = a + s.length; ed.focus(); update(); if (both) both.note();
  }
  function download(name, text, type) {
    var b = new Blob([text], { type: type || 'text/plain' }), a = document.createElement('a');
    a.href = URL.createObjectURL(b); a.download = name; document.body.appendChild(a); a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  }
  function titleOf() { var m = ''; T.read(ed.value).forEach(function (e) { if (!m && e.tag && e.tag.name === 'title') m = M.strip(e.tag.value); }); return (m || 'song').replace(/[^\w\- ]+/g, '').trim() || 'song'; }

  /* Save .html: the sheet itself, laid out in pages as it prints */
  function pageOf(sheet) {
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>' + esc(titleOf()) + '</title><style>' + document.getElementById('ct-printcss').textContent
      + '@media screen{#ct-sheetbox{width:816px;max-width:none;margin:16px auto!important;overflow:visible!important}.ct-sheetview #ct-sheet{position:relative!important}}</style></head><body class="ct-sheetview ct-printing"><div id="ct-sheetbox"><div id="ct-sheet">' + sheet + '</div></div></body></html>';
  }
  function webPage(then) {
    var box = document.createElement('div'); box.id = 'ct-sheet'; document.body.appendChild(box);
    withPictures(function () { box.innerHTML = buildSheet(ed.value); layoutSheet(box); }, function () { var h = box.innerHTML; box.parentNode.removeChild(box); then(pageOf(h)); });
  }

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
    else if (a === 'savehtml') webPage(function (h) { download(titleOf() + '.html', h, 'text/html'); });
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
  ed.addEventListener('input', update);
  /* a file let go anywhere in the tool never takes the page, and the chart in it, away. The photo reader takes it, here or
     from the sheet preview, which is a page of its own inside the tool (assets/photochart.js). */
  ['dragover', 'drop'].forEach(function (n) {
    document.addEventListener(n, function (e) {
      var d = e.dataTransfer; if (!d || Array.prototype.indexOf.call(d.types || [], 'Files') < 0) return;
      e.preventDefault();
      var up = null; try { up = n === 'drop' && window.parent !== window && !document.getElementById('ct-drop') && window.parent.SPPhotoChart; } catch (x) {}
      if (up && up.drop) up.drop(d.files);
    });
  });

  var SAMPLE = '{title: Harbor Lights}\n{artist: Example}\n{key: G}\n\n{start_of_verse}\n[G]Walking down to the [D]water at night\n[Em]Every window [C]glowing gold\n{end_of_verse}\n\n{start_of_chorus}\n[C]Harbor lights, [G]take me home\n[D]Harbor lights, [G]I am not alone\n{end_of_chorus}\n';
  window.SPChordTool = { convert: convert, SAMPLE: SAMPLE, sheet: buildSheet, plain: toPlain, transpose: transText, columns: planColumns, page: pageOf }; /* for the photo reader (photochart.js) and the tests */
  var embedded = document.body.getAttribute('data-embed') === '1';
  var saved = '';
  if (!embedded) { try { saved = localStorage.getItem('songpress_chordtool') || ''; } catch (e) {} }
  ed.value = embedded ? '' : (saved || SAMPLE);
  update();
  if (both) both.reset();
  if (embedded) {
    /* inside the song editor: take the text it sends, give it back only on Use in song */
    window.addEventListener('message', function (e) {
      if (e.origin !== location.origin || !e.data || e.data.type !== 'ct-load') return;
      ed.value = String(e.data.text || ''); update(); if (both) both.reset(); ed.focus();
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
    var edit = null, hand = null; /* edit: { line } once the page around the sheet says it can be typed in (assets/sheet-link.js) */
    var paint = function (t) {
      var late = false; /* drawn again once its pictures have loaded: the cursor has to be put back */
      ed.value = t;
      withPictures(function () { sh.innerHTML = buildSheet(TR.n ? transText(ed.value, TR.n, TR.fl) : ed.value, edit); layoutSheet(sh); fit(); if (late && hand) hand.dress(); late = true; });
    };
    hand = window.SPSheetEdit && window.parent !== window && window.SPSheetEdit.page({ /* typing in the sheet: assets/sheet-edit.js */
      box: $('ct-sheetbox'), sheet: sh,
      paint: function (t, line) { edit = { line: line }; paint(t); },
      show: function (c, by, fl) { c = TR.n ? CH.move(c, TR.n, TR.fl) : c; return by ? CH.move(c, by, fl) : c; }, /* a chord of the code as the sheet has it: moved by the buttons above the sheet, then by the chart's own {transpose} */
      hide: function (c, by) { var n = TR.n + (by || 0); return n ? CH.move(c, -n, n > 0) : c; }
    });
    window.addEventListener('message', function (e) {
      if (e.origin !== location.origin || !e.data) return;
      if (typeof e.data.spTranspose === 'number') { TR.n = e.data.spTranspose; TR.fl = !!e.data.spFlats; if (!hand || !hand.again()) paint(ed.value); return; }
      if (hand && e.source === window.parent && hand(e.data)) return;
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
