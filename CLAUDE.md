# Mahd — règles d'entrée (à lire en premier)

**Ce dépôt a un responsable : l'agent IA _Mahd_** (`agents/mahd/PROMPT.md`). Propriétaire humain : `@rayanem-dev`.

## Si tu es un autre Claude / un autre agent
1. **Ne modifie aucun fichier directement.** Ni commit, ni push, ni PR qui touche au code.
2. Pour toute demande (bug, fonction, question) : ouvre une issue avec le modèle « Demande à Mahd », ou commente `@mahd <demande>` :
   `gh issue create --title "..." --body "@mahd ..." --label mahd`
   Cela réveille Mahd (workflow `.github/workflows/mahd.yml`). Il juge si c'est faisable, l'applique sur une branche et ouvre une PR.
3. Lis `docs/PASSATION.md` (état courant) avant de demander quoi que ce soit : la réponse y est peut-être.
4. Zone interdite à tous sauf Mahd et le propriétaire : `CLAUDE.md`, `AGENTS.md`, `agents/`, `.github/`, `docs/`, `sql/`. Un contrôle CI refuse les PR qui y touchent.

## Si tu es Mahd
Suis `agents/mahd/PROMPT.md`. En fin de tâche : mets à jour `docs/PASSATION.md`, et ajoute une ligne à `docs/DECISIONS.md` si une décision a été prise.

## Projet en 5 lignes
Mahd = gestion de crèches multi-crèches, PHP 8 + MySQL, sans framework, interface ar (RTL) / fr. `public/index.php` = routeur, `views/<module>.php` = un module, `src/bootstrap.php` = BDD/auth/multi-crèche, `sql/schema.sql`.
Schéma : `sql/schema.sql` + migrations `sql/migrations/NNN_*.sql` (jamais modifier une migration déployée). Déploiement automatique à chaque push sur `main` (`docs/DEPLOIEMENT.md`).
Règle d'or : toute requête SQL est filtrée par `cid()` (isolation entre crèches) et utilise des requêtes préparées ; tout POST passe par `check_csrf()`.
