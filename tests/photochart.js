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
check('pick pictures only', P.pick([f('a.jpg', 'image/jpeg'), f('b.pdf', 'application/pdf'), f('c.heic', '')], 3).files.map(function (x) { return x.name; }), ['a.jpg', 'c.heic']);
check('pick counts what it skipped', P.pick([f('b.pdf', 'application/pdf')], 3).skipped, 1);
check('pick at most three', P.pick([1, 2, 3, 4].map(function (i) { return f(i + '.png', 'image/png'); }), 3), { files: [f('1.png', 'image/png'), f('2.png', 'image/png'), f('3.png', 'image/png')], skipped: 0, extra: 1 });
check('inline chords need no converting', P.needsConvert('[G]Amazing [C]grace'), false);
check('chords over words need converting', P.needsConvert('G      C\nAmazing grace'), true);
check('slash and seventh chords count as a chord line', P.needsConvert('G/B  F#m7  Bbsus4\nla la la'), true);
check('words alone need no converting', P.needsConvert('Amazing grace\nhow sweet'), false);
check('empty editor is blank', P.blankish('  \n', 'x'), true);
check('the example chart is blank', P.blankish('{title: Ex}\n', '{title: Ex}'), true);
check('a real chart is not blank', P.blankish('{title: Mine}', '{title: Ex}'), false);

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
  var els = { 'ct-text': el('ct-text'), 'ct-photomsg': el('ct-photomsg'), 'ct-photo': el('ct-photo'), 'ct-camera': el('ct-camera') };
  els['ct-text'].value = opts.editor || '';
  var win = {
    SP_PHOTO: opts.cfg === undefined ? { ajax: '/wp-admin/admin-ajax.php', nonce: 'N1', hasKey: true, max: 4000000, count: 3 } : opts.cfg,
    SPChordTool: { SAMPLE: '{title: Example}', convert: function (t) { return 'CONVERTED:' + t; } },
    confirm: function (q) { asked.push(q); return !!opts.yes; },
    Event: function (t) { this.type = t; },
    URL: { createObjectURL: function () { return 'blob:x'; }, revokeObjectURL: function () {} },
    FormData: function () { var e = []; this.entries = e; this.append = function (k, v, name) { e.push([k, typeof v === 'string' ? v : 'blob:' + name]); }; },
    Image: function () { var me = this; Object.defineProperty(me, 'src', { set: function () { me.naturalWidth = 4000; me.naturalHeight = 3000; setTimeout(function () { opts.undecodable ? me.onerror() : me.onload(); }, 0); } }); },
    fetch: function (url, o) { posted.push({ url: url, body: o.body.entries }); return Promise.resolve({ status: 200, json: function () { return Promise.resolve(opts.answer); } }); },
    Promise: Promise, setTimeout: setTimeout
  };
  win.document = {
    getElementById: function (id) { return els[id] || null; },
    createElement: function () { return { width: 0, height: 0, getContext: function () { return { fillRect: function () {}, drawImage: function () {} }; }, toBlob: function (cb) { cb({ size: opts.blobSize || 300000 }); } }; }
  };
  win.window = win;
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../assets/photochart.js'), 'utf8'), win); /* the page's globals are the window's, as in a browser */
  return {
    els: els, posted: posted, asked: asked, has: function (k) { return !!listeners[k]; },
    pick: function (files, which) { var i = els[which || 'ct-photo']; i.files = files; listeners[i.id + ':change'].call(i); return new Promise(function (r) { setTimeout(r, 20); }); }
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
  return p.pick([{ name: 'a.pdf', type: 'application/pdf' }]).then(function () { check('not a picture: nothing sent', p.posted.length, 0); });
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

Promise.all(runs).then(function () {
  console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
  process.exit(bad ? 1 : 0);
});
