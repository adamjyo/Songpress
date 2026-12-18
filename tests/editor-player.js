/* Checks for the audio player in a work's editor (assets/editor-player.js): on the desktop, play sends the track to the
   player bar and the editor's own audio never plays; on a phone (no bar) the editor plays it itself.
   Run: node tests/editor-player.js */
'use strict';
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
    click: function () { (this.ls.click || []).forEach(function (f) { f({ stopPropagation: function () {} }); }); },
    input: function (v) { this.value = String(v); (this.ls.input || []).forEach(function (f) { f({ stopPropagation: function () {} }); }); } };
  return e;
}
/* the player box: holds the audio and, once built, the controls */
function box(au) {
  var w = null, p = { kids: [au],
    appendChild: function (c) { w = c; c.b = node('spe-ap-b'); c.r = node('spe-ap-r'); c.t = node('spe-ap-t'); },
    querySelector: function (sel) { return sel === 'audio' ? au : (sel === '.spe-ap' ? w : null); } };
  return { p: p, ap: function () { return w; } };
}
function doc(art) {
  return { createElement: function () { var c = node(); c.querySelector = function (s) { return s === '.spe-ap-b' ? c.b : s === '.spe-ap-r' ? c.r : c.t; }; return c; },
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
var I = { play: 'Play', pause: 'Pause', head: 'Playhead' };
function setup(withBar, info, src, art) {
  var P = withBar ? engine() : null, au = audio(src || '/up/song.mp3', 200), bx = box(au);
  var win = { location: { href: 'https://site.test/songpress/?sp_edit=42' }, SPP: P, SPPD: withBar ? 1 : 0 };
  var api = E.mk(bx.p, { win: win, doc: doc(art), info: info || { id: 42, t: 'Blue Sky', b: 'Adam is Dirt' }, i: I });
  return { P: P, au: au, w: bx.ap(), api: api };
}

/* 1. desktop: play goes to the bar, with the work's title, band, cover and the way back */
var s = setup(true, null, null, '/up/cover.jpg');
check('built', !!s.w, true);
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

/* 3. the playhead follows the bar and moves it */
s.P.au.duration = 180; s.P.au.currentTime = 90; s.P.au.fire('timeupdate');
check('time from the bar', s.w.t.textContent, '1:30 / 3:00');
check('playhead from the bar', s.w.r.value, 500);
s.w.r.input(250);
check('drag moves the bar', s.P.au.currentTime, 45);
check('drag leaves the editor audio', s.au.currentTime, 0);

/* 4. another song in the bar: the editor shows its own file, and play starts it from where its playhead is */
s = setup(true);
s.P.add({ 7: { t: 'Other', s: '/up/other.mp3' } }); s.P.start('works:/songpress/', [7], 7, false, 'Works'); s.P.log.length = 0;
s.P.au.fire('play');
check('not ours', s.api.inBar(), false);
check('our button still says play', s.w.b.attrs['aria-label'], 'Play');
s.w.r.input(500);
check('drag before play moves the editor audio only', [s.au.currentTime, s.P.au.currentTime], [100, 0]);
s.w.b.click();
check('replaces the bar song', s.P.log, ['start editor:42']);
s.P.au.readyState = 1; s.P.au.fire('loadedmetadata');
check('starts where the playhead was', s.P.au.currentTime, 100);
check('editor audio still silent', s.au.plays, 0);

/* 5. a work not saved yet still plays in the bar, under a stand-in id */
s = setup(true, { id: 0, t: '', b: '' });
s.w.b.click();
check('unsaved work in bar', [s.P.Q.order[0], s.P.T[E.FAKE].s], [E.FAKE, '/up/song.mp3']);

/* 6. the bar is stopped (another page's audio, or the bar's X): the editor shows play again */
s = setup(true); s.w.b.click(); s.P.Q.pos = -1; s.P.au.attrs = {}; s.P.au.paused = true; s.P.au.fire('emptied');
check('after stop', [s.api.inBar(), s.w.b.attrs['aria-label']], [false, 'Play']);

/* 7. a new file chosen: the old player stops following the bar */
s = setup(true); var before = (s.P.au.ls.timeupdate || []).length; s.au.isConnected = false; s.P.au.fire('timeupdate');
check('old player lets go', (s.P.au.ls.timeupdate || []).length, before - 1);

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

console.log((n - bad) + '/' + n + ' editor player checks passed');
if (bad) process.exit(1);
