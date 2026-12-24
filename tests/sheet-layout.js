// The chord sheet's copyright lines sit at the foot of page one, in the page's own flow (not pinned to the window,
// which WebKit's print placed well above the bottom), and .pro and Copy write one ChordPro tag to a line.
var fs = require('fs'), path = require('path');
var php = fs.readFileSync(path.join(__dirname, '../includes/class-chordtool.php'), 'utf8');
var js = fs.readFileSync(path.join(__dirname, '../assets/chordtool.js'), 'utf8');
var n = 0, bad = 0;
function check(name, ok) { n++; if (!ok) { bad++; console.log('FAIL ' + name); } }
check('nothing pins the copyright lines to the window', !/sh-foot\{[^}]*position:(fixed|absolute)/.test(php));
check('page one is a page tall, less a little so it never spills onto a blank page', /\.sh-pg1\{display:flex;flex-direction:column;min-height:9\.9in/.test(php));
check('the copyright lines go to the foot of page one', /\.sh-pg1>\.sh-foot\{margin-top:auto/.test(php));
check('no space kept under the sheet in print (it would add a page)', !/#ct-sheet\{[^}]*padding(-bottom)?:[^;}]*\.5in/.test(php));
check('a narrow screen does not stretch page one', /body\.ct-narrow #ct-sheet \.sh-pg1\{min-height:0\}/.test(php));
check('the sheet builds page one with the heading, first columns and copyright', /function pageOne\(sh, first\)/.test(js) && /pageOne\(sh, wrap\.firstChild\)/.test(js) && /pageOne\(sh, cols\)/.test(js));
check('a tall copyright block leaves less room on page one', /foot\.offsetHeight \+ 14/.test(js));
check('.pro writes one tag to a line', /download\(titleOf\(\) \+ '\.pro', std\(ed\.value\)\)/.test(js));
check('Copy writes one tag to a line', /clipboard\.writeText\(std\(t\)\)/.test(js));
check('the sheet, preview and .txt read a line of tags', /function std\(text\)/.test(js) && (js.match(/std\(text\)/g) || []).length >= 3);
// std() itself, taken from the file
var src = /var JOINED = [^\n]+\n\s*function std\(text\) \{\n[^\n]+\n\s*\}/.exec(js)[0];
var std = new Function(src + '; return std;')();
check('std splits a line of tags', std('{time: 4/4} | {tempo: 76} | {key: G}') === '{time: 4/4}\n{tempo: 76}\n{key: G}');
check('std leaves lyrics alone', std('[G]la | la\n{c: a | b}') === '[G]la | la\n{c: a | b}');
// the copyright lines (0.72.327): every {copyright} tag prints, or with none the work's own; © added once
var cm = new Function(/function copyMark\(l\) \{[^\n]+\}/.exec(js)[0] + '; return copyMark;')();
check('© is added to a year and owner', cm('2008 Octobear Studios') === '© 2008 Octobear Studios');
check('© is not doubled', cm('© 2008 A') === '© 2008 A' && cm('(c) 2008 A') === '(c) 2008 A' && cm('(C) 2008 A') === '(C) 2008 A' && cm('Copyright 2008 A') === 'Copyright 2008 A');
check('a name that only starts like Copyright still gets ©', cm('Copyrighted Music Co') === '© Copyrighted Music Co');
check('every {copyright} tag is kept, one line each', /else if \(k === 'copyright'\) \{ if \(a && meta\.copy\.indexOf\(a\) < 0\) meta\.copy\.push\(a\); \}/.test(js));
check('the chart\'s copyright lines win, the work\'s fill in, and the Settings text prints only with neither', /var cps = meta\.copy\.length \? meta\.copy : \(C\.copyright \|\| \[\]\);/.test(js) && /if \(!cps\.length && C\.publisher\)/.test(js));
var cc = /meta\.ccli = a\.replace\((\/[^\n]+?\/i), ''\)/.exec(js); var ccre = cc && new Function('return ' + cc[1])();
check('a CCLI number is read from {meta: ccli N} or {ccli: }, without a CCLI Song # of its own', ccre && '7012345'.replace(ccre, '') === '7012345' && 'CCLI Song # 7012345'.replace(ccre, '') === '7012345' && '#7012345'.replace(ccre, '') === '7012345');
check('the CCLI line prints once, under the copyright lines', /var num = \(meta\.ccli \|\| C\.ccli\)/.test(js) && js.indexOf('if (num) foot.push') > js.indexOf('cps.forEach(function (l) { foot.push') && (js.match(/if \(num\) foot\.push/g) || []).length === 1);
console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
