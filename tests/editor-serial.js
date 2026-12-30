/* Checks the serial number box in Basics (assets/editor-serial.js): you type straight into it, it saves on its own when
   you leave the box or press Enter (never through the autosave), Escape or an empty box puts the old number back, a
   refused number shows its message and the old number comes back, and the page loads again only after a real change,
   once the autosave has nothing left to save. Also checks the box the editor prints has no form name, so the autosave
   never sends it. Run: node tests/editor-serial.js */
'use strict';
var cp = require('child_process'), path = require('path');
var X = require('../assets/editor-serial.js');
var n = 0, bad = 0, waiting = [];
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}

function box(value) {
  var e = { value: value, attrs: { 'data-was': value }, listeners: {},
    getAttribute: function (k) { return k in e.attrs ? e.attrs[k] : null; },
    setAttribute: function (k, v) { e.attrs[k] = String(v); },
    addEventListener: function (t, fn) { (e.listeners[t] = e.listeners[t] || []).push(fn); },
    fire: function (t, ev) { ev = ev || {}; ev.prevented = false; ev.preventDefault = function () { ev.prevented = true; }; (e.listeners[t] || []).forEach(function (fn) { fn(ev); }); return ev; } };
  return e;
}
/* A pretend server: `answer` decides what each serial gets back. Records what was sent and what the page did. */
function env(answer, opts) {
  opts = opts || {};
  var log = { sent: [], said: [], reloads: 0, kicks: 0, pendingLeft: opts.pending || 0 };
  log.env = {
    text: { saving: 'Saving', saved: 'Saved', failed: 'Not saved.', offline: 'Offline' },
    say: function (t, b) { log.said.push([t, b]); },
    pending: function () { return log.pendingLeft > 0; },
    kick: function () { log.kicks++; },
    later: function (fn) { log.pendingLeft--; waiting.push(fn); },
    send: function (s) { log.sent.push(s); return answer(s); },
    reload: function () { log.reloads++; }
  };
  return log;
}
function flush(done) { // run queued timers and let promises settle
  var step = function () { if (waiting.length) { waiting.shift()(); setImmediate(step); } else setImmediate(function () { setImmediate(done); }); };
  step();
}
var ok = function (s) { return Promise.resolve({ success: true, data: { serial: s.length < 4 ? ('0000' + s).slice(-4) : s } }); };
var taken = function (s) { return Promise.resolve({ success: false, data: { msg: s + ' is already taken.', serial: '0012-03' } }); };
var down = function () { return Promise.reject(new Error('net')); };

check('plan: nothing changed', X.plan('0012', ' 0012 '), 'same');
check('plan: box emptied', X.plan('0012', '  '), 'empty');
check('plan: new number', X.plan('0012', '0300'), 'save');

var tests = [];
tests.push(function (next) { // typing alone saves nothing; leaving the box saves it once and loads the page again
  var b = box('0012-03'), L = env(ok);
  X.bind(b, L.env);
  b.value = '03'; b.fire('input'); b.value = '0300'; b.fire('input');
  check('typing does not save', L.sent, []);
  b.fire('change'); b.fire('blur');
  flush(function () {
    check('leaving saves once', L.sent, ['0300']);
    check('leaving: page loads again', L.reloads, 1);
    check('leaving: box shows the new number', b.value, '0300');
    check('leaving: says it is saving, then saved', L.said.map(function (x) { return x[0]; }), ['Saving', 'Saved']);
    next();
  });
});
tests.push(function (next) { // Enter saves and does not submit the form
  var b = box('0012-03'), L = env(ok);
  X.bind(b, L.env);
  b.value = '0012-04';
  var ev = b.fire('keydown', { key: 'Enter' });
  check('Enter: form not submitted', ev.prevented, true);
  flush(function () { check('Enter saves', L.sent, ['0012-04']); check('Enter: page loads again', L.reloads, 1); next(); });
});
tests.push(function (next) { // Escape and an empty box put the old number back, nothing sent
  var b = box('0012-03'), L = env(ok);
  X.bind(b, L.env);
  b.value = '9999'; b.fire('keydown', { key: 'Escape' });
  check('Escape: old number back', b.value, '0012-03');
  b.fire('blur');
  b.value = '   '; b.fire('change');
  check('empty: old number back', b.value, '0012-03');
  b.value = '0012-03'; b.fire('change');
  flush(function () { check('Escape / empty / same: nothing sent', L.sent, []); check('Escape / empty / same: no reload', L.reloads, 0); next(); });
});
tests.push(function (next) { // a taken number: message beside the box, old number back, no reload
  var b = box('0012-03'), L = env(taken);
  X.bind(b, L.env);
  b.value = '0001-01'; b.fire('change');
  flush(function () {
    check('taken: old number back', b.value, '0012-03');
    check('taken: says why, as a problem', L.said[L.said.length - 1], ['0001-01 is already taken.', true]);
    check('taken: no reload', L.reloads, 0);
    next();
  });
});
tests.push(function (next) { // no connection: old number back with a message
  var b = box('0012-03'), L = env(down);
  X.bind(b, L.env);
  b.value = '0400'; b.fire('change');
  flush(function () { check('offline: old number back', b.value, '0012-03'); check('offline: message', L.said[L.said.length - 1], ['Offline', true]); next(); });
});
tests.push(function (next) { // "12" for 0012 is the same number: no reload
  var b = box('0012'), L = env(ok);
  X.bind(b, L.env);
  b.value = '12'; b.fire('change');
  flush(function () { check('same number typed short: shown in full', b.value, '0012'); check('same number typed short: no reload', L.reloads, 0); next(); });
});
tests.push(function (next) { // the rest of the work saves first: the serial waits for the autosave
  var b = box('0012'), L = env(ok, { pending: 3 });
  X.bind(b, L.env);
  b.value = '0500'; b.fire('change');
  check('waits: nothing sent while the autosave works', L.sent, []);
  check('waits: asks the autosave to save now', L.kicks, 1);
  flush(function () { check('waits: then saves', L.sent, ['0500']); check('waits: then reloads', L.reloads, 1); next(); });
});
tests.push(function (next) { // binding twice does nothing more
  var b = box('0012'), L = env(ok);
  X.bind(b, L.env); check('second bind ignored', X.bind(b, L.env), null);
  b.value = '0600'; b.fire('change');
  flush(function () { check('second bind: one save', L.sent, ['0600']); next(); });
});
tests.push(function (next) { // the box the editor prints: typeable, no form name (so the autosave never sends it), script attached
  var php = [
    "define( 'ABSPATH', '/' ); define( 'SONGPRESS_DIR', " + JSON.stringify(path.dirname(__dirname) + '/') + " );",
    "function wp_json_encode( $v ) { return json_encode( $v ); } function __( $s ) { return $s; } function esc_html__( $s ) { return $s; } function esc_html( $s ) { return $s; }",
    "function esc_attr( $s ) { return htmlspecialchars( $s, ENT_QUOTES ); } function admin_url( $p ) { return '/wp-admin/' . $p; } function wp_create_nonce( $a ) { return 'nonce'; }",
    "require SONGPRESS_DIR . 'includes/class-editor.php';",
    "$b = new ReflectionMethod( 'Songpress_Editor', 'serial_box' ); $b->setAccessible( true );",
    "$s = new ReflectionMethod( 'Songpress_Editor', 'serial_script' ); $s->setAccessible( true );",
    "echo json_encode( array( 'box' => $b->invoke( null, (object) array( 'id' => 7, 'serial' => '0012-03' ) ), 'script' => $s->invoke( null ) ) );"
  ].join("\n");
  var out = JSON.parse(cp.execFileSync('php', ['-r', php]).toString());
  var input = /<input[^>]*id="spe-serial"[^>]*>/.exec(out.box);
  check('box: printed', !!input, true);
  check('box: not read-only', /readonly/.test(input ? input[0] : 'readonly'), false);
  check('box: no form name', /\sname=/.test(input ? input[0] : ' name='), false);
  check('box: shows the serial', /value="0012-03"/.test(input ? input[0] : ''), true);
  check('box: no Change button', /<button/.test(out.box), false);
  check('script: attached', out.script.indexOf('songpress_set_serial_ajax') > -1, true);
  next();
});

(function run(i) {
  if (i >= tests.length) { console.log((n - bad) + '/' + n + ' passed'); process.exit(bad ? 1 : 0); }
  tests[i](function () { run(i + 1); });
})(0);
