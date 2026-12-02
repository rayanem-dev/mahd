# Décisions (1 ligne chacune, les obsolètes sont supprimées)

- 2026-11-28 · PHP 8 + MySQL sans framework · l'hébergement du propriétaire est PHP/MySQL
- 2026-11-28 · multi-crèches par colonne `creche_id` + `cid()` · isolation simple sur une seule base
- 2026-11-28 · WhatsApp via liens `wa.me` · aucun compte API requis
- 2026-11-28 · nom « Mahd », logo « M » en berceau · choix du propriétaire
- 2026-11-28 · agent Mahd gardien du dépôt, `main` protégée · aucune modification sans son accord
- 2026-11-28 · déploiement GitHub Actions → FTPS + `deploy-migrate.php` (jeton) · hébergement mutualisé sans SSH garanti ; `config.php` jamais écrasé
- 2026-11-28 · migrations SQL numérotées + table `schema_migrations` · mises à jour de schéma automatiques au déploiement
- 2026-11-28 · liste d'attente = `children.status='waiting'` ; droits d'inscription par année scolaire (`period` = `AAAA-AA`)
- 2026-11-28 · messages « automatiques » = file `messages.status='pending'` + clic d'envoi · pas d'API WhatsApp payante ; dédoublonnage par `dedupe`
- 2026-11-28 · documents enfants hors `public/` (`storage/`), servis par `doc.php` authentifié · jamais d'URL directe
- 2026-11-29 · bas de page/installer de `lib` copiés tels quels, version unique `APP_VERSION` = `version.json` · contrat vitrine JawlaDev
- 2026-11-29 · démo publique = crèche fictive isolée recréée automatiquement · contrat vitrine « demo/demo » sans risque pour les vraies crèches
- 2026-11-29 · kit commercial généré par scripts depuis la démo (`kit/src`) · rester à jour sans retoucher à la main
- 2026-12-01 · signature des e-mails « JawlaDev » seul, contact mahd@jawladev.com · norme vitrine, décision du propriétaire
- 2026-12-01 · interface anglaise par repli sur le français pour les clés manquantes · pas de texte légal anglais sans validation juridique
- 2026-12-03 · essai gratuit 14 j puis licence forfait mensuel ; grâce 7 j en lecture seule puis suspension · politique commerciale du propriétaire, durées paramétrables
- 2026-12-03 · accès support super admin = accès total par défaut, limité dans le temps, journalisé et visible du directeur · demande du propriétaire ; transparence envers les clients
- 2026-12-03 · logique de licence en fonctions pures + BDD tolérante aux tables absentes · testable sans base ; déploiement FTP avant migrations
