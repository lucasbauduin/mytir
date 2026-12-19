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
- Conventions responsive (Phase 11, lot B ; breakpoints Tailwind par défaut, `md` = 768 px) : navigation principale repliée sous `md` en un panneau (bouton « Menu », `aria-expanded`/`aria-controls`, fermeture par Échap ou après navigation), tous les liens conservés ; rangées d'actions en `flex-wrap` ; grilles de formulaires à une colonne sous `sm` ; tableaux larges dans `TableScroll` (région défilable horizontalement, focusable au clavier, étiquetée) ; cibles tactiles d'au moins 44 px de haut sous `md` (règle globale dans `index.css`, bureau inchangé) ; focus visible via `focus-visible` sur boutons, champs et régions défilables.
- Vérification : tests Vitest/RTL des comportements réactifs (menu, tableaux) ; pas de test de rendu navigateur automatisé (Playwright non retenu en V1) ; les classes responsive ne sont pas évaluées par jsdom.
- Impression : la feuille d'émargement utilise `@page` A4 et les variantes Tailwind `print:` (en-têtes de tableau répétés, lignes insécables, boutons masqués).
- États de chargement, absence de données et erreurs explicites.
- Formulaires accessibles au clavier et correctement étiquetés.
- Confirmer les opérations destructrices ou irréversibles.

## 6. MariaDB et persistance

### 6.0 Versions de référence (vérifiées le 18/12/2026)

| Composant | Version retenue | Source / justification |
|---|---|---|
| PHP | 8.4.x (dernière : 8.4.29) | php.net ; supportée par Laravel 13 (PHP 8.3 à 8.5) |
| Laravel | 13.x (`^13.0` ; dernière : 13.48.0) | Packagist `laravel/framework` ; Laravel 13 requiert PHP `^8.3`, sécurité jusqu'à Q1 2028 (docs Laravel, Support Policy) |
| Node.js | 26.x LTS « Lithium » (dernière : 26.15.1) | nodejs.org ; LTS actif jusqu'au 20/10/2027 (puis maintenance), fin de vie 30/04/2029 |
| MariaDB | 12.3 LTS | mariadb.org ; fin de vie 12/06/2029 ; Laravel supporte MariaDB 10.3+ |

Points d'attention :
- UUID v7 : `Str::uuid7()` est disponible en Laravel 13 et `HasUuids` produit du v7 par défaut ; un test vérifie la version.
- Alternatives LTS acceptables si un blocage de compatibilité apparaît : Node 24 LTS (fin de vie 30/04/2028) ; MariaDB 11.8 LTS (06/2028) ou 11.4 LTS (05/2029).
- Les colonnes générées, index uniques et `CHECK` de `MODELE_DE_DONNEES.md` doivent être validés sur MariaDB 12.3 dès la Phase 1/2 ; si un écart est constaté, le signaler avant de changer de version.
- Les versions exactes sont verrouillées (Phase 1) dans `composer.lock`, `package-lock.json`, `.nvmrc`/`engines` et l'image Docker MariaDB (tag précis) lors de la Phase 1. Aucune dépendance n'est ajoutée en Phase 0.
- Gestionnaire de paquets frontend : npm (décision validée en Phase 1).

### 6.0.1 Fuseau horaire

- Fuseau métier de référence : `Europe/Paris` (`APP_TIMEZONE` de Laravel pour les calculs de dates/heures métier).
- Horodatages techniques stockés en UTC en base ; l'API les expose en ISO 8601 avec offset/UTC et le frontend les convertit en `Europe/Paris` à l'affichage.
- Dates et heures métier (`DATE`/`TIME` des compétitions et séries) sont saisies et affichées dans le fuseau métier, sans conversion.
- Les tâches planifiées (rappels, purge) raisonnent dans le fuseau métier ; tester les changements d'heure été/hiver.

### 6.0.2 Conventions de nommage et de formatage

- Backend : Laravel Pint (preset Laravel), classes en `PascalCase`, méthodes/variables en `camelCase`, tables/colonnes SQL en `snake_case`, typage PHP explicite.
- Frontend : TypeScript en mode strict, ESLint et Prettier ; composants en `PascalCase`, hooks `useXxx`, fichiers/variables en `camelCase` ou `kebab-case` selon la convention fixée en Phase 1 pour `frontend/`.
- Identifiants d'API et enums métier en `UPPER_SNAKE_CASE` pour les valeurs d'enum (ex. `REGISTRATIONS_OPEN`).
- Les contrôles Pint, ESLint, Prettier, `tsc` et les tests sont exécutés en CI (Phase 1).

### 6.0.3 Secrets et environnements

- Aucun secret dans le dépôt. `.env` n'est jamais versionné ; seul `.env.example` (valeurs factices) l'est.
- Développement local : `.env` local (Docker Compose) ; secrets de test jetables.
- CI : GitHub Actions avec secrets de dépôt/environnement GitHub Secrets ; aucune valeur en clair dans les workflows ni les logs.
- Production : variables d'environnement fournies par l'hébergement ; `APP_KEY`, identifiants base de données et SMTP distincts par environnement.
- Environnements prévus : local, CI, production. Un environnement de préproduction n'est pas décidé (point ouvert).
- Les secrets exposés par erreur doivent être révoqués et renouvelés.

### 6.0.4 Persistance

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

Le Scheduler Laravel est déclenché par cron chaque minute (en Docker Compose : service `scheduler`, `php artisan schedule:work`). Les jobs sont traités par le service `queue-worker` (`php artisan queue:work --tries=3`). Après un déploiement, redémarrer le worker pour recharger le code.

Rappels (Phase 8, lot D) : la commande `php artisan reminders:send` est planifiée chaque minute (`withoutOverlapping`, `routes/console.php`). Elle ne s'appuie sur aucun planning pré-calculé : à chaque passage, `ReminderDispatcher` recalcule les échéances (`ReminderSchedule`, `Europe/Paris`) depuis les inscriptions courantes et crée, dans une transaction (verrou de l'inscription), une ligne `reminder_deliveries` (unique destinataire/série/type) puis la notification interne et le journal d'e-mail ; l'envoi part ensuite via `DeliverEmail`. Fenêtre de rattrapage : `REMINDERS_CATCH_UP_HOURS` (6 h). Si le scheduler est arrêté, les rappels échus depuis moins de cette durée sont envoyés au redémarrage ; au-delà ils sont perdus. Exploitation : le service `scheduler` et le service `queue-worker` doivent tourner ; en production, un cron `* * * * * php artisan schedule:run` remplace `schedule:work`. Exécution manuelle sûre : `php artisan reminders:send` (idempotente).

Job d'e-mail `DeliverEmail` : 3 tentatives, délai de reprise de 60 s puis 300 s, payload chiffré (`ShouldBeEncrypted`), dispatch after-commit. Il est rejouable : un e-mail déjà `SENT` n'est jamais renvoyé.

Les jobs doivent être idempotents lorsque le même événement peut être relancé. Les rappels doivent éviter les envois en double.

## 8. Notifications et e-mails

Distinguer :

- Notifications internes persistées et consultables dans l'application.
- E-mails sortants.
- Journal des tentatives d'e-mail (`email_logs` et `email_attempts`, une ligne par tentative).

Un échec d'envoi d'e-mail ne doit pas annuler une opération métier déjà validée. La création des notifications et la planification des e-mails doivent être fiables. Utiliser le mécanisme after-commit ou une stratégie transactionnelle équivalente.

Les e-mails utilisent une adresse From et Reply-To génériques MyTir. Les modèles sont prédéfinis en V1 et signés « L'équipe MyTir — {nom du club} » (`ClubSettings`).

### 8.1 Circuit d'envoi tracé (Phase 8, lot A)

- `EmailOutbox::enqueue` crée la ligne `email_logs` (`PENDING`) dans la transaction métier puis met en file `DeliverEmail` après commit. Une erreur de mise en file est tracée (`FAILED`) sans défaire l'opération métier.
- `EmailDelivery` écrit une ligne `email_attempts` par tentative et met à jour `status`, `attempt_count`, `error_message` et `sent_at` sous verrou. Le motif d'échec est assaini (URLs et chaînes opaques masquées, 500 caractères maximum).
- Les jetons (invitation, réinitialisation, changement d'e-mail) ne figurent que dans le payload chiffré du job, jamais dans `email_logs`.
- Relance manuelle (gestion sportive, `FAILED` uniquement) : le jeton est régénéré via l'action métier existante, l'ancien est invalidé, une unique nouvelle tentative est ajoutée au même `email_logs`, l'opération est auditée (`EMAIL_RETRIED`). Codes 422 : `EMAIL_NOT_RETRYABLE`, `EMAIL_RETRY_UNAVAILABLE`.
- Types : `INVITATION`, `PASSWORD_RESET`, `EMAIL_CHANGE_CONFIRMATION`, `EMAIL_CHANGED_NOTICE`, `NEWS_ANNOUNCEMENT` (lot B).
- Notifications internes : table Laravel `notifications` (via `InternalNotifier`), visibles uniquement par leur destinataire, marquées lues uniquement par un appel explicite à la consultation. Pas de préférences ni de purge automatique en V1.

### 8.2 Actualités (Phase 8, lot B)

- `NewsLifecycle` (publication, dépublication, archivage, republication, suppression) et les actions `CreateNews` / `UpdateNews` sont transactionnelles et auditées ; la ligne `news` est verrouillée (`FOR UPDATE`) à chaque transition.
- `NewsAnnouncer` est appelé uniquement à la première publication (`announced_at` NULL, renseignée dans la même transaction) : pour chaque compte actif, une notification interne `NEWS_PUBLISHED` (lien `/actualites/{id}`) via `InternalNotifier` et un e-mail `NEWS_ANNOUNCEMENT` via `EmailOutbox` (titre et lien uniquement). Un échec d'e-mail ne défait pas la publication.
- `email_logs.news_id` rattache l'e-mail à l'actualité pour la relance manuelle ; la relance est refusée (`EMAIL_RETRY_UNAVAILABLE`) si l'actualité est redevenue brouillon ou si le compte n'est plus actif.
- API : `GET/POST /news`, `GET/PATCH/DELETE /news/{news}`, `POST /news/{news}/publish|unpublish|archive|republish` (écritures `role:SPORTS_MANAGEMENT` ; lecture ouverte aux comptes authentifiés, limitée aux actualités `PUBLISHED` pour un compétiteur).

## 9. Fichiers et exports

Laravel Filesystem avec stockage local en V1, abstraction compatible S3 pour évolution ultérieure.

Prévoir des composants de génération distincts :
- PDF de l'historique personnel : bibliothèque `dompdf/dompdf` 3.x (PHP pur, LGPL-2.1, sans service externe), police DejaVu Sans embarquée, ressources distantes, PHP et JavaScript désactivés, rendu Blade échappé, document généré en mémoire et jamais écrit sur disque. Mise en page en blocs (et non en tableau) pour limiter la mémoire de dompdf (environ 15 Ko par événement) ; lecture de la base par lots de 500.
- CSV et XLSX des inscriptions (`RegistrationExporter`, `GET /api/v1/registrations/export`) : XLSX avec `openspout/openspout` 4.x (PHP pur, MIT, compatible PHP 8.4, écriture en flux, sans service externe), CSV natif (UTF-8 avec BOM, `;`) ; lecture de la base par lots de 500, sortie en flux, aucun fichier conservé (dossier temporaire système le temps de la génération XLSX) ; neutralisation des formules ; limitation à 10 requêtes par minute ; export audité (`REGISTRATIONS_EXPORTED`).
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

Mise en œuvre (Phase 2, lot A) : Sanctum en mode SPA (`statefulApi`) avec sessions `database`, cookie de session `HttpOnly`, `SameSite=lax`, `Secure` en production (`SESSION_SECURE_COOKIE=true`) ; CSRF via `GET /api/v1/auth/csrf-cookie` puis en-tête `X-XSRF-TOKEN`. Les origines du frontend sont listées dans `SANCTUM_STATEFUL_DOMAINS`. Le middleware `session.policy` applique l'inactivité par rôle et refuse les comptes non actifs ; le middleware `role:` restreint une route à un rôle. Les tokens Sanctum (`personal_access_tokens`) ne sont pas créés : ils sont réservés à un futur client mobile. L'API est documentée dans `docs/openapi.yaml`, tenu à la main ; un test Pest vérifie que les routes `/api/v1` et le document concordent (le détail des schémas n'est pas vérifié automatiquement).

Mesures vérifiées par des tests automatisés (Phase 11, lot C, `backend/tests/Security`) :
- Matrice d'autorisation : un test énumère toutes les routes `/api/v1` et échoue si l'une n'est pas classée explicitement (publique, authentifiée, gestion sportive) ; anonyme → 401, compte invité ou désactivé → 401, compétiteur sur route de gestion → 403 (même pour une ressource inexistante), gestion sportive → accès. Les middlewares `session.policy` et `role:` sont prioritaires sur la résolution des modèles (`prependToPriorityList`) : sans cela, une ressource inconnue renvoyait 404 au lieu de 403/401 (oracle d'existence).
- IDOR : les ressources d'un autre compte (UUID) renvoient 403/404 et ne sont jamais modifiées ; les listes personnelles ne contiennent aucune donnée tierce.
- Fuites de données : aucune clé sensible (mot de passe, hash, jeton, identifiants internes, identité des gestionnaires pour les compétiteurs) dans les réponses ; connexion et mot de passe oublié indiscernables selon l'existence du compte ; aucun secret ni e-mail soumis dans les logs applicatifs.
- En-têtes (middleware `SecurityHeaders`, toutes les réponses `/api/*`, erreurs 404/405 comprises) : `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, CSP `default-src 'none'; frame-ancestors 'none'`, `Cache-Control: no-store, private` pour les réponses authentifiées ou refusées. Pas de HSTS applicatif : à configurer sur le serveur HTTPS (`EXPLOITATION.md` §4).
- Limitation de débit : connexion (compte et IP), réinitialisation, activation, confirmation d'e-mail, exports (10/min), et limiteur global `api` de 120 requêtes/min par utilisateur (IP à défaut), configurable par `API_THROTTLE_PER_MINUTE`.
- Injection : charges SQL dans filtres, recherche et identifiants sans erreur ni élargissement des résultats ; aucun paramètre de tri contrôlé par le client ; HTML/XSS stocké comme texte inerte et servi en JSON ; formules des exports CSV/XLSX neutralisées ; mass assignment ignoré (rôle, statut, e-mail, UUID, créateur).
- CSRF/session : 419 sans jeton CSRF en mode stateful, régénération de l'identifiant de session à la connexion, compte désactivé immédiatement refusé, en-tête Bearer ignoré (401 ; modèle `DisabledPersonalAccessToken`, aucun jeton n'existant).
- Erreurs : JSON générique sans trace, chemin ni SQL pour une erreur 500 quand `APP_DEBUG=false` (valeur par défaut de `config/app.php`). **En production, `APP_DEBUG=false` est obligatoire** (le `.env.example` de développement a `true`).

Point d'extension : `App\Contracts\CompetitorDeactivationHandler` (handlers étiquetés `competitor.deactivation`, exécutés par `CompetitorDeactivationHooks`) sera appelé lors de la désactivation d'un compétiteur (lot D) ; aucun handler n'existe en Phase 2.

Mise en œuvre (Phase 2, lot C) : le middleware `reauth` (`EnsureRecentAuthentication`) exige un horodatage `reauthenticated_at` en session de moins de `reauth_window_minutes` (sinon 403 `REAUTH_REQUIRED`) ; `POST /auth/reauthenticate` le renouvelle et la connexion le renseigne. Les sessions de `/me/sessions` sont lues dans la table `sessions` ; leur identifiant public est un HMAC opaque (`SessionHandle`), l'identifiant réel n'est jamais exposé. Le changement d'e-mail passe par `email_change_requests` (jeton haché, queue `SendEmailChangeEmail`).

Mise en œuvre (Phase 2, lot D) : `/api/v1/users` (liste, consultation, modification, `deactivate`, `reactivate`) est réservé à `SPORTS_MANAGEMENT` (middleware de rôle et `UserPolicy`). Les actions `UpdateUserAccount`, `DeactivateUser` et `ReactivateUser` sont transactionnelles ; `ManagerGuard` verrouille en une requête ordonnée par id la cible et les gestionnaires actifs (ordre stable) avant de vérifier qu'un gestionnaire actif subsiste. La désactivation révoque les sessions et appelle `CompetitorDeactivationHooks`.

La détection d'une IP « inhabituelle » est reportée à la Phase 8 (décision validée) ; ses paramètres restent à définir. En Phase 2, seul le journal de connexion est implémenté. Une nouvelle IP pourra servir de signal, mais ne doit pas être présentée comme une preuve d'intrusion. Les sessions conservent user-agent brut, IP et dernière activité, sans empreinte d'appareil.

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

Docker Compose local avec services séparés backend, frontend, MariaDB, `queue-worker` et `scheduler`.

Outil de développement uniquement : `phpmyadmin` (profil Compose `tools`, image épinglée, port lié à `127.0.0.1`, connexion avec l'utilisateur applicatif). Il ne fait pas partie de l'architecture de production.

En production, prévoir :
- Serveur web et PHP.
- MariaDB.
- Worker(s) de queue.
- Cron pour Scheduler.
- Stockage.
- Gestion des secrets et variables d'environnement.
- Supervision des jobs et logs.

Les images et le `compose.yaml` du dépôt sont réservés au développement : aucun Dockerfile de production n'est fourni (décision du lot D ; le build sans Docker est documenté).

Mise en œuvre (Phase 11, lot D) :
- Le déploiement, la mise à jour, le rollback, la supervision, la configuration de production (`backend/.env.production.example`) et la checklist de mise en production sont décrits dans `EXPLOITATION.md`. Frontend et API partagent la même origine HTTPS ; le frontend est servi en statique (`frontend/dist`).
- Reverse proxy : `TRUSTED_PROXIES` (IP/CIDR ou `*`) déclare les proxys de confiance (`bootstrap/app.php`), nécessaires pour le schéma HTTPS et l'IP réelle (limitation de débit, journal de connexions). Vide par défaut : aucun proxy de confiance.
- Sauvegarde et restauration : les sauvegardes automatiques ne sont pas une fonctionnalité applicative V1. La stratégie retenue est un guide documenté fondé sur `mariadb-dump`/`mysqldump` (`--single-transaction`), avec chiffrement et stockage hors serveur recommandés, fréquence quotidienne minimale recommandée et sauvegarde avant chaque migration ; l'automatisation (cron, outil de l'hébergeur) et la rétention incombent à l'exploitant (`EXPLOITATION.md` §10 et §11). La procédure de restauration a été testée sur le MariaDB de développement ; elle doit être rejouée sur la plateforme réelle avant la mise en production.
- Points ouverts : hébergeur, préproduction, rétention des sauvegardes, nettoyage automatique des journaux de connexion de plus de 12 mois (non implémenté).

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
