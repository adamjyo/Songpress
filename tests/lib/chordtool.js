/* Loads assets/chordtool.js the way the page does, with a stand-in page, and gives the tests what it shares
   (window.SPChordTool). txt() turns a sheet's HTML into its words, one block to an item. */
'use strict';
var fs = require('fs'), path = require('path'), vm = require('vm');
var A = path.join(__dirname, '..', '..', 'assets');
exports.load = function (cfg) {
  var el = function () { return { value: '', style: {}, checked: false, hidden: false, addEventListener: function () {}, innerHTML: '', getAttribute: function () { return null; } }; }, els = {};
  var win = { SP_SHEET: cfg || {}, addEventListener: function () {}, setTimeout: setTimeout, clearTimeout: clearTimeout, console: console,
    location: { search: '', origin: 'x' }, localStorage: { getItem: function () { return null; }, setItem: function () {} } };
  win.window = win;
  win.document = { addEventListener: function () {}, body: { getAttribute: function () { return null; } },
    getElementById: function (i) { if (i === 'ct-dged' || i === 'ct-sheetframe') return null; return els[i] || (els[i] = el()); } };
  vm.createContext(win);
  ['chordpro-tags.js', 'chordpro-markup.js', 'chord-shapes.js', 'chordpro-parts.js', 'chordtool.js'].forEach(function (f) { vm.runInContext(fs.readFileSync(path.join(A, f), 'utf8'), win, { filename: f }); });
  win.SPChordTool.els = els;
  return win.SPChordTool;
};
exports.txt = function (h) {
  return h.replace(/<i>&nbsp;<\/i>/g, '').replace(/<svg[\s\S]*?<\/svg>/g, '').replace(/<br>/g, '\n').replace(/<\/(p|h1|h4|div|section|header|figure|footer|pre)>/g, '\n').replace(/<[^>]+>/g, '')
    .replace(/&nbsp;/g, ' ').replace(/&quot;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&').split('\n').map(function (s) { return s.replace(/\s+$/, ''); }).filter(Boolean);
};
