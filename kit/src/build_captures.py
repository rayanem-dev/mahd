# -*- coding: utf-8 -*-
"""Captures de la démo pour le kit : python3 kit/src/build_captures.py <url-de-base> <langue> [<langue>...]
Exemple local : (cd <copie>/public && php -S 127.0.0.1:8099) puis build_captures.py http://127.0.0.1:8099 en
Même cadrage que les captures fr/ar : bureau 1280×800 @2 (2560×1600), téléphone 585×1200 @2 (1170×2400)."""
import os, sys, re
from playwright.sync_api import sync_playwright
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..')); OUT = os.path.join(ROOT, 'kit', 'captures')
BASE = sys.argv[1].rstrip('/'); LANGS = sys.argv[2:] or ['en']
EXE = os.environ.get('CHROMIUM', '/opt/pw-browsers/chromium')
DESK = [('dashboard', 'dashboard'), ('enfants', 'children'), ('dossier', 'children'), ('paiements', 'payments'), ('personnel', 'staff'),
        ('presences', 'attendance'), ('messages', 'messages'), ('carte', 'card&id=1'),
        ('photos', 'photos'), ('depenses', 'expenses'), ('rapports', 'reports'), ('utilisateurs', 'users')]
# pastille langue/thème, décor de saison et pastille « Installer » : absents des captures commerciales
HIDE = '.bdp-prefs,[class*="td-"],#install,.wa-bubble{display:none!important}'
MOB = [('mobile-accueil', 'dashboard'), ('mobile-presences', 'attendance')]

def shoot(p, lang, size, shots, prefix=''):
    b = p.chromium.launch(executable_path=EXE, args=['--no-sandbox'])
    ctx = b.new_context(viewport=size, device_scale_factor=2, locale={'ar': 'ar-DZ', 'fr': 'fr-FR'}.get(lang, 'en-GB')); pg = ctx.new_page()
    pg.goto(f'{BASE}/index.php?p=login&lang={lang}'); pg.fill('input[name=email]','demo'); pg.fill('input[name=password]','demo'); pg.press('input[name=password]','Enter'); pg.wait_for_load_state('networkidle')
    for name, page in shots:
        pg.goto(f'{BASE}/index.php?p={page}&lang={lang}'); pg.wait_for_load_state('networkidle'); pg.wait_for_timeout(400)
        pg.add_style_tag(content=HIDE)   # pastille langue/thème flottante : absente des captures fr/ar
        pg.screenshot(path=os.path.join(OUT, f'{name}-{lang}.png')); print(name, lang)
    b.close()

def portal(p, lang):
    """Espace parents (lecture seule) : le directeur invite un parent, le parent choisit son mot de passe puis on capture son écran de téléphone."""
    b = p.chromium.launch(executable_path=EXE, args=['--no-sandbox'])
    loc = {'ar': 'ar-DZ', 'fr': 'fr-FR'}.get(lang, 'en-GB')
    d = b.new_context(viewport={'width': 1280, 'height': 800}, locale=loc); pg = d.new_page()
    pg.goto(f'{BASE}/index.php?p=login&lang={lang}'); pg.fill('input[name=email]','demo'); pg.fill('input[name=password]','demo'); pg.press('input[name=password]','Enter'); pg.wait_for_load_state('networkidle')
    pg.goto(f'{BASE}/index.php?p=parents&lang={lang}')
    href = re.findall(r'href="([^"]*p=parents[^"]*id=\d+[^"]*)"', pg.content())[0].replace('&amp;', '&'); pg.goto(BASE + href)
    import subprocess; subprocess.run(['mysql','kit','-e',"UPDATE creches SET slug='petitspas' WHERE slug IS NULL OR slug=''"])   # la démo recrée la crèche sans code
    pg.reload(); pg.wait_for_load_state('networkidle')
    pg.click('button[value=portal_invite]'); pg.wait_for_load_state('networkidle')
    phone = pg.input_value('input[name=phone]'); slug = ''
    link = re.search(r'(https?://[^"\s<]*portal_setup[^"\s<]*)', pg.content().replace('&amp;', '&')).group(1)
    slug = (re.search(r'[&?]c=([^&]+)', link) or [None, 'petitspas'])[1]; link = BASE + '/index.php?' + link.split('index.php?')[1]
    m = b.new_context(viewport={'width': 585, 'height': 1200}, device_scale_factor=2, locale=loc); pp = m.new_page()
    pp.goto(link + f'&lang={lang}'); pp.fill('input[name=password]', 'Demo-parent-2026'); pp.fill('input[name=password2]', 'Demo-parent-2026'); pp.click('form.auth-card button[type=submit], form.auth-card button:not([type])'); pp.wait_for_load_state('networkidle')
    pp.goto(f'{BASE}/index.php?p=portal&lang={lang}'); pp.wait_for_load_state('networkidle')
    if pp.query_selector('input[name=ident]'):   # le parent se connecte : code de la crèche, téléphone, mot de passe
        pp.fill('input[name=creche_code]', slug); pp.fill('input[name=ident]', phone); pp.fill('input[name=password]', 'Demo-parent-2026'); pp.click('form.auth-card button'); pp.wait_for_load_state('networkidle')
    pp.wait_for_timeout(500)
    pp.add_style_tag(content=HIDE)
    pp.screenshot(path=os.path.join(OUT, f'mobile-portail-{lang}.png')); print('mobile-portail', lang)
    b.close()

with sync_playwright() as p:
    for lang in LANGS:
        shoot(p, lang, {'width': 1280, 'height': 800}, DESK)
        shoot(p, lang, {'width': 585, 'height': 1200}, MOB)
        portal(p, lang)
