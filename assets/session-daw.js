/* SongPress session DAW: tracks stacked as lanes, each with its regions (takes) on a bars-and-beats timeline, a
   transport (play, stop, record, loop, click, count-in, tempo, time signature), a mixer, and recording from any
   input onto the armed tracks (each from its own input on the interface), lined up for headphone delay (AirPods and other Bluetooth headphones).

   Everyone in the session shares the tracks, the regions and the mix: changes go to the server (op=track_*, take_*)
   and come back to the others with the next pull. Arming, solo, the playhead, zoom, snap and the loop are each
   person's own. The maths is in session-recorder.js (SPRecMath), which tests/session-recorder.js checks. */
(function (root) {
  'use strict';
  var C = root.SP_SS, X = root.SPRecMath;
  if (!C || !C.rec || !X || typeof document === 'undefined') return;
  var R = C.rec, I = R.i || {};
  var $ = function (id) { return document.getElementById(id); };
  var box = $('spr');
  if (!box) return;
  var measureLag = X.measureLag, join = X.join, fitRate = X.fitRate, toInt16 = X.toInt16, clock = X.clock, looksWireless = X.looksWireless;
  var startIndex = X.startIndex, trackLen = X.trackLen, place = X.place, peaks = X.peaks, padSec = X.padSec;

  var inSel = $('spr-in'), lvl = $('spr-lvl'), clip = $('spr-clip');
  var lagOut = $('spr-lag'), lagBtn = $('spr-measure'), cal = $('spr-cal'), calGo = $('spr-calgo'), calRead = $('spr-calread'), lagIn = $('spr-lagms'), onBtn = $('spr-on');
  var sayEl = $('spr-say'), recBtn = $('spd-rec'), playBtn = $('spd-play'), stopBtn = $('spd-stop'), homeBtn = $('spd-home'), loopBtn = $('spd-loop'), clickBtn = $('spd-click');
  var bbOut = $('spd-bb'), tOut = $('spd-t'), tempoIn = $('spd-tempo'), meterSel = $('spd-meter'), countSel = $('spd-count');
  var rulerEl = $('spd-ruler'), scroll = $('spd-scroll'), heads = $('spd-heads'), lanesEl = $('spd-lanes'), phLine = $('spd-ph'), loopEl = $('spd-loopbar');
  var zoomIn = $('spd-zoom'), snapSel = $('spd-snap'), addBtn = $('spd-add'), mixer = $('spd-mixer'), mixBtn = $('spd-mixbtn'), bounceBtn = $('spd-bounce');
  var AC = root.AudioContext || root.webkitAudioContext;

  var ac = null, stream = null, src = null, split = null, an = null, cap = null, capMode = '', inAn = {}, tapNodes = [];
  var blocks = [], capStart = 0, capRate = 48000, wantCap = false, onBlock = null;
  var recAt = 0, recording = false, busy = false, downbeat = 0, clickTimer = 0, beatLen = 0.5, tickT = 0, recLag = 0, recTracks = [], lives = [], queue = [];
  var meterOn = false, peakHold = 0, clipAt = 0, wake = null;
  var outLabel = '';
  var tracks = [], regions = [], jsonT = '', jsonR = '', bufs = {}, solo = {}, arm = {}, sel = 0, drag = null;
  var head = 0, playing = false, passes = [], playRaf = 0, playNodes = [], strips = {}, master = null, masterAn = null;
  var key = 'sp_daw_' + C.id;
  var view = { ppb: 28, snap: 'beat', loop: false, a: 0, b: 0, mixer: !document.querySelector('.spss-phone') };

  function say(t, bad) { if (!sayEl) return; sayEl.textContent = t || ''; sayEl.classList.toggle('bad', !!bad); }
  function store(k, v) { try { if (v == null) localStorage.removeItem(k); else localStorage.setItem(k, String(v)); } catch (e) {} }
  function load(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function btn(cls, text, title) { var b = el('button', cls, text); b.type = 'button'; if (title) { b.title = title; b.setAttribute('aria-label', title); } return b; }
  try { var v0 = JSON.parse(load(key) || '{}'); Object.keys(v0).forEach(function (k) { view[k] = v0[k]; }); } catch (e) {}
  function keep() { store(key, JSON.stringify(view)); }

  if (!AC || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    box.classList.add('off');
    say(I.nomic, true);
    recBtn.disabled = true;
    if (onBtn) onBtn.disabled = true;
  }
  var saved = { dev: load('sp_rec_dev') || '' };
  var nCh = Math.max(1, Math.min(32, parseInt(load('sp_rec_n') || '2', 10) || 1));

  /* ---------- time: the session's tempo and time signature ---------- */

  function bpm() { return Math.max(30, Math.min(300, parseInt(tempoIn.value, 10) || 120)); }
  function sig() { var m = /^(\d+)\/(\d+)$/.exec(meterSel.value || '4/4'); return m ? [parseInt(m[1], 10), parseInt(m[2], 10)] : [4, 4]; }
  function beat() { return 60 / bpm() * 4 / sig()[1]; }
  function bar() { return beat() * sig()[0]; }
  function pps() { return view.ppb / beat(); }
  function bbt(t) {
    var b = bar(), q = beat(), n = Math.floor(t / b + 1e-9), r = t - n * b, k = Math.floor(r / q + 1e-9), s = Math.floor((r - k * q) / (q / 4) + 1e-9);
    return (n + 1) + '.' + (k + 1) + '.' + (s + 1);
  }
  function snap(t, free) {
    if (free || view.snap === 'off') return Math.max(0, t);
    var g = view.snap === 'bar' ? bar() : beat();
    return Math.max(0, Math.round(t / g) * g);
  }
  function tlen() {
    var end = regions.reduce(function (m, r) { return Math.max(m, (r.off || 0) / 1000 + trackLen(r)); }, 0);
    var want = Math.max(end + bar() * 4, head + bar() * 2, bar() * 16, (scroll ? scroll.clientWidth : 800) / pps());
    return Math.ceil(want / bar()) * bar();
  }

  /* ---------- the input and the headphone delay (from the recorder) ---------- */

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

  /* Each track's input on the interface: one channel ("2" is In 3) or a stereo pair ("0+1" is In 1+2). It is kept
     on this device, for this session and track. Until someone picks, track 1 takes In 1, track 2 takes In 2, and so on. */
  function inKey(t) { return 'sp_daw_in:' + C.id + ':' + t.id; }
  function inputOf(t) {
    if (!t) return [0];
    var v = load(inKey(t));
    if (v == null || !/^\d+(\+\d+)?$/.test(v)) v = String(Math.max(0, tracks.indexOf(t)) % nCh);
    return v.split('+').map(function (x) { return Math.min(parseInt(x, 10), nCh - 1); }).filter(function (x, k, all) { return all.indexOf(x) === k; });
  }
  function inName(chs) { return I.inshort + ' ' + chs.map(function (c) { return c + 1; }).join('+'); }
  function inPicker(t) {
    var s = el('select', 'spd-in');
    s.setAttribute('aria-label', I.trackin + ': ' + t.name);
    s.title = I.trackin;
    var o, i;
    for (i = 0; i < nCh; i++) { o = el('option', '', inName([i])); o.value = String(i); s.appendChild(o); }
    for (i = 0; i + 1 < nCh; i += 2) { o = el('option', '', inName([i, i + 1]) + ' ' + I.stereo); o.value = i + '+' + (i + 1); s.appendChild(o); }
    s.value = inputOf(t).join('+');
    if (s.selectedIndex < 0) s.selectedIndex = 0;
    s.disabled = recording;
    s.addEventListener('change', function () { store(inKey(t), s.value); taps(); });
    return s;
  }
  function armedIds() { return tracks.filter(function (t) { return arm[t.id]; }).map(function (t) { return t.id; }); }

  /* The interface, split into its channels. Each armed track gets a tap on its own input, for its meter; the transport
     meter follows the first armed track (or In 1). Rebuilt when the input, the arming or a track's input changes. */
  function graph() {
    if (src) { try { src.disconnect(); } catch (e) {} }
    src = ac.createMediaStreamSource(stream);
    var n = channels();
    split = ac.createChannelSplitter(n);
    src.connect(split);
    if (n !== nCh) { nCh = n; store('sp_rec_n', n); paintAll(); }
    taps();
  }
  function tapOf(chs) {
    var m = ac.createChannelMerger(chs.length);
    chs.forEach(function (c, k) { split.connect(m, Math.min(c, split.numberOfOutputs - 1), k); });
    tapNodes.push(m);
    return m;
  }
  function analyser(node) { var a = ac.createAnalyser(); a.fftSize = 1024; node.connect(a); return a; }
  function taps() {
    if (!stream || !split || recording) return;
    try { split.disconnect(); } catch (e) {}
    tapNodes.forEach(function (m) { try { m.disconnect(); } catch (e) {} });
    tapNodes = []; inAn = {};
    var ids = armedIds();
    an = analyser(tapOf(ids.length ? inputOf(trackOf(ids[0])) : [0]));
    ids.forEach(function (id) { inAn[id] = analyser(tapOf(inputOf(trackOf(id)))); });
  }

  /* Capture the channels `chs` (in that order): every block, with the audio clock time of its first sample. A worklet
     where the browser has one; the older ScriptProcessor otherwise. Neither is heard: the browser never plays the
     input back, so what you hear while recording is your interface's own direct monitoring, with no delay. */
  var workletCode = 'registerProcessor("sp-cap",class extends AudioWorkletProcessor{process(i){var c=i[0];if(c&&c.length){var d=[];for(var k=0;k<c.length;k++)d.push(c[k].slice(0));this.port.postMessage({t:currentTime,d:d})}return true}})';
  var workletReady = null, sink = null;
  function capture(chs) {
    if (cap) { try { cap.disconnect(); } catch (e) {} if (cap.port) cap.port.onmessage = null; else cap.onaudioprocess = null; cap = null; }
    var k = chs.length, feed = tapOf(chs);
    if (!sink) { sink = ac.createGain(); sink.gain.value = 0; sink.connect(ac.destination); }
    var take = function (t, d) { if (wantCap) { if (!blocks.length) capStart = t; blocks.push(d); } if (onBlock) onBlock(t, d); };
    var old = function () {
      var sp = ac.createScriptProcessor(4096, k, 1);
      sp.onaudioprocess = function (e) {
        var d = [];
        for (var c = 0; c < k; c++) d.push(new Float32Array(e.inputBuffer.getChannelData(c)));
        var t = (typeof e.playbackTime === 'number' ? e.playbackTime : ac.currentTime) - d[0].length / ac.sampleRate;
        take(t, d);
      };
      sp.connect(sink);
      cap = sp; capMode = 'script';
    };
    var hook = function () { feed.connect(cap); };
    if (!ac.audioWorklet || !root.AudioWorkletNode || !root.Blob || !root.URL) { old(); hook(); return Promise.resolve(); }
    if (!workletReady) workletReady = ac.audioWorklet.addModule(URL.createObjectURL(new Blob([workletCode], { type: 'application/javascript' })));
    return workletReady.then(function () {
      var w = new AudioWorkletNode(ac, 'sp-cap', { numberOfInputs: 1, numberOfOutputs: 1, channelCount: k, channelCountMode: 'explicit', channelInterpretation: 'discrete' });
      w.port.onmessage = function (e) { take(e.data.t, e.data.d); };
      w.connect(sink);
      cap = w; capMode = 'worklet';
    }).catch(old).then(hook);
  }

  function openInput() {
    ensureAc();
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
      graph();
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


  /* ---------- sound: each track has a gain, a pan and a meter, into the master ---------- */

  function ensureAc() {
    if (!ac) { ac = new AC({ latencyHint: 'interactive' }); capRate = ac.sampleRate; }
    if (!master) {
      master = ac.createGain();
      master.gain.value = view.master == null ? 1 : view.master;
      masterAn = ac.createAnalyser(); masterAn.fftSize = 512;
      master.connect(masterAn); masterAn.connect(ac.destination);
      meters();
    }
    return ac;
  }
  function audible(t) {
    var any = tracks.some(function (x) { return solo[x.id]; });
    return any ? !!solo[t.id] : !t.mute;
  }
  function strip(t) {
    ensureAc();
    var s = strips[t.id];
    if (!s) {
      s = strips[t.id] = { g: ac.createGain(), p: ac.createStereoPanner ? ac.createStereoPanner() : null, a: ac.createAnalyser() };
      s.a.fftSize = 512;
      if (s.p) { s.g.connect(s.p); s.p.connect(s.a); } else s.g.connect(s.a);
      s.a.connect(master);
    }
    s.g.gain.value = audible(t) ? t.gain / 100 : 0;
    if (s.p) s.p.pan.value = t.pan / 100;
    return s;
  }
  function levels() { tracks.forEach(strip); }

  function fetchBuf(r) {
    if (bufs[r.url]) return bufs[r.url];
    ensureAc();
    bufs[r.url] = fetch(r.url, { credentials: 'same-origin' }).then(function (x) { if (!x.ok) throw new Error(x.status); return x.arrayBuffer(); }).then(function (a) {
      return new Promise(function (ok, no) { ac.decodeAudioData(a, ok, no); });
    }).then(function (b) { return { buf: b, peaks: peaks(b.getChannelData(0), b.sampleRate, 0.01) }; });
    bufs[r.url].catch(function () { delete bufs[r.url]; });
    return bufs[r.url];
  }
  function fetchAll(rs) {
    return Promise.all(rs.map(function (r) { return fetchBuf(r).then(function (x) { r._b = x; }, function () { r._b = null; }); }));
  }
  function trackOf(id) { for (var i = 0; i < tracks.length; i++) if (tracks[i].id === id) return tracks[i]; return null; }

  /* Regions from timeline position `from` until `until`, starting at audio-clock time `when`, into each track's strip
     (or `dest(track)` when bouncing). */
  function schedule(ctx, dest, from, when, until) {
    var nodes = [];
    regions.forEach(function (r) {
      var t = trackOf(r.track);
      if (!t || !r._b || (r.mix && dest)) return;
      var pl = place(r, from);
      if (!pl) return;
      var dur = Math.min(pl.dur, until - from - pl.wait);
      if (dur <= 0.005) return;
      var s = ctx.createBufferSource(), g = ctx.createGain();
      s.buffer = r._b.buf;
      g.gain.value = (r.gain == null ? 100 : r.gain) / 100;
      s.connect(g);
      g.connect(dest ? dest(t) : strip(t).g);
      s.start(when + pl.wait, Math.min(pl.from, r._b.buf.duration), dur);
      nodes.push(s);
    });
    return nodes;
  }

  /* Where the playhead is now, on the timeline. */
  function pos() {
    if (!playing && !recording) return head;
    var now = ac.currentTime, p = passes[0];
    for (var i = 0; i < passes.length; i++) if (passes[i].at <= now) p = passes[i];
    return p ? Math.max(0, p.from + Math.max(0, now - p.at)) : head;
  }

  function songEnd() { return regions.filter(function (r) { var t = trackOf(r.track); return t && audible(t); }).reduce(function (m, r) { return Math.max(m, (r.off || 0) / 1000 + trackLen(r)); }, 0); }

  function pass(from, at, to) {
    playNodes = playNodes.concat(schedule(ac, null, from, at, to));
    passes.push({ from: from, at: at, to: to });
  }

  function play(from) {
    if (busy) return Promise.resolve();
    ensureAc();
    levels();
    return ac.resume().then(function () { return fetchAll(regions); }).then(function () {
      var p = from == null ? head : from, loop = view.loop && view.b > view.a + 0.05;
      if (!loop && !drums.on && p >= songEnd() - 0.02) p = 0;
      if (loop && (p < view.a || p >= view.b)) p = view.a;
      passes = []; playNodes = [];
      pass(p, ac.currentTime + 0.06, loop ? view.b : Infinity);
      playing = true;
      drumGo();
      paintTransport();
      (function frame() {
        if (!playing) return;
        var now = ac.currentTime, last = passes[passes.length - 1];
        if (view.loop && view.b > view.a + 0.05 && last.to !== Infinity && now > last.at + (last.to - last.from) - 0.3) {
          pass(view.a, last.at + (last.to - last.from), view.b);
          if (passes.length > 4) passes.shift();
        }
        if (!view.loop && !drums.on && pos() > songEnd() + 0.1) { stopPlay(); head = 0; paintHead(); return; }
        paintHead();
        playRaf = requestAnimationFrame(frame);
      })();
    }).catch(function () { say(I.loadfail, true); });
  }
  function stopPlay() {
    if (playing) head = pos();
    playNodes.forEach(function (n) { try { n.stop(); } catch (e) {} });
    drumHalt();
    playNodes = []; passes = [];
    playing = false;
    cancelAnimationFrame(playRaf);
    paintTransport();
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
  /* The count-in before the downbeat, then, if the click is on, every beat of the timeline (which started at
     `origin` on the audio clock), so a punch-in mid-song still clicks on the song's beats, accented on each bar. */
  function startClicks(down, count, origin, keepGoing) {
    var per = sig()[0];
    for (var j = count; j >= 1; j--) tick(down - j * beatLen, (count - j) % per === 0);
    if (!keepGoing) return;
    var k = Math.ceil((down - origin) / beatLen - 1e-6);
    var plan = function () {
      for (var at = origin + k * beatLen; at < ac.currentTime + 0.2; at = origin + (++k) * beatLen) tick(at, k % per === 0);
    };
    plan();
    clickTimer = setInterval(plan, 50);
  }
  function stopClicks() { if (clickTimer) clearInterval(clickTimer); clickTimer = 0; }

  /* ---------- tap tempo ---------- */

  /* Tap mode: the whole screen becomes the tap button. Every click or touch anywhere is a beat, and the tempo
     follows the last few taps. Any key ends it (the key does nothing else). */
  var tapBtn = $('spd-tap'), tapTimes = [], tapLayer = null, tapBig = null;
  function tap() {
    var t = (root.performance && performance.now) ? performance.now() : Date.now();
    if (tapTimes.length && t - tapTimes[tapTimes.length - 1] > 2000) tapTimes = [];
    tapTimes.push(t);
    if (tapTimes.length > 8) tapTimes.shift();
    if (tapLayer) { tapLayer.classList.remove('hit'); void tapLayer.offsetWidth; tapLayer.classList.add('hit'); }
    if (tapTimes.length < 2) { if (tapBig) tapBig.textContent = '…'; return; }
    var b = Math.max(30, Math.min(300, Math.round(60000 / ((tapTimes[tapTimes.length - 1] - tapTimes[0]) / (tapTimes.length - 1)))));
    if (tapBig) tapBig.textContent = String(b);
    if (String(b) !== tempoIn.value) { tempoIn.value = b; tempoIn.dispatchEvent(new Event('change', { bubbles: true })); }
  }
  function tapKey(e) { e.preventDefault(); e.stopPropagation(); tapEnd(); }
  function tapEnd() {
    if (!tapLayer) return;
    tapLayer.remove(); tapLayer = null; tapBig = null;
    document.removeEventListener('keydown', tapKey, true);
    if (tapBtn) { tapBtn.classList.remove('on'); tapBtn.focus(); }
  }
  function tapStart() {
    if (tapLayer) { tapEnd(); return; }
    tapTimes = [];
    tapLayer = el('div', 'spd-taplayer');
    tapLayer.setAttribute('role', 'button');
    tapLayer.setAttribute('aria-label', I.tapnow);
    tapBig = el('b', '', tempoIn.value);
    tapLayer.appendChild(el('small', '', I.tapnow));
    tapLayer.appendChild(tapBig);
    tapLayer.appendChild(el('span', '', I.tapend));
    tapLayer.addEventListener('pointerdown', function (e) { e.preventDefault(); tap(); });
    tapLayer.addEventListener('contextmenu', function (e) { e.preventDefault(); });
    document.body.appendChild(tapLayer);
    document.addEventListener('keydown', tapKey, true);
    if (tapBtn) tapBtn.classList.add('on');
  }
  if (tapBtn) tapBtn.addEventListener('click', tapStart);

  /* ---------- the drum loop: kick, snare and hats in sixteenths, one bar long, shared by everyone ---------- */

  var pad = $('spd-drumpad'), dval = $('spd-drumsval'), dBtn = $('spd-drums'), dOut = null, dTimer = 0, dNow = -1;
  var PRE = {
    rock: { k: '1000000010100000', s: '0000100000001000', h: '1010101010101010' },
    four: { k: '1000100010001000', s: '0000100000001000', h: '0010001000100010', o: '0010001000100010' },
    half: { k: '1000000000100000', s: '0000000010000000', h: '1010101010101010' },
    hip: { k: '1000001000100000', s: '0000100000001000', h: '1010101010101010', o: '0000000000000010' },
    ballad: { k: '1000000000100000', x: '0000100000001000', h: '1010101010101010' },
    ride: { k: '1000000010100000', s: '0000100000001000', r: '1010101010101010', c: '1' },
    waltz: { k: '100000000000', s: '000010001000', h: '101010101010' },
    six: { k: '100000000000', s: '000000100000', h: '101010101010' }
  };
  /* Each row of the grid: its key, its name, and its recordings (normal, and a harder hit for the beats). */
  var VOICES = [['k', I.kick, 'kick', 'kick-hard'], ['s', I.snare, 'snare', 'snare-hard'], ['x', I.stick, 'sidestick'], ['h', I.hat, 'hat', 'hat-hard'], ['o', I.open, 'hat-open'], ['r', I.ride, 'ride'], ['c', I.crash, 'crash'], ['t', I.tom, 'tom'], ['f', I.floor, 'tom-floor']];
  var VKEYS = VOICES.map(function (v) { return v[0]; }), kit = {}, kitLoading = null;
  /* The kit: real drums (recorded, from the Hydrogen drum machine's GMRockKit), fetched once when the loop is first used. */
  function loadKit() {
    if (kitLoading || !R.kit) return kitLoading;
    ensureAc();
    var names = [];
    VOICES.forEach(function (v) { names = names.concat(v.slice(2)); });
    kitLoading = Promise.all(names.map(function (n) {
      return fetch(R.kit + n + '.wav').then(function (x) { if (!x.ok) throw new Error(x.status); return x.arrayBuffer(); })
        .then(function (a) { return new Promise(function (ok, no) { ac.decodeAudioData(a, ok, no); }); })
        .then(function (b) { kit[n] = b; }, function () {});
    }));
    return kitLoading;
  }
  function readDrums() {
    var d = null;
    try { d = JSON.parse((dval && dval.value) || 'null'); } catch (e) {}
    if (!d || typeof d.k !== 'string') d = { on: 0, vol: 80, k: PRE.rock.k, s: PRE.rock.s, h: PRE.rock.h, o: '' };
    return d;
  }
  var drums = readDrums(), lastDrums = dval ? dval.value : '';
  function stepLen() { return 60 / bpm() / 4; }
  function stepsPerBar() { return Math.max(1, Math.min(32, Math.round(bar() / stepLen()))); }
  function bit(v, i) { return (drums[v] || '').charAt(i) === '1'; }
  function saveDrums() {
    if (!dval) return;
    dval.value = JSON.stringify(drums);
    lastDrums = dval.value;
    dval.dispatchEvent(new Event('change', { bubbles: true }));
    if (dOut) dOut.gain.value = drums.vol / 100;
    paintPad();
  }
  function noise(ctx) {
    if (!ctx.__nz) {
      var b = ctx.createBuffer(1, Math.floor(ctx.sampleRate * 0.5), ctx.sampleRate), d = b.getChannelData(0);
      for (var i = 0; i < d.length; i++) d[i] = Math.random() * 2 - 1;
      ctx.__nz = b;
    }
    return ctx.__nz;
  }
  /* One drum hit at `at`: the recording when it has loaded, a sound made in the browser until then. An open hat
     is cut short by the next closed hat, as on a real kit. Returns what was started, to stop it early. */
  function drum(ctx, out, v, at, strong) {
    var vo = null;
    VOICES.forEach(function (x) { if (x[0] === v) vo = x; });
    var buf = vo && ((strong && vo[3] && kit[vo[3]]) || kit[vo[2]]);
    if (buf) {
      var src = ctx.createBufferSource(), g = ctx.createGain();
      src.buffer = buf;
      g.gain.value = strong ? 1 : 0.85;
      src.connect(g); g.connect(out);
      src.start(at);
      if (v === 'o') ctx.__open = { g: g, at: at };
      if (v === 'h' && ctx.__open && ctx.__open.at < at) { ctx.__open.g.gain.setValueAtTime(ctx.__open.g.gain.value, at); ctx.__open.g.gain.linearRampToValueAtTime(0, at + 0.03); ctx.__open = null; }
      return [src];
    }
    return synth(ctx, out, v, at);
  }
  function synth(ctx, out, v, at) {
    if ('ksho'.indexOf(v) < 0) return [];
    var g = ctx.createGain(), started = [];
    g.connect(out);
    if (v === 'k') {
      var o = ctx.createOscillator();
      o.frequency.setValueAtTime(150, at);
      o.frequency.exponentialRampToValueAtTime(45, at + 0.12);
      g.gain.setValueAtTime(1, at);
      g.gain.exponentialRampToValueAtTime(0.001, at + 0.35);
      o.connect(g); o.start(at); o.stop(at + 0.36);
      return [o];
    }
    var n = ctx.createBufferSource(), f = ctx.createBiquadFilter();
    n.buffer = noise(ctx);
    f.type = 'highpass';
    f.frequency.value = v === 's' ? 1200 : 7000;
    n.connect(f); f.connect(g);
    var len = v === 's' ? 0.18 : (v === 'o' ? 0.3 : 0.05), lvl = v === 's' ? 0.7 : (v === 'o' ? 0.25 : 0.3);
    g.gain.setValueAtTime(lvl, at);
    g.gain.exponentialRampToValueAtTime(0.001, at + len);
    n.start(at); n.stop(at + len + 0.01);
    started.push(n);
    if (v === 's') {
      var t = ctx.createOscillator(), tg = ctx.createGain();
      t.type = 'triangle'; t.frequency.value = 185;
      tg.gain.setValueAtTime(0.5, at);
      tg.gain.exponentialRampToValueAtTime(0.001, at + 0.1);
      t.connect(tg); tg.connect(out); t.start(at); t.stop(at + 0.11);
      started.push(t);
    }
    return started;
  }
  function stepHits(ctx, out, i, at) {
    var all = [], per = Math.max(1, Math.round(stepsPerBar() / sig()[0]));
    VOICES.forEach(function (v) { if (bit(v[0], i)) all = all.concat(drum(ctx, out, v[0], at, i % per === 0)); });
    return all;
  }
  /* While playing or recording: the steps of each pass of the timeline, a little ahead of the audio clock. */
  function drumPlan() {
    if (!ac || !drums.on || !passes.length) return;
    if (!dOut) { ensureAc(); dOut = ac.createGain(); dOut.connect(master); }
    dOut.gain.value = drums.vol / 100;
    var st = stepLen(), n = stepsPerBar(), hz = ac.currentTime + 0.25;
    passes.forEach(function (p) {
      if (p.dn == null) p.dn = Math.ceil(p.from / st - 1e-6);
      for (var guard = 0; guard < 64; guard++) {
        var tl = p.dn * st, at = p.at + tl - p.from;
        if (tl >= p.to - 1e-6 || at > hz) break;
        if (at >= ac.currentTime - 0.005) playNodes = playNodes.concat(stepHits(ac, dOut, p.dn % n, at));
        p.dn++;
      }
    });
  }
  function drumGo() { drumHalt(); if (!drums.on) return; loadKit(); drumPlan(); dTimer = setInterval(drumPlan, 40); }
  function drumHalt() { if (dTimer) clearInterval(dTimer); dTimer = 0; }

  function paintPad() {
    if (dBtn) { dBtn.classList.toggle('on', !!drums.on); dBtn.setAttribute('aria-expanded', pad && !pad.hidden ? 'true' : 'false'); }
    if (!pad || pad.hidden) return;
    pad.classList.toggle('off', !drums.on);
    pad.textContent = '';
    dNow = -1;
    var top = el('div', 'spd-dtop');
    var on = el('label', 'spd-don'), cb = el('input');
    cb.type = 'checkbox'; cb.checked = !!drums.on;
    cb.addEventListener('change', function () { drums.on = cb.checked ? 1 : 0; saveDrums(); if (cb.checked && playing) drumGo(); });
    on.appendChild(cb); on.appendChild(document.createTextNode(' ' + I.drumson));
    top.appendChild(on);
    var ps = el('select', 'spd-dpre');
    ps.setAttribute('aria-label', I.pattern);
    var cur = 'custom';
    Object.keys(PRE).forEach(function (k) { if (VKEYS.every(function (v) { return (PRE[k][v] || '') === (drums[v] || '').replace(/0+$/, '') || (PRE[k][v] || '').replace(/0+$/, '') === (drums[v] || '').replace(/0+$/, ''); })) cur = k; });
    var oc = el('option', '', I.custom); oc.value = 'custom'; ps.appendChild(oc);
    Object.keys(PRE).forEach(function (k) { var o = el('option', '', I['p_' + k] || k); o.value = k; ps.appendChild(o); });
    ps.value = cur;
    ps.addEventListener('change', function () { var p = PRE[ps.value]; if (!p) return; VKEYS.forEach(function (v) { drums[v] = p[v] || ''; }); if (!drums.on) drums.on = 1; saveDrums(); if (playing) drumGo(); });
    top.appendChild(ps);
    var vw = el('label', 'spd-zl'); vw.appendChild(el('span', '', I.volume));
    var vr = el('input'); vr.type = 'range'; vr.min = 0; vr.max = 150; vr.value = drums.vol; vr.setAttribute('aria-label', I.drums + ': ' + I.volume);
    vr.addEventListener('input', function () { drums.vol = parseInt(vr.value, 10); if (dOut) dOut.gain.value = drums.vol / 100; });
    vr.addEventListener('change', saveDrums);
    vw.appendChild(vr); top.appendChild(vw);
    var clr = btn('spd-btn', I.clear);
    clr.addEventListener('click', function () { VKEYS.forEach(function (v) { drums[v] = ''; }); saveDrums(); });
    top.appendChild(clr);
    pad.appendChild(top);
    var n = stepsPerBar(), per = Math.max(1, Math.round(n / sig()[0]));
    var grid = el('div', 'spd-dgrid');
    grid.style.setProperty('--n', n);
    VOICES.forEach(function (v) {
      grid.appendChild(el('b', '', v[1]));
      for (var i = 0; i < n; i++) {
        var c = btn('spd-dc' + (bit(v[0], i) ? ' on' : '') + (i % per === 0 ? ' beat' : ''), '', v[1] + ' ' + (Math.floor(i / per) + 1) + '.' + (i % per + 1));
        c.setAttribute('data-i', i);
        c.setAttribute('aria-pressed', bit(v[0], i) ? 'true' : 'false');
        (function (vk, ix) {
          c.addEventListener('click', function () {
            var row = (drums[vk] || '');
            while (row.length < n) row += '0';
            drums[vk] = (row.slice(0, ix) + (row.charAt(ix) === '1' ? '0' : '1') + row.slice(ix + 1)).replace(/0+$/, '');
            if (!drums.on) drums.on = 1;
            saveDrums();
            if (playing) drumGo();
          });
        })(v[0], i);
        grid.appendChild(c);
      }
    });
    pad.appendChild(grid);
    pad.appendChild(el('p', 'spe-help', I.drumhelp));
  }
  /* The step that is playing, lit in the grid. */
  function padNow() {
    if (!pad || pad.hidden) return;
    var i = (playing || recording) && drums.on ? Math.floor(pos() / stepLen() + 1e-6) % stepsPerBar() : -1;
    if (i === dNow) return;
    dNow = i;
    Array.prototype.forEach.call(pad.querySelectorAll('.spd-dc.now'), function (c) { c.classList.remove('now'); });
    if (i >= 0) Array.prototype.forEach.call(pad.querySelectorAll('.spd-dc[data-i="' + i + '"]'), function (c) { c.classList.add('now'); });
  }
  if (dBtn) dBtn.addEventListener('click', function () { pad.hidden = !pad.hidden; paintPad(); if (!pad.hidden) loadKit(); });

  /* ---------- drawing ---------- */

  var HW = 0, inner = null, rowsEl = null, rowH = 76;
  function act(data) { return root.SPLive ? root.SPLive.post(data) : Promise.reject(new Error('offline')); }
  function mineOrFull(r) { return r.mine || C.full; }

  function paintAll() {
    if (drag) return;
    var keepX = scroll.scrollLeft, keepY = scroll.scrollTop;
    scroll.textContent = '';
    HW = document.querySelector('.spss-phone') || root.innerWidth < 700 ? 118 : 236;
    rowH = HW < 200 ? 88 : 84;
    var W = tlen() * pps();
    inner = el('div', 'spd-inner');
    inner.style.width = (HW + W) + 'px';
    inner.style.setProperty('--hw', HW + 'px');
    // the ruler: bars, with the loop above them
    var top = el('div', 'spd-top');
    var corner = el('div', 'spd-corner');
    var add = btn('spd-addt', '+ ' + I.track, I.addtrack);
    add.addEventListener('click', addTrack);
    corner.appendChild(add);
    corner.appendChild(el('small', '', tracks.length + ' ' + (tracks.length === 1 ? I.onetrack : I.tracks)));
    top.appendChild(corner);
    var ru = el('div', 'spd-ruler');
    ru.style.width = W + 'px';
    var b = bar(), every = Math.max(1, Math.ceil(36 / (b * pps())));
    for (var n = 0; n * b < W / pps(); n++) {
      var m = el('span', n % every ? 'sub' : '', n % every ? '' : String(n + 1));
      m.style.left = (n * b * pps()) + 'px';
      ru.appendChild(m);
    }
    var lp = el('i', 'spd-loopbar' + (view.loop ? ' on' : ''));
    lp.style.left = (view.a * pps()) + 'px';
    lp.style.width = Math.max(0, (view.b - view.a) * pps()) + 'px';
    lp.hidden = !(view.b > view.a);
    ru.appendChild(lp);
    bindRuler(ru);
    top.appendChild(ru);
    inner.appendChild(top);
    // the tracks
    rowsEl = el('div', 'spd-rows');
    if (!tracks.length) {
      var e = el('div', 'spd-empty');
      e.appendChild(el('p', '', I.notracks));
      var a2 = btn('spe-save', '+ ' + I.addtrack);
      a2.addEventListener('click', addTrack);
      e.appendChild(a2);
      rowsEl.appendChild(e);
    }
    tracks.forEach(function (t) { rowsEl.appendChild(row(t, W)); });
    lives.forEach(function (l) { var ln = rowsEl.querySelector('.spd-row[data-track="' + l.id + '"] .spd-lane'); if (ln) ln.appendChild(l.el); });
    inner.appendChild(rowsEl);
    var ph = el('i', 'spd-ph');
    ph.id = 'spd-ph';
    inner.appendChild(ph);
    phLine = ph;
    scroll.appendChild(inner);
    scroll.scrollLeft = keepX; scroll.scrollTop = keepY;
    paintMixer();
    paintHead();
  }

  function row(t, W) {
    var r = el('div', 'spd-row' + (arm[t.id] ? ' armed' : '') + (audible(t) ? '' : ' quiet'));
    r.style.height = rowH + 'px';
    r.style.setProperty('--c', t.color || '#7eb6ff');
    r.setAttribute('data-track', t.id);
    var h = el('div', 'spd-hd');
    var nm = el('input', 'spd-name');
    nm.value = t.name;
    nm.setAttribute('aria-label', I.trackname);
    nm.addEventListener('change', function () { var v = nm.value.trim(); if (!v) { nm.value = t.name; return; } t.name = v; setTrack(t, { name: v }); });
    var top = el('div', 'spd-hrow');
    top.appendChild(nm);
    var rb = btn('spd-ms r' + (arm[t.id] ? ' on' : ''), 'R', I.arm);
    rb.addEventListener('click', function () {
      if (recording) return;
      if (arm[t.id]) delete arm[t.id]; else arm[t.id] = 1;
      paintAll();
      if (arm[t.id] && !stream) openInput().catch(function () {}); else taps();
    });
    var mb = btn('spd-ms m' + (t.mute ? ' on' : ''), 'M', I.mute);
    mb.addEventListener('click', function () { t.mute = !t.mute; levels(); setTrack(t, { mute: t.mute ? 1 : 0 }); paintAll(); });
    var sb = btn('spd-ms s' + (solo[t.id] ? ' on' : ''), 'S', I.solo);
    sb.addEventListener('click', function () { if (solo[t.id]) delete solo[t.id]; else solo[t.id] = 1; levels(); paintAll(); });
    [rb, mb, sb].forEach(function (x) { top.appendChild(x); });
    h.appendChild(top);
    var ctl = el('div', 'spd-hrow spd-ctl');
    ctl.appendChild(inPicker(t));
    ctl.appendChild(fader(t, 'gain', 0, 200, I.volume));
    ctl.appendChild(fader(t, 'pan', -100, 100, I.pan));
    var x = btn('spd-x', '×', I.deltrack);
    x.addEventListener('click', function () {
      if (!root.confirm(I.deltrackask.replace('%s', t.name))) return;
      act({ op: 'track_del', track: t.id }).then(function (j) {
        if (!j.ok) { say(j.error || '', true); return; }
        tracks = tracks.filter(function (y) { return y.id !== t.id; });
        regions = regions.filter(function (y) { return y.track !== t.id; });
        delete arm[t.id];
        paintAll();
      }).catch(function () { say(I.upfail, true); });
    });
    ctl.appendChild(x);
    h.appendChild(ctl);
    var vu = el('div', 'spd-vu'); vu.appendChild(el('i'));
    vu.setAttribute('data-vu', t.id);
    h.appendChild(vu);
    r.appendChild(h);
    var lane = el('div', 'spd-lane');
    lane.style.width = W + 'px';
    lane.style.setProperty('--beat', (beat() * pps()) + 'px');
    lane.style.setProperty('--bar', (bar() * pps()) + 'px');
    lane.addEventListener('pointerdown', function (e) {
      if (e.target !== lane || recording) return;
      sel = 0;
      setHead(snap((e.clientX - lane.getBoundingClientRect().left) / pps(), e.altKey));
      Array.prototype.forEach.call(inner.querySelectorAll('.spd-reg.sel'), function (z) { z.classList.remove('sel'); });
    });
    regions.filter(function (g) { return g.track === t.id; }).forEach(function (g) { lane.appendChild(region(g, t)); });
    r.appendChild(lane);
    return r;
  }

  function fader(t, k, lo, hi, label) {
    var w = el('label', 'spd-f spd-f-' + k);
    w.appendChild(el('span', '', k === 'pan' ? 'Pan' : 'Vol'));
    var f = el('input');
    f.type = 'range'; f.min = lo; f.max = hi; f.step = k === 'pan' ? 5 : 1; f.value = t[k];
    f.setAttribute('aria-label', label + ': ' + t.name);
    f.title = k === 'pan' ? (t.pan ? (t.pan < 0 ? 'L ' : 'R ') + Math.abs(t.pan) : 'C') : Math.round(t.gain) + '%';
    f.addEventListener('input', function () { t[k] = parseInt(f.value, 10); levels(); });
    f.addEventListener('dblclick', function () { f.value = k === 'pan' ? 0 : 100; f.dispatchEvent(new Event('input')); f.dispatchEvent(new Event('change')); });
    f.addEventListener('change', function () { t[k] = parseInt(f.value, 10); var d = {}; d[k] = t[k]; setTrack(t, d); paintMixer(); });
    w.appendChild(f);
    return w;
  }

  function region(g, t) {
    var len = trackLen(g), d = el('div', 'spd-reg' + (g.id === sel ? ' sel' : '') + (g.mix ? ' mix' : ''));
    d.style.left = ((g.off || 0) / 1000 * pps()) + 'px';
    d.style.width = Math.max(4, len * pps()) + 'px';
    d.setAttribute('data-id', g.id);
    var lb = el('span', 'spd-rl', g.name);
    d.title = g.name + ' · ' + g.who + ' · ' + clock(len * 1000) + (g.lag ? ' · ' + I.lagged.replace('%s', g.lag) : '');
    d.appendChild(lb);
    var cv = el('canvas');
    d.appendChild(cv);
    var drawIt = function () { wave(cv, g, Math.max(4, len * pps()), rowH - 26, t.color); };
    drawIt();
    if (!g._b) fetchBuf(g).then(function (x) { g._b = x; drawIt(); }, function () {});
    bindRegion(d, g);
    return d;
  }

  function wave(cv, g, w, h, color) {
    var dpr = root.devicePixelRatio || 1;
    w = Math.min(Math.round(w), 16000);
    cv.width = w * dpr; cv.height = h * dpr; cv.style.width = w + 'px'; cv.style.height = h + 'px';
    var x2 = cv.getContext('2d');
    if (!x2 || !g._b) return;
    x2.scale(dpr, dpr);
    var pk = g._b.peaks, from = (padSec(g.rate) + (g.tin || 0) / 1000) / 0.01, per = 1 / pps() / 0.01, gain = (g.gain == null ? 100 : g.gain) / 100;
    x2.fillStyle = color || '#cfd2d6';
    for (var x = 0; x < w; x++) {
      var a = Math.floor(from + x * per), b = Math.max(a + 1, Math.floor(from + (x + 1) * per)), m = 0;
      for (var i = a; i < b && i < pk.length; i++) if (pk[i] > m) m = pk[i];
      var y = Math.max(1, Math.min(1, m * gain) * (h - 2));
      x2.fillRect(x, (h - y) / 2, 1, y);
    }
  }

  function paintMixer() {
    if (!mixer) return;
    mixer.hidden = !view.mixer;
    if (mixBtn) mixBtn.classList.toggle('on', view.mixer);
    if (!view.mixer) return;
    mixer.textContent = '';
    tracks.forEach(function (t) {
      var s = el('div', 'spd-strip' + (audible(t) ? '' : ' quiet'));
      s.style.setProperty('--c', t.color || '#7eb6ff');
      s.appendChild(el('b', '', t.name));
      s.appendChild(fader(t, 'pan', -100, 100, I.pan));
      var col = el('div', 'spd-col');
      var vf = fader(t, 'gain', 0, 200, I.volume);
      vf.classList.add('v');
      col.appendChild(vf);
      var vu = el('div', 'spd-vu v'); vu.appendChild(el('i')); vu.setAttribute('data-vu', t.id);
      col.appendChild(vu);
      s.appendChild(col);
      s.appendChild(el('small', '', db(t.gain / 100)));
      var bs = el('div', 'spd-hrow');
      var mb = btn('spd-ms m' + (t.mute ? ' on' : ''), 'M', I.mute);
      mb.addEventListener('click', function () { t.mute = !t.mute; levels(); setTrack(t, { mute: t.mute ? 1 : 0 }); paintAll(); });
      var sb = btn('spd-ms s' + (solo[t.id] ? ' on' : ''), 'S', I.solo);
      sb.addEventListener('click', function () { if (solo[t.id]) delete solo[t.id]; else solo[t.id] = 1; levels(); paintAll(); });
      bs.appendChild(mb); bs.appendChild(sb);
      s.appendChild(bs);
      mixer.appendChild(s);
    });
    var ms = el('div', 'spd-strip master');
    ms.appendChild(el('b', '', I.master));
    var col = el('div', 'spd-col');
    var w = el('label', 'spd-f v'); w.appendChild(el('span', '', 'Vol'));
    var f = el('input'); f.type = 'range'; f.min = 0; f.max = 150; f.value = Math.round((view.master == null ? 1 : view.master) * 100);
    f.setAttribute('aria-label', I.master);
    f.addEventListener('input', function () { view.master = parseInt(f.value, 10) / 100; if (master) master.gain.value = view.master; keep(); });
    w.appendChild(f); col.appendChild(w);
    var vu = el('div', 'spd-vu v'); vu.appendChild(el('i')); vu.setAttribute('data-vu', 'master'); col.appendChild(vu);
    ms.appendChild(col);
    ms.appendChild(el('small', '', db(view.master == null ? 1 : view.master)));
    mixer.appendChild(ms);
  }
  function db(g) { return g <= 0.001 ? '-∞ dB' : (20 * Math.log(g) / Math.LN10).toFixed(1) + ' dB'; }

  /* Levels: each track, the master, and the input on the armed track while recording or with the input on. */
  var mb2 = null;
  function peakOf(a) {
    if (!mb2 || mb2.length !== a.fftSize) mb2 = new Float32Array(a.fftSize);
    a.getFloatTimeDomainData(mb2);
    var p = 0;
    for (var i = 0; i < mb2.length; i++) { var v = mb2[i] < 0 ? -mb2[i] : mb2[i]; if (v > p) p = v; }
    return p;
  }
  function meters() {
    var held = {};
    (function frame() {
      var vals = {};
      Object.keys(strips).forEach(function (id) { vals[id] = peakOf(strips[id].a); });
      if (masterAn) vals.master = peakOf(masterAn);
      if (stream) Object.keys(inAn).forEach(function (id) { vals[id] = Math.max(vals[id] || 0, peakOf(inAn[id])); });
      Array.prototype.forEach.call(document.querySelectorAll('[data-vu]'), function (v) {
        var id = v.getAttribute('data-vu'), p = vals[id] || 0;
        held[id] = Math.max(p, (held[id] || 0) * 0.9);
        var dbv = held[id] > 0 ? 20 * Math.log(held[id]) / Math.LN10 : -60, w = Math.max(0, Math.min(100, (dbv + 60) / 60 * 100));
        var i = v.firstChild;
        if (v.classList.contains('v')) i.style.height = w + '%'; else i.style.width = w + '%';
        i.className = dbv > -3 ? 'hot' : (dbv > -12 ? 'warm' : '');
      });
      requestAnimationFrame(frame);
    })();
  }

  function paintHead() {
    var p = pos();
    if (phLine) phLine.style.left = (HW + p * pps()) + 'px';
    if (bbOut) bbOut.textContent = bbt(p);
    padNow();
    if (tOut) tOut.textContent = clock(p * 1000) + '.' + Math.floor((p * 10) % 10);
    if ((playing || recording) && scroll) { // keep the playhead in view
      var x = HW + p * pps();
      if (x > scroll.scrollLeft + scroll.clientWidth - 60) scroll.scrollLeft = x - HW - 40;
    }
  }
  function setHead(t) {
    var was = playing;
    if (was) stopPlay();
    head = Math.max(0, t);
    paintHead();
    if (was) play();
  }
  function paintTransport() {
    playBtn.classList.toggle('on', playing);
    recBtn.classList.toggle('on', recording);
    recBtn.disabled = busy && !recording;
    loopBtn.classList.toggle('on', !!view.loop);
    clickBtn.classList.toggle('on', !!view.click);
    box.classList.toggle('rec', recording);
    if (zoomIn) zoomIn.value = view.ppb;
    if (snapSel) snapSel.value = view.snap;
    if (countSel && view.count != null) countSel.value = view.count;
  }

  /* ---------- measure the delay ---------- */

  calGo.addEventListener('click', function () {
    if (busy || recording) return;
    busy = true;
    calGo.disabled = true;
    calRead.textContent = I.listening;
    (stream ? Promise.resolve() : openInput()).then(function () {
      var ids = armedIds();
      return capture([inputOf(trackOf(ids[0]))[0] || 0]);
    }).then(function () {
      var gap = 0.75, clicks = [], got = [], t0 = ac.currentTime + 0.4;
      for (var k = 0; k < 8; k++) clicks.push(0.5 + k * gap);
      var first = 0;
      onBlock = function (t, d) { if (t >= t0 - 0.05) { if (!got.length) first = t; got.push(d[0]); } };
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


  /* ---------- editing ---------- */

  function setTrack(t, data) {
    data.op = 'track_set'; data.track = t.id;
    return act(data).then(function (j) { if (!j.ok) say(j.error || '', true); else jsonT = ''; }).catch(function () { say(I.upfail, true); });
  }
  function setRegion(g, data) {
    data.op = 'take_set'; data.take = g.id;
    return act(data).then(function (j) { if (!j.ok) say(j.error || '', true); else { Object.assign(g, j.take); jsonR = ''; } }).catch(function () { say(I.upfail, true); });
  }
  function addTrack(name) {
    return act({ op: 'track_add', name: typeof name === 'string' ? name : '' }).then(function (j) {
      if (!j.ok) { say(j.error || '', true); return null; }
      tracks.push(j.track);
      paintAll();
      return j.track;
    }).catch(function () { say(I.upfail, true); return null; });
  }

  /* Click the ruler to move the playhead; drag along it to set the loop. */
  function bindRuler(ru) {
    var d0 = null;
    ru.addEventListener('pointerdown', function (e) {
      if (recording) return;
      var x = e.clientX - ru.getBoundingClientRect().left;
      d0 = { x: x, t: x / pps(), alt: e.altKey };
      ru.setPointerCapture(e.pointerId);
    });
    ru.addEventListener('pointermove', function (e) {
      if (!d0) return;
      var x = e.clientX - ru.getBoundingClientRect().left;
      if (Math.abs(x - d0.x) < 5 && !d0.loop) return;
      d0.loop = true;
      var a = snap(Math.min(d0.t, x / pps()), d0.alt), b = snap(Math.max(d0.t, x / pps()), d0.alt);
      view.a = a; view.b = b; view.loop = b > a;
      var lp = ru.querySelector('.spd-loopbar');
      lp.hidden = false; lp.classList.add('on');
      lp.style.left = (a * pps()) + 'px'; lp.style.width = ((b - a) * pps()) + 'px';
    });
    var end = function () {
      if (!d0) return;
      if (!d0.loop) setHead(snap(d0.t, d0.alt));
      else { keep(); paintTransport(); }
      d0 = null;
    };
    ru.addEventListener('pointerup', end);
    ru.addEventListener('pointercancel', end);
  }

  /* Drag a region to move it (to another track too), its ends to trim it. Snaps to the grid; Alt drags freely. */
  function bindRegion(d, g) {
    d.addEventListener('pointerdown', function (e) {
      if (recording || e.button > 0) return;
      e.stopPropagation();
      sel = g.id;
      Array.prototype.forEach.call(inner.querySelectorAll('.spd-reg.sel'), function (z) { z.classList.remove('sel'); });
      d.classList.add('sel');
      var r = d.getBoundingClientRect(), x = e.clientX - r.left, edge = Math.min(10, r.width / 4);
      drag = { g: g, d: d, mode: x < edge ? 'in' : (x > r.width - edge ? 'out' : 'move'), x0: e.clientX, y0: e.clientY, off: g.off || 0, tin: g.tin || 0, tout: g.tout || 0, track: g.track, moved: false, grab: (x / pps()) };
      d.setPointerCapture(e.pointerId);
      e.preventDefault();
    });
    d.addEventListener('pointermove', function (e) {
      var r0 = d.getBoundingClientRect(), x0 = e.clientX - r0.left, edge = Math.min(10, r0.width / 4);
      if (!drag || drag.g !== g) { d.style.cursor = x0 < edge || x0 > r0.width - edge ? 'ew-resize' : 'grab'; return; }
      if (Math.abs(e.clientX - drag.x0) + Math.abs(e.clientY - drag.y0) > 3) drag.moved = true;
      if (!drag.moved) return;
      var dt = (e.clientX - drag.x0) / pps(), free = e.altKey, ms = function (s) { return Math.round(s * 1000); };
      if (drag.mode === 'move') {
        g.off = ms(snap(drag.off / 1000 + dt, free));
        var rows = rowsEl.querySelectorAll('.spd-row'), rr = rowsEl.getBoundingClientRect(), i = Math.floor((e.clientY - rr.top) / rowH);
        if (rows[i]) {
          var tid = parseInt(rows[i].getAttribute('data-track'), 10);
          if (tid !== g.track) { g.track = tid; rows[i].querySelector('.spd-lane').appendChild(d); }
        }
      } else if (drag.mode === 'in') {
        var start = snap((drag.off) / 1000 + dt, free), shift = ms(start) - drag.off;
        shift = Math.max(-drag.tin, Math.min(shift, g.ms - drag.tin - drag.tout - 100));
        g.tin = drag.tin + shift; g.off = drag.off + shift;
      } else {
        var endT = snap((drag.off) / 1000 + (g.ms - drag.tin - drag.tout) / 1000 + dt, free);
        g.tout = Math.max(0, Math.min(g.ms - drag.tin - 100, ms(drag.off / 1000 + (g.ms - drag.tin) / 1000 - endT)));
      }
      d.style.left = (g.off / 1000 * pps()) + 'px';
      d.style.width = Math.max(4, trackLen(g) * pps()) + 'px';
    });
    var end = function () {
      if (!drag || drag.g !== g) return;
      var dd = drag;
      drag = null;
      if (!dd.moved) return;
      var data = { off: g.off, tin: g.tin, tout: g.tout };
      if (g.track !== dd.track) data.track = g.track;
      setRegion(g, data).then(paintAll);
    };
    d.addEventListener('pointerup', end);
    d.addEventListener('pointercancel', end);
    d.addEventListener('dblclick', function () {
      if (!mineOrFull(g)) return;
      var v = root.prompt(I.takename, g.name);
      if (v && v.trim()) act({ op: 'take_name', take: g.id, name: v.trim() }).then(function (j) { if (j.ok) { g.name = v.trim(); paintAll(); } else say(j.error || '', true); });
    });
  }

  function regionAt(t, onTrack) {
    var ms = t * 1000;
    return regions.filter(function (r) { return (!onTrack || r.track === onTrack) && ms > (r.off || 0) && ms < (r.off || 0) + trackLen(r) * 1000; })[0] || null;
  }
  function splitHere() {
    var g = null;
    regions.forEach(function (r) { if (r.id === sel) g = r; });
    var p = pos();
    if (!g || !regionAt(p) || regionAt(p, g.track) !== g) g = regionAt(p, armedIds()[0]) || regionAt(p);
    if (!g) { say(I.nosplit, true); return; }
    act({ op: 'take_split', take: g.id, at: Math.round(p * 1000) }).then(function (j) {
      if (!j.ok) { say(j.error || '', true); return; }
      var b = g._b;
      regions = regions.filter(function (r) { return r.id !== g.id; }).concat(j.takes.map(function (x) { x._b = b; return x; }));
      sel = j.takes[1].id;
      paintAll();
    }).catch(function () { say(I.upfail, true); });
  }
  function deleteSel() {
    var g = null;
    regions.forEach(function (r) { if (r.id === sel) g = r; });
    if (!g) return;
    if (!root.confirm(I.delask.replace('%s', g.name))) return;
    act({ op: 'take_del', take: g.id }).then(function (j) {
      if (!j.ok) { say(j.error || '', true); return; }
      regions = regions.filter(function (r) { return r.id !== g.id; });
      sel = 0;
      paintAll();
    }).catch(function () { say(I.upfail, true); });
  }

  /* ---------- record onto the armed track ---------- */

  function holdAwake(on) {
    if (on && navigator.wakeLock && navigator.wakeLock.request) navigator.wakeLock.request('screen').then(function (w) { wake = w; }).catch(function () {});
    if (!on && wake) { try { wake.release(); } catch (e) {} wake = null; }
  }
  /* Every armed track records at once, each from its own input on the interface. With none armed, a new track is
     made for you and armed. */
  function start() {
    if (busy || recording) return;
    busy = true;
    paintTransport();
    stopPlay();
    var ids0 = armedIds();
    var ready = ids0.length ? Promise.resolve(ids0) : addTrack(C.me).then(function (t) { if (!t) throw new Error('no track'); arm[t.id] = 1; return [t.id]; });
    ready.then(function (ids) {
      ensureAc();
      levels();
      return (stream ? ac.resume() : openInput()).then(function () {
        taps();
        var chs = [];
        ids.forEach(function (id) { inputOf(trackOf(id)).forEach(function (c) { if (chs.indexOf(c) < 0) chs.push(c); }); });
        recTracks = ids.map(function (id) { return { id: id, cols: inputOf(trackOf(id)).map(function (c) { return chs.indexOf(c); }) }; });
        return capture(chs);
      }).then(function () { return fetchAll(regions); }).then(function () {
        beatLen = beat();
        var count = (parseInt(countSel.value, 10) || 0) * sig()[0];
        recLag = lagSec();
        blocks = [];
        wantCap = true;
        var t0 = ac.currentTime + 0.15;
        downbeat = t0 + count * beatLen;
        recAt = head;
        startClicks(downbeat, count, downbeat - head, !!view.click);
        passes = []; playNodes = [];
        pass(head, downbeat, Infinity);
        recording = true;
        drumGo();
        busy = false;
        holdAwake(true);
        lives = recTracks.map(function (rt) {
          var d = el('div', 'spd-reg rec');
          d.style.left = (recAt * pps()) + 'px';
          d.appendChild(el('span', 'spd-rl', I.recshort));
          return { id: rt.id, el: d };
        });
        paintAll();
        paintTransport();
        say(count ? I.counting : I.recording);
        var limit = R.maxmin * 60;
        tickT = setInterval(function () {
          var s = ac.currentTime - downbeat;
          if (s >= 0 && sayEl.textContent === I.counting) say(I.recording);
          lives.forEach(function (l) { l.el.style.width = Math.max(0, s * pps()) + 'px'; });
          if (s < 0 && bbOut) bbOut.textContent = '-' + Math.ceil(-s / beatLen);
          else paintHead();
          if (s > limit) stop();
        }, 60);
      });
    }).catch(function () { busy = false; paintTransport(); });
  }

  function dropLives() { lives.forEach(function (l) { l.el.remove(); }); lives = []; }

  function stop() {
    if (!recording) return;
    recording = false;
    wantCap = false;
    stopClicks();
    drumHalt();
    playNodes.forEach(function (n) { try { n.stop(); } catch (e) {} });
    playNodes = []; passes = [];
    clearInterval(tickT);
    holdAwake(false);
    var from = startIndex(capStart, downbeat, recLag, capRate), got = blocks;
    blocks = [];
    var col = function (c) { return join(got.map(function (b) { return b[c] || b[0]; }), from); };
    var first = got.length ? col(0) : new Float32Array(0);
    if (first.length < capRate * 0.3) { say(I.tooshort, true); dropLives(); paintAll(); paintTransport(); return; }
    var ms = Math.round(first.length / capRate * 1000), lag = Math.round(recLag * 1000), off = Math.round(recAt * 1000), bp = view.click ? bpm() : 0;
    busy = true;
    paintTransport();
    say(I.encoding);
    var chain = Promise.resolve();
    recTracks.forEach(function (rt) {
      chain = chain.then(function () {
        var t = trackOf(rt.id);
        return encode(rt.cols.map(col), capRate).then(function (mp3) {
          var n = regions.filter(function (r) { return r.track === rt.id; }).length + 1;
          queue.push({ blob: mp3, ms: ms, lag: lag, bpm: bp, name: (t ? t.name + ' · ' : '') + I.take + ' ' + n, off: off, rate: fitRate(new Float32Array(0), capRate).rate, track: rt.id });
        });
      });
    });
    chain.then(sendAll).catch(function (e) { say((e && e.message) || I.encfail, true); busy = false; paintTransport(); });
  }

  /* ---------- bounce: the mix you hear, in stereo, to one MP3 ---------- */

  function bounce() {
    if (recording || busy) return;
    var heard = regions.filter(function (r) { var t = trackOf(r.track); return t && audible(t) && !r.mix; });
    if (!heard.length) { say(I.nothing, true); return; }
    stopPlay();
    busy = true; paintTransport(); bounceBtn.disabled = true;
    say(I.mixing);
    var rate = 44100, OAC = root.OfflineAudioContext || root.webkitOfflineAudioContext;
    Promise.all([fetchAll(regions), drums.on ? loadKit() : null]).then(function () {
      var end = heard.reduce(function (m, r) { return Math.max(m, (r.off || 0) / 1000 + trackLen(r)); }, 0);
      var oc = new OAC(2, Math.max(1, Math.ceil((end + 0.1) * rate)), rate), outs = {};
      var mg = oc.createGain(); mg.gain.value = view.master == null ? 1 : view.master; mg.connect(oc.destination);
      schedule(oc, function (t) {
        if (!outs[t.id]) {
          var g = oc.createGain(); g.gain.value = audible(t) ? t.gain / 100 : 0;
          var p = oc.createStereoPanner ? oc.createStereoPanner() : null;
          if (p) { p.pan.value = t.pan / 100; g.connect(p); p.connect(mg); } else g.connect(mg);
          outs[t.id] = g;
        }
        return outs[t.id];
      }, 0, 0, Infinity);
      if (drums.on && kitLoading) {
        var dg = oc.createGain(), st = stepLen(), nn = stepsPerBar();
        dg.gain.value = drums.vol / 100; dg.connect(mg);
        for (var k = 0; k * st < end; k++) stepHits(oc, dg, k % nn, k * st);
      }
      return oc.startRendering();
    }).then(function (b) {
      var L = b.getChannelData(0), Rr = b.getChannelData(1), pk = 0, i;
      for (i = 0; i < L.length; i++) pk = Math.max(pk, Math.abs(L[i]), Math.abs(Rr[i]));
      if (pk > 0.98) for (i = 0; i < L.length; i++) { L[i] *= 0.98 / pk; Rr[i] *= 0.98 / pk; }
      return encode([L, Rr], rate).then(function (mp3) {
        var n = regions.filter(function (r) { return r.mix; }).length + 1;
        queue.push({ blob: mp3, ms: Math.round(L.length / rate * 1000), lag: 0, bpm: 0, name: I.mixname.replace('%d', n), off: 0, rate: rate, mix: true });
        return sendAll();
      });
    }).catch(function (e) { busy = false; paintTransport(); say((e && e.message) || I.encfail, true); }).then(function () { bounceBtn.disabled = false; });
  }

  /* MP3 (mono or stereo), in slices so the page keeps drawing. */
  function encode(chs, rate) {
    if (!root.lamejs || !root.lamejs.Mp3Encoder) return Promise.reject(new Error(I.encfail));
    var fits = chs.map(function (c) { return fitRate(c, rate); }), r2 = fits[0].rate;
    var pcm = fits.map(function (f) { return toInt16(f.data); });
    var enc = new root.lamejs.Mp3Encoder(pcm.length, r2, R.kbps || 192);
    var parts = [], at = 0, step = 1152 * 64, n = pcm[0].length;
    return new Promise(function (done) {
      (function slice() {
        var end = Math.min(n, at + step);
        for (var i = at; i < end; i += 1152) {
          var e2 = Math.min(end, i + 1152);
          var b = pcm.length > 1 ? enc.encodeBuffer(pcm[0].subarray(i, e2), pcm[1].subarray(i, e2)) : enc.encodeBuffer(pcm[0].subarray(i, e2));
          if (b.length) parts.push(b);
        }
        at = end;
        if (at < n) { say(I.encoding + ' ' + Math.round(at / n * 100) + '%'); setTimeout(slice, 0); return; }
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
  /* Upload what is waiting, one take at a time. */
  function sendAll() {
    if (!queue.length) { busy = false; paintTransport(); return Promise.resolve(); }
    busy = true;
    return send(queue[0]).then(function (ok) { if (ok) { queue.shift(); return sendAll(); } });
  }
  function send(p) {
    if (R.max && p.blob.size > R.max) {
      busy = false; paintTransport();
      say(I.toobig.replace('%s', R.maxtext), true);
      keepLocal();
      return Promise.resolve(false);
    }
    var fd = new FormData();
    fd.append('action', 'songpress_session_live');
    fd.append('n', C.n);
    fd.append('id', String(C.id));
    fd.append('op', 'take');
    ['name', 'ms', 'lag', 'bpm', 'off', 'rate', 'track'].forEach(function (k) { fd.append(k, String(p[k] == null ? '' : p[k])); });
    if (p.mix) fd.append('mix', '1');
    fd.append('file', p.blob, 'take.mp3');
    say(I.uploading);
    return form(C.ajax, fd).then(function (x) {
      if (!x.j && C.alt && (x.r.status === 400 || x.r.status === 403 || x.r.status === 404)) return form(C.alt, fd);
      return x;
    }).then(function (x) {
      if (!x.j || !x.j.ok) { busy = false; paintTransport(); say((x.j && x.j.error) || I.upfail, true); keepLocal(); return false; }
      var k = $('spr-keep'); if (k) k.remove();
      lives = lives.filter(function (l) { if (l.id === p.track) { l.el.remove(); return false; } return true; });
      say(x.j.take.mix ? (x.j.audio ? I.bounced : I.bouncedme).replace('%s', x.j.take.name) : I.saved.replace('%s', x.j.take.name));
      regions.push(x.j.take);
      if (!trackOf(x.j.take.track)) jsonT = '';
      paintAll();
      if (root.SPLive) root.SPLive.pullSoon();
      return true;
    }).catch(function () { busy = false; paintTransport(); say(I.upfail, true); keepLocal(); return false; });
  }
  /* Takes that could not be saved stay on the page: try again, or download them. */
  function keepLocal() {
    var k = $('spr-keep');
    if (k) k.remove();
    dropLives();
    paintAll();
    if (!queue.length) return;
    k = el('div', 'spr-keep');
    k.id = 'spr-keep';
    var again = btn('spe-btn', I.retry);
    again.addEventListener('click', function () { paintTransport(); sendAll(); });
    k.appendChild(again);
    queue.forEach(function (p, i) {
      var a = el('a', 'spe-btn', I.download + (queue.length > 1 ? ' ' + (i + 1) : ''));
      a.href = URL.createObjectURL(p.blob);
      a.download = (p.mix ? 'mix-' : 'take-') + new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-') + (queue.length > 1 ? '-' + (i + 1) : '') + '.mp3';
      k.appendChild(a);
    });
    sayEl.parentNode.insertBefore(k, sayEl.nextSibling);
  }

  /* ---------- controls, keys, and what the others changed ---------- */

  playBtn.addEventListener('click', function () { if (recording) stop(); else if (playing) stopPlay(); else play(); });
  stopBtn.addEventListener('click', function () { if (recording) stop(); else if (playing) stopPlay(); else { head = 0; paintHead(); } });
  homeBtn.addEventListener('click', function () { setHead(view.loop ? view.a : 0); });
  recBtn.addEventListener('click', function () { if (recording) stop(); else start(); });
  loopBtn.addEventListener('click', function () {
    if (!(view.b > view.a)) { view.a = snap(head); view.b = view.a + bar() * 4; }
    view.loop = !view.loop; keep(); paintAll(); paintTransport();
  });
  clickBtn.addEventListener('click', function () { view.click = !view.click; keep(); paintTransport(); });
  if (countSel) countSel.addEventListener('change', function () { view.count = countSel.value; keep(); });
  if (zoomIn) zoomIn.addEventListener('input', function () { view.ppb = parseInt(zoomIn.value, 10); keep(); paintAll(); });
  if (snapSel) snapSel.addEventListener('change', function () { view.snap = snapSel.value; keep(); });
  var sideBtn = $('spd-sidebtn');
  function paintSide() {
    var off = view.side === false;
    box.classList.toggle('noside', off);
    if (sideBtn) { sideBtn.setAttribute('aria-pressed', off ? 'false' : 'true'); sideBtn.classList.toggle('on', !off); }
  }
  if (sideBtn) sideBtn.addEventListener('click', function () { view.side = view.side === false; keep(); paintSide(); paintAll(); });
  paintSide();
  if (bounceBtn) bounceBtn.addEventListener('click', bounce);
  if (addBtn) addBtn.addEventListener('click', addTrack);
  [tempoIn, meterSel].forEach(function (f) { if (f) f.addEventListener('change', function () { paintAll(); paintPad(); }); });
  document.addEventListener('keydown', function (e) {
    var tg = e.target || {};
    if (e.metaKey || e.ctrlKey || /^(INPUT|TEXTAREA|SELECT)$/.test(tg.tagName || '') && !(tg.type === 'range' || tg.type === 'checkbox') || tg.isContentEditable) return;
    var k = e.key;
    if (k === ' ') { e.preventDefault(); playBtn.click(); }
    else if (k === 'r' || k === 'R') { e.preventDefault(); recBtn.click(); }
    else if (k === 's' || k === 'S') { e.preventDefault(); splitHere(); }
    else if (k === 'l' || k === 'L') { e.preventDefault(); loopBtn.click(); }
    else if (k === 'c' || k === 'C') { e.preventDefault(); clickBtn.click(); }
    else if ((k === 't' || k === 'T') && tapBtn) { e.preventDefault(); tapStart(); }
    else if ((k === 'd' || k === 'D') && dBtn) { e.preventDefault(); dBtn.click(); }
    else if (k === 'Home' || k === 'Enter') { e.preventDefault(); homeBtn.click(); }
    else if ((k === 'Delete' || k === 'Backspace') && sel) { e.preventDefault(); deleteSel(); }
    else if (k === '+' || k === '=') { view.ppb = Math.min(160, view.ppb * 1.25); keep(); paintAll(); paintTransport(); }
    else if (k === '-' || k === '_') { view.ppb = Math.max(4, view.ppb / 1.25); keep(); paintAll(); paintTransport(); }
  });
  var lastTempo = tempoIn.value + meterSel.value;

  root.SPRec = {
    busy: function () { return recording; },
    takes: function () {},
    sync: function (j) {
      if (drag || recording) return;
      var a = JSON.stringify(j.tracks || []), b = JSON.stringify(j.takes || []), tm = tempoIn.value + meterSel.value, ch = false;
      if (a !== jsonT && !(document.activeElement && document.activeElement.closest && document.activeElement.closest('.spd-hd,.spd-strip'))) {
        jsonT = a; tracks = j.tracks || []; ch = true;
        Object.keys(arm).forEach(function (id) { if (!trackOf(parseInt(id, 10))) delete arm[id]; });
      }
      if (b !== jsonR) {
        jsonR = b;
        var had = {};
        regions.forEach(function (r) { had[r.url] = r._b; });
        regions = (j.takes || []).map(function (r) { if (had[r.url]) r._b = had[r.url]; return r; });
        ch = true;
      }
      if (tm !== lastTempo) { lastTempo = tm; ch = true; paintPad(); }
      if (dval && dval.value !== lastDrums && document.activeElement && !(document.activeElement.closest && document.activeElement.closest('.spd-drumpad'))) { lastDrums = dval.value; drums = readDrums(); if (dOut) dOut.gain.value = drums.vol / 100; paintPad(); }
      if (ch) { levels(); paintAll(); }
    }
  };
  tracks = R.tracks || [];
  regions = R.takes || [];
  jsonT = JSON.stringify(tracks); jsonR = JSON.stringify(regions);
  root.addEventListener('resize', function () { if (!drag) paintAll(); });
  paintAll();
  paintTransport();
  paintLag();
  paintPad();
  if (drums.on) loadKit();
  root.addEventListener('beforeunload', function (e) { if (recording || queue.length) { e.preventDefault(); e.returnValue = ''; } });
})(window);
