# MyTir

Application web de gestion sportive destinée à un club de tir unique.

MyTir permet à la gestion sportive d'administrer les compétiteurs, les compétitions, les disciplines, les séries, les inscriptions, les présences, les résultats et la communication du club. Les compétiteurs disposent d'un espace personnel pour gérer leurs inscriptions et consulter leurs résultats et leur historique.

## État du projet

Ce dépôt contient la documentation de référence initiale. Les choix décrits ici doivent guider l'implémentation. Lorsqu'une règle reste à préciser, ne pas inventer de comportement : consigner la question et demander une décision.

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

Les versions de référence (PHP 8.4, Laravel 13.x, Node.js 26 LTS, MariaDB 12.3 LTS) sont documentées dans `docs/ARCHITECTURE.md` §6.0 ; les versions exactes seront verrouillées dans les fichiers de dépendances en Phase 1.

## Structure cible

```text
mytir/
├── backend/
├── frontend/
├── docs/
│   ├── ARCHITECTURE.md
│   ├── MODELE_DE_DONNEES.md
│   ├── REGLES_METIER.md
│   └── ROADMAP.md
├── AGENTS.md
├── compose.yaml
└── README.md
```

## Prérequis

Installer les versions compatibles de :

- Docker Engine ou Docker Desktop avec Docker Compose.
- Git.
- Un éditeur de code, par exemple Visual Studio Code.

Pour le développement hors conteneurs, il faut également PHP 8.4, Composer, Node.js et npm/pnpm selon le gestionnaire retenu.

## Installation locale

> Les commandes ci-dessous décrivent le flux cible. Elles seront ajustées aux fichiers Docker Compose et scripts réellement ajoutés au dépôt.

1. Cloner le dépôt :

   ```bash
   git clone <URL_DU_DEPOT>
   cd mytir
   ```

2. Créer les fichiers d'environnement à partir des exemples lorsqu'ils seront disponibles :

   ```bash
   cp backend/.env.example backend/.env
   cp frontend/.env.example frontend/.env
   ```

3. Démarrer les services :

   ```bash
   docker compose up -d --build
   ```

4. Installer les dépendances backend :

   ```bash
   docker compose exec backend composer install
   docker compose exec backend php artisan key:generate
   ```

5. Installer les dépendances frontend :

   ```bash
   docker compose exec frontend npm install
   ```

6. Exécuter les migrations :

   ```bash
   docker compose exec backend php artisan migrate
   ```

7. Démarrer les workers et le scheduler selon la configuration Compose.

Les ports, noms de services et commandes définitifs doivent être documentés après la création effective de `compose.yaml`.

## Configuration

Ne jamais committer de secrets, mots de passe, clés API ou fichiers `.env`.

Les variables attendues comprennent notamment :

- Connexion MariaDB.
- Clé d'application Laravel.
- URL publique du frontend et URL API.
- Paramètres d'envoi d'e-mails.
- Paramètres de session et cookies.
- Configuration des queues et du stockage.

Les fichiers `.env.example` ne doivent contenir que des valeurs fictives ou non sensibles.

## Tests et qualité

Backend :

```bash
cd backend
php artisan test
vendor/bin/pint --test
```

Frontend :

```bash
cd frontend
npm run test
npm run lint
npm run typecheck
npm run build
```

Les scripts exacts seront alignés sur les `package.json` et outils effectivement installés.

## Conventions Git

Branches principales :

- `main` : versions validées.
- `develop` : intégration.
- `feature/*` : développements fonctionnels.

Les changements sont proposés par Pull Request vers `develop`. Une version validée est ensuite intégrée à `main`.

## Documentation

- [Architecture technique](docs/ARCHITECTURE.md)
- [Modèle de données](docs/MODELE_DE_DONNEES.md)
- [Règles métier](docs/REGLES_METIER.md)
- [Roadmap](docs/ROADMAP.md)
- [Instructions Copilot / agents](AGENTS.md)

## Décisions et ambiguïtés

Cette documentation consolide les décisions fonctionnelles actuellement connues, y compris les décisions de la Phase 0 (voir `docs/MODELE_DE_DONNEES.md` §9). Elle ne remplace pas la validation des points explicitement laissés ouverts, notamment les paramètres précis de détection d'une connexion inhabituelle (Phase 8) et les points listés en §9.2 du modèle de données.

Toute évolution d'une règle doit être reflétée dans les documents concernés et accompagnée de tests.
