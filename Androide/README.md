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
