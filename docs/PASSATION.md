# Passation — état courant de Mahd

_Dernière mise à jour : 2026-11-28 (passation + écarts avec la vidéo)_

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

## Écarts avec la vidéo de référence (NexoCrèche) — feuille de route
Source : vidéo promo de 75 s fournie par le propriétaire (modules vus : tableau de bord, enfants, dossier enfant, carte, présences, personnel, paiements, communication). Mahd couvre le **noyau** ; il manque :

**Priorité 1 (utilité quotidienne)**
- Présences : statuts retard / malade / absent justifié ; regroupement par section ; retard > 20 min signalé ; départ = choix de la personne **autorisée** (liste des personnes habilitées) + heure modifiable ; présences du **personnel** (onglet Équipe).
- Enfants : onglets inscrits / **liste d'attente** / transferts-sorties ; **année scolaire** (ex. 2026-2027) ; recherche par n°, nom, parent ou téléphone ; étiquettes médicales (allergies, traitement) visibles sur la carte.
- Paiements : droits d'inscription et transport (en plus de la mensualité) ; **promesse de paiement** (date) ; relance WhatsApp par ligne ; barre de progression encaissé / attendu.
- Personnel : bouton « payer le salaire » avec historique ; carte personnel avec QR.

**Priorité 2**
- Tableau de bord : capacité par section (barres), alerte ratio éducatrices/enfants, menu du jour, alertes médicales du jour.
- Dossier enfant : 2e parent affiché, **carnet de vaccination**, **documents** (import / scan / type), transport, activités.
- Carte enfant : code-barres en plus du QR, date de validité.
- Messages automatiques (réglages activables) : arrivée, départ, bienvenue après inscription, anniversaire, confirmation de paiement, avis exceptionnel à une section, absence. Aujourd'hui : liens `wa.me` manuels uniquement.

**Hors périmètre sans API payante** : boîte de réception WhatsApp avec conversations entrantes (la vidéo l'affiche en mode « محاكاة », simulation) → nécessite WhatsApp Business API ; non prévu.

## Autres étapes
- Tests automatisés (aucun pour l'instant).
- Export PDF / Excel des états de paiement.
