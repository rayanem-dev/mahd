# -*- coding: utf-8 -*-
"""Données fictives supplémentaires pour les captures du kit (photos de jouets, dépenses, espace parents), saisies PAR L'INTERFACE
sur l'application locale après « Essayer la démo ». Usage : python3 kit/src/build_extra.py <url> <langue> [<langue>…]  (voir build_captures.py)."""
import os, re, sys, random, tempfile
from PIL import Image, ImageDraw
from playwright.sync_api import sync_playwright
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..')); OUT = os.path.join(ROOT, 'kit', 'captures')
EXE = os.environ.get('CHROMIUM', '/opt/pw-browsers/chromium')

def toy_images(d):
    """6 illustrations de jouets (aucun visage, aucune personne) : cubes, ballon, arc-en-ciel, soleil, nuages, fusée."""
    paths = []; pal = [('#ffe7c2', '#f4a259'), ('#d9ecff', '#5b8def'), ('#e6f6dc', '#7bc67e'), ('#ffe0ea', '#ef7a9b'), ('#efe3ff', '#9b7bd9'), ('#fff6bf', '#f2c230')]
    for i, (bg, fg) in enumerate(pal):
        im = Image.new('RGB', (900, 700), bg); dr = ImageDraw.Draw(im); r = random.Random(i)
        dr.rectangle((0, 520, 900, 700), fill='#f5e6cf')
        for k in range(4):
            x, y = 120 + k * 190, 400 - (k % 2) * 90; dr.rectangle((x, y, x + 150, y + 150), fill=[fg, '#fff', '#5b8def', '#ef7a9b'][k % 4], outline='#ffffff', width=6)
            dr.text((x + 60, y + 60), 'ABCD'[k], fill='#33465c')
        dr.ellipse((620, 80, 800, 260), fill=fg); dr.ellipse((100, 90, 330, 220), fill='#ffffff'); dr.ellipse((200, 60, 420, 200), fill='#ffffff')
        p = os.path.join(d, f'jouets{i + 1}.jpg'); im.save(p, quality=88); paths.append(p)
    return paths

def go(p, lang, base):
    b = p.chromium.launch(executable_path=EXE, args=['--no-sandbox'])
    ctx = b.new_context(viewport={'width': 1280, 'height': 800}, device_scale_factor=2, locale={'ar': 'ar-DZ', 'fr': 'fr-FR'}.get(lang, 'en-GB')); pg = ctx.new_page()
    pg.goto(f'{base}/index.php?p=login&lang={lang}'); pg.fill('input[name=email]','demo'); pg.fill('input[name=password]','demo'); pg.press('input[name=password]','Enter'); pg.wait_for_load_state('networkidle')
    # 1) consentements photo : les 8 premiers enfants (3 niveaux)
    pg.goto(f'{base}/index.php?p=photos&a=consents&lang={lang}'); pg.wait_for_load_state('networkidle')
    ids = [int(x) for x in re.findall(r'child=(\d+)', pg.content())]; ids = list(dict.fromkeys(ids))[:8]
    for n, cid in enumerate(ids):
        pg.goto(f'{base}/index.php?p=photos&a=consents&child={cid}&lang={lang}'); pg.wait_for_load_state('networkidle')
        pg.select_option('select[name=level]', '2' if n % 3 != 2 else '1'); pg.fill('input[name=given_by]', pg.input_value('input[name=given_by]') or 'Parent')
        pg.click('form:has(input[value=consent]) button')
        pg.wait_for_load_state('networkidle')
    # 2) photos
    d = tempfile.mkdtemp(); imgs = toy_images(d)
    pg.goto(f'{base}/index.php?p=photos&lang={lang}'); pg.wait_for_load_state('networkidle')
    caps = {'fr': ['Atelier cubes', 'Jeux dehors', 'Peinture', 'Goûter', 'Histoire du matin', 'Sieste calme'], 'en': ['Block workshop', 'Playing outside', 'Painting', 'Snack time', 'Morning story', 'Quiet nap'], 'ar': ['ورشة المكعبات', 'لعب في الخارج', 'رسم', 'الوجبة الخفيفة', 'قصة الصباح', 'قيلولة هادئة']}[lang]
    for i, im in enumerate(imgs):
        pg.goto(f'{base}/index.php?p=photos&lang={lang}'); pg.wait_for_load_state('networkidle')
        pg.set_input_files('input[name="photos[]"]', im); pg.fill('input[name=caption]', caps[i])
        chips = pg.query_selector_all('input[name="kids[]"]')
        for c in chips[(i * 2) % max(len(chips), 1):][:3]: c.evaluate("e => { e.checked = true }")
        pg.click('form:has(input[value=upload]) button.primary'); pg.wait_for_load_state('networkidle')
    # 3) dépenses
    cats = {'fr': [('Fournitures', 'Papeterie et peinture', 4200), ('Alimentation', 'Courses de la semaine', 18500), ('Entretien', 'Produits de nettoyage', 6300)],
            'en': [('Supplies', 'Stationery and paint', 4200), ('Food', 'Weekly groceries', 18500), ('Maintenance', 'Cleaning products', 6300)],
            'ar': [('لوازم', 'قرطاسية وألوان', 4200), ('تغذية', 'مشتريات الأسبوع', 18500), ('صيانة', 'مواد التنظيف', 6300)]}[lang]
    for k, (cat, note, amount) in enumerate(cats):
        pg.goto(f'{base}/index.php?p=expenses&lang={lang}'); pg.wait_for_load_state('networkidle')
        pg.fill('input[name=amount]', str(amount)); pg.fill('input[name=note]', note)
        pg.fill('input[name=new_cat]', cat)   # catégorie créée à la volée (champ « nouvelle catégorie »)
        pg.click('form:has(input[name=amount]) button.primary'); pg.wait_for_load_state('networkidle')
    # 4) salaires du mois : « Tout payer » (même page que Personnel, une seule saisie)
    pg.goto(f'{base}/index.php?p=expenses&a=salaries&lang={lang}'); pg.wait_for_load_state('networkidle')
    pg.on('dialog', lambda d: d.accept())
    for _ in range(2):   # deux salaires payés sur cinq : le résultat du mois reste positif et réaliste
        btn = pg.query_selector('#exform button[name=pay]:not([value=all])')
        if btn: btn.click(); pg.wait_for_load_state('networkidle')
    b.close()

if __name__ == '__main__':
    base = sys.argv[1].rstrip('/')
    with sync_playwright() as p:
        for lg in sys.argv[2:]: go(p, lg, base); print('extra', lg)
