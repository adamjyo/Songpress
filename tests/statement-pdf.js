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
check('package files that list no songs', ['Earnings Summary P0.25Q4.pdf', 'Account Activity P0.pdf', 'Manifest.txt', 'Owner Statement P0.25Q4.pdf', 'mlc.txt', 'Payout Package 1 for P0.1023_Manifest.txt'].map(S.notNeeded), [true, true, true, false, false, true]);
check('Account Activity: only regions, days and amounts leave the page', S.activity(['Account Activity   02-Dec-2023 - 01-Jun-2024', 'Example Songs LLC, 17205 A Street', 'Report Period 1023: 01-Oct-2023 to 31-Mar-2024', 'CCLI Region: UK and Ireland', 'Currency: GBP', 'Payment Delivery: Example Bank 99887766', 'Date   Memo   Amount   Balance', '01-Jun-2024   SongSelect Income 1023 UK-IE   2.56   3.43', '01-Jun-2024   Payment to 99887766   (3.43)   0.00'].join('\n')).split('\n'), ['Account Activity   02-Dec-2023 - 01-Jun-2024', 'Report Period 1023: 01-Oct-2023 to 31-Mar-2024', 'CCLI Region: UK and Ireland', 'Currency: GBP', '01-Jun-2024   SongSelect Income 1023 UK-IE   2.56   3.43', '01-Jun-2024   Payment   (3.43)   0.00']);
if (bad) { process.exit(1); }
console.log('statement-pdf: all checks passed');
