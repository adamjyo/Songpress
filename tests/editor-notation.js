/* Checks the Notation section of the works editor: the three boxes and the syllable line under each, and none of the
   Rhymes button, Sections chips, Credits, All ChordPro directives or ChordPro reference. The ChordPro tool keeps its
   palette, and the phone editor and Sessions keep Rhymes. The boxes are three columns where there is room.
   Runs the real page from PHP (tests/editor-page.php) and the real assets/writing-tools.js. Run: node tests/editor-notation.js */
'use strict';
var vm = require('vm'), cp = require('child_process'), path = require('path'), fs = require('fs');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var pages = JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-page.php')], { maxBuffer: 1 << 26 }).toString());

/* ---------- the page ---------- */
Object.keys(pages).forEach(function (k) {
  var h = pages[k], at = h.indexOf('data-panel="chart"'), notation = h.slice(at, h.indexOf('</section>', at));
  check(k + ': has the Notation section', at > -1, true);
  check(k + ': no section chips, credits or directives', [/sp-secpal/.test(h), /data-sec=/.test(h), /All ChordPro directives/.test(h), /Drag one into the chart/.test(h)], [false, false, false, false]);
  check(k + ': no ChordPro reference', [/sp-cpref/.test(h), /ChordPro reference/.test(h)], [false, false]);
  check(k + ': the three boxes are still in the form that is saved', ['lyrics', 'chords_lyrics', 'chordpro'].map(function (f) {
    return h.indexOf('<form method="post" class="spe-form"') < at && new RegExp('<textarea class="spe-chart" name="' + f + '"').test(notation);
  }), [true, true, true]);
  check(k + ': the ChordPro tool, the Transcriber and the chord sheet still open from here', ['id="spe-cp-open"', 'id="spe-tr-open"', 'id="spe-cp-frame"', 'id="spe-sheet-frame"', 'assets/sheet-link.js', 'assets/writing-tools.js'].filter(function (s) { return notation.indexOf(s) < 0; }), []);
});

/* ---------- side by side ---------- */
Object.keys(pages).forEach(function (k) {
  var h = pages[k], at = h.indexOf('<div class="spe-charts">'), cols = h.slice(at, h.indexOf('</div>', at)), after = h.slice(at + cols.length);
  check(k + ': the three columns hold the three boxes, in order, and nothing else', [at > -1, (cols.match(/<textarea class="spe-chart" name="\w+"/g) || []).map(function (t) { return /name="(\w+)"/.exec(t)[1]; }), (cols.match(/<label class="spe-field/g) || []).length, (cols.match(/<\/label>/g) || []).length], [true, ['lyrics', 'chords_lyrics', 'chordpro'], 3, 3]);
  check(k + ': the ChordPro buttons stay with their box', [cols.indexOf('id="spe-cp-open"') > -1, cols.indexOf('id="spe-tr-open"') > -1], [true, true]);
  check(k + ': the chord sheet comes after them, full width', [cols.indexOf('spe-sheet') > -1, after.indexOf('class="spe-sheet adv"') > -1, /^<\/div><details class="spe-sheet/.test(after)], [false, true, true]);
});
var css = fs.readFileSync(path.join(__dirname, '../assets/songpress.css'), 'utf8'), rule = (/@container \(min-width:(\d+)px\)\{\s*\.spe-charts\{([^}]*)\}([\s\S]*?)\n\}/.exec(css) || []);
check('three equal columns from 900px, lined up at the top; under that no rule, so they stack', [rule[1], /grid-template-columns:repeat\(3,minmax\(0,1fr\)\)/.test(rule[2]), /align-items:start/.test(rule[2]), css.split('.spe-charts{').length], ['900', true, true, 2]);
check('Chords and lyrics does not wrap in its column, so chords stay over their words', /textarea\[name=chords_lyrics\]\{white-space:pre;overflow-x:auto\}/.test(rule[3]), true);

/* ---------- the line under each box ---------- */
function node(tag) {
  var on = {}, e = { tag: tag, className: '', textContent: '', kids: [], attrs: {}, parentNode: null, disabled: false,
    getAttribute: function (a) { return a in e.attrs ? e.attrs[a] : null; }, setAttribute: function (a, v) { e.attrs[a] = String(v); },
    appendChild: function (c) { c.parentNode = e; e.kids.push(c); return c; },
    insertBefore: function (c, ref) { c.parentNode = e; var i = e.kids.indexOf(ref); if (i < 0) e.kids.push(c); else e.kids.splice(i, 0, c); return c; },
    addEventListener: function (t, f) { (on[t] = on[t] || []).push(f); }, fire: function (t) { (on[t] || []).forEach(function (f) { f({}); }); } };
  e.classList = { contains: function (c) { return e.className.split(' ').indexOf(c) > -1; }, add: function () {}, remove: function () {}, toggle: function () {} };
  Object.defineProperty(e, 'nextSibling', { get: function () { var k = e.parentNode.kids; return k[k.indexOf(e) + 1] || null; } });
  return e;
}
function all(e, cls) { return e.kids.reduce(function (o, k) { return o.concat(k.classList.contains(cls) ? [k] : [], all(k, cls)); }, []); }
function under(cls, value) { // the page's own script on one box, with the cursor in the last word
  var wrap = node('label'), ta = wrap.appendChild(node('textarea'));
  ta.className = cls; ta.value = value; ta.selectionStart = ta.selectionEnd = value.length;
  var doc = { readyState: 'complete', createElement: node, addEventListener: function () {}, querySelectorAll: function () { return [ta]; } };
  var win = { document: doc, Promise: Promise };
  win.window = win;
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../assets/writing-tools.js'), 'utf8'), win);
  return { ta: ta, line: function () { return all(wrap, 'sp-wt-info').map(function (x) { return x.textContent; }); }, rhymes: all(wrap, 'sp-wt-btn').map(function (x) { return x.textContent; }) };
}
var works = under('spe-chart', '[G]Walked along the [C]river');
check('works editor: no Rhymes button', works.rhymes, []);
check('works editor: the syllables, without the word Rhymes looked up', works.line(), ['Line 1: 6 syllables']);
works.ta.value += '\nstone'; works.ta.selectionStart = works.ta.selectionEnd = works.ta.value.length; works.ta.fire('input');
check('works editor: the count follows the typing', works.line(), ['Line 2: 1 syllables']);
var phone = under('', 'Walked along the river');
check('phone editor and Sessions: Rhymes stays, with its word', [phone.rhymes, phone.line()], [['Rhymes'], ['Line 1: 6 syllables · "river"']]);

console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
