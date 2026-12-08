# -*- coding: utf-8 -*-
"""Manuel (PDF), flyer A5 recto-verso, dépliant A4 à 2 plis : HTML -> PDF avec Chromium."""
import sys, os, base64, io, html
sys.path.insert(0, os.path.dirname(__file__))
from content import L, URL, VITRINE, MAIL, BLUE, NAVY, PEACH, INK
import segno
from PIL import Image
from shots import PHONE, phone_on_canvas
from fonts import apply_ar
from playwright.sync_api import sync_playwright

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
CAP = os.path.join(ROOT, 'kit', 'captures'); OUT = os.path.join(ROOT, 'kit', 'docs')
A = os.path.join(ROOT, 'public', 'assets')
def b64(path, mime='image/png'): return f"data:{mime};base64," + base64.b64encode(open(path, 'rb').read()).decode()
def shot(key, lang, crop=True):
    im = phone_on_canvas(key, lang, 16/9 if crop else 1.6) if key in PHONE else Image.open(os.path.join(CAP, f"{key}-{lang if lang in ('ar', 'en') else 'fr'}.png")).convert('RGB')
    if key in PHONE: pass
    elif key == 'carte': im = im.crop((int(im.width*.30), int(im.height*.02), int(im.width*.70), int(im.height*.66)))
    elif crop: im = im.crop((0, 0, im.width, int(im.width*9/16)))
    im.thumbnail((1500, 1500)); buf = io.BytesIO(); im.save(buf, 'JPEG', quality=84); return "data:image/jpeg;base64," + base64.b64encode(buf.getvalue()).decode()
def qr():
    buf = io.BytesIO(); segno.make(URL, error='m').save(buf, kind='svg', scale=6, border=1, dark=NAVY, light='#fff'); return "data:image/svg+xml;base64," + base64.b64encode(buf.getvalue()).decode()
def mobile(lang):
    return b64(os.path.join(CAP, f"mobile-presences-{lang if lang in ('ar', 'en') else 'fr'}.png"))
e = html.escape
CSS = """
@font-face{font-family:x;src:local('DejaVu Sans')}
*{box-sizing:border-box}body{margin:0;font-family:'Inter','Noto Sans Arabic','DejaVu Sans',Arial,sans-serif;color:%(INK)s;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.pg{page-break-after:always;position:relative;overflow:hidden}.pg:last-child{page-break-after:auto}
h1,h2,h3{margin:0;color:%(NAVY)s}.mut{color:#55657a}.bl{color:%(BLUE)s}
img{display:block}.shot{width:100%%;border:1px solid #cfd9e6;border-radius:8px}
ul{margin:0;padding-inline-start:1.2em}li{margin:.35em 0}
""" % dict(INK=INK, NAVY=NAVY, BLUE=BLUE)

def manual(lang):
    C = L[lang]; d = C['dir']; logo = b64(os.path.join(A, 'logo-ar.png' if d == 'rtl' else 'logo-fr.png'))
    h = [f"<html lang='{lang}' dir='{d}'><head><meta charset='utf-8'><style>{CSS}@page{{size:A4;margin:0}}.pg{{width:210mm;height:297mm;padding:18mm 18mm 16mm}}"
         ".cover{background:@N@;color:#fff;display:flex;flex-direction:column;justify-content:center}.cover h1{color:#fff;font-size:34pt;margin:10mm 0 3mm}.cover .card{background:#fff;border-radius:6mm;padding:8mm;width:64mm}"
         ".foot{position:absolute;bottom:8mm;inset-inline:18mm;display:flex;justify-content:space-between;font-size:8.5pt;color:#7a8794}"
         ".step{display:flex;align-items:center;gap:4mm;margin-bottom:5mm}.n{background:@B@;color:#fff;border-radius:50%;width:11mm;height:11mm;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15pt;flex:none}"
         "p{font-size:11.5pt;line-height:1.6}.role{background:#eef3f9;border-radius:3mm;padding:4mm 5mm;margin:3mm 0}</style></head><body>".replace('@N@', NAVY).replace('@B@', BLUE)]
    h.append(f"<div class='pg cover'><div class='card'><img src='{logo}' style='width:100%'></div><h1>{e(C['manual'])}</h1><div style='font-size:15pt;color:{PEACH}'>{e(C['slogan'])}</div><div style='margin-top:14mm;font-size:12pt;color:#d6e3f2'><bdi dir='ltr'>{e(URL)}</bdi><br><bdi dir='ltr'>{e(MAIL)}</bdi></div></div>")
    h.append(f"<div class='pg'><h1>{e(C['solution_t'])}</h1><p>{e(C['intro'])}</p><h2 style='margin-top:9mm'>{e('Qui fait quoi' if lang=='fr' else ('Who does what' if lang=='en' else 'من يفعل ماذا'))}</h2>"
             + "".join(f"<div class='role'><b>{e(a)}</b><br>{e(b_)}</div>" for a, b_ in C['man_roles'])
             + f"<h2 style='margin-top:9mm'>{e(C['steps_t'])}</h2><ol>" + "".join(f"<li style='font-size:12pt'>{e(s)}</li>" for s in C['steps']) + f"</ol><p class='mut' style='margin-top:8mm'>{e(C['note'])}</p><div class='foot'><span>Mahd · JawlaDev</span><span><bdi dir='ltr'>{e(URL)}</bdi></span></div></div>")
    for i, (title, body, key) in enumerate(C['howto'], 1):
        w = '62%' if key == 'carte' else '100%'
        h.append(f"<div class='pg'><div class='step'><div class='n'>{i}</div><h1 style='font-size:21pt'>{e(title)}</h1></div><p>{e(body)}</p>"
                 f"<div style='margin-top:6mm;width:{w};{'margin-inline:auto;' if key=='carte' else ''}'><img class='shot' src='{shot(key, lang, crop=(key != 'carte' and False))}'></div>"
                 f"<p class='mut' style='font-size:9.5pt;margin-top:3mm'>{e(C['note'])}</p><div class='foot'><span>Mahd · {e(C['manual'])}</span><span>{i}/{len(C['howto'])}</span></div></div>")
    h.append(f"<div class='pg cover' style='text-align:center;align-items:center'><h1 style='font-size:30pt'>{e(C['cta'])}</h1><div style='font-size:13pt;color:{PEACH};margin:3mm 0 8mm'>{e(C['cta_s'])}</div><div class='card' style='width:58mm'><img src='{qr()}' style='width:100%'></div><div style='margin-top:8mm;font-size:15pt;font-weight:700'><bdi dir='ltr'>{e(URL)}</bdi></div><div style='margin-top:3mm;font-size:12pt;color:#d6e3f2'>{e(C['contact'])} : <bdi dir='ltr'>{e(MAIL)}</bdi></div><p style='max-width:140mm;color:#d6e3f2;font-size:10.5pt;margin-top:10mm'>{e(C['priv'])}</p></div></body></html>")
    return "".join(h), None

def plus_grid(C, cols, size_t, size_s, gap, icon):
    """Grille des fonctions « en plus » : pastille d'icône + titre + une phrase."""
    cell = lambda ic, t, s: (f"<div class='pl'><div class='ic' style='width:{icon}mm;height:{icon}mm;font-size:{icon*0.55}mm'>{ic}</div>"
                             f"<div><b style='font-size:{size_t}pt'>{e(t)}</b><span style='font-size:{size_s}pt'>{e(s)}</span></div></div>")
    return f"<div style='display:grid;grid-template-columns:repeat({cols},1fr);gap:{gap}mm'>" + "".join(cell(*p) for p in C['plus']) + "</div>"
PLUS_CSS = ".pl{display:flex;gap:2.6mm;align-items:flex-start;background:#f3f7fb;border-radius:3mm;padding:2.6mm}.pl .ic{flex:none;border-radius:50%;background:#fff;border:1px solid #cfd9e6;display:flex;align-items:center;justify-content:center;font-family:'Noto Color Emoji',sans-serif}.pl b{display:block;color:@N@;line-height:1.2}.pl span{display:block;color:#4a5b70;line-height:1.35;margin-top:.8mm}".replace('@N@', NAVY)

def flyer(lang):
    C = L[lang]; d = C['dir']; logo = b64(os.path.join(A, 'logo-ar.png' if d == 'rtl' else 'logo-fr.png')); mark = b64(os.path.join(A, 'logo-mark.png'))
    chips = "".join(f"<span style='background:#ffffff1f;border:1px solid #ffffff55;border-radius:99px;padding:1.2mm 3mm;font-size:8.5pt'>{ic} {e(t)}</span>" for ic, t, _ in [C['plus'][i] for i in (1, 2, 3, 4)])
    h = [f"<html lang='{lang}' dir='{d}'><head><meta charset='utf-8'><style>{CSS}{PLUS_CSS}@page{{size:148mm 210mm;margin:0}}.pg{{width:148mm;height:210mm}}"
         ".rec{background:@N@;color:#fff;padding:12mm 11mm;display:flex;flex-direction:column}.rec h1{color:#fff;font-size:23pt;line-height:1.15;margin:6mm 0 3mm}"
         ".ver{padding:11mm 10mm}</style></head><body>".replace('@N@', NAVY)]
    h.append(f"<div class='pg rec'><div style='background:#fff;border-radius:5mm;padding:4mm;width:46mm'><img src='{logo}' style='width:100%'></div><h1>{e(C['slogan'])}</h1><div style='font-size:10.5pt;color:#d6e3f2;line-height:1.5'>{e(C['intro'])}</div>"
             f"<div style='margin-top:5mm;border-radius:3mm;overflow:hidden;border:1.5px solid #5b7da3'><img src='{shot('dashboard', lang)}' style='width:100%'></div>"
             f"<div style='display:flex;flex-wrap:wrap;gap:2mm;margin-top:5mm'>{chips}</div>"
             f"<div style='margin-top:auto;display:flex;align-items:center;gap:6mm'><div style='background:#fff;border-radius:3mm;padding:2mm;width:30mm'><img src='{qr()}' style='width:100%'></div><div><div style='font-size:14pt;font-weight:700'>{e(C['cta'])}</div><div style='font-size:9.5pt;color:{PEACH};margin:1mm 0'>{e(C['cta_s'])}</div>"
             f"<div style='font-size:9.5pt'><bdi dir='ltr'>{e(URL)}</bdi></div></div></div></div>")
    h.append(f"<div class='pg ver' style='padding-top:9mm'><h2 style='font-size:16pt;line-height:1.15'>{e(C['plus_t'])}</h2><div style='font-size:9.5pt;color:#55657a;margin:1mm 0 4mm'>{e(C['plus_s'])}</div>"
             + plus_grid(C, 1, 9.4, 7.9, 1.5, 8.5)
             + f"<div style='margin-top:3.5mm;font-size:8.3pt;color:#33465c;line-height:1.45'><b style='color:{NAVY}'>{e(C['also_t'])} :</b> {e(C['also'])}</div>"
             f"<div style='position:absolute;bottom:6mm;inset-inline:10mm;display:flex;justify-content:space-between;align-items:center;border-top:1px solid #dbe3ec;padding-top:2.5mm;font-size:9pt;color:#55657a'><span>{e(C['contact'])} : <bdi dir='ltr'>{e(MAIL)}</bdi></span><img src='{mark}' style='height:8mm'></div></div>")
    h.append("</body></html>")
    return "".join(h), None

def poster(lang):
    """Affiche A3 portrait (vectorielle : s'imprime aussi en A4)."""
    C = L[lang]; d = C['dir']; logo = b64(os.path.join(A, 'logo-ar.png' if d == 'rtl' else 'logo-fr.png')); mark = b64(os.path.join(A, 'logo-mark.png'))
    h = (f"<html lang='{lang}' dir='{d}'><head><meta charset='utf-8'><style>{CSS}{PLUS_CSS}@page{{size:297mm 420mm;margin:0}}.pg{{width:297mm;height:420mm;display:flex;flex-direction:column}}"
         ".top{background:@N@;color:#fff;padding:16mm 18mm 12mm}.top h1{color:#fff;font-size:40pt;line-height:1.1;margin:8mm 0 4mm}.mid{padding:12mm 18mm 0;flex:1}.bot{background:@N@;color:#fff;padding:10mm 18mm;display:flex;align-items:center;gap:12mm}</style></head><body>".replace('@N@', NAVY)
         + f"<div class='pg'><div class='top'><div style='display:flex;justify-content:space-between;align-items:flex-start'><div style='background:#fff;border-radius:6mm;padding:5mm;width:70mm'><img src='{logo}' style='width:100%'></div>"
         f"<div style='width:104mm;border-radius:4mm;overflow:hidden;border:2px solid #5b7da3'><img src='{shot('dashboard', lang)}' style='width:100%'></div></div>"
         f"<h1>{e(C['poster_h'])}</h1><div style='font-size:16pt;color:#d6e3f2;line-height:1.45;max-width:230mm'>{e(C['poster_s'])}</div></div>"
         f"<div class='mid'><h2 style='font-size:26pt'>{e(C['plus_t'])}</h2><div style='font-size:13pt;color:#55657a;margin:1.5mm 0 6mm'>{e(C['plus_s'])}</div>"
         + plus_grid(C, 2, 14.5, 11.5, 5, 15)
         + f"<div style='margin-top:7mm;font-size:12pt;color:#33465c;line-height:1.5'><b style='color:{NAVY}'>{e(C['also_t'])} :</b> {e(C['also'])}</div></div>"
         f"<div class='bot'><div style='background:#fff;border-radius:4mm;padding:3mm;width:46mm;flex:none'><img src='{qr()}' style='width:100%'></div>"
         f"<div style='flex:1'><div style='font-size:24pt;font-weight:700'>{e(C['cta'])}</div><div style='font-size:13pt;color:{PEACH};margin:1.5mm 0'>{e(C['cta_s'])}</div><div style='font-size:14pt'><bdi dir='ltr'>{e(URL)}</bdi></div>"
         f"<div style='font-size:12pt;color:#d6e3f2;margin-top:2mm'>{e(C['contact'])} : <bdi dir='ltr'>{e(MAIL)}</bdi></div></div><img src='{mark}' style='height:24mm;background:#fff;border-radius:4mm;padding:2mm'></div></div></body></html>")
    return h, None

def brochure(lang):
    C = L[lang]; d = C['dir']; logo = b64(os.path.join(A, 'logo-ar.png' if d == 'rtl' else 'logo-fr.png')); mark = b64(os.path.join(A, 'logo-mark.png'))
    col = lambda inner, bg='#fff', fg=INK: f"<div class='c' style='background:{bg};color:{fg}'>{inner}</div>"
    th = C['themes']
    def feat(i, n=3, bullets=True):
        t, k, s, pts = th[i]
        b = ('<ul style="font-size:8.1pt;color:#33465c;margin:1.2mm 0 0;line-height:1.35">' + ''.join(f'<li style="margin:.5mm 0">{e(x)}</li>' for x in pts[:n]) + '</ul>') if bullets else ''
        return f"<h3 style='font-size:10.5pt;margin-top:2.6mm'>{e(t)}</h3><div style='font-size:8.6pt;color:#1f3a5a;font-weight:600;line-height:1.35'>{e(s)}</div>{b}"
    def plusrow(ic, t, s):
        return (f"<div style='display:flex;gap:2mm;margin:1.8mm 0;align-items:flex-start'><div style='flex:none;width:7mm;height:7mm;border-radius:50%;background:#fff;border:1px solid #cfd9e6;display:flex;align-items:center;justify-content:center;font-size:4mm;font-family:Noto Color Emoji,sans-serif'>{ic}</div>"
                f"<div><b style='font-size:8.6pt;color:{NAVY};display:block;line-height:1.2'>{e(t)}</b><span style='font-size:7.7pt;color:#4a5b70;line-height:1.3;display:block'>{e(s)}</span></div></div>")
    # page 1 (extérieur) : [rabat | dos | couverture] ; page 2 (intérieur) : 3 colonnes
    cover = col(f"<div style='background:#fff;border-radius:4mm;padding:4mm;width:52mm;margin:6mm auto 0'><img src='{logo}' style='width:100%'></div><h1 style='color:#fff;font-size:19pt;text-align:center;margin:8mm 0 3mm'>{e(C['slogan'])}</h1><div style='font-size:9.5pt;color:#d6e3f2;text-align:center;line-height:1.5'>{e(C['intro'])}</div><div style='margin:8mm auto 0;width:48mm;border-radius:3mm;overflow:hidden'><img src='{shot('dashboard', lang)}' style='width:100%'></div>", NAVY, '#fff')
    back = col(f"<h2 style='font-size:14pt;color:#fff'>{e(C['cta'])}</h2><div style='font-size:9pt;color:{PEACH};margin:2mm 0 6mm'>{e(C['cta_s'])}</div><div style='background:#fff;border-radius:3mm;padding:3mm;width:42mm'><img src='{qr()}' style='width:100%'></div><div style='margin-top:5mm;font-size:10.5pt;font-weight:700'><bdi dir='ltr'>{e(URL.replace('https://',''))}</bdi></div><div style='margin-top:6mm;font-size:8.5pt;color:#d6e3f2;line-height:1.45'>{e(C['contact'])} : <bdi dir='ltr'>{e(MAIL)}</bdi><br><bdi dir='ltr'>{e(VITRINE.replace('https://',''))}</bdi></div><img src='{mark}' style='height:14mm;margin-top:10mm'>", BLUE, '#fff')
    flap = col(f"<h2 style='font-size:14pt'>{e(C['problem_t'])}</h2>" + "".join(f"<div style='font-size:9pt;margin:3mm 0;padding-inline-start:3mm;border-inline-start:1.2mm solid {BLUE};line-height:1.4'>{e(p)}</div>" for p in C['problem']) + f"<h2 style='font-size:13pt;margin-top:8mm'>{e(C['bullets_t'])}</h2><ul style='font-size:8.8pt;color:#33465c'>" + "".join(f"<li>{e(b_)}</li>" for b_ in C['bullets']) + "</ul>", '#f6f8fb')
    c1 = col(f"<h2 style='font-size:14pt'>{e(C['solution_t'])}</h2>" + feat(0, 3) + feat(1, 3) + feat(2, 3) + f"<div style='margin-top:3.5mm;border-radius:2mm;overflow:hidden;border:1px solid #cfd9e6'><img src='{shot('enfants', lang)}' style='width:100%'></div>")
    c2 = col(feat(3, 3) + feat(4, 2) + feat(5, 3) + feat(6, 2) + feat(7, 2) + feat(8, 2), '#eef3f9')
    c3 = col(f"<h2 style='font-size:13pt'>{e(C['plus_t'])}</h2><div style='font-size:8pt;color:#55657a;margin-bottom:1mm'>{e(C['plus_s'])}</div>" + "".join(plusrow(*p) for p in C['plus'])
             + f"<div style='margin-top:2.5mm;font-size:7.6pt;color:#33465c;line-height:1.4'><b style='color:{NAVY}'>{e(C['also_t'])} :</b> {e(C['also'])}</div>"
             + f"<h2 style='font-size:11.5pt;margin-top:3.5mm'>{e(C['steps_t'])}</h2><ol style='font-size:8.3pt;padding-inline-start:1.3em;margin:1mm 0 0'>" + "".join(f"<li>{e(x)}</li>" for x in C['steps']) + "</ol>")
    out1 = [flap, back, cover]; out2 = [c1, c2, c3]
    if d == 'rtl': out1 = out1[::-1]; out2 = out2[::-1]   # l'ordre visuel suit dir=rtl automatiquement : on garde l'ordre logique
    out1 = [flap, back, cover]; out2 = [c1, c2, c3]
    return (f"<html lang='{lang}' dir='{d}'><head><meta charset='utf-8'><style>{CSS}@page{{size:297mm 210mm;margin:0}}.pg{{width:297mm;height:210mm;display:flex;direction:{d}}}.c{{width:99mm;height:210mm;padding:11mm 9mm;overflow:hidden}}</style></head><body>"
            f"<div class='pg'>{''.join(out1)}</div><div class='pg'>{''.join(out2)}</div></body></html>"), None

JOBS = [("manual", manual, "Mahd-manuel-{l}.pdf", dict(prefer_css_page_size=True)),
        ("flyer", flyer, "Mahd-flyer-A5-recto-verso-{l}.pdf", dict(prefer_css_page_size=True)),
        ("brochure", brochure, "Mahd-depliant-A4-2-plis-{l}.pdf", dict(prefer_css_page_size=True)),
        ("poster", poster, "Mahd-affiche-A3-{l}.pdf", dict(prefer_css_page_size=True))]
if __name__ == '__main__':
    os.makedirs(OUT, exist_ok=True); only = sys.argv[1:] or [j[0] for j in JOBS]
    with sync_playwright() as p:
        b = p.chromium.launch(executable_path=os.environ.get('CHROMIUM', '/opt/pw-browsers/chromium'), args=['--no-sandbox']); pg = b.new_page()
        for name, fn, pat, opt in JOBS:
            if name not in only: continue
            for lg in ('fr', 'en', 'ar'):
                html_, _ = fn(lg); html_ = apply_ar(html_, lg); pg.set_content(html_, wait_until='load'); pg.wait_for_timeout(300)
                path = os.path.join(OUT, pat.format(l=lg)); pg.pdf(path=path, print_background=True, **opt); print(path)
        b.close()
