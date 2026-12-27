/* Checks for the play button under the cover art in a work's editor (assets/editor-player.js): it is one button, with no
   playhead and no time. On the desktop it sends the track to the player bar and the editor's own audio never plays; on a
   phone (no bar) the editor plays it itself. An audio file dropped on the editor still lands in the box and gets the button.
   The box and the drop are the real ones, from PHP (tests/editor-scripts.php). Run: node tests/editor-player.js */
'use strict';
var vm = require('vm'), cp = require('child_process'), path = require('path');
var E = require('../assets/editor-player.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}

/* a pretend audio element: listeners, src, play/pause, time and length */
function audio(src, dur) {
  var a = { attrs: {}, ls: {}, paused: true, currentTime: 0, duration: dur || NaN, readyState: 0, isConnected: true, plays: 0,
    getAttribute: function (k) { return k in this.attrs ? this.attrs[k] : null; },
    setAttribute: function (k, v) { this.attrs[k] = String(v); },
    addEventListener: function (t, fn) { (this.ls[t] = this.ls[t] || []).push(fn); },
    removeEventListener: function (t, fn) { var l = this.ls[t] || []; var i = l.indexOf(fn); if (i >= 0) l.splice(i, 1); },
    fire: function (t) { (this.ls[t] || []).slice().forEach(function (f) { f({ type: t }); }); },
    play: function () { this.paused = false; this.plays++; this.fire('play'); return { catch: function () {} }; },
    pause: function () { this.paused = true; this.fire('pause'); },
    tagName: 'AUDIO' };
  if (src) a.attrs.src = src;
  return a;
}
function node(cls) {
  var e = { className: cls || '', attrs: {}, ls: {}, innerHTML: '', textContent: '', value: '0', kids: [],
    setAttribute: function (k, v) { this.attrs[k] = String(v); }, getAttribute: function (k) { return this.attrs[k] || null; },
    addEventListener: function (t, fn) { (this.ls[t] = this.ls[t] || []).push(fn); },
    click: function () { (this.ls.click || []).forEach(function (f) { f({ stopPropagation: function () {} }); }); } };
  return e;
}
/* the player box: holds the audio and, once built, the controls */
function box(au) {
  var w = null, p = { kids: [au],
    appendChild: function (c) { w = c; c.b = node('spe-ap-b'); },
    querySelector: function (sel) { return sel === 'audio' ? au : (sel === '.spe-ap' ? w : null); } };
  return { p: p, ap: function () { return w; } };
}
function doc(art) {
  return { createElement: function () { var c = node(); c.querySelector = function (s) { return s === '.spe-ap-b' ? c.b : null; }; return c; },
    querySelector: function (s) { return art && /data-field=art/.test(s) ? { getAttribute: function () { return art; } } : null; },
    querySelectorAll: function () { return []; } };
}
/* the player engine with the bar loaded: one shared audio element and a queue */
function engine() {
  var B = audio(null), T = {}, Q = { pos: -1, order: [], key: '' }, log = [];
  var P = { au: B, T: T, Q: Q, log: log,
    add: function (o) { Object.keys(o).forEach(function (k) { T[k] = Object.assign(T[k] || {}, o[k]); }); },
    start: function (key, ids, first, shuf, name) { var ok = ids.filter(function (i) { return T[i] && T[i].s; }); if (!ok.length) return false; Q.key = key; Q.order = ok; Q.pos = ok.indexOf(first); Q.name = name; B.attrs.src = T[first].s; B.currentTime = 0; B.duration = NaN; B.readyState = 0; log.push('start ' + key); B.play(); return true; },
    toggle: function () { log.push('toggle'); if (B.paused) B.play(); else B.pause(); },
    active: function () { return Q.pos >= 0; },
    playing: function () { return Q.pos >= 0 && !B.paused; },
    curId: function () { return Q.pos >= 0 ? Q.order[Q.pos] : 0; } };
  return P;
}
var I = { play: 'Play', pause: 'Pause' };
function setup(withBar, info, src, art) {
  var P = withBar ? engine() : null, au = audio(src || '/up/song.mp3', 200), bx = box(au);
  var win = { location: { href: 'https://site.test/songpress/?sp_edit=42' }, SPP: P, SPPD: withBar ? 1 : 0 };
  var api = E.mk(bx.p, { win: win, doc: doc(art), info: info || { id: 42, t: 'Blue Sky', b: 'Adam is Dirt' }, i: I });
  return { P: P, au: au, w: bx.ap(), api: api };
}

/* 1. desktop: play goes to the bar, with the work's title, band, cover and the way back */
var s = setup(true, null, null, '/up/cover.jpg');
check('one button and nothing else', s.w.innerHTML, '<button type="button" class="spe-ap-b"></button>');
check('starts on play', s.w.b.attrs['aria-label'], 'Play');
s.w.b.click();
check('bar started', s.P.log, ['start editor:42']);
check('bar track', s.P.T[42], { t: 'Blue Sky', b: 'Adam is Dirt', s: '/up/song.mp3', a: '/up/cover.jpg', u: 'https://site.test/songpress/?sp_edit=42' });
check('editor audio never plays', s.au.plays, 0);
check('bar plays', s.P.au.paused, false);
check('button shows pause', s.w.b.attrs['aria-label'], 'Pause');
check('in bar', s.api.inBar(), true);

/* 2. the second press pauses the bar, not a new start */
s.w.b.click();
check('toggle, no restart', s.P.log, ['start editor:42', 'toggle']);
check('paused', s.P.au.paused, true);
check('button shows play', s.w.b.attrs['aria-label'], 'Play');

/* 3. the button follows the bar: paused and played there, it changes here */
s.P.toggle();
check('played in the bar', s.w.b.attrs['aria-label'], 'Pause');
s.P.toggle();
check('paused in the bar', s.w.b.attrs['aria-label'], 'Play');

/* 4. another song in the bar: play puts this one in its place, from the start */
s = setup(true);
s.P.add({ 7: { t: 'Other', s: '/up/other.mp3' } }); s.P.start('works:/songpress/', [7], 7, false, 'Works'); s.P.log.length = 0;
s.P.au.fire('play');
check('not ours', s.api.inBar(), false);
check('our button still says play', s.w.b.attrs['aria-label'], 'Play');
s.w.b.click();
check('replaces the bar song', s.P.log, ['start editor:42']);
check('from the start', s.P.au.currentTime, 0);
check('editor audio still silent', s.au.plays, 0);

/* 5. a work not saved yet still plays in the bar, under a stand-in id */
s = setup(true, { id: 0, t: '', b: '' });
s.w.b.click();
check('unsaved work in bar', [s.P.Q.order[0], s.P.T[E.FAKE].s], [E.FAKE, '/up/song.mp3']);

/* 6. the bar is stopped (another page's audio, or the bar's X): the editor shows play again */
s = setup(true); s.w.b.click(); s.P.Q.pos = -1; s.P.au.attrs = {}; s.P.au.paused = true; s.P.au.fire('emptied');
check('after stop', [s.api.inBar(), s.w.b.attrs['aria-label']], [false, 'Play']);

/* 7. a new file chosen: the old player stops following the bar */
s = setup(true); var before = s.P.au.ls.play.length; s.au.isConnected = false; s.P.au.fire('play');
check('old button lets go', s.P.au.ls.play.length, before - 1);

/* 8. phone (no bar): the editor plays the file itself */
s = setup(false);
s.w.b.click();
check('plays itself', [s.au.plays, s.au.paused, s.w.b.attrs['aria-label']], [1, false, 'Pause']);
s.w.b.click();
check('pauses itself', s.au.paused, true);

/* 9. a page with the engine but no bar (phone Radio engine) is not a bar */
check('no bar without SPPD', E.bar({ SPP: engine() }), null);

/* 10. no audio yet: nothing is built */
check('empty box', E.mk({ querySelector: function () { return null; } }, { win: {}, doc: doc(), i: I }), null);

/* 11. the box: with no audio, the hint to drop or choose a file; with audio, the file and Remove */
var S = JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-scripts.php')]).toString());
function inside(html) { var m = /<div class="[^"]*spe-player[^"]*" data-ph="([^"]*)"[^>]*>([\s\S]*?)<\/div>/.exec(html); return m ? [m[1], m[2]] : null; }
var HINT = 'Drop an audio file here, or click to choose from the Media Library';
check('no audio: the drop hint, nothing to play', inside(S.audio.none), [HINT, '']);
check('audio: the file, not loaded until it plays', inside(S.audio.song), [HINT, '<audio preload="none" src="https://site.test/up/song.mp3"></audio>']);
check('Remove shows only with audio', [S.audio.none, S.audio.song].map(function (h) { return /class="spe-rm[^>]* hidden>/.test(h); }), [true, false]);

/* 12. drag and drop: a dropped file is uploaded, put in the box in place of what was there, and gets its button */
function drop(file, had) {
  var on = {}, sent = [], built = [], made = null;
  var id = { value: had ? '3' : '0' }, clr = { value: had ? '0' : '1' }, url = { value: had ? 'https://site.test/up/old.mp3' : '' }, rm = { hidden: !had };
  var prev = { innerHTML: had ? '<audio src="/up/old.mp3"></audio>' : '', title: '', appendChild: function (c) { made = c; } };
  var parts = { 'input[type=hidden]': id, '.spe-clr': clr, "input[name$='_url']": url, '.spe-prev': prev, '.spe-rm': rm };
  var bx = { querySelector: function (s) { return parts[s] || null; } }, msg = { textContent: '' };
  var root = { addEventListener: function (t, fn) { (on[t] = on[t] || []).push(fn); }, classList: { add: function () {}, remove: function () {} },
    querySelector: function (s) { return s === '.spe-media[data-field=audio]' ? bx : null; } };
  var win = { document: { getElementById: function (i) { return i === 'spe' ? root : i === 'spe-msg' ? msg : null; }, createElement: function (t) { return { tag: t }; } },
    speAP: function (p) { built.push(p === prev); }, Promise: Promise, FormData: function () { this.append = function (k, v) { if (k === 'file') sent.push(v.name); }; },
    fetch: function () { return Promise.resolve({ json: function () { return { success: true, data: { field: 'audio', id: 9, url: 'https://site.test/up/new%20song.mp3', name: file.name, info: {} } }; } }); } };
  win.window = win;
  vm.runInNewContext(S.editor.replace(/^<script[^>]*>|<\/script>$/g, ''), win);
  on.drop.forEach(function (fn) { fn({ dataTransfer: { types: ['Files'], files: [file] }, preventDefault: function () {} }); });
  return new Promise(function (res) { setTimeout(function () { res({ sent: sent, id: id.value, clr: clr.value, url: url.value, old: prev.innerHTML, title: prev.title, audio: made, built: built, rmHidden: rm.hidden }); }, 20); });
}
var mp3 = { name: 'new song.mp3', type: 'audio/mpeg' };
var want = { sent: ['new song.mp3'], id: 9, clr: '0', url: '', old: '', title: 'new song.mp3', audio: { tag: 'audio', preload: 'none', src: 'https://site.test/up/new%20song.mp3' }, built: [true], rmHidden: false };
drop(mp3, false).then(function (r) {
  check('dropped on an empty box', r, want);
  return drop(mp3, true);
}).then(function (r) {
  check('dropped over the play button: takes the place of the old file', r, want);
  console.log((n - bad) + '/' + n + ' editor player checks passed');
  process.exit(bad ? 1 : 0);
});
