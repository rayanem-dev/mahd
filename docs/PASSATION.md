# Passation — état courant de Mahd

_Dernière mise à jour : 2026-11-28_

## Produit
Mahd (مهد) — gestion de crèches multi-crèches, PHP 8 + MySQL, hébergement mutualisé, interface ar (RTL) / fr. Logo : « M » en berceau (`public/assets/logo-*.png`).

## Modules en place
Tableau de bord · Enfants (dossier, carte QR) · Parents · Personnel · Présences (scan QR / saisie) · Paiements (mensuels, reçus) · Communication (WhatsApp `wa.me`, journal) · Réglages (modèles de messages) · Multi-crèches (rôles super / director / staff).

## Installation
Base MySQL → `public/install.php` (crée `config.php`, tables, 1re crèche, super admin) → supprimer `install.php`. Racine web = `public/`.

## Gouvernance
- Mahd est le seul responsable ; les autres agents passent par une issue `@mahd` (voir `CLAUDE.md`).
- `main` protégée : PR obligatoire + approbation propriétaire (voir `docs/ACTIVATION.md`).

## À savoir / pièges
- Pas d'envoi WhatsApp automatique (lien pré-rempli seulement).
- Scan caméra : HTTPS + `BarcodeDetector` (Chrome Android). Lecteur USB OK partout.
- Pas de migrations numérotées encore : `sql/schema.sql` = installation neuve ; futurs changements dans `sql/migrations/`.

## Prochaines étapes
- Tests automatisés (aucun pour l'instant).
- Salaires du personnel : suivi des paiements (seul le montant est stocké).
- Export PDF / Excel des états de paiement.
