/* The words of a statement PDF, put back into lines from the places pdf.js gives. Made-up text. */
const S = require('../assets/statement-pdf.js');
let bad = 0;
function check(name, got, want) { if (JSON.stringify(got) !== JSON.stringify(want)) { bad++; console.log('FAIL ' + name + '\n  got:  ' + JSON.stringify(got) + '\n  want: ' + JSON.stringify(want)); } }
const t = (x, y, w, s) => ({ str: s, width: w, transform: [1, 0, 0, 1, x, y] });
check('one song: number, title and columns on a line, writers under it', S.lines([
	t(63, 491, 40, 'Calloway, June'), t(20, 500, 37, '7000002'), t(57, 500, 3, ' '), t(63, 500, 30, 'Quiet'), t(96, 500, 32, 'Harbor'),
	t(300, 500, 5, '8'), t(340, 501.5, 20, '1.72'), t(400, 500, 30, '100.0 %'), t(460, 500, 20, '1.72'), t(0, 500, 0, '')
]), ['7000002   Quiet Harbor   8   1.72   100.0 %   1.72', 'Calloway, June']);
check('pieces of one word are not taken apart', S.lines([t(10, 10, 20, 'Trans'), t(30.2, 10, 20, 'lation')]), ['Translation']);
check('package files that list no songs', ['Earnings Summary P0.25Q4.pdf', 'Account Activity P0.pdf', 'Manifest.txt', 'Owner Statement P0.25Q4.pdf', 'mlc.txt'].map(S.notNeeded), [true, true, true, false, false]);
if (bad) { process.exit(1); }
console.log('statement-pdf: all checks passed');
