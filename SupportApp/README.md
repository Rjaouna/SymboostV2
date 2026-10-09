# SupportApp

Outil autonome de suivi des demandes et évolutions entre SYM Boost et son client. Il est isolé dans `SupportApp/` et n’écrit jamais dans les données ni dans le métier Symfony principal. Au premier démarrage, il analyse les contrôleurs et templates de SYM Boost pour initialiser les modules réellement présents.

## Installation

```bash
cd SupportApp
cp .env.example .env
npm install
npm run setup
npm run dev
```

Ouvrir ensuite `http://localhost:3010`.

En production : renseigner un `SESSION_SECRET` long et unique dans `.env`, positionner `NODE_ENV=production`, conserver `HOST=127.0.0.1`, lancer `npm run setup` puis `npm start`. Servir l’application derrière HTTPS et un proxy inverse afin que le cookie de session `Secure` soit transmis.

## Comptes initiaux

| Rôle | Identifiant | Mot de passe initial |
| --- | --- | --- |
| Administrateur | `jaouna.ridouane` | `ewEmRite_oj7` |
| Client | `promobile59810@gmail.com` | `promobile59810@gmail.com` |

Les mots de passe sont hashés avec bcrypt dans SQLite lors de l’initialisation. Ils ne sont jamais envoyés au navigateur autrement que pendant la saisie de connexion.

## Commandes

```bash
npm run setup          # crée/migre SQLite, comptes, réglages, modules
npm run scan:modules   # affiche les modules détectés dans SYM Boost
npm run dev            # serveur avec redémarrage automatique
npm start              # serveur standard
npm test               # tests auth, tâches, temps, budget et modules
```

`npm run setup` est idempotent : les utilisateurs, réglages, types et modules existants ne sont pas supprimés.

## Architecture

```text
SupportApp/
  database/       Schéma SQLite, migrations et initialisation
  middleware/     Sessions, CSRF et contrôle d’accès
  public/         Interface HTML/CSS/JavaScript vanilla
  routes/         Endpoints AJAX Express
  server/         Configuration, serveur et session SQLite
  services/       Temps, coûts et analyse du projet principal
  scripts/        Initialisation et analyse des modules
  tests/          Tests d’intégration Node
```

## API AJAX

Toutes les routes renvoient `{ success, message?, data? }`.

- `POST /api/auth/login`, `POST /api/auth/logout`, `GET /api/auth/me`
- `GET /api/dashboard`
- `GET|POST /api/tasks`, `GET|PATCH /api/tasks/:id`
- `POST /api/tasks/:id/start`, `POST /api/tasks/:id/complete`
- `GET /api/tasks/:id/history`
- `GET|POST|PATCH /api/modules`, `POST /api/modules/reorder`
- `GET|POST|PATCH /api/clients` pour les espaces, contrats et accès clients

Les écritures exigent un jeton CSRF et l’API vérifie systématiquement le rôle ainsi que la propriété client de la tâche.
