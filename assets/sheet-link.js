/* SongPress: the page around a chord sheet that can be typed in. The chart's text box and the sheet beside it are one thing:
   what is typed in the sheet (assets/sheet-edit.js, inside the frame) comes here and goes in the box, and Undo and Redo go
   back over both sides in the order things were typed. Used by the ChordPro tool, the Transcriber and the work editor. */
(function () {
  'use strict';

  function host(frame, ta) {
    var hist = [{ t: ta.value }], i = 0, by = '', when = 0, from = 'code';
    function locked() { return ta.readOnly || ta.disabled; }
    function post(m) { if (frame.contentWindow) frame.contentWindow.postMessage(m, window.location.origin); }

    /* one step for each run of typing; who: code, sheet, or nothing for a button that changes the chart */
    function note(who, at, was) {
      var t = ta.value, now = Date.now();
      if (t === hist[i].t) { if (at && who === by && String(was) === String(hist[i].at)) { hist[i].at = at; when = now; } return; } /* the cursor moved on, the code is as it was */
      hist.length = i + 1;
      if (who && who === by && now - when < 700 && i > 0 && String(was) === String(was && hist[i].at)) hist[i] = { t: t, at: at, from: hist[i].from };
      else { hist.push({ t: t, at: at, from: was }); i++; }
      if (hist.length > 400) { hist.shift(); i--; }
      by = who || ''; when = now;
    }
    function change() { ta.dispatchEvent(new window.Event('input', { bubbles: true })); }

    /* where two texts part: how far they are the same from the start, and from the end */
    function parts(a, b) {
      var s = 0, e = 0, m = Math.min(a.length, b.length);
      while (s < m && a.charAt(s) === b.charAt(s)) s++;
      while (e < m - s && a.charAt(a.length - 1 - e) === b.charAt(b.length - 1 - e)) e++;
      return [s, e];
    }
    /* bring the changed line of the chart into view, without taking the cursor from the sheet */
    function reveal(at) {
      var d = window.document, cs, m, top;
      if (!d.createElement || !ta.parentNode || !ta.clientHeight) return;
      cs = window.getComputedStyle(ta); m = d.createElement('div');
      m.style.cssText = 'position:absolute;visibility:hidden;left:-9999px;top:0;white-space:pre-wrap;overflow-wrap:break-word;box-sizing:border-box;width:' + ta.clientWidth + 'px';
      ['fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'paddingLeft', 'paddingRight', 'tabSize'].forEach(function (k) { m.style[k] = cs[k]; });
      m.textContent = ta.value.slice(0, at) + '\u200b';
      d.body.appendChild(m); top = m.offsetHeight; d.body.removeChild(m);
      if (top < ta.scrollTop + 30 || top > ta.scrollTop + ta.clientHeight - 10) ta.scrollTop = Math.max(0, top - ta.clientHeight / 2);
    }
    function put(t) {
      var p = parts(ta.value, t), y = ta.scrollTop;
      ta.value = t; ta.scrollTop = y;
      return t.length - p[1];
    }
    function go(d) {
      if (locked()) return;
      note();
      if (i + d < 0 || i + d >= hist.length) return;
      var at = d < 0 ? hist[i].from : hist[i + 1].at; /* where the cursor was before, or after */
      i += d; by = '';
      var h = hist[i], end = put(h.t);
      change(); reveal(end);
      if (window.document.activeElement === ta) ta.setSelectionRange(end, end);
      post({ spChart: h.t, spForce: 1, spAt: at, spLine: h.t.slice(0, end).split('\n').length - 1 });
    }

    ta.addEventListener('input', function () { note(from); });
    ta.addEventListener('keydown', function (e) {
      var k = String(e.key).toLowerCase();
      if ((!e.metaKey && !e.ctrlKey) || e.altKey || locked()) return;
      if (k === 'z') { e.preventDefault(); go(e.shiftKey ? 1 : -1); } else if (k === 'y' && e.ctrlKey) { e.preventDefault(); go(1); }
    });
    ta.addEventListener('beforeinput', function (e) { /* Edit > Undo in the menu */
      if (e.inputType === 'historyUndo' || e.inputType === 'historyRedo') { e.preventDefault(); go(e.inputType === 'historyUndo' ? -1 : 1); }
    });
    window.addEventListener('message', function (e) {
      var m = e.data;
      if (e.origin !== window.location.origin || !m || !frame.contentWindow || e.source !== frame.contentWindow || locked()) return;
      if (m.spSheetReady) post({ spEdit: 1 });
      else if (typeof m.spSheetEdit === 'string') {
        note(); /* what a button did to the chart since */
        var end = put(m.spSheetEdit);
        note('sheet', m.at, m.from); from = 'sheet'; change(); from = 'code'; reveal(end);
      } else if (m.spUndo) go(-1);
      else if (m.spRedo) go(1);
    });
    return { note: function () { note(); }, reset: function () { hist = [{ t: ta.value }]; i = 0; by = ''; } };
  }

  window.SPSheetLink = { host: host };
}());
