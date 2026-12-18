# Architecture technique de MyTir

## 1. Objectifs

L'architecture doit être maintenable, testable, sécurisée et extensible. Le produit est une application pour un club unique. Le backend expose une API indépendante du frontend afin de permettre ultérieurement un client mobile.

## 2. Vue d'ensemble

```text
Navigateur
   |
   v
React + TypeScript (Vite)
   |
   | HTTPS / JSON /api/v1
   v
Laravel API
   |
   +--> Authentification Sanctum
   +--> Policies / autorisations
   +--> Form Requests / validation
   +--> Actions et services métier
   +--> Eloquent / repositories si justifiés
   |
   +--> MariaDB
   +--> Queue / jobs / notifications / e-mails
   +--> Laravel Scheduler
   +--> Filesystem
```

Le frontend ne doit jamais être considéré comme une frontière de sécurité. Toutes les autorisations et validations métier sont répétées et appliquées côté serveur.

## 3. Organisation du dépôt

```text
mytir/
├── backend/
│   ├── app/
│   │   ├── Actions/
│   │   ├── Enums/
│   │   ├── Http/
│   │   │   ├── Controllers/Api/V1/
│   │   │   ├── Requests/
│   │   │   └── Resources/
│   │   ├── Jobs/
│   │   ├── Models/
│   │   ├── Notifications/
│   │   ├── Policies/
│   │   └── Services/
│   ├── database/
│   │   ├── factories/
│   │   ├── migrations/
│   │   └── seeders/
│   ├── routes/
│   └── tests/
├── frontend/
│   └── src/
│       ├── app/
│       ├── components/
│       ├── features/
│       ├── hooks/
│       ├── layouts/
│       ├── lib/
│       ├── pages/
│       ├── services/
│       └── types/
├── docs/
├── AGENTS.md
└── compose.yaml
```

Adapter cette structure si la version de Laravel ou les conventions de l'équipe l'exigent, sans mélanger les responsabilités.

## 4. Backend Laravel

### 4.1 Responsabilités

- **Controllers** : orchestration HTTP minimale.
- **Form Requests** : validation syntaxique et autorisation d'accès à la requête.
- **Policies** : contrôle d'accès aux ressources.
- **Actions / Services** : règles métier et transactions.
- **Models** : relations Eloquent, casts et comportements de persistance simples.
- **Resources** : représentation stable des réponses API.
- **Jobs** : traitements asynchrones.
- **Notifications** : notifications applicatives et e-mails.
- **Enums** : statuts et valeurs métier fermées.

Éviter les couches abstraites sans valeur démontrée. Un repository générique n'est pas obligatoire si Eloquent et les services suffisent.

### 4.2 Services métier à centraliser

Prévoir au minimum des services/actions responsables de :

- Invitations et cycle de vie des comptes.
- Gestion des saisons et calcul des catégories.
- Gestion des compétitions et transitions de statut.
- Gestion des séries et contrôle des chevauchements.
- Inscriptions, annulations et changements de série.
- Présences et résultats.
- Publication des actualités.
- Journal d'audit.
- Export PDF, CSV et XLSX.
- Récupération assistée de compte.

Les règles d'inscription doivent être centralisées dans un seul point métier partagé par les endpoints compétiteur et gestion sportive.

### 4.3 API

Préfixe : `/api/v1/`.

Principes :

- JSON en entrée et en sortie.
- Codes HTTP cohérents.
- Validation côté serveur.
- Pagination pour les collections.
- Filtres explicitement documentés.
- Ressources API pour éviter d'exposer directement les modèles.
- Documentation OpenAPI maintenue avec les endpoints.
- Ne pas exposer les clés internes ou données d'autres utilisateurs sans nécessité.

L'API web utilise Sanctum avec cookies de session sécurisés. Le support de tokens Sanctum est prévu pour un futur client mobile, mais aucune application mobile n'est livrée en V1.

### 4.4 Autorisations

Rôles :

- `SPORTS_MANAGEMENT`
- `COMPETITOR`

Tous les membres de la gestion sportive ont les mêmes droits. Les Policies Laravel doivent contrôler les actions au niveau des ressources et opérations.

Les compétiteurs peuvent consulter et modifier leurs propres données dans les limites définies. Les endpoints d'historique, résultats, sessions et connexions doivent systématiquement filtrer par utilisateur authentifié.

## 5. Frontend React

### 5.1 Principes

- React avec TypeScript strict.
- Vite pour le développement et le build.
- Tailwind CSS et shadcn/ui pour les composants.
- React Hook Form et Zod pour les formulaires.
- TanStack Query pour les données distantes, le cache et les mutations.
- React Testing Library et Vitest pour les tests.

### 5.2 Organisation par fonctionnalités

Organiser le code autour des domaines fonctionnels (authentification, utilisateurs, compétitions, séries, inscriptions, résultats, actualités, audit, paramètres) plutôt que d'une seule arborescence technique plate.

### 5.3 État

- TanStack Query : état serveur.
- État local React : état d'interface éphémère.
- Ne pas dupliquer inutilement dans un store global les données déjà gérées par TanStack Query.

### 5.4 UX et accessibilité

- Interface en français en V1.
- Thème clair.
- Responsive : desktop prioritaire, tablette adaptée, smartphone fonctionnel.
- États de chargement, absence de données et erreurs explicites.
- Formulaires accessibles au clavier et correctement étiquetés.
- Confirmer les opérations destructrices ou irréversibles.

## 6. MariaDB et persistance

- MariaDB comme base relationnelle.
- Clés internes `BIGINT UNSIGNED`.
- Identifiants publics UUID v7 stockés en `CHAR(36)`, avec index unique.
- Clés étrangères explicites.
- Index sur les colonnes de recherche et de jointure.
- Contraintes SQL pour les règles pouvant être garanties au niveau base.
- Transactions et verrous pour les règles concurrentes.
- Pas de cascade de suppression sur les données historiques.

Les règles impliquant plusieurs tables (capacité, chevauchements, clôture) doivent être garanties dans les services métier transactionnels. Les contraintes SQL seules ne suffisent pas.

### 6.1 Concurrence des inscriptions

Pour empêcher les surinscriptions et conflits horaires :

1. Ouvrir une transaction.
2. Verrouiller le compte compétiteur afin de sérialiser ses changements de planning.
3. Verrouiller la ou les séries concernées dans un ordre stable.
4. Relire les inscriptions actives et les capacités.
5. Contrôler les chevauchements.
6. Créer/annuler les inscriptions.
7. Écrire les événements d'audit dans la même transaction lorsque possible.
8. Commit.

Pour une modification de série, verrouiller également l'association compétition-discipline afin de sérialiser les modifications concurrentes des horaires d'une même discipline.

Prévoir des tests d'intégration de concurrence sur MariaDB réel ou un environnement reproduisant fidèlement son comportement. SQLite ne suffit pas à valider les verrous et colonnes générées MariaDB.

## 7. Files d'attente et tâches planifiées

Queue V1 : driver `database`.

Utiliser les Jobs pour :

- Envoi des e-mails.
- Notifications en masse.
- Rappels de compétition.
- Génération de documents si le traitement devient long.
- Nettoyage des journaux de connexion de plus de 12 mois.

Le Scheduler Laravel est déclenché par cron chaque minute.

Les jobs doivent être idempotents lorsque le même événement peut être relancé. Les rappels doivent éviter les envois en double.

## 8. Notifications et e-mails

Distinguer :

- Notifications internes persistées et consultables dans l'application.
- E-mails sortants.
- Journal des tentatives d'e-mail.

Un échec d'envoi d'e-mail ne doit pas annuler une opération métier déjà validée. La création des notifications et la planification des e-mails doivent être fiables. Utiliser le mécanisme after-commit ou une stratégie transactionnelle équivalente.

Les e-mails utilisent une adresse From et Reply-To génériques MyTir. Les modèles sont prédéfinis en V1.

## 9. Fichiers et exports

Laravel Filesystem avec stockage local en V1, abstraction compatible S3 pour évolution ultérieure.

Prévoir des composants de génération distincts :
- PDF de l'historique personnel.
- CSV des inscriptions.
- XLSX des inscriptions.
- Feuille d'émargement imprimable.

Les exports doivent respecter strictement les permissions et ne jamais inclure les données d'autres compétiteurs dans l'export personnel.

## 10. Sécurité

- HTTPS en production.
- Cookies `Secure`, `HttpOnly` et politique `SameSite` adaptée.
- Protection CSRF pour l'authentification par session.
- Hachage de mots de passe avec l'algorithme recommandé par Laravel.
- Validation et normalisation des entrées.
- Protection contre les tentatives répétées de connexion.
- Limitation par compte et adresse IP.
- Réauthentification pour les opérations sensibles.
- Révocation serveur des sessions.
- Pas de secrets dans les logs.
- Pas de mot de passe ni de token dans `audit_logs`.
- Accès minimal aux journaux de sécurité.
- Filtrage serveur des ressources personnelles.

Les paramètres exacts de détection d'une IP « inhabituelle » restent à définir. Une nouvelle IP peut servir de signal, mais ne doit pas être présentée comme une preuve d'intrusion.

## 11. Journalisation

Trois concepts distincts :

1. **Journal d'audit** : opérations métier importantes, conservation sans limite de durée, non modifiable depuis l'interface.
2. **Journaux de connexion** : connexions réussies et échouées, IP, user-agent et horodatage, conservation 12 mois.
3. **Logs techniques** : erreurs applicatives, serveur, API et jobs, destinés à l'exploitation technique.

Ne pas confondre ces trois systèmes.

## 12. Tests et CI

Backend :
- Pest.
- Tests unitaires des règles isolables.
- Tests feature des endpoints et autorisations.
- Tests d'intégration MariaDB pour contraintes et concurrence.

Frontend :
- Vitest.
- React Testing Library.
- Tests de formulaires, navigation et rendu par rôle.

CI GitHub Actions sur push et Pull Request :
- Installation reproductible.
- Analyse/formatage.
- Tests backend.
- Tests frontend.
- Vérification TypeScript.
- Build frontend.

## 13. Environnements et déploiement

Docker Compose local avec services séparés backend, frontend et MariaDB. Ajouter les services worker et scheduler selon l'organisation retenue.

En production, prévoir :
- Serveur web et PHP.
- MariaDB.
- Worker(s) de queue.
- Cron pour Scheduler.
- Stockage.
- Gestion des secrets et variables d'environnement.
- Supervision des jobs et logs.

Les sauvegardes automatiques ne sont pas une fonctionnalité applicative V1, mais une stratégie de sauvegarde et restauration devra être définie avant toute mise en production.

## 14. Évolutivité

Préserver la possibilité de :
- Ajouter un client mobile.
- Migrer le stockage vers S3.
- Ajouter des langues.
- Ajouter un thème sombre.
- Ajouter des formats de résultats propres aux disciplines.
- Ajouter des statistiques et classements.
- Ajouter une anonymisation des données personnelles.
- Ajouter des fonctions avancées de gestion sportive.

Ne pas anticiper ces fonctionnalités par une complexité inutile dans la V1.
