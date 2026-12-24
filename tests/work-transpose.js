/* The Transpose buttons over the chord sheet on a work's page (sheet_panel in includes/class-frontend.php): the script is
   taken from the page's own source and pressed here. As chordpro.org has it, down spells with flats and up with sharps,
   until the sharp/flat button is pressed. Run: node tests/work-transpose.js */
'use strict';
var src = require('fs').readFileSync(__dirname + '/../includes/class-frontend.php', 'utf8');
var at = src.indexOf("<script>(function(){var r=document.currentScript.parentNode,f=r.querySelector(\"iframe\")");
var js = src.slice(at + 8, src.indexOf('</script>', at)).replace(/'\s*\n\s*\. '/g, '');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
function el(attrs) {
  return { a: attrs || {}, on: {}, textContent: '', hidden: false, getAttribute: function (k) { return k in this.a ? this.a[k] : null; }, setAttribute: function (k, v) { this.a[k] = String(v); }, addEventListener: function (t, f) { this.on[t] = f; } };
}
function panel(key) {
  var print = el({ href: '/?sheet=1' }), kb = el(), rs = el({ 'data-tr': '0' }), fb = el({ 'data-fl': '1' }), sent = [], root = el();
  var parts = { iframe: { contentWindow: { postMessage: function (m) { sent.push(m); } } }, '[data-share]': null, '.songpress-trkey b': kb, '.songpress-trkey': el({ 'data-key': key }), '.songpress-trreset': rs, '.songpress-trfl': fb };
  root.querySelector = function (q) { return parts[q]; };
  new Function('document', 'window', 'location', 'navigator', js)({ currentScript: { parentNode: root }, querySelectorAll: function () { return [print]; } }, el(), { origin: 'x' }, {});
  var press = function (b, sel) { root.on.click({ target: { closest: function (q) { return q === sel ? b : null; } } }); };
  return { down: function () { press(el({ 'data-tr': '-1' }), '[data-tr]'); }, up: function () { press(el({ 'data-tr': '1' }), '[data-tr]'); }, reset: function () { press(rs, '[data-tr]'); }, flats: function () { press(fb, '.songpress-trfl'); },
    see: function () { var m = sent[sent.length - 1] || {}; return [kb.textContent, m.spTranspose, m.spFlats, print.a.href]; } };
}

var p = panel('G'); p.down();
check('down from G: Gb, spelled with flats, on the sheet and in print', p.see(), ['Gb', -1, true, '/?sheet=1&tr=-1&fl=1']);
p.reset(); p.up();
check('up from G: G#, spelled with sharps', p.see(), ['G#', 1, false, '/?sheet=1&tr=1']);
p.flats();
check('the sharp/flat button changes the spelling', p.see(), ['Ab', 1, true, '/?sheet=1&tr=1&fl=1']);
p.up(); p.up();
check('and it stays as pressed', p.see(), ['Bb', 3, true, '/?sheet=1&tr=3&fl=1']);
p = panel('D'); p.down(); p.flats();
check('down, then sharps by choice', p.see(), ['C#', -1, false, '/?sheet=1&tr=-1']);
p.down(); p.down();
check('sharps stay while going down', p.see(), ['B', -3, false, '/?sheet=1&tr=-3']);
p = panel('G'); p.down(); p.reset();
check('back to the original key: as the chart has it', p.see(), ['G', 0, false, '/?sheet=1']);
console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
