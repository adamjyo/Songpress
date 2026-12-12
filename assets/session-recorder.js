/* SongPress session recording maths, shared by the DAW (session-daw.js) and checked under Node by
   tests/session-recorder.js: no page needed.

   Headphone delay. What you hear in headphones is late, and what the mic hears reaches the page late too. With
   wired headphones on a computer that is a few milliseconds; with AirPods or other Bluetooth headphones it is
   often 150 to 300 ms, so a take played back would sit behind the beat. The browser's own guess (outputLatency +
   input latency) is used until the delay is measured: the page plays clicks, the mic hears them (an AirPod held
   to the mic, or you tapping along), and the middle of the measured gaps is kept for that input and output.
   Each take is then started that much later in the recording, so it lines up with the click you heard. */
(function (root) {
  'use strict';

  /* ---------- pure helpers ---------- */

  function median(a) {
    if (!a.length) return null;
    var s = a.slice().sort(function (x, y) { return x - y; });
    return s.length % 2 ? s[(s.length - 1) / 2] : (s[s.length / 2 - 1] + s[s.length / 2]) / 2;
  }

  /* Seconds from each click to where the sound that follows it starts (the first sample at half the loudest one
     before the next click), from a mono recording that started at t=0. Clicks the mic did not clearly hear are
     left out. null when fewer than 4 were heard or the gaps disagree, which means it picked up noise. */
  function measureLag(data, rate, clicks, gap) {
    var hits = [], floor = 0, n = 0, i;
    for (i = 0; i < Math.min(data.length, Math.floor(clicks[0] * rate)); i++) { floor = Math.max(floor, Math.abs(data[i])); n++; }
    clicks.forEach(function (t) {
      var from = Math.max(0, Math.floor(t * rate)), to = Math.min(data.length, from + Math.floor((gap - 0.05) * rate));
      var peak = 0, j;
      for (j = from; j < to; j++) { var v = Math.abs(data[j]); if (v > peak) peak = v; }
      if (peak < Math.max(0.02, floor * 3)) return;
      for (j = from; j < to; j++) if (Math.abs(data[j]) >= peak * 0.5) break;
      hits.push((j - from) / rate);
    });
    if (hits.length < 4) return null;
    var m = median(hits);
    var near = hits.filter(function (h) { return Math.abs(h - m) <= 0.03; });
    if (near.length < Math.ceil(hits.length * 0.6)) return null;
    return Math.max(0, median(near));
  }

  /* An MP3 plays back about 1105 samples (23 ms) late: the encoder's and the decoder's delay. Cutting that off
     the front would cut the first beat, so the take keeps it and whatever lines takes up on a timeline starts
     each one that much into the file. In samples of the capture rate, which may be a multiple of the MP3's. */
  var MP3_PAD = 1105;
  function mp3Pad(rate) { var k = 1; while (rate / k > 48000) k++; return MP3_PAD * k; }

  /* Where a take starts in what was captured: the downbeat after the count-in plus the delay. */
  function startIndex(captureStart, downbeat, lag, rate) {
    return Math.max(0, Math.round((downbeat + lag - captureStart) * rate));
  }

  /* One Float32Array from the captured blocks, from sample `from` on. */
  function join(blocks, from) {
    var total = 0, i;
    for (i = 0; i < blocks.length; i++) total += blocks[i].length;
    var out = new Float32Array(Math.max(0, total - from)), at = 0, skip = from;
    for (i = 0; i < blocks.length; i++) {
      var b = blocks[i];
      if (skip >= b.length) { skip -= b.length; continue; }
      out.set(skip ? b.subarray(skip) : b, at);
      at += b.length - skip;
      skip = 0;
    }
    return out;
  }

  /* MP3 allows 48 kHz at most. Interfaces at 88.2 or 96 kHz are averaged down by a whole number. */
  function fitRate(data, rate) {
    var k = 1;
    while (rate / k > 48000) k++;
    if (k === 1) return { data: data, rate: rate };
    var out = new Float32Array(Math.floor(data.length / k));
    for (var i = 0; i < out.length; i++) {
      var s = 0;
      for (var j = 0; j < k; j++) s += data[i * k + j];
      out[i] = s / k;
    }
    return { data: out, rate: rate / k };
  }

  function toInt16(f) {
    var out = new Int16Array(f.length);
    for (var i = 0; i < f.length; i++) {
      var v = f[i] < -1 ? -1 : (f[i] > 1 ? 1 : f[i]);
      out[i] = v < 0 ? v * 0x8000 : v * 0x7fff;
    }
    return out;
  }

  function clock(ms) {
    var s = Math.floor(ms / 1000);
    return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2);
  }

  /* Is this output probably Bluetooth? Only Chrome and Edge name the output; anything else is a guess from the
     browser's reported delay. */
  function looksWireless(label, outLat) {
    return /airpod|bluetooth|beats|buds|wireless|\bbt\b|headset|jabra|bose|sony wh|wf-/i.test(label || '') || (outLat || 0) > 0.09;
  }

  /* ---------- tracks on the timeline (times in seconds, take fields in ms) ---------- */

  function padSec(rate) { return MP3_PAD / (rate || 48000); }
  function trackLen(t) { return Math.max(0, (t.ms || 0) - (t.tin || 0) - (t.tout || 0)) / 1000; }
  function trackEnd(t) { return (t.off || 0) / 1000 + trackLen(t); }
  function mixEnd(ts) { return ts.reduce(function (m, t) { return Math.max(m, trackEnd(t)); }, 0); }

  /* Which tracks sound: not muted, and when any are soloed only those. */
  function heard(ts, solo) {
    var any = ts.some(function (t) { return solo[t.id]; });
    return ts.filter(function (t) { return any ? !!solo[t.id] : !t.mute; });
  }

  /* Playing from timeline position p: how long to wait, where in the file to start (past the MP3's own delay and
     the trimmed start), and for how long. null when the track is over by then. */
  function place(t, p) {
    var start = (t.off || 0) / 1000, len = trackLen(t), skip = Math.max(0, p - start);
    if (len <= 0 || start + len <= p) return null;
    return { wait: Math.max(0, start - p), from: padSec(t.rate) + (t.tin || 0) / 1000 + skip, dur: len - skip };
  }

  /* Loudest sample in each `per` seconds of a channel, for drawing. */
  function peaks(data, rate, per) {
    var step = Math.max(1, Math.round(rate * per)), out = new Float32Array(Math.ceil(data.length / step));
    for (var i = 0; i < out.length; i++) {
      var m = 0, e = Math.min(data.length, (i + 1) * step);
      for (var j = i * step; j < e; j++) { var v = data[j] < 0 ? -data[j] : data[j]; if (v > m) m = v; }
      out[i] = m;
    }
    return out;
  }

  var api = { padSec: padSec, trackLen: trackLen, mixEnd: mixEnd, heard: heard, place: place, peaks: peaks, mp3Pad: mp3Pad, median: median, measureLag: measureLag, startIndex: startIndex, join: join, fitRate: fitRate, toInt16: toInt16, clock: clock, looksWireless: looksWireless };
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }
  root.SPRecMath = api;
})(typeof window !== 'undefined' ? window : this);
