# Passation — état courant de Mahd

_Dernière mise à jour : 2026-12-03 (mot de passe oublié)_

## Produit
Mahd (مهد) — gestion de crèches multi-crèches, PHP 8 + MySQL, hébergement mutualisé, interface ar (RTL) / fr. Logo : « M » en berceau (`public/assets/logo-*.png`).

## Modules en place
Tableau de bord · Enfants (dossier, carte QR) · Parents · Personnel · Présences (scan QR / saisie) · Paiements (mensuels, reçus) · Communication (WhatsApp `wa.me`, journal) · Réglages (modèles de messages) · Multi-crèches (rôles super / director / staff).

## Installation et déploiement
Base MySQL → `public/install.php` (crée `config.php`, tables, migrations, 1re crèche, super admin, **secret de déploiement**). Racine web = `public/`.
Déploiement automatique : push sur `main` → CI (lint + migrations sur MySQL) → FTPS → `deploy-migrate.php` (voir `docs/DEPLOIEMENT.md`). Cible : https://mahd.jawladev.com. Secrets GitHub à créer par le propriétaire : `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_DIR`, `DEPLOY_TOKEN`.

## Contrat JawlaDev (2026-11-29)
- **Bas de page** : briques `basdepage` et `boutoninstaller` copiées de `rayanem-dev/lib` (`public/assets/`, `public/sw.js`), branchées par `src/chrome.php` (langue pilotée par le serveur, `?lang=`). Version = `APP_VERSION` (`src/bootstrap.php`) **identique** à `public/version.json` (contrôlé par `tests/smoke.php`) : à incrémenter à chaque livraison (`AAAA.MM.JJ.n`).
- **Contrat** : `public/version.json`, `icon-512.png`, `manifest.json`, icônes, `.htaccess` (HTTPS, CORS `https://jawladev.com`, `camera=(self)` pour le scan). Aucune adresse github.io.
- **Démo en un clic** (`src/demo.php`, `config.php` : `'demo' => true`) : bouton « Essayer la démo » ou `demo` / `demo` ; crèche fictive isolée, recréée si > 30 min ou si la langue change ; compte `demo` non modifiable.
- **Légal** : pages publiques `?p=confidentialite` et `?p=conditions` (`src/legal.php`, FR/AR ; loi 18-07, ANPDP) : **à faire valider par un juriste**.
- **Kit vitrine** : `kit/` (voir `kit/LISEZMOI.md`). Annonce « prête pour la vitrine » = au propriétaire / à la session vitrine après vérification de l'adresse.
- Thème sombre : variables `:root[data-theme="dark"]` dans `app.css`.

- **Installateur** (2026-12-01) : `MySQL server has gone away` (2006) sur hébergement mutualisé → une reconnexion automatique par instruction du schéma, message d'aide (essayer `127.0.0.1`, privilèges de l'utilisateur dans cPanel), formulaire repeuplé après erreur (sauf mots de passe). Version `2026.12.01.1`.

- **Anglais** (2026-12-01) : `src/lang_en.php` (255 clés ; une clé absente retombe sur le français). Sélecteur de langue du bas de page : FR / AR / EN. Pages légales : pas de version anglaise validée → repli sur le français. Données de la démo : en anglais l'interface est anglaise mais les données fictives restent en français.
- **Kit** : e-mails signés « JawlaDev » seul ; contact `mahd@jawladev.com` (kit, pages légales) ; PDF et présentations régénérés. À refaire : captures `?lang=en` pour la version anglaise du kit.
- **Secrets GitHub** à créer : `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_DIR`, `DEPLOY_TOKEN` (après l'installation) ; options `FTP_PROTOCOL`, `APP_URL` ; `ANTHROPIC_API_KEY` pour l'agent Mahd (`mahd.yml`).

- **Export des paiements** (2026-12-02) : onglet Paiements → « Exporter Excel » (CSV UTF-8, séparateur `;`, cellules neutralisées contre l'injection de formules) et « Version PDF / imprimer » (impression du navigateur). Retiré de « Autres étapes ». Version `2026.12.02.1`.

- **Racine du site** (2026-12-02) : l'hébergeur n'expose à PHP que le dossier racine. Racine du document = dossier du dépôt (pas `public/`) ; `.htaccess` racine = HTTPS + blocage de `src/ views/ sql/ storage/…` + réécriture vers `public/`. Symptôme si mal réglé : 500 et `require(.../src/bootstrap.php) No such file`. Diagnostic (`diag.php`, workflow FTP) retiré ; installation en cours.

- **Kit anglais** (2026-12-02) : démo en anglais (`src/demo.php`, libellés traduits), captures `kit/captures/*-en.png` générées par `kit/src/build_captures.py` (app locale + démo), manuel / flyer / dépliant / présentation / visuels / vidéo en anglais régénérés. Les captures fr/ar (2026-11-29) n'ont pas les boutons d'export des paiements. Version `2026.12.02.2`.

- **Multisite** (2026-12-03, migration `003_multisite.sql`, version `2026.12.03.1`) : vente à plusieurs crèches.
  - Parcours : démo publique → demande d'évaluation (`?p=evaluation`, anti-spam : honeypot + 3/heure/IP) → le super admin la convertit (page **Clients**, crée crèche + directeur, mot de passe provisoire affiché une seule fois, lien WhatsApp de bienvenue) → essai gratuit (14 j, paramétrable) → licence payante au forfait mensuel (5000 DA par défaut, prix par client possible).
  - États (`src/multisite_core.php`, logique pure testée dans `tests/smoke.php`) : essai / actif / **grâce** (7 j après expiration, lecture seule : tout POST refusé) / suspendu (page `views/licence.php`). Les crèches existantes à la migration = actives sans limite.
  - Paiements : onglet Clients → reçu simple ou facture (réglage), numérotation par type ; un paiement prolonge à partir de la fin en cours.
  - **Accès support** : le super admin se connecte « à la place » d'un utilisateur (accès total, durée 30 min paramétrable, coupé automatiquement), bandeau « Retour à l'administration », journal `ms_audit` visible du directeur dans Réglages.
  - Couche BDD tolérante aux tables absentes (déploiement FTP avant migrations). Pas de relance automatique : bandeaux + liens `wa.me`.
  - À faire plus tard : enregistrer la brique `multisite` dans `lib` ; valider juridiquement les conditions (essai, licence, accès support) ; tests d'isolation de tous les modules, sauvegardes.

- **Isolation + sauvegardes** (2026-12-03, version `2026.12.03.2`).
  - Isolation : `tests/isolation.sh` (base jetable + serveur PHP local) lance `tests/isolation.py` (deux crèches ; A lit et écrit avec les identifiants de B sur toutes les pages : rien ne fuit, 0 ligne de B modifiée, 67 contrôles) puis `tests/backup.php` (45 contrôles). `tests/audit_sql.php` : toute requête sur une table métier doit contenir `creche_id` (liste blanche justifiée pour l'unicité globale e-mail / code QR). Les trois tournent en CI avant déploiement. Durcissement : les écritures par identifiant (présences, documents, liaisons parent/enfant, messages, utilisateurs) filtrent aussi par `creche_id`.
  - Sauvegardes : Clients → onglet **Sauvegardes** (super admin) : sauvegarde manuelle, téléchargement, import, restauration (saisir RESTAURER ; une sauvegarde « avant-restauration » est faite d'abord ; SQL validé avant exécution, zip-slip bloqué). Contenu : `database.sql` + `documents/` + `manifest.json` dans `storage/backups/` (non déployé, bloqué au web). **Tâche planifiée** : l'hébergeur appelle chaque jour `https://mahd.jawladev.com/backup-cron.php?token=…` (adresse complète affichée dans l'onglet) ; les 14 dernières sauvegardes auto sont gardées. Alerte si la dernière a plus de 48 h. **Garder une copie hors du serveur** (téléchargement).

- **Mot de passe oublié** (2026-12-03, migration `004_password_resets.sql`, version `2026.12.03.3`) : lien « Mot de passe oublié ? » sur la connexion → `?p=forgot` (e-mail) → lien `?p=reset&t=…` envoyé par `mail()` (jeton aléatoire, **seule l'empreinte est stockée**, valable 2 h, usage unique, réponse identique que le compte existe ou non). Limites : 6 demandes/h/IP et 3/h/compte (sur les demandes seulement). **Pas de verrouillage après échecs de connexion** (décision du propriétaire : indulgence). Secours si l'e-mail n'arrive pas (`mail()` peu fiable en mutualisé) : le directeur change le mot de passe d'un employé (page Utilisateurs) ; l'éditeur génère un lien pour n'importe quel compte (Clients → Modifier → 🔑) avec bouton WhatsApp. Journal `ms_audit` : `pw_reset_request|link|done`. Tests : section 6 de `tests/isolation.py`.
- **Journal d'activité + rapports + exports Excel/PDF** (2026-12-04, migration `005_journal_rapports.sql`, version `2026.12.04.1`) : `src/activity.php` journalise (crochet unique `act_watch()` dans `public/index.php`, POST seulement, uniquement si une écriture SQL a eu lieu) ; page `?p=activity` réservée au directeur, durée illimitée, filtres, export. `?p=report` + `src/report.php` : rapport journalier (présents, absents, retards, encaissé, jauge mois, impayés, promesses, alertes, remarques, activité) et récap hebdo ; envoi auto réglable (défaut 18:30, dim→jeu, hebdo dimanche sur 7 jours), destinataires = directeurs + adresses en plus, idempotence via `report_log` (3 échecs max/jour). **Cron unique** `/cron.php?token=…` (URL dans Clients → Sauvegardes ; toutes les 15 min) = rapports + sauvegarde quotidienne ; `backup-cron.php` conservé. **SMTP** : bloc `'smtp'` dans `config.php` (boîte `mahd@jawladev.com`), bouton « mail de test » dans Clients → Sauvegardes ; repli `mail()`. Exports : vrais `.xlsx` (`src/xlsx.php`, sans bibliothèque) pour paiements, enfants, journal, rapport ; PDF = page imprimable (`src/doc.php`, Imprimer → Enregistrer en PDF). Tests : sections 7-9 de `tests/isolation.py` (faux serveur SMTP inclus).
- **Recherche instantanée + reçu de paiement partageable** (2026-12-04, migration `006_recu_parent_email.sql`, version `2026.12.04.2`) : `public/assets/app.js` filtre au fil de la frappe (`input[data-live="sélecteur"]` : enfants, parents, personnel, paiements, messages en file, présence ; accents/casse/voyelles arabes ignorés, mots dans n'importe quel ordre, téléphone sans espaces, 1 faute tolérée) ; le champ de scan de la présence filtre aussi et **valide seul** un code exact (`data-codes`) ; le journal se recharge par requête (`form[data-live-fetch]`, zone `#live-region`). Test : `tests/live_search.js`. **Reçu** (`src/receipt.php`) : après chaque paiement, redirection vers un reçu compact (A6, mobile) avec total dû, total versé, **reste à payer** (paiement partiel) ou **payé en totalité** + historique des versements (reste calculé à la date du versement). Lien public à jeton (`?p=receipt&t=…`, 96 bits, sans session, `noindex`) ; le parent le reçoit par **e-mail automatiquement** s'il a une adresse (nouveau champ e-mail sur la fiche parent ; désactivable : réglage `rc_auto_email`=0) et par **WhatsApp en un clic** (bouton sur la page du reçu + message en file « paiement reçu » avec lien et reste). PDF = Imprimer → Enregistrer en PDF (pas de bibliothèque PDF). Réglage facultatif `config.php` : `'public_url' => 'https://mahd.jawladev.com'` (sinon déduit de la requête). Tests : section 10 de `tests/isolation.py`.
- **Portail parents** (2026-12-04, migration `007_portail_parents.sql`, version `2026.12.04.3`) : espace en **lecture seule** `?p=portal` (présence du jour et 14 jours, mensualités avec reste / soldé, derniers paiements avec lien du reçu, messages reçus). Le directeur invite un parent depuis sa fiche (Parents → modifier → « Espace parents ») : lien d'invitation à usage unique valable 7 jours (empreinte seule stockée), à envoyer par WhatsApp ou copier ; le parent choisit son mot de passe (`?p=portal_setup`). Connexion par téléphone (9 derniers chiffres) ou e-mail ; session séparée (`$_SESSION['portal']`) : aucun accès aux pages de l'équipe. Désactivation / réactivation par le directeur (coupe la session aussitôt) ; crèche désactivée ou licence suspendue = accès coupé. Aucun blocage après échecs. Journal : `parent.portal_invite|off|on`. Tests : section 11 de `tests/isolation.py`. À savoir : un parent lié à plusieurs enfants les voit tous ; le portail n'affiche que les enfants inscrits (statut actif).
- **Parent dès l'inscription** (2026-12-04, version `2026.12.04.4`, aucune migration) : le formulaire « Ajouter un enfant » propose un parent existant (fratrie) ou un nouveau (nom, relation, téléphone, e-mail) et le lie tout de suite ; le bloc « Parents » est remonté en haut de la fiche enfant ; alertes « Aucun parent lié » / « Pas de téléphone » sur la fiche et dans la liste (sans parent : ni WhatsApp, ni reçu envoyé, ni portail). Un parent d'une autre crèche est refusé. Tests : section 12 de `tests/isolation.py`.
- **E-mails au nom de la crèche** (2026-12-04, version `2026.12.04.5`, aucune migration) : un seul SMTP pour toute la plateforme (`mahd@jawladev.com`, `config.php`), utilisé surtout pour le **rapport journalier**. L'expéditeur affiché = nom de la crèche ; « Répondre à » = réglage `contact_email` (Réglages → E-mail de la crèche, ignoré s'il est invalide). L'adresse d'envoi reste celle de Mahd (SPF/DKIM ; pas de boîte par crèche : décision du propriétaire, les parents reçoivent surtout via WhatsApp). Personnalisation du site/logo par crèche : plus tard, par la crèche elle-même. Tests : section 13 de `tests/isolation.py`.
- **Diagnostic SMTP** (2026-12-04, version `2026.12.04.6`) : `mail_diag()` (src/mailer.php) explique pourquoi le SMTP n'est pas pris en compte (fichier `config.php` lu + date de modification, clés trouvées — jamais les valeurs —, bloc `smtp` absent / sans `host`), affiché sous l'alerte SMTP de la page Rapport et dans Clients → Sauvegardes. Message « Aucun destinataire valide » : indique d'ajouter une adresse dans « Autres adresses e-mail » ou un e-mail valide au compte directeur (le compte démo a l'identifiant `demo`, qui n'est pas un e-mail). Hébergeur : serveur mail `mail.supremecluster.com`, SMTP SSL 465.
- **Correctif `$cfg`** (2026-12-04, version `2026.12.04.7`) : les vues s'exécutent dans la portée globale ; `$cfg` y est la **même variable** que `$GLOBALS['cfg']` (configuration de l'application). `views/report.php` l'écrasait avec les réglages du rapport → la page affichait « SMTP non configuré » alors que `config.php` était bon (le diagnostic l'a révélé). Renommé `$rcfg`. **Règle : ne jamais nommer une variable de vue `$cfg`, `$lang`** (globales de l'application). Test de non-régression : section 14 de `tests/isolation.py`.
- **Formulaire du rapport harmonisé** (2026-12-04, version `2026.12.04.8`) : 4 cartes alignées (Envoi quotidien, Destinataires, Options, Résumé hebdomadaire), cases à cocher en ligne, jours d'envoi en pastilles cliquables, clair/sombre et mobile ; classes `.rpf`, `label.chip` dans `app.css` (le style global `label` mettait les cases au-dessus du texte : utiliser `label.check` pour une case en ligne).
- **« Envoyer maintenant » enregistre d'abord les réglages** (2026-12-04, version `2026.12.04.9`) : petit script en bas de `views/report.php` qui envoie le formulaire de réglages (fetch) avant l'envoi, pour que les adresses saisies mais non enregistrées soient prises en compte. Vérifié avec Playwright (adresse saisie → ligne « Destinataires » correcte).

## Gouvernance
- Mahd est le seul responsable ; les autres agents passent par une issue `@mahd` (voir `CLAUDE.md`).
- `main` protégée : PR obligatoire + approbation propriétaire (voir `docs/ACTIVATION.md`).

## À savoir / pièges
- Pas d'envoi WhatsApp automatique : file « À envoyer » + lien `wa.me` (clic humain).
- `storage/` (documents des enfants) n'est pas déployé ni versionné : à sauvegarder avec la base ; bloqué à l'accès web par `.htaccess` et servi seulement via `p=doc`.
- Scan caméra : HTTPS + `BarcodeDetector` (Chrome Android). Lecteur USB OK partout.
- Schéma = `sql/schema.sql` (base v0) + `sql/migrations/NNN_*.sql` (suivies dans `schema_migrations`). Tout changement de schéma = nouvelle migration, jamais modifier une migration déployée.
- Les `if (in_array($_GET['x'] ?? 'défaut', …) ? $_GET['x'] : …)` sont un piège (valeur nulle si absent) : caster d'abord `(string)($_GET['x'] ?? 'défaut')`.

## Écarts avec la vidéo de référence (NexoCrèche) — feuille de route
Source : vidéo promo de 75 s fournie par le propriétaire.

**Priorité 1 — FAIT (2026-11-28, migration `001_priorite1.sql`)**
- Présences : statuts retard / malade / justifié, regroupement par section, choix de la personne autorisée (+ saisie libre) à l'arrivée et au départ, onglet Équipe (présences du personnel, scan du code personnel).
- Enfants : onglets inscrits / liste d'attente (bouton « inscrire définitivement ») / sorties ; année scolaire ; recherche par n°, nom, parent, téléphone ; notes médicales ; personnes autorisées à récupérer.
- Paiements : 3 types (mensualité, droits d'inscription par année scolaire, transport) ; promesse de paiement avec date (rouge si dépassée) ; barre de progression ; relance WhatsApp par ligne.
- Personnel : paiement du salaire avec historique ; statut « salaire payé » du mois ; carte personnel (QR).
- Réglage « retard après » (défaut 09:00).

**Priorité 2 — FAIT (2026-11-28, migration `002_priorite2.sql`)**
- Tableau de bord : capacité par section (barres, rouge si pleine), alerte ratio enfants présents / éducatrices présentes (réglage `ratio_max`, case « éducatrice » sur la fiche personnel), menu du jour + portions, alertes médicales des présents, vaccins en retard, messages en attente.
- Dossier enfant : carnet de vaccination (prévu / fait), documents (PDF/image ≤ 5 Mo, import ou scan mobile, stockés dans `storage/documents/<crèche>/`, servis par `views/doc.php` après contrôle de la crèche), transport (ligne/arrêt), activités.
- Carte : QR + code-barres Code128 + date de validité (fin d'année scolaire).
- Messages automatiques = **file « À envoyer »** : arrivée, départ, bienvenue (inscription définitive), anniversaire (1/an, dédoublonné), paiement reçu, + avis à une section. Rien n'est envoyé seul : un clic ouvre WhatsApp (`wa.me`) et marque « envoyé ». Modèles activables dans Réglages.

**Reste (non fait)**
- Boîte de réception WhatsApp / envoi réellement automatique : nécessite WhatsApp Business API (payante), non prévu.
- Parents : 2e parent déjà géré (liste de parents liés) ; pas de portail parents.

## Autres étapes
- Tests automatisés (aucun pour l'instant).
