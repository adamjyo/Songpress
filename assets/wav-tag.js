/* A WAV with a version's details and cover in it, made without holding the whole file: SPWav.look() reads what a WAV is, SPWav.tag()
   answers with the pieces the new file is made of, some of them just "this stretch of the old one". The sound is never changed.
   A source is {size, read(from, count)}: a File (SPWav.file), or a WAV in the Songwriting Archive (release-kit.js).
   Used by the works editor (Release, Update) and the release kit. */
(function (root, make) { if (typeof module === 'object' && module.exports) module.exports = make(); else root.SPWav = make(); })(typeof self === 'undefined' ? this : self, function () {
  'use strict';
  var BAD = 'That WAV could not be read (it is not a RIFF WAVE file).';
  function name(u, p) { return String.fromCharCode(u[p], u[p + 1], u[p + 2], u[p + 3]); }
  function u32(u, p) { return (u[p] | u[p + 1] << 8 | u[p + 2] << 16) + u[p + 3] * 16777216; }
  function u16(u, p) { return u[p] | u[p + 1] << 8; }

  function chunk(id, bytes) {
    var b = new Uint8Array(8 + bytes.length + (bytes.length & 1)), v = new DataView(b.buffer);
    for (var i = 0; i < 4; i++) b[i] = id.charCodeAt(i);
    v.setUint32(4, bytes.length, true);
    b.set(bytes, 8);
    return b;
  }
  /* {INAM: 'Rest Awhile', ...} as a LIST INFO chunk */
  function info(o) {
    var enc = new TextEncoder(), parts = [], n = 4;
    Object.keys(o).forEach(function (k) { var c = chunk(k, enc.encode(o[k] + '\u0000')); parts.push(c); n += c.length; });
    var b = new Uint8Array(n), p = 4;
    b.set([73, 78, 70, 79], 0);
    parts.forEach(function (c) { b.set(c, p); p += c.length; });
    return chunk('LIST', b);
  }

  /* What the file holds: seconds, rate, bits, channels, and its chunks {id, at, size, end, info}. Rejects when it is no WAV. */
  function look(src) {
    var out = { size: src.size, chunks: [], rate: 0, bits: 0, channels: 0, seconds: 0 }, per = 0;
    return src.read(0, 12).then(function (h) {
      if (h.length < 12 || name(h, 0) !== 'RIFF' || name(h, 8) !== 'WAVE') throw new Error(BAD);
      function next(p) {
        if (p + 8 > src.size) return out;
        return src.read(p, 32).then(function (b) {
          if (b.length < 8) return out;
          var size = u32(b, 4), c = { id: name(b, 0), at: p, size: Math.min(size, src.size - p - 8), cut: size > src.size - p - 8 };
          c.end = Math.min(src.size, p + 8 + c.size + (c.size & 1));
          c.info = c.id === 'LIST' && b.length >= 12 && name(b, 8) === 'INFO';
          if (c.id === 'fmt ' && b.length >= 24) { out.channels = u16(b, 10); out.rate = u32(b, 12); per = u32(b, 16); out.bits = u16(b, 22); }
          if (c.id === 'data' && per) out.seconds = c.size / per;
          out.chunks.push(c);
          return next(c.end);
        });
      }
      return next(12);
    }).then(function (r) { if (!r.chunks.some(function (c) { return c.id === 'data'; })) throw new Error(BAD); return r; });
  }

  /* The pieces of the same WAV with these details in place of the ones it had: byte arrays and {from, count} of the old file.
     add is what the site answers with (songpress_wav_tag): info, and tag, an ID3 tag in base64 with the cover in it. */
  function tag(src, add) {
    return look(src).then(function (w) {
      var out = [], total = 4;
      function put(b) { out.push(b); total += b.length; }
      function keep(from, count) {
        var last = out[out.length - 1];
        if (last && last.count && last.from + last.count === from) last.count += count; else out.push({ from: from, count: count });
        total += count;
      }
      w.chunks.forEach(function (c) {
        if (/^id3 $/i.test(c.id) || c.info) return; // the details it had
        if (c.cut) { // it says it is longer than the file is, as when a recording was cut off: say its real length, or the new details would count as sound
          var h = new Uint8Array(8);
          for (var i = 0; i < 4; i++) h[i] = c.id.charCodeAt(i);
          new DataView(h.buffer).setUint32(4, c.size, true);
          put(h);
          if (c.size) keep(c.at + 8, c.size);
        } else keep(c.at, 8 + c.size);
        if (c.size & 1) put(new Uint8Array(1));
      });
      var raw = atob(add.tag), t = new Uint8Array(raw.length);
      for (var i = 0; i < raw.length; i++) t[i] = raw.charCodeAt(i);
      put(info(add.info)); put(chunk('id3 ', t));
      if (total > 4294967295) throw new Error('That WAV is too large.');
      var head = new Uint8Array(12);
      head.set([82, 73, 70, 70], 0); new DataView(head.buffer).setUint32(4, total, true); head.set([87, 65, 86, 69], 8);
      out.unshift(head);
      return out;
    });
  }

  /* A file you dropped or chose. */
  function file(f) {
    return { size: f.size, read: function (from, count) { return f.slice(from, from + count).arrayBuffer().then(function (b) { return new Uint8Array(b); }); } };
  }
  /* The pieces as one file again, still without reading the old one into memory. */
  function blob(f, pieces) { return new Blob(pieces.map(function (p) { return p.count ? f.slice(p.from, p.from + p.count) : p; }), { type: 'audio/wav' }); }

  return { look: look, tag: tag, file: file, blob: blob };
});
