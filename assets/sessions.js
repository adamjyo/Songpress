/* SongPress live writing session: lyrics, notes and chat that everyone in the session sees change within about a
   second, and who has it open. Asks the server for changes every C.every ms. Lyrics are sent with the revision
   they were based on; when someone else saved first, the two versions are merged (session-merge.js) and sent again. */
(function () {
  'use strict';
  var C = window.SP_SS, M = window.SPMerge;
  if (!C || !M) return;
  var I = C.i || {};
  var $ = function (id) { return document.getElementById(id); };
  var ta = $('spl-lyrics'), log = $('spl-log'), state = $('spl-state'), msg = $('spl-msg');
  if (!ta || !log) return;

  var url = C.ajax, triedAlt = false;
  var rev = C.rev, base = ta.value;          // the lyrics as the server has them at rev
  var annBase = ta.value;                     // the lyrics when my last change was told to the chat
  var who = C.who || [], whoBase = who, prev = ta.value; // who wrote each character of ta.value, and of base
  var back = $('spl-back'), colorsOn = true;
  try { colorsOn = localStorage.getItem('sp_ss_colors') !== '0'; } catch (e) {}
  var since = 0, people = [], typedAt = 0, chatAt = 0, sending = false, again = false, pushT = 0, annT = 0, pulling = false, fails = 0;
  var fieldT = {}, fieldDirty = {};
  var quiet = false;
  try { quiet = localStorage.getItem('sp_ss_quiet') === '1'; } catch (e) {}

  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; }
  function say(t, bad) { if (!state) return; state.textContent = t || ''; state.classList.toggle('bad', !!bad); }

  function post(data) {
    var body = new URLSearchParams();
    body.set('action', 'songpress_session_live');
    body.set('n', C.n);
    body.set('id', String(C.id));
    Object.keys(data).forEach(function (k) { body.set(k, data[k] == null ? '' : String(data[k])); });
    return fetch(url, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) {
      return r.text().then(function (t) {
        var j = null;
        try { j = JSON.parse(t); } catch (e) {}
        if (!j) {
          if (!triedAlt && C.alt && (r.status === 403 || r.status === 404 || r.status === 400)) { // admin-ajax.php blocked here: use admin-post.php
            triedAlt = true; url = C.alt; return post(data);
          }
          throw new Error('bad reply');
        }
        if (j.reload) say(j.error || '', true);
        return j;
      });
    });
  }

  /* ---------- lyrics ---------- */

  /* The colored copy of the lyrics behind the (see-through) text box, and the box grown to fit them. */
  function paint() {
    if (!back) return;
    var ink = $('spl-ink');
    if (ink) ink.classList.toggle('on', colorsOn);
    back.textContent = '';
    if (colorsOn) {
      var text = ta.value, at = 0;
      (who.length ? who : [[text.length, '']]).forEach(function (r) {
        if (at >= text.length) return;
        var part = text.slice(at, at + r[0]);
        at += r[0];
        var c = M.color(r[1]);
        if (c) { var sp = el('span', '', part); sp.style.color = c; back.appendChild(sp); }
        else back.appendChild(document.createTextNode(part));
      });
      if (at < text.length) back.appendChild(document.createTextNode(text.slice(at)));
      back.appendChild(document.createTextNode('\n\u200b'));
    }
    ta.style.height = 'auto';
    ta.style.height = Math.max(ta.scrollHeight + 2, 320) + 'px';
  }
  var cbox = $('spl-colors');
  if (cbox) {
    cbox.checked = colorsOn;
    cbox.addEventListener('change', function () { colorsOn = cbox.checked; try { localStorage.setItem('sp_ss_colors', colorsOn ? '1' : '0'); } catch (e) {} paint(); });
  }

  function setLyrics(text) {
    if (ta.value === text) return;
    var mine = document.activeElement === ta, a = ta.selectionStart, b = ta.selectionEnd, top = ta.scrollTop, old = ta.value;
    ta.value = text;
    prev = text;
    if (mine) {
      ta.selectionStart = M.caret(old, text, a);
      ta.selectionEnd = M.caret(old, text, b);
    }
    ta.scrollTop = top;
    paint();
  }

  /* Someone else's lyrics arrived (at revision r): keep any typing of mine that the server has not got yet. */
  function remote(text, r, runs) {
    var local = ta.value;
    var merged = local === base ? text : M.merge3(base, local, text);
    annBase = M.merge3(base, annBase, text);
    base = text; rev = r; whoBase = runs || [];
    who = M.edit(whoBase, text, merged, C.key);
    if (ta.value === merged) paint();
    setLyrics(merged);
    if (merged !== text) { if (local !== base) say(I.merged || ''); push(); }
  }

  function push() {
    if (pushT) { clearTimeout(pushT); pushT = 0; }
    if (sending) { again = true; return; }
    var sent = ta.value, sentWho = who;
    if (sent === base) return;
    sending = true; again = false;
    say(I.saving);
    post({ op: 'lyrics', rev: rev, text: sent, who: JSON.stringify(sentWho) }).then(function (j) {
      sending = false;
      if (j.ok) { base = sent; whoBase = sentWho; rev = j.rev; fails = 0; say(I.saved); }
      else if (j.conflict) { remote(j.lyrics, j.rev, j.who); }
      else if (j.error) { say(j.error, true); }
      if (again || ta.value !== base) schedule(150);
    }).catch(function () {
      sending = false; fails++;
      say(I.offline, true);
      schedule(Math.min(10000, 1000 * fails));
    });
  }
  function schedule(ms) { if (pushT) clearTimeout(pushT); pushT = setTimeout(push, ms); }

  /* Tell the chat what I changed, once I have stopped typing for a moment. */
  function announce() {
    annT = 0;
    var ds = M.changed(annBase, ta.value, 3);
    annBase = ta.value;
    ds.forEach(function (d) { post({ op: 'chat', kind: 'lyric', from: d.from, to: d.to }).then(pullSoon).catch(function () {}); });
  }

  ta.addEventListener('input', function () {
    who = M.edit(who, prev, ta.value, C.key);
    prev = ta.value;
    paint();
    typedAt = Date.now();
    schedule(400);
    if (annT) clearTimeout(annT);
    annT = setTimeout(announce, 4000);
  });
  ta.addEventListener('blur', function () { if (ta.value !== base) push(); });

  /* ---------- other fields ---------- */

  var fields = document.querySelectorAll('#spl [data-f], #spl-title');
  function fieldName(f) { return f.id === 'spl-title' ? 'title' : f.getAttribute('data-f'); }
  function sendField(f) {
    var name = fieldName(f);
    fieldT[name] = 0;
    say(I.saving);
    post({ op: 'field', name: name, value: f.value }).then(function (j) {
      fieldDirty[name] = false;
      say(j.ok ? I.saved : (j.error || ''), !j.ok);
      if (name === 'audio_url') showAudio(f.value);
    }).catch(function () { say(I.offline, true); fieldT[name] = setTimeout(function () { sendField(f); }, 3000); });
  }
  Array.prototype.forEach.call(fields, function (f) {
    if (f.readOnly) return;
    var ev = f.tagName === 'TEXTAREA' || f.type === 'text' || f.type === 'url' || !f.type || f.type === 'search' ? 'input' : 'change';
    f.addEventListener(ev, function () {
      var name = fieldName(f);
      fieldDirty[name] = true;
      if (fieldT[name]) clearTimeout(fieldT[name]);
      fieldT[name] = setTimeout(function () { sendField(f); }, name === 'serial' || name === 'audio_url' ? 900 : 600);
    });
  });
  function applyFields(v) {
    Array.prototype.forEach.call(fields, function (f) {
      var name = fieldName(f);
      if (!(name in v) || fieldDirty[name] || document.activeElement === f) return;
      if (f.value !== v[name]) {
        f.value = v[name];
        if (name === 'audio_url') showAudio(v[name]);
      }
    });
  }
  function showAudio(u) {
    var a = $('spl-player');
    if (!a) return;
    if (!u) { a.hidden = true; a.removeAttribute('src'); return; }
    if (a.getAttribute('src') !== u) { a.setAttribute('src', u); }
    a.hidden = false;
  }

  /* ---------- chat ---------- */

  function hhmm(at) { var m = /\s(\d{1,2}:\d{2})/.exec(at || ''); return m ? m[1] : ''; }
  function addChat(m) {
    if (log.querySelector('[data-id="' + m.id + '"]')) return;
    var empty = log.querySelector('.spl-empty');
    if (empty) empty.remove();
    var line = el('div', 'spl-line' + (m.mine ? ' me' : '') + (m.kind !== 'text' ? ' small k-' + m.kind : ''));
    line.setAttribute('data-id', String(m.id));
    var head = el('div', 'spl-who');
    var nb = el('b', '', m.who || '?');
    if (M.color(m.key)) nb.style.color = M.color(m.key);
    head.appendChild(nb);
    head.appendChild(el('small', '', hhmm(m.at)));
    line.appendChild(head);
    if (m.kind === 'lyric') {
      var p = el('p');
      if (!m.from) { p.appendChild(document.createTextNode(I.added + ' ')); p.appendChild(el('q', '', m.to)); }
      else if (!m.to) { p.appendChild(document.createTextNode(I.removed + ' ')); p.appendChild(el('q', '', m.from)); }
      else { p.appendChild(document.createTextNode(I.changed + ' ')); p.appendChild(el('q', '', m.from)); p.appendChild(document.createTextNode(' ' + I.to + ' ')); p.appendChild(el('q', '', m.to)); }
      line.appendChild(p);
    } else if (m.kind === 'work') {
      var wp = el('p');
      wp.appendChild(document.createTextNode((m['new'] ? I.madework : I.updwork) + ' '));
      wp.appendChild(el('b', '', m.body));
      line.appendChild(wp);
    } else if (m.kind === 'take') {
      var tp = el('p');
      tp.appendChild(document.createTextNode(I.recorded + ' '));
      tp.appendChild(el('b', '', m.body));
      line.appendChild(tp);
    } else {
      line.appendChild(el('p', '', m.body));
    }
    if (m.audio) { var au = el('audio'); au.controls = true; au.preload = 'none'; au.setAttribute('playsinline', ''); au.src = m.audio; line.appendChild(au); }
    var atEnd = log.scrollHeight - log.scrollTop - log.clientHeight < 40;
    log.appendChild(line);
    if (atEnd || m.mine) log.scrollTop = log.scrollHeight;
  }
  function paintQuiet() { log.classList.toggle('quiet', quiet); var q = $('spl-quiet'); if (q) q.checked = quiet; }
  var qbox = $('spl-quiet');
  if (qbox) qbox.addEventListener('change', function () { quiet = qbox.checked; try { localStorage.setItem('sp_ss_quiet', quiet ? '1' : '0'); } catch (e) {} paintQuiet(); });
  paintQuiet();

  function sendChat() {
    var t = msg.value.trim();
    if (!t) return;
    msg.value = '';
    post({ op: 'chat', body: t }).then(function (j) {
      if (!j.ok) { msg.value = t; say(j.error || '', true); }
      pullSoon();
    }).catch(function () { msg.value = t; say(I.offline, true); });
  }
  $('spl-say').addEventListener('submit', function (e) { e.preventDefault(); sendChat(); });
  msg.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); sendChat(); } });
  msg.addEventListener('input', function () { chatAt = Date.now(); });

  /* ---------- here now ---------- */

  function paintHere(list) {
    var box = $('spl-here');
    if (!box) return;
    box.textContent = '';
    box.appendChild(el('span', 'spl-here-lab', I.here));
    list.forEach(function (h) {
      var chip = el('span', 'spl-chip' + (h.doing ? ' busy' : ''));
      var dot = el('i', 'dot');
      if (M.color(h.key)) dot.style.background = M.color(h.key);
      chip.appendChild(dot);
      chip.appendChild(document.createTextNode(h.name + (h.me ? ' (' + I.you + ')' : '')));
      if (h.doing) chip.appendChild(el('small', '', h.doing === 'lyrics' ? I.typing : (h.doing === 'recording' ? I.recording : I.chatting)));
      box.appendChild(chip);
    });
  }

  /* ---------- people ---------- */

  var peopleBox = $('spl-people'), peopleEdit = false, peopleT = 0;
  function paintPeople() {
    if (!peopleBox || (peopleEdit && peopleBox.contains(document.activeElement))) return;
    peopleBox.textContent = '';
    if (!people.length) { peopleBox.appendChild(el('p', 'spe-help', I.nobody)); return; }
    var tbl = el('table', 'spl-ptable'), tb = el('tbody'), total = 0;
    var hr = el('tr');
    [I.name, I.ipi, I.share, ''].forEach(function (h) { hr.appendChild(el('th', '', h)); });
    var th = el('thead'); th.appendChild(hr); tbl.appendChild(th);
    people.forEach(function (p, i) {
      total += parseFloat(p.share) || 0;
      var tr = el('tr');
      var nm = el('td');
      var sw = el('i', 'spl-sw'); sw.style.background = M.color(p.key || M.key(p.name)) || 'transparent';
      nm.appendChild(sw);
      nm.appendChild(el('span', '', p.name));
      nm.appendChild(el('small', 'spl-login', p.uid ? I.login : I.nologin));
      tr.appendChild(nm);
      ['ipi', 'share'].forEach(function (k) {
        var td = el('td');
        if (C.full) {
          var inp = el('input'); inp.value = p[k] || ''; inp.size = k === 'share' ? 4 : 11; inp.setAttribute('aria-label', (k === 'share' ? I.share : I.ipi) + ': ' + p.name);
          if (k === 'share') inp.inputMode = 'decimal';
          inp.addEventListener('input', function () { p[k] = inp.value; peopleEdit = true; savePeopleSoon(); });
          td.appendChild(inp);
        } else td.textContent = p[k] || '';
        tr.appendChild(td);
      });
      var act = el('td');
      if (C.full) {
        var rm = el('button', 'spe-btn spl-rm', '×'); rm.type = 'button'; rm.title = I.remove + ' ' + p.name; rm.setAttribute('aria-label', rm.title);
        rm.addEventListener('click', function () { people.splice(i, 1); savePeople(); paintPeople(); });
        act.appendChild(rm);
      }
      tr.appendChild(act);
      tb.appendChild(tr);
    });
    tbl.appendChild(tb);
    peopleBox.appendChild(tbl);
    if (total) peopleBox.appendChild(el('p', 'spe-help' + (Math.abs(total - 100) > 0.01 ? ' spl-warn' : ''), I.total.replace('%s', String(Math.round(total * 100) / 100)).replace('%%', '%')));
    paintPick();
  }
  function savePeopleSoon() { if (peopleT) clearTimeout(peopleT); peopleT = setTimeout(savePeople, 800); }
  function savePeople() {
    if (peopleT) { clearTimeout(peopleT); peopleT = 0; }
    say(I.saving);
    post({ op: 'people', people: JSON.stringify(people) }).then(function (j) {
      peopleEdit = false;
      if (j.ok) { people = j.people; say(I.saved); paintPeople(); } else say(j.error || '', true);
    }).catch(function () { say(I.offline, true); });
  }
  function paintPick() {
    var pick = $('spl-pick');
    if (!pick) return;
    var keep = pick.value;
    while (pick.options.length > 1) pick.remove(1);
    (C.users || []).forEach(function (u) {
      if (people.some(function (p) { return p.uid === u.uid || p.name.toLowerCase() === u.name.toLowerCase(); })) return;
      var o = el('option', '', u.name); o.value = String(u.uid); pick.appendChild(o);
    });
    pick.value = keep;
  }
  var addBtn = $('spl-add');
  if (addBtn) addBtn.addEventListener('click', function () {
    var pick = $('spl-pick'), nm = $('spl-addname');
    if (pick.value) {
      var u = (C.users || []).filter(function (x) { return String(x.uid) === pick.value; })[0];
      if (u) people.push({ name: u.name, ipi: '', share: '', uid: u.uid });
      pick.value = '';
    } else if (nm.value.trim()) {
      people.push({ name: nm.value.trim(), ipi: '', share: '', uid: 0 });
      nm.value = '';
    } else return;
    savePeople(); paintPeople();
  });

  function link(fresh) {
    post({ op: 'link', fresh: fresh ? 1 : '' }).then(function (j) {
      if (!j.ok) { say(j.error || '', true); return; }
      var done = function () { say(I.copied); };
      if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(j.url).then(done, function () { window.prompt(I.copy, j.url); });
      else window.prompt(I.copy, j.url);
    }).catch(function () { say(I.offline, true); });
  }
  var sh = $('spl-share'), re = $('spl-reshare');
  if (sh) sh.addEventListener('click', function () { link(false); });
  if (re) re.addEventListener('click', function () { if (window.confirm(I.renew)) link(true); });

  /* ---------- the loop ---------- */

  var soon = 0;
  function pullSoon() { if (soon) clearTimeout(soon); soon = setTimeout(pull, 120); }
  function pull() {
    if (pulling) return;
    pulling = true;
    var now = Date.now();
    var doing = window.SPRec && window.SPRec.busy() ? 'recording' : (now - typedAt < 3000 ? 'lyrics' : (now - chatAt < 3000 ? 'chat' : ''));
    post({ op: 'pull', since: since, rev: rev, doing: doing }).then(function (j) {
      pulling = false;
      if (!j.ok) return;
      if (state && state.classList.contains('bad') && state.textContent === I.offline) say('');
      if (typeof j.lyrics === 'string' && j.rev > rev && !sending) remote(j.lyrics, j.rev, j.who); // an older reply that crossed my save is ignored
      applyFields(j.fields || {});
      (j.chat || []).forEach(function (m) { addChat(m); if (m.id > since) since = m.id; });
      if (!since && !log.children.length) log.appendChild(el('p', 'spl-empty spe-help', I.nochat));
      paintHere(j.here || []);
      others = (j.here || []).length > 1;
      if (window.SPRec && window.SPRec.sync) window.SPRec.sync(j);
      if (!peopleEdit && JSON.stringify(j.people) !== JSON.stringify(people)) { people = j.people || []; paintPeople(); }
    }).catch(function () { pulling = false; });
  }

  /* ---------- make it a work ---------- */

  var wb = $('spl-work');
  if (wb) wb.addEventListener('click', function () {
    var ser = wb.getAttribute('data-serial');
    if (!window.confirm(ser ? I.askupd.replace('%s', ser) : I.askwork)) return;
    if (ta.value !== base) push();
    wb.disabled = true;
    say(I.saving);
    setTimeout(function () { // after the lyrics have gone
      post({ op: 'work' }).then(function (j) {
        wb.disabled = false;
        if (!j.ok) { say(j.error || '', true); return; }
        say((j['new'] ? I.workmade : I.workupd).replace('%s', j.serial));
        var a = el('a', 'spl-worklink', I.openwork);
        a.href = j.url;
        if (state) state.appendChild(document.createTextNode(' ')), state.appendChild(a);
        wb.setAttribute('data-serial', j.serial);
        wb.textContent = I.updbtn.replace('%s', j.serial);
        if (sp) sp.hidden = false;
        pullSoon();
      }).catch(function () { wb.disabled = false; say(I.offline, true); });
    }, ta.value !== base ? 900 : 0);
  });

  /* ---------- the split sheet: a signing link for each writer on the work ---------- */

  var sp = $('spl-split');
  if (sp) sp.addEventListener('click', function () {
    sp.disabled = true;
    post({ op: 'split' }).then(function (j) {
      sp.disabled = false;
      if (!j.ok) { say(j.error || '', true); return; }
      var old = $('spl-splitbox'); if (old) old.remove();
      var box = el('div', 'spl-splitbox'); box.id = 'spl-splitbox';
      box.appendChild(el('p', 'spl-splith', (I.splith || '%s').replace('%s', j.serial)));
      (j.signers || []).forEach(function (g) {
        var row = el('div', 'spl-signer');
        row.appendChild(el('b', '', g.name + (g.share ? ' ' + g.share + '%' : '')));
        if (g.signed) row.appendChild(el('span', 'spl-signed', I.signed));
        var b = el('button', 'spd-btn', I.copylink); b.type = 'button';
        b.addEventListener('click', function () {
          var ok = function () { b.textContent = I.copied1; };
          if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(g.url).then(ok, function () { window.prompt(I.copy, g.url); });
          else window.prompt(I.copy, g.url);
        });
        row.appendChild(b);
        box.appendChild(row);
      });
      var x = el('button', 'spd-btn quiet', I.close); x.type = 'button'; x.addEventListener('click', function () { box.remove(); });
      box.appendChild(x);
      var bar = sp.closest('.spd-bar'); bar.parentNode.insertBefore(box, bar.nextSibling);
    }).catch(function () { sp.disabled = false; say(I.offline, true); });
  });

  /* ---------- the side panel's tabs: lyrics, chat, the session; new messages counted on Chat while it is hidden ---------- */

  var tabs = document.querySelectorAll('.spd-tab'), unread = $('spd-unread'), nUnread = 0, seen = false;
  function showTab(k) {
    Array.prototype.forEach.call(tabs, function (b) { var on = b.getAttribute('data-tab') === k; b.classList.toggle('on', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
    Array.prototype.forEach.call(document.querySelectorAll('.spd-pane'), function (p) { var on = p.getAttribute('data-pane') === k; p.hidden = !on; p.classList.toggle('on', on); });
    if (k === 'chat') { nUnread = 0; if (unread) unread.hidden = true; log.scrollTop = log.scrollHeight; }
    if (k === 'lyrics') paint();
    try { localStorage.setItem('sp_daw_tab', k); } catch (e) {}
  }
  Array.prototype.forEach.call(tabs, function (b) { b.addEventListener('click', function () { showTab(b.getAttribute('data-tab')); }); });
  if (tabs.length && window.MutationObserver) {
    new MutationObserver(function (ms) {
      var chatPane = log.closest('.spd-pane');
      if (!seen || !chatPane || !chatPane.hidden) return;
      ms.forEach(function (m) { Array.prototype.forEach.call(m.addedNodes, function (n) { if (n.nodeType === 1 && !n.classList.contains('spl-empty')) nUnread++; }); });
      if (unread && nUnread) { unread.textContent = String(nUnread); unread.hidden = false; }
    }).observe(log, { childList: true });
    setTimeout(function () { seen = true; }, 2500); // the history that loads first is not new
    try { var t0 = localStorage.getItem('sp_daw_tab'); if (t0 && t0 !== 'lyrics' && document.querySelector('[data-tab="' + t0 + '"]')) showTab(t0); } catch (e) {}
  }

  window.SPLive = { post: post, pullSoon: pullSoon, say: say };

  // Every request loads the whole site, so ask quickly only when it matters: someone else is here, or you are busy.
  // Alone and idle, the page asks every few seconds instead (it still shows anyone who joins within that time).
  var fast = C.every || 1200, slow = C.idle || 5000, others = false, actAt = Date.now();
  ['keydown', 'pointerdown', 'input'].forEach(function (ev) { document.addEventListener(ev, function () { actAt = Date.now(); }, { passive: true, capture: true }); });
  function nextWait() {
    var busy = Date.now() - actAt < 30000 || (window.SPRec && window.SPRec.busy && window.SPRec.busy());
    return others || busy ? fast : slow;
  }
  var timer = 0;
  function tick() { if (!document.hidden) pull(); timer = setTimeout(tick, nextWait()); }
  timer = setTimeout(tick, fast);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { actAt = Date.now(); pull(); } });
  window.addEventListener('beforeunload', function (e) {
    if (ta.value !== base) { push(); e.preventDefault(); e.returnValue = ''; }
  });
  window.addEventListener('resize', paint);
  paint();
  pull();
  void timer;
})();
