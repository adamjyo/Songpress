/* Checks the line in a version's Release section that says what it still lacks before release: it is on versions only, right under
   the heading and outside every form field, and each save puts the new words there. What counts as missing is checked in
   tests/release-check.php. Uses the real editor page from PHP (tests/editor-page.php deal) with the real autosave script.
   Run: node tests/editor-relcheck.js */
'use strict';
var cp = require('child_process'), path = require('path'), dom = require('./lib/dom.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var P = JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-page.php'), 'deal'], { maxBuffer: 1 << 26 }).toString());
function text(html) { var l = dom.page(html).document.getElementById('spe-relcheck'); return l ? l.textContent : null; }

check('on a version: what is missing, with no word of the splits that add up', text(P.version), 'Still needed for release: ISRC, cover art, audio, genre, release date');
check('on an outside cover: its license, not the splits', text(P['version of its own']), 'Still needed for release: ISRC, cover art, audio, genre, release date, mechanical license');
check('an original and a new work have no such line', [text(P.original), text(P['new work'])], [null, null]);

var page = dom.page(P.version), doc = page.document, w = page.window, line = doc.getElementById('spe-relcheck'), form = doc.getElementById('spe-form');
check('it is in the Release section, right under the heading', [!!line.closest('[data-panel=release]'), [].slice.call(line.parentNode.children, 0, 3).map(function (x) { return x.className; })], [true, ['spe-relh', 'spe-relcheck', 'spe-grid']]);
check('it holds nothing that is saved or pressed', line.querySelectorAll('input,select,textarea,button,a').length, 0);

var nx = doc.getElementById('spe-nextstep');
check('the song\'s next publishing step is in Publishing, right under the heading', [!!nx.closest('[data-panel=publishing]'), [].indexOf.call(nx.parentNode.children, nx), nx.textContent], [true, 1, 'Next: Fix the shares']);

/* the real autosave, answered three times */
var answers = [{ check: '<b>Still needed for release:</b> audio', next: '<b>Next:</b> Register it with BMI' }, {}, { check: '', next: '' }], sent = 0, timers = [];
w.FormData = function (f) { this.e = dom.sent(f); };
w.FormData.prototype = { forEach: function (cb) { var s = this; Object.keys(s.e).forEach(function (k) { cb(String(s.e[k]), k); }); }, set: function (k, v) { this.e[k] = v; } };
w.setTimeout = function (fn) { timers.push(fn); return timers.length; }; w.clearTimeout = function () {}; w.setInterval = function () { return 0; };
w.location = { href: 'https://site.test/app/', reload: function () {} };
w.fetch = function () { var d = Object.assign({ revision: 4 + sent, id: 5 }, answers[sent++]); return Promise.resolve({ json: function () { return { success: true, data: d }; } }); };
if (!form.elements) form.elements = { revision: form.querySelector('[name=revision]'), song_id: form.querySelector('[name=song_id]') };
page.run([].filter.call(doc.querySelectorAll('script'), function (s) { return /songpress_autosave/.test(s.textContent); })[0].textContent);
var box = form.querySelector('input[name="codes[isrc0][value]"]');
function save(v, then) {
  box.value = v; box.dispatchEvent(new w.Event('input', { bubbles: true }));
  timers.splice(0).forEach(function (fn) { fn(); });
  setImmediate(function () { setImmediate(function () { setImmediate(then); }); });
}
save('QZ-ONE-26-00001', function () {
  check('a save puts the new words in the line', [sent, line.textContent], [1, 'Still needed for release: audio']);
  check('and in the next publishing step', nx.textContent, 'Next: Register it with BMI');
  save('QZ-ONE-26-00002', function () {
    check('an answer without the line leaves it alone', [sent, line.textContent], [2, 'Still needed for release: audio']);
    check('and the next step too', nx.textContent, 'Next: Register it with BMI');
    save('QZ-ONE-26-00003', function () {
      check('an empty line (taken down) goes', [sent, line.textContent, nx.textContent], [3, '', '']);
      console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' editor-relcheck checks passed');
      process.exit(bad ? 1 : 0);
    });
  });
});
