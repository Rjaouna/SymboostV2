# AppSymboost pour Android

Application réservée aux commerciaux. Elle affiche l’espace commercial existant du site SYM Boost dans une fenêtre plein écran et conserve la connexion sur le téléphone. Les pages et règles métier restent celles du site.

Au lancement, l’application ouvre l’accueil Symfony existant (`https://sym-boost.com/`), qui affiche l’espace correspondant au rôle du compte connecté. Les liens externes comme les itinéraires s’ouvrent avec l’application Android associée.

## Construire l’APK

Prérequis : Android Studio avec Android SDK Platform 37 et Android SDK Build-Tools 36.0.0. Le wrapper Gradle est fourni ; il télécharge la version compatible au premier lancement. Android Studio fournit le JDK nécessaire.

Depuis PowerShell :

```powershell
cd Androide
.\build.ps1
```

Le script construit un APK de débogage signé automatiquement par Android et le copie dans `Androide/AppSymboost.apk`. Le fichier peut être transféré sur le téléphone puis installé. L’installation peut demander d’autoriser les applications provenant de cette source.

Cette signature est destinée à l’installation directe et aux essais. Une publication sur Google Play nécessite une clé de signature de publication conservée par le propriétaire de l’application.

Après compilation, `build.ps1` vérifie la signature et publie automatiquement
l’APK dans `private/android-releases`. Le serveur Symfony sert uniquement la
version indiquée par `current.json`. Déployer ce dossier avec le code et définir
`APP_PUBLIC_URL` sur l’URL HTTPS publique du site (par exemple
`https://sym-boost.com`) pour que les QR codes soient accessibles aux terminaux.
Le serveur doit disposer de l’extension PHP GD pour générer les QR codes.

Le script refuse une nouvelle signature différente de celle déjà publiée.
Pour une distribution de production, utiliser une clé de signature de
publication stable et sauvegardée. L’APK actuellement publié est signé en mode
débogage. Le remplacement de sa signature nécessite une procédure de migration
des installations existantes.

## Vérifier la modale QR

Après compilation des assets de production, lancer le serveur de test local
dans un terminal puis le test Chrome dans un autre.

```powershell
php -S 127.0.0.1:18765 tests/Ui/android_release_fixture.php
```

```powershell
node tests/Ui/android_release_browser.mjs
```

Le test utilise Chrome installé dans son emplacement standard. Définir
`CHROME_PATH` si nécessaire. Il vérifie le clic, le chargement du PNG,
le lien de téléchargement et la remise à zéro de la modale.
