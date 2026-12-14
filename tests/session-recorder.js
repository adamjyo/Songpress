/* Checks for the recorder's maths (assets/session-recorder.js): the headphone delay measurement, where a take
   starts, joining blocks, rate fitting and 16-bit conversion. Run: node tests/session-recorder.js */
'use strict';
var R = require('../assets/session-recorder.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
function near(a, b, tol) { return Math.abs(a - b) <= tol; }

// a fake recording: noise, and a click (or a sung "ta") some ms after each click time
var rate = 48000, gap = 0.75, clicks = [];
for (var k = 0; k < 8; k++) clicks.push(0.5 + k * gap);
function fake(lagMs, opts) {
  opts = opts || {};
  var d = new Float32Array(Math.ceil((0.5 + 8 * gap + 0.6) * rate)), seed = 7;
  function rnd() { seed = (seed * 16807) % 2147483647; return seed / 2147483647 - 0.5; }
  for (var i = 0; i < d.length; i++) d[i] = rnd() * (opts.noise || 0.004);
  clicks.forEach(function (t, j) {
    if (opts.miss && opts.miss.indexOf(j) >= 0) return;
    var jit = opts.jitter ? (rnd() * opts.jitter) : 0;
    var at = Math.floor((t + lagMs / 1000 + jit) * rate);
    for (var q = 0; q < rate * 0.04 && at + q < d.length; q++) d[at + q] += Math.sin(q / 6) * (opts.loud || 0.4) * Math.exp(-q / (rate * 0.01));
  });
  return d;
}
var ms = function (x) { return x === null ? null : Math.round(x * 1000); };
check('wired headphones: a few ms', near(ms(R.measureLag(fake(12), rate, clicks, gap)), 12, 2), true);
check('AirPods: about a quarter second', near(ms(R.measureLag(fake(240), rate, clicks, gap)), 240, 2), true);
check('long Bluetooth delay still inside the gap', near(ms(R.measureLag(fake(520), rate, clicks, gap)), 520, 2), true);
check('two missed clicks are fine', near(ms(R.measureLag(fake(180, { miss: [2, 5] }), rate, clicks, gap)), 180, 2), true);
check('tapping along, a little uneven, gives the middle', near(ms(R.measureLag(fake(200, { jitter: 0.02 }), rate, clicks, gap)), 200, 12), true);
check('nothing heard gives no answer', R.measureLag(fake(0, { miss: [0, 1, 2, 3, 4, 5, 6, 7] }), rate, clicks, gap), null);
check('too few heard gives no answer', R.measureLag(fake(100, { miss: [0, 1, 2, 3, 4] }), rate, clicks, gap), null);
check('quiet clicks under loud noise give no answer', R.measureLag(fake(100, { noise: 0.5, loud: 0.05 }), rate, clicks, gap), null);

check('take starts at the downbeat plus the delay', R.startIndex(10.0, 12.0, 0.25, 48000), 108000);
check('the MP3 delay is taken off too, at any rate', [R.mp3Pad(44100), R.mp3Pad(48000), R.mp3Pad(96000)], [1105, 1105, 2210]);
check('take never starts before the capture', R.startIndex(10.0, 9.0, 0, 48000), 0);

var b = [new Float32Array([1, 2, 3]), new Float32Array([4, 5]), new Float32Array([6, 7, 8, 9])];
check('join from the start', Array.from(R.join(b, 0)), [1, 2, 3, 4, 5, 6, 7, 8, 9]);
check('join from inside a later block', Array.from(R.join(b, 4)), [5, 6, 7, 8, 9]);
check('join past the end is empty', R.join(b, 20).length, 0);

check('48 kHz is kept', R.fitRate(new Float32Array(10), 48000).rate, 48000);
var f96 = R.fitRate(new Float32Array([0, 1, 1, 1, 0.5, 0.5]), 96000);
check('96 kHz is averaged down to 48', [f96.rate, Array.from(f96.data)], [48000, [0.5, 1, 0.5]]);
check('88.2 kHz becomes 44.1', R.fitRate(new Float32Array(8), 88200).rate, 44100);
check('192 kHz becomes 48', R.fitRate(new Float32Array(8), 192000).rate, 48000);

check('16-bit, clipped', Array.from(R.toInt16(new Float32Array([0, 1, -1, 2, -2, 0.5]))), [0, 32767, -32768, 32767, -32768, 16383]);
check('clock', [R.clock(0), R.clock(61500), R.clock(600000)], ['0:00', '1:01', '10:00']);
check('wireless by name or by delay', [R.looksWireless('AirPods Pro', 0), R.looksWireless('MacBook Pro Speakers', 0.01), R.looksWireless('', 0.2), R.looksWireless('Scarlett 2i2 USB', 0.005)], [true, false, true, false]);

// tracks on the timeline
var tk = { id: 1, ms: 4000, off: 1000, tin: 500, tout: 1000, rate: 44100 };
check('a trimmed track is shorter', R.trackLen(tk), 2.5);
check('it ends where its start plus its length says', R.mixEnd([tk, { ms: 1000, off: 0 }]), 3.5);
var pl = R.place(tk, 0);
check('played from the start: wait for it, then skip the MP3 delay and the trim', [pl.wait, +pl.from.toFixed(4), pl.dur], [1, +(1105 / 44100 + 0.5).toFixed(4), 2.5]);
pl = R.place(tk, 2);
check('played from the middle of it', [pl.wait, +pl.from.toFixed(4), pl.dur], [0, +(1105 / 44100 + 1.5).toFixed(4), 1.5]);
check('played from after it: nothing', R.place(tk, 3.5), null);
check('an old take with no rate counts as 48 kHz', +R.padSec(0).toFixed(5), +(1105 / 48000).toFixed(5));
var ts = [{ id: 1 }, { id: 2, mute: true }, { id: 3 }];
check('muted tracks are not heard', R.heard(ts, {}).map(function (t) { return t.id; }), [1, 3]);
check('solo plays only the soloed ones, even a muted one', R.heard(ts, { 2: 1 }).map(function (t) { return t.id; }), [2]);
check('peaks per slice', Array.from(R.peaks(new Float32Array([0.25, -0.5, 0.125, 0.75]), 2, 1)), [0.5, 0.75]);

// stems: WAV, CRC-32 and zip
check('crc32 of "123456789"', R.crc32(new Uint8Array([49,50,51,52,53,54,55,56,57])).toString(16), 'cbf43926');
var w = R.wav([new Float32Array([0, 1, -1]), new Float32Array([0.5, 0, 0])], 44100);
check('a wav has a 44-byte header and 2 bytes per sample per channel', [w.length, String.fromCharCode(w[0], w[1], w[2], w[3]), String.fromCharCode(w[8], w[9], w[10], w[11])], [44 + 12, 'RIFF', 'WAVE']);
check('full scale is 32767 and -32768', [w[48] | (w[49] << 8), (w[52] | (w[53] << 8)) - 65536], [32767, -32768]);
var z = R.zip([{ name: 'Vocal.wav', data: new Uint8Array([1, 2, 3]) }]), zl = z.reduce(function (m, p) { return m + p.length; }, 0);
check('a zip of one 3-byte file', [zl, z[0][0], z[0][1], z[z.length - 1][0], z[z.length - 1][1]], [30 + 9 + 3 + 46 + 9 + 22, 0x50, 0x4b, 0x50, 0x4b]);
var used = {};
check('stem names are safe and never twice', [R.stemName('Vocals / lead', 0, used), R.stemName('Vocals  lead', 1, used), R.stemName('', 2, used)], ['Vocals  lead', 'Vocals  lead 2', 'Track 3']);
var rg = { ms: 10000, tin: 0, tout: 0, fin: 2000, fout: 4000 };
check('a fade in rises and a fade out falls', [R.fadeAt(rg, 0), R.fadeAt(rg, 1), R.fadeAt(rg, 5), R.fadeAt(rg, 8), R.fadeAt(rg, 10)], [0, 0.5, 1, 0.5, 0]);
check('fades longer than the region are scaled to fit', R.fades({ ms: 3000, fin: 3000, fout: 3000 }), { len: 3, fin: 1.5, fout: 1.5 });
check('no fades, no gain steps', R.fadeSteps({ ms: 5000 }, 0), []);
check('fade steps from the start', R.fadeSteps(rg, 0), [[0, 0, 'set'], [2, 1, 'ramp'], [6, 1, 'set'], [10, 0, 'ramp']]);
check('fade steps from inside the fade out', R.fadeSteps(rg, 8), [[0, 0.5, 'set'], [2, 0, 'ramp']]);
var lp = { ms: 10000, tin: 2000, tout: 4000, loop: 13000, rate: 48000 }, lpa = R.padSec(48000) + 2;
check('a looped region is as long as its loop', [R.segLen(lp), R.trackLen(lp)], [4, 13]);
var pl = R.place(lp, 9);
check('a looped region plays its piece over and over', [Math.round((pl.from - lpa) * 1000), Math.round(pl.dur * 1000), Math.round((pl.loop.b - pl.loop.a) * 1000)], [1000, 4000, 4000]);
check('a loop shorter than its piece does nothing', [R.trackLen({ ms: 5000, loop: 2000 }), R.place({ ms: 5000, loop: 2000 }, 0).loop], [5, null]);
console.log(bad ? bad + ' of ' + n + ' checks failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
