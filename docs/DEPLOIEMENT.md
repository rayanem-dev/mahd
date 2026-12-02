# Déploiement automatique — mahd.jawladev.com

Chaque push sur `main` lance `.github/workflows/deploy.yml` :
1. **test** : syntaxe PHP + migrations sur une MySQL vierge (`tests/smoke.php`) ;
2. **deploy** : envoi FTPS des fichiers modifiés, puis appel de `deploy-migrate.php` qui applique les nouvelles migrations `sql/migrations/*.sql`.
Si le test échoue, rien n'est déployé. `config.php` et `storage/` (documents des enfants) ne sont jamais écrasés.

## Mise en place (une fois)
1. **Sous-domaine** : `mahd.jawladev.com`, racine du document = **le dossier du dépôt** (celui qui contient `public/`, `src/`, `views/`), PAS `public/` : l'hébergeur n'expose à PHP que la racine du site, donc `src/` et `views/` seraient introuvables (erreur 500). Le `.htaccess` de la racine sert `public/` en interne et bloque `src/`, `views/`, `sql/`. Activer HTTPS (AutoSSL).
2. **Base MySQL** : créer base + utilisateur (cPanel → Bases de données MySQL).
3. **Compte FTP** (cPanel → Comptes FTP) limité au dossier parent de `public` (ex. `/mahd.jawladev.com`).
4. **Secrets GitHub** (Settings → Secrets and variables → Actions) :
   | Secret | Valeur |
   |---|---|
   | `FTP_SERVER` | hôte FTP (ex. `ftp.jawladev.com`) |
   | `FTP_USERNAME` / `FTP_PASSWORD` | compte FTP |
   | `FTP_DIR` | dossier distant **avec `/` final**, ex. `/` si le compte FTP est limité au dossier du site, sinon `/mahd.jawladev.com/` |
   | `DEPLOY_TOKEN` | fourni à la fin de l'installation (étape 6) |
   | `FTP_PROTOCOL` (option) | `ftps` (défaut), `ftp` ou `ftps-legacy` |
   | `APP_URL` (option) | `https://mahd.jawladev.com` (défaut) |
5. Lancer le workflow (Actions → Déploiement → Run workflow). Il envoie les fichiers ; l'étape migrations signale « pas encore installée » : normal.
6. Ouvrir `https://mahd.jawladev.com/install.php` : MySQL, première crèche, compte super admin. La page affiche le **secret de déploiement** : le copier dans le secret `DEPLOY_TOKEN`. (`install.php` refuse de se relancer une fois `config.php` créé.)
7. Les pushs suivants déploient et migrent tout seuls.

## Migrations
- Ajouter un fichier `sql/migrations/NNN_nom.sql` (numéro croissant, instructions séparées par `;` en fin de ligne, jamais modifier un fichier déjà déployé).
- Jamais de suppression de données sans accord du propriétaire. Faire une sauvegarde MySQL (cPanel) avant une migration destructive.

## Sauvegardes
Sauvegarder régulièrement la base MySQL **et** le dossier `storage/` (cPanel → Sauvegarde).

## Retour arrière
Les fichiers : `git revert` du commit fautif puis push (redéploie l'état précédent). Les migrations ne sont pas annulées automatiquement : prévoir une migration corrective.

## Alternative SSH
Si l'hébergement offre SSH, remplacer l'étape FTP par `rsync -az --delete-after` (secrets `SSH_KEY`, `SSH_HOST`, `SSH_USER`) : plus rapide, mêmes migrations.
