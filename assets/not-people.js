/* Says so when the name of a tool (Suno) is typed where a person or a company goes. The pattern comes from Songpress_NotPeople, which
   refuses it on the server too. Works for boxes added later: it listens on the page. */
(function (root) {
  'use strict';
  function make(cfg) {
    var re = new RegExp(cfg.pattern, 'i');
    function is(name) {
      return re.test(String(name == null ? '' : name).replace(/[™®©"“”]+/g, '').replace(/\s+/g, ' ').replace(/^[ '.,;]+|[ '.,;]+$/g, ''));
    }
    /* The note stands right after the box, or is taken away again. */
    function say(box, on) {
      var n = box.nextElementSibling;
      if (n && !n.classList.contains('sp-notperson')) n = null;
      if (!on) { if (n) n.parentNode.removeChild(n); return; }
      if (n) return;
      n = box.ownerDocument.createElement('small');
      n.className = 'sp-notperson';
      n.setAttribute('role', 'status');
      n.textContent = cfg.note;
      box.parentNode.insertBefore(n, box.nextSibling);
    }
    return { is: is, say: say, note: cfg.note };
  }
  if (typeof module === 'object' && module.exports) { module.exports = { make: make }; return; }
  if (!root || !root.document || !root.SPNotPeopleCfg) return;
  var first = !root.SPNotPeople, api = root.SPNotPeople = make(root.SPNotPeopleCfg);
  if (first) root.document.addEventListener('input', function (e) { // once, also when the page changes in place
    if (e.target.hasAttribute && e.target.hasAttribute('data-sp-notpeople')) root.SPNotPeople.say(e.target, root.SPNotPeople.is(e.target.value));
  });
})(typeof window !== 'undefined' ? window : null);
