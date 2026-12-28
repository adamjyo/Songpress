/* The Release section of a version: marking it co-published or an outside cover, the buttons that open who owns the recording, the
   license and when it ends, and typing an artist who is not in the list. Only what is there and the buttons show; nothing is ever a blank field.
   The publishers are cards like the ones under Publishing (editor-people.js). Everything is in the form and saves with the rest.
   Inlined by Songpress_Editor::deal_script() after the editor; it listens on the box itself, which is new each time the page changes. */
(function (doc, win) {
  'use strict';
  var box = doc.querySelector('.spe-vdeal'), sel = doc.getElementById('spe-artist');
  function all(q) { return [].slice.call(box.querySelectorAll(q)); }
  function tell(el) { el.dispatchEvent(new win.Event('change', { bubbles: true })); } // saved with the rest

  if (box) {
    var pubs = box.querySelector('.spe-group');
    function chip(k) { return box.querySelector('.spe-vkind[data-kind=' + k + ']'); }
    function is(k) { return !chip(k).querySelector('input').disabled; }
    /* The publishers show on a marked version, or while there is one. A cover also offers the owner and the license, and a license its end date; one that is filled in always shows. */
    function vfield(k) { return box.querySelector('.spe-vfield[data-field=' + k + ']'); }
    var show = function () {
      pubs.hidden = !is('copub') && !is('cover') && !pubs.querySelector('.spe-credit');
      all('.spe-vopen').forEach(function (b) {
        var k = b.getAttribute('data-field');
        b.hidden = !vfield(k).hidden || (k === 'license_end' ? vfield('license_info').hidden : !is('cover'));
      });
    };
    var mark = function (k, on) {
      var c = chip(k), add = box.querySelector('.spe-von[data-kind=' + k + ']');
      c.querySelector('input').disabled = !on;
      c.hidden = !on;
      add.hidden = on;
      show();
      tell(box);
      (on ? c.querySelector('.spe-voff') : add).focus();
    };
    box.addEventListener('click', function (e) {
      var on = e.target.closest('.spe-von'), off = e.target.closest('.spe-voff'), field = e.target.closest('.spe-vopen'), f;
      if (on) mark(on.getAttribute('data-kind'), true);
      else if (off) mark(off.closest('.spe-vkind').getAttribute('data-kind'), false);
      else if (field) {
        f = vfield(field.getAttribute('data-field'));
        f.hidden = false;
        show();
        f.querySelector('input').focus();
      }
    });
    box.addEventListener('change', function (e) { // "Ends in 12 days" was about the date before this one
      var n = e.target.name === 'license_end' && vfield('license_end').querySelector('.spe-lnote');
      if (n) n.hidden = true;
    });
    box.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.isComposing && e.target.closest('.spe-vfield')) e.preventDefault(); }); // never sends the form
    box.addEventListener('spe:people', show); // the last publisher was taken off
  }

  /* An artist who is not in the list: the name counts once it is finished, so half a name is never saved. */
  var typed = sel && sel.parentNode.querySelector('.spe-newartist');
  if (!typed) return;
  var had = sel.value;
  function back(name) {
    if (typed.hidden) return;
    var np = doc.defaultView && doc.defaultView.SPNotPeople, tool = !!(np && np.is(name)); // Suno is no artist: the one that was there stays, and a note says so
    if (tool) name = '';
    if (np) np.say(typed, tool);
    typed.hidden = true;
    sel.hidden = false;
    if (name) {
      var o = [].filter.call(sel.options, function (x) { return x.value !== '__new' && x.value.toLowerCase() === name.toLowerCase(); })[0];
      if (!o) { o = doc.createElement('option'); o.value = name; o.textContent = name; sel.insertBefore(o, sel.lastElementChild); }
      had = o.value;
    }
    sel.value = had;
    typed.value = '';
    if (name) tell(sel);
  }
  sel.addEventListener('change', function (e) {
    var np = doc.defaultView && doc.defaultView.SPNotPeople;
    if (np) np.say(typed, false); // read by now
    if (sel.value !== '__new') { had = sel.value; return; }
    e.stopPropagation(); // not an artist: nothing to save yet
    sel.value = had;
    sel.hidden = true;
    typed.hidden = false;
    typed.focus();
  });
  typed.addEventListener('change', function (e) { e.stopPropagation(); back(typed.value.trim()); });
  typed.addEventListener('blur', function () { back(typed.value.trim()); });
  typed.addEventListener('keydown', function (e) {
    if (e.isComposing || (e.key !== 'Enter' && e.key !== 'Escape')) return;
    e.preventDefault(); // Enter never sends the form
    e.stopPropagation();
    back(e.key === 'Enter' ? typed.value.trim() : '');
    sel.focus();
  });
})(document, window);
