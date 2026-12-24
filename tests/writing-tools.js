// node tests/writing-tools.js : syllables and the line diff behind Earlier versions
const W = require('../assets/writing-tools.js');
let n = 0, fail = 0;
function check(name, got, want) { n++; const g = JSON.stringify(got), w = JSON.stringify(want); if (g !== w) { fail++; console.log('FAIL ' + name + '\n  got:  ' + g + '\n  want: ' + w); } }
check('one syllable', W.syllables('walked'), 1);
check('two syllables', W.syllables('river'), 2);
check('silent e', W.syllables('stone'), 1);
check('three syllables', W.syllables('beautiful'), 3);
check('one syllable, many vowels', W.syllables('through'), 1);
check('ends in y', W.syllables('easy'), 2);
check('chords are not sung', W.lineSyllables('[G]Walked along the [C]river'), 6);
check('a chord line counts nothing', W.lineSyllables('G   C   D/F#  Em'), 0);
check('markup is not sung', W.lineSyllables('Walked <span color="red">along</span> the <b>[C]riv</b>er'), 6);
check('section tags are not sung', W.lineSyllables('{chorus} oh my'), 2);
check('same text, no changes', W.diff('a\nb', 'a\nb').map(d => d[0]).join(''), '==');
check('a changed line', W.diff('a\nb\nc', 'a\nx\nc'), [['=', 'a'], ['-', 'b'], ['+', 'x'], ['=', 'c']]);
check('a line added at the end', W.diff('a', 'a\nb'), [['=', 'a'], ['+', 'b']]);
console.log(fail ? fail + ' of ' + n + ' checks failed' : 'All ' + n + ' checks passed');
process.exit(fail ? 1 : 0);
