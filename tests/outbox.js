/* Checks for the offline outbox (assets/outbox.js): order, stopping when there is no connection, resolvers that
   drop, keep or resend, fresh tokens, scopes. Run: node tests/outbox.js */
'use strict';
var Outbox = require('../assets/outbox.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
function mem() {
  var items = [], next = 1;
  return {
    all: function () { return Promise.resolve(items.slice().sort(function (a, b) { return a.id - b.id; })); },
    put: function (it) { if (!it.id) it.id = next++; items = items.filter(function (x) { return x.id !== it.id; }).concat([it]); return Promise.resolve(it); },
    del: function (id) { items = items.filter(function (x) { return x.id !== id; }); return Promise.resolve(); }
  };
}
// a fake site: answers by the change's fields
function site(rules, log) {
  return function (it, fresh) {
    var f = Object.assign({}, it.fields, fresh);
    log.push(f.op + (f.n ? '@' + f.n : '') + (f.rev != null ? '#' + f.rev : ''));
    return Promise.resolve(rules(f));
  };
}

var tests = [];
function t(fn) { tests.push(fn); }

t(function () {
  var log = [], ob = new Outbox(mem(), site(function () { return { j: { ok: true } }; }, log));
  return ob.add('s:1', 'chat', '/x', { op: 'chat', n: 'old' }).then(function () { return ob.add('s:1', 'take', '/x', { op: 'take', n: 'old' }); })
    .then(function () { return ob.flush('s:1', { n: 'new' }); }).then(function (r) {
      check('sends in order, with the fresh token', log, ['chat@new', 'take@new']);
      check('all sent', r, { sent: 2, left: 0, stopped: false });
      return ob.list();
    }).then(function (l) { check('outbox empty', l.length, 0); });
});

t(function () {
  var log = [], up = false, ob = new Outbox(mem(), site(function () { return up ? { j: { ok: true } } : { j: null, net: true }; }, log));
  return ob.add('s:1', 'a', '/x', { op: 'a' }).then(function () { return ob.add('s:1', 'b', '/x', { op: 'b' }); })
    .then(function () { return ob.flush('s:1'); }).then(function (r) {
      check('no connection: stops at the first, keeps both', r, { sent: 0, left: 2, stopped: true });
      check('only the first was tried', log, ['a']);
      up = true;
      return ob.flush('s:1');
    }).then(function (r) { check('back online: both go', r, { sent: 2, left: 0, stopped: false }); });
});

t(function () {
  var log = [], ob = new Outbox(mem(), site(function () { return { j: { ok: true } }; }, log));
  return ob.add('s:1', 'a', '/x', { op: 'a' }).then(function () { return ob.add('s:2', 'b', '/x', { op: 'b' }); })
    .then(function () { return ob.flush('s:2'); }).then(function () {
      check('only its own scope', log, ['b']);
      return ob.list('s:1');
    }).then(function (l) { check('the other scope waits', l.length, 1); });
});

t(function () {
  // lyrics: refused as a conflict; the resolver merges and sends again with the newer change number
  var log = [], ob = new Outbox(mem(), site(function (f) { return f.rev === 5 ? { j: { ok: true, rev: 6 } } : { j: { ok: false, conflict: true, rev: 5, lyrics: 'theirs' } }; }, log));
  ob.resolve('s:1', function (it, j) { return j.conflict ? Object.assign({}, it.fields, { rev: j.rev, text: 'merged' }) : 'keep'; });
  var seen = [];
  ob.onDone(function (it, j) { seen.push([it.fields.text, j.rev]); });
  return ob.add('s:1', 'lyrics', '/x', { op: 'lyrics', rev: 3, text: 'mine' }).then(function () { return ob.flush('s:1'); }).then(function (r) {
    check('conflict then merged send', log, ['lyrics#3', 'lyrics#5']);
    check('merged text went', seen, [['merged', 6]]);
    check('counted as sent', r.sent, 1);
  });
});

t(function () {
  // a resolver that resends forever is cut off after one resend: the change is kept, the rest still go
  var log = [], ob = new Outbox(mem(), site(function (f) { return f.op === 'x' ? { j: { ok: false, conflict: true } } : { j: { ok: true } }; }, log));
  ob.resolve('s:1', function (it) { return Object.assign({}, it.fields); });
  return ob.add('s:1', 'x', '/x', { op: 'x' }).then(function () { return ob.add('s:1', 'y', '/x', { op: 'y' }); })
    .then(function () { return ob.flush('s:1'); }).then(function (r) {
      check('one resend only, then the next change', log, ['x', 'x', 'y']);
      check('one sent, nothing stopped', [r.sent, r.stopped], [1, false]);
      return ob.list('s:1');
    }).then(function (l) { check('the refused one is kept, marked', [l.length, l[0].refused], [1, true]); });
});

t(function () {
  var ob = new Outbox(mem(), site(function () { return { j: { ok: false, error: 'gone' } }; }, []));
  ob.resolve('s:1', function () { return 'drop'; });
  return ob.add('s:1', 'take_del', '/x', { op: 'take_del' }).then(function () { return ob.flush('s:1'); }).then(function () { return ob.list(); })
    .then(function (l) { check('a dropped change leaves', l.length, 0); });
});

t(function () {
  // two flushes at once do not send anything twice
  var log = [], ob = new Outbox(mem(), site(function () { return { j: { ok: true } }; }, log));
  return ob.add('s:1', 'a', '/x', { op: 'a' }).then(function () { return Promise.all([ob.flush('s:1'), ob.flush('s:1')]); })
    .then(function () { check('sent once', log, ['a']); });
});

tests.reduce(function (p, fn) { return p.then(fn); }, Promise.resolve()).then(function () {
  if (bad) { console.log(bad + ' of ' + n + ' checks failed'); process.exit(1); }
  console.log('All ' + n + ' checks passed');
}, function (e) { console.log('ERROR ' + (e && e.stack)); process.exit(1); });
