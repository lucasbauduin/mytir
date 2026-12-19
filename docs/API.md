# Guide d'utilisation de l'API MyTir

Ce guide complète la référence [`openapi.yaml`](openapi.yaml) (tenue à la main ; un test Pest, `backend/tests/Feature/OpenApiTest.php`, vérifie que le document et les routes `/api/v1` concordent exactement, méthode par méthode. Le détail des schémas n'est pas vérifié automatiquement). L'API est l'unique contrat public : les modèles Eloquent ne sont jamais exposés.

## 1. Généralités

- Base : `/api/v1/`, REST/JSON, même origine que le frontend en production (voir `EXPLOITATION.md`).
- Envoyer `Accept: application/json` (les réponses d'erreur `/api/*` sont toujours en JSON) et `Content-Type: application/json` pour les corps.
- Identifiants publics : UUID (v7) ; les identifiants internes ne sont jamais exposés.
- Horodatages : ISO 8601 avec offset/UTC (stockage UTC) ; les dates et heures métier (compétitions, séries) sont en `Europe/Paris`, sans conversion.
- Langue des messages : français pour les messages métier ; les messages de validation générés par Laravel ne sont pas encore traduits (point ouvert, voir `ROADMAP.md`).
- Santé : `GET /api/v1/health` (public) répond `200 {"status":"ok","database":"up"}` ou `503 {"status":"degraded","database":"down"}`. Laravel expose aussi `GET /up` (processus uniquement, sans base).

## 2. Authentification (Sanctum SPA, cookies)

Le frontend est servi depuis la même origine que l'API ; l'authentification utilise une session par cookie (`HttpOnly`, `SameSite=lax`, `Secure` en production). Les jetons personnels Sanctum ne sont pas utilisés (réservés à un futur client mobile).

1. `GET /api/v1/auth/csrf-cookie` : pose le cookie `XSRF-TOKEN` (et le cookie de session).
2. Toute requête d'écriture (`POST`, `PUT`, `PATCH`, `DELETE`) renvoie la valeur du cookie dans l'en-tête `X-XSRF-TOKEN` (les clients HTTP usuels comme axios/fetch avec `credentials: 'include'` le font à partir du cookie).
3. `POST /api/v1/auth/login` (e-mail, mot de passe) ouvre la session ; `POST /api/v1/auth/logout` la ferme.
4. Un client qui n'est pas sur la même origine doit figurer dans `SANCTUM_STATEFUL_DOMAINS` et envoyer les cookies (`credentials: 'include'`) avec les en-têtes `Origin`/`Referer` de son domaine.

Règles de session appliquées côté serveur :

- Déconnexion après inactivité : 30 minutes (gestion sportive), 2 heures (compétiteur) → `401`.
- Un compte désactivé ou non actif ne peut pas s'authentifier et sa session est refusée.
- Les sessions sont stockées en base et révocables (`/me/sessions` ; révocation des sessions d'un compte lors de sa désactivation ou de la réinitialisation de son mot de passe).
- Opérations sensibles (changement de mot de passe/d'e-mail, etc.) : réauthentification récente exigée via `POST /auth/reauthenticate` (fenêtre `REAUTH_WINDOW_MINUTES`, 10 min par défaut) ; sinon `403` avec `{"code":"REAUTH_REQUIRED"}`.
- Rôles : `SPORTS_MANAGEMENT` et `COMPETITOR`. Chaque route est contrôlée côté serveur (middleware `role:`, Policies) ; un compétiteur n'accède qu'à ses propres données. Masquer un élément dans l'interface n'est jamais une protection.

## 3. Format des erreurs

| Statut | Signification | Corps |
|---|---|---|
| `401` | Non authentifié, session expirée (inactivité) ou compte non actif | `{"message": "..."}` |
| `403` | Rôle ou Policy insuffisant ; réauthentification requise | `{"message": "..."}` ; `{"message","code":"REAUTH_REQUIRED"}` |
| `404` | Ressource inexistante (ou non accessible pour certaines ressources) | `{"message": "..."}` |
| `405` | Méthode non autorisée | `{"message": "..."}` |
| `419` | Jeton CSRF absent ou invalide : rappeler `GET /auth/csrf-cookie` puis rejouer | `{"message": "..."}` |
| `422` | Validation (format Laravel) ou règle métier violée | voir ci-dessous |
| `429` | Limitation de débit | en-tête `Retry-After` (secondes) |
| `500` | Erreur interne | message générique, sans trace ni SQL (`APP_DEBUG=false`) |
| `503` | Mode maintenance (`artisan down`) ou base indisponible (`/health`) | |

**Validation (`422`)** : `{"message": "...", "errors": {"champ": ["..."]}}`.

**Règle métier (`422`)** : `{"message": "...", "code": "CODE_STABLE"}`. Le client se base sur `code`, jamais sur `message`. Familles de codes émis par l'API (liste exhaustive dans `backend/app`, `DomainRuleException`) :

- `REGISTRATION_*` : `NOT_OPEN`, `DUPLICATE`, `OVERLAP`, `SERIES_FULL`, `SERIES_CANCELLED`, `ALREADY_CANCELLED`, `COMPETITOR_INACTIVE`, `USER_NOT_COMPETITOR`, `CHANGE_SAME_SERIES`, `CHANGE_DIFFERENT_COMPETITION`, `CORRECTION_NOT_ALLOWED`, `CORRECTION_NOT_APPLICABLE`.
- `SERIES_*` : `OVERLAP`, `TIME_RANGE_INVALID`, `DATE_OUTSIDE_COMPETITION`, `DISCIPLINE_NOT_IN_COMPETITION`, `SCHEDULE_LOCKED`, `CAPACITY_BELOW_REGISTRATIONS`, `ALREADY_CANCELLED`, `CANCELLED_NOT_EDITABLE`, `COMPETITION_CLOSED`, `HAS_REGISTRATION_HISTORY`.
- `COMPETITION_*` : `TRANSITION_NOT_ALLOWED`, `NOT_EDITABLE`, `DATES_LOCKED`, `DATES_EXCLUDE_SERIES`, `DISCIPLINES_LOCKED`, `DISCIPLINE_HAS_SERIES`, `PUBLISH_REQUIRES_DISCIPLINE`, `DRAFT_HAS_REGISTRATIONS`, `DELETE_NOT_ALLOWED`, `ARCHIVE_NOT_ALLOWED`, `ALREADY_ARCHIVED`, `NOT_ARCHIVED`.
- `ATTENDANCE_*` et `RESULT_*` : saisie impossible selon l'état de la compétition, de la série ou de l'inscription ; `RESULT_ATTENDANCE_NOT_PRESENT`, `ATTENDANCE_RESULT_EXISTS`, `ATTENDANCE_SHEET_NOT_AVAILABLE`.
- `SEASON_*` et `PERIOD_*` : `SEASON_INACTIVE`, `SEASON_DATES_LOCKED`, `SEASON_RULES_LOCKED`, `PERIOD_INVALID`, `PERIOD_NOT_IN_SEASON`, `PERIOD_SPANS_SEASONS`.
- `NEWS_*` : `TRANSITION_NOT_ALLOWED`, `DELETE_NOT_ALLOWED`.
- Comptes : `INVITATION_INVALID|EXPIRED|USED`, `RESET_INVALID`, `EMAIL_CHANGE_INVALID`.
- Journal d'e-mails : `EMAIL_NOT_RETRYABLE`, `EMAIL_RETRY_UNAVAILABLE`.

Des événements d'audit portent des noms similaires (`REGISTRATION_CREATED`, etc.) : ce sont des types de journal, pas des codes d'erreur.

**Connexion (`429`)** : au-delà de 5 échecs consécutifs pour un compte (20 pour une IP), attente progressive 60 s → 5 min → 15 min → 30 min ; jamais de blocage définitif. Corps : `{"message", "retry_after"}` et en-tête `Retry-After`.

## 4. Pagination, filtres et tris

- Les listes volumineuses (comptes, compétitions, inscriptions, actualités, notifications, journal d'audit, historique, journal d'e-mails) sont paginées : `?page=N&per_page=M` (`per_page` de 1 à 100).
- Réponse : `{"data": [...], "links": {...}, "meta": {"current_page", "per_page", "total", ...}}`.
- Les filtres disponibles (statut, saison, compétition, discipline, série, nom, prénom, période, etc.) sont des paramètres de requête propres à chaque liste ; ils sont décrits endpoint par endpoint dans `openapi.yaml`. Un paramètre invalide renvoie `422`.
- Les inscriptions annulées sont exclues par défaut des listes (filtre `status`) et des exports (`include_cancelled=true`).

## 5. Limitation de débit

| Périmètre | Limite par défaut | Clé | Variable |
|---|---|---|---|
| Routes authentifiées (hors exports) | 120 / min | utilisateur | `API_THROTTLE_PER_MINUTE` |
| Exports inscriptions (CSV/XLSX) | 10 / min | utilisateur | — |
| Export PDF de « Mon historique » | 10 / min | utilisateur | — |
| Activation de compte | 10 / min | IP | `ACTIVATION_THROTTLE_PER_MINUTE` |
| Confirmation de changement d'e-mail | 10 / min | IP | `EMAIL_CHANGE_CONFIRM_THROTTLE_PER_MINUTE` |
| Mot de passe oublié / réinitialisation | 5 / min par IP et 3 / min par e-mail | IP, e-mail | `PASSWORD_RESET_THROTTLE_PER_MINUTE`, `PASSWORD_RESET_EMAIL_THROTTLE_PER_MINUTE` |
| Connexion | progressive (voir §3) | compte et IP | `LOGIN_THROTTLE_*` |

Derrière un reverse proxy, configurer `TRUSTED_PROXIES` : sans cela toutes les requêtes semblent provenir de l'IP du proxy (limites par IP et journal de connexions faussés).

## 6. Exports

- `GET /api/v1/registrations/export?format=csv|xlsx` : gestion sportive uniquement. Filtres : `competition_id`, `discipline_id`, `series_id`, `last_name`, `first_name` ; `include_cancelled=true` ajoute les inscriptions annulées (colonne `Statut`). CSV UTF-8 avec BOM, séparateur `;`, protégé contre l'injection de formules. Chaque export est journalisé (`REGISTRATIONS_EXPORTED`).
- `GET /api/v1/me/history/export` : PDF de l'historique du seul utilisateur connecté, aucune donnée tierce.
- Réponses en flux ou en mémoire, jamais conservées ; `Cache-Control: no-store`, noms de fichier neutres.
- Les feuilles d'émargement s'obtiennent via `GET /api/v1/series/{series}/attendance-sheet` (gestion sportive) et sont mises en page à l'impression par le frontend.

## 7. En-têtes de sécurité

Toutes les réponses `/api/*` (erreurs 404/405 comprises) portent `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer` et `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'` ; les réponses authentifiées ou refusées ajoutent `Cache-Control: no-store, private`. HSTS n'est pas émis par l'application : il se configure sur le serveur HTTPS (`EXPLOITATION.md`).

## 8. Maintenir la documentation

- Toute route ajoutée ou modifiée doit être décrite dans `openapi.yaml` (permissions, paramètres, réponses, erreurs) ; `php artisan test --filter=OpenApiTest` échoue en cas d'écart de routes.
- Toute évolution de règle métier est reportée dans `REGLES_METIER.md`.
