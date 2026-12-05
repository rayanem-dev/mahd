# -*- coding: utf-8 -*-
"""Police arabe des kits : Cairo (SIL OFL, kit/fonts/Cairo.ttf, variable : lettres latines et arabes, graisses 200 à 1000)."""
import os, base64
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..')); TTF = os.path.join(ROOT, 'kit', 'fonts', 'Cairo.ttf')
AR_FONT = 'Cairo'

def cairo_style():
    """Bloc <style> à injecter dans une page HTML arabe : police intégrée (donc identique partout) et appliquée à tout le texte."""
    data = base64.b64encode(open(TTF, 'rb').read()).decode()
    return ("<style>@font-face{font-family:'Cairo';font-weight:200 1000;font-style:normal;src:url(data:font/ttf;base64," + data + ") format('truetype')}"
            "html,body,*{font-family:'Cairo',sans-serif!important}</style>")

def apply_ar(html, lang):
    return html.replace('</head>', cairo_style() + '</head>', 1) if lang == 'ar' else html
