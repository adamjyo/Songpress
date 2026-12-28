/* The release kit's page (includes/class-release-kit.php): the cover at 3000 x 3000, the version's WAV with its details in it, and the
   answers as a text file, saved into the version's folder in the Songwriting Archive by the Mac app (apps/native, SongArchive.swift).
   What is in the archive is only read. A song's folder is known by its number, and so is the version's folder in it. A WAV in that
   folder, or named with this version's number ("0348-07 ..."), is offered; otherwise the person picks. Stems are left out.
   Nothing here goes near DistroKid's site. */
(function (root, make) {
  var K = make(root, root.SPWav || (typeof require === 'function' ? require('./wav-tag.js') : null));
  if (typeof module === 'object' && module.exports) module.exports = K; else { root.SPKit = K; K.boot(); }
})(typeof self === 'undefined' ? this : self, function (root, W) {
  'use strict';
  var PIECE = 4194304, MOST = 1e9; // DistroKid takes files up to 1 GB
  var STEMS = /(^|\s)stems?$/i; // a folder of stems: "1578-00 One Third stems"

  /* ---- which folder, which WAV ---- */

  function base(p) { return p.slice(p.lastIndexOf('/') + 1); }
  function up(p) { return p.slice(0, Math.max(0, p.lastIndexOf('/'))); }
  /* The version a name says it is: "2546-01 Rest Awhile.wav" is 1. Nothing for "2546 Rest Awhile.wav" or "2331-Long-Ride". */
  function said(name, number) { var m = new RegExp('^0*' + number + '-0*(\\d{1,2})(?!\\d)').exec(name); return m ? +m[1] : null; }

  /* The song's own folder among those found by its number: the one with the settled name, else the one nearest the top. A folder of one version is not it. */
  function songFolder(found, c) {
    var all = found.map(function (f) { return f.path; }).filter(function (p) { return said(base(p), c.number) === null; });
    var same = all.filter(function (p) { return base(p) === c.folder; });
    return (same.length ? same : all).sort(function (a, b) { return a.split('/').length - b.split('/').length; })[0] || c.folder;
  }

  /* The version's folder in the song's: known by its number too, since a name can have a word more ("0348-07 Copper Sky Demo") or an older title. */
  function versionFolder(files, song, c) {
    var all = files.filter(function (p) { return p.indexOf(song + '/') === 0; }).map(function (p) { return p.slice(song.length + 1).split('/'); }).filter(function (p) { return p.length > 1; }).map(function (p) { return p[0]; })
      .filter(function (n) { return said(n, c.number) === c.version && !STEMS.test(n); }).sort();
    return song + '/' + (all.length && all.indexOf(c.base) < 0 ? all[0] : c.base);
  }
  function stem(p) { return up(p).split('/').slice(1).some(function (n) { return STEMS.test(n); }); }
  /* The version a WAV is of, by its own name or else its folder's. Nothing when neither says, or when they differ. */
  function versionOf(p, number) { var n = said(base(p), number), d = said(base(up(p)), number); return n === null ? d : d === null || d === n ? n : null; }

  /* The WAV to offer: {path, why}, or null when only the person can say. wavs: {path, seconds}; c: number, version, length (of the MP3),
     target (its settled name in the version's folder) and last (the one picked before). */
  function best(wavs, c) {
    function has(p) { return p && wavs.some(function (w) { return w.path === p; }); }
    if (has(c.last)) return { path: c.last, why: 'last' };
    var named = wavs.filter(function (w) { return versionOf(w.path, c.number) === c.version; }), exact = named.filter(function (w) { return w.path === c.target; });
    if (exact.length) named = exact;
    return named.length === 1 && !(c.length && Math.abs(named[0].seconds - c.length) > 3) ? { path: named[0].path, why: 'name' } : null;
  }

  /* The likeliest first: named for this version, as long as its MP3, then by name. Ones named for another version go last. */
  function inOrder(wavs, c) {
    function rank(w) { var n = versionOf(w.path, c.number); return (n === c.version ? 0 : n === null ? 2 : 4) + (c.length && Math.abs(w.seconds - c.length) <= 1 ? 0 : 1); }
    return wavs.slice().sort(function (a, b) { return rank(a) - rank(b) || (a.path < b.path ? -1 : 1); });
  }

  /* What a cover of this size can do: {ok, note} */
  function coverFit(w, h, full) {
    if (!w || !h) return { ok: false, note: 'The cover could not be opened.' };
    if (Math.abs(w - h) > Math.max(w, h) * 0.01) return { ok: false, note: 'The cover is not square (' + w + ' x ' + h + ').' };
    if (Math.min(w, h) < 1000) return { ok: false, note: 'The cover is too small (' + w + ' x ' + h + '). DistroKid needs at least 1000 x 1000.' };
    if (Math.min(w, h) < full) return { ok: true, note: 'Enlarged from ' + w + ' x ' + h + ', so it may look a little soft.' };
    return { ok: true, note: '' };
  }

  function newEnough(v) { var p = String(v || '').split('.').map(Number); return p[0] > 0 || p[1] >= 10; } // 0.10.0 is the first that knows the archive
  function time(s) { s = Math.round(s); return Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); }

  /* ---- bytes ---- */

  function b64(u) { var s = '', i = 0; for (; i < u.length; i += 32768) s += String.fromCharCode.apply(null, u.subarray(i, i + 32768)); return btoa(s); }
  function bytes(t) { var r = atob(t), u = new Uint8Array(r.length); for (var i = 0; i < r.length; i++) u[i] = r.charCodeAt(i); return u; }
  /* calls f(from, count) for each piece of a stretch, one after the other */
  function each(from, count, f) { return count <= 0 ? Promise.resolve() : f(from, Math.min(count, PIECE)).then(function () { return each(from + PIECE, count - PIECE, f); }); }

  /* The archive, through the Mac app. */
  function archive(call) {
    function ask(op, more) { var a = { op: op }; Object.keys(more || {}).forEach(function (k) { a[k] = more[k]; }); return call('archive', a); }
    return {
      ask: ask,
      source: function (w) { return { size: w.size, read: function (from, count) { return ask('read', { path: w.path, from: from, count: count }).then(bytes); } }; },
      /* Saves the files into a folder. files: {name, blob} or {name, path, pieces} for a WAV that is in the archive. Answers with the name each got. */
      save: function (into, files, say) {
        return ask('begin', { into: into }).then(function (id) {
          function put(name, u) { return each(0, u.length, function (from, n) { return ask('put', { id: id, name: name, data: b64(u.subarray(from, from + n)) }); }); }
          return files.reduce(function (p, f) {
            return p.then(function () {
              say('Saving ' + f.name + '…');
              if (f.blob) return each(0, f.blob.size, function (from, n) { return W.file(f.blob).read(from, n).then(function (u) { return put(f.name, u); }); });
              return f.pieces.reduce(function (q, x) {
                return q.then(function () { return x.count ? ask('copy', { id: id, name: f.name, path: f.path, from: x.from, count: x.count }) : put(f.name, x); });
              }, Promise.resolve());
            });
          }, Promise.resolve()).then(function () { return ask('end', { id: id }); }).catch(function (e) {
            return ask('cancel', { id: id }).catch(function () {}).then(function () { throw e; });
          });
        }).then(function (r) { return r.names; });
      }
    };
  }

  /* ---- the page ---- */

  function boot() {
    var d = root.document, cfg = d && d.getElementById('kit-cfg');
    if (cfg) page(d, JSON.parse(cfg.textContent));
  }

  function page(d, C) {
    var $ = function (id) { return d.getElementById(id); }, N = root.SongPressNative, app = !!(N && N.app && N.call);
    var A = app && newEnough(N.version) ? archive(N.call.bind(N)) : null;
    var S = { place: null, found: [], wavs: [], pick: null, mine: null, cover: null, length: C.length || 0, busy: false, dir: '', names: {} };
    var KEY = 'sp-kit-wav-' + C.id, turn = 0;

    function el(tag, text, cls) { var e = d.createElement(tag); if (text) e.textContent = text; if (cls) e.className = cls; return e; }
    function btn(text, f, cls) { var b = el('button', text, cls || 'spe-btn'); b.type = 'button'; b.addEventListener('click', f); return b; }
    function fill(box, list) { box.textContent = ''; list.forEach(function (x) { if (x) box.appendChild(x); }); }
    function msg(t, bad) { $('kit-msg').textContent = t || ''; $('kit-msg').className = 'spe-help' + (bad ? ' bad' : ''); }
    function here(u) { return u.replace(/^https?:\/\/(?:www\.)?([^/]+)/i, function (m, h) { return h.toLowerCase() === root.location.host.replace(/^www\./i, '').toLowerCase() ? root.location.origin : m; }); }

    /* the list of what is missing, at the top */
    function need(k, text, href, word) {
      var ul = d.querySelector('.kit-need'), li = ul.querySelector('[data-need="' + k + '"]');
      if (!text) { if (li) li.parentNode.removeChild(li); return; }
      if (!li) { li = el('li'); li.setAttribute('data-need', k); ul.appendChild(li); }
      fill(li, [d.createTextNode(text + ' ')]);
      if (href) { var a = el('a', word); a.href = href; li.appendChild(a); }
    }
    function check() {
      need('wav', S.pick || S.mine ? '' : S.wavs.length ? 'Pick the WAV of this version below.' : 'There is no WAV yet.', S.pick || S.mine ? '' : '#kit-wav', S.wavs.length ? 'Pick it' : 'Add it');
      $('kit-ok').hidden = !!d.querySelector('.kit-need li') || !S.cover;
      var ready = !!(S.cover && S.cover.blob && (S.pick || S.mine));
      $('kit-save').hidden = !A || !S.place || !S.place.there;
      $('kit-save').disabled = !ready || S.busy;
      $('kit-show').hidden = !A || !S.names.wav || !S.names.cover;
    }
    function row(key, name) { var r = d.querySelector('.kit-row[data-key="' + key + '"] .kit-v b'); if (r && name) r.textContent = name; }

    /* ---- the cover ---- */
    function cover() {
      var box = $('kit-cover');
      if (!C.cover) { box.hidden = true; S.cover = {}; check(); return Promise.resolve(); }
      return new Promise(function (ok) {
        var im = new root.Image(), src = here(C.cover);
        if (/^https?:/.test(src) && src.indexOf(root.location.origin + '/') !== 0) im.crossOrigin = 'anonymous';
        im.onload = function () { ok(im); };
        im.onerror = function () { ok(null); };
        im.src = src;
      }).then(function (im) {
        var fit = coverFit(im && im.naturalWidth, im && im.naturalHeight, C.full);
        if (!fit.ok) return fit;
        var cv = d.createElement('canvas'), n = Math.min(im.naturalWidth, im.naturalHeight), x;
        cv.width = cv.height = C.full;
        x = cv.getContext('2d');
        x.imageSmoothingQuality = 'high';
        x.fillStyle = '#fff';
        x.fillRect(0, 0, C.full, C.full);
        x.drawImage(im, (im.naturalWidth - n) / 2, (im.naturalHeight - n) / 2, n, n, 0, 0, C.full, C.full);
        return new Promise(function (ok) { cv.toBlob(function (b) { fit.blob = b; ok(b ? fit : { ok: false, note: 'The cover could not be saved.' }); }, 'image/jpeg', 0.92); });
      }).catch(function () { return { ok: false, note: 'The cover is kept on another site, so it can\'t be saved from here.' }; }).then(function (fit) {
        S.cover = fit;
        var t = el('span', '', 'kit-what'), im = el('img');
        im.src = here(C.cover); im.alt = '';
        t.appendChild(el('b', fit.ok ? C.names.cover : 'Cover'));
        t.appendChild(el('small', fit.ok ? C.full + ' x ' + C.full + (fit.note ? '. ' + fit.note : '') : fit.note));
        fill(box, [im, t, A || !fit.ok ? null : btn('Download', function () { down(fit.blob, C.names.cover); })]);
        need('cover', fit.ok ? '' : fit.note, C.art, 'Open the art tool');
        check();
      });
    }

    /* ---- the archive ---- */
    function where() {
      var box = $('kit-archive');
      if (!A) {
        if (app) fill(box, [el('span', 'To save straight into your Songwriting Archive, update SongPress first: choose Check for Updates in the SongPress menu. Until then you can save the files one at a time.')]);
        else box.hidden = true;
        return;
      }
      if (S.place && S.place.there) {
        var t = el('span', '', 'kit-what');
        t.appendChild(el('b', S.place.name));
        t.appendChild(el('small', 'The kit goes in ' + S.dir.split('/').join(' > ')));
        fill(box, [t, btn('Change', choose, 'spe-link')]);
      } else fill(box, [el('span', S.place && S.place.name ? 'Your Songwriting Archive is not where it was. If it is on another drive, connect it, or choose the folder again.' : 'Where is your Songwriting Archive? You only choose it once.'), btn('Choose the folder', choose, 'spe-save')]);
    }
    function choose() { if (!S.busy) A.ask('choose').then(function (p) { return open(p); }).catch(function (e) { msg(e.message, 1); }); }
    function open(p) {
      var mine = ++turn;
      S.place = p; S.found = []; S.wavs = []; S.pick = null; S.names = {};
      S.dir = C.folder + '/' + C.base;
      where(); wavs(p.there ? 'Looking for this song\'s WAVs…' : '');
      check();
      if (!p.there) return Promise.resolve();
      return A.ask('find', { number: C.number }).then(function (r) {
        if (mine !== turn) return;
        S.found = r.folders;
        var files = [], list = [];
        r.folders.forEach(function (f) { files = files.concat(f.files); list = list.concat(f.wavs); });
        list = list.filter(function (w) { return !stem(w.path); });
        S.dir = versionFolder(files, songFolder(r.folders, C), C);
        ['cover', 'answers'].forEach(function (k) { if (files.indexOf(S.dir + '/' + C.names[k]) > -1) S.names[k] = C.names[k]; }); // saved before
        where();
        return list.reduce(function (q, w) { // one at a time: each is only a few short reads
          return q.then(function () { return W.look(A.source(w)); }).then(function (i) { w.seconds = i.seconds; w.rate = i.rate; w.bits = i.bits; }, function () { w.broken = true; });
        }, Promise.resolve()).then(heard).then(function () {
          if (mine !== turn) return;
          S.wavs = inOrder(list.filter(function (w) { return !w.broken; }), { number: C.number, version: C.version, length: S.length });
          var last = null;
          try { last = root.localStorage.getItem(KEY); } catch (e) {}
          var b = best(S.wavs, { number: C.number, version: C.version, length: S.length, target: S.dir + '/' + C.names.wav, last: last });
          S.pick = b ? S.wavs.filter(function (w) { return w.path === b.path; })[0] : null;
          named(); wavs(); check();
        });
      }).catch(function (e) { if (mine === turn) { wavs(e.message); check(); } });
    }
    /* how long the version's MP3 is, when WordPress did not say */
    function heard() {
      if (S.length || !C.mp3) return Promise.resolve();
      return new Promise(function (ok) {
        var a = new root.Audio(), t = setTimeout(ok, 8000);
        a.preload = 'metadata';
        a.onloadedmetadata = function () { if (isFinite(a.duration)) S.length = a.duration; clearTimeout(t); ok(); };
        a.onerror = function () { clearTimeout(t); ok(); };
        a.src = here(C.mp3);
      });
    }

    /* ---- the WAV ---- */
    function about(w) {
      return [w.seconds ? time(w.seconds) : '', w.rate ? w.rate / 1000 + ' kHz' : '', w.bits ? w.bits + ' bit' : '', S.length && w.seconds ? (Math.abs(w.seconds - S.length) <= 1 ? 'as long as this version\'s MP3' : 'not as long as this version\'s MP3 (' + time(S.length) + ')') : ''].filter(Boolean).join(', ');
    }
    function wavs(note) {
      var box = $('kit-wav'), out = [], many = S.wavs.length + (S.mine ? 1 : 0);
      function line(w, on, f) {
        var l = el('label', '', 'kit-wavrow'), i = el('input'), t = el('span', '', 'kit-what');
        i.type = 'radio'; i.name = 'kit-wav'; i.checked = on; i.addEventListener('change', f);
        t.appendChild(el('b', w.path ? base(w.path) : w.name));
        t.appendChild(el('small', about(w) + (w.path ? '. In ' + up(w.path).split('/').join(' > ') : '')));
        l.appendChild(i); l.appendChild(t);
        return l;
      }
      if (note) out.push(el('span', note));
      else if (A && S.place && S.place.there && !S.wavs.length && !S.mine) out.push(el('span', S.found.length ? 'There is no WAV in this song\'s folder.' : 'Your archive has no folder for ' + C.number + ' yet. The kit will make one.'));
      else if (many) out.push(el('span', S.pick || S.mine ? 'WAV for this version' : 'Which WAV is this version?', 'kit-lead'));
      if (S.mine) out.push(line(S.mine, true, function () {}));
      S.wavs.forEach(function (w) { out.push(line(w, S.pick === w, function () { take(w); })); });
      var lab = el('label', '', 'spe-btn kit-drop'), inp = el('input');
      inp.type = 'file'; inp.accept = '.wav,audio/wav,audio/x-wav'; inp.className = 'kit-file';
      inp.addEventListener('change', function () { if (inp.files && inp.files[0]) hand(inp.files[0]); inp.value = ''; });
      lab.appendChild(d.createTextNode(many ? 'Choose another WAV' : 'Choose the WAV, or drop it here'));
      lab.appendChild(inp);
      out.push(lab);
      if (!A && S.mine) out.push(btn('Download the WAV', function () {
        msg('Adding this version\'s details…');
        details().then(function (j) { return W.tag(W.file(S.mine.file), j); }).then(function (p) { down(W.blob(S.mine.file, p), C.names.wav); msg(''); }).catch(function (e) { msg(e.message, 1); });
      }));
      if (!A) out.push(btn('Download the answers', function () { down(new Blob([C.text], { type: 'text/plain' }), C.names.answers); }));
      fill(box, out);
      var now = S.mine || S.pick, r = d.querySelector('.kit-row[data-key="preview"]'), s = now ? now.seconds : S.length;
      if (r) r.hidden = !!s && s <= 76; // DistroKid only asks when it is longer than 1:16
    }
    /* A WAV that is in the version's folder already is used as it is, by its own name. Any other is saved there under the settled one. */
    function there(w) { return !!w && up(w.path) === S.dir; }
    function named() { S.names.wav = there(S.pick) ? base(S.pick.path) : ''; row('wav', S.names.wav || C.names.wav); }
    function take(w) {
      S.pick = w; S.mine = null; named();
      try { root.localStorage.setItem(KEY, w.path); } catch (e) {}
      wavs(); check(); msg('');
    }
    function hand(f) {
      if (S.busy) return;
      W.look(W.file(f)).then(function (i) {
        if (f.size > MOST) throw new Error('That WAV is over 1 GB. DistroKid does not take it.');
        S.mine = { file: f, name: f.name, size: f.size, seconds: i.seconds, rate: i.rate, bits: i.bits }; S.pick = null; named();
        wavs(); check(); msg('');
      }).catch(function (e) { msg(e.message, 1); });
    }

    /* ---- saving ---- */
    function details() {
      var fd = new root.FormData();
      fd.append('action', 'songpress_wav_tag'); fd.append('nonce', C.nonce); fd.append('id', C.id);
      return root.fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
        if (!j || !j.success) throw new Error((j && j.data && j.data.message) || 'The details could not be read.');
        return j.data;
      });
    }
    function save() {
      var w = S.pick, m = S.mine, as = there(w) ? base(w.path) : '', text = as ? C.text.split(C.names.wav).join(as) : C.text;
      if (S.busy || !S.cover || !S.cover.blob || !(w || m)) return;
      if ((w || m).size > MOST) { msg('That WAV is over 1 GB. DistroKid does not take it.', 1); return; }
      S.busy = true; check(); msg(as ? 'Saving…' : 'Adding this version\'s details…');
      (as ? Promise.resolve(null) : details().then(function (j) { return W.tag(m ? W.file(m.file) : A.source(w), j); })).then(function (p) {
        var files = [{ name: C.names.cover, blob: S.cover.blob }, { name: C.names.answers, blob: new Blob([text], { type: 'text/plain' }) }];
        if (p) files.unshift(m ? { name: C.names.wav, blob: W.blob(m.file, p) } : { name: C.names.wav, path: w.path, pieces: p });
        return A.save(S.dir, files, msg);
      }).then(function (names) {
        var got = { wav: as || names[C.names.wav], cover: names[C.names.cover], answers: names[C.names.answers] };
        try { root.localStorage.setItem(KEY, S.dir + '/' + got.wav); } catch (e) {}
        S.busy = false; S.mine = null;
        return open(S.place).then(function () {
          S.names = got; row('wav', got.wav); row('cover', got.cover); check();
          msg('Saved in ' + base(S.dir) + '. Drag the WAV and the cover from there into DistroKid.');
        });
      }).catch(function (e) { S.busy = false; check(); msg((e && e.message) || 'The kit could not be saved.', 1); });
    }
    function down(b, name) {
      var a = el('a'); a.href = root.URL.createObjectURL(b); a.download = name;
      d.body.appendChild(a); a.click();
      setTimeout(function () { root.URL.revokeObjectURL(a.href); d.body.removeChild(a); }, 60000);
    }

    /* ---- copying ---- */
    function copied(b) { var was = b.getAttribute('data-was') || b.textContent; b.setAttribute('data-was', was); b.textContent = 'Copied'; b.classList.add('on'); setTimeout(function () { b.textContent = was; }, 1500); }
    function copy(b) {
      var t = b.getAttribute('data-copy');
      function old() { var a = el('textarea'); a.value = t; a.style.position = 'fixed'; a.style.opacity = '0'; d.body.appendChild(a); a.select(); var ok = d.execCommand('copy'); d.body.removeChild(a); if (ok) copied(b); else msg('That could not be copied.', 1); }
      if (root.navigator.clipboard && root.navigator.clipboard.writeText) root.navigator.clipboard.writeText(t).then(function () { copied(b); }, old); else old();
    }

    d.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('.kit-copy'); if (b) copy(b); });
    $('kit-save').addEventListener('click', save);
    $('kit-show').addEventListener('click', function () { A.ask('show', { path: S.dir, names: [S.names.wav, S.names.cover].filter(Boolean) }).catch(function (e) { msg(e.message, 1); }); });
    var part = $('kit-files');
    part.addEventListener('dragover', function (e) { e.preventDefault(); part.classList.add('over'); });
    part.addEventListener('dragleave', function () { part.classList.remove('over'); });
    part.addEventListener('drop', function (e) { e.preventDefault(); part.classList.remove('over'); var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]; if (f) hand(f); });

    where(); wavs(); check();
    var a = cover();
    return Promise.all([a, A ? A.ask('where').then(open).catch(function (e) { msg(e.message, 1); }) : null]);
  }

  return { said: said, songFolder: songFolder, versionFolder: versionFolder, stem: stem, best: best, inOrder: inOrder, coverFit: coverFit, newEnough: newEnough, archive: archive, page: page, boot: boot };
});
