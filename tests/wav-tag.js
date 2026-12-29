/* A WAV with a version's details put in (assets/wav-tag.js): the sound stays byte for byte, old details go, and the pieces make a sound WAV.
   Run: node tests/wav-tag.js */
'use strict';
var W = require('../assets/wav-tag.js'), fails = 0;
function ok(what, pass, got) { if (!pass) fails++; console.log((pass ? 'ok   ' : 'FAIL ') + what + (pass || got === undefined ? '' : '  got ' + JSON.stringify(got))); }
function chunk(id, body, says) { var h = Buffer.alloc(8); h.write(id, 0, 'latin1'); h.writeUInt32LE(says === undefined ? body.length : says, 4); return Buffer.concat([h, body, Buffer.alloc(body.length & 1)]); }
function wav(chunks) { var b = Buffer.concat(chunks), h = Buffer.alloc(12); h.write('RIFF', 0); h.writeUInt32LE(b.length + 4, 4); h.write('WAVE', 8); return Buffer.concat([h, b]); }
var fmt = Buffer.alloc(16); fmt.writeUInt16LE(1, 0); fmt.writeUInt16LE(2, 2); fmt.writeUInt32LE(48000, 4); fmt.writeUInt32LE(288000, 8); fmt.writeUInt16LE(6, 12); fmt.writeUInt16LE(24, 14);
var sound = Buffer.alloc(288001); for (var i = 0; i < sound.length; i++) sound[i] = i * 7 % 251; // an odd length, so a byte of padding follows
function source(b, log) { return { size: b.length, read: function (from, n) { if (log) log.push(n); return Promise.resolve(new Uint8Array(b.subarray(from, from + n))); } }; }
function join(b, pieces) { return Buffer.concat(pieces.map(function (p) { return p.count ? b.subarray(p.from, p.from + p.count) : Buffer.from(p); })); }
function read(b) { var o = [], p = 12; while (p + 8 <= b.length) { var n = b.readUInt32LE(p + 4); o.push([b.toString('latin1', p, p + 4), b.subarray(p + 8, p + 8 + n)]); p += 8 + n + (n & 1); } return { chunks: o, end: p, says: b.readUInt32LE(4) + 8 }; }
var add = { info: { INAM: 'Rést Awhile', IART: 'The Lanterns' }, tag: Buffer.from('ID3 new').toString('base64') };
var old = wav([chunk('fmt ', fmt), chunk('LIST', Buffer.from('INFOINAM\x04\0\0\0old\0', 'latin1')), chunk('cue ', Buffer.alloc(4)), chunk('data', sound), chunk('id3 ', Buffer.from('ID3 old!')), chunk('LIST', Buffer.from('adtlkeep'))]);

(async function () {
  var log = [], w = await W.look(source(old, log));
  ok('it says how long the WAV is, and its quality', w.seconds > 1 && w.seconds < 1.001 && w.rate === 48000 && w.bits === 24 && w.channels === 2, w);
  ok('without reading the sound', log.every(function (n) { return n <= 32; }), log);
  var r = read(join(old, await W.tag(source(old), add)));
  ok('the old details go, the new ones come last, everything else stays in order', r.chunks.map(function (c) { return c[0]; }).join() === 'fmt ,cue ,data,LIST,LIST,id3 ', r.chunks.map(function (c) { return c[0]; }));
  ok('the sound is the same, byte for byte', r.chunks[2][1].equals(sound));
  ok('the new details are in it', r.chunks[4][1].toString('utf8').indexOf('Rést Awhile\0') > 0 && r.chunks[5][1].toString() === 'ID3 new');
  ok('and the file says its own length', r.says === r.end, [r.says, r.end]);
  var cut = wav([chunk('fmt ', fmt), chunk('data', sound.subarray(0, 600), 4294967295)]);
  r = read(join(cut, await W.tag(source(cut), add)));
  ok('a recording that was cut off gets its real length', r.chunks[1][1].equals(sound.subarray(0, 600)) && r.chunks.length === 4 && r.says === r.end, r.chunks.length);
  for (var bad of [Buffer.from('ID3 this is an MP3 file'), Buffer.alloc(0), wav([chunk('fmt ', fmt)])]) ok('no WAV, no answer', await W.look(source(bad)).then(function () { return false; }, function (e) { return /could not be read/.test(e.message); }));
  var f = new Blob([old]); f.name = 'a.wav';
  ok('a file you dropped comes out the same way', Buffer.from(await W.blob(f, await W.tag(W.file(f), add)).arrayBuffer()).equals(join(old, await W.tag(source(old), add))));
  console.log(fails ? fails + ' failed' : 'all passed');
  process.exit(fails ? 1 : 0);
})();
