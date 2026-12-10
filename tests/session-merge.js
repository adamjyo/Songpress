// node tests/session-merge.js : checks how a session merges lyrics that two people changed at once
const M = require('../assets/session-merge.js');
let n = 0, fail = 0;
function check(name, got, want) { n++; const g = JSON.stringify(got), w = JSON.stringify(want); if (g !== w) { fail++; console.log('FAIL ' + name + '\n  got:  ' + g + '\n  want: ' + w); } }

const base = 'Verse 1\nI walked along the river\nThe water running cold\n\nChorus\nOh carry me home';

check('nobody changed it', M.merge3(base, base, base), base);
check('only I changed it', M.merge3(base, base + '\nnew line', base), base + '\nnew line');
check('only they changed it', M.merge3(base, base, 'Intro\n' + base), 'Intro\n' + base);
check('we both made the same change', M.merge3(base, base.replace('cold', 'slow'), base.replace('cold', 'slow')), base.replace('cold', 'slow'));

check('different lines changed', M.merge3(base,
  base.replace('river', 'riverside'),
  base.replace('carry me home', 'carry me back home')),
  base.replace('river', 'riverside').replace('carry me home', 'carry me back home'));

check('lines added in different places', M.merge3(base,
  'Intro\n' + base,
  base + '\nOh carry me home'),
  'Intro\n' + base + '\nOh carry me home');

check('same line, different words', M.merge3('I walked along the river', 'I ran along the river', 'I walked along the wide river'),
  'I ran along the wide river');

check('same line, same words clash: both kept', M.merge3('The water running cold', 'The water running slow', 'The water running fast'),
  'The water running fast\nThe water running slow');

check('I deleted a line, they edited another', M.merge3(base,
  base.replace('The water running cold\n', ''),
  base.replace('Chorus', 'Chorus (x2)')),
  base.replace('The water running cold\n', '').replace('Chorus', 'Chorus (x2)'));

check('both added a line at the end', M.merge3('a\nb', 'a\nb\nmine', 'a\nb\ntheirs'), 'a\nb\ntheirs\nmine');
check('both typed at the end of a line', M.merge3('a river', 'a river at dawn', 'a river tonight'), 'a river tonight at dawn');
check('empty start, they typed', M.merge3('', '', 'hello'), 'hello');
check('empty start, both typed', M.merge3('', 'mine', 'theirs'), 'theirsmine');

check('caret before the change stays', M.caret('abc def', 'abc XX def', 2), 2);
check('caret after the change moves with it', M.caret('abc def', 'XX abc def', 5), 8);
check('caret at the end follows', M.caret('one\ntwo', 'zero\none\ntwo', 7), 12);

check('changed line for the chat', M.changed(base, base.replace('cold', 'slow')), [{ from: 'The water running cold', to: 'The water running slow' }]);
check('two changes far apart are told apart', M.changed(base, base.replace('cold', 'slow').replace('home', 'home tonight')), [{ from: 'The water running cold', to: 'The water running slow' }, { from: 'Oh carry me home', to: 'Oh carry me home tonight' }]);
check('added line for the chat', M.changed('a\nb', 'a\nnew\nb'), [{ from: '', to: 'new' }]);
check('nothing changed', M.changed('a', 'a'), []);

check('neighbouring lines edited by each of us', M.merge3('a\nriver\ncold\nz', 'a\nriver at dawn\ncold!\nz', 'a\nriver\nicy cold\nz'), 'a\nriver at dawn\nicy cold!\nz');

// two people typing at once through the server's revision check, in random order: both end with the same text and nothing is lost
(function () {
  let seed = 3; const rnd = (n) => (seed = (seed * 16807) % 2147483647) % n;
  for (let round = 0; round < 200; round++) {
    const start = 'Verse 1\nI walked along the river\nThe water running cold\n\nChorus\nOh carry me home';
    const srv = { text: start, rev: 0 };
    const mk = (tag, line) => ({ tag, line, base: start, rev: 0, local: start, typed: '' });
    const cs = [mk('A', 1), mk('B', 1 + rnd(5))];
    const type = (c) => { const L = c.local.split('\n'); const ch = 'abcdefghij'[rnd(10)]; L[c.line] += ch; c.typed += ch; c.local = L.join('\n'); };
    const pull = (c) => { if (srv.rev <= c.rev) return; const merged = c.local === c.base ? srv.text : M.merge3(c.base, c.local, srv.text); c.base = srv.text; c.rev = srv.rev; c.local = merged; };
    const push = (c) => { if (c.local === c.base) return; if (c.rev === srv.rev) { srv.text = c.local; srv.rev++; c.base = c.local; c.rev = srv.rev; } else pull(c); };
    for (let step = 0; step < 60; step++) { const c = cs[rnd(2)]; const k = rnd(3); if (k === 0) type(c); else if (k === 1) push(c); else pull(c); }
    for (let i = 0; i < 6; i++) cs.forEach((c) => { pull(c); push(c); });
    const fin = cs[0].local;
    const ok = fin === cs[1].local && srv.text === fin && fin.split('\n').length === 6 && cs.every((c) => { let i = 0; for (const ch of fin) if (ch === c.typed[i]) i++; return i === c.typed.length; }); // each person's typing is all there, in order
    if (!ok) { check('random typing round ' + round, [cs[0].local, cs[1].local, cs[0].typed, cs[1].typed], 'same, with both'); return; }
  }
  check('random typing by two people always ends the same, with both kept', true, true);
})();

check('runs: typing in the middle is mine', M.edit([[5, 'bob']], 'hello', 'helXlo', 'adam'), [[3, 'bob'], [1, 'adam'], [2, 'bob']]);
check('runs: deleting keeps the rest', M.edit([[2, 'bob'], [3, 'adam']], 'hello', 'heo', 'adam'), [[2, 'bob'], [1, 'adam']]);
check('runs: replacing a word', M.edit([[11, 'bob']], 'hello world', 'hello there', 'adam'), [[6, 'bob'], [5, 'adam']]);
check('runs: short runs are padded', M.expand([[2, 'a']], 4), ['a', 'a', '', '']);
check('runs: from empty', M.edit([], '', 'hi', 'adam'), [[2, 'adam']]);
check('runs: edits in two places leave the words between alone', M.edit([[5, 'bob'], [6, 'bob']], 'one\ntwo\nsix', 'one!\ntwo\nsix!', 'adam'), [[3, 'bob'], [1, 'adam'], [8, 'bob'], [1, 'adam']]);
check('runs: a new line in the middle', M.edit([[7, 'bob']], 'one\ntwo', 'one\nmid\ntwo', 'adam'), [[4, 'bob'], [4, 'adam'], [3, 'bob']]);
check('runs: always as long as the text', (function () { const t = 'a\nbb\n\nccc\n'; const r = M.edit([[3, 'x']], 'a\nb', t, 'y'); return r.reduce((n, x) => n + x[0], 0) === t.length; })(), true);
check('color is steady and from the palette', [M.color('adampage') === M.color('adampage'), /^#[0-9a-f]{6}$/.test(M.color('bob')), M.color('')], [true, true, '']);
check('person key like SongPress', M.key('Adam Page-Jr.'), 'adampagejr');

console.log(fail ? fail + ' of ' + n + ' checks failed' : 'All ' + n + ' checks passed');
process.exit(fail ? 1 : 0);
