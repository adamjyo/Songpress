/* Checks for the page around a sheet that can be typed in (assets/sheet-link.js): taking its changes into the chart, and
   one Undo for both sides. Run: node tests/sheet-link.js */
'use strict';
var fs = require('fs'), path = require('path'), vm = require('vm');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
function setup(value, readOnly) {
  var on = {}, tl = {}, sent = [], clock = 0, inputs = 0;
  var win = { addEventListener: function (k, f) { (on[k] = on[k] || []).push(f); }, location: { origin: 'x' }, Event: function (t) { this.type = t; }, Date: { now: function () { return clock; } } };
  win.window = win; win.document = { activeElement: null };
  var ta = { value: value, readOnly: !!readOnly, scrollTop: 0, selectionStart: 0, selectionEnd: 0, addEventListener: function (k, f) { (tl[k] = tl[k] || []).push(f); },
    dispatchEvent: function (e) { inputs++; (tl[e.type] || []).forEach(function (f) { f(e); }); }, setSelectionRange: function (a, b) { ta.selectionStart = a; ta.selectionEnd = b; } };
  var cw = { postMessage: function (m) { sent.push(m); } }, frame = { contentWindow: cw };
  vm.createContext(win); vm.runInContext(fs.readFileSync(path.join(__dirname, '..', 'assets', 'sheet-link.js'), 'utf8'), win);
  var link = win.SPSheetLink.host(frame, ta);
  return { ta: ta, link: link, sent: sent, wait: function (ms) { clock += ms; }, inputs: function () { return inputs; },
    say: function (d, src, origin) { on.message.forEach(function (f) { f({ data: d, source: src || cw, origin: origin || 'x' }); }); },
    type: function (t) { ta.value = t; ta.dispatchEvent({ type: 'input' }); },
    key: function (k, shift) { var stopped = false; tl.keydown.forEach(function (f) { f({ key: k, metaKey: true, shiftKey: !!shift, preventDefault: function () { stopped = true; } }); }); return stopped; } };
}
var p = setup('one');
p.say({ spSheetReady: 1 });
check('the sheet is told it can be typed in', p.sent, [{ spEdit: 1 }]);
p.say({ spSheetEdit: 'one!', at: [0, 'w', 4, 4] });
check('what is typed in the sheet is in the chart, and the page hears of it (saving, diagrams)', [p.ta.value, p.inputs()], ['one!', 1]);
p.wait(2000); p.type('one! two');
p.wait(100); p.type('one! two three');
check('undo in the code takes back a run of typing', [p.key('z'), p.ta.value], [true, 'one!']);
check('and shows it in the sheet', p.sent[p.sent.length - 1].spChart, 'one!');
p.say({ spUndo: 1 });
check('undo in the sheet goes further back, whichever side it was typed in', p.ta.value, 'one');
p.say({ spUndo: 1 });
check('no further than the start', p.ta.value, 'one');
p.say({ spRedo: 1 }); p.key('z', true);
check('redo, from either side', p.ta.value, 'one! two three');
p.say({ spUndo: 1 }); p.type('one? '); p.say({ spRedo: 1 });
check('typing after an undo forgets what was undone', p.ta.value, 'one? ');
p = setup('a'); p.type('ab'); p.ta.value = 'AB'; p.link.note(); p.wait(9); p.type('ABc'); p.key('z');
check('a button that changes the chart is a step of its own', p.ta.value, 'AB');
p = setup('a'); p.type('ab'); p.wait(10); p.say({ spSheetEdit: 'abc', at: [0, 'w', 3, 3] }); p.say({ spUndo: 1 });
check('typing in one side is not run together with the other', p.ta.value, 'ab');
p.link.reset(); p.key('z');
check('another chart starts afresh', p.ta.value, 'ab');
p = setup('a'); p.say({ spSheetEdit: 'ab', at: [0, 'w', 2, 2], from: [0, 'w', 1, 1] }); p.say({ spSheetEdit: 'abc', at: [0, 'w', 3, 3], from: [0, 'w', 2, 2] });
p.say({ spUndo: 1 }); check('undo puts the cursor back where the run of typing began', p.sent.pop().spAt, [0, 'w', 1, 1]);
p.say({ spRedo: 1 }); check('redo puts it where the run ended', p.sent.pop().spAt, [0, 'w', 3, 3]);
p = setup('a'); p.say({ spSheetEdit: 'ab', at: [0, 'w', 2, 2], from: [0, 'w', 1, 1] }); p.say({ spSheetEdit: 'xab', at: [0, 'w', 1, 1], from: [0, 'w', 0, 0] });
p.say({ spUndo: 1 }); check('typing somewhere else is a step of its own', p.ta.value, 'ab');
p = setup('a'); p.say({ spSheetEdit: 'ab', at: [0, 'c', 2, 2], from: [0, 'c', 1, 1] }); p.say({ spSheetEdit: 'ab', at: [0, 'c', 3, 3], from: [0, 'c', 2, 2] }); p.say({ spSheetEdit: 'abc', at: [0, 'c', 4, 4], from: [0, 'c', 3, 3] });
p.say({ spUndo: 1 }); check('a space that did not change the code yet is part of the run', p.ta.value, 'a');
p = setup('a', true); p.say({ spSheetReady: 1 }); p.say({ spSheetEdit: 'b', at: [0, 'w', 1, 1] });
check('a chart that is read only stays so', [p.sent, p.ta.value], [[], 'a']);
p = setup('a'); p.say({ spSheetEdit: 'b' }, {}); p.say({ spSheetEdit: 'b' }, null, 'evil');
check('nothing from any other page is taken', p.ta.value, 'a');
console.log(bad ? bad + ' of ' + n + ' checks failed' : 'Sheet link: all ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
