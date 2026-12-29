/* SongPress: Photo to ChordPro. Two buttons in the ChordPro tool: choose photos or a document, or (on a phone) take a photo
   with the camera. On a computer there is a drop spot over the chart as well, and a file let go anywhere in the tool is read. Photos are shrunk to JPEGs here. PDF pages are drawn as pictures here with PDF.js (assets/vendor/pdfjs,
   loaded only when a PDF is chosen). A Pages file gives its own preview: the whole document when it carries a PDF preview,
   otherwise a picture of its first page. A Word file (.docx) gives its text. Then it all goes to the site
   (includes/class-photochart.php) and the ChordPro that comes back is put in the editor to be checked. Nothing is saved until
   you save the chart yourself. Needs window.SP_PHOTO. The pure parts are exported for node tests/photochart.js. */
(function (root) {
  'use strict';
  var MAX_SIDE = 2000, MAX_TEXT = 40000;

  /* The size to draw a w x h picture at so its long side is at most max. */
  function fitSize(w, h, max) {
    w = Math.max(1, Math.round(w)); h = Math.max(1, Math.round(h));
    var s = Math.min(1, max / Math.max(w, h));
    return { w: Math.max(1, Math.round(w * s)), h: Math.max(1, Math.round(h * s)) };
  }

  /* What a chosen file is: image, pdf, pages, docx, doc (old Word, not read) or '' (not something it reads). */
  function kind(f) {
    var n = String(f && f.name || '').toLowerCase(), t = String(f && f.type || '').toLowerCase();
    if (/\.pdf$/.test(n) || t === 'application/pdf') return 'pdf';
    if (/\.pages$/.test(n) || /iwork-pages/.test(t)) return 'pages';
    if (/\.docx$/.test(n) || t === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') return 'docx';
    if (/\.doc$/.test(n) || t === 'application/msword') return 'doc';
    if (/^image\//.test(t) || /\.(jpe?g|png|webp|gif|heic|heif|bmp)$/.test(n)) return 'image';
    return '';
  }

  /* Sort what was chosen: { files: [{file, kind}], word: file or null, skipped, doc, mixed }. */
  function pick(list) {
    var files = [], word = [], skipped = 0, doc = 0;
    Array.prototype.forEach.call(list || [], function (f) {
      var k = kind(f);
      if (k === 'docx') word.push(f);
      else if (k === 'doc') doc++;
      else if (k) files.push({ file: f, kind: k });
      else skipped++;
    });
    return { files: files, word: word.length === 1 && !files.length ? word[0] : null, skipped: skipped, doc: doc, mixed: word.length > 1 || (word.length > 0 && files.length > 0) };
  }

  /* True when the text came back as chords over words (no [ ] chords, but lines made only of chord names). */
  function needsConvert(text) {
    if (/\[[^\]]+\]/.test(text)) return false;
    return String(text).split('\n').some(function (l) {
      var t = l.trim().split(/\s+/).filter(Boolean);
      return t.length > 0 && t.every(function (w) { return /^[A-G][#b]?(m|maj|min|dim|aug|sus|add|M)?\d*(\([^)]*\))?(\/[A-G][#b]?)?$/.test(w); });
    });
  }

  /* True when the editor holds nothing worth asking about (empty, or the example chart). */
  function blankish(text, sample) {
    var t = String(text || '').trim();
    return t === '' || (!!sample && t === String(sample).trim());
  }

  /* The words of a Word document (word/document.xml) as plain lines, keeping the spaces and tabs that line chords up. */
  function docxText(xml) {
    var ent = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'" };
    var unesc = function (s) { return s.replace(/&(#x[0-9a-f]+|#\d+|amp|lt|gt|quot|apos);/gi, function (m, e) { return e[0] === '#' ? String.fromCodePoint(e[1] === 'x' || e[1] === 'X' ? parseInt(e.slice(2), 16) : parseInt(e.slice(1), 10)) : ent[e.toLowerCase()]; }); };
    var body = String(xml).replace(/<w:(?:del|instrText)\b[\s\S]*?<\/w:(?:del|instrText)>/g, ''); /* deleted tracked text and field codes are not words */
    var out = [];
    (body.match(/<w:p[\s>][\s\S]*?<\/w:p>|<w:p\/>/g) || []).forEach(function (p) {
      var line = '';
      p.replace(/<w:t(?:\s[^>]*)?>([\s\S]*?)<\/w:t>|<w:tab\/>|<w:br\/>|<w:cr\/>/g, function (m, t) {
        if (t !== undefined) line += unesc(t);
        else if (m === '<w:tab/>') line += '\t';
        else line += '\n';
        return m;
      });
      out.push(line.replace(/\s+$/, ''));
    });
    return out.join('\n').replace(/\n{3,}/g, '\n\n').trim();
  }

  /* Read one file out of a zip (a .docx or .pages file is a zip). buf: ArrayBuffer. Resolves a Uint8Array, or null. */
  function unzip(buf, want) {
    var d = new DataView(buf), u = new Uint8Array(buf), n = u.length, e = -1;
    for (var i = n - 22; i >= Math.max(0, n - 65557); i--) { if (d.getUint32(i, true) === 0x06054b50) { e = i; break; } }
    if (e < 0) return Promise.resolve(null);
    var count = d.getUint16(e + 10, true), p = d.getUint32(e + 16, true), dec = new TextDecoder();
    for (var k = 0; k < count && p + 46 <= n; k++) {
      if (d.getUint32(p, true) !== 0x02014b50) break;
      var method = d.getUint16(p + 10, true), csize = d.getUint32(p + 20, true), nl = d.getUint16(p + 28, true), xl = d.getUint16(p + 30, true), cl = d.getUint16(p + 32, true), off = d.getUint32(p + 42, true);
      var name = dec.decode(u.subarray(p + 46, p + 46 + nl));
      p += 46 + nl + xl + cl;
      if (name !== want) continue;
      if (off + 30 > n) return Promise.resolve(null);
      var start = off + 30 + d.getUint16(off + 26, true) + d.getUint16(off + 28, true), data = u.subarray(start, Math.min(n, start + csize));
      if (method === 0) return Promise.resolve(data.slice());
      if (method !== 8 || typeof DecompressionStream === 'undefined') return Promise.resolve(null);
      var s = new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw'));
      return new Response(s).arrayBuffer().then(function (b) { return new Uint8Array(b); }, function () { return null; });
    }
    return Promise.resolve(null);
  }

  var core = { fitSize: fitSize, kind: kind, pick: pick, needsConvert: needsConvert, blankish: blankish, docxText: docxText, unzip: unzip, MAX_SIDE: MAX_SIDE, MAX_TEXT: MAX_TEXT };
  if (typeof module !== 'undefined' && module.exports) { module.exports = core; return; }
  root.SPPhotoChart = core;

  var C = root.SP_PHOTO, doc = root.document;
  var ed = doc.getElementById('ct-text'), msg = doc.getElementById('ct-photomsg');
  var ins = [doc.getElementById('ct-photo'), doc.getElementById('ct-camera')].filter(Boolean);
  if (!C || !ed || !ins.length) return;
  var COUNT = C.count || 3, reading = false, spot = doc.getElementById('ct-drop');

  function say(t, bad) { if (msg) { msg.textContent = t; msg.classList.toggle('ct-bad', !!bad); } }
  function busy(on) { reading = on; if (spot) spot.classList.toggle('ct-busy', on); ins.forEach(function (i) { i.disabled = on; var l = i.closest('label'); if (l) l.classList.toggle('ct-busy', on); }); }
  function fail(code) { throw new Error(code); }
  function bytes(file) { return file.arrayBuffer ? file.arrayBuffer() : new Response(file).arrayBuffer(); }

  /* Draw a picture smaller, as a JPEG. The browser turns it the right way up from its camera data. */
  function shrink(file) {
    return new Promise(function (ok, no) {
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () {
        var s = fitSize(img.naturalWidth, img.naturalHeight, MAX_SIDE), c = doc.createElement('canvas');
        c.width = s.w; c.height = s.h;
        var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, s.w, s.h); g.drawImage(img, 0, 0, s.w, s.h);
        URL.revokeObjectURL(url);
        c.toBlob(function (b) { b ? ok(b) : no(new Error('shrink')); }, 'image/jpeg', 0.85);
      };
      img.onerror = function () { URL.revokeObjectURL(url); no(new Error('decode')); };
      img.src = url;
    });
  }

  /* PDF pages as JPEGs, at most left of them. Resolves { blobs, pages } (pages: how many the PDF has). */
  var pdfjs = null;
  function pdfPages(data, left) {
    if (!C.pdfjs) return Promise.reject(new Error('nopdf'));
    pdfjs = pdfjs || import(C.pdfjs + 'pdf.min.js').then(function (m) { m.GlobalWorkerOptions.workerSrc = C.pdfjs + 'pdf.worker.min.js'; return m; });
    return pdfjs.then(function (lib) {
      return lib.getDocument({ data: new Uint8Array(data), standardFontDataUrl: C.pdfjs + 'standard_fonts/', isEvalSupported: false }).promise;
    }).then(function (pdf) {
      var blobs = [], take = Math.min(pdf.numPages, left);
      var one = function (i) {
        if (i > take) return Promise.resolve({ blobs: blobs, pages: pdf.numPages });
        return pdf.getPage(i).then(function (pg) {
          var v1 = pg.getViewport({ scale: 1 }), s = fitSize(v1.width, v1.height, MAX_SIDE), vp = pg.getViewport({ scale: s.w / v1.width });
          var c = doc.createElement('canvas'); c.width = Math.round(vp.width); c.height = Math.round(vp.height);
          var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
          return pg.render({ canvasContext: g, canvas: c, viewport: vp }).promise.then(function () {
            return new Promise(function (ok) { c.toBlob(ok, 'image/jpeg', 0.85); });
          });
        }).then(function (b) { if (b) blobs.push(b); return one(i + 1); });
      };
      return one(1);
    }, function () { fail('pdf'); });
  }

  /* Turn what was chosen into at most COUNT JPEGs, in order. Resolves { blobs, notes } (notes: things to tell). */
  function pictures(items) {
    var blobs = [], notes = [];
    var next = function (i) {
      if (i >= items.length) return Promise.resolve({ blobs: blobs, notes: notes });
      var left = COUNT - blobs.length, it = items[i];
      if (left <= 0) { notes.push('Only the first ' + COUNT + ' pages were read.'); return Promise.resolve({ blobs: blobs, notes: notes }); }
      var step;
      if (it.kind === 'image') step = shrink(it.file).then(function (b) { blobs.push(b); });
      else if (it.kind === 'pdf') step = bytes(it.file).then(function (d) { return pdfPages(d, left); }).then(function (r) {
        blobs.push.apply(blobs, r.blobs);
        if (r.pages > r.blobs.length) notes.push('The PDF has ' + r.pages + ' pages, and the first ' + r.blobs.length + ' were read.');
      });
      else step = bytes(it.file).catch(function () { fail('pages'); }).then(function (d) { /* (an old Pages file can be a folder, which cannot be read) Pages: its PDF preview (the whole document) when it has one, else its first-page picture */
        return unzip(d, 'QuickLook/Preview.pdf').then(function (pdf) {
          if (pdf) return pdfPages(pdf.buffer, left).then(function (r) { blobs.push.apply(blobs, r.blobs); if (r.pages > r.blobs.length) notes.push('The Pages file has ' + r.pages + ' pages, and the first ' + r.blobs.length + ' were read.'); });
          return unzip(d, 'preview.jpg').then(function (j) { return j || unzip(d, 'QuickLook/Thumbnail.jpg'); }).then(function (j) {
            if (!j) fail('pages');
            notes.push('Only the first page of a Pages file can be read here. For every page, export it as a PDF in Pages (File > Export To > PDF).');
            return shrink(new Blob([j], { type: 'image/jpeg' })).then(function (b) { blobs.push(b); });
          });
        });
      });
      return step.then(function () { return next(i + 1); });
    };
    return next(0);
  }

  function put(text, notes) {
    var tool = root.SPChordTool;
    if (needsConvert(text) && tool && tool.convert) text = tool.convert(text);
    if (!blankish(ed.value, tool && tool.SAMPLE) && !root.confirm('Replace the chart in the editor with the one that was just read?')) {
      say('Kept your chart. The ' + (notes.word ? 'document' : 'photo') + ' was read but not used.');
      return;
    }
    ed.value = text.replace(/\s*$/, '\n');
    ed.dispatchEvent(new Event('input', { bubbles: true }));
    ed.scrollTop = 0;
    say(['Done. Check the chords and words against the ' + (notes.word ? 'document' : 'original') + ' before you save.'].concat(notes.list).join(' '));
  }

  function form() { var f = new FormData(); f.append('action', 'songpress_photo_chart'); f.append('n', C.nonce); return f; }
  function post(f, notes) {
    return fetch(C.ajax, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) {
      return r.json().catch(function () { throw new Error('http' + r.status); });
    }).then(function (j) {
      if (j === -1 || j === 0) { say('Your login may have run out. Reload the page and try again.', true); return; }
      if (!j || !j.success) { say((j && j.data && j.data.msg) || 'That could not be read.', true); return; }
      put(String(j.data.chordpro || ''), notes);
    });
  }

  function send(list) {
    var p = pick(list), notes = { list: [], word: !!p.word };
    if (p.mixed) { say('Choose one Word file on its own, or photos and PDFs together.', true); return; }
    if (!p.files.length && !p.word) { say(p.doc ? 'Old Word files (.doc) cannot be read. Save it as .docx or PDF in Word and try again.' : 'Choose a photo, a PDF, a Pages file or a Word (.docx) file.', true); return; }
    if (!C.hasKey) { say('No Groq key is set yet. A manager can add it in SongPress Settings (the same key the Transcriber uses).', true); return; }
    busy(true);
    var work;
    if (p.word) {
      say('Reading the Word file… this can take up to a minute.');
      work = bytes(p.word).then(function (d) { return unzip(d, 'word/document.xml'); }).then(function (x) {
        if (!x) fail('docx');
        var t = docxText(new TextDecoder().decode(x));
        if (!t) fail('empty');
        if (t.length > MAX_TEXT) { t = t.slice(0, MAX_TEXT); notes.list.push('The document is long, so only its start was read.'); }
        var f = form(); f.append('text', t);
        return post(f, notes);
      });
    } else {
      var many = p.files.length > 1 || p.files[0].kind !== 'image';
      say((many ? 'Reading the pages…' : 'Reading the photo…') + ' this can take up to a minute.');
      work = pictures(p.files).then(function (r) {
        notes.list = r.notes;
        if (!r.blobs.length) fail('empty');
        if (r.blobs.some(function (b) { return b.size > (C.max || 4000000); })) fail('big');
        var f = form();
        r.blobs.forEach(function (b, i) { f.append('photo[]', b, 'page' + (i + 1) + '.jpg'); });
        return post(f, notes);
      });
    }
    work.catch(function (e) {
      var m = String(e && e.message);
      say(m === 'decode' ? 'This browser cannot open that picture. Try a JPEG or PNG, or take the photo with the camera button.'
        : m === 'big' ? 'That photo is too large. Try a smaller one.'
        : m === 'pdf' || m === 'nopdf' ? 'That PDF could not be opened. It may be damaged or locked with a password.'
        : m === 'pages' ? 'That Pages file has no preview to read. In Pages, export it as a PDF (File > Export To > PDF) and choose the PDF.'
        : m === 'docx' ? 'That Word file could not be opened. Save it again as .docx or PDF and try again.'
        : m === 'empty' ? 'There was nothing to read in that file.'
        : /^http(403|0)/.test(m) ? 'Your login may have run out. Reload the page and try again.'
        : 'That could not be sent. Check your connection and try again.', true);
    }).then(function () { busy(false); });
  }

  ins.forEach(function (i) {
    i.addEventListener('change', function () { var l = this.files; if (l && l.length) send(l); this.value = ''; });
  });

  /* Dropped files. chordtool.js keeps the page open whatever is dropped and wherever; the sheet preview, a page of its
     own, hands its files here too. */
  if (spot) {
    var over = 0, lit = function (n) { over = Math.max(0, n); spot.classList.toggle('over', over > 0); };
    var has = function (e) { return !!e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') > -1; };
    core.drop = function (list) {
      lit(0);
      if (!list || !list.length) return;
      if (reading) { say('Still reading the last one. Drop this when it is done.'); return; }
      send(list);
    };
    doc.addEventListener('dragenter', function (e) { if (has(e)) lit(over + 1); });
    doc.addEventListener('dragleave', function (e) { if (has(e)) lit(over - 1); });
    doc.addEventListener('dragover', function (e) { if (has(e)) { e.preventDefault(); e.dataTransfer.dropEffect = reading ? 'none' : 'copy'; } });
    doc.addEventListener('drop', function (e) { if (has(e)) { e.preventDefault(); core.drop(e.dataTransfer.files); } });
  }
})(typeof window !== 'undefined' ? window : this);
