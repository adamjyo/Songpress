/* Writers, performers, producers and publishers in the works editor. Each person is a card with their name and the details they have.
   Clicking a card opens its fields (name, IPI, share); Done, Enter, Esc or a click anywhere else closes it. The fields stay in the form
   either way, so what a card does not show is still saved.
   Inlined by Songpress_Editor::people_script() after the editor. Everything listens on the editor itself (#spe), which is new each time
   the page changes while a song plays, so nothing is ever set up twice. */
(function (root) {
  'use strict';

  var SPLIT = { writer: 1, publisher: 1 }; // the groups whose shares are divided evenly until somebody types one

  /* Even whole shares for n people that add up to 100: 3 gives 34, 33, 33. */
  function even(n) {
    var out = [], base = Math.floor(100 / n), extra = 100 - base * n;
    for (var i = 0; i < n; i++) out.push(String(base + (i < extra ? 1 : 0)));
    return out;
  }

  /* True when the shares are still the even split, or not filled in, so adding or removing somebody may divide them again. */
  function isEven(shares) {
    var e = 100 / shares.length;
    return shares.every(function (v) { v = String(v).trim(); return v === '' || Math.abs(parseFloat(v) - e) < 1; });
  }

  function initials(name) {
    return name.trim().split(/\s+/).slice(0, 2).map(function (w) { return (Array.from(w)[0] || '').toUpperCase(); }).join('');
  }

  /* A share as it is saved: "50%" is 50 and "33,3" is 33.3. Anything that is no number is not kept, so a card never shows a share that is not saved. */
  function number(v) {
    v = String(v).replace(/[%\s]/g, '').replace(',', '.');
    return v !== '' && isFinite(v) ? v : '';
  }

  function same(a, b) { return String(a).trim().toLowerCase() === String(b).trim().toLowerCase(); }

  function start(ed, map) {
    var doc = ed.ownerDocument, win = doc.defaultView;
    function all(el, q) { return [].slice.call(el.querySelectorAll(q)); }
    function field(row, name) { return row.querySelector('input[name$="[' + name + ']"]'); }
    function group(row) { return row.closest('.spe-group'); }
    function nameOf(row) { return row.querySelector('.spe-pickname').value.trim(); }
    function editor(row) { return row.querySelector('.spe-cedit'); }
    function isOpen(row) { return !editor(row).hidden; }
    function tell(el, type) { el.dispatchEvent(new win.Event(type, { bubbles: true })); }
    function people(el) { el.dispatchEvent(new win.CustomEvent('spe:people', { bubbles: true })); } // the writer total counts again

    /* Who a name is, as the People list has them: [ IPI, photo or initials, society ]. */
    function known(kind, name) {
      var m = map[kind] || {}, k;
      if (Object.prototype.hasOwnProperty.call(m, name)) return m[name];
      for (k in m) if (Object.prototype.hasOwnProperty.call(m, k) && same(k, name)) return m[k];
      return null;
    }

    function face(kind, name) {
      var k = known(kind, name), box = doc.createElement('span');
      if (k) { box.innerHTML = k[1]; return box.firstElementChild; }
      box.className = 'sp-face sp-face-ini';
      box.setAttribute('aria-hidden', 'true');
      box.style.cssText = 'width:28px;height:28px;border-radius:50%;margin-right:6px;display:inline-flex;align-items:center;justify-content:center;background:#3A4678;color:#F4F6FF;font-size:11px;font-weight:600';
      box.textContent = initials(name);
      return box;
    }

    var MORE = ['pro', 'admin', 'admin_ipi', 'writers']; // what only a publisher of one version has (Songpress_Editor::deal_box)
    function text(row, name) { var f = field(row, name); return f ? f.value.trim() : ''; }

    /* The lines under a name, as Songpress_Editor::credit_row() writes them. */
    function lines(row, ipi) {
      var admin = text(row, 'admin'), aipi = text(row, 'admin_ipi'), writers = text(row, 'writers');
      return [
        [ipi && 'IPI ' + ipi, text(row, 'pro')].filter(Boolean).join(', '),
        admin && 'Administered by ' + admin + (aipi ? ', IPI ' + aipi : ''),
        writers && 'For ' + writers
      ].filter(Boolean);
    }

    /* The card says what the fields say, and leaves out what is not filled in. */
    function paint(row) {
      var card = row.querySelector('.spe-card'), who = card.querySelector('.spe-cwho'), name = nameOf(row),
        ipi = field(row, 'ipi').value.trim(), share = field(row, 'share').value.trim(), old = card.querySelector('.sp-face'), el;
      who.textContent = '';
      el = doc.createElement('b'); el.textContent = name; who.appendChild(el);
      lines(row, ipi).forEach(function (t) { el = doc.createElement('small'); el.textContent = t; who.appendChild(el); });
      if (card.getAttribute('data-face') !== name) {
        if (old) card.removeChild(old);
        if (name) card.insertBefore(face(row.querySelector('.spe-pick').getAttribute('data-kind'), name), card.firstChild);
        card.setAttribute('data-face', name);
      }
      el = card.querySelector('.spe-cshare');
      if (el) card.removeChild(el);
      if (share) { el = doc.createElement('span'); el.className = 'spe-cshare'; el.textContent = share + '%'; card.appendChild(el); }
      row.querySelector('.spe-x').setAttribute('aria-label', name ? 'Remove ' + name : 'Remove');
    }

    /* ---------- shares ---------- */

    function named(g) { return all(g, '.spe-credit').filter(function (r) { return nameOf(r) !== ''; }); }

    /* What the shares are before a change: divided again afterwards only if they were even and the number of people has changed. */
    function before(g) {
      if (!g || !SPLIT[g.getAttribute('data-role')]) return null;
      var rows = named(g);
      return { n: rows.length, ok: g.getAttribute('data-manual') !== '1' && (!rows.length || isEven(rows.map(function (r) { return field(r, 'share').value; }))) };
    }
    function after(g, was) {
      if (was && was.ok) {
        var rows = named(g);
        if (rows.length && rows.length !== was.n) {
          even(rows.length).forEach(function (v, i) {
            field(rows[i], 'share').value = v;
            if (!isOpen(rows[i])) paint(rows[i]);
          });
        }
      }
      people(g);
      tell(g, 'change'); // saved with the rest
    }

    /* ---------- who it is ---------- */

    /* Puts somebody on a row. Their own IPI comes with them; the last person's IPI and account never stay behind. */
    function setPerson(row, name) {
      var g = group(row), was = before(g), pick = row.querySelector('.spe-pickname'), sel = row.querySelector('.spe-pick'),
        had = pick.value.trim(), ipi = field(row, 'ipi'), uid = field(row, 'user_id'), k = known(sel.getAttribute('data-kind'), name);
      var first = pick.getAttribute('data-was') || ''; // who was on it when the page opened
      pick.value = name;
      if (name && same(name, first)) ipi.value = ipi.defaultValue; // back to who it was
      else if (had) ipi.value = k ? k[0] : '';
      else if (k && k[0]) ipi.value = k[0];
      if (uid) uid.disabled = !same(name, first);
      MORE.forEach(function (m) { // the last publisher's details never stay behind either
        var f = field(row, m), v = m === 'pro' && k ? k[2] || '' : '';
        if (!f) return;
        if (name && same(name, first)) f.value = f.defaultValue;
        else if (had || v) f.value = v;
      });
      paint(row);
      after(g, was);
    }

    /* The drop-down shows who is on the row, whatever was picked in it before. */
    function showName(row) {
      var sel = row.querySelector('.spe-pick'), box = row.querySelector('.spe-newname'), name = nameOf(row), o;
      box.hidden = true; box.value = ''; sel.hidden = false;
      o = [].filter.call(sel.options, function (x) { return x.value !== '__new' && same(x.value, name); })[0];
      if (!o) {
        o = doc.createElement('option'); o.value = name; o.textContent = name;
        sel.insertBefore(o, sel.lastElementChild);
      }
      sel.value = o.value;
    }

    /* "Choose…" goes once there is somebody, and only here, while nobody is using the list. Safari and the Mac app remember a pick by its place in
       the list and say nothing when the next pick has the same place. With "Choose…" taken out in the middle of typing "em", Eden's old place
       became Emily's: the list showed Emily, and Eden was saved. */
    function noBlank(row) {
      var sel = row.querySelector('.spe-pick');
      if (doc.activeElement === sel) sel.blur(); // it counts its places again when it is next used
      [].slice.call(sel.options).forEach(function (x) { if (x.value === '') sel.removeChild(x); });
    }

    /* Who the list shows is who is on the row, whether or not the browser said that it changed. */
    function takeShown(row) {
      var sel = row.querySelector('.spe-pick'), name = sel.value;
      if (sel.hidden || !name || name === '__new' || same(name, nameOf(row))) return;
      setPerson(row, name);
    }

    function tool(name) { return !!(win.SPNotPeople && win.SPNotPeople.is(name)); }

    /* A typed name counts once it is finished, so half a name is never saved. */
    function takeTyped(row) {
      var box = row.querySelector('.spe-newname'), name = box.value.trim();
      if (box.hidden) return;
      if (tool(name)) { // a tool (Suno) is nobody: whoever was on the row stays, and the note stands under the group
        win.SPNotPeople.say(box, false);
        win.SPNotPeople.say(group(row).querySelector('.spe-rows'), true);
      } else if (name && name !== nameOf(row)) setPerson(row, name);
      showName(row);
    }

    /* ---------- open and close ---------- */

    function open(row) {
      all(ed, '.spe-credit.open').forEach(function (r) { if (r !== row) close(r); });
      var blank = nameOf(row) === '', rows = group(row).querySelector('.spe-rows');
      if (win.SPNotPeople && rows) win.SPNotPeople.say(rows, false); // read by now
      row.classList.add('open');
      row.querySelector('.spe-card').hidden = true;
      row.querySelector('.spe-card').setAttribute('aria-expanded', 'true');
      row.querySelector('.spe-x').hidden = true;
      editor(row).hidden = false;
      row.querySelector('.spe-cdrop').textContent = blank ? 'Cancel' : 'Remove';
      if (!blank) noBlank(row);
      row.querySelector('.spe-pick').focus();
    }

    function close(row, back) {
      if (!row.parentNode) return;
      takeTyped(row);
      takeShown(row);
      if (nameOf(row) === '') { drop(row, back); return; } // added, then nobody chosen
      var share = field(row, 'share');
      if (number(share.value) !== share.value) { share.value = number(share.value); people(row); }
      row.classList.remove('open');
      editor(row).hidden = true;
      var card = row.querySelector('.spe-card');
      paint(row);
      card.hidden = false;
      card.setAttribute('aria-expanded', 'false');
      row.querySelector('.spe-x').hidden = false;
      if (back) card.focus();
    }

    function drop(row, back) {
      var g = group(row), was = before(g);
      row.parentNode.removeChild(row);
      after(g, was);
      if (back) g.querySelector('.spe-add').focus();
    }

    /* ---------- listening ---------- */

    ed.addEventListener('spe:open', function (e) { open(e.target); });
    ed.addEventListener('spe:done', function (e) { close(e.target); });
    ed.addEventListener('click', function (e) {
      var row = e.target.closest('.spe-credit'), hit = function (q) { return e.target.closest(q); };
      if (!hit('.spe-add')) all(ed, '.spe-credit.open').forEach(function (r) { if (r !== row) close(r); });
      if (!row || !row.parentNode) return;
      if (hit('.spe-card')) open(row);
      else if (hit('.spe-x') || hit('.spe-cdrop')) drop(row, true);
      else if (hit('.spe-cdone')) close(row, true);
    });
    ed.addEventListener('keydown', function (e) {
      var row = e.target.closest && e.target.closest('.spe-credit.open');
      if (!row || e.isComposing) return;
      if (e.key === 'Escape') {
        var box = row.querySelector('.spe-newname');
        if (!box.hidden) box.value = ''; // not that name after all
        e.preventDefault(); e.stopPropagation();
        close(row, true);
      } else if (e.key === 'Enter' && e.target.tagName === 'INPUT') { // never sends the form
        e.preventDefault();
        close(row, true);
      }
    });
    ed.addEventListener('change', function (e) {
      var t = e.target, row = t.closest && t.closest('.spe-credit');
      if (!row) return;
      if (t.classList.contains('spe-pick')) {
        if (t.value === '__new') { // the name it had stays until the new one is typed
          var box = row.querySelector('.spe-newname');
          t.hidden = true; box.hidden = false; box.focus();
        } else if (t.value === '') { // somebody is never changed to nobody: Remove does that
          showName(row);
        } else if (t.value !== nameOf(row)) {
          setPerson(row, t.value);
          showName(row);
          row.querySelector('.spe-cdrop').textContent = nameOf(row) === '' ? 'Cancel' : 'Remove';
        }
      } else if (t.classList.contains('spe-newname')) {
        takeTyped(row);
      } else if (/\[share\]$/.test(t.name || '') && number(t.value) !== t.value) {
        t.value = number(t.value);
        people(t);
      }
    });
    ed.addEventListener('input', function (e) { // a share somebody typed is theirs: the group is not divided again
      var t = e.target, row = t.closest && t.closest('.spe-credit');
      if (row && /\[share\]$/.test(t.name || '')) group(row).setAttribute('data-manual', '1');
    });
    /* Leaving the page in the middle of choosing or typing a name: it counts, and goes with the last save. */
    if (win.spePeopleLeave) win.removeEventListener('pagehide', win.spePeopleLeave, true); // the last work's, when the page changed in place
    win.spePeopleLeave = function () { all(ed, '.spe-credit.open').forEach(function (r) { takeTyped(r); takeShown(r); }); };
    win.addEventListener('pagehide', win.spePeopleLeave, true);
    return { open: open, close: close };
  }

  var api = { start: start, even: even, isEven: isEven, initials: initials, number: number };
  if (typeof module === 'object' && module.exports) { module.exports = api; return; }
  if (!root || !root.document) return;
  var ed = root.document.getElementById('spe'), data = root.document.getElementById('spe-people-map');
  if (!ed || !data) return;
  var map = {};
  try { map = JSON.parse(data.textContent) || {}; } catch (e) {}
  start(ed, map);
})(typeof window !== 'undefined' ? window : null);
