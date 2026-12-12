/* Repli « Installer » toujours visible : complète la brique boutoninstaller (copiée telle quelle).
 * Tant que l'application n'est pas installée et que le navigateur ne propose pas lui-même l'installation
 * (ni bouton natif, ni consigne iPhone), on affiche un bouton « Installer » qui explique où trouver la commande
 * dans le menu du navigateur. Disparaît en mode application (standalone) et après l'installation.
 *   PwaInstallFallback.monter({ cible: '#install', langue: 'fr' })
 */
(function (root) {
  'use strict';
  var T = {
    fr: { b: 'Installer', m: 'Pour installer : ouvrez le menu du navigateur (⋮ ou ⋯), puis « Installer l\'application » ou « Ajouter à l\'écran d\'accueil ».' },
    en: { b: 'Install', m: 'To install: open the browser menu (⋮ or ⋯), then "Install app" or "Add to Home Screen".' },
    ar: { b: 'تثبيت', m: 'للتثبيت: افتح قائمة المتصفح (⋮ أو ⋯) ثم اختر «تثبيت التطبيق» أو «إضافة إلى الشاشة الرئيسية».' }
  };
  function installee() { return (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true; }
  root.PwaInstallFallback = {
    monter: function (o) {
      o = o || {}; var L = T[o.langue] ? o.langue : 'fr';
      var cible = typeof o.cible === 'string' ? document.querySelector(o.cible) : o.cible;
      if (!cible || installee()) return null;
      var btn = null, natif = false;
      function retirer() { if (btn && btn.parentNode) btn.parentNode.removeChild(btn); btn = null; }
      window.addEventListener('beforeinstallprompt', function () { natif = true; retirer(); });   // le navigateur propose son installation : la brique s'en charge
      window.addEventListener('appinstalled', retirer);
      setTimeout(function () {
        if (natif || installee() || cible.querySelector('.bi-btn:not([hidden])')) return;   // bouton de la brique déjà visible (Chrome, Edge, iPhone)
        btn = document.createElement('button'); btn.type = 'button'; btn.className = 'bi-btn bi-fallback'; btn.textContent = '⤓ ' + T[L].b;
        btn.addEventListener('click', function () { alert(T[L].m); });
        cible.appendChild(btn);
      }, o.delai || 1500);
      return true;
    }
  };
})(typeof self !== 'undefined' ? self : this);
