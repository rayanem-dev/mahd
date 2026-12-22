# Kit Mahd pour la vitrine JawlaDev (mis à jour le 2026-12-22)

Tout est généré à partir de la **démo fictive** (aucun client réel, aucune donnée personnelle ; les numéros affichés dans les captures sont inventés). Adresse : `https://mahd.jawladev.com/`, contact `mahd@jawladev.com`. Aucun numéro de téléphone, aucune adresse GitHub (norme vitrine de novembre 2026).

| Dossier | Contenu | Destination dans la vitrine |
| --- | --- | --- |
| `docs/` | `Mahd-presentation-<fr/en/ar>.pptx` (14 diapos, arabe de droite à gauche), `Mahd-manuel-<fr/en/ar>.pdf` (13 étapes avec captures), `Mahd-flyer-A5-recto-verso-<l>.pdf` (recto accroche + verso « Ce que Mahd apporte en plus », 8 fonctions), `Mahd-affiche-A3-<l>.pdf` (A3 vectoriel, s'imprime aussi en A4), `Mahd-depliant-A4-2-plis-<l>.pdf` | `assets/docs/` (onglet « Documents » du panneau, jamais sur les pages publiques) |
| `social/` | 3 visuels `carre/story/paysage-<l>.jpg`, série `f1..f9-carre/story-<l>.jpg` (une fonctionnalité = un thème du `pitch`), `video-30s-<l>.mp4`, `textes.json` (3 textes par langue + 6 textes de série, `{lien}` = lien suivi) | `assets/docs/social/mahd/` ; textes à reporter dans `admin/reseaux-data.js` et `assets/docs/social/series.json` |
| `emails/` | premier contact, direction, relance (HTML prêts à envoyer) et message court (`.txt`), en FR / EN / AR | onglet « Documents » / envoi depuis la boîte `contact@` |
| `pitch.json` | `pitch` (intro, thèmes, outro) et accroche en FR / EN / AR | fiche `mahd` dans `assets/data.js` |
| `captures/` | captures de la démo (bureau 1280×800 @2, téléphone), FR, AR et EN (`src/build_extra.py` puis `src/build_captures.py`) | `shots` de la fiche (utiliser les versions `-ar` pour `srcAr`) |
| `src/` | scripts de génération (`build_pptx.py`, `build_pdf.py`, `build_social.py`, `build_video.py`, `build_texts.py`, `content.py` = tous les textes) | à relancer si l'application change |

Régénérer : lancer l'application en local avec la démo (`'demo' => true`, base jetable, `tests/router.php`), puis pour chaque langue `python3 kit/src/build_extra.py <url> <l>` (saisit par l'interface des données fictives : consentements, 6 illustrations de jouets sans visage, dépenses, salaires) et `python3 kit/src/build_captures.py <url> <l>` (dont l'espace parents sur téléphone), puis `python3 kit/src/build_texts.py`, `build_pptx.py`, `build_pdf.py`, `build_social.py`, `build_video.py`.

Mise à jour du 2026-12-05 : tableau de bord à jauges, équipe et droits, espace parents, photos avec accord des parents, dépenses et rapports (9 thèmes, 13 étapes de manuel), captures fr / ar / en toutes refaites, interface anglaise mentionnée, connexion par code de crèche.

Police arabe : **Cairo** (licence SIL OFL, `fonts/Cairo.ttf` + `fonts/OFL.txt`) pour les PDF, les visuels, les vidéos, les e-mails arabes (avec repli Tahoma) et les présentations arabes. Les PDF et visuels l'embarquent ; les `.pptx` la désignent par son nom : **installer `fonts/Cairo.ttf`** sur l'ordinateur qui ouvre la présentation (PowerPoint n'embarque pas la police ici), sinon Windows en choisit une autre.

Limites connues : l'aide intégrée « ? » de l'application n'est pas faite ; les traductions arabes doivent être relues par un locuteur arabe ; le texte de consentement photo est à faire valider par un juriste (le kit n'affirme aucune conformité légale) ; les e-mails sont signés « JawlaDev » seul, sans téléphone ni Gmail (décision du propriétaire, 2026-12-01) ; le graphique de présences de la démo est peu rempli (une seule journée de données fictives).

Mise à jour du 2026-12-07 : flyers enrichis et **affiches A3** (fr / en / ar) qui mettent en avant 8 fonctions propres à Mahd (`plus` dans `src/content.py`, dessinées par `build_pdf.py flyer poster`) : crèche à votre image, qui dépose / qui récupère, photos avec accord, pointage du personnel désigné par la direction, rapport du jour par e-mail, sauvegardes maîtrisées, journal, aide et assistance intégrées. Aucune affirmation de conformité légale ni de comparaison avec d'autres produits.

Mise à jour du 2026-12-08 : l'intérieur du dépliant A4 (page 2) est enrichi : les 9 fonctions de base avec leurs 2 à 3 points chacune, et une colonne « Ce que Mahd apporte en plus » (8 fonctions) avec la ligne « Et aussi » et les 4 étapes.

