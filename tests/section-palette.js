/* Checks for the section palette (assets/section-palette.js): the ChordPro each chip puts in, and where it lands.
   Run: node tests/section-palette.js */
'use strict';
var S = require('../assets/section-palette.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var it = S.item;

check('the chips, in order', S.ITEMS.map(function (x) { return x.label; }), ['Verse 1', 'Verse 2', 'Chorus', 'Bridge', 'Verse 3', 'Refrain', 'New column', 'New page']);
check('verse 1 tags', S.block(it('verse1')), '{start_of_verse: Verse 1}\n\n{end_of_verse}\n');
check('verse 2 tags', S.block(it('verse2')), '{start_of_verse: Verse 2}\n\n{end_of_verse}\n');
check('verse 3 tags', S.block(it('verse3')), '{start_of_verse: Verse 3}\n\n{end_of_verse}\n');
check('chorus tags', S.block(it('chorus')), '{start_of_chorus: Chorus}\n\n{end_of_chorus}\n');
check('bridge tags', S.block(it('bridge')), '{start_of_bridge: Bridge}\n\n{end_of_bridge}\n');
check('refrain is a labelled verse', S.block(it('refrain')), '{start_of_verse: Refrain}\n\n{end_of_verse}\n');
check('new column', S.block(it('column')), '{column_break}\n');
check('new page', S.block(it('page')), '{new_page}\n');
check('every start tag has a matching end', S.ITEMS.filter(function (x) { return x.end; }).every(function (x) { return x.end === x.start.replace('start_of_', 'end_of_').replace(/:.*\}/, '}'); }), true);

check('snap at a line start stays', S.snap('ab\ncd', 3), 3);
check('snap near the start of a line goes above it', S.snap('abcdef\nxy', 1), 0);
check('snap near the end of a line goes below it', S.snap('abcdef\nxy', 5), 7);
check('snap at the end of the last line', S.snap('abc', 2), 3);
check('snap past the end', S.snap('abc', 99), 3);

var r = S.place('', it('verse1'), 0);
check('into an empty box', r.text, '{start_of_verse: Verse 1}\n\n{end_of_verse}\n');
check('cursor on the empty line inside', r.caret, '{start_of_verse: Verse 1}\n'.length);

var song = '{title: Harbor}\n\nWalking down\nto the water\n';
r = S.place(song, it('chorus'), song.length);
check('at the end, after an empty line already there', r.text, '{title: Harbor}\n\nWalking down\nto the water\n\n{start_of_chorus: Chorus}\n\n{end_of_chorus}\n');
r = S.place('{title: Harbor}\nWalking', it('bridge'), 23);
check('at the end of a last line with no newline', r.text, '{title: Harbor}\nWalking\n\n{start_of_bridge: Bridge}\n\n{end_of_bridge}\n');
r = S.place(song, it('verse2'), song.indexOf('Walking') + 2);
check('in the middle of a line, it goes above, with gaps', r.text, '{title: Harbor}\n\n{start_of_verse: Verse 2}\n\n{end_of_verse}\n\nWalking down\nto the water\n');

var sel = song.indexOf('Walking') + 3, selEnd = song.indexOf('water') + 2;
r = S.place(song, it('verse1'), sel, selEnd);
check('selected lines are wrapped whole', r.text, '{title: Harbor}\n\n{start_of_verse: Verse 1}\nWalking down\nto the water\n{end_of_verse}\n');
check('cursor after a wrapped section', r.caret, r.text.length);
r = S.place('a\nb\nc', it('chorus'), 2, 4);
check('a selection ending at a line start takes only the lines before it', r.text, 'a\n\n{start_of_chorus: Chorus}\nb\n{end_of_chorus}\n\nc');
r = S.place('a\nb', it('column'), 2, 3);
check('a break does not wrap; it goes above the line', r.text, 'a\n{column_break}\nb');
r = S.place('a\n\nb', it('page'), 2);
check('a break on an empty line', r.text, 'a\n{new_page}\n\nb');

check('drop point: inserted in the middle', S.dropPoint('ab\ncd', 'ab\nXXcd'), 3);
check('drop point: at the end', S.dropPoint('ab', 'abXX'), 2);
check('drop point: nothing changed', S.dropPoint('ab', 'ab'), 2);

console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
