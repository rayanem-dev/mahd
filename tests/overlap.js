// Aucun bouton flottant ne doit en recouvrir un autre : Naïm, WhatsApp, « ? », « Installer », langue / thème (basdepage), barre du haut, menu latéral.
// Usage : MAHD_URL=http://127.0.0.1:8099/index.php node tests/overlap.js   (Playwright requis ; ignoré sinon). Mesure par rectangles.
let chromium; try { ({ chromium } = require('playwright')); } catch (e) { console.log('Playwright absent : test ignoré'); process.exit(0); }
const BASE = process.env.MAHD_URL || 'http://127.0.0.1:8099/index.php';
const PAGES = ['dashboard', 'children', 'attendance', 'payments', 'messages', 'settings', 'reports', 'help', 'users', 'expenses', 'photos', 'staff', 'parents'];
const VIEWPORTS = [[390, 800], [1280, 800], [1280, 600]];
const measure = () => {
  const vis = e => { const s = getComputedStyle(e), r = e.getBoundingClientRect(); return r.width > 4 && r.height > 4 && s.visibility !== 'hidden' && s.display !== 'none' && +s.opacity > 0 && s.pointerEvents !== 'none'; };
  const rect = e => { const r = e.getBoundingClientRect(); return { l: r.left, t: r.top, r: r.right, b: r.bottom }; };
  const naim = document.querySelector('.naim-bouton'); if (!naim) return { err: 'pas de bouton Naïm' };
  const N = rect(naim), bad = [];
  const cand = new Set();
  for (const e of document.querySelectorAll('body *')) { const p = getComputedStyle(e).position; if ((p === 'fixed' || p === 'sticky') && vis(e) && !e.closest('.naim-racine') && !e.closest('#td-root,[class*="td-"]')) cand.add(e); }
  const side = document.querySelector('.side'); const SB = side && vis(side) ? rect(side) : null;   // le menu latéral (en ligne) : ses entrées doivent rester dans sa boîte, qui s'arrête au-dessus de Naïm
  if (SB) for (const e of document.querySelectorAll('.side a')) if (vis(e) && rect(e).b <= SB.b + 1 && rect(e).t >= SB.t - 1) cand.add(e);
  if (SB && SB.b > N.t && SB.l < N.r && SB.r > N.l) bad.push('menu latéral (boîte) recouvre Naïm');
  for (const e of cand) {
    const r = rect(e); if (r.b < 0 || r.t > innerHeight) continue;
    // éléments pleine largeur (barres) ignorés s'ils ne touchent pas la zone de Naïm ; sinon rectangle réel
    if (r.l < N.r && r.r > N.l && r.t < N.b && r.b > N.t) bad.push((e.className || e.tagName).toString().slice(0, 40) + ' ' + e.textContent.trim().slice(0, 24));
  }
  // deux à deux : tous les éléments flottants (position fixe, cliquables) entre eux, pas seulement avec Naïm
  const fx = [naim]; for (const e of document.querySelectorAll('body *')) if (getComputedStyle(e).position === 'fixed' && vis(e) && !e.closest('.naim-racine') && !e.closest('.top,.side,#td-root,[class*="td-"]') && e.getBoundingClientRect().width < 400) fx.push(e);
  for (let i = 0; i < fx.length; i++) for (let j = i + 1; j < fx.length; j++) { const A = rect(fx[i]), B = rect(fx[j]); if (A.l < B.r && A.r > B.l && A.t < B.b && A.b > B.t && !fx[i].contains(fx[j]) && !fx[j].contains(fx[i])) bad.push('flottants : ' + (fx[i].className || fx[i].tagName) + ' / ' + (fx[j].className || fx[j].tagName)); }
  return { bad };
};
(async () => {
  const b = await chromium.launch({ executablePath: process.env.CHROMIUM || '/opt/pw-browsers/chromium', args: ['--no-sandbox'] });
  let fails = 0, n = 0;
  for (const profil of ['director', 'staff', 'parent'])
    for (const lang of ['fr', 'ar'])
      for (const theme of ['light', 'dark'])
        for (const [w, h] of VIEWPORTS) {
          if (profil === 'parent' && h === 600) continue;
          const ctx = await b.newContext({ viewport: { width: w, height: h } });
          await ctx.addInitScript(t => { try { localStorage.setItem('mahd', t); } catch (e) {} }, theme);
          const p = await ctx.newPage();
          await p.goto(`${BASE}?p=login&lang=${lang}`);
          await p.evaluate(v => { const f = document.querySelector('form'); const i = document.createElement('input'); i.type = 'hidden'; i.name = 'demo'; i.value = v; f.appendChild(i); f.submit(); }, profil === 'director' ? '1' : profil);
          await p.waitForLoadState('networkidle');
          const pages = profil === 'parent' ? ['portal'] : profil === 'staff' ? ['dashboard', 'attendance', 'children'] : PAGES;
          for (const pg of ['login'].concat(pages)) {
            if (pg === 'login') { const c2 = await b.newContext({ viewport: { width: w, height: h } }); const q = await c2.newPage(); await q.goto(`${BASE}?p=login&lang=${lang}`); await q.waitForTimeout(1800); const r = await q.evaluate(measure); n++; if (r.err || r.bad.length) { fails++; console.log('ÉCHEC', profil, lang, theme, w + 'x' + h, 'login', r.err || r.bad.join(' | ')); } await c2.close(); if (profil !== 'director' || theme !== 'light') continue; else continue; }
            await p.goto(`${BASE}?p=${pg}&lang=${lang}`); await p.waitForTimeout(900);
            for (const y of [0, 100000]) {   // haut et bas de page (le menu latéral défile avec la page)
              await p.evaluate(yy => window.scrollTo(0, yy), y); await p.waitForTimeout(150);
              const r = await p.evaluate(measure); n++;
              if (r.err || r.bad.length) { fails++; console.log('ÉCHEC', profil, lang, theme, w + 'x' + h, pg, y ? 'bas' : 'haut', r.err || r.bad.join(' | ')); }
            }
          }
          await ctx.close();
        }
  await b.close();
  console.log(fails ? `${fails} chevauchement(s) sur ${n} mesures` : `${n} OK, 0 chevauchement (Naïm, WhatsApp, ?, Installer, langue/thème, menu)`);
  process.exit(fails ? 1 : 0);
})();
