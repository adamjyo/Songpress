/* SongPress session DAW: tracks stacked as lanes, each with its regions (takes) on a bars-and-beats timeline, a
   transport (play, stop, record, loop, click, count-in, tempo, time signature), a mixer, and recording from any
   input onto the armed tracks (each from its own input on the interface), lined up for headphone delay (AirPods and other Bluetooth headphones).

   Everyone in the session shares the tracks, the regions and the mix: changes go to the server (op=track_*, take_*)
   and come back to the others with the next pull. Arming, solo, the playhead, zoom, snap and the loop are each
   person's own. The maths is in session-recorder.js (SPRecMath), which tests/session-recorder.js checks.

   In the SongPress app for Mac (apps/songpress-native), the page gets window.SongPressNative: the app records the
   interface itself, every input it has, instead of the browser (which passes at most 2). The page asks it for the
   devices, opens one, starts and stops a take, and fetches each recorded channel back as raw 32-bit floats; it then
   encodes and uploads the take exactly as it does in a browser. Native capture times are epoch milliseconds, mapped
   onto the page's audio clock with getOutputTimestamp (acOf). Everywhere else the browser path is unchanged. */
(function (root) {
  'use strict';
  var C = root.SP_SS, X = root.SPRecMath;
  if (!C || !C.rec || !X || typeof document === 'undefined') return;
  var R = C.rec, I = R.i || {};
  var $ = function (id) { return document.getElementById(id); };
  var box = $('spr');
  if (!box) return;
  var measureLag = X.measureLag, join = X.join, fitRate = X.fitRate, toInt16 = X.toInt16, clock = X.clock, looksWireless = X.looksWireless;
  var startIndex = X.startIndex, trackLen = X.trackLen, place = X.place, peaks = X.peaks, padSec = X.padSec, segLen = X.segLen, fades = X.fades, fadeAt = X.fadeAt, fadeSteps = X.fadeSteps;

  var inSel = $('spr-in'), lvl = $('spr-lvl'), clip = $('spr-clip');
  var lagOut = $('spr-lag'), lagBtn = $('spr-measure'), cal = $('spr-cal'), calGo = $('spr-calgo'), calRead = $('spr-calread'), lagIn = $('spr-lagms'), onBtn = $('spr-on');
  var sayEl = $('spr-say'), recBtn = $('spd-rec'), playBtn = $('spd-play'), stopBtn = $('spd-stop'), homeBtn = $('spd-home'), loopBtn = $('spd-loop'), clickBtn = $('spd-click');
  var bbOut = $('spd-bb'), tOut = $('spd-t'), tempoIn = $('spd-tempo'), meterSel = $('spd-meter'), countSel = $('spd-count');
  var rulerEl = $('spd-ruler'), scroll = $('spd-scroll'), heads = $('spd-heads'), lanesEl = $('spd-lanes'), phLine = $('spd-ph'), loopEl = $('spd-loopbar');
  var zoomIn = $('spd-zoom'), snapSel = $('spd-snap'), addBtn = $('spd-add'), mixer = $('spd-mixer'), mixBtn = $('spd-mixbtn'), bounceBtn = $('spd-bounce');
  var AC = root.AudioContext || root.webkitAudioContext;
  var NAT = root.SongPressNative && root.SongPressNative.audio && root.SongPressNative.call ? root.SongPressNative : null;
  var nat = { info: null, lv: [], chs: [], start: 0, natOut: '' };

  var ac = null, stream = null, src = null, split = null, an = null, cap = null, capMode = '', inAn = {}, tapNodes = [];
  var blocks = [], capStart = 0, capRate = 48000, wantCap = false, onBlock = null;
  var recAt = 0, recording = false, busy = false, downbeat = 0, clickTimer = 0, beatLen = 0.5, tickT = 0, recLag = 0, recTracks = [], lives = [], queue = [];
  var meterOn = false, peakHold = 0, clipAt = 0, wake = null;
  var outLabel = '';
  var tracks = [], regions = [], pool = [], jsonT = '', jsonR = '', bufs = {}, solo = {}, arm = {}, sel = 0, drag = null;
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

  if (!AC || (!NAT && (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia))) {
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
    var want = Math.max(end + bar() * 4, head + bar() * 2, bar() * 16, laneView() / pps());
    return Math.ceil(want / bar()) * bar();
  }

  /* ---------- zoom: from the whole song on screen to a few beats ---------- */

  var ZOOM_MAX = 160; // pixels per beat, zoomed all the way in
  function laneView() { return Math.max(120, (scroll ? scroll.clientWidth : 800) - (HW || 0)); }
  function songEnd() { return regions.reduce(function (m, r) { return Math.max(m, (r.off || 0) / 1000 + trackLen(r)); }, 0); }
  /* Zoomed all the way out, the whole song and a little after it fits the lanes, however long it is; a short or
     empty session can still zoom out to 16 bars. */
  function zoomMin() {
    var len = Math.max(songEnd() + bar() * 4, bar() * 16, (marks.length ? Math.max.apply(null, marks.map(markEnd)) / 1000 + bar() * 2 : 0));
    return Math.min(4, Math.max(0.02, laneView() / (len / beat())));
  }
  function zoomTo(ppb) { view.ppb = Math.max(zoomMin(), Math.min(ZOOM_MAX, ppb)); keep(); paintAll(); paintTransport(); }
  function zoomFit() { zoomTo(zoomMin()); if (scroll) scroll.scrollLeft = 0; }
  function sliderOf(ppb) { var lo = zoomMin(); return Math.round(1000 * Math.log(Math.max(lo, ppb) / lo) / Math.log(ZOOM_MAX / lo)); }
  function ppbOf(v) { var lo = zoomMin(); return lo * Math.pow(ZOOM_MAX / lo, v / 1000); }
  /* Grid lines on the lanes: beats, bars, or every few bars, so they never run together when zoomed far out. */
  function gridPx() {
    var bp = beat() * pps(), br = bar() * pps(), every = Math.max(1, Math.ceil(36 / br));
    return { beat: bp >= 5 ? bp : (br >= 5 ? br : br * every), bar: br >= 5 ? br : br * every };
  }

  /* ---------- markers: named points on the timeline (Intro, Verse, Chorus…), shared by everyone ---------- */

  var mval = $('spd-marksval'), markBtn = $('spd-mark');
  function readMarks() {
    var d = null;
    try { d = JSON.parse((mval && mval.value) || '[]'); } catch (e) {}
    return (Array.isArray(d) ? d : []).filter(function (m) { return m && typeof m.t === 'number'; }).sort(function (a, b) { return a.t - b.t; });
  }
  var marks = readMarks(), lastMarks = mval ? mval.value : '';
  function saveMarks() {
    if (!mval) return;
    marks.sort(function (a, b) { return a.t - b.t; });
    mval.value = marks.length ? JSON.stringify(marks) : '';
    lastMarks = mval.value;
    mval.dispatchEvent(new Event('change', { bubbles: true }));
    paintAll();
  }
  function addMark() {
    if (!mval || recording) return;
    var t = Math.round(snap(pos()) * 1000), have = marks.filter(function (m) { return Math.abs(m.t - t) < 20; })[0];
    var n = root.prompt(have ? I.markedit : I.markname, have ? have.n : I.marker + ' ' + (marks.length + 1));
    if (n === null) return;
    n = n.trim().slice(0, 40);
    if (have) { if (n) have.n = n; else marks = marks.filter(function (m) { return m !== have; }); }
    else if (n) { // a new section runs 8 bars, or up to the next marker
      var nx = marks.filter(function (m) { return m.t > t; })[0], e = t + Math.round(bar() * 8 * 1000);
      marks.push({ t: t, e: nx && nx.t < e ? nx.t : e, n: n });
    }
    saveMarks();
  }
  /* Where a marker's section ends: its own end when it has one, otherwise the next marker, otherwise 8 bars on. */
  function markEnd(m) {
    if (typeof m.e === 'number' && m.e > m.t) return m.e;
    var nx = marks.filter(function (x) { return x.t > m.t; })[0];
    return nx ? nx.t : m.t + Math.round(bar() * 8 * 1000);
  }
  function editMark(m) {
    var n = root.prompt(I.markedit, m.n);
    if (n === null) return;
    n = n.trim().slice(0, 40);
    if (n) m.n = n;
    else { marks = marks.filter(function (x) { return x !== m; }); say(I.markgone.replace('%s', m.n)); }
    saveMarks();
  }
  function jumpMark(dir) {
    var p = pos() * 1000, list = dir > 0 ? marks.filter(function (m) { return m.t > p + 30; }) : marks.filter(function (m) { return m.t < p - 30; });
    if (!list.length) { if (dir < 0) setHead(0); return; }
    setHead((dir > 0 ? list[0] : list[list.length - 1]).t / 1000);
  }
  /* A marker is a section on the ruler, from its start to its end. Drag the middle to move it, drag either edge to
     resize it (snapped; Alt drags freely), click it to jump to its start, Shift-click it to loop it, double-click it to
     rename or remove it. */
  function markEl(m, k) {
    var f = el('b', 'spd-mk'), ms = function (x) { return x / 1000 * pps(); };
    var lh = el('i', 'spd-mk-h l'), rh = el('i', 'spd-mk-h r');
    var place = function () {
      var e = markEnd(m);
      f.style.left = ms(m.t) + 'px';
      f.style.width = Math.max(10, ms(e - m.t)) + 'px';
      f.title = m.n + ' · ' + bbt(m.t / 1000) + ' – ' + bbt(e / 1000) + '. ' + I.markjump;
      var z = inner && inner.querySelector('.spd-mkz[data-k="' + k + '"]');
      if (z) { z.style.left = (HW + ms(m.t)) + 'px'; z.style.width = Math.max(1, ms(e - m.t)) + 'px'; }
    };
    f.setAttribute('data-k', k);
    f.appendChild(lh);
    f.appendChild(el('span', '', m.n));
    f.appendChild(rh);
    place();
    var d0 = null;
    f.addEventListener('pointerdown', function (e) {
      e.stopPropagation();
      if (recording || e.button > 0) return;
      var mode = e.target === lh ? 'l' : (e.target === rh ? 'r' : 'move');
      d0 = { x: e.clientX, t: m.t, e: markEnd(m), mode: mode, moved: false, shift: e.shiftKey };
      f.setPointerCapture(e.pointerId);
    });
    f.addEventListener('pointermove', function (e) {
      if (!d0) return;
      var dx = e.clientX - d0.x, dt = dx / pps(), min = 50;
      if (!d0.moved && Math.abs(dx) < 4) return;
      d0.moved = true;
      f.classList.add('drag');
      var sn = function (ms0) { return Math.round(snap(ms0 / 1000 + dt, e.altKey) * 1000); };
      if (d0.mode === 'move') { m.t = sn(d0.t); m.e = m.t + (d0.e - d0.t); }
      else if (d0.mode === 'l') { m.t = Math.min(sn(d0.t), d0.e - min); m.e = d0.e; }
      else { m.e = Math.max(sn(d0.e), m.t + min); }
      place();
    });
    var up = function () {
      if (!d0) return;
      var moved = d0.moved, shift = d0.shift;
      d0 = null;
      f.classList.remove('drag');
      if (moved) { saveMarks(); return; }
      if (shift) { view.a = m.t / 1000; view.b = markEnd(m) / 1000; view.loop = true; keep(); paintAll(); paintTransport(); }
      setHead(m.t / 1000);
    };
    f.addEventListener('pointerup', up);
    f.addEventListener('pointercancel', up);
    f.addEventListener('dblclick', function (e) { e.stopPropagation(); editMark(m); });
    f.addEventListener('contextmenu', function (e) { e.preventDefault(); e.stopPropagation(); d0 = null; rulerMenu(m, (e.clientX - f.parentNode.getBoundingClientRect().left) / pps(), e.clientX, e.clientY); });
    holdMenu(f, function (x, y) { d0 = null; rulerMenu(m, m.t / 1000, x, y); });
    if (m.c) f.style.setProperty('--mk', m.c);
    return f;
  }

  /* ---------- the input and the headphone delay (from the recorder) ---------- */

  /* ---------- the delay ---------- */

  function route() { return (inSel.value || 'default') + '|' + (outLabel || 'default'); }
  function guessLag() {
    if (NAT) return nat.info && nat.info.latency ? nat.info.latency : 0; // acOf already counts the output delay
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
    if (NAT) return natList();
    if (!navigator.mediaDevices.enumerateDevices) return Promise.resolve();
    return navigator.mediaDevices.enumerateDevices().then(function (ds) {
      var keep = inSel.value || saved.dev;
      inSel.textContent = '';
      var n = 0;
      ds.forEach(function (d) {
        if (d.kind === 'audiooutput' && (d.deviceId === 'default' || !outLabel)) outLabel = (d.label || '').replace(/^Default - /, '');
        if (d.kind !== 'audioinput' || d.deviceId === 'communications') return;
        var lb = d.label || (I.input + ' ' + (++n));
        if (d.deviceId === 'default') lb = I.sysdef.replace('%s', lb.replace(/^Default - /, ''));
        var o = el('option', '', lb);
        o.value = d.deviceId;
        inSel.appendChild(o);
      });
      if (!inSel.options.length) { var o = el('option', '', I.defmic); o.value = ''; inSel.appendChild(o); }
      if (keep && Array.prototype.some.call(inSel.options, function (o) { return o.value === keep; })) inSel.value = keep;
      paintLag();
    }).catch(function () {});
  }

  function channels() {
    if (NAT) return Math.max(1, Math.min(64, (nat.info && nat.info.channels) || 1));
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
    if (NAT) return natGraph();
    if (src) { try { src.disconnect(); } catch (e) {} }
    src = ac.createMediaStreamSource(stream);
    var n = channels();
    split = ac.createChannelSplitter(n);
    src.connect(split);
    if (n !== nCh) { nCh = n; store('sp_rec_n', n); paintAll(); }
    var tag = $('spd-chans');
    if (!tag && inSel.parentNode) { tag = el('span', 'spd-chans'); tag.id = 'spd-chans'; inSel.parentNode.appendChild(tag); }
    if (tag) { tag.textContent = n === 1 ? I.chan1 : I.chans.replace('%d', n); tag.title = I.chanstip.replace('%d', n); }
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
    if (NAT) { if (stream && !recording) natTaps(); return; }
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
    if (NAT) { nat.chs = chs.slice(); return Promise.resolve(); }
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

  /* What the browser is really listening to, by name, so a wrong device is plain to see. */
  var liveLabel = '', liveGone = '';
  function paintLive() {
    var t = liveLabel ? I.listento.replace('%s', liveLabel) : '';
    inSel.title = t;
    var tag = $('spd-inlive');
    if (!tag && box) { tag = el('span', 'spd-inlive'); tag.id = 'spd-inlive'; inSel.parentNode.insertBefore(tag, inSel.nextSibling); }
    var o = inSel.options[inSel.selectedIndex], shown = o ? o.textContent : '';
    var same = !liveLabel || shown === liveLabel || shown.indexOf('(' + liveLabel + ')') >= 0 || liveLabel.indexOf(shown) === 0;
    if (tag) { tag.textContent = same ? '' : I.listento.replace('%s', liveLabel); tag.title = t; } // only when the browser is not using the device shown
  }
  function openInput() {
    if (NAT) return natOpen();
    ensureAc();
    var dev = inSel.value || saved.dev;
    var audio = { echoCancellation: false, noiseSuppression: false, autoGainControl: false, channelCount: { ideal: 32 } };
    if (dev) audio.deviceId = { exact: dev };
    if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
    return ac.resume().then(function () {
      return navigator.mediaDevices.getUserMedia({ audio: audio }).catch(function (e) {
        if (dev && e && (e.name === 'OverconstrainedError' || e.name === 'NotFoundError')) { // the chosen device is gone (unplugged): say so, then use the system default
          var gone = inSel.options[inSel.selectedIndex] ? inSel.options[inSel.selectedIndex].textContent : '';
          delete audio.deviceId;
          return navigator.mediaDevices.getUserMedia({ audio: audio }).then(function (s2) { s2._gone = gone; return s2; });
        }
        throw e;
      });
    }).then(function (s) {
      stream = s;
      var tr = s.getAudioTracks()[0], st = tr && tr.getSettings ? tr.getSettings() : {};
      if (st.deviceId) saved.dev = st.deviceId;
      liveLabel = ((tr && tr.label) || '').replace(/^Default - /, '');
      liveGone = s._gone || '';
      return listInputs();
    }).then(function () {
      if (saved.dev && Array.prototype.some.call(inSel.options, function (o) { return o.value === saved.dev; })) inSel.value = saved.dev;
      else if (inSel.selectedIndex < 0 && inSel.options.length) inSel.selectedIndex = 0;
      graph();
    }).then(opened).catch(function (e) {
      say((e && e.name === 'NotAllowedError') ? I.denied : (I.nomic + (e && e.message ? ' (' + e.message + ')' : '')), true);
      throw e;
    });
  }
  function opened() {
      box.classList.add('live');
      if (onBtn) onBtn.textContent = I.inputon;
      meter();
      paintLag();
      paintLive();
      if (liveGone) say(I.ingone.replace('%1$s', liveGone).replace('%2$s', liveLabel), true);
      else if (!measured() && !recording) say(looksWireless(outLabel, ac.outputLatency) ? I.btwarn : I.ready);
  }

  /* ---------- the SongPress app's own recorder (see the top of this file) ---------- */

  /* Epoch milliseconds (the app's clock for a captured sample) to this page's audio clock, at the moment that
     time was heard: getOutputTimestamp pairs the context time now leaving the speakers with performance time. */
  function acOf(ms) {
    var ts = ac.getOutputTimestamp ? ac.getOutputTimestamp() : null;
    if (!ts || !ts.performanceTime) ts = { contextTime: ac.currentTime, performanceTime: root.performance.now() };
    var origin = root.performance.timeOrigin || (Date.now() - root.performance.now());
    return ts.contextTime + (ms - (origin + ts.performanceTime)) / 1000;
  }
  function natList() {
    return NAT.call('devices', {}).then(function (r) {
      var keep = inSel.value || saved.dev;
      inSel.textContent = '';
      if (r && r.output) outLabel = r.output;
      ((r && r.inputs) || []).forEach(function (d) {
        var o = el('option', '', d.name + ' (' + (d.channels === 1 ? I.chan1 : I.chans.replace('%d', d.channels)) + ')');
        o.value = d.id;
        if (d.isDefault && !keep) keep = d.id;
        inSel.appendChild(o);
      });
      if (!inSel.options.length) { var o = el('option', '', I.defmic); o.value = ''; inSel.appendChild(o); }
      if (keep && Array.prototype.some.call(inSel.options, function (o) { return o.value === keep; })) inSel.value = keep;
      paintLag();
    }).catch(function () {});
  }
  function natOpen() {
    ensureAc();
    var dev = inSel.value || saved.dev;
    return ac.resume().then(function () { return natList(); }).then(function () {
      if (dev && Array.prototype.some.call(inSel.options, function (o) { return o.value === dev; })) inSel.value = dev;
      return NAT.call('open', { id: inSel.value || '' });
    }).then(function (info) {
      nat.info = info;
      stream = { native: true, getTracks: function () { return []; }, getAudioTracks: function () { return []; } };
      if (info.id) { saved.dev = info.id; inSel.value = info.id; }
      liveLabel = ''; // the menu shows the app's own device by name, so there is nothing else to say
      liveGone = '';
      capRate = info.rate || capRate;
      graph();
      opened();
    }).catch(function (e) {
      say(I.nomic + (e && e.message ? ' (' + e.message + ')' : (e ? ' (' + e + ')' : '')), true);
      throw e;
    });
  }
  function natGraph() {
    var n = channels();
    if (n !== nCh) { nCh = n; store('sp_rec_n', n); paintAll(); }
    var tag = $('spd-chans');
    if (!tag && inSel.parentNode) { tag = el('span', 'spd-chans'); tag.id = 'spd-chans'; inSel.parentNode.appendChild(tag); }
    if (tag) { tag.textContent = n === 1 ? I.chan1 : I.chans.replace('%d', n); tag.title = (I.natchans || '%d').replace('%d', n); }
    natTaps();
  }
  /* Meters read the app's levels (the loudest sample of each input, about 20 times a second) through the same
     getFloatTimeDomainData an analyser has, so the meter code does not need to know. */
  function natAn(chs) {
    return { fftSize: 32, getFloatTimeDomainData: function (b) {
      var p = 0;
      chs.forEach(function (c) { p = Math.max(p, nat.lv[c] || 0); });
      for (var i = 0; i < b.length; i++) b[i] = 0;
      b[0] = p;
    } };
  }
  function natTaps() {
    inAn = {};
    var ids = armedIds();
    an = natAn(ids.length ? inputOf(trackOf(ids[0])) : [0]);
    ids.forEach(function (id) { inAn[id] = natAn(inputOf(trackOf(id))); });
  }
  /* One recorded channel back from the app, from sample `from` on: k is its place in the channels asked for. It
     comes in pieces of a million samples (32-bit floats, base64), so no single message is huge. */
  function natChannel(take, k, from) {
    from = Math.max(0, Math.min(from || 0, take.frames || 0));
    var out = new Float32Array(Math.max(0, (take.frames || 0) - from)), at = 0, STEP = 1048576;
    function next() {
      if (at >= out.length) return Promise.resolve(out);
      return NAT.call('read', { take: take.id, k: k, from: from + at, count: Math.min(STEP, out.length - at) }).then(function (b64) {
        var bin = atob(b64 || ''), u8 = new Uint8Array(bin.length);
        for (var i = 0; i < bin.length; i++) u8[i] = bin.charCodeAt(i);
        var got = new Float32Array(u8.buffer, 0, u8.length >> 2);
        if (!got.length) return out.subarray(0, at);
        out.set(got, at);
        at += got.length;
        return next();
      });
    }
    return next();
  }
  if (NAT) {
    NAT.onLevels = function (lv) { nat.lv = lv || []; };
    NAT.onDevices = function () { listInputs(); };
  }

  inSel.addEventListener('change', function () { store('sp_rec_dev', inSel.value); saved.dev = inSel.value; if (stream && !recording) openInput().catch(function () {}); });
  if (onBtn) onBtn.addEventListener('click', function () { if (!stream) openInput().catch(function () {}); });
  if (!NAT && navigator.mediaDevices && navigator.mediaDevices.addEventListener) navigator.mediaDevices.addEventListener('devicechange', function () { if (stream) listInputs(); });
  // Chrome remembers the permission: list the inputs by name straight away. The app lists its own straight away too.
  if (NAT) listInputs();
  else if (navigator.permissions && navigator.permissions.query) {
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
  /* A starter comes in with no length when the site did not know it: the file tells us, once, for everyone. */
  function learnLen(r) {
    if (r.ms || !r._b || !r._b.buf) return false;
    r.ms = Math.round(r._b.buf.duration * 1000);
    act({ op: 'take_set', take: r.id, ms: r.ms }).catch(function () {});
    return true;
  }
  function fetchAll(rs) {
    return Promise.all(rs.map(function (r) { return fetchBuf(r).then(function (x) { r._b = x; learnLen(r); }, function () { r._b = null; }); }));
  }
  /* A starter region's file name: the name it came in with when that is a file name, otherwise the end of its address. */
  function fileLabel(g) {
    if (/\.[A-Za-z0-9]{2,4}$/.test(g.name || '')) return g.name;
    var f = String(g.url || '').split('?')[0].split('/').pop();
    try { f = decodeURIComponent(f); } catch (e) {}
    return f;
  }
  function trackOf(id) { for (var i = 0; i < tracks.length; i++) if (tracks[i].id === id) return tracks[i]; return null; }

  /* Regions from timeline position `from` until `until`, starting at audio-clock time `when`, into each track's strip
     (or `dest(track)` when bouncing). */
  function schedule(ctx, dest, from, when, until) {
    var nodes = [];
    regions.forEach(function (r) {
      var t = trackOf(r.track);
      if (!t || !r._b || (r.mix && dest) || r.mute) return; // a muted region is a take kept but not used
      var pl = place(r, from);
      if (!pl) return;
      var dur = Math.min(pl.dur, until - from - pl.wait);
      if (dur <= 0.005) return;
      nodes.push(voice(ctx, r, pl, when, dur, dest ? dest(t) : strip(t).g));
    });
    return nodes;
  }

  /* One region sounding into `out`: its level, its fades, and its loop when it has one. `pl` is from place(). */
  function voice(ctx, r, pl, when, dur, out) {
    var s = ctx.createBufferSource(), g = ctx.createGain(), base = (r.gain == null ? 100 : r.gain) / 100, at = when + pl.wait;
    s.buffer = r._b.buf;
    if (pl.loop) { s.loop = true; s.loopStart = Math.min(pl.loop.a, r._b.buf.duration); s.loopEnd = Math.min(pl.loop.b, r._b.buf.duration); }
    g.gain.value = base;
    var steps = fadeSteps(r, trackLen(r) - pl.dur);
    steps.forEach(function (st) {
      var v = Math.max(0.0001, st[1] * base);
      if (st[2] === 'set') g.gain.setValueAtTime(v, at + st[0]); else g.gain.linearRampToValueAtTime(st[1] === 0 ? 0 : v, at + st[0]);
    });
    s.connect(g);
    g.connect(out);
    s.start(at, Math.min(pl.from, r._b.buf.duration), dur);
    return s;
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

  function quiet() { if (root.SPP) root.SPP.cancel(); } // the session makes its own sound: the app's player bar lets go
  function play(from) {
    if (busy) return Promise.resolve();
    quiet();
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
  /* A change to a region or a track says which of its revs it was made on, so a change that waits offline can be
     told when someone else changed the same thing first (the site checks only changes sent from the outbox). */
  function act(data) {
    if (!root.SPLive) return Promise.reject(new Error('offline'));
    if (data.base == null) {
      var on = /^take_/.test(data.op || '') ? regionOf(data.take) : (/^track_/.test(data.op || '') ? trackOf(data.track) : null);
      if (on && on.rev != null) data.base = on.rev;
    }
    return root.SPLive.post(data);
  }
  function regionOf(id) { for (var i = 0; i < regions.length; i++) if (regions[i].id === id) return regions[i]; for (i = 0; i < pool.length; i++) if (pool[i].id === id) return pool[i]; return null; }
  function mineOrFull(r) { return r.mine || C.full; }

  function paintAll() {
    if (drag) return;
    var keepX = scroll.scrollLeft, keepY = scroll.scrollTop;
    scroll.textContent = '';
    HW = document.querySelector('.spss-phone') || root.innerWidth < 700 ? 118 : 340;
    rowH = HW < 200 ? 88 : 84;
    var W = tlen() * pps();
    inner = el('div', 'spd-inner');
    inner.style.width = (HW + W) + 'px';
    inner.style.setProperty('--hw', HW + 'px');
    // the ruler: bars, with the loop above them
    var top = el('div', 'spd-top');
    var corner = el('div', 'spd-corner');
    var add = btn('spd-addt spd-ico', '+', I.addtrack);
    add.addEventListener('click', addTrack);
    corner.appendChild(add);
    var dupb = btn('spd-addt spd-ico', '', I.duptrack);
    dupb.innerHTML = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
    dupb.disabled = !tracks.length;
    dupb.addEventListener('click', function () { dupTrack(pickedTrack()); });
    corner.appendChild(dupb);
    var stb = btn('spd-addt spd-startb' + (tracks.some(function (x) { return x.song; }) ? ' has' : ''), I.starter, I.startertip);
    stb.addEventListener('click', function () { if (picker) closePicker(); else openStarters(stb); });
    corner.appendChild(stb);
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
    marks.forEach(function (mk, k) { ru.appendChild(markEl(mk, k)); });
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
    tracks.forEach(function (t) {
      rowsEl.appendChild(row(t, W));
      if (view.open && view.open[t.id] && rawTakes(t).length > 1) rowsEl.appendChild(takeLanes(t, W));
    });
    lives.forEach(function (l) { var ln = rowsEl.querySelector('.spd-row[data-track="' + l.id + '"] .spd-lane'); if (ln) ln.appendChild(l.el); });
    inner.appendChild(rowsEl);
    marks.forEach(function (mk, k) { // each section, shaded faintly down the lanes
      var z = el('i', 'spd-mkz' + (k % 2 ? ' odd' : ''));
      z.setAttribute('data-k', k);
      if (mk.c) z.style.setProperty('--mk', mk.c);
      z.style.left = (HW + mk.t / 1000 * pps()) + 'px';
      z.style.width = Math.max(1, (markEnd(mk) - mk.t) / 1000 * pps()) + 'px';
      inner.appendChild(z);
    });
    var ph = el('i', 'spd-ph');
    ph.id = 'spd-ph';
    inner.appendChild(ph);
    phLine = ph;
    scroll.appendChild(inner);
    scroll.scrollLeft = keepX; scroll.scrollTop = keepY;
    paintMixer();
    paintHead();
  }

  /* ---------- track icons: built in, uploaded, or a SongPress profile photo ---------- */
  var ICONS = {
    vox: '<rect x="9" y="2.5" width="6" height="11.5" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21M8.5 21h7"/>',
    choir: '<circle cx="8" cy="8" r="3"/><circle cx="16.5" cy="8.5" r="2.5"/><path d="M2.5 20a5.5 5.5 0 0 1 11 0M13.5 15a5 5 0 0 1 8 4.5"/>',
    guitar: '<path d="M13.5 10.5l6-6M17.5 2.5l4 4"/><path d="M11.5 9.5c-1.6-1-3.8-.7-5 .9-.6.8-.6 1.7-1.6 2.3-1.5.9-2.7 2.5-2.2 4.4.5 2 2.5 3.6 4.6 3.9 2 .3 3.4-.9 4.2-2.4.5-1 1.4-1 2.2-1.6 1.6-1.2 1.9-3.4.9-5z"/><circle cx="8.5" cy="15.5" r="1.5"/>',
    acoustic: '<path d="M13 11l7-7M18 2l4 4"/><circle cx="9" cy="15" r="6.5"/><circle cx="9" cy="15" r="2"/>',
    bass: '<path d="M11.5 12.5l9.5-9.5M19 1.5l3.5 3.5"/><path d="M10 11.5c-1.4-.8-3.3-.4-4.3 1-.5.7-.6 1.5-1.4 2-1.4.8-2.4 2.3-1.9 4 .5 1.8 2.2 3.1 4.1 3.3 1.8.2 3-.8 3.6-2.1.4-.9 1.2-1 1.9-1.4 1.4-1 1.7-3 .8-4.5z"/><path d="M5.5 18.5l2.5-2.5"/>',
    keys: '<rect x="2" y="5" width="20" height="14" rx="1.5"/><path d="M7 12v7M12 12v7M17 12v7"/><path d="M5.5 5v7h3V5M10.5 5v7h3V5M15.5 5v7h3V5" fill="currentColor"/>',
    synth: '<rect x="2" y="12" width="20" height="9" rx="1.5"/><path d="M7 12v9M12 12v9M17 12v9"/><path d="M2 7.5c1.5-3.5 3.5-3.5 5 0s3.5 3.5 5 0 3.5-3.5 5 0 3.5 3.5 5 0"/>',
    drums: '<ellipse cx="12" cy="10" rx="8.5" ry="3"/><path d="M3.5 10v6.5c0 1.7 3.8 3 8.5 3s8.5-1.3 8.5-3V10M8 13v6.3M16 13v6.3"/><path d="M3 2.5l6.5 6M21 2.5l-6.5 6"/>',
    perc: '<circle cx="9" cy="9" r="5.5"/><path d="M13 13l7.5 7.5"/><path d="M17.5 2v2M21 6h-2M20.5 3l-1.5 1.5"/>',
    strings: '<path d="M8.5 7.5c-2 0-3.5 1.3-3.5 3 0 1 .8 1.5.8 2.2 0 .8-1.8 1.4-1.8 3.8 0 2.8 2.3 5 5 5 2.4 0 3-1.8 3.8-1.8.7 0 1.2.8 2.2.8 1.7 0 3-1.5 3-3.5"/><path d="M8 16l13-13M6 9.5l8.5 8.5"/>',
    brass: '<path d="M2 12h12M14 9l7-4v14l-7-4z"/><path d="M6 12V8M9 12V8M12 12V8"/><path d="M4 12c0 2.5 1.5 4 4.5 4H14"/>',
    sax: '<path d="M8 2.5h5M10.5 2.5V15a4 4 0 0 0 8 0v-2.5l3-2"/><path d="M9 7h3M9 10h3"/>',
    wave: '<path d="M2.5 12h1M6 9v6M9.5 5v14M13 8v8M16.5 10v4M20 7.5v9"/>',
    loop: '<path d="M17 2l3 3-3 3"/><path d="M4 11V9a4 4 0 0 1 4-4h12"/><path d="M7 22l-3-3 3-3"/><path d="M20 13v2a4 4 0 0 1-4 4H4"/>',
    fx: '<path d="M12 2.5l2 6.5 6.5 2-6.5 2-2 6.5-2-6.5-6.5-2L10 9z"/><path d="M19 3v3M17.5 4.5h3"/>',
    head: '<path d="M3.5 18v-5.5a8.5 8.5 0 0 1 17 0V18"/><rect x="2.5" y="14" width="5" height="7" rx="1.5"/><rect x="16.5" y="14" width="5" height="7" rx="1.5"/>'
  };
  var GUESS = [[/back|bgv|bvs?\b|choir|harmon|chorus/, 'choir'], [/vox|vocal|voice|sing|\bmic\b|lead v/, 'vox'], [/bass/, 'bass'], [/acoustic|nylon|uke|ukulele|mandolin|banjo/, 'acoustic'],
    [/gtr|guitar|lead|rhythm/, 'guitar'], [/key|piano|rhodes|organ|wurl|clav/, 'keys'], [/synth|pad|arp|moog/, 'synth'], [/drum|kit|kick|snare|overhead|\boh\b|toms?\b/, 'drums'],
    [/perc|shaker|tamb|conga|bongo|clap|cajon/, 'perc'], [/string|violin|viola|cello|fiddle/, 'strings'], [/brass|trumpet|horn|trombone|tuba/, 'brass'], [/sax|clarinet|flute|wind|oboe/, 'sax'],
    [/loop|sample/, 'loop'], [/fx|effect|noise/, 'fx'], [/click|monitor|cue|talk/, 'head']];
  function guessIcon(name) { var n = String(name || '').toLowerCase(); for (var i = 0; i < GUESS.length; i++) if (GUESS[i][0].test(n)) return GUESS[i][1]; return 'wave'; }
  function svgIcon(name) { var s = el('span', 'spd-gi'); s.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true">' + (ICONS[name] || ICONS.wave) + '</svg>'; return s; }
  function picIcon(url, crop) { var im = el('img'); im.src = url; im.alt = ''; im.loading = 'lazy'; if (crop) im.className = 'crop'; return im; }
  function iconFor(t) {
    if (t.iurl) return picIcon(t.iurl, t.icrop);
    var g = /^g:([a-z]+)$/.exec(t.icon || '');
    var s = svgIcon(g ? g[1] : guessIcon(t.name));
    if (!g) s.classList.add('auto');
    return s;
  }
  var picker = null, iconLib = null;
  function closePicker() { if (!picker) return; picker.remove(); picker = null; document.removeEventListener('pointerdown', pickerOut, true); document.removeEventListener('keydown', pickerKey, true); }
  function pickerOut(e) { if (picker && !picker.contains(e.target) && !(e.target.closest && e.target.closest('.spd-ib,.spd-tf,#spd-pool'))) closePicker(); }
  function pickerKey(e) { if (e.key === 'Escape') { e.stopPropagation(); closePicker(); } }
  function setIcon(t, icon) {
    return act({ op: 'track_set', track: t.id, icon: icon }).then(function (j) {
      if (!j.ok) { say(j.error || '', true); return; }
      Object.assign(t, j.track); jsonT = ''; paintAll();
    }).catch(function () { say(I.upfail, true); });
  }
  function uploadIcon(t, file) {
    if (file.size > 4 * 1048576) { say(I.icontoobig, true); return; }
    var fd = new FormData();
    fd.append('action', 'songpress_session_live'); fd.append('n', C.n); fd.append('id', String(C.id));
    fd.append('op', 'track_icon'); fd.append('track', String(t.id)); fd.append('file', file, file.name || 'icon.png');
    say(I.iconup);
    return form(C.ajax, fd).then(function (x) {
      if (!x.j && C.alt && (x.r.status === 400 || x.r.status === 403 || x.r.status === 404)) return form(C.alt, fd);
      return x;
    }).then(function (x) {
      if (!x.j || !x.j.ok) { say((x.j && x.j.error) || I.upfail, true); return; }
      say(I.iconsaved); iconLib = null;
      Object.assign(t, x.j.track); jsonT = ''; paintAll();
    }).catch(function () { say(I.upfail, true); });
  }
  function openPicker(t, anchor) {
    closePicker();
    picker = el('div', 'spd-ipick');
    picker.setAttribute('role', 'dialog');
    picker.setAttribute('aria-label', I.iconfor.replace('%s', t.name));
    var hd = el('div', 'spd-ip-hd');
    hd.appendChild(el('b', '', I.iconfor.replace('%s', t.name)));
    var x = btn('spd-ip-x', '×', I.close); x.addEventListener('click', closePicker); hd.appendChild(x);
    picker.appendChild(hd);
    var tabs = el('div', 'spd-ip-tabs'), body = el('div', 'spd-ip-body');
    tabs.setAttribute('role', 'tablist');
    var cur = /^g:|^$/.test(t.icon || '') ? 'g' : (/^p:/.test(t.icon) ? 'db' : 'up');
    var lists = { g: I.icbuiltin, up: I.icuploaded, db: I.icsongpress };
    function tile(icon, face, label) {
      var b = btn('spd-ip-t' + ((t.icon || '') === icon ? ' on' : ''), null, label);
      b.appendChild(face);
      if (label) b.appendChild(el('span', '', label));
      b.addEventListener('click', function () { closePicker(); setIcon(t, icon); });
      return b;
    }
    function fill() {
      body.textContent = '';
      Array.prototype.forEach.call(tabs.children, function (b) { b.setAttribute('aria-selected', b.getAttribute('data-k') === cur ? 'true' : 'false'); });
      var grid = el('div', 'spd-ip-grid' + (cur === 'g' ? '' : ' pics'));
      if (cur === 'g') {
        var auto = tile('', svgIcon(guessIcon(t.name)), I.icauto); auto.classList.add('auto'); grid.appendChild(auto);
        Object.keys(ICONS).forEach(function (k) { grid.appendChild(tile('g:' + k, svgIcon(k), I['ic_' + k] || k)); });
        body.appendChild(grid);
        return;
      }
      if (cur === 'up') {
        var lab = el('label', 'spd-ip-up');
        var fi = el('input'); fi.type = 'file'; fi.accept = 'image/png,image/jpeg,image/gif,image/webp';
        fi.addEventListener('change', function () { if (fi.files && fi.files[0]) { closePicker(); uploadIcon(t, fi.files[0]); } });
        lab.appendChild(fi); lab.appendChild(el('span', '', I.icupload));
        body.appendChild(lab);
      }
      var list = iconLib ? iconLib[cur === 'up' ? 'uploaded' : 'songpress'] : null;
      if (!list) {
        body.appendChild(el('p', 'spd-ip-note', I.icloading));
        act({ op: 'icons' }).then(function (j) { if (!j.ok) throw new Error(); iconLib = j; if (picker) fill(); }).catch(function () { if (picker) { body.lastChild.textContent = I.upfail; } });
        return;
      }
      if (!list.length) { body.appendChild(el('p', 'spd-ip-note', cur === 'up' ? I.icnoup : I.icnodb)); return; }
      if (cur === 'up') { list.forEach(function (c) { grid.appendChild(tile(c.icon, picIcon(c.url, c.crop), c.name)); }); body.appendChild(grid); return; }
      [['person', I.icpeople], ['band', I.icbands]].forEach(function (k) {
        var some = list.filter(function (c) { return (c.kind === 'band') === (k[0] === 'band'); });
        if (!some.length) return;
        var g = el('div', 'spd-ip-grid pics');
        some.forEach(function (c) { g.appendChild(tile(c.icon, picIcon(c.url, c.crop), c.name)); });
        body.appendChild(el('h4', 'spd-ip-h', k[1])); body.appendChild(g);
      });
    }
    Object.keys(lists).forEach(function (k) {
      var b = btn('spd-ip-tab', lists[k]); b.setAttribute('role', 'tab'); b.setAttribute('data-k', k);
      b.addEventListener('click', function () { cur = k; fill(); });
      tabs.appendChild(b);
    });
    picker.appendChild(tabs); picker.appendChild(body);
    (document.querySelector('.spd') || document.body).appendChild(picker);
    var a = anchor.getBoundingClientRect(), w = Math.min(340, root.innerWidth - 16);
    picker.style.width = w + 'px';
    picker.style.left = Math.max(8, Math.min(a.left, root.innerWidth - w - 8)) + 'px';
    picker.style.top = Math.max(8, Math.min(a.bottom + 6, root.innerHeight - 380)) + 'px';
    fill();
    document.addEventListener('pointerdown', pickerOut, true);
    document.addEventListener('keydown', pickerKey, true);
    var first = tabs.querySelector('[aria-selected="true"]'); if (first) first.focus();
  }

  /* The starter: a work marked Starter whose audio the session writes over. One per session. */
  function openStarters(anchor) {
    closePicker();
    picker = el('div', 'spd-ipick spd-starters');
    picker.setAttribute('role', 'dialog');
    picker.setAttribute('aria-label', I.starterhead);
    var hd = el('div', 'spd-ip-hd');
    hd.appendChild(el('b', '', I.starterhead));
    var x = btn('spd-ip-x', '×', I.close); x.addEventListener('click', closePicker); hd.appendChild(x);
    picker.appendChild(hd);
    picker.appendChild(el('p', 'spd-ip-note spd-st-tip', I.startertip));
    var body = el('div', 'spd-ip-body');
    body.appendChild(el('p', 'spd-ip-note', I.icloading));
    picker.appendChild(body);
    (document.querySelector('.spd') || document.body).appendChild(picker);
    var a = anchor.getBoundingClientRect(), w = Math.min(360, root.innerWidth - 16);
    picker.style.width = w + 'px';
    picker.style.left = Math.max(8, Math.min(a.left, root.innerWidth - w - 8)) + 'px';
    picker.style.top = Math.max(8, Math.min(a.bottom + 6, root.innerHeight - 400)) + 'px';
    document.addEventListener('pointerdown', pickerOut, true);
    document.addEventListener('keydown', pickerKey, true);
    act({ op: 'starters' }).then(function (j) {
      if (!picker) return;
      if (!j.ok) throw new Error();
      body.textContent = '';
      if (!j.starters.length) { body.appendChild(el('p', 'spd-ip-note', I.nostarters)); return; }
      var curT = tracks.filter(function (t) { return t.song; })[0];
      j.starters.forEach(function (s) {
        var on = s.id === j.current;
        var b = btn('spd-st' + (on ? ' on' : ''), null, s.title);
        b.disabled = !s.url;
        var tx = el('span', 'spd-st-t');
        tx.appendChild(el('b', '', s.title));
        tx.appendChild(el('small', '', [s.serial, s.tempo ? s.tempo + ' BPM' : '', s.key].filter(Boolean).join(' · ')));
        b.appendChild(svgIcon(s.url ? 'loop' : 'wave'));
        b.appendChild(tx);
        if (on || !s.url) b.appendChild(el('em', '', on ? I.current : I.noaudio));
        b.addEventListener('click', function () {
          if (on) { closePicker(); return; }
          if (curT && !root.confirm(I.starterswap.replace('%1$s', curT.name.replace(/^Starter:\s*/, '')).replace('%2$s', s.title))) return;
          closePicker();
          say(I.starterin);
          act({ op: 'starter', song: s.id }).then(function (r) {
            if (!r.ok) { say(r.error || '', true); return; }
            tracks = r.tracks; jsonT = JSON.stringify(tracks);
            takeIn(r.takes);
            say(I.starterok.replace('%s', s.title));
            paintAll();
            if (root.SPLive) root.SPLive.pullSoon();
          }).catch(function () { say(I.upfail, true); });
        });
        body.appendChild(b);
      });
    }).catch(function () { if (picker) body.firstChild.textContent = I.upfail; });
  }

  function row(t, W) {
    var r = el('div', 'spd-row' + (arm[t.id] ? ' armed' : '') + (audible(t) ? '' : ' quiet'));
    r.style.height = rowH + 'px';
    r.style.setProperty('--c', t.color || '#7eb6ff');
    r.setAttribute('data-track', t.id);
    var big = HW > 200, h = el('div', 'spd-hd' + (big ? ' big' : '') + (picked === t.id ? ' picked' : ''));
    h.addEventListener('pointerdown', function () { picked = t.id; Array.prototype.forEach.call(inner.querySelectorAll('.spd-hd.picked'), function (z) { z.classList.remove('picked'); }); h.classList.add('picked'); });
    h.addEventListener('contextmenu', function (e) { if (/^(INPUT|SELECT)$/.test(e.target.tagName)) return; e.preventDefault(); trackMenu(t, h, e.clientX, e.clientY); });
    var nm = el('input', 'spd-name');
    nm.value = t.name; nm.title = t.name; // long names (a starter's full file name) show whole on hover
    nm.setAttribute('aria-label', I.trackname);
    nm.addEventListener('change', function () { var v = nm.value.trim(); if (!v) { nm.value = t.name; return; } t.name = v; setTrack(t, { name: v }); });
    var top = el('div', 'spd-hrow');
    var ib = btn('spd-ib', null, I.iconfor.replace('%s', t.name));
    ib.appendChild(iconFor(t));
    ib.addEventListener('click', function () { if (picker) closePicker(); else openPicker(t, ib); });
    (big ? h : top).appendChild(ib);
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
    var nTk = rawTakes(t).length;
    if (nTk > 1) { // the take folder: open it to see every take in its own lane and swipe the best bits into the comp
      var open = !!(view.open && view.open[t.id]);
      var tf = btn('spd-ms spd-tf' + (open ? ' on' : ''), (open ? '\u25be ' : '\u25b8 ') + nTk, (I.folder || '%s').replace('%s', t.name));
      tf.setAttribute('aria-expanded', open ? 'true' : 'false');
      tf.addEventListener('click', function () { toggleFolder(t); });
      top.appendChild(tf);
    }
    h.appendChild(top);
    if (t.song) { // the starter: its file's name, with the tempo in it
      var sg = regions.filter(function (y) { return y.track === t.id; })[0], fn = sg ? fileLabel(sg) : '';
      if (fn) { var fl = el('small', 'spd-file', fn); fl.title = fn; h.appendChild(fl); h.classList.add('hasfile'); }
    }
    var ctl = el('div', 'spd-hrow spd-ctl');
    ctl.appendChild(inPicker(t));
    ctl.appendChild(fader(t, 'gain', 0, 200, I.volume));
    ctl.appendChild(knob(t));
    var x = btn('spd-x', '×', I.deltrack);
    x.addEventListener('click', function () {
      if (!root.confirm(I.deltrackask.replace('%s', t.name))) return;
      act({ op: 'track_del', track: t.id }).then(function (j) {
        if (!j.ok) { say(j.error || '', true); return; }
        tracks = tracks.filter(function (y) { return y.id !== t.id; });
        regions.forEach(function (y) { if (y.track === t.id) { y.bin = true; pool.push(y); } });
        regions = regions.filter(function (y) { return y.track !== t.id; });
        delete arm[t.id];
        paintPool();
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
    var gp = gridPx();
    lane.style.setProperty('--beat', gp.beat + 'px');
    lane.style.setProperty('--bar', gp.bar + 'px');
    lane.addEventListener('pointerdown', function (e) {
      if (e.target !== lane || recording) return;
      sel = 0;
      setHead(snap((e.clientX - lane.getBoundingClientRect().left) / pps(), e.altKey));
      Array.prototype.forEach.call(inner.querySelectorAll('.spd-reg.sel'), function (z) { z.classList.remove('sel'); });
    });
    lane.addEventListener('contextmenu', function (e) { if (e.target !== lane) return; e.preventDefault(); laneMenu(t, lane, e.clientX, e.clientY); });
    holdMenu(lane, function (x, y, e) { if (e.target === lane) laneMenu(t, lane, x, y); });
    var comped = isComped(t);
    regions.filter(function (g) { return g.track === t.id && (!comped || g.comp || g.mix); }).forEach(function (g) { lane.appendChild(region(g, t)); });
    r.appendChild(lane);
    return r;
  }

  /* Pan: a knob. Drag up or down (or use the wheel or arrow keys); double-click for center. */
  function knob(t) {
    var k = el('div', 'spd-kn'), ring = el('i');
    k.tabIndex = 0;
    k.setAttribute('role', 'slider');
    k.setAttribute('aria-label', I.pan + ': ' + t.name);
    k.setAttribute('aria-valuemin', '-100'); k.setAttribute('aria-valuemax', '100');
    k.appendChild(ring);
    var txt = function (v) { return v ? (v < 0 ? 'L' : 'R') + Math.abs(v) : 'C'; };
    function show() {
      var v = t.pan, a = v * 1.35;
      k.style.setProperty('--a', a + 'deg');
      ring.style.background = v ? 'conic-gradient(from ' + Math.min(0, a) + 'deg, var(--c) 0 ' + Math.abs(a) + 'deg, #2a2d33 0 270deg, transparent 0)' : '';
      k.setAttribute('aria-valuenow', String(v)); k.setAttribute('aria-valuetext', txt(v));
      k.title = 'Pan ' + txt(v);
    }
    var saveT = 0;
    function set(v, save) {
      v = Math.max(-100, Math.min(100, Math.round(v)));
      if (Math.abs(v) < 3) v = 0;
      if (v !== t.pan) { t.pan = v; levels(); show(); }
      clearTimeout(saveT);
      if (save) saveT = setTimeout(function () { setTrack(t, { pan: t.pan }); }, 250);
    }
    k.addEventListener('pointerdown', function (e) {
      e.preventDefault(); k.focus(); k.setPointerCapture(e.pointerId);
      var y0 = e.clientY, v0 = t.pan;
      k.classList.add('on');
      var mv = function (ev) { set(v0 + (y0 - ev.clientY) * (ev.shiftKey ? 0.25 : 1)); };
      var up = function () { k.removeEventListener('pointermove', mv); k.removeEventListener('pointerup', up); k.removeEventListener('pointercancel', up); k.classList.remove('on'); set(t.pan, true); };
      k.addEventListener('pointermove', mv); k.addEventListener('pointerup', up); k.addEventListener('pointercancel', up);
    });
    k.addEventListener('wheel', function (e) { e.preventDefault(); set(t.pan + (e.deltaY < 0 ? 5 : -5), true); }, { passive: false });
    k.addEventListener('keydown', function (e) {
      var d = { ArrowUp: 5, ArrowRight: 5, ArrowDown: -5, ArrowLeft: -5 }[e.key];
      if (e.key === 'Home' || e.key === '0') { e.preventDefault(); set(0, true); return; }
      if (d) { e.preventDefault(); e.stopPropagation(); set(t.pan + d, true); }
    });
    k.addEventListener('dblclick', function () { set(0, true); });
    show();
    return k;
  }

  function fader(t, k, lo, hi, label) {
    var w = el('label', 'spd-f spd-f-' + k);
    w.appendChild(el('span', '', k === 'pan' ? 'Pan' : 'Vol'));
    var f = el('input');
    f.type = 'range'; f.min = lo; f.max = hi; f.step = k === 'pan' ? 5 : 1; f.value = t[k];
    f.setAttribute('aria-label', label + ': ' + t.name);
    f.title = k === 'pan' ? (t.pan ? (t.pan < 0 ? 'L ' : 'R ') + Math.abs(t.pan) : 'C') : Math.round(t.gain) + '%';
    var fillv = function () { f.style.setProperty('--v', ((f.value - lo) / (hi - lo) * 100) + '%'); f.title = k === 'pan' ? f.title : Math.round(f.value) + '%'; };
    fillv();
    f.addEventListener('input', function () { t[k] = parseInt(f.value, 10); fillv(); levels(); });
    f.addEventListener('dblclick', function () { f.value = k === 'pan' ? 0 : 100; f.dispatchEvent(new Event('input')); f.dispatchEvent(new Event('change')); });
    f.addEventListener('change', function () { t[k] = parseInt(f.value, 10); var d = {}; d[k] = t[k]; setTrack(t, d); paintMixer(); });
    w.appendChild(f);
    return w;
  }

  function region(g, t) {
    var len = trackLen(g), d = el('div', 'spd-reg' + (g.id === sel ? ' sel' : '') + (g.mix ? ' mix' : '') + (g.mute ? ' off' : ''));
    d.style.zIndex = g.mute ? 1 : 2; // the take in use sits on top of the ones in the folder
    d.style.left = ((g.off || 0) / 1000 * pps()) + 'px';
    d.style.width = Math.max(4, len * pps()) + 'px';
    d.setAttribute('data-id', g.id);
    var lb = el('span', 'spd-rl', g.name);
    d.title = g.name + ' · ' + g.who + ' · ' + clock(len * 1000) + (g.lag ? ' · ' + I.lagged.replace('%s', g.lag) : '');
    d.appendChild(lb);
    var cv = el('canvas');
    d.appendChild(cv);
    var drawIt = function () { wave(cv, g, Math.max(4, trackLen(g) * pps()), rowH - 26, CLIPWAVE); };
    drawIt();
    if (!g.mix && len * pps() > 40) { // fade handles, just inside the top corners: drag in to fade
      ['fin', 'fout'].forEach(function (k) {
        var hnd = el('i', 'spd-fh ' + k);
        hnd.title = k === 'fin' ? I.fadein : I.fadeout;
        var put = function () { var px = (g[k] || 0) / 1000 * pps(); hnd.style[k === 'fin' ? 'left' : 'right'] = (12 + px) + 'px'; };
        put();
        hnd.addEventListener('pointerdown', function (e) {
          if (recording || e.button > 0) return;
          e.stopPropagation(); e.preventDefault();
          hnd.setPointerCapture(e.pointerId);
          var x0 = e.clientX, v0 = g[k] || 0, moved = false;
          var mv = function (ev) {
            var dx = (ev.clientX - x0) * (k === 'fin' ? 1 : -1), other = k === 'fin' ? (g.fout || 0) : (g.fin || 0);
            moved = true;
            g[k] = Math.round(Math.max(0, Math.min(trackLen(g) * 1000 - other, v0 + dx / pps() * 1000)));
            put(); drawIt();
          };
          var up = function () {
            hnd.removeEventListener('pointermove', mv); hnd.removeEventListener('pointerup', up); hnd.removeEventListener('pointercancel', up);
            if (moved) { var dd = {}; dd[k] = g[k]; setRegion(g, dd); }
          };
          hnd.addEventListener('pointermove', mv); hnd.addEventListener('pointerup', up); hnd.addEventListener('pointercancel', up);
        });
        d.appendChild(hnd);
      });
    }
    if (!g._b) fetchBuf(g).then(function (x) { g._b = x; if (learnLen(g)) paintAll(); else drawIt(); }, function () {});
    bindRegion(d, g);
    return d;
  }

  var CLIPWAVE = 'rgba(10,11,13,.6)'; // clips are filled with their track's color, so the waveform is drawn dark on top
  function wave(cv, g, w, h, color) {
    var dpr = root.devicePixelRatio || 1;
    w = Math.min(Math.round(w), 16000);
    cv.width = w * dpr; cv.height = h * dpr; cv.style.width = w + 'px'; cv.style.height = h + 'px';
    var x2 = cv.getContext('2d');
    if (!x2 || !g._b) return;
    x2.scale(dpr, dpr);
    var pk = g._b.peaks, from = (padSec(g.rate) + (g.tin || 0) / 1000) / 0.01, per = 1 / pps() / 0.01, gain = (g.gain == null ? 100 : g.gain) / 100;
    var seg = segLen(g) / 0.01, looped = trackLen(g) > segLen(g) + 0.0005;
    x2.fillStyle = color || '#cfd2d6';
    for (var x = 0; x < w; x++) {
      var r0 = x * per, r1 = (x + 1) * per;
      if (looped) { r0 = r0 % seg; r1 = r0 + per; }
      var a = Math.floor(from + r0), b = Math.max(a + 1, Math.floor(from + r1)), m = 0;
      for (var i = a; i < b && i < pk.length; i++) if (pk[i] > m) m = pk[i];
      var y = Math.max(1, Math.min(1, m * gain * fadeAt(g, x / pps())) * (h - 2));
      x2.fillRect(x, (h - y) / 2, 1, y);
    }
    if (looped) { // where the piece starts again: a notch at the top and bottom, like a looped region in a DAW
      x2.fillStyle = 'rgba(0,0,0,.55)';
      for (var k = 1; k * segLen(g) < trackLen(g); k++) { var lx = Math.round(k * segLen(g) * pps()); x2.fillRect(lx, 0, 1, h); }
    }
    var f = fades(g);
    if (f.fin > 0 || f.fout > 0) { // the fades: a line over the wave, the area above it dimmed
      x2.beginPath();
      x2.moveTo(0, 0);
      for (var fx = 0; fx <= w; fx += 2) x2.lineTo(fx, (1 - fadeAt(g, fx / pps())) * h);
      x2.lineTo(w, 0);
      x2.closePath();
      x2.fillStyle = 'rgba(10,11,13,.45)';
      x2.fill();
      x2.beginPath();
      for (var fy = 0; fy <= w; fy += 2) { var yy = (1 - fadeAt(g, fy / pps())) * h; if (fy) x2.lineTo(fy, yy); else x2.moveTo(fy, yy); }
      x2.strokeStyle = 'rgba(255,255,255,.7)';
      x2.lineWidth = 1;
      x2.stroke();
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
    if (zoomIn) zoomIn.value = sliderOf(view.ppb);
    if (snapSel) snapSel.value = view.snap;
    if (countSel && view.count != null) countSel.value = view.count;
  }

  /* ---------- measure the delay ---------- */

  calGo.addEventListener('click', function () {
    if (busy || recording) return;
    busy = true;
    calGo.disabled = true;
    calRead.textContent = I.listening;
    if (NAT) { natMeasure(); return; }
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
  /* The same measurement with the app recording: it records the input for the clicks, then hands it back whole. */
  function natMeasure() {
    var gap = 0.75, clicks = [], t0 = 0, first = 0;
    for (var k = 0; k < 8; k++) clicks.push(0.5 + k * gap);
    (stream ? Promise.resolve() : openInput()).then(function () {
      var ids = armedIds();
      return NAT.call('record', { channels: [inputOf(trackOf(ids[0]))[0] || 0] });
    }).then(function (r) {
      first = acOf(r.start);
      t0 = ac.currentTime + 0.4;
      clicks.forEach(function (c, k) { tick(t0 + c, k === 0); });
      return new Promise(function (done) { setTimeout(done, (0.5 + 8 * gap + 0.6) * 1000); });
    }).then(function () { return NAT.call('stop', {}); }).then(function (take) {
      return natChannel(take, 0, 0).then(function (data) {
        NAT.call('discard', { take: take.id }).catch(function () {});
        var off = t0 - first;
        var lag = measureLag(data, take.rate, clicks.map(function (c) { return c + off; }), gap);
        if (lag === null) { calRead.textContent = I.calfail; return; }
        setMeasured(lag * 1000);
        calRead.textContent = I.calok.replace('%s', Math.round(lag * 1000));
        say('');
      });
    }).catch(function (e) { calRead.textContent = (e && e.message) || I.denied; }).then(function () { busy = false; calGo.disabled = false; });
  }


  /* ---------- editing ---------- */

  function setTrack(t, data) {
    data.op = 'track_set'; data.track = t.id;
    return act(data).then(function (j) { if (!j.ok) say(j.error || '', true); else jsonT = ''; }).catch(function () { say(I.upfail, true); });
  }
  function setRegion(g, data) {
    data.op = 'take_set'; data.take = g.id;
    return act(data).then(function (j) { if (!j.ok) say(j.error || '', true); else { Object.assign(g, j.take); jsonR = ''; } }).catch(function () { say(I.upfail, true); });
  }
  /* Duplicate track: the track header clicked last, else the track of the selected region, else the bottom track. */
  var picked = 0;
  function pickedTrack() {
    var t = tracks.filter(function (x) { return x.id === picked; })[0];
    if (!t && sel) { var g = regionById(sel); if (g) t = tracks.filter(function (x) { return x.id === g.track; })[0]; }
    return t || tracks[tracks.length - 1] || null;
  }
  function dupTrack(t) {
    if (!t || recording) return;
    act({ op: 'track_dup', track: t.id }).then(function (r) {
      if (!r.ok) { say(r.error || '', true); return; }
      tracks = r.tracks; jsonT = JSON.stringify(tracks);
      takeIn(r.takes);
      picked = r.track;
      paintAll();
      if (root.SPLive) root.SPLive.pullSoon();
    }).catch(function () { say(I.upfail, true); });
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
    ru.addEventListener('contextmenu', function (e) { e.preventDefault(); d0 = null; rulerMenu(null, (e.clientX - ru.getBoundingClientRect().left) / pps(), e.clientX, e.clientY); });
    holdMenu(ru, function (x, y) { d0 = null; rulerMenu(null, (x - ru.getBoundingClientRect().left) / pps(), x, y); });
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

  /* Which part of a region the pointer is on, the way Logic does it: the bottom half of either edge trims, the top
     half of the right edge loops, anywhere else moves. */
  function edgeMode(d, e) {
    var r = d.getBoundingClientRect(), x = e.clientX - r.left, y = e.clientY - r.top, edge = Math.min(10, r.width / 4), low = y > r.height / 2;
    if (x > r.width - edge) return low ? 'out' : 'loop';
    if (x < edge && low) return 'in';
    return 'move';
  }
  /* Fades never run past the region: after a trim or a loop they shrink to fit. */
  function clampFades(g) {
    var L = trackLen(g) * 1000;
    if ((g.fin || 0) + (g.fout || 0) > L) { var k = L / ((g.fin || 0) + (g.fout || 0)); g.fin = Math.floor((g.fin || 0) * k); g.fout = Math.floor((g.fout || 0) * k); }
  }

  /* Drag a region to move it (to another track too), its ends to trim it, the top of its right end to loop it.
     Snaps to the grid; Alt drags freely. Right-click (or press and hold on a phone) for the region menu. */
  function bindRegion(d, g) {
    d.addEventListener('contextmenu', function (e) { e.preventDefault(); e.stopPropagation(); regionMenu(g, d, e.clientX, e.clientY); });
    holdMenu(d, function (x, y) { if (drag && drag.g === g) drag = null; regionMenu(g, d, x, y); });
    d.addEventListener('pointerdown', function (e) {
      if (recording || e.button > 0) return;
      e.stopPropagation();
      sel = g.id;
      Array.prototype.forEach.call(inner.querySelectorAll('.spd-reg.sel'), function (z) { z.classList.remove('sel'); });
      d.classList.add('sel');
      var r = d.getBoundingClientRect(), mode = edgeMode(d, e);
      drag = { g: g, d: d, mode: mode, x0: e.clientX, y0: e.clientY, off: g.off || 0, tin: g.tin || 0, tout: g.tout || 0, loop: trackLen(g) * 1000, track: g.track, moved: false, grab: ((e.clientX - r.left) / pps()) };
      d.setPointerCapture(e.pointerId);
      e.preventDefault();
    });
    d.addEventListener('pointermove', function (e) {
      if (!drag || drag.g !== g) { var em = edgeMode(d, e); d.style.cursor = em === 'loop' ? 'alias' : (em === 'move' ? 'grab' : 'ew-resize'); d.classList.toggle('looping', em === 'loop'); return; }
      if (Math.abs(e.clientX - drag.x0) + Math.abs(e.clientY - drag.y0) > 3) drag.moved = true;
      if (!drag.moved) return;
      var dt = (e.clientX - drag.x0) / pps(), free = e.altKey, ms = function (s) { return Math.round(s * 1000); };
      if (drag.mode === 'move') {
        g.off = ms(snap(drag.off / 1000 + dt, free));
        var rows = rowsEl.querySelectorAll('.spd-row'), i = -1;
        for (var ri = 0; ri < rows.length; ri++) { var rb0 = rows[ri].getBoundingClientRect(); if (e.clientY >= rb0.top && e.clientY < rb0.bottom) i = ri; }
        if (rows[i] && !g.comp) { // comp pieces stay on their take folder's track
          var tid = parseInt(rows[i].getAttribute('data-track'), 10);
          if (tid !== g.track) { g.track = tid; rows[i].querySelector('.spd-lane').appendChild(d); }
        }
      } else if (drag.mode === 'in') {
        var start = snap((drag.off) / 1000 + dt, free), shift = ms(start) - drag.off;
        shift = Math.max(-drag.tin, Math.min(shift, g.ms - drag.tin - drag.tout - 100));
        g.tin = drag.tin + shift; g.off = drag.off + shift;
      } else if (drag.mode === 'loop') { // the top half of the right edge: the piece repeats to fill the region
        var endL = snap(drag.off / 1000 + drag.loop / 1000 + dt, free), segMs = Math.max(1, g.ms - g.tin - g.tout);
        g.loop = Math.max(0, ms(endL - drag.off / 1000));
        if (g.loop <= segMs + 20) g.loop = 0;
        clampFades(g);
      } else {
        var endT = snap((drag.off) / 1000 + (g.ms - drag.tin - drag.tout) / 1000 + dt, free);
        g.tout = Math.max(0, Math.min(g.ms - drag.tin - 100, ms(drag.off / 1000 + (g.ms - drag.tin) / 1000 - endT)));
        if (g.loop && g.loop <= g.ms - g.tin - g.tout) g.loop = 0;
        clampFades(g);
      }
      d.style.left = (g.off / 1000 * pps()) + 'px';
      d.style.width = Math.max(4, trackLen(g) * pps()) + 'px';
      if (drag.mode !== 'move') { var cv2 = d.querySelector('canvas'), tt = trackOf(g.track); if (cv2) wave(cv2, g, Math.max(4, trackLen(g) * pps()), rowH - 26, CLIPWAVE); }
    });
    var end = function () {
      if (!drag || drag.g !== g) return;
      var dd = drag;
      drag = null;
      if (!dd.moved) return;
      var data = { off: g.off, tin: g.tin, tout: g.tout, loop: g.loop || 0, fin: g.fin || 0, fout: g.fout || 0 };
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
  function splitHere(g0, at) {
    var g = g0 && g0.id ? g0 : null;
    if (!g) regions.forEach(function (r) { if (r.id === sel) g = r; });
    var p = at == null ? pos() : at;
    if (!g0 && (!g || !regionAt(p) || regionAt(p, g.track) !== g)) g = regionAt(p, armedIds()[0]) || regionAt(p);
    if (!g) { say(I.nosplit, true); return; }
    act({ op: 'take_split', take: g.id, at: Math.round(p * 1000) }).then(function (j) {
      if (!j.ok) { say(j.error || '', true); return; }
      var b = g._b;
      regions = regions.filter(function (r) { return r.id !== g.id; }).concat(j.takes.map(function (x) { x._b = b; return x; }));
      sel = j.takes[1].id;
      paintAll();
    }).catch(function () { say(I.upfail, true); });
  }
  /* Takes from the server: the ones on the timeline, and the ones in the audio pool (taken off, kept). */
  function takeIn(list) {
    var had = {};
    regions.concat(pool).forEach(function (g) { if (g._b) had[g.url] = g._b; });
    list = (list || []).map(function (g) { if (had[g.url]) g._b = had[g.url]; return g; });
    jsonR = JSON.stringify(list);
    regions = list.filter(function (g) { return !g.bin; });
    pool = list.filter(function (g) { return g.bin; });
    paintPool();
  }

  /* ---------- take folders: which take plays where; cut, copy and paste ---------- */

  var useBtn = $('spd-use'), clip = null;
  function regionById(id) { for (var i = 0; i < regions.length; i++) if (regions[i].id === id) return regions[i]; return null; }
  function overlaps(a, b) { var a0 = a.off || 0, a1 = a0 + trackLen(a) * 1000, b0 = b.off || 0, b1 = b0 + trackLen(b) * 1000; return a0 < b1 && a1 > b0; }
  /* Use a take here: it plays, and every other take on its track that overlaps it is muted (kept in the take folder,
     not deleted). Record a part several times, split at the phrases (S), and pick the best piece of each. */
  function useTake(g, quiet) {
    if (!g) { say(I.nopick || '', true); return; }
    var tk = trackOf(g.track);
    if (tk && isComped(tk)) { var src = g.comp ? regionById(g.comp) : g; if (src) compIn(src, src.off || 0, (src.off || 0) + trackLen(src) * 1000); return; }
    var n = 0;
    regions.forEach(function (r) {
      if (r.track !== g.track || r.mix) return;
      var want = r === g ? false : (overlaps(r, g) ? true : null);
      if (want === null || !!r.mute === want) return;
      r.mute = want; n++;
      setRegion(r, { mute: want ? 1 : 0 });
    });
    paintAll();
    if (!quiet) say(n ? (I.picked || '').replace('%s', g.name) : (I.inuse || ''));
  }
  function useSel() { useTake(regionById(sel)); }
  /* A new pass over the same spot goes on top: the takes it covers stay in the folder, muted. */
  function newPass(g) {
    var tk = g && trackOf(g.track);
    if (tk && !g.mix && isComped(tk)) { compIn(g, g.off || 0, (g.off || 0) + trackLen(g) * 1000); return; } // a new take over a comp goes into it whole
    if (g && !g.mix && regions.some(function (r) { return r !== g && r.track === g.track && !r.mix && !r.mute && overlaps(r, g); })) useTake(g, true);
  }

  function copySel(cut) {
    var g = regionById(sel);
    if (!g) { say(I.nopick || '', true); return; }
    clip = { id: g.id, cut: !!cut };
    if (cut) toPool(g).then(function (ok) { if (ok) say(I.cutdone); }); // a cut region waits in the audio pool, so nothing is lost
    else say(I.copydone);
  }
  function pasteHere(at, onTrack) {
    var g = clip && (regionById(clip.id) || poolById(clip.id));
    if (!g) { say(I.nopaste || '', true); return; }
    if (clip.cut) { putBack(g, at, onTrack); clip = null; return; }
    act({ op: 'take_copy', take: g.id, off: at == null ? playOff() : at, track: onTrack || whereTo(g) }).then(function (j) {
      if (!j.ok) { say(j.error || '', true); return; }
      j.take._b = g._b; regions.push(j.take); jsonR = ''; sel = j.take.id;
      newPass(j.take); paintAll();
    }).catch(function () { say(I.upfail, true); });
  }

  /* ---------- the audio pool: nothing taken off the timeline is lost ---------- */

  var poolBtn = $('spd-pool');
  function poolById(id) { for (var i = 0; i < pool.length; i++) if (pool[i].id === id) return pool[i]; return null; }
  function playOff() { return Math.max(0, Math.round(snap(pos()) * 1000)); }
  function whereTo(g) { var on = regionById(sel), arms = armedIds(); return on && on !== g ? on.track : (arms[0] || (trackOf(g.track) ? g.track : (tracks[0] ? tracks[0].id : 0))); }
  function toPool(g) {
    return act({ op: 'take_del', take: g.id }).then(function (j) {
      if (!j.ok) { say(j.error || '', true); return false; }
      regions = regions.filter(function (r) { return r.id !== g.id; });
      g.bin = true; pool.push(g); jsonR = '';
      if (sel === g.id) sel = 0;
      paintAll(); paintPool();
      return true;
    }).catch(function () { say(I.upfail, true); return false; });
  }
  function putBack(g, at, onTrack) {
    var track = onTrack || whereTo(g);
    if (!track) { say(I.notrack || '', true); return; }
    act({ op: 'take_back', take: g.id, off: at == null ? playOff() : at, track: track }).then(function (j) {
      if (!j.ok) { say(j.error || '', true); return; }
      pool = pool.filter(function (r) { return r.id !== g.id; });
      Object.assign(g, j.take); regions.push(g); jsonR = ''; sel = g.id;
      newPass(g); paintAll(); paintPool();
      if (picker && picker.classList.contains('spd-poolbox')) openPool();
    }).catch(function () { say(I.upfail, true); });
  }
  function paintPool() {
    if (!poolBtn) return;
    var n = poolBtn.querySelector('span');
    if (n) n.textContent = String(pool.length);
    poolBtn.classList.toggle('on', pool.length > 0);
  }
  function openPool() {
    closePicker();
    picker = el('div', 'spd-ipick spd-folder spd-poolbox');
    picker.setAttribute('role', 'dialog');
    var hd = el('div', 'spd-ip-hd');
    hd.appendChild(el('b', '', I.pool));
    var x = btn('spd-ip-x', '\u00d7', I.close); x.addEventListener('click', closePicker); hd.appendChild(x);
    picker.appendChild(hd);
    picker.appendChild(el('p', 'spd-ip-note', pool.length ? I.pooltip : I.poolnone));
    var body = el('div', 'spd-ip-body');
    pool.slice().sort(function (a, b) { return b.id - a.id; }).forEach(function (r) {
      var row = el('div', 'spd-tk');
      var tx = el('div', 'spd-tk-tx');
      tx.appendChild(el('b', '', r.name));
      tx.appendChild(el('span', '', (r.who ? r.who + ' \u00b7 ' : '') + trackLen(r).toFixed(1) + 's'));
      row.appendChild(tx);
      var back = btn('spd-btn', I.putback, I.putback);
      back.addEventListener('click', function () { putBack(r); });
      row.appendChild(back);
      if (r.mine || C.full) {
        var gone = btn('spd-btn spd-tk-x', '\u00d7', I.forgood);
        gone.addEventListener('click', function () {
          if (!root.confirm((I.forgoodask || '%s').replace('%s', r.name))) return;
          act({ op: 'take_purge', take: r.id }).then(function (j) {
            if (!j.ok) { say(j.error || '', true); return; }
            pool = pool.filter(function (y) { return y.id !== r.id; }); jsonR = '';
            paintPool(); openPool();
          }).catch(function () { say(I.upfail, true); });
        });
        row.appendChild(gone);
      }
      body.appendChild(row);
    });
    picker.appendChild(body);
    (document.querySelector('.spd') || document.body).appendChild(picker);
    var a = poolBtn.getBoundingClientRect(), w = Math.min(380, root.innerWidth - 16);
    picker.style.width = w + 'px';
    picker.style.left = Math.max(8, Math.min(a.left, root.innerWidth - w - 8)) + 'px';
    picker.style.top = Math.max(8, Math.min(a.bottom + 6, root.innerHeight - 400)) + 'px';
    document.addEventListener('pointerdown', pickerOut, true);
    document.addEventListener('keydown', pickerKey, true);
  }
  if (poolBtn) poolBtn.addEventListener('click', function () { if (picker && picker.classList.contains('spd-poolbox')) closePicker(); else openPool(); });

  /* The take folder of a track: every take on it, newest first; pick the one that plays. */
  function openFolder(t, anchor) {
    closePicker();
    picker = el('div', 'spd-ipick spd-folder');
    picker.setAttribute('role', 'dialog');
    var hd = el('div', 'spd-ip-hd');
    hd.appendChild(el('b', '', (I.folder || '%s').replace('%s', t.name)));
    var x = btn('spd-ip-x', '\u00d7', I.close); x.addEventListener('click', closePicker); hd.appendChild(x);
    picker.appendChild(hd);
    picker.appendChild(el('p', 'spd-ip-note', I.foldertip));
    var body = el('div', 'spd-ip-body');
    regions.filter(function (r) { return r.track === t.id && !r.mix && !r.comp; }).sort(function (a, b) { return (a.off || 0) - (b.off || 0) || b.id - a.id; }).forEach(function (r) {
      var row = btn('spd-tk' + (r.mute ? '' : ' on') + (r.id === sel ? ' sel' : ''), null, r.name);
      var bars = (r.off || 0) / 1000 / (bar() || 1);
      row.appendChild(el('b', '', r.name));
      row.appendChild(el('span', '', (r.who ? r.who + ' \u00b7 ' : '') + (I.barat || 'bar %s').replace('%s', String(Math.floor(bars) + 1)) + ' \u00b7 ' + trackLen(r).toFixed(1) + 's'));
      row.appendChild(el('small', '', r.mute ? I.tkoff : I.tkon));
      row.addEventListener('click', function () { sel = r.id; useTake(r); closePicker(); openFolder(t, anchor); });
      body.appendChild(row);
    });
    picker.appendChild(body);
    (document.querySelector('.spd') || document.body).appendChild(picker);
    var a = anchor.getBoundingClientRect(), w = Math.min(360, root.innerWidth - 16);
    picker.style.width = w + 'px';
    picker.style.left = Math.max(8, Math.min(a.left, root.innerWidth - w - 8)) + 'px';
    picker.style.top = Math.max(8, Math.min(a.bottom + 6, root.innerHeight - 400)) + 'px';
    document.addEventListener('pointerdown', pickerOut, true);
    document.addEventListener('keydown', pickerKey, true);
  }
  if (useBtn) useBtn.addEventListener('click', useSel);

  function deleteSel() {
    var g = null;
    regions.forEach(function (r) { if (r.id === sel) g = r; });
    if (!g) return;
    toPool(g).then(function (ok) { if (ok) say((I.binned || '%s').replace('%s', g.name)); });
  }

  /* ---------- take folders, the Logic way: every take in its own lane, swipe the best bits into the comp ---------- */

  /* A track's takes: what was recorded (or put there), not the comp's pieces of it. */
  function rawTakes(t) { return regions.filter(function (r) { return r.track === t.id && !r.mix && !r.comp; }); }
  function isComped(t) { return regions.some(function (r) { return r.track === t.id && r.comp; }); }
  function toggleFolder(t) { view.open = view.open || {}; if (view.open[t.id]) delete view.open[t.id]; else view.open[t.id] = 1; keep(); paintAll(); }
  function takesIn(j) { if (j && j.takes) { takeIn(j.takes); paintAll(); } }
  /* Put the stretch from a to b (ms) of take g into its track's comp. */
  function compIn(g, a, b) {
    return act({ op: 'comp', take: g.id, a: Math.round(a), b: Math.round(b) }).then(function (j) {
      if (!j.ok) { say(j.error || '', true); return; }
      takesIn(j);
      say((I.compin || '%s').replace('%s', g.name));
    }).catch(function () { say(I.upfail, true); });
  }
  function folderOp(t, op) {
    return act({ op: op, track: t.id }).then(function (j) {
      if (!j.ok) { say(j.error || '', true); return; }
      if (j.tracks) { tracks = j.tracks; jsonT = JSON.stringify(tracks); }
      if (view.open) delete view.open[t.id];
      keep();
      takesIn(j);
      paintPool();
    }).catch(function () { say(I.upfail, true); });
  }
  /* The open folder: one lane per take, newest on top. What is in the comp is bright; drag across a take to swipe
     that stretch in (Quick Swipe Comping), click a take to use all of it. With swiping off, click selects the take. */
  function takeLanes(t, W) {
    var box = el('div', 'spd-takes');
    box.style.setProperty('--c', t.color || '#7eb6ff');
    var comped = isComped(t), qsc = view.qsc !== false;
    rawTakes(t).sort(function (a, b) { return b.id - a.id; }).forEach(function (g, n) {
      var r = el('div', 'spd-tl');
      var hd = el('div', 'spd-tlh');
      hd.appendChild(el('b', '', g.name || I.take));
      hd.appendChild(el('small', '', (g.who ? g.who + ' \u00b7 ' : '') + clock(trackLen(g) * 1000)));
      if (!n) { var q = btn('spd-qsc' + (qsc ? ' on' : ''), qsc ? I.qscon : I.qscoff, I.qsctip); q.addEventListener('click', function () { view.qsc = !qsc; keep(); paintAll(); }); hd.appendChild(q); }
      hd.addEventListener('contextmenu', function (e) { e.preventDefault(); takeMenu(t, g, e.clientX, e.clientY); });
      r.appendChild(hd);
      var lane = el('div', 'spd-tll');
      lane.style.width = W + 'px';
      var strip = el('div', 'spd-tk-s' + (g.id === sel ? ' sel' : ''));
      var x0 = (g.off || 0) / 1000 * pps(), w0 = Math.max(4, trackLen(g) * pps());
      strip.style.left = x0 + 'px'; strip.style.width = w0 + 'px';
      var cv = el('canvas');
      strip.appendChild(cv);
      var drawIt = function () { wave(cv, g, w0, 26, t.color); };
      drawIt();
      if (!g._b) fetchBuf(g).then(function (x) { g._b = x; drawIt(); }, function () {});
      // what of this take is in the comp
      var used = comped ? regions.filter(function (p) { return p.comp === g.id && !p.bin; }) : (g.mute ? [] : [g]);
      used.forEach(function (p) {
        var u = el('i', 'spd-cs');
        u.style.left = ((p.off || 0) / 1000 * pps() - x0) + 'px';
        u.style.width = Math.max(2, trackLen(p) * pps()) + 'px';
        strip.appendChild(u);
      });
      var swipe = el('i', 'spd-sw-sel'); swipe.hidden = true; strip.appendChild(swipe);
      var d0 = null;
      strip.addEventListener('pointerdown', function (e) {
        if (recording || e.button > 0) return;
        e.stopPropagation();
        var rx = strip.getBoundingClientRect().left;
        d0 = { x: e.clientX, rx: rx, t: (g.off || 0) / 1000 + (e.clientX - rx) / pps(), alt: e.altKey, moved: false };
        strip.setPointerCapture(e.pointerId);
      });
      strip.addEventListener('pointermove', function (e) {
        if (!d0 || !qsc) return;
        if (!d0.moved && Math.abs(e.clientX - d0.x) < 4) return;
        d0.moved = true;
        var t1 = (g.off || 0) / 1000 + (e.clientX - d0.rx) / pps(), a = Math.min(d0.t, t1), b = Math.max(d0.t, t1);
        a = snap(a, e.altKey); b = snap(b, e.altKey);
        d0.a = a; d0.b = b;
        swipe.hidden = false;
        swipe.style.left = (a * pps() - x0) + 'px'; swipe.style.width = Math.max(2, (b - a) * pps()) + 'px';
      });
      var up = function () {
        if (!d0) return;
        var dd = d0; d0 = null;
        if (!qsc) { sel = g.id; paintAll(); return; }
        if (dd.moved && dd.b > dd.a) compIn(g, dd.a * 1000, dd.b * 1000);
        else if (!dd.moved) compIn(g, g.off || 0, (g.off || 0) + trackLen(g) * 1000);
        else swipe.hidden = true;
      };
      strip.addEventListener('pointerup', up);
      strip.addEventListener('pointercancel', function () { d0 = null; swipe.hidden = true; });
      strip.addEventListener('contextmenu', function (e) { e.preventDefault(); e.stopPropagation(); d0 = null; takeMenu(t, g, e.clientX, e.clientY); });
      holdMenu(strip, function (x, y) { d0 = null; swipe.hidden = true; takeMenu(t, g, x, y); });
      lane.appendChild(strip);
      r.appendChild(lane);
      box.appendChild(r);
    });
    return box;
  }
  function takeMenu(t, g, x, y) {
    if (recording) return;
    var qsc = view.qsc !== false;
    openMenu(x, y, [
      { head: g.name || I.take },
      { label: I.m_usewhole, run: function () { compIn(g, g.off || 0, (g.off || 0) + trackLen(g) * 1000); } },
      { label: I.m_rename, off: !mineOrFull(g), run: function () { var v = root.prompt(I.takename, g.name); if (v && v.trim()) act({ op: 'take_name', take: g.id, name: v.trim() }).then(function (j) { if (j.ok) { g.name = v.trim(); paintAll(); } else say(j.error || '', true); }); } },
      { label: I.m_copy, run: function () { sel = g.id; copySel(false); } },
      { label: I.m_deltake, run: function () { toPool(g).then(function (ok) { if (ok) say((I.binned || '%s').replace('%s', g.name)); }); } },
      'sep',
      { label: qsc ? I.m_qscoff : I.m_qscon, run: function () { view.qsc = !qsc; keep(); paintAll(); } },
      { label: I.m_flatten, run: function () { if (root.confirm(I.m_flattenq)) folderOp(t, 'comp_flatten'); } },
      { label: I.m_unpack, run: function () { folderOp(t, 'comp_unpack'); } },
      { label: I.m_closef, run: function () { toggleFolder(t); } }
    ]);
  }

  /* ---------- right-click menus: regions, lanes, the ruler and markers, track headers ---------- */

  var ctx = null;
  function closeMenu() {
    if (!ctx) return;
    ctx.remove(); ctx = null;
    document.removeEventListener('pointerdown', menuOut, true);
    root.removeEventListener('blur', closeMenu);
    if (scroll) scroll.removeEventListener('scroll', closeMenu);
  }
  function menuOut(e) { if (ctx && !ctx.contains(e.target)) closeMenu(); }
  /* A menu at x, y. Items: { label, hint, run, off } or 'sep', or { colors: [...], pick, now }. */
  function openMenu(x, y, items) {
    closeMenu();
    closePicker();
    ctx = el('div', 'spd-ctx');
    ctx.setAttribute('role', 'menu');
    items.forEach(function (it) {
      if (it === 'sep') { if (ctx.lastChild && !ctx.lastChild.classList.contains('sep')) ctx.appendChild(el('i', 'sep')); return; }
      if (!it) return;
      if (it.colors) {
        var row = el('div', 'spd-ctx-col');
        it.colors.forEach(function (c) {
          var sw = btn('spd-sw' + (c === it.now ? ' on' : ''), null, c);
          sw.style.background = c;
          sw.addEventListener('click', function () { closeMenu(); it.pick(c); });
          row.appendChild(sw);
        });
        ctx.appendChild(row);
        return;
      }
      if (it.head) { ctx.appendChild(el('b', 'spd-ctx-hd', it.head)); return; }
      var b = btn('spd-ctx-i');
      b.setAttribute('role', 'menuitem');
      b.appendChild(el('span', '', it.label));
      if (it.hint) b.appendChild(el('kbd', '', it.hint));
      if (it.off) b.disabled = true;
      b.addEventListener('click', function () { closeMenu(); it.run(); });
      ctx.appendChild(b);
    });
    if (ctx.lastChild && ctx.lastChild.classList.contains('sep')) ctx.lastChild.remove();
    document.body.appendChild(ctx);
    var w = ctx.offsetWidth, h = ctx.offsetHeight;
    ctx.style.left = Math.max(6, Math.min(x, root.innerWidth - w - 6)) + 'px';
    ctx.style.top = Math.max(6, Math.min(y, root.innerHeight - h - 6)) + 'px';
    var first = ctx.querySelector('button:not([disabled])');
    if (first) first.focus({ preventScroll: true });
    ctx.addEventListener('keydown', function (e) {
      var all = Array.prototype.filter.call(ctx.querySelectorAll('button'), function (z) { return !z.disabled; }), i = all.indexOf(document.activeElement);
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); e.stopPropagation(); var n = all[(i + (e.key === 'ArrowDown' ? 1 : all.length - 1)) % all.length]; if (n) n.focus(); }
      else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeMenu(); }
    });
    setTimeout(function () { document.addEventListener('pointerdown', menuOut, true); }, 0);
    root.addEventListener('blur', closeMenu);
    if (scroll) scroll.addEventListener('scroll', closeMenu);
  }
  /* Press and hold on a phone or tablet opens the same menu as a right-click (iPhones and iPads have no right-click). */
  function holdMenu(node, open) {
    var t0 = 0, x0 = 0, y0 = 0;
    var stop = function () { clearTimeout(t0); t0 = 0; };
    node.addEventListener('pointerdown', function (e) {
      if (e.pointerType !== 'touch' || recording) return;
      x0 = e.clientX; y0 = e.clientY;
      stop();
      t0 = setTimeout(function () { t0 = 0; if (navigator.vibrate) navigator.vibrate(10); open(x0, y0, e); }, 550);
    });
    node.addEventListener('pointermove', function (e) { if (t0 && Math.abs(e.clientX - x0) + Math.abs(e.clientY - y0) > 8) stop(); });
    node.addEventListener('pointerup', stop);
    node.addEventListener('pointercancel', stop);
  }
  function timeAt(node, x) { return Math.max(0, (x - node.getBoundingClientRect().left) / pps()); }
  function selectRegion(g) {
    sel = g.id;
    Array.prototype.forEach.call(inner.querySelectorAll('.spd-reg.sel'), function (z) { z.classList.remove('sel'); });
    var d = inner.querySelector('.spd-reg[data-id="' + g.id + '"]');
    if (d) d.classList.add('sel');
  }
  function duplicate(g) {
    if (!g) return;
    act({ op: 'take_copy', take: g.id, off: Math.round((g.off || 0) + trackLen(g) * 1000), track: g.track }).then(function (j) {
      if (!j.ok) { say(j.error || '', true); return; }
      j.take._b = g._b; regions.push(j.take); jsonR = ''; sel = j.take.id;
      paintAll();
    }).catch(function () { say(I.upfail, true); });
  }
  function setFades(g, d) { Object.keys(d).forEach(function (k) { g[k] = d[k]; }); clampFades(g); var send = {}; Object.keys(d).forEach(function (k) { send[k] = g[k] || 0; }); setRegion(g, send).then(paintAll); paintAll(); }
  function regionMenu(g, d, x, y) {
    if (recording) return;
    selectRegion(g);
    var lane = d.parentNode, at = Math.round(snap(timeAt(lane, x)) * 1000), looped = trackLen(g) > segLen(g) + 0.0005;
    var b1 = Math.round(beat() * 1000), br = Math.round(bar() * 1000), hasF = (g.fin || 0) + (g.fout || 0) > 0, mine = mineOrFull(g);
    openMenu(x, y, [
      { head: g.name },
      { label: I.m_cut, hint: '⌘X', run: function () { copySel(true); } },
      { label: I.m_copy, hint: '⌘C', run: function () { copySel(false); } },
      { label: I.m_paste, hint: '⌘V', off: !clip, run: function () { pasteHere(at, g.track); } },
      { label: I.m_dup, hint: '⌘D', run: function () { duplicate(g); } },
      { label: I.m_split, hint: 'S', off: looped, run: function () { splitHere(g, at / 1000); } },
      { label: I.m_delete, hint: '⌫', run: function () { toPool(g).then(function (ok) { if (ok) say((I.binned || '%s').replace('%s', g.name)); }); } },
      'sep',
      { label: I.m_fin1, run: function () { setFades(g, { fin: b1 }); } },
      { label: I.m_fin2, run: function () { setFades(g, { fin: br }); } },
      { label: I.m_fout1, run: function () { setFades(g, { fout: b1 }); } },
      { label: I.m_fout2, run: function () { setFades(g, { fout: br }); } },
      { label: I.m_nofade, off: !hasF, run: function () { setFades(g, { fin: 0, fout: 0 }); } },
      'sep',
      { label: I.m_loop4, run: function () { g.loop = Math.round(segLen(g) * 4000); clampFades(g); setRegion(g, { loop: g.loop }).then(paintAll); paintAll(); } },
      { label: I.m_unloop, off: !looped, run: function () { g.loop = 0; clampFades(g); setRegion(g, { loop: 0, fin: g.fin || 0, fout: g.fout || 0 }).then(paintAll); paintAll(); } },
      'sep',
      { label: I.m_use, hint: 'U', off: g.mix, run: function () { useTake(g); } },
      { label: g.mute ? I.m_unmute : I.m_mute, run: function () { g.mute = !g.mute; setRegion(g, { mute: g.mute ? 1 : 0 }).then(paintAll); paintAll(); } },
      { label: I.m_rename, off: !mine, run: function () { var v = root.prompt(I.takename, g.name); if (v && v.trim()) act({ op: 'take_name', take: g.id, name: v.trim() }).then(function (j) { if (j.ok) { g.name = v.trim(); paintAll(); } else say(j.error || '', true); }); } },
      { label: I.m_loopplay, run: function () { view.a = (g.off || 0) / 1000; view.b = view.a + trackLen(g); view.loop = true; keep(); paintAll(); paintTransport(); } },
      { label: I.m_head, run: function () { setHead(at / 1000); } }
    ]);
  }
  function laneMenu(t, lane, x, y) {
    if (recording) return;
    var at = Math.round(snap(timeAt(lane, x)) * 1000);
    openMenu(x, y, [
      { head: t.name },
      { label: I.m_paste, hint: '⌘V', off: !clip, run: function () { pasteHere(at, t.id); } },
      { label: I.m_head, run: function () { setHead(at / 1000); } },
      { label: I.m_addmark, hint: 'M', run: function () { setHead(at / 1000); addMark(); } }
    ]);
  }
  var MARK_COLORS = ['#5ec8f0', '#7ee0a1', '#f5a524', '#f07e7e', '#c69cf5', '#f2d36b', '#9aa0a8'];
  function rulerMenu(m, t, x, y) {
    if (recording) return;
    var at = Math.round(snap(t) * 1000), p = Math.round(pos() * 1000);
    if (!m) m = marks.filter(function (z) { return at >= z.t && at < markEnd(z); }).pop() || null;
    var items = [];
    if (m) {
      items.push({ head: m.n });
      items.push({ label: I.m_rename, run: function () { editMark(m); } });
      items.push({ colors: MARK_COLORS, now: m.c || MARK_COLORS[0], pick: function (c) { m.c = c === MARK_COLORS[0] ? undefined : c; if (!m.c) delete m.c; saveMarks(); } });
      items.push({ label: I.m_startph, off: p >= markEnd(m), run: function () { var e = markEnd(m); m.t = p; m.e = e; saveMarks(); } });
      items.push({ label: I.m_endph, off: p <= m.t, run: function () { m.e = p; saveMarks(); } });
      items.push({ label: I.m_loopsec, run: function () { view.a = m.t / 1000; view.b = markEnd(m) / 1000; view.loop = true; keep(); paintAll(); paintTransport(); setHead(view.a); } });
      items.push({ label: I.m_playsec, run: function () { setHead(m.t / 1000); if (!playing) playBtn.click(); } });
      items.push({ label: I.m_delmark, run: function () { marks = marks.filter(function (z) { return z !== m; }); say(I.markgone.replace('%s', m.n)); saveMarks(); } });
      items.push('sep');
    }
    items.push({ label: I.m_addmark, hint: 'M', run: function () { setHead(at / 1000); addMark(); } });
    items.push({ label: I.m_head, run: function () { setHead(at / 1000); } });
    if (view.b > view.a) items.push({ label: I.m_markloop, run: function () { var n = root.prompt(I.markname, I.marker + ' ' + (marks.length + 1)); if (n && n.trim()) { marks.push({ t: Math.round(view.a * 1000), e: Math.round(view.b * 1000), n: n.trim().slice(0, 40) }); saveMarks(); } } });
    if (marks.length > 1) items.push({ label: I.m_delall, run: function () { if (root.confirm(I.m_delallq)) { marks = []; saveMarks(); } } });
    openMenu(x, y, items);
  }
  function trackMenu(t, h, x, y) {
    if (recording) return;
    var nm = h.querySelector('.spd-name');
    openMenu(x, y, [
      { head: t.name },
      { label: I.m_rename, run: function () { if (nm) { nm.focus(); nm.select(); } } },
      { label: I.m_icon, run: function () { var ib = h.querySelector('.spd-ib'); if (ib) ib.click(); } },
      'sep',
      { label: arm[t.id] ? I.m_disarm : I.m_arm, hint: 'R', run: function () { var rb = h.querySelector('.spd-ms.r'); if (rb) rb.click(); } },
      { label: t.mute ? I.m_unmute : I.m_mute, run: function () { var mb = h.querySelector('.spd-ms.m'); if (mb) mb.click(); } },
      { label: solo[t.id] ? I.m_unsolo : I.m_solo, run: function () { var sb = h.querySelector('.spd-ms.s'); if (sb) sb.click(); } },
      { label: I.m_paste, off: !clip, run: function () { pasteHere(playOff(), t.id); } },
      { label: I.m_duptrack, run: function () { dupTrack(t); } },
      rawTakes(t).length > 1 ? 'sep' : null,
      rawTakes(t).length > 1 ? { label: view.open && view.open[t.id] ? I.m_closef : I.m_openf, run: function () { toggleFolder(t); } } : null,
      rawTakes(t).length > 1 ? { label: I.m_takelist, run: function () { openFolder(t, h); } } : null,
      rawTakes(t).length > 1 ? { label: I.m_flatten, run: function () { if (root.confirm(I.m_flattenq)) folderOp(t, 'comp_flatten'); } } : null,
      rawTakes(t).length > 1 ? { label: I.m_unpack, run: function () { folderOp(t, 'comp_unpack'); } } : null,
      'sep',
      { label: I.m_deltrack, run: function () { var xb = h.querySelector('.spd-x'); if (xb) xb.click(); } }
    ]);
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
    quiet();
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
        if (NAT) return NAT.call('record', { channels: nat.chs }).then(function (r) { nat.start = r.start; capRate = r.rate || capRate; });
      }).then(function () {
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
        if (NAT) capStart = acOf(nat.start); // the app's first sample, on this page's clock
        recording = true;
        drumGo();
        busy = false;
        holdAwake(true);
        lives = lives.filter(function (l) { return l.wait; }).concat(recTracks.map(function (rt) {
          var d = el('div', 'spd-reg rec');
          d.style.left = (recAt * pps()) + 'px';
          d.appendChild(el('span', 'spd-rl', I.recshort));
          return { id: rt.id, el: d };
        }));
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
    }).catch(function (e) { busy = false; paintTransport(); if (NAT && e) say((e && e.message) || String(e), true); });
  }

  function dropLives() { lives = lives.filter(function (l) { if (l.wait) return true; l.el.remove(); return false; }); } // takes waiting to upload stay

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
    if (NAT) {
      busy = true;
      paintTransport();
      NAT.call('stop', {}).then(function (take) {
        capRate = take.rate || capRate;
        var len = Math.max(0, (take.frames || 0) - from);
        // each channel is fetched only when its track is encoded, so a long take on many inputs is never all in memory
        var cols = function (cs) { return Promise.all(cs.map(function (c) { return natChannel(take, c, from); })); };
        saveTakes(len, cols, function () { NAT.call('discard', { take: take.id }).catch(function () {}); });
      }).catch(function (e) { say((e && e.message) || I.encfail, true); busy = false; dropLives(); paintAll(); paintTransport(); });
      return;
    }
    var col = function (c) { return join(got.map(function (b) { return b[c] || b[0]; }), from); };
    var first = got.length ? col(0) : new Float32Array(0);
    saveTakes(first.length, function (cs) { return Promise.resolve(cs.map(col)); }, null);
  }

  /* Encode each armed track's channels to MP3 and upload them. len: samples in the take; cols(list) gives those
     channels as Float32Arrays from where the take starts; done (optional) runs when every track is encoded. */
  function saveTakes(len, cols, done) {
    if (len < capRate * 0.3) { busy = false; say(I.tooshort, true); dropLives(); paintAll(); paintTransport(); if (done) done(); return; }
    var ms = Math.round(len / capRate * 1000), lag = Math.round(recLag * 1000), off = Math.round(recAt * 1000), bp = view.click ? bpm() : 0;
    busy = true;
    paintTransport();
    say(I.encoding);
    var chain = Promise.resolve();
    recTracks.forEach(function (rt) {
      chain = chain.then(function () {
        var t = trackOf(rt.id);
        return cols(rt.cols).then(function (cs) { return encode(cs.map(function (c) { return c.length > len ? c.subarray(0, len) : c; }), capRate); }).then(function (mp3) {
          var n = regions.filter(function (r) { return r.track === rt.id; }).length + 1;
          queue.push({ blob: mp3, ms: ms, lag: lag, bpm: bp, name: (t ? t.name + ' · ' : '') + I.take + ' ' + n, off: off, rate: fitRate(new Float32Array(0), capRate).rate, track: rt.id });
        });
      });
    });
    if (done) chain = chain.then(function () { done(); }, function (e) { done(); throw e; });
    chain.then(sendAll).catch(function (e) { say((e && e.message) || I.encfail, true); busy = false; paintTransport(); });
  }

  /* ---------- bounce: the mix you hear, in stereo, to one MP3 ---------- */

  function bounce() {
    if (recording || busy) return;
    var heard = regions.filter(function (r) { var t = trackOf(r.track); return t && audible(t) && !r.mix; });
    if (!heard.length) { say(I.nothing, true); return; }
    var title0 = ((document.getElementById('spl-title') || {}).value || '').replace(/[^A-Za-z0-9 _-]+/g, '').trim() || 'Session';
    var target = saveTarget(title0 + ' mix ' + bpm() + ' BPM.mp3'); // asked first, while the click still counts
    if (!target) return;
    stopPlay();
    busy = true; paintTransport(); bounceBtn.disabled = true;
    say(I.mixing);
    var rate = 44100, OAC = root.OfflineAudioContext || root.webkitOfflineAudioContext;
    target.then(function (tg) {
      if (!tg) throw { quiet: true }; // the Save window was closed
      target = tg;
      return Promise.all([fetchAll(regions), drums.on ? loadKit() : null]);
    }).then(function () {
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
        if (target.handle) { // Chrome and Edge: written straight into the file picked in the Save window
          return target.handle.createWritable().then(function (w) { return w.write(mp3).then(function () { return w.close(); }); }).then(function () { say(I.bouncedto.replace('%s', target.handle.name)); });
        }
        var a = document.createElement('a');
        a.href = URL.createObjectURL(mp3); a.download = target.name;
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 60000);
        say((root.SongPressNative ? I.bouncedto : I.bouncedl).replace('%s', target.name));
      });
    }).catch(function (e) { if (e && e.quiet) return; say((e && e.message) || I.encfail, true); }).then(function () { busy = false; paintTransport(); bounceBtn.disabled = false; });
  }

  /* Where a bounce goes, with its name: a Promise of {handle} or {name}, null when it is cancelled. Chrome and Edge
     open the computer's own Save window (name and folder); the Mac app asks the same when the file arrives; other
     browsers ask for the name here and save to the folder their own settings name. */
  function saveTarget(name) {
    if (root.showSaveFilePicker && !root.SongPressNative) {
      try {
        return root.showSaveFilePicker({ suggestedName: name, types: [{ description: 'MP3 audio', accept: { 'audio/mpeg': ['.mp3'] } }] })
          .then(function (h) { return { handle: h }; }, function (e) { if (e && e.name === 'AbortError') return null; return askName(name); });
      } catch (e) { /* not allowed here (an embedded page): ask for the name instead */ }
    }
    if (root.SongPressNative) return Promise.resolve({ name: name });
    var n = askName(name);
    return n ? Promise.resolve(n) : null;
  }
  function askName(name) {
    var n = root.prompt(I.bouncename, name.replace(/\.mp3$/i, ''));
    if (n == null) return null;
    n = n.replace(/[\\/:*?"<>|]+/g, '').trim() || name.replace(/\.mp3$/i, '');
    return { name: /\.mp3$/i.test(n) ? n : n + '.mp3' };
  }

  /* Stems: one WAV per track (each take at its clip level, no track volume or pan), all from bar 1 to the end of the
     song so they line up in any other program, plus the drum loop when it is on; downloaded as one zip. */
  function stems() {
    if (recording || busy) return;
    var list = tracks.filter(function (t) { return regions.some(function (r) { return r.track === t.id && !r.mix; }); });
    if (!list.length) { say(I.nothing, true); return; }
    stopPlay();
    busy = true; paintTransport(); if (stemsBtn) stemsBtn.disabled = true;
    var rate = 44100, OAC = root.OfflineAudioContext || root.webkitOfflineAudioContext, files = [], used = {};
    Promise.all([fetchAll(regions), drums.on ? loadKit() : null]).then(function () {
      var end = regions.filter(function (r) { return !r.mix && r._b; }).reduce(function (m, r) { return Math.max(m, (r.off || 0) / 1000 + trackLen(r)); }, 0);
      var frames = Math.max(1, Math.ceil((end + 0.1) * rate)), i = 0;
      function one() {
        if (i >= list.length) return Promise.resolve();
        var t = list[i], n = i++;
        say((I.stemsing || 'Making stems') + ' ' + n + '/' + list.length);
        var oc = new OAC(2, frames, rate);
        regions.forEach(function (r) {
          if (r.track !== t.id || r.mix || !r._b || r.mute) return;
          var pl = place(r, 0);
          if (!pl || pl.dur <= 0.005) return;
          voice(oc, r, pl, 0, pl.dur, oc.destination);
        });
        return oc.startRendering().then(function (b) {
          files.push({ name: X.stemName(t.name, n, used) + '.wav', data: X.wav([b.getChannelData(0), b.getChannelData(1)], rate) });
          return one();
        });
      }
      return one().then(function () {
        if (!drums.on || !kitLoading) return null;
        var oc = new OAC(2, frames, rate), dg = oc.createGain(), st = stepLen(), nn = stepsPerBar();
        dg.gain.value = drums.vol / 100; dg.connect(oc.destination);
        for (var k = 0; k * st < end; k++) stepHits(oc, dg, k % nn, k * st);
        return oc.startRendering().then(function (b) { files.push({ name: X.stemName('Drum loop', 0, used) + '.wav', data: X.wav([b.getChannelData(0), b.getChannelData(1)], rate) }); });
      });
    }).then(function () {
      var blob = new Blob(X.zip(files), { type: 'application/zip' }), a = document.createElement('a');
      var title = (document.getElementById('spl-title') || {}).value || 'Session';
      a.href = URL.createObjectURL(blob); a.download = (title.replace(/[^A-Za-z0-9 _-]+/g, '').trim() || 'Session') + ' stems.zip';
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 60000);
      say((I.stemsdone || 'Stems ready').replace('%d', files.length));
    }).catch(function (e) { say((e && e.message) || I.encfail, true); }).then(function () { busy = false; paintTransport(); if (stemsBtn) stemsBtn.disabled = false; });
  }

  /* The MP3 encoder is big (about 150 KB), so it loads the first time something is saved, not with the page. */
  var lameP = null;
  function loadLame() {
    if (root.lamejs && root.lamejs.Mp3Encoder) return Promise.resolve();
    if (lameP) return lameP;
    lameP = new Promise(function (ok, bad) {
      var sc = document.createElement('script');
      sc.src = R.lame; sc.async = true;
      sc.onload = function () { ok(); };
      sc.onerror = function () { lameP = null; bad(new Error(I.encfail)); };
      document.head.appendChild(sc);
    });
    return lameP;
  }

  /* MP3 (mono or stereo), in slices so the page keeps drawing. */
  function encode(chs, rate) {
    return loadLame().then(function () { return encodeNow(chs, rate); });
  }
  function encodeNow(chs, rate) {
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
      lives = lives.filter(function (l) { if (l.id === p.track && !l.wait) { l.el.remove(); return false; } return true; });
      say(x.j.take.mix ? (x.j.audio ? I.bounced : I.bouncedme).replace('%s', x.j.take.name) : I.saved.replace('%s', x.j.take.name));
      regions.push(x.j.take);
      newPass(x.j.take);
      if (!trackOf(x.j.take.track)) jsonT = '';
      paintAll();
      if (root.SPLive) root.SPLive.pullSoon();
      return true;
    }).catch(function () {
      // no answer at all: the take waits on this device and goes up when the connection is back
      if (root.SPOutbox && !p.mix) return wait(p);
      busy = false; paintTransport(); say(I.upfail, true); keepLocal(); return false;
    });
  }
  var OBX = root.SPOutbox, obScope = 'session:' + C.id;
  function wait(p) {
    var f = { action: 'songpress_session_live', n: C.n, id: String(C.id), op: 'take' };
    ['name', 'ms', 'lag', 'bpm', 'off', 'rate', 'track'].forEach(function (k) { f[k] = String(p[k] == null ? '' : p[k]); });
    return OBX.add(obScope, 'take', C.ajax, f, { file: { blob: p.blob, name: 'take.mp3' } }, p.name).then(function () {
      lives.forEach(function (l) { if (l.id === p.track && !l.wait) { l.wait = p.name; l.el.classList.add('wait'); var lb = l.el.querySelector('.spd-rl'); if (lb) lb.textContent = I.takewait || ''; } });
      say((I.takewaits || '%s').replace('%s', p.name), true);
      return true;
    }, function () { busy = false; paintTransport(); say(I.upfail, true); keepLocal(); return false; });
  }
  if (OBX) OBX.onDone(function (it, j) { // a take that waited has arrived: it takes the place of its waiting region
    if (it.scope !== obScope || it.kind !== 'take' || !j.take) return;
    var gone = false;
    lives = lives.filter(function (l) { if (!gone && l.wait && l.wait === it.label) { gone = true; l.el.remove(); return false; } return true; });
    if (!regions.some(function (r) { return r.id === j.take.id; })) { regions.push(j.take); newPass(j.take); }
    paintAll();
  });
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
  if (zoomIn) zoomIn.addEventListener('input', function () { view.ppb = ppbOf(parseInt(zoomIn.value, 10)); keep(); paintAll(); });
  var fitBtn = $('spd-fit');
  if (fitBtn) fitBtn.addEventListener('click', zoomFit);
  if (markBtn) markBtn.addEventListener('click', addMark);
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
  var stemsBtn = $('spd-stems');
  if (stemsBtn) stemsBtn.addEventListener('click', stems);
  if (addBtn) addBtn.addEventListener('click', addTrack);
  [tempoIn, meterSel].forEach(function (f) { if (f) f.addEventListener('change', function () { paintAll(); paintPad(); }); });
  document.addEventListener('keydown', function (e) {
    var tg = e.target || {};
    if ((e.metaKey || e.ctrlKey) && !e.shiftKey && !e.altKey && !/^(INPUT|TEXTAREA|SELECT)$/.test(tg.tagName || '') && !tg.isContentEditable && !(root.getSelection && String(root.getSelection()))) {
      var ck = (e.key || '').toLowerCase();
      if (ck === 'x') { e.preventDefault(); copySel(true); return; }
      if (ck === 'c' && sel) { e.preventDefault(); copySel(false); return; }
      if (ck === 'v' && clip) { e.preventDefault(); pasteHere(); return; }
      if (ck === 'd' && sel) { e.preventDefault(); duplicate(regionById(sel)); return; }
    }
    if (e.metaKey || e.ctrlKey || /^(INPUT|TEXTAREA|SELECT)$/.test(tg.tagName || '') && !(tg.type === 'range' || tg.type === 'checkbox') || tg.isContentEditable) return;
    var k = e.key;
    if (k === ' ') { e.preventDefault(); playBtn.click(); }
    else if (k === 'r' || k === 'R') { e.preventDefault(); recBtn.click(); }
    else if (k === 's' || k === 'S') { e.preventDefault(); splitHere(); }
    else if (k === 'Escape' && ctx) { closeMenu(); }
    else if (k === 'l' || k === 'L') { e.preventDefault(); loopBtn.click(); }
    else if (k === 'c' || k === 'C') { e.preventDefault(); clickBtn.click(); }
    else if ((k === 't' || k === 'T') && tapBtn) { e.preventDefault(); tapStart(); }
    else if ((k === 'd' || k === 'D') && dBtn) { e.preventDefault(); dBtn.click(); }
    else if ((k === 'u' || k === 'U') && sel) { e.preventDefault(); useSel(); }
    else if (k === 'Home' || k === 'Enter') { e.preventDefault(); homeBtn.click(); }
    else if ((k === 'Delete' || k === 'Backspace') && sel) { e.preventDefault(); deleteSel(); }
    else if (k === '+' || k === '=') zoomTo(view.ppb * 1.25);
    else if (k === '-' || k === '_') zoomTo(view.ppb / 1.25);
    else if (k === 'z' || k === 'Z') { e.preventDefault(); zoomFit(); }
    else if ((k === 'm' || k === 'M') && markBtn) { e.preventDefault(); addMark(); }
    else if (k === ',' || k === '<') { e.preventDefault(); jumpMark(-1); }
    else if (k === '.' || k === '>') { e.preventDefault(); jumpMark(1); }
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
      if (b !== jsonR) { takeIn(j.takes); ch = true; }
      if (tm !== lastTempo) { lastTempo = tm; ch = true; paintPad(); }
      if (dval && dval.value !== lastDrums && document.activeElement && !(document.activeElement.closest && document.activeElement.closest('.spd-drumpad'))) { lastDrums = dval.value; drums = readDrums(); if (dOut) dOut.gain.value = drums.vol / 100; paintPad(); }
      if (mval && mval.value !== lastMarks) { lastMarks = mval.value; marks = readMarks(); ch = true; }
      if (ch) { levels(); paintAll(); }
    }
  };
  tracks = R.tracks || [];
  jsonT = JSON.stringify(tracks);
  takeIn(R.takes);
  root.addEventListener('resize', function () { if (!drag) paintAll(); });
  paintAll();
  paintTransport();
  paintLag();
  paintPad();
  if (drums.on) loadKit();
  root.addEventListener('beforeunload', function (e) { if (recording || queue.length) { e.preventDefault(); e.returnValue = ''; } });
})(window);
