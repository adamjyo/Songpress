/* Checks the co-published and outside cover details in the Release section of a version: only the buttons and what is there, no blank
   fields; marking a version; its own publishers; the recording owner and the license; an artist who is not in the list; and what is saved.
   Runs the real page from PHP (tests/editor-page.php deal) with the editor's own scripts, on tests/lib/dom.js. Run: node tests/editor-deal.js */
'use strict';
var cp = require('child_process'), path = require('path'), dom = require('./lib/dom.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
function php(arg) { return JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-page.php'), arg], { maxBuffer: 1 << 26 }).toString()); }
function arr(x) { return [].slice.call(x); }
var deal = php('deal'), plain = php('people');

function load(html) {
  var p = dom.page(html), $ = function (q) { return p.document.querySelector(q); };
  p.window.fetch = function () { return new Promise(function () {}); };
  arr(p.document.querySelectorAll('script')).forEach(function (s) { if (/SPNotPeopleCfg=|function total\(\)|SPLIT = \{|spe-vdeal'\)|spe-artchip/.test(s.textContent)) p.run(s.textContent); });
  function gone(el) { return !el || !!el.closest('[hidden]') || el.hidden; }
  var o = {
    $: $, gone: gone, changes: 0,
    fire: function (el, type, x) { var e = new p.window.Event(type, { bubbles: true, cancelable: true }); Object.assign(e, x || {}); el.dispatchEvent(e); return e; },
    /* what is seen in the new part: chips, buttons, publisher cards and fields */
    see: function () {
      var box = $('.spe-vdeal'), out = [];
      arr(box.querySelectorAll('.spe-vkind')).forEach(function (c) { if (!gone(c)) out.push('[' + c.querySelector('b').textContent + ']'); });
      arr(box.querySelectorAll('.spe-credit')).forEach(function (r) {
        if (gone(r)) return;
        var c = r.querySelector('.spe-card');
        out.push(c.hidden ? 'open' : [c.querySelector('b').textContent].concat(arr(c.querySelectorAll('small')).map(function (x) { return x.textContent; }), arr(c.querySelectorAll('.spe-cshare')).map(function (x) { return x.textContent; })).join(' | '));
      });
      arr(box.querySelectorAll('.spe-vfield')).forEach(function (l) { if (!gone(l)) out.push(l.querySelector('input').name + '=' + l.querySelector('input').value); });
      arr(box.querySelectorAll('button')).forEach(function (b) { if (!gone(b) && /^\+/.test(b.textContent)) out.push(b.textContent); });
      return out;
    },
    press: function (t) { arr($('.spe-vdeal').querySelectorAll('button')).filter(function (b) { return !gone(b) && b.textContent === t; })[0].click(); },
    row: function (i) { return arr($('.spe-vdeal').querySelectorAll('.spe-credit'))[i]; },
    f: function (row, name) { return row.querySelector('input[name$="[' + name + ']"]'); },
    pick: function (row, v) { var s = row.querySelector('.spe-pick'); s.value = v; o.fire(s, 'change'); },
    type: function (el, v) { el.value = v; o.fire(el, 'input'); o.fire(el, 'change'); },
    sent: function () { var f = dom.sent($('#spe-form')), out = {}; Object.keys(f).forEach(function (k) { if (/^(vi_|rec_owner|license_info|license_end|artist$)/.test(k)) out[k] = f[k].length > 1 ? f[k] : f[k][0]; }); return out; }
  };
  $('#spe-form').addEventListener('change', function () { o.changes++; });
  return o;
}
function pub(i, x) { var out = {}; ['name', 'ipi', 'share', 'pro', 'writers', 'admin', 'admin_ipi'].forEach(function (k) { out['vi_pubs[' + i + '][' + k + ']'] = x[k] || ''; }); return out; }
function same(a, b) { var s = function (o) { return JSON.stringify(Object.keys(o).sort().map(function (k) { return [k, o[k]]; })); }; return s(a) === s(b); }

/* ---------- what the page shows ---------- */
var a = load(plain.version), b = load(deal.version), c = load(deal['version of its own']);
check('a version with none of it: only the two buttons', a.see(), ['+ Co-published', '+ Outside cover']);
check('it is in the Release section of a version, and not on an original or a new work', [!!a.$('[data-panel=release] .spe-vdeal'), /spe-vdeal/.test(plain.original.replace(/<script[\s\S]*?<\/script>/g, '')), /spe-vdeal/.test(plain['new work'].replace(/<script[\s\S]*?<\/script>/g, ''))], [true, false, false]);
check('co-published: its publishers with what each has, and only the buttons for what is missing', b.see(), ['[Co-published]', 'Larkspur Lane Music | IPI 00777888999, BMI | For June Calloway | 50%', 'Tin "Roof" & Sons | Administered by Big & Co, IPI 00321 | 50%', '+ Outside cover', '+ Add publisher']);
check('outside cover: publisher, who owns the recording, and a button for the license', c.see(), ['[Outside cover]', 'Faraway Tunes | SESAC', 'rec_owner=Outpost "Records"', '+ Co-published', '+ Add publisher', '+ Mechanical license']);
check('everything is in the form', [same(b.sent(), Object.assign({ vi_seen: '1', 'vi_deal[]': 'copub', artist: '', rec_owner: '', license_info: '', license_end: '' }, pub(0, { name: 'Larkspur Lane Music', ipi: '00777888999', pro: 'BMI', share: '50', writers: 'June Calloway' }), pub(1, { name: 'Tin "Roof" & Sons', share: '50', admin: 'Big & Co', admin_ipi: '00321' }))), a.sent()], [true, { artist: '', vi_seen: '1', rec_owner: '', license_info: '', license_end: '' }]);

/* ---------- the publisher the list shows is the one that is saved ---------- */
(function () {
  var o = load(deal.version), add = arr(o.$('.spe-vdeal').querySelectorAll('button')).filter(function (x) { return x.textContent === '+ Add publisher'; })[0], rows = function () { return arr(o.$('.spe-vdeal').querySelectorAll('.spe-credit')); };
  add.click();
  var r = rows().pop(), s = r.querySelector('.spe-pick'), last = 0, at;
  ['Larkspur Lane Music', 'Tin Roof Songs'].forEach(function (v) { // as Safari and the Mac app type on a list: nothing is said when the place in it is the same
    s.value = v; at = arr(s.options).map(function (x) { return x.value; }).indexOf(v);
    if (at !== last) { last = at; o.fire(s, 'change'); }
  });
  r.querySelector('.spe-cdone').click();
  check('a version publisher picked by typing over its neighbour is the one saved', [o.f(r, 'name').value, o.f(r, 'ipi').value, r.querySelector('.spe-card b').textContent], ['Tin Roof Songs', '', 'Tin Roof Songs']);
})();

/* ---------- marking a version co-published ---------- */
a.press('+ Co-published');
check('+ Co-published marks it and offers the publishers, with no blank field', [a.see(), a.sent()['vi_deal[]'], a.changes > 0], [['[Co-published]', '+ Outside cover', '+ Add publisher'], 'copub', true]);
a.press('+ Add publisher');
var r = a.row(0);
a.pick(r, 'Tin Roof Songs');
check('a publisher from the list brings their PRO, and no share is guessed', [a.f(r, 'pro').value, a.f(r, 'share').value], ['ASCAP', '']);
a.type(a.f(r, 'share'), '50%'); a.type(a.f(r, 'writers'), 'Theo Marsh'); r.querySelector('.spe-cdone').click();
a.press('+ Add publisher'); r = a.row(1); a.pick(r, 'Larkspur Lane Music'); a.type(a.f(r, 'admin'), 'Big Admin'); r.querySelector('.spe-cdone').click();
check('two publishers, with what was typed', a.see().slice(0, 3), ['[Co-published]', 'Tin Roof Songs | ASCAP | For Theo Marsh | 50%', 'Larkspur Lane Music | IPI 00777888999 | Administered by Big Admin']);
check('the writers\' total does not count them', a.$('.sp-total').textContent, 'Writer shares: 100%');
r.querySelector('.spe-card').click(); a.pick(r, 'Tin Roof Songs');
check('another publisher on the same card: the first one\'s details do not stay behind', [a.f(r, 'ipi').value, a.f(r, 'pro').value, a.f(r, 'admin').value], ['', 'ASCAP', '']);
r.querySelector('.spe-cdrop').click();
a.$('.spe-vkind[data-kind=copub] .spe-voff').click();
check('taking the mark off keeps the publisher', [a.see(), a.sent()['vi_deal[]']], [['Tin Roof Songs | ASCAP | For Theo Marsh | 50%', '+ Co-published', '+ Outside cover', '+ Add publisher'], undefined]);
a.row(0).querySelector('.spe-x').click();
a.press('+ Outside cover'); a.$('.spe-vkind[data-kind=cover] .spe-voff').click();
check('and with nothing left it is the two buttons again', a.see(), ['+ Co-published', '+ Outside cover']);

/* ---------- an outside cover ---------- */
a = load(plain.version);
a.press('+ Outside cover');
check('+ Outside cover: a button for each detail', a.see(), ['[Outside cover]', '+ Co-published', '+ Add publisher', '+ Recording owner', '+ Mechanical license']);
a.press('+ Recording owner');
check('a button opens its field', [a.see().indexOf('rec_owner=') > 0, a.see().indexOf('+ Recording owner')], [true, -1]);
a.type(a.$('input[name=rec_owner]'), 'Outpost Records');
a.press('+ Mechanical license'); a.type(a.$('input[name=license_info]'), 'HFA 12345');
check('with a license there is a button for its end date, and it can stay empty', [a.see().slice(-1), a.sent().license_end], [['+ License end date'], '']);
a.press('+ License end date');
check('the end date is a date field', [a.$('input[name=license_end]').getAttribute('type'), a.see().indexOf('+ License end date')], ['date', -1]);
a.type(a.$('input[name=license_end]'), '2027-03-01');
check('saved with the rest', a.sent(), { artist: '', 'vi_deal[]': 'cover', vi_seen: '1', rec_owner: 'Outpost Records', license_info: 'HFA 12345', license_end: '2027-03-01' });
var ev = a.fire(a.$('input[name=rec_owner]'), 'keydown', { key: 'Enter' });
check('Enter in a field does not send the form', ev.defaultPrevented, true);

/* ---------- a license that has a note or an end date already ---------- */
c = load(deal['licensed cover']);
check('a license with no end date: the button for it shows, though the version is not marked a cover', c.see().filter(function (x) { return /icense/.test(x); }), ['license_info=HFA 777', '+ License end date']);
c = load(deal['ending license']);
check('an end date that is there shows, with how long is left', [c.see().filter(function (x) { return /icense/.test(x); }), c.$('.spe-lnote').textContent], [['license_info=HFA 888', 'license_end=2027-03-01'], 'Ended 3 days ago']);
c.type(c.$('input[name=license_end]'), '2028-03-01');
check('a new date takes the old words away', c.gone(c.$('.spe-lnote')), true);

/* ---------- an artist who is not in the list ---------- */
var sel = a.$('#spe-artist'), box = a.$('.spe-newartist');
check('the artist list ends with someone new', [sel.options[sel.options.length - 1].value, box.hidden, 'name' in box.attrs], ['__new', true, false]);
sel.value = '__new'; a.fire(sel, 'change');
check('it opens a box to type in, and nothing is saved until there is a name', [box.hidden, sel.hidden, a.sent().artist], [false, true, '']);
a.type(box, 'The Outsiders');
check('the name typed is the artist', [box.hidden, sel.hidden, a.sent().artist], [true, false, 'The Outsiders']);
sel.value = '__new'; a.fire(sel, 'change'); box.value = 'Nobody'; a.fire(box, 'keydown', { key: 'Escape' });
check('Escape keeps the artist it had', [box.hidden, a.sent().artist], [true, 'The Outsiders']);
var said = function () { var x = box.nextElementSibling; return !!x && x.className === 'sp-notperson'; };
sel.value = '__new'; a.fire(sel, 'change'); a.type(box, 'Suno');
check('Suno is no artist: the one it had stays, and a note says why', [box.hidden, a.sent().artist, said()], [true, 'The Outsiders', true]);
sel.value = '__new'; a.fire(sel, 'change');
check('the note goes when the list is used again', said(), false);
a.fire(box, 'keydown', { key: 'Escape' });

console.log(bad ? bad + ' of ' + n + ' failed' : 'All ' + n + ' editor-deal checks passed');
process.exit(bad ? 1 : 0);
