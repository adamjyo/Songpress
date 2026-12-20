/* Checks for how Radio on the phone takes over a song started from the Works list (assets/radio.js, borrow): a song that is
   not in Radio's lists (not released yet, say) still opens in the full player, with the rest of the Works list after it.
   Run: node tests/radio-borrow.js */
'use strict';
var borrow = require('../assets/radio.js').borrow;
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var BASE = 'https://s.test/works/?sp_radio=1';
var items = [
  { id: 7, url: '/m/demo.mp3', title: 'Demo', artist: 'Adam', art: '/a/7.jpg' },
  { id: 8, url: '/m/demo2.mp3', title: 'Demo two', artist: '', art: '' },
  { id: 3, url: '/m/three.mp3', title: 'Three', artist: 'Band', art: '' }
];

// an unreleased song from the Works list: every song of the list becomes a track, the playing one is current
var T = { 3: { t: 'Three (Radio)', b: 'Band', s: '/m/three.mp3' } };
var b = borrow(items, 0, 'https://s.test/m/demo.mp3', T, BASE);
check('current is the playing song', b && b.id, 7);
check('queue is the Works list in order', b && b.ids, [7, 8, 3]);
check('new tracks carry title, band, art and file', b && b.tracks[7], { t: 'Demo', b: 'Adam', a: '/a/7.jpg', s: '/m/demo.mp3' });
check('a song Radio already has keeps its own details', b && b.tracks[3], undefined);
check('second new track', b && b.tracks[8], { t: 'Demo two', b: '', a: '', s: '/m/demo2.mp3' });

// the list moved on to the second song
b = borrow(items, 1, 'https://s.test/m/demo2.mp3', T, BASE);
check('current follows the list position', b && b.id, 8);

// the position is stale: the playing file decides
b = borrow(items, 0, 'https://s.test/m/demo2.mp3', T, BASE);
check('the playing file wins over a stale position', b && b.id, 8);

// nothing in the list is playing: nothing to take over
check('no match, no takeover', borrow(items, 0, 'https://s.test/m/other.mp3', T, BASE), null);
check('empty list', borrow([], 0, 'https://s.test/m/demo.mp3', T, BASE), null);
check('no list', borrow(null, 0, 'https://s.test/m/demo.mp3', T, BASE), null);

// a row without a work id still plays as itself; rows without a file are skipped
b = borrow([{ id: 0, url: '/m/x.mp3', title: 'X' }, { id: 9, url: '', title: 'No file' }], 0, 'https://s.test/m/x.mp3', {}, BASE);
check('a row with no id gets its own id', b && b.id < 0, true);
check('rows with no file are left out', b && b.ids.length, 1);
check('the id-less row is a track', b && b.tracks[b.id] && b.tracks[b.id].s, '/m/x.mp3');

// the same work id twice in the list (a version shown twice) is queued once
b = borrow([items[0], items[0], items[1]], 1, 'https://s.test/m/demo.mp3', {}, BASE);
check('one queue entry per work', b && b.ids, [7, 8]);

// a file named with spaces or an encoded address matches either way
b = borrow([{ id: 5, url: '/m/My Song.mp3', title: 'S' }], 0, 'https://s.test/m/My%20Song.mp3', {}, BASE);
check('encoded spaces match', b && b.id, 5);

console.log(n + ' checks, ' + bad + ' failed');
process.exit(bad ? 1 : 0);
