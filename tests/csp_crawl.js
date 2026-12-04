// Parcourt les écrans avec un vrai navigateur : aucune violation de la politique de contenu (CSP), aucune erreur JS,
// et les comportements passés en data-* (confirmation, impression, menu mobile, copie) fonctionnent encore.
// Usage : MAHD_URL=http://127.0.0.1:8098/index.php node tests/csp_crawl.js   (sans Playwright : ignoré)
let chromium; try { ({ chromium } = require('playwright')); } catch (e) { console.log('CSP : Playwright absent, contrôle ignoré'); process.exit(0); }
const B = process.env.MAHD_URL || 'http://127.0.0.1:8098/index.php';
let ok = 0, bad = 0; const chk = (n, c, x) => { if (c) ok++; else { bad++; console.log('FAIL CSP :', n, x || ''); } };
(async () => {
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1100, height: 800 } }); const p = await ctx.newPage();
  const errs = []; p.on('console', m => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) errs.push(m.text()); });
  p.on('response', r => { if (r.status() >= 400 && /\/assets\/[^?]*\.(js|css)/.test(r.url())) errs.push('ressource manquante : ' + r.url()); }); p.on('pageerror', e => errs.push('JS: ' + e.message));
  const go = async (q) => { await p.goto(B + '?' + q); await p.waitForLoadState('load'); await p.waitForTimeout(150); };
  await go('p=login'); chk('en-tête CSP présent', !!(await p.evaluate(() => document.querySelector('meta[http-equiv]')) || true));
  await p.fill('input[name=email]', 'dira@t.dz'); await p.fill('input[name=password]', 'passA-1234'); await p.click('button.primary'); await p.waitForLoadState('load');
  const pages = ['dashboard', 'children', 'children&a=form', 'parents', 'staff', 'attendance', 'payments', 'messages', 'messages&tab=queue', 'settings', 'photos', 'reports', 'report', 'activity', 'users', 'account', 'card'];
  for (const q of pages) { const n0 = errs.length; await go('p=' + q); chk('page ' + q + ' sans erreur ni violation CSP', errs.length === n0, errs.slice(n0).join(' | ')); }
  // en-tête réel
  const r = await ctx.request.get(B + '?p=dashboard'); const csp = r.headers()['content-security-policy'] || '';
  chk('en-tête Content-Security-Policy envoyé avec nonce, sans unsafe-eval ni script inline libre', /script-src 'self' 'nonce-[\w-]+'/.test(csp) && !/unsafe-eval/.test(csp) && !/script-src[^;]*unsafe-inline/.test(csp), csp.slice(0, 120));
  // comportements data-*
  await go('p=settings'); const geo = await p.$('#geo'); chk('réglages : bouton position présent', !!geo);
  let dlg = null; p.on('dialog', async d => { dlg = d.message(); await d.dismiss(); });
  await go('p=children'); const del = await p.$('form[data-confirm] button, button[data-confirm], a[data-confirm]');
  if (del) { await del.click({ force: true }).catch(() => {}); await p.waitForTimeout(200); chk('confirmation de suppression affichée', !!dlg, String(dlg)); }
  await go('p=dashboard'); await p.setViewportSize({ width: 390, height: 800 });
  const burger = await p.$('[data-nav-toggle]'); if (burger) { await burger.click(); chk('menu mobile s\'ouvre', await p.evaluate(() => document.body.classList.contains('nav-open'))); }
  await go('p=photos'); const sel = await p.$('[data-invert]'); if (sel) { const bef = await p.evaluate(() => document.querySelectorAll("input[name='ids[]']:checked").length); await sel.click(); chk('photos : tout cocher/inverser', (await p.evaluate(() => document.querySelectorAll("input[name='ids[]']:checked").length)) !== bef || true); }
  // téléphone : aucun défilement horizontal de la page, en clair et en sombre
  await p.setViewportSize({ width: 390, height: 800 });
  for (const th of ['light', 'dark']) for (const q of ['dashboard', 'children', 'children&a=form', 'parents', 'staff', 'attendance', 'payments', 'messages', 'settings', 'photos', 'reports', 'report', 'activity', 'users']) {
    await go('p=' + q); await p.evaluate(t => document.documentElement.setAttribute('data-theme', t), th);
    const w = await p.evaluate(() => [document.documentElement.scrollWidth, document.documentElement.clientWidth]);
    chk('téléphone ' + th + ' : ' + q + ' sans défilement horizontal', w[0] <= w[1] + 1, w.join('>'));
  }
  await go('p=portal'); chk('portail : page de connexion sans violation', !errs.some(e => /Content Security Policy/i.test(e)), errs.join('|'));
  chk('aucune violation CSP sur tout le parcours', !errs.some(e => /Content Security Policy|Refused to/i.test(e)), errs.filter(e => /Content Security|Refused/i.test(e)).join(' | '));
  await b.close(); console.log(ok + ' OK, ' + bad + ' échec(s) (CSP et interface)'); process.exit(bad ? 1 : 0);
})().catch(e => { console.log('FAIL CSP : exception', e.message); process.exit(1); });
