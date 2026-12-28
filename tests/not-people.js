/* Checks that Suno, a tool, is told from real names in the browser just as it is in PHP (assets/not-people.js and Songpress_NotPeople).
   Run: node tests/not-people.js */
'use strict';
var cp = require('child_process'), path = require('path');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
var yes = ['Suno', ' suno ', 'SUNO AI', 'Suno.ai', 'suno.com', 'https://suno.com/', 'Suno, Inc.', 'Suno v4.5', 'Suno®', '“Suno”', 'Made with Suno', 'AI (Suno)', 'Suno Studio'];
var no = ['', 'Sunoo', 'Kim Suno', 'Suno Music', 'Suno Singer', 'The Suno', 'Suno & the Band', 'Jo Lane & Suno', 'Asuno Kei', 'Sunol', 'Suno B'];
var php = JSON.parse(cp.execFileSync('php', ['-r', 'define("ABSPATH","/"); require $argv[1]; $l = json_decode($argv[2]); echo json_encode(array(Songpress_NotPeople::PATTERN, array_map(array("Songpress_NotPeople", "is"), $l)));', path.join(__dirname, '../includes/class-not-people.php'), JSON.stringify(yes.concat(no))]).toString());
var np = require('../assets/not-people.js').make({ pattern: php[0], note: 'x' });
yes.forEach(function (x) { check('"' + x + '" is the tool', np.is(x), true); });
no.forEach(function (x) { check('"' + x + '" is a name', np.is(x), false); });
check('nothing at all is not it', [np.is(null), np.is(undefined)], [false, false]);
check('PHP says the same of every one', php[1], yes.concat(no).map(np.is));

console.log(bad ? bad + ' of ' + n + ' FAILED' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
