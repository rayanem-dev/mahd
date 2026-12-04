/* Comportements d'interface déclarés par attributs data-* (la politique de contenu interdit les gestionnaires onclick="" en ligne).
   data-autosubmit · data-confirm="texte" · data-print · data-select · data-nav-toggle · data-copy="texte" data-copied="message" · data-goto + data-goto-value (liste déroulante qui ouvre une page) · data-req-unless
   data-invert="sélecteur" · data-color-to="id" · data-geo-to="id" data-geo-denied="message" */
(function () {
  'use strict';
  var d = document;
  function closest(el, sel) { return el && el.closest ? el.closest(sel) : null; }
  d.addEventListener('change', function (e) {
    var t = e.target;
    if (t.hasAttribute && t.hasAttribute('data-autosubmit') && t.form) t.form.submit();
    if (t.hasAttribute && t.hasAttribute('data-fn-perms')) {   // fonction choisie : pré-coche ses droits (modifiables ensuite)
      var o = t.options[t.selectedIndex], l = (o.getAttribute('data-perms') || '').split(',');
      d.querySelectorAll('input[name="perms[]"]').forEach(function (c) { c.checked = l.indexOf(c.value) >= 0; });
      var ed = d.getElementById('is_educator'); if (ed) ed.checked = o.getAttribute('data-educator') === '1';
    }
    if (t.getAttribute && t.getAttribute('data-color-to')) { var c = d.getElementById(t.getAttribute('data-color-to')); if (c) c.value = t.value; }
  });
  /* data-req-unless=".sel" : choisir un parent existant rend la saisie d'un nouveau facultative */
  d.addEventListener('change', function (e) {
    var t = e.target; if (!t.getAttribute) return;
    if (t.hasAttribute('data-goto') && t.value === t.getAttribute('data-goto-value')) { window.location.href = t.getAttribute('data-goto'); return; } var sel = t.getAttribute('data-req-unless'); if (!sel || !t.form) return;
    [].forEach.call(t.form.querySelectorAll(sel), function (i) { i.required = !t.value; });
  });
  d.addEventListener('submit', function (e) {
    var f = e.target, m = f.getAttribute && f.getAttribute('data-confirm');
    if (m && !window.confirm(m)) e.preventDefault();
  }, true);
  d.addEventListener('click', function (e) {
    var el = closest(e.target, '[data-confirm],[data-print],[data-select],[data-nav-toggle],[data-copy],[data-invert],[data-geo-to]');
    if (!el) return;
    var m = el.getAttribute('data-confirm');
    if (m && el.tagName !== 'FORM' && !window.confirm(m)) { e.preventDefault(); e.stopImmediatePropagation(); return; }
    if (el.hasAttribute('data-print')) window.print();
    if (el.hasAttribute('data-select') && el.select) el.select();
    if (el.hasAttribute('data-nav-toggle')) d.body.classList.toggle('nav-open');
    if (el.hasAttribute('data-copy') && navigator.clipboard) navigator.clipboard.writeText(el.getAttribute('data-copy')).then(function () { window.alert(el.getAttribute('data-copied') || ''); });
    var inv = el.getAttribute('data-invert');
    if (inv) d.querySelectorAll(inv).forEach(function (c) { c.checked = !c.checked; });
    var g = el.getAttribute('data-geo-to');
    if (g) {
      if (!navigator.geolocation) { window.alert(el.getAttribute('data-geo-denied') || ''); return; }
      el.disabled = true;
      navigator.geolocation.getCurrentPosition(function (p) {
        var i = d.getElementById(g); if (i) i.value = p.coords.latitude.toFixed(6) + ', ' + p.coords.longitude.toFixed(6); el.disabled = false;
      }, function () { el.disabled = false; window.alert(el.getAttribute('data-geo-denied') || ''); }, { enableHighAccuracy: true, timeout: 15000 });
    }
  });
})();
