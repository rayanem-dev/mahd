# Compactage de la mémoire de Mahd

Objectif : un autre Claude doit comprendre le dépôt en lisant **< 150 lignes** (`CLAUDE.md` + `docs/PASSATION.md`).

## Quand
Chaque semaine (workflow `mahd-compact.yml`) ou dès que `docs/PASSATION.md` dépasse 120 lignes.

## Règles
1. **Garder** : état actuel, règles/invariants, décisions encore valides, travail en cours, pièges connus, prochaines étapes.
2. **Supprimer** : récits de ce qui a été fait, tentatives échouées déjà résolues, répétitions, tout ce que le code ou `git log` dit déjà.
3. **Fusionner** les entrées sur le même sujet en une seule ligne datée.
4. `docs/DECISIONS.md` : une ligne par décision (`AAAA-MM-JJ · décision · raison`). Une décision remplacée est supprimée, pas barrée.
5. Le journal détaillé n'est jamais gardé : l'historique complet vit dans les issues/PR/commits.
6. Compacter dans une PR `mahd/compactage-AAAA-MM-JJ` ; ne rien changer au code.
7. Vérifier après : aucune règle de `CLAUDE.md` n'a disparu, la longueur cible est respectée.
