/* The release kit's choices (assets/release-kit.js): which folder is the song's, which WAV is offered and when the person has to pick, what
   a cover can do, and how files go to the Mac app. The page itself is tried in the real app: apps/native/Tests/main.swift.
   Run: node tests/release-kit.js */
'use strict';
var K = require('../assets/release-kit.js'), fails = 0;
function is(what, got, want) { var a = JSON.stringify(got), b = JSON.stringify(want), pass = a === b; if (!pass) fails++; console.log((pass ? 'ok   ' : 'FAIL ') + what + (pass ? '' : '  got ' + a + ' want ' + b)); }
function w(path, seconds) { return { path: path, seconds: seconds || 200 }; }

is('the version a name says', ['0348-07 Song.wav', '348-7.wav', '2546 Rest Awhile.wav', '2331-Long-Ride.wav', '10348-07.wav', '0348-07'].map(function (n) { return K.said(n, n[0] === '2' ? +n.slice(0, 4) : 348); }), [7, 7, null, null, null, 7]);

var c = { number: 348, version: 7, folder: '0348 Copper Sky [2024]', length: 200, base: '0348-07 Copper Sky', target: '0348 Copper Sky [2024]/0348-07 Copper Sky/0348-07 Copper Sky.wav', last: null }, D = '0348 Copper Sky [2024]/';
function f(p) { return { path: p }; }
is('the song\'s folder: the one with the settled name', K.songFolder([f('Old/0348 Copper Sky'), f('0348 Copper Sky [2024]')], c), '0348 Copper Sky [2024]');
is('else the one nearest the top, never one version\'s own', K.songFolder([f('Old/0348 Sky'), f('0348-07 Copper Sky'), f('0348 Sky')], c), '0348 Sky');
is('else a new one with the settled name', K.songFolder([], c), '0348 Copper Sky [2024]');

is('the version\'s folder is known by its number, an extra word or an older title included', [[], [D + 'x.wav', D + '0348-06 Copper Sky/a.wav'], [D + '0348-07 Copper Sky Demo/a.mp3', D + '0348-07 Copper Sky stems/drums.wav'], [D + '0348-07 Copper Sky/a.mp3', D + '0348-07 A/b.mp3']].map(function (l) { return K.versionFolder(l, '0348 Copper Sky [2024]', c).slice(D.length); }), ['0348-07 Copper Sky', '0348-07 Copper Sky', '0348-07 Copper Sky Demo', '0348-07 Copper Sky']);
is('stems are not the song', ['0348-07 Copper Sky/0348-07 Copper Sky stems/drums.wav', 'Stems/a.wav', '0348-07 Copper Sky/0348-07 Copper Sky.wav'].map(function (p) { return K.stem(D + p); }), [true, true, false]);

var V = D + '0348-07 Copper Sky/';
is('the WAV in the version\'s folder is offered, the one with the settled name before others', [K.best([w(D + 'x.wav'), w(V + 'mix.wav')], c), K.best([w(V + '0348-07 Copper Sky Instrumental.wav'), w(c.target)], c), K.best([w(V + 'a.wav'), w(V + 'b.wav')], c)], [{ path: V + 'mix.wav', why: 'name' }, { path: c.target, why: 'name' }, null]);
is('a WAV named with this version\'s number is offered', K.best([w(D + '0348-06 Copper Sky.wav'), w(D + '0348-07 Copper Sky Suno.wav')], c), { path: D + '0348-07 Copper Sky Suno.wav', why: 'name' });
is('one with only the song\'s number is not: the person picks', K.best([w(D + '0348 Copper Sky.wav')], c), null);
is('nor one with no number', K.best([w(D + 'final mix.wav')], c), null);
is('two with this version\'s number: the person picks', K.best([w(D + '0348-07 a.wav'), w(D + '0348-07 b.wav')], c), null);
is('nor one that is far from as long as the version\'s MP3', K.best([w(D + '0348-07 a.wav', 150)], c), null);
is('when the length is not known, the name is enough', K.best([w(D + '0348-07 a.wav', 150)], Object.assign({}, c, { length: 0 })).why, 'name');
is('one inside another version\'s folder is not offered', K.best([w(D + '0348-02 x/0348-07 a.wav')], c), null);
is('the one picked before comes first, while it is there', [K.best([w(D + 'mix.wav'), w(c.target)], Object.assign({}, c, { last: D + 'mix.wav' })).why, K.best([w(D + 'other.wav')], Object.assign({}, c, { last: D + 'gone.wav' }))], ['last', null]);
is('the likeliest is at the top of the list, other versions at the end', K.inOrder([w(D + '0348-06 x.wav'), w(D + 'b.wav', 90), w(D + 'c.wav'), w(D + '0348-07 x.wav', 90)], c).map(function (x) { return x.path.slice(D.length); }), ['0348-07 x.wav', 'c.wav', 'b.wav', '0348-06 x.wav']);

is('covers: right, small, too small, not square, broken', [[3000, 3000], [2048, 2048], [800, 800], [3000, 2000], [0, 0]].map(function (s) { var r = K.coverFit(s[0], s[1], 3000); return [r.ok, r.note !== '']; }), [[true, false], [true, true], [false, true], [false, true], [false, true]]);
is('the first Mac app that knows the archive', ['0.9.0', '0.10.0', '0.11.2', '1.0', '', '99.0.0'].map(K.newEnough), [false, true, true, true, false, true]);

(async function () {
  var got = [], big = new Uint8Array(5000000).fill(65);
  function app(cmd, a) { got.push([cmd, a.op, a.name || a.into || '', a.op === 'put' ? atob(a.data).length : a.op === 'copy' ? [a.from, a.count] : 0]); return Promise.resolve(a.op === 'begin' ? 'x1' : a.op === 'end' ? { names: { 'a.wav': 'a 2.wav' } } : 1); }
  var names = await K.archive(app).save('0348 Copper Sky/0348-07', [{ name: 'a.wav', path: 'old.wav', pieces: [new Uint8Array(12), { from: 12, count: 9000000 }, new Uint8Array(1)] }, { name: 'c.jpg', blob: new Blob([big]) }], function () {});
  is('files go over in pieces, the sound of an archive WAV as a stretch the app copies itself', got.map(function (g) { return g.slice(1); }), [['begin', '0348 Copper Sky/0348-07', 0], ['put', 'a.wav', 12], ['copy', 'a.wav', [12, 9000000]], ['put', 'a.wav', 1], ['put', 'c.jpg', 4194304], ['put', 'c.jpg', 5000000 - 4194304], ['end', '', 0]]);
  is('and the names they got come back', names, { 'a.wav': 'a 2.wav' });
  var ops = [], e = await K.archive(function (cmd, a) { ops.push(a.op); return a.op === 'put' ? Promise.reject(new Error('The disk is full.')) : Promise.resolve('x1'); }).save('d', [{ name: 'c.jpg', blob: new Blob([big]) }], function () {}).catch(function (x) { return x.message; });
  is('when it goes wrong, nothing half made is left and the reason is told', [ops, e], [['begin', 'put', 'cancel'], 'The disk is full.']);
  console.log(fails ? fails + ' failed' : 'all passed');
  process.exit(fails ? 1 : 0);
})();
