/* Checks for Photo to ChordPro in the browser (assets/photochart.js): which photos it sends, how it shrinks them, what it
   posts to the site, and how the answer lands in the editor. Run: node tests/photochart.js */
'use strict';
var fs = require('fs'), vm = require('vm'), path = require('path');
var P = require('../assets/photochart.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}

/* the pure parts */
check('fit a big landscape photo', P.fitSize(4032, 3024, 2000), { w: 2000, h: 1500 });
check('fit a big portrait photo', P.fitSize(3024, 4032, 2000), { w: 1500, h: 2000 });
check('a small photo is not enlarged', P.fitSize(800, 600, 2000), { w: 800, h: 600 });
var f = function (name, type) { return { name: name, type: type }; };
check('kind of each file', ['a.JPG', 'b.pdf', 'c.pages', 'd.docx', 'e.doc', 'f.heic', 'g.txt'].map(function (x) { return P.kind(f(x, '')); }), ['image', 'pdf', 'pages', 'docx', 'doc', 'image', '']);
check('kind from the type when the name says nothing', [P.kind(f('scan', 'application/pdf')), P.kind(f('x', 'image/png'))], ['pdf', 'image']);
var pk = P.pick([f('a.jpg', 'image/jpeg'), f('b.pdf', 'application/pdf'), f('c.txt', 'text/plain'), f('d.doc', '')]);
check('pick keeps photos and PDFs in order', pk.files.map(function (x) { return x.file.name + ':' + x.kind; }), ['a.jpg:image', 'b.pdf:pdf']);
check('pick counts what it skipped and old Word files', [pk.skipped, pk.doc, pk.word, pk.mixed], [1, 1, null, false]);
check('one Word file alone is read as text', P.pick([f('song.docx', '')]).word.name, 'song.docx');
check('a Word file with photos is refused', P.pick([f('song.docx', ''), f('a.jpg', 'image/jpeg')]).mixed, true);
check('two Word files are refused', P.pick([f('a.docx', ''), f('b.docx', '')]).mixed, true);
var wx = '<w:document><w:body><w:p><w:r><w:t>{title: Harbor}</w:t></w:r></w:p>'
  + '<w:p><w:r><w:t xml:space="preserve">G       C</w:t></w:r></w:p>'
  + '<w:p><w:r><w:t>Walking </w:t></w:r><w:del><w:r><w:delText>gone</w:delText></w:r></w:del><w:r><w:tab/><w:t>down &amp; out</w:t><w:br/><w:t>&#233;t&#xE9;</w:t></w:r></w:p>'
  + '<w:p/><w:p/><w:p/><w:p><w:r><w:instrText>PAGE</w:instrText><w:t>end</w:t></w:r></w:p></w:body></w:document>';
check('Word text keeps lines, spaces and tabs', P.docxText(wx), '{title: Harbor}\nG       C\nWalking \tdown & out\n\u00e9t\u00e9\n\nend');
check('Word text with no paragraphs is empty', P.docxText('<w:document/>'), '');
check('inline chords need no converting', P.needsConvert('[G]Amazing [C]grace'), false);
check('chords over words need converting', P.needsConvert('G      C\nAmazing grace'), true);
check('slash and seventh chords count as a chord line', P.needsConvert('G/B  F#m7  Bbsus4\nla la la'), true);
check('words alone need no converting', P.needsConvert('Amazing grace\nhow sweet'), false);
check('empty editor is blank', P.blankish('  \n', 'x'), true);
check('the example chart is blank', P.blankish('{title: Ex}\n', '{title: Ex}'), true);
check('a real chart is not blank', P.blankish('{title: Mine}', '{title: Ex}'), false);

/* a small zip, as a .docx or .pages file is: entries [name, text, deflate?] */
var zlib = require('zlib');
function zip(entries) {
  var parts = [], cen = [], off = 0;
  entries.forEach(function (e) {
    var name = Buffer.from(e[0]), raw = Buffer.from(e[1]), data = e[2] ? zlib.deflateRawSync(raw) : raw;
    var h = Buffer.alloc(30); h.writeUInt32LE(0x04034b50, 0); h.writeUInt16LE(20, 4); h.writeUInt16LE(e[2] ? 8 : 0, 8);
    h.writeUInt32LE(data.length, 18); h.writeUInt32LE(raw.length, 22); h.writeUInt16LE(name.length, 26);
    var c = Buffer.alloc(46); c.writeUInt32LE(0x02014b50, 0); c.writeUInt16LE(20, 4); c.writeUInt16LE(20, 6); c.writeUInt16LE(e[2] ? 8 : 0, 10);
    c.writeUInt32LE(data.length, 20); c.writeUInt32LE(raw.length, 24); c.writeUInt16LE(name.length, 28); c.writeUInt32LE(off, 42);
    parts.push(h, name, data); cen.push(c, name); off += 30 + name.length + data.length;
  });
  var cd = Buffer.concat(cen), end = Buffer.alloc(22);
  end.writeUInt32LE(0x06054b50, 0); end.writeUInt16LE(entries.length, 8); end.writeUInt16LE(entries.length, 10); end.writeUInt32LE(cd.length, 12); end.writeUInt32LE(off, 16);
  var b = Buffer.concat(parts.concat([cd, end]));
  return b.buffer.slice(b.byteOffset, b.byteOffset + b.length);
}
var td = function (u) { return u ? new TextDecoder().decode(u) : u; };
var zipped = zip([['[Content_Types].xml', '<x/>', true], ['word/document.xml', wx, true], ['QuickLook/Thumbnail.jpg', 'JPEGDATA', false]]);
var zipRuns = [
  P.unzip(zipped, 'word/document.xml').then(function (u) { check('unzip a deflated file', td(u), wx); }),
  P.unzip(zipped, 'QuickLook/Thumbnail.jpg').then(function (u) { check('unzip a stored file', td(u), 'JPEGDATA'); }),
  P.unzip(zipped, 'QuickLook/Preview.pdf').then(function (u) { check('unzip a missing file gives null', u, null); }),
  P.unzip(new ArrayBuffer(40), 'word/document.xml').then(function (u) { check('not a zip gives null', u, null); })
];

/* the browser part, in a pretend page */
function page(opts) {
  var posted = [], asked = [], listeners = {};
  function el(id) {
    return { id: id, value: '', disabled: false, files: null, textContent: '', scrollTop: 5, events: [],
      classList: { on: {}, toggle: function (c, v) { this.on[c] = !!v; } },
      closest: function () { return { classList: { toggle: function () {} } }; },
      addEventListener: function (t, fn) { listeners[id + ':' + t] = fn; },
      dispatchEvent: function (e) { this.events.push(e.type); } };
  }
  var pageOn = {}, spot = { on: {}, classList: { toggle: function (c, v) { spot.on[c] = !!v; } } };
  var els = { 'ct-text': el('ct-text'), 'ct-photomsg': el('ct-photomsg'), 'ct-photo': el('ct-photo'), 'ct-camera': el('ct-camera') };
  els['ct-text'].value = opts.editor || '';
  if (opts.spot !== false) els['ct-drop'] = spot;
  var win = {
    SP_PHOTO: opts.cfg === undefined ? { ajax: '/wp-admin/admin-ajax.php', nonce: 'N1', hasKey: true, max: 4000000, count: 3 } : opts.cfg,
    SPChordTool: { SAMPLE: '{title: Example}', convert: function (t) { return 'CONVERTED:' + t; } },
    confirm: function (q) { asked.push(q); return !!opts.yes; },
    Event: function (t) { this.type = t; },
    URL: { createObjectURL: function () { return 'blob:x'; }, revokeObjectURL: function () {} },
    FormData: function () { var e = []; this.entries = e; this.append = function (k, v, name) { e.push([k, typeof v === 'string' ? v : 'blob:' + name]); }; },
    Image: function () { var me = this; Object.defineProperty(me, 'src', { set: function () { me.naturalWidth = 4000; me.naturalHeight = 3000; setTimeout(function () { opts.undecodable ? me.onerror() : me.onload(); }, 0); } }); },
    fetch: function (url, o) { posted.push({ url: url, body: o.body.entries }); return Promise.resolve({ status: 200, json: function () { return Promise.resolve(opts.answer); } }); },
    Promise: Promise, setTimeout: setTimeout, TextDecoder: TextDecoder, Blob: Blob, Response: Response, DecompressionStream: DecompressionStream, Uint8Array: Uint8Array, DataView: DataView
  };
  win.document = {
    addEventListener: function (t, fn) { pageOn[t] = fn; },
    getElementById: function (id) { return els[id] || null; },
    createElement: function () { return { width: 0, height: 0, getContext: function () { return { fillRect: function () {}, drawImage: function () {} }; }, toBlob: function (cb) { cb({ size: opts.blobSize || 300000 }); } }; }
  };
  win.window = win;
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../assets/photochart.js'), 'utf8'), win); /* the page's globals are the window's, as in a browser */
  var settle = function () { return new Promise(function (r) { var end = Date.now() + 5000; (function look() { setTimeout(function () { els['ct-photo'].disabled && Date.now() < end ? look() : r(); }, 20); })(); }); };
  return {
    spot: spot, win: win, on: pageOn, settle: settle,
    drag: function (t, files, types) { var e = { stopped: 0, preventDefault: function () { this.stopped++; }, dataTransfer: { types: types || ['Files'], files: files || [], dropEffect: '' } }; pageOn[t](e); return e; },
    els: els, posted: posted, asked: asked, has: function (k) { return !!listeners[k]; },
    pick: function (files, which) { var i = els[which || 'ct-photo']; i.files = files; listeners[i.id + ':change'].call(i);
      /* 20 ms at least, then until the buttons work again: a busy machine takes longer. 5 s at most, so buttons left off still fail their check. */
      return new Promise(function (r) { var end = Date.now() + 5000; (function look() { setTimeout(function () { i.disabled && Date.now() < end ? look() : r(); }, 20); })(); }); }
  };
}
var jpg = { name: 'chart.jpg', type: 'image/jpeg' };
var good = { success: true, data: { chordpro: '{title: Harbor}\n[G]Walking down' } };

var runs = [];
runs.push((function () {
  var p = page({ answer: good });
  check('both buttons listen', [p.has('ct-photo:change'), p.has('ct-camera:change')], [true, true]);
  return p.pick([jpg, jpg]).then(function () {
    check('posts once to admin-ajax', p.posted.map(function (x) { return x.url; }), ['/wp-admin/admin-ajax.php']);
    check('posts the action, nonce and two shrunk pages', p.posted[0].body, [['action', 'songpress_photo_chart'], ['n', 'N1'], ['photo[]', 'blob:page1.jpg'], ['photo[]', 'blob:page2.jpg']]);
    check('empty editor is filled without asking', [p.els['ct-text'].value, p.asked.length], ['{title: Harbor}\n[G]Walking down\n', 0]);
    check('the editor is told it changed', p.els['ct-text'].events, ['input']);
    check('says to check it', /Check the chords/.test(p.els['ct-photomsg'].textContent), true);
    check('buttons work again after', [p.els['ct-photo'].disabled, p.els['ct-camera'].disabled], [false, false]);
  });
})());
runs.push((function () {
  var p = page({ answer: good, editor: '{title: Mine}\n[C]keep me', yes: false });
  return p.pick([jpg], 'ct-camera').then(function () {
    check('asks before replacing a chart', p.asked.length, 1);
    check('keeps the chart on No', p.els['ct-text'].value, '{title: Mine}\n[C]keep me');
  });
})());
runs.push((function () {
  var p = page({ answer: good, editor: '{title: Mine}', yes: true });
  return p.pick([jpg]).then(function () { check('replaces on Yes', p.els['ct-text'].value, '{title: Harbor}\n[G]Walking down\n'); });
})());
runs.push((function () {
  var p = page({ answer: good, editor: '{title: Example}' });
  return p.pick([jpg]).then(function () { check('replaces the example without asking', [p.asked.length, p.els['ct-text'].value.slice(0, 15)], [0, '{title: Harbor}']); });
})());
runs.push((function () {
  var p = page({ answer: { success: true, data: { chordpro: 'G    D\nWalking down' } } });
  return p.pick([jpg]).then(function () { check('chords over words are converted', p.els['ct-text'].value, 'CONVERTED:G    D\nWalking down\n'); });
})());
runs.push((function () {
  var p = page({ answer: { success: false, data: { msg: 'No song was found in that photo.' } }, editor: 'x' });
  return p.pick([jpg]).then(function () {
    check('shows the site\'s reason', [p.els['ct-photomsg'].textContent, p.els['ct-photomsg'].classList.on['ct-bad']], ['No song was found in that photo.', true]);
    check('a failure leaves the editor alone', p.els['ct-text'].value, 'x');
  });
})());
runs.push((function () {
  var p = page({ answer: -1 });
  return p.pick([jpg]).then(function () { check('an expired login says reload', /Reload the page/.test(p.els['ct-photomsg'].textContent), true); });
})());
runs.push((function () {
  var p = page({ answer: good, cfg: { ajax: '/a', nonce: 'N', hasKey: false, count: 3 } });
  return p.pick([jpg]).then(function () { check('no key: nothing sent, says so', [p.posted.length, /No Groq key/.test(p.els['ct-photomsg'].textContent)], [0, true]); });
})());
runs.push((function () {
  var p = page({ answer: good });
  return p.pick([{ name: 'notes.txt', type: 'text/plain' }]).then(function () { check('not something it reads: nothing sent, says what it takes', [p.posted.length, /a PDF, a Pages file or a Word/.test(p.els['ct-photomsg'].textContent)], [0, true]); });
})());
runs.push((function () {
  var p = page({ answer: good });
  return p.pick([{ name: 'old.doc', type: 'application/msword' }]).then(function () { check('old Word file: nothing sent, says to save as .docx', [p.posted.length, /\.docx/.test(p.els['ct-photomsg'].textContent)], [0, true]); });
})());
var file = function (name, buf) { return { name: name, type: '', arrayBuffer: function () { return Promise.resolve(buf); } }; };
runs.push((function () {
  var p = page({ answer: good });
  return p.pick([file('song.docx', zipped)]).then(function () {
    check('a Word file posts its text, no pictures', p.posted[0] && p.posted[0].body, [['action', 'songpress_photo_chart'], ['n', 'N1'], ['text', P.docxText(wx)]]);
    check('a Word file fills the editor and says to check against the document', [p.els['ct-text'].value.slice(0, 15), /against the document/.test(p.els['ct-photomsg'].textContent)], ['{title: Harbor}', true]);
  });
})());
runs.push((function () {
  var p = page({ answer: good });
  return p.pick([file('broken.docx', new ArrayBuffer(10))]).then(function () { check('a Word file that will not open: nothing sent, says so', [p.posted.length, /Word file could not be opened/.test(p.els['ct-photomsg'].textContent)], [0, true]); });
})());
runs.push((function () {
  var p = page({ answer: good });
  return p.pick([file('song.docx', zipped), jpg]).then(function () { check('a Word file with photos: nothing sent', [p.posted.length, /on its own/.test(p.els['ct-photomsg'].textContent)], [0, true]); });
})());
runs.push((function () {
  var pages = zip([['Index/Document.iwa', 'x', true], ['preview.jpg', 'JPEGDATA', false]]);
  var p = page({ answer: good });
  return p.pick([file('song.pages', pages)]).then(function () {
    check('a Pages file without a PDF preview sends its first-page picture', p.posted[0] && p.posted[0].body.slice(2), [['photo[]', 'blob:page1.jpg']]);
    check('and says to export to PDF for every page', /Export To > PDF/.test(p.els['ct-photomsg'].textContent), true);
  });
})());
runs.push((function () {
  var p = page({ answer: good });
  return p.pick([file('empty.pages', zip([['Index/Document.iwa', 'x', true]]))]).then(function () { check('a Pages file with no preview: nothing sent, says to export', [p.posted.length, /no preview/.test(p.els['ct-photomsg'].textContent)], [0, true]); });
})());
runs.push((function () {
  var p = page({ answer: good, cfg: { ajax: '/a', nonce: 'N', hasKey: true, count: 3 } });
  return p.pick([file('song.pdf', new ArrayBuffer(10))]).then(function () { check('a PDF with no PDF reader set: nothing sent, says so', [p.posted.length, /PDF could not be opened/.test(p.els['ct-photomsg'].textContent)], [0, true]); });
})());
runs.push((function () {
  var p = page({ answer: good, undecodable: true });
  return p.pick([jpg]).then(function () { check('a picture the browser cannot open: nothing sent, says why', [p.posted.length, /cannot open that picture/.test(p.els['ct-photomsg'].textContent)], [0, true]); });
})());
runs.push((function () {
  var p = page({ answer: good, blobSize: 5000000 });
  return p.pick([jpg]).then(function () { check('still too large after shrinking: nothing sent', [p.posted.length, /too large/.test(p.els['ct-photomsg'].textContent)], [0, true]); });
})());
runs.push((function () {
  var p = page({ answer: good, cfg: null });
  check('logged out (no config): no buttons wired', p.has('ct-photo:change'), false);
  return Promise.resolve();
})());

/* dropped files */
runs.push((function () {
  var p = page({ answer: good });
  p.drag('dragenter'); check('the spot lights up while a file is over the tool', p.spot.on.over, true);
  p.drag('dragenter'); p.drag('dragleave'); check('and stays lit over what is inside it', p.spot.on.over, true);
  p.drag('dragleave'); check('and goes out when the file leaves', p.spot.on.over, false);
  var o = p.drag('dragover'); check('a file may be let go', [o.stopped, o.dataTransfer.dropEffect], [1, 'copy']);
  check('dragged words and section chips are left alone', [p.drag('dragover', [], ['text/plain']).stopped, p.drag('drop', [], ['text/plain']).stopped], [0, 0]);
  var d = p.drag('drop', [jpg, jpg]);
  check('a drop never opens the file', d.stopped, 1);
  check('the spot is busy while it reads', p.spot.on['ct-busy'], true);
  p.drag('drop', [jpg]); check('a second drop waits its turn', /Still reading/.test(p.els['ct-photomsg'].textContent), true);
  return p.settle().then(function () {
    check('dropped pictures go to the same reader, once', p.posted.map(function (x) { return x.body; }), [[['action', 'songpress_photo_chart'], ['n', 'N1'], ['photo[]', 'blob:page1.jpg'], ['photo[]', 'blob:page2.jpg']]]);
    check('and fill the chart', [p.els['ct-text'].value, p.spot.on['ct-busy'], p.spot.on.over], ['{title: Harbor}\n[G]Walking down\n', false, false]);
  });
})());
runs.push((function () {
  var p = page({ answer: good, editor: '{title: Mine}', yes: false });
  p.win.SPPhotoChart.drop([file('song.pages', zip([['preview.jpg', 'JPEGDATA', false]]))]); /* as the sheet preview hands it over */
  return p.settle().then(function () { check('a dropped Pages file is read, and asks before replacing a chart', [p.posted.length, p.asked.length, p.els['ct-text'].value], [1, 1, '{title: Mine}']); });
})());
runs.push((function () {
  var p = page({ answer: good });
  p.drag('drop', [{ name: 'old.pages', type: '', arrayBuffer: function () { return Promise.reject(new Error('a folder')); } }]);
  return p.settle().then(function () { check('a Pages file that is a folder: nothing sent, says to export', [p.posted.length, /export it as a PDF/.test(p.els['ct-photomsg'].textContent)], [0, true]); });
})());
runs.push((function () {
  var p = page({ answer: good, spot: false });
  check('no drop spot (the Transcriber): nothing listens for files', Object.keys(p.on), []);
  return Promise.resolve();
})());

Promise.all(runs.concat(zipRuns)).then(function () {
  console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
  process.exit(bad ? 1 : 0);
});
