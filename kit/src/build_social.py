# -*- coding: utf-8 -*-
"""Visuels réseaux sociaux : 3 formats x 3 langues + série « une fonctionnalité à la fois » (carré + story)."""
import sys, os, json, base64, io, html
sys.path.insert(0, os.path.dirname(__file__))
from content import L, URL, BLUE, NAVY, PEACH, INK
from PIL import Image
from shots import PHONE, phone_on_canvas
from fonts import apply_ar
from playwright.sync_api import sync_playwright
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
CAP = os.path.join(ROOT, 'kit', 'captures'); OUT = os.path.join(ROOT, 'kit', 'social'); A = os.path.join(ROOT, 'public', 'assets')
e = html.escape
def b64(path): return "data:image/png;base64," + base64.b64encode(open(path, 'rb').read()).decode()
def shot(key, lang, w=1500):
    im = phone_on_canvas(key, lang, 1.6) if key in PHONE else Image.open(os.path.join(CAP, f"{key}-{lang if lang in ('ar', 'en') else 'fr'}.png")).convert('RGB')
    im = im.crop((0, 0, im.width, int(im.width*10/16))) ; im.thumbnail((w, w)); buf = io.BytesIO(); im.save(buf, 'JPEG', quality=86)
    return "data:image/jpeg;base64," + base64.b64encode(buf.getvalue()).decode()
HOST = URL.replace('https://', '').rstrip('/')

def page(lang, fmt, title, sub, key, tag):
    C = L[lang]; d = C['dir']; W, H = {'carre': (1080, 1080), 'story': (1080, 1920), 'paysage': (1200, 630)}[fmt]
    mark = b64(os.path.join(A, 'logo-mark.png')); logo = b64(os.path.join(A, 'logo-ar.png' if d == 'rtl' else 'logo-fr.png'))
    s = shot(key, lang); big = fmt == 'story'; land = fmt == 'paysage'
    tsize = {'carre': 76, 'story': 96, 'paysage': 54}[fmt]; ssize = {'carre': 36, 'story': 44, 'paysage': 26}[fmt]
    css = f"""*{{box-sizing:border-box;margin:0}}body{{width:{W}px;height:{H}px;background:{NAVY};color:#fff;font-family:'Inter','DejaVu Sans',Arial,sans-serif;direction:{d};overflow:hidden;position:relative}}
.bg{{position:absolute;inset:0;background:radial-gradient(900px 600px at 85% 0%, #2d5585 0%, transparent 60%),radial-gradient(700px 500px at 0% 100%, #2a4f7d 0%, transparent 60%)}}
.in{{position:relative;height:100%;padding:{56 if not land else 40}px;display:flex;flex-direction:{'row' if land else 'column'};gap:36px;align-items:{'center' if land else 'stretch'};{'justify-content:space-between;padding-top:110px;padding-bottom:90px;' if big else ''}}}
.tx{{{'width:46%' if land else ''}}}.tag{{display:inline-block;background:{PEACH};color:{NAVY};font-weight:700;border-radius:99px;padding:8px 22px;font-size:{ssize-6}px;margin-bottom:{22 if not land else 14}px}}
h1{{font-size:{tsize}px;line-height:1.08;font-weight:800;margin-bottom:18px}}p{{font-size:{ssize}px;line-height:1.35;color:#d6e3f2}}
.dev{{{'width:54%' if land else ('margin-top:auto' if not big else 'margin-top:0')}; border-radius:22px;overflow:hidden;border:6px solid #5b7da3;box-shadow:0 30px 60px #0006;background:#fff}}.dev img{{width:100%;display:block}}
.ft{{display:flex;align-items:center;justify-content:space-between;{'position:absolute;left:40px;right:40px;bottom:26px;' if land else 'margin-top:'+('36px' if big else '26px')+';'}}}.ft b{{font-size:{ssize+2}px}}.ft img{{height:{58 if not big else 84}px;background:#fff;border-radius:14px;padding:4px}}
.cta{{background:{PEACH};color:{NAVY};font-weight:800;border-radius:16px;padding:12px 24px;font-size:{ssize-5}px;white-space:nowrap}}"""
    # story : écran seul, plus grand
    body = (f"<div class='bg'></div><div class='in'><div class='tx'><span class='tag'>{e(tag)}</span><h1>{e(title)}</h1><p>{e(sub)}</p></div><div class='dev'><img src='{s}'></div>"
            f"<div class='ft'><span class='cta'>{e(C['demo_btn'])}</span><b dir='ltr'>{e(HOST)}</b><img src='{logo if big or not land else mark}'></div></div>")
    return f"<html lang='{lang}'><head><meta charset='utf-8'><style>{css}</style></head><body>{body}</body></html>", W, H

JOBS = []
for lg in ('fr', 'en', 'ar'):
    C = L[lg]
    JOBS += [(lg, f, f"{f}-{lg}.jpg", C['slogan'], C['intro'].split('. ')[0].rstrip('.') + '.', 'dashboard', C['tag']) for f in ('carre', 'story', 'paysage')]
    for n, (t, key, sub, pts) in enumerate(C['themes'], 1):
        for f in ('carre', 'story'): JOBS.append((lg, f, f"f{n}-{f}-{lg}.jpg", t, sub, key, C['tag']))

if __name__ == '__main__':
    os.makedirs(OUT, exist_ok=True)
    with sync_playwright() as p:
        b = p.chromium.launch(executable_path=os.environ.get('CHROMIUM', '/opt/pw-browsers/chromium'), args=['--no-sandbox'])
        for lg, f, name, t, s, key, tag in JOBS:
            h, W, H = page(lg, f, t, s, key, tag); h = apply_ar(h, lg); pg = b.new_page(viewport={'width': W, 'height': H}); pg.set_content(h, wait_until='load')
            pg.screenshot(path=os.path.join(OUT, name), type='jpeg', quality=90); pg.close()
        b.close()
    print(len(JOBS), 'visuels')
