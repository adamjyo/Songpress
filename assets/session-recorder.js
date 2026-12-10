/* SongPress session recorder: records one input (or one channel of an audio interface) in the browser, with a
   click and a count-in, and saves each take as an MP3 in the Media Library, kept with the session.

   Headphone delay. What you hear in headphones is late, and what the mic hears reaches the page late too. With
   wired headphones on a computer that is a few milliseconds; with AirPods or other Bluetooth headphones it is
   often 150 to 300 ms, so a take played back would sit behind the beat. The browser's own guess (outputLatency +
   input latency) is used until the delay is measured: the page plays clicks, the mic hears them (an AirPod held
   to the mic, or you tapping along), and the middle of the measured gaps is kept for that input and output.
   Each take is then started that much later in the recording, so it lines up with the click you heard.

   The maths is in SPRec (no page needed) so tests/session-merge.js can check it under Node. */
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

  var api = { mp3Pad: mp3Pad, median: median, measureLag: measureLag, startIndex: startIndex, join: join, fitRate: fitRate, toInt16: toInt16, clock: clock, looksWireless: looksWireless };
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }
  root.SPRecMath = api;

  /* ---------- the page ---------- */

  var C = root.SP_SS;
  if (!C || !C.rec || typeof document === 'undefined') return;
  var R = C.rec, I = R.i || {};
  var $ = function (id) { return document.getElementById(id); };
  var box = $('spr');
  if (!box) return;
  var inSel = $('spr-in'), chSel = $('spr-ch'), chWrap = $('spr-chwrap'), lvl = $('spr-lvl'), clip = $('spr-clip'), go = $('spr-go'), time = $('spr-time');
  var bpmIn = $('spr-bpm'), clickBox = $('spr-click'), countSel = $('spr-count'), lagOut = $('spr-lag'), lagBtn = $('spr-measure'), cal = $('spr-cal'), calGo = $('spr-calgo');
  var calRead = $('spr-calread'), lagIn = $('spr-lagms'), sayEl = $('spr-say'), list = $('spr-takes'), onBtn = $('spr-on'), nameIn = $('spr-name');
  var AC = root.AudioContext || root.webkitAudioContext;

  var ac = null, stream = null, src = null, split = null, pick = null, an = null, cap = null, capMode = '';
  var blocks = [], capStart = 0, capRate = 48000, wantCap = false, onBlock = null;
  var recording = false, busy = false, downbeat = 0, clickTimer = 0, nextClick = 0, beatLen = 0.5, tickT = 0, recLag = 0;
  var meterOn = false, peakHold = 0, clipAt = 0, wake = null, pending = null, takes = [], takesJson = '';
  var outLabel = '';

  function say(t, bad) { if (!sayEl) return; sayEl.textContent = t || ''; sayEl.classList.toggle('bad', !!bad); }
  function store(k, v) { try { if (v == null) localStorage.removeItem(k); else localStorage.setItem(k, String(v)); } catch (e) {} }
  function load(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }

  if (!AC || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    box.classList.add('off');
    say(I.nomic, true);
    go.disabled = true;
    if (onBtn) onBtn.disabled = true;
  }

  /* settings kept on this device */
  var saved = { dev: load('sp_rec_dev') || '', ch: parseInt(load('sp_rec_ch') || '0', 10) || 0, bpm: parseInt(load('sp_rec_bpm') || '', 10), click: load('sp_rec_click'), count: load('sp_rec_count') };
  if (saved.bpm >= 30 && saved.bpm <= 300) bpmIn.value = saved.bpm;
  if (saved.click !== null) clickBox.checked = saved.click === '1';
  if (saved.count !== null) countSel.value = saved.count;
  bpmIn.addEventListener('change', function () { var b = Math.max(30, Math.min(300, parseInt(bpmIn.value, 10) || 90)); bpmIn.value = b; store('sp_rec_bpm', b); });
  clickBox.addEventListener('change', function () { store('sp_rec_click', clickBox.checked ? '1' : '0'); });
  countSel.addEventListener('change', function () { store('sp_rec_count', countSel.value); });

  /* ---------- the delay ---------- */

  function route() { return (inSel.value || 'default') + '|' + (outLabel || 'default'); }
  function guessLag() {
    var out = ac ? (ac.outputLatency || 0) + (ac.baseLatency || 0) : 0;
    var inl = 0;
    try { var st = stream && stream.getAudioTracks()[0].getSettings(); inl = st && st.latency ? st.latency : 0; } catch (e) {}
    return out + inl;
  }
  function measured() { var v = load('sp_rec_lag:' + route()); return v === null || v === '' ? null : Math.max(0, Math.min(2000, parseInt(v, 10) || 0)); }
  function lagSec() { var m = measured(); return m === null ? guessLag() : m / 1000; }
  function paintLag() {
    var m = measured(), ms = Math.round(lagSec() * 1000);
    lagOut.textContent = ms + ' ms';
    lagOut.title = m === null ? I.guessed : I.measured;
    lagOut.classList.toggle('guess', m === null);
    if (lagIn && document.activeElement !== lagIn) lagIn.value = m === null ? '' : m;
    var warn = m === null && looksWireless(outLabel, ac && ac.outputLatency);
    box.classList.toggle('needlag', warn);
    if (warn && !recording) say(I.btwarn);
  }
  function setMeasured(ms) {
    store('sp_rec_lag:' + route(), ms == null ? null : Math.round(ms));
    paintLag();
  }
  if (lagIn) lagIn.addEventListener('change', function () {
    var v = lagIn.value.trim();
    setMeasured(v === '' ? null : Math.max(0, Math.min(2000, parseInt(v, 10) || 0)));
  });
  lagBtn.addEventListener('click', function () { cal.hidden = !cal.hidden; lagBtn.setAttribute('aria-expanded', cal.hidden ? 'false' : 'true'); });

  /* ---------- the input ---------- */

  function listInputs() {
    if (!navigator.mediaDevices.enumerateDevices) return Promise.resolve();
    return navigator.mediaDevices.enumerateDevices().then(function (ds) {
      var keep = inSel.value || saved.dev;
      inSel.textContent = '';
      var n = 0;
      ds.forEach(function (d) {
        if (d.kind === 'audiooutput' && (d.deviceId === 'default' || !outLabel)) outLabel = (d.label || '').replace(/^Default - /, '');
        if (d.kind !== 'audioinput' || d.deviceId === 'communications') return;
        var o = el('option', '', d.label || (I.input + ' ' + (++n)));
        o.value = d.deviceId;
        inSel.appendChild(o);
      });
      if (!inSel.options.length) { var o = el('option', '', I.defmic); o.value = ''; inSel.appendChild(o); }
      if (keep && Array.prototype.some.call(inSel.options, function (o) { return o.value === keep; })) inSel.value = keep;
      paintLag();
    }).catch(function () {});
  }

  function channels() {
    var n = 1;
    try { var st = stream.getAudioTracks()[0].getSettings(); n = st.channelCount || 1; } catch (e) {}
    if (src && src.channelCount > n) n = src.channelCount;
    return Math.max(1, Math.min(32, n));
  }

  function paintChannels() {
    var n = channels();
    chSel.textContent = '';
    for (var i = 0; i < n; i++) { var o = el('option', '', I.channel + ' ' + (i + 1)); o.value = i; chSel.appendChild(o); }
    chSel.value = Math.min(saved.ch, n - 1);
    if (chWrap) chWrap.hidden = n < 2;
  }

  var workletCode = 'registerProcessor("sp-cap",class extends AudioWorkletProcessor{process(i){var c=i[0]&&i[0][0];if(c)this.port.postMessage({t:currentTime,d:c.slice(0)});return true}})';

  function graph() {
    if (src) { try { src.disconnect(); } catch (e) {} }
    if (split) { try { split.disconnect(); } catch (e) {} }
    src = ac.createMediaStreamSource(stream);
    var n = channels();
    pick = ac.createGain();
    if (n > 1) {
      split = ac.createChannelSplitter(n);
      src.connect(split);
      split.connect(pick, Math.min(parseInt(chSel.value, 10) || 0, n - 1), 0);
    } else {
      split = null;
      src.connect(pick);
    }
    pick.channelCount = 1;
    pick.channelCountMode = 'explicit';
    pick.channelInterpretation = 'speakers';
    if (!an) { an = ac.createAnalyser(); an.fftSize = 1024; }
    pick.connect(an);
    if (cap) pick.connect(cap);
  }

  /* Every block of the picked channel, with the audio clock time of its first sample. A worklet where the browser
     has one; the older ScriptProcessor otherwise. Neither is connected to the speakers. */
  function capture() {
    if (cap) return Promise.resolve();
    var sink = ac.createGain();
    sink.gain.value = 0;
    sink.connect(ac.destination);
    var take = function (t, d) { if (wantCap) { if (!blocks.length) capStart = t; blocks.push(d); } if (onBlock) onBlock(t, d); };
    var old = function () {
      var sp = ac.createScriptProcessor(4096, 1, 1);
      sp.onaudioprocess = function (e) {
        var d = new Float32Array(e.inputBuffer.getChannelData(0));
        var t = (typeof e.playbackTime === 'number' ? e.playbackTime : ac.currentTime) - d.length / ac.sampleRate;
        take(t, d);
      };
      sp.connect(sink);
      cap = sp; capMode = 'script';
    };
    if (!ac.audioWorklet || !root.AudioWorkletNode || !root.Blob || !root.URL) { old(); pick.connect(cap); return Promise.resolve(); }
    var u = URL.createObjectURL(new Blob([workletCode], { type: 'application/javascript' }));
    return ac.audioWorklet.addModule(u).then(function () {
      var w = new AudioWorkletNode(ac, 'sp-cap', { numberOfInputs: 1, numberOfOutputs: 1, channelCount: 1, channelCountMode: 'explicit' });
      w.port.onmessage = function (e) { take(e.data.t, e.data.d); };
      w.connect(sink);
      cap = w; capMode = 'worklet';
    }).catch(old).then(function () { pick.connect(cap); });
  }

  function openInput() {
    if (!ac) {
      ac = new AC({ latencyHint: 'interactive' });
      capRate = ac.sampleRate;
    }
    var dev = inSel.value || saved.dev;
    var audio = { echoCancellation: false, noiseSuppression: false, autoGainControl: false, channelCount: { ideal: 32 } };
    if (dev) audio.deviceId = { exact: dev };
    if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
    return ac.resume().then(function () {
      return navigator.mediaDevices.getUserMedia({ audio: audio }).catch(function (e) {
        if (dev && e && (e.name === 'OverconstrainedError' || e.name === 'NotFoundError')) { delete audio.deviceId; return navigator.mediaDevices.getUserMedia({ audio: audio }); }
        throw e;
      });
    }).then(function (s) {
      stream = s;
      var tr = s.getAudioTracks()[0];
      if (tr && tr.getSettings && tr.getSettings().deviceId) saved.dev = tr.getSettings().deviceId;
      return listInputs();
    }).then(function () {
      if (saved.dev && Array.prototype.some.call(inSel.options, function (o) { return o.value === saved.dev; })) inSel.value = saved.dev;
      else if (inSel.selectedIndex < 0 && inSel.options.length) inSel.selectedIndex = 0;
      paintChannels();
      graph();
      return capture();
    }).then(function () {
      box.classList.add('live');
      if (onBtn) onBtn.textContent = I.inputon;
      meter();
      paintLag();
      if (!measured() && !recording) say(looksWireless(outLabel, ac.outputLatency) ? I.btwarn : I.ready);
    }).catch(function (e) {
      say((e && e.name === 'NotAllowedError') ? I.denied : (I.nomic + (e && e.message ? ' (' + e.message + ')' : '')), true);
      throw e;
    });
  }

  inSel.addEventListener('change', function () { store('sp_rec_dev', inSel.value); saved.dev = inSel.value; if (stream && !recording) openInput().catch(function () {}); });
  chSel.addEventListener('change', function () { saved.ch = parseInt(chSel.value, 10) || 0; store('sp_rec_ch', saved.ch); if (stream) graph(); });
  if (onBtn) onBtn.addEventListener('click', function () { if (!stream) openInput().catch(function () {}); });
  if (navigator.mediaDevices.addEventListener) navigator.mediaDevices.addEventListener('devicechange', function () { if (stream) listInputs(); });
  // Chrome remembers the permission: list the inputs by name straight away
  if (navigator.permissions && navigator.permissions.query) {
    navigator.permissions.query({ name: 'microphone' }).then(function (p) { if (p.state === 'granted') listInputs(); }).catch(function () {});
  }

  /* ---------- meter ---------- */

  var mbuf = null;
  function meter() {
    if (meterOn) return;
    meterOn = true;
    mbuf = new Float32Array(an.fftSize);
    (function frame() {
      if (!stream) { meterOn = false; return; }
      an.getFloatTimeDomainData(mbuf);
      var pk = 0;
      for (var i = 0; i < mbuf.length; i++) { var v = Math.abs(mbuf[i]); if (v > pk) pk = v; }
      peakHold = Math.max(pk, peakHold * 0.92);
      var db = peakHold > 0 ? 20 * Math.log(peakHold) / Math.LN10 : -60;
      lvl.style.width = Math.max(0, Math.min(100, (db + 60) / 60 * 100)) + '%';
      lvl.className = db > -3 ? 'hot' : (db > -12 ? 'warm' : '');
      if (pk > 0.98) clipAt = Date.now();
      if (clip) clip.hidden = Date.now() - clipAt > 1500;
      requestAnimationFrame(frame);
    })();
  }

  /* ---------- click ---------- */

  function tick(at, strong) {
    var o = ac.createOscillator(), g = ac.createGain();
    o.type = 'square';
    o.frequency.value = strong ? 1320 : 880;
    g.gain.setValueAtTime(0.0001, at);
    g.gain.exponentialRampToValueAtTime(strong ? 0.5 : 0.32, at + 0.003);
    g.gain.exponentialRampToValueAtTime(0.0001, at + 0.05);
    o.connect(g);
    g.connect(ac.destination);
    o.start(at);
    o.stop(at + 0.06);
  }
  function startClicks(from, beats, keepGoing) {
    nextClick = from;
    var n = 0;
    var plan = function () {
      while (nextClick < ac.currentTime + 0.2) {
        if (!keepGoing && n >= beats) return;
        tick(nextClick, n % 4 === 0);
        nextClick += beatLen;
        n++;
      }
    };
    plan();
    clickTimer = setInterval(plan, 50);
  }
  function stopClicks() { if (clickTimer) clearInterval(clickTimer); clickTimer = 0; }

  /* ---------- measure the delay ---------- */

  calGo.addEventListener('click', function () {
    if (busy || recording) return;
    busy = true;
    calGo.disabled = true;
    calRead.textContent = I.listening;
    (stream ? Promise.resolve() : openInput()).then(function () {
      var gap = 0.75, clicks = [], got = [], t0 = ac.currentTime + 0.4;
      for (var k = 0; k < 8; k++) clicks.push(0.5 + k * gap);
      var first = 0;
      onBlock = function (t, d) { if (t >= t0 - 0.05) { if (!got.length) first = t; got.push(d); } };
      clicks.forEach(function (c, k) { tick(t0 + c, k === 0); });
      return new Promise(function (done) { setTimeout(done, (0.5 + 8 * gap + 0.6) * 1000); }).then(function () {
        onBlock = null;
        var data = join(got, 0), off = t0 - first;
        var lag = measureLag(data, ac.sampleRate, clicks.map(function (c) { return c + off; }), gap);
        if (lag === null) { calRead.textContent = I.calfail; return; }
        setMeasured(lag * 1000);
        calRead.textContent = I.calok.replace('%s', Math.round(lag * 1000));
        say('');
      });
    }).catch(function () { calRead.textContent = I.denied; }).then(function () { busy = false; calGo.disabled = false; onBlock = null; });
  });

  /* ---------- record ---------- */

  function paintGo() {
    go.textContent = recording ? I.stop : (busy ? I.working : I.record);
    go.classList.toggle('on', recording);
    go.disabled = busy && !recording;
    box.classList.toggle('rec', recording);
  }
  function holdAwake(on) {
    if (on && navigator.wakeLock && navigator.wakeLock.request) navigator.wakeLock.request('screen').then(function (w) { wake = w; }).catch(function () {});
    if (!on && wake) { try { wake.release(); } catch (e) {} wake = null; }
  }

  function start() {
    busy = true;
    paintGo();
    (stream ? ac.resume() : openInput()).then(function () {
      var bpm = Math.max(30, Math.min(300, parseInt(bpmIn.value, 10) || 90));
      beatLen = 60 / bpm;
      var count = (parseInt(countSel.value, 10) || 0) * 4;
      recLag = lagSec();
      blocks = [];
      wantCap = true;
      var t0 = ac.currentTime + 0.15;
      downbeat = t0 + count * beatLen;
      if (clickBox.checked) startClicks(t0, 0, true);
      else if (count) startClicks(t0, count, false);
      recording = true;
      busy = false;
      holdAwake(true);
      paintGo();
      say(count ? I.counting : I.recording);
      var limit = R.maxmin * 60;
      tickT = setInterval(function () {
        var s = ac.currentTime - downbeat;
        time.textContent = s < 0 ? '-' + Math.ceil(-s / beatLen) : clock(s * 1000);
        if (s >= 0 && sayEl.textContent === I.counting) say(I.recording);
        if (s > limit) stop();
      }, 100);
    }).catch(function () { busy = false; paintGo(); });
  }

  function stop() {
    if (!recording) return;
    recording = false;
    wantCap = false;
    stopClicks();
    clearInterval(tickT);
    holdAwake(false);
    var from = startIndex(capStart, downbeat, recLag, capRate);
    var data = join(blocks, from);
    blocks = [];
    if (data.length < capRate * 0.3) { say(I.tooshort, true); paintGo(); return; }
    var ms = Math.round(data.length / capRate * 1000);
    busy = true;
    paintGo();
    say(I.encoding);
    encode(data, capRate).then(function (mp3) {
      pending = { blob: mp3, ms: ms, lag: Math.round(recLag * 1000), bpm: clickBox.checked ? parseInt(bpmIn.value, 10) || 0 : 0, name: nameIn ? nameIn.value.trim() : '' };
      return send();
    }).catch(function (e) { say((e && e.message) || I.encfail, true); busy = false; paintGo(); });
  }

  go.addEventListener('click', function () { if (recording) stop(); else if (!busy) start(); });
  document.addEventListener('keydown', function (e) { // R starts and stops, when not typing
    if ((e.key === 'r' || e.key === 'R') && !e.metaKey && !e.ctrlKey && !e.altKey && !/^(INPUT|TEXTAREA|SELECT)$/.test((e.target || {}).tagName || '') && !(e.target && e.target.isContentEditable)) {
      e.preventDefault();
      go.click();
    }
  });

  /* MP3, mono, in slices so the page keeps drawing. */
  function encode(f, rate) {
    if (!root.lamejs || !root.lamejs.Mp3Encoder) return Promise.reject(new Error(I.encfail));
    var fit = fitRate(f, rate);
    var pcm = toInt16(fit.data);
    var enc = new root.lamejs.Mp3Encoder(1, fit.rate, R.kbps || 192);
    var parts = [], at = 0, step = 1152 * 64;
    return new Promise(function (done) {
      (function slice() {
        var end = Math.min(pcm.length, at + step);
        for (var i = at; i < end; i += 1152) {
          var b = enc.encodeBuffer(pcm.subarray(i, Math.min(end, i + 1152)));
          if (b.length) parts.push(b);
        }
        at = end;
        if (at < pcm.length) { say(I.encoding + ' ' + Math.round(at / pcm.length * 100) + '%'); setTimeout(slice, 0); return; }
        var last = enc.flush();
        if (last.length) parts.push(last);
        done(new Blob(parts, { type: 'audio/mpeg' }));
      })();
    });
  }

  function form(url, fd) {
    return fetch(url, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) {
      return r.text().then(function (t) { var j = null; try { j = JSON.parse(t); } catch (e) {} return { r: r, j: j }; });
    });
  }
  function send() {
    if (!pending) return Promise.resolve();
    if (R.max && pending.blob.size > R.max) {
      busy = false; paintGo();
      say(I.toobig.replace('%s', R.maxtext), true);
      keepLocal();
      return Promise.resolve();
    }
    var fd = new FormData();
    fd.append('action', 'songpress_session_live');
    fd.append('n', C.n);
    fd.append('id', String(C.id));
    fd.append('op', 'take');
    fd.append('name', pending.name);
    fd.append('ms', String(pending.ms));
    fd.append('lag', String(pending.lag));
    fd.append('bpm', String(pending.bpm));
    fd.append('file', pending.blob, 'take.mp3');
    say(I.uploading);
    return form(C.ajax, fd).then(function (x) {
      if (!x.j && C.alt && (x.r.status === 400 || x.r.status === 403 || x.r.status === 404)) return form(C.alt, fd);
      return x;
    }).then(function (x) {
      busy = false; paintGo();
      if (!x.j || !x.j.ok) { say((x.j && x.j.error) || I.upfail, true); keepLocal(); return; }
      pending = null;
      var k = $('spr-keep'); if (k) k.remove();
      if (nameIn) nameIn.value = '';
      say(I.saved.replace('%s', x.j.take.name));
      takes.push(x.j.take);
      paintTakes();
      if (root.SPLive) root.SPLive.pullSoon();
    }).catch(function () { busy = false; paintGo(); say(I.upfail, true); keepLocal(); });
  }
  /* When the take could not be saved, it stays on the page: try again, or download it. */
  function keepLocal() {
    var k = $('spr-keep');
    if (k) k.remove();
    if (!pending) return;
    k = el('div', 'spr-keep');
    k.id = 'spr-keep';
    var again = el('button', 'spe-btn', I.retry);
    again.type = 'button';
    again.addEventListener('click', function () { busy = true; paintGo(); send(); });
    var a = el('a', 'spe-btn', I.download);
    a.href = URL.createObjectURL(pending.blob);
    a.download = 'take-' + new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-') + '.mp3';
    k.appendChild(again);
    k.appendChild(a);
    box.insertBefore(k, list);
  }

  /* ---------- takes ---------- */

  function act(data) {
    return root.SPLive ? root.SPLive.post(data) : Promise.reject(new Error('offline'));
  }
  function paintTakes() {
    list.textContent = '';
    if (!takes.length) { list.appendChild(el('p', 'spe-help', I.notakes)); return; }
    takes.slice().reverse().forEach(function (t) {
      var row = el('div', 'spr-take');
      var col = root.SPMerge && root.SPMerge.color ? root.SPMerge.color(t.key) : '';
      var dot = el('i', 'spr-dot');
      if (col) dot.style.background = col;
      row.appendChild(dot);
      var mine = t.mine || C.full;
      var nm;
      if (mine) {
        nm = el('input', 'spr-tname');
        nm.value = t.name;
        nm.setAttribute('aria-label', I.takename);
        nm.addEventListener('change', function () {
          var v = nm.value.trim();
          if (!v) { nm.value = t.name; return; }
          act({ op: 'take_name', take: t.id, name: v }).then(function (j) { if (j.ok) t.name = v; else { say(j.error || '', true); nm.value = t.name; } }).catch(function () { say(I.upfail, true); });
        });
      } else nm = el('b', 'spr-tname', t.name);
      row.appendChild(nm);
      var meta = el('small', 'spr-tmeta', t.who + ' · ' + clock(t.ms) + (t.bpm ? ' · ' + t.bpm + ' bpm' : '') + (t.lag ? ' · ' + I.lagged.replace('%s', t.lag) : ''));
      row.appendChild(meta);
      var au = el('audio');
      au.controls = true;
      au.preload = 'none';
      au.setAttribute('playsinline', '');
      au.src = t.url;
      row.appendChild(au);
      if (mine) {
        var del = el('button', 'spe-btn spr-del', I.del);
        del.type = 'button';
        del.addEventListener('click', function () {
          if (!root.confirm(I.delask.replace('%s', t.name))) return;
          act({ op: 'take_del', take: t.id }).then(function (j) {
            if (!j.ok) { say(j.error || '', true); return; }
            takes = takes.filter(function (x) { return x.id !== t.id; });
            takesJson = '';
            paintTakes();
          }).catch(function () { say(I.upfail, true); });
        });
        row.appendChild(del);
      }
      list.appendChild(row);
    });
  }

  root.SPRec = {
    busy: function () { return recording; },
    takes: function (l) {
      var j = JSON.stringify(l || []);
      if (j === takesJson || document.activeElement && document.activeElement.classList.contains('spr-tname')) return;
      var playing = Array.prototype.some.call(list.querySelectorAll('audio'), function (a) { return !a.paused; });
      if (playing && takesJson) return; // a take is playing: redraw later
      takesJson = j;
      takes = l || [];
      paintTakes();
    }
  };
  takes = R.takes || [];
  takesJson = JSON.stringify(takes);
  paintTakes();
  paintGo();
  paintLag();
  window.addEventListener('beforeunload', function (e) { if (recording || pending) { e.preventDefault(); e.returnValue = ''; } });
})(typeof window !== 'undefined' ? window : this);
