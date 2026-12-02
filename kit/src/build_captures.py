# -*- coding: utf-8 -*-
"""Captures de la démo pour le kit : python3 kit/src/build_captures.py <url-de-base> <langue> [<langue>...]
Exemple local : (cd <copie>/public && php -S 127.0.0.1:8099) puis build_captures.py http://127.0.0.1:8099 en
Même cadrage que les captures fr/ar : bureau 1280×800 @2 (2560×1600), téléphone 585×1200 @2 (1170×2400)."""
import os, sys
from playwright.sync_api import sync_playwright
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..')); OUT = os.path.join(ROOT, 'kit', 'captures')
BASE = sys.argv[1].rstrip('/'); LANGS = sys.argv[2:] or ['en']
EXE = os.environ.get('CHROMIUM', '/opt/pw-browsers/chromium')
DESK = [('dashboard', 'dashboard'), ('enfants', 'children'), ('dossier', 'children'), ('paiements', 'payments'), ('personnel', 'staff'),
        ('presences', 'attendance'), ('messages', 'messages'), ('carte', 'card&id=1')]
MOB = [('mobile-accueil', 'dashboard'), ('mobile-presences', 'attendance')]

def shoot(p, lang, size, shots, prefix=''):
    b = p.chromium.launch(executable_path=EXE, args=['--no-sandbox'])
    ctx = b.new_context(viewport=size, device_scale_factor=2, locale={'ar': 'ar-DZ', 'fr': 'fr-FR'}.get(lang, 'en-GB')); pg = ctx.new_page()
    pg.goto(f'{BASE}/index.php?p=login&lang={lang}'); pg.click('button[name=demo]'); pg.wait_for_load_state('networkidle')
    for name, page in shots:
        pg.goto(f'{BASE}/index.php?p={page}&lang={lang}'); pg.wait_for_load_state('networkidle'); pg.wait_for_timeout(400)
        pg.add_style_tag(content='.bdp-prefs{display:none!important}')   # pastille langue/thème flottante : absente des captures fr/ar
        pg.screenshot(path=os.path.join(OUT, f'{name}-{lang}.png')); print(name, lang)
    b.close()

with sync_playwright() as p:
    for lang in LANGS:
        shoot(p, lang, {'width': 1280, 'height': 800}, DESK)
        shoot(p, lang, {'width': 585, 'height': 1200}, MOB)
