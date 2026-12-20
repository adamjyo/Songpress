/* SongPress: Photo to ChordPro. Two buttons in the ChordPro tool: choose photos, or (on a phone) take one with the camera.
   The photo is shrunk to a JPEG here, sent to the site (includes/class-photochart.php), and the ChordPro that comes back is
   put in the editor to be checked. Nothing is saved until you save the chart yourself. Needs window.SP_PHOTO.
   The pure parts are exported for node tests/photochart.js. */
(function (root) {
  'use strict';
  var MAX_SIDE = 2000;

  /* The size to draw a w x h picture at so its long side is at most max. */
  function fitSize(w, h, max) {
    w = Math.max(1, Math.round(w)); h = Math.max(1, Math.round(h));
    var s = Math.min(1, max / Math.max(w, h));
    return { w: Math.max(1, Math.round(w * s)), h: Math.max(1, Math.round(h * s)) };
  }

  /* The photos to send: pictures only, at most count. Returns { files, skipped, extra }. */
  function pick(list, count) {
    var files = [], skipped = 0, extra = 0;
    Array.prototype.forEach.call(list || [], function (f) {
      var ok = /^image\//.test(f.type || '') || /\.(jpe?g|png|webp|gif|heic|heif|bmp)$/i.test(f.name || '');
      if (!ok) { skipped++; return; }
      if (files.length >= count) { extra++; return; }
      files.push(f);
    });
    return { files: files, skipped: skipped, extra: extra };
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

  var core = { fitSize: fitSize, pick: pick, needsConvert: needsConvert, blankish: blankish, MAX_SIDE: MAX_SIDE };
  if (typeof module !== 'undefined' && module.exports) { module.exports = core; return; }
  root.SPPhotoChart = core;

  var C = root.SP_PHOTO, doc = root.document;
  var ed = doc.getElementById('ct-text'), msg = doc.getElementById('ct-photomsg');
  var ins = [doc.getElementById('ct-photo'), doc.getElementById('ct-camera')].filter(Boolean);
  if (!C || !ed || !ins.length) return;

  function say(t, bad) { if (msg) { msg.textContent = t; msg.classList.toggle('ct-bad', !!bad); } }
  function busy(on) { ins.forEach(function (i) { i.disabled = on; var l = i.closest('label'); if (l) l.classList.toggle('ct-busy', on); }); }

  /* Draw the picture smaller, as a JPEG. The browser turns it the right way up from its camera data. */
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

  function put(text) {
    var tool = root.SPChordTool;
    if (needsConvert(text) && tool && tool.convert) text = tool.convert(text);
    if (!blankish(ed.value, tool && tool.SAMPLE) && !root.confirm('Replace the chart in the editor with the one from the photo?')) {
      say('Kept your chart. The photo was read but not used.');
      return;
    }
    ed.value = text.replace(/\s*$/, '\n');
    ed.dispatchEvent(new Event('input', { bubbles: true }));
    ed.scrollTop = 0;
    say('Done. Check the chords and words against the photo before you save.');
  }

  function send(list) {
    var p = pick(list, C.count || 3);
    if (!p.files.length) { say('Choose a photo (JPEG, PNG or WebP).', true); return; }
    if (!C.hasKey) { say('No Groq key is set yet. A manager can add it in SongPress Settings (the same key the Transcriber uses).', true); return; }
    busy(true);
    say(p.files.length > 1 ? 'Reading ' + p.files.length + ' photos… this can take up to a minute.' : 'Reading the photo… this can take up to a minute.');
    Promise.all(p.files.map(shrink)).then(function (blobs) {
      var big = blobs.some(function (b) { return b.size > (C.max || 4000000); });
      if (big) throw new Error('big');
      var f = new FormData();
      f.append('action', 'songpress_photo_chart'); f.append('n', C.nonce);
      blobs.forEach(function (b, i) { f.append('photo[]', b, 'page' + (i + 1) + '.jpg'); });
      return fetch(C.ajax, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) {
        return r.json().catch(function () { throw new Error('http' + r.status); });
      });
    }).then(function (j) {
      if (j === -1 || j === 0) { say('Your login may have run out. Reload the page and try again.', true); return; }
      if (!j || !j.success) { say((j && j.data && j.data.msg) || 'The photo could not be read.', true); return; }
      put(String(j.data.chordpro || ''));
      if (p.extra) say(msg.textContent + ' Only the first ' + (C.count || 3) + ' photos were read.');
    }).catch(function (e) {
      var m = String(e && e.message);
      say(m === 'decode' ? 'This browser cannot open that picture. Try a JPEG or PNG, or take the photo with the camera button.'
        : m === 'big' ? 'That photo is too large. Try a smaller one.'
        : /^http(403|0)/.test(m) ? 'Your login may have run out. Reload the page and try again.'
        : 'The photo could not be sent. Check your connection and try again.', true);
    }).then(function () { busy(false); });
  }

  ins.forEach(function (i) {
    i.addEventListener('change', function () { var l = this.files; if (l && l.length) send(l); this.value = ''; });
  });
})(typeof window !== 'undefined' ? window : this);
