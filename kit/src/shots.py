# -*- coding: utf-8 -*-
"""Captures « téléphone » mises en page sur un fond clair au format écran (16/9 ou 16/10) pour les documents et visuels."""
import os
from PIL import Image, ImageDraw, ImageFilter
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..')); CAP = os.path.join(ROOT, 'kit', 'captures')
PHONE = {'portail': 'mobile-portail'}

def phone_on_canvas(key, lang, ratio, bg='#e8eff8'):
    """Le téléphone, centré et plus haut que large, sur un fond aux dimensions d'une capture bureau."""
    src = Image.open(os.path.join(CAP, f"{PHONE[key]}-{lang if lang in ('ar', 'en') else 'fr'}.png")).convert('RGB')
    W = 2560; H = int(W / ratio); canvas = Image.new('RGB', (W, H), bg)
    h = int(H * 0.92); w = int(src.width * h / src.height); ph = src.resize((w, h), Image.LANCZOS)
    x, y = (W - w) // 2, (H - h) // 2
    sh = Image.new('RGBA', (W, H), (0, 0, 0, 0)); ImageDraw.Draw(sh).rounded_rectangle((x + 10, y + 22, x + w + 10, y + h + 22), 60, fill=(31, 58, 90, 70))
    canvas.paste(Image.alpha_composite(canvas.convert('RGBA'), sh.filter(ImageFilter.GaussianBlur(28))).convert('RGB'))
    mask = Image.new('L', (w, h), 0); ImageDraw.Draw(mask).rounded_rectangle((0, 0, w, h), 56, fill=255); canvas.paste(ph, (x, y), mask)
    ImageDraw.Draw(canvas).rounded_rectangle((x - 4, y - 4, x + w + 4, y + h + 4), 60, outline='#9fb4cf', width=8)
    return canvas
