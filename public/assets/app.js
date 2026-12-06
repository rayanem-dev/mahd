// Modèles de messages : remplit le textarea
(function () {
  var kind = document.getElementById('kind'), body = document.getElementById('body');
  if (kind && body) kind.addEventListener('change', function () {
    var o = kind.options[kind.selectedIndex];
    if (o.dataset.body) body.value = o.dataset.body;
  });
})();

// Scan caméra (navigateurs compatibles BarcodeDetector). Un lecteur USB, qui "tape" le code, fonctionne sans cela.
(function () {
  var btn = document.getElementById('cam'), vid = document.getElementById('vid'), input = document.getElementById('code');
  if (!btn) return;
  if (!('BarcodeDetector' in window)) { btn.style.display = 'none'; return; }
  btn.addEventListener('click', async function () {
    try {
      var stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
      vid.srcObject = stream; vid.hidden = false; await vid.play();
      var det = new BarcodeDetector({ formats: ['qr_code', 'code_128', 'ean_13'] });
      var timer = setInterval(async function () {
        var found = await det.detect(vid).catch(function () { return []; });
        if (found.length) {
          clearInterval(timer);
          stream.getTracks().forEach(function (t) { t.stop(); });
          input.value = found[0].rawValue;
          input.form.submit();
        }
      }, 300);
    } catch (e) {
      var L = (document.documentElement.lang || 'fr').slice(0, 2), M = {
        fr: { deny: "La caméra est bloquée pour ce site. Appuyez sur le cadenas (ou ⋮ → Paramètres du site) à côté de l'adresse, autorisez « Caméra », puis rechargez la page. Vous pouvez aussi saisir le code à la main.", none: "Aucune caméra trouvée sur cet appareil. Saisissez le code à la main.", other: "Impossible d'ouvrir la caméra : " },
        ar: { deny: "الكاميرا محظورة لهذا الموقع. اضغط على القفل (أو ⋮ ← إعدادات الموقع) بجانب العنوان، واسمح بـ«الكاميرا» ثم أعد تحميل الصفحة. يمكنك أيضا كتابة الرمز يدويا.", none: "لا توجد كاميرا في هذا الجهاز. اكتب الرمز يدويا.", other: "تعذّر فتح الكاميرا: " },
        en: { deny: "The camera is blocked for this site. Tap the padlock (or ⋮ → Site settings) next to the address, allow “Camera”, then reload the page. You can also type the code by hand.", none: "No camera found on this device. Type the code by hand.", other: "Could not open the camera: " } }[L] || {};
      var m = M.other || '';
      alert(e && e.name === 'NotAllowedError' ? M.deny : (e && e.name === 'NotFoundError' ? M.none : m + (e && e.message || '')));
    }
  });
})();

// Garder le champ de scan actif (lecteur USB)
(function () {
  var input = document.getElementById('code');
  if (input) document.addEventListener('click', function (e) {
    if (!/INPUT|SELECT|TEXTAREA|BUTTON|A/.test(e.target.tagName)) input.focus();
  });
})();

// Recherche instantanée et intelligente : accents / majuscules / voyelles arabes ignorés, mots dans n'importe quel ordre, début de mot,
// téléphone sans espaces, petite faute de frappe tolérée. <input data-live="sélecteur des éléments"> filtre au fil de la frappe ;
// <form data-live-fetch> recharge la zone #live-region par requête (listes paginées côté serveur). Sans JavaScript, les formulaires restent utilisables.
(function () {
  function norm(s) {
    s = String(s == null ? '' : s).toLowerCase();
    try { s = s.normalize('NFD'); } catch (e) {}
    return s.replace(/[̀-ًͯ-ٰٟـ]/g, '')
      .replace(/[أإآٱ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة/g, 'ه')
      .replace(/[٠-٩]/g, function (d) { return d.charCodeAt(0) - 1632; }).replace(/[۰-۹]/g, function (d) { return d.charCodeAt(0) - 1776; })
      .replace(/œ/g, 'oe').replace(/æ/g, 'ae').replace(/[^a-z0-9؀-ۿ@.+]+/g, ' ').replace(/\s+/g, ' ').trim();
  }
  function lev1(a, b) { // vrai si la distance d'édition est <= 1
    if (a === b) return true;
    var la = a.length, lb = b.length; if (Math.abs(la - lb) > 1) return false;
    var i = 0, j = 0, d = 0;
    while (i < la && j < lb) {
      if (a[i] === b[j]) { i++; j++; continue; }
      if (++d > 1) return false;
      if (la > lb) i++; else if (la < lb) j++; else { i++; j++; }
    }
    return d + (la - i) + (lb - j) <= 1;
  }
  var cache = new WeakMap();
  window.mahdSearch = { test: function (text, q) { var n = norm(text); var h = { t: n, d: String(text).replace(/[^\d]/g, ''), w: n.split(' ') }; var nq = norm(q); return !nq || match(h, nq.split(' ')); } };   // exposé pour les tests
  function hay(el) {
    var h = cache.get(el);
    if (h) return h;
    var c = el.cloneNode(true);
    [].forEach.call(c.querySelectorAll('form,select,option,script,style,button,input,textarea'), function (n) { n.remove(); });
    var raw = (c.textContent || '') + ' ' + (el.getAttribute('data-q') || '');
    var n = norm(raw);
    h = { t: n, d: raw.replace(/[^\d]/g, ''), w: n.split(' ') };
    cache.set(el, h);
    return h;
  }
  function match(h, tokens) {
    for (var i = 0; i < tokens.length; i++) {
      var k = tokens[i];
      if (h.t.indexOf(k) !== -1) continue;
      if (/^\d{3,}$/.test(k) && h.d.indexOf(k) !== -1) continue;
      if (k.length >= 4) {
        var ok = false;
        for (var j = 0; j < h.w.length && !ok; j++) ok = lev1(k, h.w[j].slice(0, k.length)) || lev1(k, h.w[j]);
        if (ok) continue;
      }
      return false;
    }
    return true;
  }
  function run(input) {
    var sel = input.getAttribute('data-live'), q = norm(input.value), tokens = q ? q.split(' ') : [];
    var items = [].filter.call(document.querySelectorAll(sel), function (el) { return !el.querySelector('th'); });
    var shown = 0, boxes = [];
    items.forEach(function (el) {
      var ok = !tokens.length || match(hay(el), tokens);
      el.hidden = !ok; if (ok) shown++;
      var box = el.closest('.card, table'); if (box && boxes.indexOf(box) === -1) boxes.push(box);
    });
    boxes.forEach(function (box) {
      var inner = items.filter(function (el) { return box === el || box.contains(el); });
      var any = inner.some(function (el) { return !el.hidden; });
      box.hidden = !any;
      var prev = box.previousElementSibling; if (prev && prev.classList.contains('group')) prev.hidden = !any;
    });
    var none = input._none;
    if (!none) {
      none = input._none = document.createElement('p'); none.className = 'muted live-none'; none.textContent = input.getAttribute('data-none') || '—';
      var host = input.closest('form') || input.parentNode; host.parentNode.insertBefore(none, host.nextSibling);
    }
    none.hidden = !(tokens.length && !shown && items.length);
  }
  function init(input) {
    var timer;
    input.addEventListener('input', function () {
      clearTimeout(timer); timer = setTimeout(function () { run(input); }, 60);
      var codes = input.getAttribute('data-codes');   // scan : un code exact valide l'arrivée sans appuyer sur Entrée
      if (codes) {
        try {
          var v = input.value.trim().toUpperCase();
          if (v.length >= 6 && JSON.parse(codes).indexOf(v) !== -1 && input.form && !input.form._sent) { input.form._sent = 1; input.form.submit(); }
        } catch (e) {}
      }
    });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !input.getAttribute('data-codes')) e.preventDefault(); });
    if (input.value) run(input);
  }
  [].forEach.call(document.querySelectorAll('input[data-live]'), init);

  // Listes paginées côté serveur : recharge #live-region sans recharger la page.
  [].forEach.call(document.querySelectorAll('form[data-live-fetch]'), function (form) {
    var timer, seq = 0;
    function go() {
      var u = form.action.split('?')[0] + '?' + new URLSearchParams(new FormData(form)).toString(), my = ++seq;
      fetch(u, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (html) {
        if (my !== seq) return;
        var doc = new DOMParser().parseFromString(html, 'text/html'), src = doc.getElementById('live-region'), dst = document.getElementById('live-region');
        if (src && dst) { dst.innerHTML = src.innerHTML; try { history.replaceState(null, '', u); } catch (e) {} }
      }).catch(function () {});
    }
    form.addEventListener('input', function (e) { clearTimeout(timer); timer = setTimeout(go, e.target.type === 'search' || e.target.type === 'text' ? 300 : 0); });
    form.addEventListener('change', function () { clearTimeout(timer); go(); });
    form.addEventListener('submit', function (e) { e.preventDefault(); go(); });
  });
})();

/* Onglets de la page Réglages : <div data-stabs><a data-tab="x"> ; panneaux [data-stab="x y"] (formulaire ou bloc) et [data-stab-in="x"] (sous-bloc d'un formulaire commun).
   Sans JavaScript chaque onglet reste un lien (?tab=x). Le champ caché [data-tabfield] garde l'onglet courant pour revenir dessus après l'enregistrement. */
(function () {
  var bar = document.querySelectorAll('[data-stabs]')[0]; if (!bar) return;
  function show(tab) {
    [].forEach.call(bar.querySelectorAll('a[data-tab]'), function (a) { a.classList.toggle('on', a.getAttribute('data-tab') === tab); });
    [].forEach.call(document.querySelectorAll('[data-stab]'), function (el) { el.hidden = el.getAttribute('data-stab').split(' ').indexOf(tab) < 0; });
    [].forEach.call(document.querySelectorAll('[data-stab-in]'), function (el) { el.hidden = el.getAttribute('data-stab-in') !== tab; });
    [].forEach.call(document.querySelectorAll('[data-tabfield]'), function (f) { f.value = tab; });
  }
  bar.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[data-tab]') : null; if (!a) return;
    e.preventDefault(); var t = a.getAttribute('data-tab'); show(t);
    if (history.replaceState) history.replaceState(null, '', a.getAttribute('href'));
  });
})();
