/* SongPress sessions: merging lyrics that two people changed at the same time.
   merge3(base, mine, theirs) keeps both people's edits. Lines are compared first; when both changed the same
   single line, the two edits are combined if they touch different parts of it (typing at the same spot puts
   theirs first). When they really clash, both
   versions of the lines are kept (theirs first, then mine) so no words are lost.
   Works in the browser (window.SPMerge) and in node (require), for tests/session-merge.js. */
(function (root) {
  'use strict';

  /* Pairs [i, j] of lines that stay the same between a and b, in order (longest common subsequence). */
  function common(a, b) {
    var n = a.length, m = b.length, i, j;
    var pre = 0;
    while (pre < n && pre < m && a[pre] === b[pre]) pre++;
    var suf = 0;
    while (suf < n - pre && suf < m - pre && a[n - 1 - suf] === b[m - 1 - suf]) suf++;
    var out = [];
    for (i = 0; i < pre; i++) out.push([i, i]);
    var a0 = pre, a1 = n - suf, b0 = pre, b1 = m - suf, rows = a1 - a0, cols = b1 - b0;
    if (rows > 0 && cols > 0 && rows * cols <= 4000000) {
      var w = cols + 1, t = new Uint32Array((rows + 1) * w);
      for (i = rows - 1; i >= 0; i--) {
        for (j = cols - 1; j >= 0; j--) {
          t[i * w + j] = a[a0 + i] === b[b0 + j] ? t[(i + 1) * w + j + 1] + 1 : Math.max(t[(i + 1) * w + j], t[i * w + j + 1]);
        }
      }
      i = 0; j = 0;
      while (i < rows && j < cols) {
        if (a[a0 + i] === b[b0 + j]) { out.push([a0 + i, b0 + j]); i++; j++; }
        else if (t[(i + 1) * w + j] >= t[i * w + j + 1]) i++;
        else j++;
      }
    }
    for (i = 0; i < suf; i++) out.push([n - suf + i, m - suf + i]);
    return out;
  }

  function same(x, y) {
    if (x.length !== y.length) return false;
    for (var i = 0; i < x.length; i++) if (x[i] !== y[i]) return false;
    return true;
  }

  /* One line that both people edited: combine the edits when they do not overlap. Returns null when they do. */
  function mergeLine(b, x, y) {
    function span(s) {
      var p = 0;
      while (p < b.length && p < s.length && b[p] === s[p]) p++;
      var q = 0;
      while (q < b.length - p && q < s.length - p && b[b.length - 1 - q] === s[s.length - 1 - q]) q++;
      return { from: p, to: b.length - q, text: s.slice(p, s.length - q) };
    }
    var ex = span(x), ey = span(y);
    if (ex.from === ex.to && ey.from === ey.to && ex.from === ey.from) { // both only typed, at the same spot: theirs, then mine
      return b.slice(0, ex.from) + ey.text + ex.text + b.slice(ex.from);
    }
    if (ex.from === ey.from && ex.to === ey.to) return null; // both replaced the same words differently
    if (ex.to <= ey.from) {
      return b.slice(0, ex.from) + ex.text + b.slice(ex.to, ey.from) + ey.text + b.slice(ey.to);
    }
    if (ey.to <= ex.from) {
      return b.slice(0, ey.from) + ey.text + b.slice(ey.to, ex.from) + ex.text + b.slice(ex.to);
    }
    return null;
  }

  function chunk(b, x, y) {
    if (same(x, b)) return y;
    if (same(y, b)) return x;
    if (same(x, y)) return x;
    if (b.length === x.length && b.length === y.length) { // the same lines, edited inside: merge them one by one
      var lines = [], ok = true;
      for (var i = 0; i < b.length && ok; i++) {
        if (x[i] === b[i] || x[i] === y[i]) lines.push(y[i]);
        else if (y[i] === b[i]) lines.push(x[i]);
        else { var one = mergeLine(b[i], x[i], y[i]); if (one === null) ok = false; else lines.push(one); }
      }
      if (ok) return lines;
    }
    var out = y.slice();
    x.forEach(function (line) { if (out.indexOf(line) < 0 || line === '') out.push(line); });
    return out;
  }

  function merge3(base, mine, theirs) {
    base = String(base || ''); mine = String(mine || ''); theirs = String(theirs || '');
    if (mine === theirs || theirs === base) return mine;
    if (mine === base) return theirs;
    var B = base.split('\n'), X = mine.split('\n'), Y = theirs.split('\n');
    var mx = {}, my = {};
    common(B, X).forEach(function (p) { mx[p[0]] = p[1]; });
    common(B, Y).forEach(function (p) { my[p[0]] = p[1]; });
    var out = [], bi = 0, xi = 0, yi = 0;
    for (var k = 0; k <= B.length; k++) {
      var anchor = k === B.length || (k in mx && k in my && mx[k] >= xi && my[k] >= yi);
      if (!anchor) continue;
      var xe = k === B.length ? X.length : mx[k], ye = k === B.length ? Y.length : my[k];
      Array.prototype.push.apply(out, chunk(B.slice(bi, k), X.slice(xi, xe), Y.slice(yi, ye)));
      if (k < B.length) out.push(B[k]);
      bi = k + 1; xi = xe + 1; yi = ye + 1;
    }
    return out.join('\n');
  }

  /* Where a caret at `pos` in `before` should sit in `after`, keeping it next to the same words. */
  function caret(before, after, pos) {
    var p = 0;
    while (p < before.length && p < after.length && before[p] === after[p]) p++;
    if (pos <= p) return pos;
    var q = 0;
    while (q < before.length - p && q < after.length - p && before[before.length - 1 - q] === after[after.length - 1 - q]) q++;
    if (pos >= before.length - q) return pos + (after.length - before.length);
    return Math.min(after.length, p + (after.length - p - q));
  }

  /* What changed between two texts, as up to `max` stretches of lines {from, to}, for the chat. */
  function changed(a, b, max) {
    var A = String(a || '').split('\n'), B = String(b || '').split('\n'), out = [], ai = 0, bi = 0;
    var pairs = common(A, B).concat([[A.length, B.length]]);
    pairs.forEach(function (p) {
      if (p[0] > ai || p[1] > bi) {
        var from = A.slice(ai, p[0]).join('\n').trim(), to = B.slice(bi, p[1]).join('\n').trim();
        if (from !== to) out.push({ from: from.slice(0, 500), to: to.slice(0, 500) });
      }
      ai = p[0] + 1; bi = p[1] + 1;
    });
    return out.slice(0, max || 3);
  }

  /* Who wrote each character, kept as runs: [[length, person key], ...]. */
  function expand(runs, len) {
    var out = [];
    (runs || []).forEach(function (r) { for (var i = 0; i < r[0] && out.length < len; i++) out.push(r[1] || ''); });
    while (out.length < len) out.push('');
    return out;
  }
  function compact(keys) {
    var out = [];
    keys.forEach(function (k) {
      if (out.length && out[out.length - 1][1] === k) out[out.length - 1][0]++;
      else out.push([1, k]);
    });
    return out;
  }
  /* The runs for `after`, made from the runs for `before`: whatever is new between them was written by `me`.
     Lines are matched first, so edits in several places do not color the words between them. */
  function edit(runs, before, after, me) {
    before = String(before || ''); after = String(after || '');
    var keys = expand(runs, before.length), out = [];
    var A = before.split('\n'), B = after.split('\n'), aStart = [], bStart = [], k, at = 0;
    for (k = 0; k < A.length; k++) { aStart.push(at); at += A[k].length + 1; }
    at = 0;
    for (k = 0; k < B.length; k++) { bStart.push(at); at += B[k].length + 1; }
    function block(a0, a1, b0, b1) { // characters before[a0..a1) became after[b0..b1)
      var x = before.slice(a0, a1), y = after.slice(b0, b1), p = 0, q = 0, i;
      while (p < x.length && p < y.length && x[p] === y[p]) p++;
      while (q < x.length - p && q < y.length - p && x[x.length - 1 - q] === y[y.length - 1 - q]) q++;
      for (i = 0; i < p; i++) out.push(keys[a0 + i]);
      for (i = 0; i < y.length - p - q; i++) out.push(me || '');
      for (i = x.length - q; i < x.length; i++) out.push(keys[a0 + i]);
    }
    var ai = 0, bi = 0;
    common(A, B).concat([[A.length, B.length]]).forEach(function (pr) {
      var aEnd = pr[0] < A.length ? aStart[pr[0]] : before.length, bEnd = pr[1] < B.length ? bStart[pr[1]] : after.length;
      var a0 = ai < A.length ? aStart[ai] : before.length, b0 = bi < B.length ? bStart[bi] : after.length;
      if (pr[0] < A.length) {
        block(a0, aEnd, b0, bEnd);
        var len = A[pr[0]].length + (pr[0] < A.length - 1 ? 1 : 0), blen = B[pr[1]].length + (pr[1] < B.length - 1 ? 1 : 0);
        for (var c = 0; c < blen; c++) out.push(c < len ? keys[aEnd + c] : (me || ''));
      } else block(a0, before.length, b0, after.length);
      ai = pr[0] + 1; bi = pr[1] + 1;
    });
    return compact(out.slice(0, after.length));
  }

  var COLORS = ['#ff9900', '#7eb6ff', '#7dffb3', '#ff7eb6', '#ffe27e', '#c79bff', '#ff9f7e', '#7ef0ff'];
  /* A person's color, the same on every screen: the old S&P sessions palette, picked from their key. */
  function color(key) {
    var s = String(key || ''), n = 0;
    if (!s) return '';
    for (var i = 0; i < s.length; i++) n = (n + s.charCodeAt(i) * (i + 1)) % COLORS.length;
    return COLORS[n];
  }
  /* A person key from a name, as SongPress makes it (letters and digits only, lower case). */
  function key(name) { return String(name || '').replace(/[^a-z0-9]/gi, '').toLowerCase(); }

  var api = { merge3: merge3, caret: caret, changed: changed, expand: expand, compact: compact, edit: edit, color: color, key: key };
  if (typeof module === 'object' && module.exports) module.exports = api;
  else root.SPMerge = api;
})(this);
