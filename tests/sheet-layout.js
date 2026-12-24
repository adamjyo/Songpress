// The chord sheet's copyright lines are a footer, as in Word: at the bottom of every page, their last line .6in above the
// paper's edge wherever the lyrics stop, with the lyrics kept above them; and .pro and Copy write one ChordPro tag to a line.
var fs = require('fs'), path = require('path');
var php = fs.readFileSync(path.join(__dirname, '../includes/class-chordtool.php'), 'utf8');
var js = fs.readFileSync(path.join(__dirname, '../assets/chordtool.js'), 'utf8');
var n = 0, bad = 0;
function check(name, ok) { n++; if (!ok) { bad++; console.log('FAIL ' + name); } }
check('nothing pins the copyright lines to the window', !/sh-foot\{[^}]*position:fixed/.test(php));
check('each page is 9.9in tall, so its footer ends .6in above the paper and no blank page follows', /\.sh-page\{position:relative;height:9\.9in;box-sizing:border-box\}/.test(php) && /var PAGE = 950\.4;/.test(js));
check('the copyright lines are a footer at the bottom of every page, wherever the lyrics stop', /\.sh-page>\.sh-foot\{position:absolute;left:0;right:0;bottom:0;margin:0\}/.test(php) && /foot\.cloneNode\(true\)/.test(js));
check('the lyrics stop above the footer: it keeps its own room, however many lines it has', /fr = foot && foot\.textContent\.trim\(\) \? foot\.offsetHeight \+ 14 : 0, room = PAGE - fr/.test(js) && /avail1 = room - /.test(js) && /availN = room;/.test(js));
check('a column the chart breaks still never runs into the footer', /if \(used \+ hs\[i\] > cap && pg\[c\]\.length\)/.test(js) && !/pick = -2/.test(js));
check('a section taller than a page grows its page and keeps the footer under it', /sh-tall/.test(js) && /\.sh-page\.sh-tall\{height:auto;min-height:9\.9in\}/.test(php) && /p\.style\.paddingBottom = fr \+ 'px'/.test(js));
check('in print each page after the first starts a new sheet of paper', /@media print\{#ct-sheet \.sh-page\+\.sh-page\{margin-top:0;break-before:page;page-break-before:always\}/.test(php));
check('on screen the pages sit on letter sheets, .6in under the footer', /padding:48px 58px 57\.6px;/.test(php) && /\.sh-page\+\.sh-page\{margin-top:1\.1in\}/.test(php));
check('no space kept under the sheet in print (it would add a page)', !/#ct-sheet\{[^}]*padding(-bottom)?:[^;}]*\.5in/.test(php));
check('a narrow screen does not stretch the pages', /body\.ct-narrow #ct-sheet \.sh-page\{height:auto;min-height:0/.test(php) && /body\.ct-narrow #ct-sheet \.sh-page>\.sh-foot\{position:static\}/.test(php));
check('the sheet builds its pages with the heading on page one', /function makePages\(sh, groups, tall, fr\)/.test(js) && /makePages\(sh, \[cols\], \[\]\)/.test(js) && /if \(!i && head\) p\.appendChild\(head\)/.test(js));
check('the old page-one-only layout is gone', !/sh-pg1|pageOne|sh-next/.test(js + php));
check('.pro writes one tag to a line', /download\(titleOf\(\) \+ '\.pro', std\(ed\.value\)\)/.test(js));
check('Copy writes one tag to a line', /clipboard\.writeText\(std\(t\)\)/.test(js));
check('the sheet, preview and .txt read a line of tags', (js.match(/T\.read\(text\)/g) || []).length >= 3); /* tests/chordpro-tags.js has the reader itself */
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
