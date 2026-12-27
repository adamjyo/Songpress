/* Checks the Unique tick beside a version's Release heading (assets/editor-unique.js): it saves on its own the moment it is
   clicked, asks before it is unticked, waits for typing that is still being saved, goes back to what is saved when anything
   fails, and then shows the page again in place, so music keeps playing. Also checks that the page the editor prints has the
   tick on every version, unticked unless it is saved as Unique, and that the style sheet gives it a size: before 0.72.348 the
   rule for the editor's text boxes squeezed it to no width at all. Run: node tests/unique-tick.js */
'use strict';
var cp = require('child_process'), fs = require('fs'), path = require('path');
var X = require('../assets/editor-unique.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}

/* A pretend tick on a pretend page. click() changes it the way a click does. */
function tick(on, opts) {
  opts = opts || {};
  var L = { sent: [], said: [], asked: 0, reloads: 0, kicks: 0, revision: 0, looks: 0, timers: [] };
  var b = L.box = { checked: on, disabled: false, addEventListener: function (t, fn) { b.on = fn; } };
  L.click = function () { if (b.disabled) return; b.checked = !b.checked; b.on(); };
  L.env = {
    text: { ask: 'Sure?', saving: 'Saving', wait: 'Wait', failed: 'Failed', stuck: 'Stuck' },
    ask: function () { L.asked++; return opts.yes !== false; },
    pending: function () { L.looks++; return opts.pending ? opts.pending(L) : false; },
    refused: function () { return !!opts.refused; },
    kick: function () { L.kicks++; },
    later: function (fn) { L.timers.push(fn); },
    send: function (v) { L.sent.push(v); return opts.send ? opts.send(v) : Promise.resolve({ success: true, data: { unique: v, revision: 9 } }); },
    revision: function (r) { L.revision = r; },
    reload: function () { L.reloads++; },
    say: function (t, e) { L.said.push([t, e]); }
  };
  L.w = X.bind(b, L.env);
  return L;
}
function flush(L) { // run what is waiting until nothing is
  return new Promise(function (done) {
    var quiet = 0;
    (function go() { if (L.timers.length) { quiet = 0; L.timers.shift()(); } else if (++quiet > 4) { done(); return; } setImmediate(go); })();
  });
}

(async function () {
  var L = tick(false);
  check('nothing is sent until it is clicked', [L.sent, L.reloads], [[], 0]);
  L.click();
  check('while saving it cannot be clicked twice', [L.box.disabled, L.w.busy()], [true, true]);
  await flush(L);
  check('ticking: saved at once without a question, new revision taken, page shown again', [L.sent, L.asked, L.revision, L.reloads, L.box.checked], [[true], 0, 9, 1, true]);

  L = tick(true); L.click(); await flush(L);
  check('unticking: asks, then saves', [L.asked, L.sent, L.box.checked, L.reloads], [1, [false], false, 1]);
  L = tick(true, { yes: false }); L.click(); await flush(L);
  check('unticking and answering no: stays ticked, nothing sent', [L.asked, L.sent, L.box.checked, L.box.disabled, L.reloads], [1, [], true, false, 0]);

  L = tick(false, { send: function () { return Promise.resolve({ success: false, data: { msg: 'Not allowed.' } }); } }); L.click(); await flush(L);
  check('refused: goes back, says why, can be clicked again', [L.box.checked, L.box.disabled, L.said.pop(), L.reloads], [false, false, ['Not allowed.', true], 0]);
  L = tick(false, { send: function () { return Promise.reject(new Error('net')); } }); L.click(); await flush(L);
  check('no connection: goes back and says so', [L.box.checked, L.said.pop(), L.reloads], [false, ['Failed', true], 0]);

  L = tick(false, { pending: function (l) { return l.looks < 4; } }); L.click();
  check('typing still being saved: waits for it', [L.sent, L.kicks], [[], 1]);
  await flush(L);
  check('typing saved: then the tick is sent', [L.sent, L.kicks, L.reloads], [[true], 1, 1]);
  L = tick(false, { pending: function () { return true; } }); L.click(); await flush(L);
  check('typing that never saves: nothing is sent and the tick goes back', [L.sent, L.box.checked, L.said.pop(), L.reloads], [[], false, ['Wait', true], 0]);
  L = tick(false, { pending: function (l) { return l.sent.length > 0; } }); L.click(); await flush(L);
  check('typed while the tick was saving and not saved: the page is not loaded over it', [L.sent, L.box.checked, L.said.pop(), L.reloads], [[true], true, ['Stuck', true], 0]);
  L = tick(false, { refused: true }); L.click(); await flush(L);
  check('an ISRC that could not be saved is on the page: the tick is saved and the note stays', [L.sent, L.box.checked, L.said.pop(), L.reloads], [[true], true, ['Stuck', true], 0]);
  check('safe to run twice on one page', X.bind(L.box, L.env), null);

  // the page the editor prints
  var pages = JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-page.php')], { encoding: 'utf8', maxBuffer: 64 << 20 }));
  var tag = function (h) { return (h.match(/<input\b[^>]*\bid="spe-unique"[^>]*>/g) || []); };
  check('one tick on each version, none on an original or a new work', ['original', 'version', 'version of its own', 'new work'].map(function (k) { return tag(pages[k]).length; }), [0, 1, 1, 0]);
  check('ticked only when the version is saved as Unique', [/ checked/.test(tag(pages.version)[0]), / checked/.test(tag(pages['version of its own'])[0])], [false, true]);
  check('it has no form name, so the autosave never sends it', / name=/.test(tag(pages.version)[0]), false);
  check('its script is on the page', pages.version.indexOf('songpress_unique_ajax') > -1, true);
  var js = fs.readFileSync(path.join(__dirname, '../assets/editor-unique.js'), 'utf8');
  check('it shows the page again in place, so music keeps playing', [/SPGO\(root\.location\.href, true\)/.test(js), /\.submit\(\)/.test(js)], [true, false]);

  // the style sheet
  var css = fs.readFileSync(path.join(__dirname, '../assets/songpress.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
  var wide = (css.match(/[^{}]+\{[^{}]*\}/g) || []).filter(function (r) { return /\.sp-editor/.test(r) && /\binput\b/.test(r) && /[;{]\s*width:\s*100%/.test(r); });
  check('the full-width rules for the editor\'s text boxes were found', wide.length > 0, true);
  var tops = function (sel) { var d = 0, out = ['']; sel.split('').forEach(function (c) { d += c === '(' ? 1 : c === ')' ? -1 : 0; if (c === ',' && !d) out.push(''); else out[out.length - 1] += c; }); return out; };
  var reaches = [];
  wide.forEach(function (r) { tops(r.split('{')[0]).forEach(function (one) { // the last part of each selector: an input of any type, with ticks not left out
    var last = one.trim().split(/[\s>]+/).pop();
    if (/^input\b/.test(last) && !/^input\[type=(?!checkbox|radio)/.test(last) && !(/:not\([^{]*checkbox/.test(last) && /:not\([^{]*radio/.test(last))) reaches.push(one.trim());
  }); });
  check('none of them reaches a tick (the sessions people table holds only text boxes)', reaches.filter(function (r) { return r !== '.sp-editor .spl-ptable input'; }), []);
  var size = /\.sp-app \.spe-uniq input\[type=checkbox\]\{([^}]*)\}/.exec(css);
  check('the tick has a size and an outline of its own', size && [/(^|;)width:22px/.test(size[1]), /height:22px/.test(size[1]), /border:/.test(size[1])], [true, true, true]);

  console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
  process.exit(bad ? 1 : 0);
})();
