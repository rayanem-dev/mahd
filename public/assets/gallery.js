// Visionneuse de photos : <div data-gallery> contenant des <a data-full="grande" data-dl="téléchargement" data-cap="légende">. Précédent/suivant, balayage, télécharger, partager.
(function () {
  var L = (document.documentElement.lang || 'fr').slice(0, 2);
  var T = { fr: { dl: '⬇ Télécharger', sh: '↗ Partager', x: 'Fermer', cp: 'Lien copié' }, ar: { dl: '⬇ تنزيل', sh: '↗ مشاركة', x: 'إغلاق', cp: 'تم نسخ الرابط' }, en: { dl: '⬇ Download', sh: '↗ Share', x: 'Close', cp: 'Link copied' } }[L] || {};
  var box, img, items = [], i = 0, cap, bDl, bSh, x0 = null;
  function build() {
    box = document.createElement('div'); box.setAttribute('style', 'position:fixed;inset:0;background:#000d;z-index:9999;display:none;flex-direction:column;align-items:center;justify-content:center;padding:10px;touch-action:pan-y');
    box.innerHTML = '<button type="button" data-x style="position:absolute;top:10px;right:14px;font-size:28px;background:none;border:0;color:#fff;cursor:pointer" aria-label="' + T.x + '">✕</button>' +
      '<button type="button" data-p style="position:absolute;left:8px;top:50%;font-size:34px;background:#0006;border:0;color:#fff;border-radius:50%;width:44px;height:44px;cursor:pointer">‹</button>' +
      '<button type="button" data-n style="position:absolute;right:8px;top:50%;font-size:34px;background:#0006;border:0;color:#fff;border-radius:50%;width:44px;height:44px;cursor:pointer">›</button>' +
      '<img alt="" style="max-width:100%;max-height:78vh;border-radius:8px;object-fit:contain"><div data-c style="color:#fff;margin:8px;text-align:center;font-size:14px"></div>' +
      '<div style="display:flex;gap:10px"><a data-d class="btn" style="background:#fff;color:#1d2b3a;border-radius:99px;padding:9px 16px;text-decoration:none;font-weight:600">' + T.dl + '</a><button type="button" data-s class="btn" style="background:#25a35a;color:#fff;border:0;border-radius:99px;padding:9px 16px;font-weight:600;cursor:pointer">' + T.sh + '</button></div>';
    document.body.appendChild(box); img = box.querySelector('img'); cap = box.querySelector('[data-c]'); bDl = box.querySelector('[data-d]'); bSh = box.querySelector('[data-s]');
    box.addEventListener('click', function (e) { if (e.target === box || e.target.hasAttribute('data-x')) close(); else if (e.target.hasAttribute('data-p')) go(-1); else if (e.target.hasAttribute('data-n')) go(1); });
    box.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
    box.addEventListener('touchend', function (e) { if (x0 === null) return; var d = e.changedTouches[0].clientX - x0; x0 = null; if (Math.abs(d) > 50) go(d < 0 ? 1 : -1); });
    document.addEventListener('keydown', function (e) { if (box.style.display === 'none') return; if (e.key === 'Escape') close(); if (e.key === 'ArrowRight') go(1); if (e.key === 'ArrowLeft') go(-1); });
    bSh.addEventListener('click', share);
    if (!navigator.share) bSh.style.display = 'none';
  }
  function show() { var a = items[i]; img.src = a.getAttribute('data-full'); cap.textContent = a.getAttribute('data-cap') || ''; bDl.href = a.getAttribute('data-dl') || a.getAttribute('data-full'); }
  function go(d) { i = (i + d + items.length) % items.length; show(); }
  function close() { box.style.display = 'none'; img.src = ''; }
  async function share() {
    var a = items[i], u = a.getAttribute('data-full');
    try {
      var b = await (await fetch(u, { credentials: 'same-origin' })).blob(), f = new File([b], 'photo.jpg', { type: 'image/jpeg' });
      if (navigator.canShare && navigator.canShare({ files: [f] })) await navigator.share({ files: [f], text: a.getAttribute('data-cap') || '' }); else window.location = bDl.href;
    } catch (e) { /* annulé par l'utilisateur */ }
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('[data-gallery] a[data-full]'); if (!a) return;
    e.preventDefault(); if (!box) build();
    items = [].slice.call(a.closest('[data-gallery]').querySelectorAll('a[data-full]')); i = items.indexOf(a); show(); box.style.display = 'flex';
  });
})();
