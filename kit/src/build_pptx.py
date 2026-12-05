# -*- coding: utf-8 -*-
import sys, io, os
sys.path.insert(0, os.path.dirname(__file__))
from content import L, URL, VITRINE, MAIL, BLUE, NAVY, PEACH, INK
from pptx import Presentation
from pptx.util import Inches, Pt, Emu
from pptx.dml.color import RGBColor
from pptx.enum.text import PP_ALIGN, MSO_ANCHOR
from pptx.enum.shapes import MSO_SHAPE
from pptx.oxml.ns import qn
import segno
from PIL import Image
from shots import PHONE, phone_on_canvas
from fonts import AR_FONT

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
CAP = os.path.join(ROOT, 'kit', 'captures'); OUT = os.path.join(ROOT, 'kit', 'docs'); os.makedirs(OUT, exist_ok=True)
TMP = '/tmp/kitwork'; os.makedirs(TMP, exist_ok=True)
rgb = lambda h: RGBColor.from_string(h.lstrip('#').upper())

def qr_png(path, dark=NAVY):
    segno.make(URL, error='m').save(path, scale=14, border=1, dark=dark, light='#ffffff')

def shot(key, lang, w=1600):
    src = os.path.join(CAP, f"{key}-{lang if lang in ('ar', 'en') else 'fr'}.png")
    im = phone_on_canvas(key, lang, 16/9) if key in PHONE else Image.open(src).convert('RGB')
    if key in PHONE: pass
    elif key == 'carte':   # petite carte : recadrer autour
        im = im.crop((int(im.width*.30), int(im.height*.02), int(im.width*.70), int(im.height*.66)))
    else:
        im = im.crop((0, 0, im.width, int(im.width*9/16)))
    im.thumbnail((w, w)); p = f"{TMP}/{key}-{lang}.jpg"; im.save(p, quality=88); return p

def para(tf, text, size, color=INK, bold=False, rtl=False, align=None, first=False, space=0):
    p = tf.paragraphs[0] if first else tf.add_paragraph()
    r = p.add_run(); r.text = text; f = r.font; f.size = Pt(size); f.bold = bold; f.color.rgb = rgb(color); f.name = AR_FONT if rtl else 'Arial'
    if rtl:   # police arabe + complexe (cs) pour que PowerPoint l'applique aux lettres arabes
        rPr = r._r.get_or_add_rPr()
        for tag in ('a:ea', 'a:cs'):
            el = rPr.makeelement(qn(tag), {'typeface': AR_FONT}); rPr.append(el)
    p.alignment = align if align is not None else (PP_ALIGN.RIGHT if rtl else PP_ALIGN.LEFT)
    if rtl: p._p.get_or_add_pPr().set('rtl', '1')
    if space: p.space_after = Pt(space)
    return p

def box(sl, x, y, w, h, fill=None, line=None, shape=MSO_SHAPE.RECTANGLE):
    s = sl.shapes.add_shape(shape, Inches(x), Inches(y), Inches(w), Inches(h))
    if fill: s.fill.solid(); s.fill.fore_color.rgb = rgb(fill)
    else: s.fill.background()
    if line: s.line.color.rgb = rgb(line); s.line.width = Pt(1)
    else: s.line.fill.background()
    s.shadow.inherit = False
    return s

def text(sl, x, y, w, h, anchor=MSO_ANCHOR.TOP):
    t = sl.shapes.add_textbox(Inches(x), Inches(y), Inches(w), Inches(h)); tf = t.text_frame; tf.word_wrap = True; tf.vertical_anchor = anchor
    tf.margin_left = tf.margin_right = Inches(.05); return tf

def build(lang):
    C = L[lang]; rtl = C['dir'] == 'rtl'
    prs = Presentation(); prs.slide_width = Inches(13.333); prs.slide_height = Inches(7.5)
    blank = prs.slide_layouts[6]
    logo = os.path.join(ROOT, 'public', 'assets', 'logo-ar.png' if rtl else 'logo-fr.png')
    mark = os.path.join(ROOT, 'public', 'assets', 'logo-mark.png')
    qrp = f"{TMP}/qr.png"; qr_png(qrp)
    X = lambda x, w: 13.333 - x - w if rtl else x   # miroir pour l'arabe

    def base(title=None, n=None):
        sl = prs.slides.add_slide(blank)
        box(sl, 0, 0, 13.333, 7.5, fill='#f6f4f9' if False else '#ffffff')
        box(sl, 0, 0, 13.333, .18, fill=BLUE)
        if title:
            tf = text(sl, X(.7, 11.9), .5, 11.9, .9, MSO_ANCHOR.MIDDLE); para(tf, title, 32, NAVY, True, rtl, first=True)
        sl.shapes.add_picture(mark, Inches(X(12.15, .6)), Inches(6.7), height=Inches(.6))
        tf = text(sl, X(.7, 6), 6.95, 6, .35); para(tf, f"{C['name']} · JawlaDev", 11, '#7a8794', False, rtl, first=True)
        return sl

    # 1 couverture
    sl = prs.slides.add_slide(blank); box(sl, 0, 0, 13.333, 7.5, fill=NAVY); box(sl, 0, 5.6, 13.333, 1.9, fill=BLUE)
    box(sl, X(.9, 4.6), 1.0, 4.6, 4.2, fill='#ffffff', shape=MSO_SHAPE.ROUNDED_RECTANGLE).adjustments[0] = .06
    sl.shapes.add_picture(logo, Inches(X(1.4, 3.6)), Inches(1.25), height=Inches(3.6))
    tf = text(sl, X(5.9, 6.7), 1.5, 6.7, 3.4, MSO_ANCHOR.MIDDLE)
    para(tf, C['tag'], 20, PEACH, True, rtl, first=True, space=8); para(tf, C['slogan'], 40, '#ffffff', True, rtl, space=10); para(tf, C['intro'], 17, '#d6e3f2', False, rtl)
    tf = text(sl, X(.9, 11.5), 5.95, 11.5, 1.0, MSO_ANCHOR.MIDDLE); para(tf, C['cta'] + '  →  ' + URL.replace('https://','').rstrip('/'), 24, '#ffffff', True, rtl, first=True)

    # 2 problème
    sl = base(C['problem_t'])
    for i, line in enumerate(C['problem']):
        y = 1.8 + i * 1.12
        box(sl, X(.8, 11.7), y, 11.7, .95, fill='#eef3f9', shape=MSO_SHAPE.ROUNDED_RECTANGLE).adjustments[0] = .15
        box(sl, X(.8, .12), y, .12, .95, fill=BLUE)
        tf = text(sl, X(1.1, 11.2), y, 11.2, .95, MSO_ANCHOR.MIDDLE); para(tf, line, 20, INK, False, rtl, first=True)

    # 3 solution
    sl = base(C['solution_t'])
    tf = text(sl, X(.8, 5.6), 1.7, 5.6, 4.6); para(tf, C['intro'], 20, INK, False, rtl, first=True, space=14)
    tf = text(sl, X(.8, 5.6), 4.4, 5.6, 1.9); para(tf, C['priv'], 14, '#55657a', False, rtl, first=True)
    box(sl, X(6.9, 5.7), 1.7, 5.7, 4.6, fill='#eef3f9', shape=MSO_SHAPE.ROUNDED_RECTANGLE).adjustments[0] = .05
    tf = text(sl, X(7.2, 5.1), 1.9, 5.1, .6); para(tf, C['bullets_t'], 22, NAVY, True, rtl, first=True)
    tf = text(sl, X(7.2, 5.1), 2.6, 5.1, 3.5)
    for i, b in enumerate(C['bullets']): para(tf, ('✓  ' if not rtl else '') + b + ('  ✓' if rtl else ''), 14, INK, False, rtl, first=(i == 0), space=8)

    # 4-9 : une diapositive par thème
    for (title, key, sub, pts) in C['themes']:
        sl = base(title)
        tf = text(sl, X(.7, 5.0), 1.5, 5.0, .9); para(tf, sub, 20, BLUE, True, rtl, first=True)
        tf = text(sl, X(.7, 5.0), 2.5, 5.0, 4.0)
        for i, p_ in enumerate(pts): para(tf, p_, 16, INK, False, rtl, first=(i == 0), space=12)
        img = shot(key, lang); w = 7.0 if key != 'carte' else 5.0
        im = Image.open(img); h = w * im.height / im.width
        box(sl, X(5.95, w + .12), 1.55, w + .12, h + .12, fill='#d3dde9', shape=MSO_SHAPE.ROUNDED_RECTANGLE).adjustments[0] = .02
        sl.shapes.add_picture(img, Inches(X(6.01, w)), Inches(1.61), width=Inches(w))

    # 10 comment ça marche
    sl = base(C['steps_t'])
    for i, s in enumerate(C['steps']):
        x = .8 + i * 3.1
        box(sl, X(x, 2.85), 2.2, 2.85, 2.6, fill='#eef3f9', shape=MSO_SHAPE.ROUNDED_RECTANGLE).adjustments[0] = .08
        c = box(sl, X(x + 1.0, .85), 2.4, .85, .85, fill=BLUE, shape=MSO_SHAPE.OVAL)
        tf = c.text_frame; para(tf, str(i + 1), 26, '#ffffff', True, False, first=True, align=PP_ALIGN.CENTER); tf.vertical_anchor = MSO_ANCHOR.MIDDLE
        tf = text(sl, X(x + .1, 2.65), 3.4, 2.65, 1.7); para(tf, s, 16, INK, False, rtl, first=True, align=PP_ALIGN.CENTER)

    # 11 appel à l'action
    sl = prs.slides.add_slide(blank); box(sl, 0, 0, 13.333, 7.5, fill=NAVY)
    tf = text(sl, X(.9, 7.2), 1.6, 7.2, 3.6, MSO_ANCHOR.MIDDLE)
    para(tf, C['cta'], 38, '#ffffff', True, rtl, first=True, space=12); para(tf, C['cta_s'], 18, PEACH, False, rtl, space=18)
    para(tf, URL, 22, '#ffffff', True, False, align=PP_ALIGN.RIGHT if rtl else PP_ALIGN.LEFT, space=8); para(tf, f"{MAIL}  ·  {VITRINE.replace('https://','')}", 16, '#d6e3f2', False, False, align=PP_ALIGN.RIGHT if rtl else PP_ALIGN.LEFT)
    box(sl, X(9.0, 3.3), 1.9, 3.3, 3.3, fill='#ffffff', shape=MSO_SHAPE.ROUNDED_RECTANGLE).adjustments[0] = .05
    sl.shapes.add_picture(qrp, Inches(X(9.15, 3.0)), Inches(2.05), width=Inches(3.0))
    sl.shapes.add_picture(mark, Inches(X(.9, .9)), Inches(.5), height=Inches(.9))
    out = os.path.join(OUT, f"Mahd-presentation-{lang}.pptx"); prs.save(out); return out

if __name__ == '__main__':
    for lg in ('fr', 'en', 'ar'): print(build(lg))
