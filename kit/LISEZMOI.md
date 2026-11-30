# Kit Mahd pour la vitrine JawlaDev (2026-11-29)

Tout est généré à partir de la **démo fictive** (aucun client réel, aucune donnée personnelle ; les numéros affichés dans les captures sont inventés). Adresse : `https://mahd.jawladev.com/`, contact `contact@jawladev.com`. Aucun numéro de téléphone, aucune adresse GitHub (norme vitrine de novembre 2026).

| Dossier | Contenu | Destination dans la vitrine |
| --- | --- | --- |
| `docs/` | `Mahd-presentation-<fr/en/ar>.pptx` (11 diapos, arabe de droite à gauche), `Mahd-manuel-<fr/en/ar>.pdf` (8 étapes avec captures), `Mahd-flyer-A5-recto-verso-<l>.pdf`, `Mahd-depliant-A4-2-plis-<l>.pdf` | `assets/docs/` (onglet « Documents » du panneau, jamais sur les pages publiques) |
| `social/` | 3 visuels `carre/story/paysage-<l>.jpg`, série `f1..f6-carre/story-<l>.jpg` (une fonctionnalité = un thème du `pitch`), `video-30s-<l>.mp4`, `textes.json` (3 textes par langue + 6 textes de série, `{lien}` = lien suivi) | `assets/docs/social/mahd/` ; textes à reporter dans `admin/reseaux-data.js` et `assets/docs/social/series.json` |
| `emails/` | premier contact, direction, relance (HTML prêts à envoyer) et message court (`.txt`), en FR / EN / AR | onglet « Documents » / envoi depuis la boîte `contact@` |
| `pitch.json` | `pitch` (intro, thèmes, outro) et accroche en FR / EN / AR | fiche `mahd` dans `assets/data.js` |
| `captures/` | captures de la démo (bureau 1280×800 @2, téléphone), FR et AR | `shots` de la fiche (utiliser les versions `-ar` pour `srcAr`) |
| `src/` | scripts de génération (`build_pptx.py`, `build_pdf.py`, `build_social.py`, `build_video.py`, `build_texts.py`, `content.py` = tous les textes) | à relancer si l'application change |

Régénérer : lancer l'application avec la démo (`'demo' => true`), refaire les captures, puis `python3 kit/src/build_*.py`.

Limites connues : l'anglais réutilise les captures françaises (l'application n'a pas d'interface anglaise) ; l'aide intégrée « ? » de l'application n'est pas faite ; les traductions arabes doivent être relues par un locuteur arabe ; les e-mails sont signés « Rayane M. — JawlaDev » sans téléphone ni Gmail (la norme `kitcom` de `lib` en prévoit, la norme vitrine de novembre 2026 les interdit : à trancher par le propriétaire).
