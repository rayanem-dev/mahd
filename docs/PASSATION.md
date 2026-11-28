# Passation — état courant de Mahd

_Dernière mise à jour : 2026-11-28 (passation + écarts avec la vidéo)_

## Produit
Mahd (مهد) — gestion de crèches multi-crèches, PHP 8 + MySQL, hébergement mutualisé, interface ar (RTL) / fr. Logo : « M » en berceau (`public/assets/logo-*.png`).

## Modules en place
Tableau de bord · Enfants (dossier, carte QR) · Parents · Personnel · Présences (scan QR / saisie) · Paiements (mensuels, reçus) · Communication (WhatsApp `wa.me`, journal) · Réglages (modèles de messages) · Multi-crèches (rôles super / director / staff).

## Installation et déploiement
Base MySQL → `public/install.php` (crée `config.php`, tables, migrations, 1re crèche, super admin, **secret de déploiement**). Racine web = `public/`.
Déploiement automatique : push sur `main` → CI (lint + migrations sur MySQL) → FTPS → `deploy-migrate.php` (voir `docs/DEPLOIEMENT.md`). Cible : https://mahd.jawladev.com. Secrets GitHub à créer par le propriétaire : `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_DIR`, `DEPLOY_TOKEN`.

## Gouvernance
- Mahd est le seul responsable ; les autres agents passent par une issue `@mahd` (voir `CLAUDE.md`).
- `main` protégée : PR obligatoire + approbation propriétaire (voir `docs/ACTIVATION.md`).

## À savoir / pièges
- Pas d'envoi WhatsApp automatique (lien pré-rempli seulement).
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

**Priorité 2**
- Tableau de bord : capacité par section (barres), alerte ratio éducatrices/enfants, menu du jour, alertes médicales du jour.
- Dossier enfant : 2e parent affiché, **carnet de vaccination**, **documents** (import / scan / type), transport, activités.
- Carte enfant : code-barres en plus du QR, date de validité.
- Messages automatiques (réglages activables) : arrivée, départ, bienvenue après inscription, anniversaire, confirmation de paiement, avis exceptionnel à une section, absence. Aujourd'hui : liens `wa.me` manuels uniquement.

**Hors périmètre sans API payante** : boîte de réception WhatsApp avec conversations entrantes (la vidéo l'affiche en mode « محاكاة », simulation) → nécessite WhatsApp Business API ; non prévu.

## Autres étapes
- Tests automatisés (aucun pour l'instant).
- Export PDF / Excel des états de paiement.
