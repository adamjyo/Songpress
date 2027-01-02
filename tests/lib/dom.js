/* A small stand-in for a browser page, enough to run the works editor's own scripts in Node: reads HTML, answers querySelector and closest
   for simple selectors, and passes events up the tree. Set SP_JSDOM to the folder of an installed jsdom to run the same tests on that. */
'use strict';
var VOID = /^(input|img|br|hr|link|meta|path|circle|rect)$/i, ENT = { amp: '&', lt: '<', gt: '>', quot: '"', times: '\u00d7', nbsp: '\u00a0' };
function decode(s) { return s.replace(/&(?:#(x?)([0-9a-f]+)|(\w+));/gi, function (m, x, n, w) { return n ? String.fromCodePoint(parseInt(n, x ? 16 : 10)) : (w in ENT ? ENT[w] : m); }); }

function Text(t) { this.data = t; this.kids = []; }
function Ev(type, o) { this.type = type; Object.assign(this, { bubbles: false, key: '' }, o); this.defaultPrevented = false; }
Ev.prototype.preventDefault = function () { this.defaultPrevented = true; };
Ev.prototype.stopPropagation = function () { this.stopped = true; };

function El(tag, doc) { this.tagName = tag.toUpperCase(); this.ownerDocument = doc; this.attrs = {}; this.kids = []; this.parentNode = null; this.on = {}; this.style = {}; }
function flag(name) { return { get: function () { return name in this.attrs; }, set: function (v) { if (v) this.attrs[name] = ''; else delete this.attrs[name]; } }; }
function str(name, attr) { return { get: function () { return this.attrs[attr] || ''; }, set: function (v) { this.attrs[attr] = String(v); } }; }
El.prototype = {
  getAttribute: function (a) { return a in this.attrs ? this.attrs[a] : null; },
  setAttribute: function (a, v) { this.attrs[a] = String(v); },
  removeAttribute: function (a) { delete this.attrs[a]; },
  hasAttribute: function (a) { return a in this.attrs; },
  insertBefore: function (n, ref) { if (n.parentNode) n.parentNode.removeChild(n); n.parentNode = this; var i = ref ? this.kids.indexOf(ref) : -1; if (i < 0) this.kids.push(n); else this.kids.splice(i, 0, n); return n; },
  appendChild: function (n) { return this.insertBefore(n, null); },
  removeChild: function (n) { this.kids.splice(this.kids.indexOf(n), 1); n.parentNode = null; return n; },
  contains: function (n) { while (n) { if (n === this) return true; n = n.parentNode; } return false; },
  matches: function (q) { var e = this; return q.split(',').some(function (one) { return fits(e, one.trim()); }); },
  closest: function (q) { var e = this; while (e && e.attrs) { if (e.matches(q)) return e; e = e.parentNode; } return null; },
  querySelectorAll: function (q) { var out = []; (function walk(e) { e.kids.forEach(function (k) { if (!k.attrs) return; if (k.matches(q)) out.push(k); if (k.tagName !== 'TEMPLATE') walk(k); }); })(this); return out; },
  querySelector: function (q) { return this.querySelectorAll(q)[0] || null; },
  addEventListener: function (t, f) { (this.on[t] = this.on[t] || []).push(f); },
  dispatchEvent: function (ev) { ev.target = this; for (var e = this; e; e = ev.bubbles && !ev.stopped ? e.parentNode : null) (e.on && e.on[ev.type] || []).slice().forEach(function (f) { f.call(e, ev); }); return !ev.defaultPrevented; },
  focus: function () { this.ownerDocument.activeElement = this; },
  blur: function () { if (this.ownerDocument.activeElement === this) this.ownerDocument.activeElement = null; },
  click: function () { if (this.disabled || (this.tagName === 'BUTTON' && this.closest('fieldset[disabled]'))) return; this.dispatchEvent(new Ev('click', { bubbles: true })); }
};
Object.defineProperties(El.prototype, {
  hidden: flag('hidden'), disabled: flag('disabled'), name: str('name', 'name'), type: str('type', 'type'), className: str('className', 'class'), id: str('id', 'id'), title: str('title', 'title'),
  children: { get: function () { return this.kids.filter(function (k) { return k.attrs; }); } },
  firstChild: { get: function () { return this.kids[0] || null; } },
  firstElementChild: { get: function () { return this.children[0] || null; } },
  lastElementChild: { get: function () { return this.children[this.children.length - 1] || null; } },
  nextSibling: { get: function () { var k = this.parentNode ? this.parentNode.kids : []; return k[k.indexOf(this) + 1] || null; } },
  nextElementSibling: { get: function () { for (var n = this.nextSibling; n && !n.attrs; n = null) n = n.parentNode.kids[n.parentNode.kids.indexOf(n) + 1] || null; return n && n.attrs ? n : null; } },
  isConnected: { get: function () { return this.ownerDocument.contains(this); } },
  textContent: { get: function () { return this.kids.map(function (k) { return k.attrs ? k.textContent : k.data; }).join(''); }, set: function (v) { this.kids.forEach(function (k) { k.parentNode = null; }); this.kids = v === '' ? [] : [new Text(String(v))]; } },
  innerHTML: { get: function () { return this.raw; }, set: function (h) { this.kids = []; parse(h, this, this.ownerDocument); } },
  options: { get: function () { return this.querySelectorAll('option'); } },
  defaultValue: { get: function () { return this.attrs.value || ''; } },
  value: {
    get: function () {
      if (this.tagName === 'OPTION') return 'value' in this.attrs ? this.attrs.value : this.textContent;
      if (this.tagName === 'SELECT') { var o = this.picked && this.contains(this.picked) ? this.picked : this.options.filter(function (x) { return 'selected' in x.attrs; })[0] || this.options[0]; return o ? o.value : ''; }
      return this.val === undefined ? (this.tagName === 'TEXTAREA' ? this.textContent : this.defaultValue) : this.val;
    },
    set: function (v) { if (this.tagName === 'OPTION') this.attrs.value = String(v); else if (this.tagName === 'SELECT') this.picked = this.options.filter(function (o) { return o.value === String(v); })[0]; else if (this.type === 'hidden') this.attrs.value = this.val = String(v); else this.val = String(v); }
  },
  classList: { get: function () { var e = this, l = e.className.split(/\s+/).filter(Boolean); return { contains: function (c) { return l.indexOf(c) > -1; }, add: function (c) { if (l.indexOf(c) < 0) e.className = l.concat(c).join(' '); }, remove: function (c) { e.className = l.filter(function (x) { return x !== c; }).join(' '); }, toggle: function (c, on) { e.classList[(on === undefined ? l.indexOf(c) < 0 : on) ? 'add' : 'remove'](c); } }; } }
});

function fits(e, q) { // tag, .class, #id and [attribute] tests, with spaces for "somewhere inside"
  var parts = q.match(/(?:\[[^\]]*(?:"[^"]*"|'[^']*')?\]|[^\s\[])+/g), last = parts.pop();
  if (!one(e, last)) return false;
  for (var up = e.parentNode; parts.length && up && up.attrs; up = up.parentNode) if (one(up, parts[parts.length - 1])) parts.pop();
  return !parts.length;
}
function one(e, q) {
  return (q.match(/\[[^=\]]+(?:[$^*]?=(?:"[^"]*"|'[^']*'|[^\]]*))?\]|[.#]?[\w-]+/g) || []).every(function (t) {
    if (t[0] === '.') return e.classList.contains(t.slice(1));
    if (t[0] === '#') return e.id === t.slice(1);
    if (t[0] !== '[') return e.tagName === t.toUpperCase();
    var m = /^\[([\w-]+)(?:([$^*]?)=["']?(.*?)["']?)?\]$/.exec(t), v = e.getAttribute(m[1]);
    if (m[3] === undefined) return v !== null;
    if (v === null) return false;
    return m[2] === '$' ? v.slice(-m[3].length) === m[3] : m[2] === '^' ? v.indexOf(m[3]) === 0 : m[2] === '*' ? v.indexOf(m[3]) > -1 : v === m[3];
  });
}
function parse(html, into, doc) {
  var re = /<!--[\s\S]*?-->|<(\/?)([a-z][\w-]*)((?:\s+[^\s=>\/]+(?:\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+))?|\s*\/)*)\s*>/gi, at = 0, cur = into, m;
  function text(s) { if (s) { var t = new Text(decode(s)); t.parentNode = cur; cur.kids.push(t); } }
  while ((m = re.exec(html))) {
    text(html.slice(at, m.index)); at = re.lastIndex;
    if (!m[2]) continue;
    var tag = m[2].toLowerCase();
    if (m[1]) { for (var e = cur; e && e !== into; e = e.parentNode) if (e.tagName === tag.toUpperCase()) { cur = e.parentNode; break; } continue; }
    var el = new El(tag, doc);
    m[3].replace(/([^\s=\/]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?/g, function (x, k, a, b, c) { el.attrs[k.toLowerCase()] = decode(a !== undefined ? a : b !== undefined ? b : c || ''); });
    cur.appendChild(el);
    if (/^(script|style|textarea|template)$/.test(tag)) {
      var end = html.toLowerCase().indexOf('</' + tag, at), body = html.slice(at, end);
      if (tag === 'template') { el.raw = body; } else el.kids = [new Text(tag === 'textarea' ? decode(body) : body)];
      re.lastIndex = at = html.indexOf('>', end) + 1;
    } else if (!VOID.test(tag)) cur = el;
  }
  text(html.slice(at));
}

/* What the form would send: named fields that are not greyed out. */
function sent(form) {
  var out = {};
  [].forEach.call(form.querySelectorAll('input,select,textarea'), function (i) { if (i.name && !i.disabled && !i.closest('fieldset[disabled]') && !/^(checkbox|radio|file)$/.test(i.type)) (out[i.name] = out[i.name] || []).push(i.value); });
  return out;
}
/* A page with this HTML in it: { window, document }. No script in it runs by itself. */
exports.page = function (html) {
  if (process.env.SP_JSDOM) { var w = new (require(process.env.SP_JSDOM).JSDOM)('<body>' + html + '</body>', { url: 'https://site.test/app/', runScripts: 'outside-only' }).window; return { window: w, document: w.document, run: function (js) { w.eval(js); } }; }
  var doc = new El('html', null), win = { document: doc, Event: Ev, CustomEvent: Ev, on: {}, addEventListener: function (t, f) { (win.on[t] = win.on[t] || []).push(f); }, removeEventListener: function (t, f) { win.on[t] = (win.on[t] || []).filter(function (x) { return x !== f; }); }, dispatchEvent: function (e) { (win.on[e.type] || []).forEach(function (f) { f(e); }); }, setTimeout: setTimeout, console: console };
  win.window = win; doc.ownerDocument = doc; doc.defaultView = win;
  doc.createElement = function (t) { return new El(t, doc); };
  doc.getElementById = function (id) { return doc.querySelector('#' + id); };
  parse(html, doc, doc);
  var ctx = require('vm').createContext(win);
  return { window: win, document: doc, run: function (js) { require('vm').runInContext(js, ctx); } };
};
exports.sent = sent;
