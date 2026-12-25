# Mahd pour Android (TWA)

Première version : **Trusted Web Activity** générée par [Bubblewrap](https://github.com/GoogleChromeLabs/bubblewrap) à partir de la PWA `https://mahd.jawladev.com/` (aucune réécriture : l'application Android affiche le vrai Chrome en plein écran, donc caméra QR, photos, WhatsApp et mises à jour web fonctionnent comme sur le site).

- Paquet : `com.jawladev.mahd` · nom : Mahd · SDK minimum 24 (imposé par Bubblewrap) · version 1.0.0 (code 1)
- Fichier de configuration : `twa-manifest.json` (aucun secret)
- Politique de confidentialité (fiche Play) : `https://mahd.jawladev.com/index.php?p=confidentialite`
- Pas de notification push (Mahd n'en envoie pas). Hors ligne : page « Pas de connexion » en 3 langues (service worker, sans cache).

## Règles
- **La clé de signature reste chez le propriétaire** : jamais dans le dépôt, jamais dans une conversation. Le `.gitignore` de ce dossier refuse les keystores et les paquets.
- Rien n'est publié sur Google Play sans l'accord du propriétaire (test interne d'abord).

## Ce que doit faire le propriétaire
1. Créer le compte développeur Google Play (frais uniques, vérification d'identité).
2. Soit créer une clé (`keytool -genkeypair -v -keystore android.keystore -alias mahd -keyalg RSA -keysize 2048 -validity 10000`, la ranger **hors du dépôt**), soit activer **Play App Signing** (Google garde la clé de distribution).
3. Relever l'**empreinte SHA-256** du certificat de signature (Play Console → Intégrité de l'application → Signature de l'application, ou `keytool -list -v -keystore android.keystore`). C'est une valeur publique : la donner à Mahd pour qu'il la place dans `public/.well-known/assetlinks.json` (modèle : `assetlinks.exemple.json`). Sans cela, l'application s'ouvre avec la barre d'adresse de Chrome (repli normal).
4. Remplir la fiche Play : captures, description (français, arabe, anglais), sécurité des données, classement du contenu.

## Générer le paquet de test (poste du propriétaire ou machine de build)
Prérequis : Node 18+, JDK 17, le SDK Android (Bubblewrap propose de le télécharger).
```bash
npm install -g @bubblewrap/cli
cd android
bubblewrap build --manifest=twa-manifest.json
```
Le build demande le mot de passe du keystore (jamais écrit dans un fichier du dépôt) et produit `app-release-signed.apk` et `app-release-bundle.aab` dans `android/` (ignorés par git). Pour un essai local : `adb install app-release-signed.apk`.

## Contrôles avant d'envoyer à Play
- `https://mahd.jawladev.com/.well-known/assetlinks.json` répond en `application/json` avec la bonne empreinte (outil « Digital Asset Links » de Google).
- Ouvrir l'application sans barre d'adresse ; scanner un QR avec la caméra ; envoyer une photo ; couper le réseau : la page « Pas de connexion » s'affiche en français, arabe ou anglais ; basculer FR / AR, clair / sombre ; aucun bouton flottant n'en recouvre un autre (`node tests/overlap.js`).

## Notes de build (testé le 2026-12-24 : APK de test de 1,9 Mo, signé avec une clé jetable hors dépôt)
- Outils : Bubblewrap CLI, JDK 21, SDK Android (cmdline-tools, plateforme 36, build-tools 36.1.0 — Bubblewrap exige un dossier `tools/` : lien vers `cmdline-tools/latest`).
- Le projet généré référence `jcenter()` (arrêté) : le retirer de `build.gradle`, et utiliser `google()` + Maven Central. Dans un environnement à réseau restreint, adresse `https://repo1.maven.org/maven2` (l'adresse `repo.maven.apache.org` répond 429).
- Puis : `./gradlew assembleRelease`, `zipalign -p 4`, `apksigner sign` avec **votre** keystore. Le paquet doit déclarer `com.jawladev.mahd` et s'appeler « Mahd » (`aapt2 dump badging`).
- Retour d'expérience de la session Boutika (Bubblewrap 1.28.1) : le SDK doit avoir `bin/` **et** `lib/` à la racine (liens vers `cmdline-tools/latest`) en plus de `tools/` ; lancer `bubblewrap update` avant `bubblewrap build` ; `minSdkVersion` 24 minimum ; `splashScreenFadeOutDuration` obligatoire (déjà à 300 dans `twa-manifest.json`) ; une réponse 429 de Maven se règle en réessayant (3 essais).
- **Important (testé sur un vrai téléphone par la session Sijil)** : dans `app/build.gradle` généré par Bubblewrap, remplacer `minifyEnabled true` par `minifyEnabled false` **avant** `assembleRelease`. Sinon R8 renomme une classe de androidbrowserhelper et l'application plante au lancement (« Component class R.u does not exist »).
- **Deuxième cause de plantage au lancement (Sijil, testé sur téléphone)** : avec `enableSiteSettingsShortcut: false`, Bubblewrap 1.28.1 ne déclare pas `ManageDataLauncherActivity` dans le manifeste alors que la bibliothèque l'active au démarrage (« Component class … does not exist »). Garder `enableSiteSettingsShortcut: true` (valeur du dépôt) **et** `minifyEnabled false`.
