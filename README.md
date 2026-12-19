# MyTir

Application web de gestion sportive destinée à un club de tir unique.

MyTir permet à la gestion sportive d'administrer les compétiteurs, les compétitions, les disciplines, les séries, les inscriptions, les présences, les résultats et la communication du club. Les compétiteurs disposent d'un espace personnel pour gérer leurs inscriptions et consulter leurs résultats et leur historique.

## État du projet

Les Phases 0 à 11 de la feuille de route sont réalisées : la V1 est prête pour validation finale par le propriétaire (voir `docs/ROADMAP.md`, section « Points ouverts restants »). Les choix décrits ici doivent guider l'implémentation. Lorsqu'une règle reste à préciser, ne pas inventer de comportement : consigner la question et demander une décision.

## Stack cible

- Backend : PHP 8.4 et Laravel 13.x.
- Frontend : React + TypeScript + Vite.
- Base de données : MariaDB 12.3 LTS.
- Authentification : Laravel Sanctum.
- API : REST/JSON versionnée sous `/api/v1/`.
- UI : Tailwind CSS et shadcn/ui.
- Formulaires : React Hook Form et Zod.
- Données serveur : TanStack Query.
- Backend tests : Pest.
- Frontend tests : Vitest et React Testing Library.
- Qualité : Laravel Pint, ESLint, Prettier et vérification TypeScript.
- Environnement local : Docker Compose.
- CI : GitHub Actions.

Les versions de référence (PHP 8.4, Laravel 13.x, Node.js 26 LTS, MariaDB 12.3 LTS) sont documentées dans `docs/ARCHITECTURE.md` §6.0 ; les versions exactes sont verrouillées dans `backend/composer.lock`, `frontend/package-lock.json`, `frontend/.nvmrc` et les tags d'images Docker.

## Structure cible

```text
mytir/
├── backend/
├── frontend/
├── docs/
│   ├── API.md
│   ├── ARCHITECTURE.md
│   ├── EXPLOITATION.md
│   ├── MODELE_DE_DONNEES.md
│   ├── REGLES_METIER.md
│   ├── ROADMAP.md
│   └── openapi.yaml
├── AGENTS.md
├── compose.yaml
└── README.md
```

## Prérequis

Installer les versions compatibles de :

- Docker Engine ou Docker Desktop avec Docker Compose.
- Git.
- Un éditeur de code, par exemple Visual Studio Code.

Pour le développement hors conteneurs, il faut également PHP 8.4, Composer, Node.js 26 LTS (voir `frontend/.nvmrc`) et npm.

## Installation locale

1. Cloner le dépôt :

   ```bash
   git clone <URL_DU_DEPOT>
   cd mytir
   ```

2. Créer le fichier d'environnement Docker Compose et remplacer les valeurs factices (`DB_PASSWORD`, `DB_ROOT_PASSWORD`) :

   ```bash
   cp .env.example .env
   ```

3. Démarrer les services :

   ```bash
   docker compose up -d --build
   ```

   Au premier démarrage, le conteneur `backend` crée `backend/.env` à partir de `backend/.env.example`, installe les dépendances Composer et génère `APP_KEY`. Le conteneur `frontend` installe ses dépendances dans l'image (`npm ci`). Attendre que MariaDB soit saine (`docker compose ps`).

4. Exécuter les migrations (tables techniques, utilisateurs, sessions, journaux) :

   ```bash
   docker compose exec backend php artisan migrate
   ```

5. Créer le premier compte de gestion sportive (une seule fois ; le mot de passe est saisi de manière masquée, 12 caractères minimum ; la commande refuse s'il existe déjà un gestionnaire) :

   ```bash
   docker compose exec backend php artisan mytir:create-first-manager --email=... --first-name=... --last-name=...
   ```

6. Vérifier :

   - API : <http://localhost:8000/api/v1/health> doit répondre `{"status":"ok","database":"up"}`.
   - Frontend : <http://localhost:5173> (appelle l'API via le proxy Vite sur `/api`).
   - MariaDB depuis l'hôte : `127.0.0.1:3307` (utilisateur et mot de passe de `.env`).

Services : `backend` (Laravel, port 8000), `frontend` (Vite, port 5173), `mariadb` (MariaDB 12.3.4, volume `mariadb-data`). `queue-worker` (`php artisan queue:work`, traite les e-mails et jobs en file `database`) et `scheduler` (`php artisan schedule:work`, exécute notamment `reminders:send` chaque minute pour les rappels). Les e-mails sont envoyés par le worker : sans lui ils restent `PENDING` dans le journal. Après modification du code PHP, redémarrer le worker (`docker compose restart queue-worker`).

phpMyAdmin (développement local uniquement, profil Compose `tools`, non démarré par défaut) :

```bash
docker compose --profile tools up -d phpmyadmin
```

Ouvrir <http://127.0.0.1:8080> (port modifiable via `PHPMYADMIN_PORT`, lié à `127.0.0.1` uniquement) et se connecter avec `DB_USERNAME` / `DB_PASSWORD` de `.env`. Aucun identifiant n'est prérempli et il n'y a pas de connexion root automatique. Arrêt : `docker compose --profile tools stop phpmyadmin`.

## Configuration

Ne jamais committer de secrets, mots de passe, clés API ou fichiers `.env`.

Les variables attendues comprennent notamment :

- Connexion MariaDB (`.env` racine pour Compose, `backend/.env` pour Laravel ; `APP_TIMEZONE=Europe/Paris`).
- Clé d'application Laravel.
- Ports exposés et URL de l'API (`VITE_PROXY_TARGET` pour le proxy du frontend).
- Paramètres d'envoi d'e-mails.
- Paramètres de session et cookies (`SESSION_DRIVER=database`, `SESSION_SAME_SITE`, `SESSION_SECURE_COOKIE=true` en production) et origines du frontend autorisées pour Sanctum (`SANCTUM_STATEFUL_DOMAINS`).
- Configuration des queues et du stockage.
- Proxys de confiance (`TRUSTED_PROXIES`) derrière un reverse proxy.

Production : partir de `backend/.env.production.example` (le `backend/.env.example` est réservé au développement) et suivre `docs/EXPLOITATION.md` (déploiement, mise à jour, sauvegarde et restauration, checklist). `APP_DEBUG=false` et `SESSION_SECURE_COOKIE=true` y sont obligatoires. Le `compose.yaml` et les Dockerfiles ne servent qu'au développement local.

Les fichiers `.env.example` ne doivent contenir que des valeurs fictives ou non sensibles.

## Tests et qualité

Backend :

```bash
docker compose exec backend php artisan test
docker compose exec backend vendor/bin/pint --test
```

Les tests backend s'exécutent sur MariaDB (jamais SQLite) ; hors conteneurs, définir `DB_HOST`, `DB_USERNAME` et `DB_PASSWORD` vers une base MariaDB 12.3 accessible.

Frontend :

```bash
cd frontend
npm ci
npm run test
npm run lint
npm run format:check
npm run typecheck
npm run build
```

La CI GitHub Actions (`.github/workflows/ci.yml`) exécute ces contrôles sur chaque push et Pull Request.

## Conventions Git

- `main` : branche d'intégration et de référence des versions validées.
- Branches de travail : `feat/*` (fonctionnalités et lots), `fix/*`, `docs/*`.

Les changements sont proposés par Pull Request vers `main`, qui doit avoir une CI entièrement verte avant fusion. La branche `develop` n'est plus utilisée (décision du propriétaire).

## Documentation

- [Architecture technique](docs/ARCHITECTURE.md)
- [Modèle de données](docs/MODELE_DE_DONNEES.md)
- [Règles métier](docs/REGLES_METIER.md)
- [Roadmap](docs/ROADMAP.md)
- [API OpenAPI](docs/openapi.yaml) et [guide d'utilisation de l'API](docs/API.md)
- [Exploitation et mise en production](docs/EXPLOITATION.md)
- [Instructions Copilot / agents](AGENTS.md)

## Décisions et ambiguïtés

Cette documentation consolide les décisions fonctionnelles actuellement connues, y compris les décisions de la Phase 0 (voir `docs/MODELE_DE_DONNEES.md` §9). Elle ne remplace pas la validation des points explicitement laissés ouverts, notamment les paramètres précis de détection d'une connexion inhabituelle (Phase 8) et les points listés en §9.2 du modèle de données.

Toute évolution d'une règle doit être reflétée dans les documents concernés et accompagnée de tests.
