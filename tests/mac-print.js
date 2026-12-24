/* Checks that Print / Save PDF works in the SongPress Mac app (apps/native). WKWebView on the Mac ignores window.print(),
   so the app's print script replaces it with a request to the app: the page prints itself, and a frame inside a page
   (the work editor's chord sheet) sends a copy of its page. Run: node tests/mac-print.js */
'use strict';
var fs = require('fs'), path = require('path');
var dir = path.join(__dirname, '..', 'apps', 'native', 'Sources');
var bridge = fs.readFileSync(path.join(dir, 'Shared', 'Bridge.swift'), 'utf8');
var app = fs.readFileSync(path.join(dir, 'macOS', 'AppDelegate.swift'), 'utf8');
var printer = fs.readFileSync(path.join(dir, 'macOS', 'Printer.swift'), 'utf8');
var tool = fs.readFileSync(path.join(__dirname, '..', 'assets', 'chordtool.js'), 'utf8');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}

var m = /static let printScript = """\n([\s\S]*?)\n\s*"""/.exec(bridge);
check('the app has a print script', !!m, true);
var script = m ? m[1] : '';

/* a pretend page: window.print, events, the app's message handler */
function page(inFrame, reply) {
  var sent = [], events = [], alerts = [];
  var w = {
    print: function () { sent.push('browser print'); },
    dispatchEvent: function (e) { events.push(e.type); },
    alert: function (t) { alerts.push(t); },
    location: { href: 'https://site.test/?sp_chordpro=1&sheet=1&song=8' },
    document: { documentElement: { outerHTML: '<html><body class="ct-sheetview ct-printing"><div id="ct-sheet">Sheet</div></body></html>' } },
    webkit: { messageHandlers: { songpress: { postMessage: function (msg) { sent.push(msg); return reply; } } } }
  };
  w.window = w;
  w.top = inFrame ? {} : w;
  w.Event = function (t) { this.type = t; };
  new Function('window', 'Event', 'location', 'document', 'alert', script)(w, w.Event, w.location, w.document, w.alert);
  return { w: w, sent: sent, events: events, alerts: alerts };
}

(async function () {
  var p = page(false, Promise.resolve(true));
  p.w.print();
  await new Promise(function (r) { setTimeout(r, 0); });
  check('a page asks the app to print it', p.sent, [{ cmd: 'print', args: {} }]);
  check('beforeprint and afterprint, as in a browser', p.events, ['beforeprint', 'afterprint']);

  var f = page(true, Promise.resolve(true));
  f.w.print();
  await new Promise(function (r) { setTimeout(r, 0); });
  check('a frame sends a copy of its own page, as it stands when printing', f.sent, [{ cmd: 'print', args: { html: '<!doctype html><html><body class="ct-sheetview ct-printing"><div id="ct-sheet">Sheet</div></body></html>', base: 'https://site.test/?sp_chordpro=1&sheet=1&song=8' } }]);

  var e = page(false, Promise.reject('The Print window is already open.'));
  e.w.print();
  await new Promise(function (r) { setTimeout(r, 0); });
  check('a refusal is shown and afterprint still sent', [e.alerts, e.events], [['The Print window is already open.'], ['beforeprint', 'afterprint']]);

  /* the app's side */
  check('the print script runs in every frame', /addUserScript\(WKUserScript\(source: printScript, injectionTime: \.atDocumentStart, forMainFrameOnly: false\)\)/.test(bridge), true);
  check('a frame inside a page may ask to print, and only to print', /guard message\.frameInfo\.isMainFrame \|\| printing, Self\.sameSite\(host, siteHost\(\)\)/.test(bridge) && /== "print"/.test(bridge), true);
  check('the bridge hands printing to the app', /case "print":/.test(bridge) && /bridge\.onPrint = /.test(app), true);
  check('a page prints itself, a frame its copy', /printer\.printPage\(page, in: window/.test(app) && /printer\.printCopy\(html:/.test(app), true);
  check('the copy is printed with its scripts off', /allowsContentJavaScript = false/.test(printer), true);
  check('the Print window is shown', /showsPrintPanel = true/.test(printer) && /runModal\(for: window/.test(printer), true);
  check('pages know this app can print', /print: true,/.test(bridge), true);

  /* the chord tool tells someone on an older app how to print */
  check('older app: the chord tool says to update', /nat && nat\.app === 'mac' && !nat\.print/.test(tool) && /Check for Updates/.test(tool), true);
  check('the printed sheet is transposed as on screen', /buildSheet\(TR\.n \? transText\(ed\.value, TR\.n, TR\.fl\) : ed\.value\)/.test(tool), true);

  console.log(bad ? '\n' + bad + ' of ' + n + ' failed' : 'All ' + n + ' checks passed');
  process.exit(bad ? 1 : 0);
}());
