# Mahd — برنامج تسيير الحضانات

Logiciel web de gestion de crèches **multi-crèches** (PHP 8 + MySQL), interface **arabe (RTL) / français**.
Sans framework ni Composer : copier les fichiers sur l'hébergement suffit.

## Modules
- **Tableau de bord** : présents du jour, encaissements, impayés, enfants non récupérés, anniversaires
- **Enfants** : dossier complet, n° d'inscription, section, mensualité, allergies, parents liés, carte imprimable avec **QR code**
- **Parents** : coordonnées, liens avec les enfants, personnes autorisées à récupérer
- **Personnel** : fiche, poste, salaire, total des salaires
- **Présences** : arrivée / sortie par **scan QR (caméra ou lecteur USB)** ou saisie du n° ; qui a déposé / récupéré
- **Paiements** : mensualités par mois (payé / partiel / impayé), reçus imprimables, historique
- **Communication** : messages pré-remplis (arrivée, départ, absence, rappel de paiement) envoyés via **WhatsApp** (lien `wa.me`), journal des messages
- **Réglages** : nom, devise, indicatif pays, sections, modèles de messages
- **Multi-crèches** : le super admin crée des crèches et leurs directeurs ; chaque requête est filtrée par `creche_id`
- Rôles : `super` (toutes les crèches), `director`, `staff`

## Installation (hébergement mutualisé PHP/MySQL)
1. Créer une base MySQL (utf8mb4) et un utilisateur.
2. Envoyer le dépôt sur l'hébergement et faire pointer le domaine (ou sous-domaine) vers le dossier `public/`.
3. Ouvrir `https://votre-domaine/install.php` : renseigner MySQL, la première crèche et le compte super admin.
4. **Supprimer `public/install.php`** puis se connecter.

Si `public/` ne peut pas être la racine web, mettre le contenu de `public/` à la racine et ajuster les chemins `../src` / `../views` dans `index.php` et `install.php`, ou protéger `src/`, `views/`, `sql/` et `config.php` (`Require all denied` via `.htaccess`).

## Déploiement automatique
Push sur `main` → tests → FTPS vers l'hébergement → migrations SQL. Mise en place : `docs/DEPLOIEMENT.md`.

## Notes
- WhatsApp : aucun compte API requis ; le bouton ouvre WhatsApp avec le message pré-rempli (envoi manuel).
- Scan caméra : nécessite HTTPS et un navigateur supportant `BarcodeDetector` (Chrome Android). Un lecteur USB (qui « tape » le code) fonctionne partout.
- Cette application est une réimplémentation indépendante inspirée des fonctions montrées dans une vidéo de démonstration ; elle n'utilise ni le code ni la marque du produit d'origine.

## Structure
```
public/   index.php (routeur), install.php, assets/
src/      bootstrap.php (BDD, auth, multi-crèche, helpers), lang.php (ar/fr)
views/    une vue par module
sql/      schema.sql
```

## Mahd, l'agent responsable du dépôt
Ce dépôt est tenu par l'agent IA **Mahd** : lui seul modifie les fichiers (branche + PR, approbation du propriétaire requise).
Tout autre agent ou personne passe par une issue contenant `@mahd`. Voir `CLAUDE.md`, `agents/mahd/`, `docs/PASSATION.md` et `docs/ACTIVATION.md` (mise en route GitHub).
