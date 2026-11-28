# Activer Mahd sur GitHub (une seule fois, ~5 min)

1. **Dépôt** : créer `rayanem-dev/mahd` (privé) et pousser ce projet.
2. **App Claude** : installer https://github.com/apps/claude sur le dépôt (Contents, Issues, Pull requests en lecture/écriture).
3. **Clé API** : Settings → Secrets and variables → Actions → New secret `ANTHROPIC_API_KEY` (clé de la Console Anthropic). Chaque demande consomme des jetons API ; `--max-turns` et `timeout-minutes` limitent le coût.
4. **Protection de `main`** : Settings → Branches → Add rule sur `main` :
   - Require a pull request before merging (≥ 1 approbation)
   - **Require review from Code Owners** (CODEOWNERS = toi)
   - Require status checks : « Garde des fichiers protégés »
   - Do not allow bypassing the above settings
   - Restrict who can push to matching branches : toi seul
5. **Collaborateurs** : n'accorder l'accès en écriture qu'aux personnes de confiance (seuls les « write » réveillent Mahd).
6. **Test** : créer une issue « Demande à Mahd » avec `@mahd ajoute ...` ; Mahd répond et ouvre une PR.

## Ce qui est garanti / non garanti
- Garanti par GitHub : personne ne fusionne sur `main` sans ton approbation ; les PR sur fichiers protégés par un tiers échouent.
- Non garanti : un humain avec accès admin peut contourner les règles ; Mahd reste un agent IA, relis ses PR.
