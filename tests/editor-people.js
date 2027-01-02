/* Checks Writers, Performers, Producers and Publishers in the works editor: no blank fields, only the people there and the Add buttons; a card
   opens into its fields; adding, changing and removing somebody; and that what a card does not show is still in the form that is saved.
   Runs the real page from PHP (tests/editor-page.php people) with the editor's own scripts, on tests/lib/dom.js. Run: node tests/editor-people.js */
'use strict';
var cp = require('child_process'), path = require('path'), fs = require('fs'), dom = require('./lib/dom.js'), mod = require('../assets/editor-people.js');
var n = 0, bad = 0;
function check(name, got, want) {
  n++;
  var g = JSON.stringify(got), w = JSON.stringify(want);
  if (g !== w) { bad++; console.log('FAIL ' + name + '\n  got  ' + g + '\n  want ' + w); }
}
function php(arg) { return JSON.parse(cp.execFileSync('php', [path.join(__dirname, 'editor-page.php')].concat(arg || []), { maxBuffer: 1 << 26 }).toString()); }
var full = php('people'), none = php();
function arr(x) { return [].slice.call(x); }

/* The page, with its two scripts running: the editor's (Add, totals, file names) and the cards'. */
function load(html) {
  var p = dom.page(html), $ = function (q) { return p.document.querySelector(q); };
  p.window.fetch = function () { return new Promise(function () {}); };
  arr(p.document.querySelectorAll('script')).forEach(function (s) { if (/function total\(\)|SPNotPeopleCfg=/.test(s.textContent) || /SPLIT = \{/.test(s.textContent)) p.run(s.textContent); });
  var o = {
    p: p, $: $, group: function (role) { return $('.spe-group[data-role=' + role + ']'); },
    rows: function (role) { return arr(o.group(role).querySelectorAll('.spe-credit')); },
    /* what is seen: each card's words, or the open row's fields */
    see: function (role) {
      return o.rows(role).map(function (r) {
        var c = r.querySelector('.spe-card');
        if (c.hidden) return 'open';
        return [c.querySelector('b').textContent].concat(arr(c.querySelectorAll('small')).map(function (x) { return x.textContent; }), arr(c.querySelectorAll('.spe-cshare')).map(function (x) { return x.textContent; })).join(' | ');
      });
    },
    sent: function () { return dom.sent($('#spe-form')); },
    saved: function (role) { // the rows a save would keep: name, IPI, share, account
      var f = o.sent(), at = {}; Object.keys(f).forEach(function (k) { var m = /^credits\[(\w+)\]\[(\d+)\]\[(\w+)\]$/.exec(k); if (m && m[1] === role) (at[m[2]] = at[m[2]] || {})[m[3]] = f[k][0]; });
      return Object.keys(at).map(function (i) { var r = at[i]; return [r.name, r.ipi, r.share].concat(r.user_id ? [r.user_id] : []).join('|'); }).filter(function (r) { return r[0] !== '|'; });
    },
    fire: function (el, type, x) { var e = new p.window.Event(type, { bubbles: true, cancelable: true }); Object.assign(e, x || {}); el.dispatchEvent(e); return e; },
    pick: function (row, v) { var s = row.querySelector('.spe-pick'); s.value = v; o.fire(s, 'input'); o.fire(s, 'change'); },
    type: function (el, v) { el.value = v; o.fire(el, 'input'); },
    f: function (row, name) { return row.querySelector('input[name$="[' + name + ']"]'); },
    add: function (role) { o.group(role).querySelector('.spe-add').click(); return o.rows(role).pop(); },
    done: function (row) { row.querySelector('.spe-cdone').click(); },
    total: function () { return $('.sp-total').textContent; }
  };
  return o;
}

/* ---------- what the page shows ---------- */
Object.keys(none).forEach(function (k) {
  var h = none[k], roles = (h.match(/<div class="spe-group spe-cards[^"]*" data-role="(\w+)"/g) || []).map(function (x) { return /data-role="(\w+)"/.exec(x)[1]; });
  check(k + ': the four groups (a work of its own has no producers)', roles.slice().sort(), /^version/.test(k) ? ['performer', 'producer', 'publisher', 'writer'] : ['performer', 'publisher', 'writer']);
  roles.forEach(function (r) {
    var at = h.indexOf('data-role="' + r + '"'), g = h.slice(at, h.indexOf('name="credit_roles[]"', at));
    check(k + ': ' + r + ' with nobody there is its name and the Add button, no headings and no fields', [/data-next="0"><h4>\w+<\/h4><div class="spe-rows"><\/div><template>/.test(g), /<\/template><button type="button" class="spe-add">\+ Add \w+<\/button>/.test(g), /spe-head|Choose…/.test(g.replace(/<template>[\s\S]*<\/template>/, ''))], [true, true, false]);
  });
});
var v = load(full.version), w = load(full.original), own = load(full['version of its own']);
check('writers show their name, IPI and share, and leave out what they do not have', w.see('writer'), ['June Calloway | IPI 00111222333 | 50%', 'Theo Marsh | 50%']);
check('publishers the same', w.see('publisher'), ['Larkspur Lane Music | IPI 00777888999 | 100%']);
check('a name with odd letters shows as it is, a share keeps its decimals', w.see('performer'), ['Old Band <Live> | 12.5%']);
check('performers and producers of a version', [v.see('performer'), v.see('producer')], [['June Calloway | IPI 00111222333'], ['Theo Marsh']]);
check('a photo where there is one, initials where there is not', w.rows('writer').map(function (r) { var f = r.querySelector('.sp-face'); return f.tagName + ' ' + (f.textContent || f.getAttribute('src')); }), ['SPAN JC', 'IMG https://site.test/theo.jpg']);
check('every field is still in the form: name, IPI, share, account', [w.saved('writer'), w.saved('publisher'), w.saved('performer')], [['June Calloway|00111222333|50|31', 'Theo Marsh||50|32'], ['Larkspur Lane Music|00777888999|100'], ['Old Band <Live>||12.5']]);
check('the writer total', w.total(), 'Writer shares: 100%');
check('loading the page changes nothing in the form', JSON.stringify(load(full.original).sent()), JSON.stringify(dom.sent(dom.page(full.original).document.querySelector('#spe-form'))));

/* ---------- a version ---------- */
check('its writers and publishers are the original\'s, and can be changed here too', [v.see('writer'), v.saved('writer').length, v.saved('publisher').length, v.sent()['credit_roles[]'].slice().sort()], [['June Calloway | IPI 00111222333 | 50%', 'Theo Marsh | 50%'], 2, 1, ['performer', 'producer', 'publisher', 'writer']]);
check('a version of its own sends them all', [own.saved('writer').length, own.sent()['credit_roles[]'].slice().sort()], [2, ['performer', 'producer', 'publisher', 'writer']]);
check('its own people wear the blue of "this version only", the original\'s do not', [!!v.group('performer').closest('.spe-own'), !!v.group('producer').closest('.spe-own'), !!v.group('writer').closest('.spe-own'), !!w.group('performer').closest('.spe-own')], [true, true, false, false]);

/* ---------- opening and closing ---------- */
var a = load(full.original), before = JSON.stringify(a.sent()), r = a.rows('writer')[1];
r.querySelector('.spe-card').click();
check('a click opens the card into its fields, even one with nothing in it', [a.see('writer'), r.querySelector('.spe-cedit').hidden, a.f(r, 'ipi').value, a.f(r, 'share').value, a.p.document.activeElement === r.querySelector('.spe-pick')], [['June Calloway | IPI 00111222333 | 50%', 'open'], false, '', '50', true]);
check('somebody there can not be changed to nobody by accident', arr(r.querySelector('.spe-pick').options).map(function (o) { return o.value; }), ['June Calloway', 'Rosa "Ro" Finch', 'Theo Marsh', '__new']);
a.rows('writer')[0].querySelector('.spe-card').click();
check('one open at a time', a.see('writer'), ['open', 'Theo Marsh | 50%']);
a.$('#spe-form').click();
check('a click elsewhere closes it', a.see('writer'), ['June Calloway | IPI 00111222333 | 50%', 'Theo Marsh | 50%']);
check('looking changes nothing that is saved', JSON.stringify(a.sent()), before);
r.querySelector('.spe-card').click();
a.type(a.f(r, 'ipi'), '00999');
var ev = a.fire(a.f(r, 'ipi'), 'keydown', { key: 'Enter' });
check('Enter closes it without sending the form, and the new IPI shows', [ev.defaultPrevented, a.see('writer')[1], a.saved('writer')[1]], [true, 'Theo Marsh | IPI 00999 | 50%', 'Theo Marsh|00999|50|32']);
r.querySelector('.spe-card').click(); a.type(a.f(r, 'ipi'), ''); a.fire(a.f(r, 'ipi'), 'keydown', { key: 'Escape' });
check('an emptied detail is gone from the card and from the save', [a.see('writer')[1], a.saved('writer')[1]], ['Theo Marsh | 50%', 'Theo Marsh||50|32']);

/* ---------- adding ---------- */
a = load(full.original);
r = a.add('publisher');
check('Add opens a new one, ready to choose', [a.see('publisher'), r.querySelector('.spe-pick').value, r.querySelector('.spe-cdrop').textContent, a.p.document.activeElement === r.querySelector('.spe-pick')], [['Larkspur Lane Music | IPI 00777888999 | 100%', 'open'], '', 'Cancel', true]);
a.done(r);
check('nobody chosen: it goes away again, and nothing changed', [a.see('publisher'), a.saved('publisher')], [['Larkspur Lane Music | IPI 00777888999 | 100%'], ['Larkspur Lane Music|00777888999|100']]);
r = a.add('writer'); a.pick(r, 'Rosa "Ro" Finch');
check('choosing somebody brings their IPI, and even shares are divided again', [a.f(r, 'ipi').value, a.saved('writer').map(function (x) { return x.split('|')[2]; }), a.total()], ['00444555666', ['34', '33', '33'], 'Writer shares: 100%']);
a.done(r);
check('and they are a card like the others', [a.see('writer'), r.querySelector('.sp-face').textContent.length > 0], [['June Calloway | IPI 00111222333 | 34%', 'Theo Marsh | 33%', 'Rosa "Ro" Finch | IPI 00444555666 | 33%'], true]);
r.querySelector('.spe-x').click();
check('taking them off divides the shares back', [a.see('writer'), a.total()], [['June Calloway | IPI 00111222333 | 50%', 'Theo Marsh | 50%'], 'Writer shares: 100%']);
r = a.rows('writer')[0]; r.querySelector('.spe-card').click(); a.type(a.f(r, 'share'), '70'); a.done(r);
check('a typed share stays and the total says so', [a.see('writer')[0], a.total()], ['June Calloway | IPI 00111222333 | 70%', 'Writer shares: 120% (should be 100)']);
r = a.add('writer'); a.pick(r, 'Rosa "Ro" Finch'); a.done(r);
check('shares somebody typed are not divided again', a.see('writer'), ['June Calloway | IPI 00111222333 | 70%', 'Theo Marsh | 50%', 'Rosa "Ro" Finch | IPI 00444555666']);
a = load(none['new work']);
r = a.add('writer'); a.pick(r, 'June Calloway'); a.done(r); // nobody is in the People list here, so the name is not offered
check('a name that is not offered can not be picked', a.see('writer'), []);
r = a.add('writer'); a.pick(r, '__new'); var box = r.querySelector('.spe-newname');
check('Someone new: a box to type in', [box.hidden, r.querySelector('.spe-pick').hidden], [false, true]);
a.type(box, 'Ellis');
check('half a name is not saved', a.saved('writer'), []);
a.type(box, 'Ellis Park'); a.fire(box, 'change'); a.done(r);
check('the whole name is, with initials and all of the share', [a.see('writer'), a.saved('writer'), r.querySelector('.sp-face').textContent], [['Ellis Park | 100%'], ['Ellis Park||100'], 'EP']);


/* ---------- a tool is nobody ---------- */
var said = function (role) { var x = a.group(role).querySelector('.sp-notperson'); return x ? x.textContent : ''; }, note = "Suno is an AI tool, not a person or a company, so it isn't listed here.";
a = load(none['new work']);
r = a.add('performer'); a.pick(r, '__new'); box = r.querySelector('.spe-newname');
a.type(box, 'Suno'); check('typing Suno says it is a tool', said('performer'), note);
a.type(box, 'Suno B'); check('more letters may make it a name', said('performer'), '');
a.type(box, 'Suno AI'); a.fire(box, 'change'); a.done(r);
check('it is not listed, and the note stays to be read', [a.see('performer'), a.saved('performer'), said('performer')], [[], [], note]);
r = a.add('performer'); check('until the next one is opened', said('performer'), '');
a = load(full.original); r = a.rows('writer')[0]; r.querySelector('.spe-card').click(); a.pick(r, '__new'); a.type(r.querySelector('.spe-newname'), 'suno.com'); a.done(r);
check('typed over somebody, it leaves them', [a.saved('writer')[0], said('writer')], ['June Calloway|00111222333|50|31', note]);

/* ---------- changing who it is ---------- */
a = load(full.original); r = a.rows('writer')[0]; r.querySelector('.spe-card').click();
a.pick(r, 'Theo Marsh');
check('another person does not keep the first one\'s IPI or account', a.saved('writer')[0], 'Theo Marsh||50');
a.pick(r, 'June Calloway');
check('back again: theirs are back too', a.saved('writer')[0], 'June Calloway|00111222333|50|31');
a.pick(r, '__new');
check('Someone new keeps the old name until there is a new one', a.saved('writer')[0], 'June Calloway|00111222333|50|31');
a.fire(r.querySelector('.spe-newname'), 'keydown', { key: 'Escape' });
check('and Esc leaves it as it was', [a.see('writer')[0], r.querySelector('.spe-pick').value], ['June Calloway | IPI 00111222333 | 50%', 'June Calloway']);
r.querySelector('.spe-card').click(); a.pick(r, '__new'); a.type(r.querySelector('.spe-newname'), ' rosa "ro" finch '); a.done(r);
check('a typed name that is in the People list brings their IPI', a.saved('writer')[0], 'rosa "ro" finch|00444555666|50');
r.querySelector('.spe-card').click(); a.pick(r, '__new'); a.type(r.querySelector('.spe-newname'), 'Wren Abbott'); a.p.window.dispatchEvent(new a.p.window.Event('pagehide'));
check('closing the window in the middle of a name still saves it', a.saved('writer')[0], 'Wren Abbott||50');
r = a.rows('performer')[0]; r.querySelector('.spe-card').click(); r.querySelector('.spe-cdrop').click();
check('Remove in the open card takes them off, and the page still says the group was there', [a.see('performer'), a.saved('performer'), a.sent()['credit_roles[]'].indexOf('performer') > -1], [[], [], true]);

/* ---------- the name the list shows is the one that is saved ---------- */
/* Typing "em" on the list, as Safari and the Mac app do it: each letter moves the list, and the page is told only when the place in the list is not
   the place it was last told about. That place is not counted again while the list is in use. */
function letters(o, row, names) {
  var s = row.querySelector('.spe-pick'), last = arr(s.options).map(function (x) { return x.value; }).indexOf(s.value);
  names.forEach(function (v) {
    s.value = v;
    var at = arr(s.options).map(function (x) { return x.value; }).indexOf(v);
    if (at !== last) { last = at; o.fire(s, 'input'); o.fire(s, 'change'); }
  });
  return s.value;
}
function next2(row) { return arr(row.querySelectorAll('.spe-pick option')).map(function (x) { return x.value; }).filter(function (v) { return v && v !== '__new'; }).slice(0, 2); }
var ipis = { 'June Calloway': '00111222333', 'Rosa "Ro" Finch': '00444555666', 'Larkspur Lane Music': '00777888999' };
['writer', 'performer', 'producer', 'publisher'].forEach(function (role) {
  a = load(full.version); r = a.add(role);
  var two = next2(r), shown = letters(a, r, two);
  a.done(r);
  check(role + ': typing moves the list over one name to the one right after it, and that one is saved with their own IPI', [two.length, shown, a.f(r, 'name').value, a.f(r, 'ipi').value, r.querySelector('.spe-card b').textContent], [2, two[1], two[1], ipis[two[1]] || '', two[1]]);
  r.querySelector('.spe-card').click();
  check(role + ': "Choose…" is gone when the card is opened again', arr(r.querySelectorAll('.spe-pick option')).filter(function (x) { return x.value === ''; }).length, 0);
  letters(a, r, [two[0]]); a.done(r);
  check(role + ': and changing it again sticks too', a.f(r, 'name').value, two[0]);
});
a = load(full.version); r = a.add('writer'); a.pick(r, 'June Calloway'); a.pick(r, '');
check('"Choose…" on a card that has somebody changes nobody', [a.f(r, 'name').value, r.querySelector('.spe-pick').value], ['June Calloway', 'June Calloway']);
r.querySelector('.spe-pick').value = 'Rosa "Ro" Finch'; a.done(r);
check('Done takes the name the list shows, even when the browser never said it changed', [a.f(r, 'name').value, a.f(r, 'ipi').value], ['Rosa "Ro" Finch', '00444555666']);
r.querySelector('.spe-card').click(); r.querySelector('.spe-pick').value = 'June Calloway'; a.p.window.dispatchEvent(new a.p.window.Event('pagehide'));
check('and so does leaving the page', a.f(r, 'name').value, 'June Calloway');

/* ---------- a performer from an audio file's name ---------- */
var js = full.version.slice(full.version.indexOf('var CFG='));
a = load(full.version.replace('info:info', '').replace(/\ntotal\(\);\n\}\)\(\);/, '\ntotal();window.speFill=fill;\n})();'));
check('(the editor script is the one tested)', [js.length > 100, typeof a.p.window.speFill], [true, 'function']);
a.p.window.speFill({ tempo: '106', performer: 'The Paper Kites Club' });
check('is added as a card, closed', [a.see('performer'), a.saved('performer')[1]], [['June Calloway | IPI 00111222333', 'The Paper Kites Club'], 'The Paper Kites Club||']);
a.p.window.speFill({ tempo: '106', performer: 'june calloway' });
check('and not twice', a.see('performer').length, 2);

/* ---------- small parts ---------- */
check('even shares add up to 100', [mod.even(1), mod.even(3), mod.even(6)], [['100'], ['34', '33', '33'], ['17', '17', '17', '17', '16', '16']]);
check('a share is kept as the number that is saved', ['50%', ' 33,3 ', '12.5', 'half', ''].map(mod.number), ['50', '33.3', '12.5', '', '']);
check('initials', [mod.initials('June Calloway'), mod.initials(' éric  de la Tour'), mod.initials('X')], ['JC', 'ÉD', 'X']);

/* ---------- the look ---------- */
var css = fs.readFileSync(path.join(__dirname, '../assets/songpress.css'), 'utf8');
check('the × shows without a mouse, and waits for it with one', /@media \(hover:hover\) and \(pointer:fine\)\{[\s\S]*?\.sp-app \.spe-credit \.spe-x\{opacity:0/.test(css), true);
check('a version that follows the original has no × and no Add button', /\.sp-editor \.spe-inherit :is\(\.spe-add,\.spe-x\)\{display:none!important\}/.test(css), true);

console.log(bad ? bad + ' of ' + n + ' FAILED' : 'All ' + n + ' checks passed');
process.exit(bad ? 1 : 0);
