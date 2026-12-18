# Modèle de données MariaDB — MyTir

## 1. Conventions générales

- MariaDB est le SGBD cible.
- Clés primaires internes : `BIGINT UNSIGNED`.
- Identifiants publics : UUID v7 en `CHAR(36)`, index `UNIQUE`.
- Dates métier : `DATE`.
- Heures : `TIME` lorsque le créneau est nécessairement dans une seule journée.
- Fuseau horaire métier de référence : `Europe/Paris`. Les dates et heures métier (`DATE`, `TIME` : dates de compétition, de série, horaires) sont exprimées dans ce fuseau et stockées telles quelles.
- Horodatages techniques (`created_at`, `updated_at`, `*_at`, journaux) : stockés en UTC et convertis en `Europe/Paris` à l'affichage.
- Scores : `DECIMAL(8,2)`.
- Données structurées d'audit : `JSON`.
- Les noms SQL sont en `snake_case`.
- Les clés étrangères et index doivent être nommés de manière explicite.

Les migrations définitives doivent être vérifiées sur la version MariaDB retenue. Ne pas supposer que toutes les syntaxes MySQL sont identiques dans toutes les versions MariaDB.

## 2. Identifiants et UUID

Chaque entité principale exposée par l'API possède :
- `id BIGINT UNSIGNED` comme clé primaire interne.
- `uuid CHAR(36) NOT NULL UNIQUE` comme identifiant public.

Utiliser UUID version 7. Avec Laravel 13, `Str::uuid7()` existe et le trait `HasUuids` génère des UUID v7 par défaut (vérifié dans le code source de `laravel/framework` 13.x). Un test automatisé doit tout de même vérifier que l'identifiant généré est de version 7. Ne pas utiliser `Str::uuid()` (v4) pour les identifiants publics.

Les UUID ne remplacent pas les clés étrangères internes.

## 3. Tables

Les colonnes `created_at` et `updated_at` sont omises ci-dessous lorsqu'elles sont évidentes. Les types sont indicatifs et devront être matérialisés en migrations Laravel.

### 3.1 `users`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | Clé interne |
| uuid | CHAR(36) UNIQUE | UUID v7 |
| last_name | VARCHAR(120) | Obligatoire |
| first_name | VARCHAR(120) | Obligatoire |
| email | VARCHAR(254) | Obligatoire, unique (normalisé en minuscules et sans espaces à l'écriture) |
| password | VARCHAR(255) NULL | NULL avant activation |
| phone | VARCHAR(40) NULL | Facultatif |
| license_number | VARCHAR(60) NULL | Licence FFTir : obligatoire pour un `COMPETITOR`, facultative pour `SPORTS_MANAGEMENT` |
| birth_date | DATE NULL | Obligatoire pour un `COMPETITOR`, facultative pour `SPORTS_MANAGEMENT` |
| sex | VARCHAR(20) NULL | Enum `M` ou `F` ; obligatoire pour un `COMPETITOR`, facultatif pour `SPORTS_MANAGEMENT` |
| role | VARCHAR(40) | `SPORTS_MANAGEMENT` ou `COMPETITOR` |
| status | VARCHAR(30) | `INVITED`, `ACTIVE`, `DISABLED` |
| email_verified_at | TIMESTAMP NULL | Vérification e-mail |
| created_at / updated_at | TIMESTAMP | Laravel |

Contraintes :
- `email` unique après normalisation cohérente.
- Le mot de passe est haché.
- Ne jamais stocker de mot de passe en clair.
- Ne pas supprimer physiquement un compte ayant des références historiques.
- Licence, date de naissance et sexe sont `NULL` en base car facultatifs pour la gestion sportive ; leur présence est obligatoire pour un compétiteur et imposée par la validation serveur (Form Requests) selon le rôle. Une contrainte `CHECK` conditionnelle au rôle peut être ajoutée si elle est validée sur la version MariaDB retenue.

### 3.2 `user_invitations`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| user_id | BIGINT UNSIGNED FK | Compte invité |
| token_hash | VARCHAR(255) | Jeton haché |
| expires_at | TIMESTAMP | Expiration |
| accepted_at | TIMESTAMP NULL | Acceptation |
| created_by | BIGINT UNSIGNED FK users | Inviteur |
| created_at / updated_at | TIMESTAMP | |

Ne jamais journaliser le token en clair. Définir une stratégie pour invalider les invitations précédentes lors d'une nouvelle invitation.

État d'implémentation : la table est créée au lot A (clés étrangères `RESTRICT`, index `(user_id, accepted_at)`) ; la logique est livrée au lot B : `token_hash` est un SHA-256 (index unique) ; une nouvelle invitation met `expires_at` à l'instant présent sur les invitations non acceptées du compte (stratégie d'invalidation) ; `accepted_at` est renseigné à l'activation. Le lot B ajoute aussi la table `password_reset_tokens` (broker Laravel, jeton haché).

### 3.2 bis `email_change_requests` (lot C)

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| user_id | BIGINT UNSIGNED FK users | Compte demandeur (`RESTRICT`) |
| new_email | VARCHAR(254) | Adresse à valider |
| token_hash | VARCHAR(255) | SHA-256 du jeton (index unique), jamais en clair |
| expires_at | TIMESTAMP | Expiration (24 h par défaut) |
| confirmed_at | TIMESTAMP NULL | Validation |
| created_at / updated_at | TIMESTAMP | |

Une nouvelle demande invalide les précédentes non confirmées ; l'adresse du compte ne change qu'à la confirmation (en transaction, avec verrou et revérification d'unicité).

### 3.3 `sport_seasons`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| name | VARCHAR(80) | |
| start_date | DATE | Inclusif |
| end_date | DATE | Inclusif |
| is_active | BOOLEAN | |
| created_at / updated_at | TIMESTAMP | |

Contraintes :
- `start_date <= end_date`.
- Les saisons ne se chevauchent pas (contrôle applicatif sous verrou) ; `name` UNIQUE ; CHECK `start_date <= end_date` en base.
- Une compétition doit être entièrement comprise dans une saison.
- Les règles historiques d'une saison ne doivent pas être réécrites rétroactivement sans décision explicite.

### 3.4 `age_categories`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| name | VARCHAR(100) | Nom générique |
| created_at / updated_at | TIMESTAMP | |

Cette table contient les catégories génériques indépendantes d'une saison. `name` est UNIQUE.

### 3.5 `season_age_categories`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| sport_season_id | BIGINT UNSIGNED FK | Saison |
| age_category_id | BIGINT UNSIGNED FK | Catégorie |
| code | VARCHAR(20) | Code FFTir saisonnier |
| sex | VARCHAR(20) | Sexe concerné |
| min_birth_date | DATE NULL | Borne incluse |
| max_birth_date | DATE NULL | Borne incluse |
| created_at / updated_at | TIMESTAMP | |

Contraintes :
- Une ligne représente une règle de catégorie pour une saison et un sexe.
- Les bornes sont inclusives.
- `min_birth_date` et `max_birth_date` peuvent être NULL pour représenter une borne ouverte.
- Absence de chevauchement entre plages pour une saison et un sexe (contrôle applicatif sous verrou de la saison) ; les trous sont autorisés.
- UNIQUE (`sport_season_id`, `sex`, `code`) ; CHECK `min_birth_date <= max_birth_date` ; index de recherche saison/sexe ; clés étrangères RESTRICT.
- Ajouter un index sur `(sport_season_id, sex, min_birth_date, max_birth_date)`.

La gestion des exceptions spécifiques à une discipline n'est pas définie pour la V1 ; ne pas inventer de table d'exception sans besoin confirmé.

### 3.6 `disciplines`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| name | VARCHAR(120) | Nom |
| description | TEXT NULL | |
| is_active | BOOLEAN | |
| created_at / updated_at | TIMESTAMP | |

Une discipline désactivée reste référencée par les compétitions historiques. Éviter la suppression physique dès qu'elle est utilisée.

Implémentation : `name` UNIQUE (collation insensible à la casse) ; `is_active` par défaut vrai, indexé ; pas de suppression applicative.

### 3.7 `shooting_ranges`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| name | VARCHAR(150) | |
| address | VARCHAR(255) | |
| postal_code | VARCHAR(20) | |
| city | VARCHAR(120) | |
| additional_info | TEXT NULL | |
| is_active | BOOLEAN | |
| created_at / updated_at | TIMESTAMP | |

Un stand désactivé reste associé aux compétitions historiques.

Implémentation : UNIQUE (`name`, `postal_code`, `city`) (insensible à la casse) ; `is_active` par défaut vrai, indexé ; pas de suppression applicative.

### 3.8 `competitions`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| name | VARCHAR(180) | |
| shooting_range_id | BIGINT UNSIGNED FK | Stand |
| sport_season_id | BIGINT UNSIGNED FK | Saison calculée |
| start_date | DATE | |
| end_date | DATE | |
| description | TEXT NULL | |
| status | VARCHAR(40) | Enum métier |
| archived_at | TIMESTAMP NULL | Archivage |
| created_by | BIGINT UNSIGNED FK users | Créateur historique |
| created_at / updated_at | TIMESTAMP | |

Contraintes :
- `start_date <= end_date`.
- La compétition est entièrement comprise dans la saison référencée.
- `created_by` conserve le créateur initial même après désactivation.
- Pas de suppression physique si des associations historiques existent.
- Le statut doit appartenir aux valeurs définies dans `REGLES_METIER.md`.

Lot B : aucune migration ; `status` et `archived_at` sont pilotés par `CompetitionLifecycle` (REGLES_METIER §5.7). La suppression d'un brouillon retire d'abord ses lignes `competition_disciplines` (clés étrangères `RESTRICT`).

Implémentation (Phase 4, lot A) : `CHECK (start_date <= end_date)`, `CHECK` sur les valeurs de `status` (défaut `DRAFT`), clés étrangères `RESTRICT` (stand, saison, `created_by`). Le contrôle « entièrement comprise dans la saison » est appliqué par `SeasonResolver` dans l'Action, non par une contrainte SQL.

### 3.9 `competition_disciplines`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| competition_id | BIGINT UNSIGNED FK | |
| discipline_id | BIGINT UNSIGNED FK | |
| created_at / updated_at | TIMESTAMP | |

Contrainte :
- UNIQUE `(competition_id, discipline_id)`, clés étrangères `RESTRICT` (Phase 4, lot A).

Ne pas supprimer cette association si des séries ou inscriptions y sont rattachées.

### 3.10 `series`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| competition_discipline_id | BIGINT UNSIGNED FK | |
| date | DATE | Date de série |
| start_time | TIME | Début |
| end_time | TIME | Fin |
| capacity | UNSIGNED INT | Capacité maximale |
| is_cancelled | BOOLEAN | Annulation |
| created_by | BIGINT UNSIGNED FK users | Créateur |
| created_at / updated_at | TIMESTAMP | |

Contraintes :
- `capacity >= 1` (capacité strictement positive, décision validée) : validation serveur et, si la version MariaDB le garantit, `CHECK`.
- `start_time < end_time`.
- La date est dans l'intervalle de la compétition.
- Séries d'une même discipline et compétition : pas de chevauchement.
- Une série avec inscriptions historiques n'est pas supprimable.
- Une série avec inscriptions confirmées ne peut pas changer de date ou d'horaire ; elle doit être annulée et remplacée.

Mise en œuvre (Phase 5, lot A) :
- Table `series` avec `CHECK (capacity >= 1)` et `CHECK (start_time < end_time)` (vérifiés sur MariaDB 12.3) ; clés étrangères en `RESTRICT` ; index `(competition_discipline_id, date, start_time)`.
- Le non-chevauchement, la date dans la compétition et le verrouillage des horaires sont contrôlés côté serveur dans une transaction (compétition verrouillée `FOR UPDATE`), non par contrainte SQL.
- Une compétition ou un lien `competition_disciplines` ayant des séries ne peut pas être supprimé ; la discipline retirée d'une compétition doit être sans série.
- Les heures sont exposées au format `HH:MM`.

Mise en œuvre (Phase 5, lot B) : l'annulation positionne `is_cancelled` (aucune autre colonne ajoutée) ; la suppression physique n'est possible que sans inscription historique (`SeriesRegistrationInspector`, neutre jusqu'à la Phase 6, puis contrôle sur `registrations`). Aucune migration.

Si les séries traversant minuit devaient être autorisées un jour, remplacer le modèle date + heures par des `starts_at` / `ends_at` en DATETIME. Ce cas n'est pas prévu actuellement.

### 3.11 `registrations`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| user_id | BIGINT UNSIGNED FK users | Compétiteur |
| series_id | BIGINT UNSIGNED FK series | Série |
| status | VARCHAR(30) | `CONFIRMED`, `CANCELLED` |
| attendance_status | VARCHAR(30) | `NOT_RECORDED`, `PRESENT`, `ABSENT` |
| previous_registration_id | BIGINT UNSIGNED NULL FK registrations | Inscription remplacée |
| created_by | BIGINT UNSIGNED FK users | Auteur de création |
| cancelled_by | BIGINT UNSIGNED NULL FK users | Auteur annulation |
| cancelled_at | TIMESTAMP NULL | Date annulation |
| cancellation_reason | VARCHAR(40) NULL | Motif |
| cancellation_comment | TEXT NULL | Commentaire interne |
| created_at / updated_at | TIMESTAMP | |

Règles :
- Une inscription annulée est conservée.
- Une nouvelle inscription remplaçant une ancienne référence l'ancienne via `previous_registration_id`.
- Une inscription confirmée ne peut exister qu'une fois pour un couple compétiteur/série.
- Le compétiteur doit être actif au moment de l'inscription.
- `attendance_status` est significatif pour les inscriptions confirmées ; ne pas confondre statut d'inscription et présence.
- Le commentaire d'annulation est visible uniquement à la gestion sportive.

Mise en œuvre (Phase 6, lot B) : annulation par mise à jour de la ligne (`status`, `cancelled_by`, `cancelled_at`, `cancellation_reason`, `cancellation_comment`), sans migration ; voir REGLES_METIER §7.8.

Mise en œuvre (Phase 6, lot C) : `previous_registration_id` est renseigné par le changement de série (colonne existante, sans migration) ; voir REGLES_METIER §7.9.

Mise en œuvre (Phase 6, lot A), vérifiée sur MariaDB 12.3.4 :
- Colonne générée `active_user_id BIGINT UNSIGNED NULL AS (CASE WHEN status = 'CONFIRMED' THEN user_id ELSE NULL END) STORED` (`PERSISTENT` est un alias de `STORED` ; `STORED` est retenu) et index `UNIQUE (series_id, active_user_id)` nommé `registrations_one_confirmed_per_series`. Les valeurs `NULL` multiples étant admises, un compétiteur peut avoir plusieurs lignes annulées pour une même série.
- `CHECK` sur les valeurs de `status` et de `attendance_status` ; clés étrangères en `RESTRICT` ; index `(series_id, status)` (capacité) et `(user_id, status)` (planning du compétiteur).
- Aucune seconde contrainte SQL pour le chevauchement : il est contrôlé côté serveur dans la transaction, après verrouillage du compétiteur (§7.6 des règles métier).

#### Unicité des inscriptions actives

MariaDB permet d'utiliser une colonne générée et un index unique pour imposer l'unicité des inscriptions confirmées.

Concept :

```sql
active_user_id BIGINT UNSIGNED
  AS (CASE WHEN status = 'CONFIRMED' THEN user_id ELSE NULL END) PERSISTENT
```

Puis :

```sql
UNIQUE KEY registrations_one_confirmed_per_series (series_id, active_user_id)
```

Vérifier la syntaxe exacte sur la version MariaDB retenue et sa compatibilité avec les migrations Laravel. Les lignes annulées produisent `NULL` et peuvent être conservées en nombre.

Une seconde contrainte fonctionnelle peut être nécessaire pour prévenir des inscriptions dupliquées selon la politique retenue. Les tests doivent couvrir les réinscriptions après annulation.

### 3.12 `results`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| registration_id | BIGINT UNSIGNED FK UNIQUE | Une valeur courante |
| score | DECIMAL(8,2) | >= 0 |
| created_by | BIGINT UNSIGNED FK users | Auteur initial |
| created_at / updated_at | TIMESTAMP | |

Le résultat est lié à l'inscription, et non directement à la série ou au compétiteur : ces relations sont obtenues via l'inscription.

La contrainte `score >= 0` doit être vérifiée par validation et, si la version MariaDB le garantit, par CHECK.

Mise en œuvre (Phase 7, lot B) : `registration_id` est une clé étrangère `RESTRICT` unique, `score >= 0` est vérifié par `CHECK` MariaDB et par validation, la table n'a aucune suppression applicative. Une correction met à jour le score courant et crée une entrée d'audit avec ancienne et nouvelle valeurs.

Un résultat déjà saisi est conservé si l'inscription, la série ou la compétition est ensuite annulée.

### 3.13 `news`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| title | VARCHAR(200) | |
| content | LONGTEXT | |
| status | VARCHAR(30) | `DRAFT`, `PUBLISHED`, `ARCHIVED` |
| published_at | TIMESTAMP NULL | Date de la première publication, conservée ensuite |
| announced_at | TIMESTAMP NULL | Renseignée à la première publication, dans la transaction qui crée l'annonce ; garantit qu'elle n'est jamais renvoyée (décision validée, lot B) |
| created_by | BIGINT UNSIGNED FK users | Créateur historique ; `RESTRICT` |
| created_at / updated_at | TIMESTAMP | |

La première publication déclenche les notifications. Une correction après publication ne doit pas redéclencher l'annonce. Contrainte `CHECK` sur `status` ; index `(status, published_at)`. Suppression physique uniquement d'un brouillon jamais publié.

### 3.14 `notifications`

La table Laravel `notifications` peut être utilisée si son format JSON convient.

Chaque notification doit permettre :
- L'identification du destinataire.
- Le type.
- Les données utiles.
- La date de lecture.
- La date de création.

L'utilisateur ne peut consulter que ses propres notifications.

Décision d'implémentation (Phase 8, lot A) : table Laravel standard (`id` CHAR(36), `type`, `notifiable_type`/`notifiable_id`, `data` JSON, `read_at`, `created_at`, `updated_at`). `data` contient `type`, `title`, `message` (français) et `link` optionnel. Pas de purge automatique.

### 3.15 `email_logs`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| user_id | BIGINT UNSIGNED NULL FK users | Compte destinataire s'il existe ; `RESTRICT` (ajout du lot A, à valider) |
| news_id | BIGINT UNSIGNED NULL FK news | Actualité annoncée (type `NEWS_ANNOUNCEMENT`) ; `RESTRICT` ; permet la relance sans stocker de charge utile (lot B) |
| registration_id | BIGINT UNSIGNED NULL FK registrations | Inscription concernée (e-mails métier) ; `RESTRICT` (lot C) |
| competition_id | BIGINT UNSIGNED NULL FK competitions | Compétition concernée (e-mails métier) ; `RESTRICT` (lot C) |
| subject_user_id | BIGINT UNSIGNED NULL FK users | Compte concerné, ex. compétiteur désactivé ; `RESTRICT` (lot C) |
| cancelled_count | UNSIGNED INT NULL | Inscriptions annulées (désactivation) ; permet la relance sans charge utile (lot C) |
| recipient | VARCHAR(254) | Destinataire |
| subject | VARCHAR(255) | Sujet |
| type | VARCHAR(100) | Type d'e-mail |
| status | VARCHAR(20) | `PENDING`, `SENT`, `FAILED` |
| error_message | TEXT NULL | Échec |
| attempt_count | UNSIGNED INT | Nombre de tentatives |
| sent_at | TIMESTAMP NULL | Envoi |
| created_at / updated_at | TIMESTAMP | |

Chaque tentative d'envoi est tracée dans la table enfant `email_attempts` (décision validée), sans écraser l'historique. `email_logs.attempt_count` et `status` sont l'état courant dérivé des tentatives.

#### 3.15.1 `email_attempts`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| email_log_id | BIGINT UNSIGNED FK email_logs | Un `email_logs` a N tentatives ; `RESTRICT` |
| status | VARCHAR(20) | `SENT` ou `FAILED` |
| failure_reason | TEXT NULL | Motif d'échec, sans secret |
| attempted_at | TIMESTAMP | Date de la tentative (UTC) |
| created_at / updated_at | TIMESTAMP | |

Une ligne par tentative, y compris les relances manuelles. Index `(email_log_id, attempted_at)`.

#### 3.15.2 Sessions

La table Laravel `sessions` (§4) stocke pour chaque session : user-agent brut, adresse IP et dernière activité. Aucune empreinte d'appareil n'est calculée ni stockée. Le libellé lisible (navigateur / système) est calculé à l'affichage à partir du user-agent brut. La session est révocable côté serveur et n'est visible que de son propriétaire.

Implémentation (lot A) : driver de session `database` ; la table `sessions` ajoute à la table Laravel standard une clé étrangère nommée `sessions_user_id_foreign` vers `users` (`RESTRICT`). Les colonnes `ip_address`, `user_agent` et `last_activity` sont fournies par Laravel. L'inactivité (30 min gestion sportive, 2 h compétiteur) est appliquée par middleware.

#### 3.15.3 `reminder_deliveries`

Suivi d'idempotence des rappels automatiques (Phase 8, lot D ; REGLES_METIER §10). Une ligne par rappel créé ; aucune purge automatique.

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| user_id | BIGINT UNSIGNED FK users | Destinataire ; `RESTRICT` |
| series_id | BIGINT UNSIGNED FK series | Série concernée ; `RESTRICT` |
| registration_id | BIGINT UNSIGNED FK registrations | Inscription ayant déclenché le rappel ; `RESTRICT` |
| type | VARCHAR(30) | `SEVEN_DAYS`, `FORTY_EIGHT_HOURS`, `EVENING_BEFORE` |
| due_at | TIMESTAMP | Échéance calculée (UTC) |
| created_at | TIMESTAMP | Création |

Contrainte unique `(user_id, series_id, type)` : un destinataire ne reçoit qu'un rappel de chaque type pour une série, même après annulation puis réinscription ou rejeu du scheduler. Les e-mails de rappel sont journalisés dans `email_logs` (types `REMINDER_7_DAYS`, `REMINDER_48_HOURS`, `REMINDER_EVENING_BEFORE`, `registration_id` renseigné).

### 3.16 `club_settings`

Une seule ligne de paramètres est prévue.

Champs :
- `id`
- `club_name`
- `address`
- `postal_code`
- `city`
- `contact_email`
- `phone`
- `created_at`
- `updated_at`

L'unicité de la ligne doit être garantie par une stratégie applicative et, si possible, une contrainte adaptée.

Implémentation (Phase 3, lot C) :
- `id` BIGINT UNSIGNED PK **sans AUTO_INCREMENT** (MariaDB l'interdit dans une clause `CHECK`) et contrainte `club_settings_single_row CHECK (id = 1)` : une seconde ligne est impossible en base.
- Types : `club_name` VARCHAR(150) NOT NULL ; `address` VARCHAR(255), `postal_code` VARCHAR(20), `city` VARCHAR(120), `contact_email` VARCHAR(255), `phone` VARCHAR(30), tous NULL.
- Valeur initiale insérée par la migration : `id = 1`, `club_name = 'Club de tir'`, autres champs vides (à renseigner par la gestion sportive). L'application recrée cette ligne si elle venait à manquer ; aucune route de création ni de suppression.
- Accès applicatif : `ClubSetting::instance()` et le service `App\Services\Club\ClubSettings::current()` (mémorisé par requête), destiné à la Phase 8 (nom/signature des e-mails). L'e-mail de contact n'est pas un expéditeur.
- L'identifiant d'audit (`entity_id`) est `'1'`.

### 3.17 `audit_logs`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| actor_id | BIGINT UNSIGNED NULL FK users | Auteur, NULL pour système |
| subject_user_id | BIGINT UNSIGNED NULL FK users, index (subject_user_id, created_at) | Compétiteur concerné par l'entrée ; NULL si aucune personne n'est visée |
| action | VARCHAR(100) | Type d'action |
| entity_type | VARCHAR(100) | Type de cible |
| entity_id | VARCHAR(64) | Identifiant stable de cible |
| description | TEXT | Description |
| old_values | JSON NULL | Anciennes valeurs |
| new_values | JSON NULL | Nouvelles valeurs |
| created_at | TIMESTAMP | Horodatage |

Le journal est append-only depuis l'application. Le modèle `AuditLog` et son builder refusent toute modification ou suppression (y compris `query()->update()/delete()/upsert()`) ; les clés sensibles (mot de passe, jeton, secret…) des valeurs sont masquées en `[REDACTED]` à la création ; un `actor_id` NULL désigne le système.

`subject_user_id` (lot B de la Phase 9) désigne le compétiteur concerné et alimente « Mon historique » ; il est renseigné par `AuditTrail::record(..., $subject)` pour la création, le changement de série et l'annulation d'inscription, la correction exceptionnelle et la saisie/correction de résultat. Les annulations automatiques (série/compétition annulée, désactivation du compte) portent `new_values.automatic = true`.

Backfill (migration `add_subject_user_id_to_audit_logs`) : seule exception documentée à l'ajout seul, elle passe par le query builder, n'écrit que `subject_user_id` et uniquement là où il est NULL (rejouable sans effet). Rattachement via `new_values.competitor_id` (actions d'inscription) ou `new_values.registration_id` → inscription (résultats) ; les autres entrées restent à NULL et hors de l'historique personnel. Les anciennes annulations de désactivation sont reconnues à leur description.

- Aucun endpoint de modification.
- Aucun endpoint de suppression.
- Pas de cascade de suppression depuis `users`.
- Accès complet à la gestion sportive.
- Vue filtrée par événements personnels pour le compétiteur.

Pour préserver les références après désactivation d'un utilisateur, conserver la relation vers le compte. La suppression physique des comptes n'est pas autorisée dans le fonctionnement normal.

### 3.18 `login_logs`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| user_id | BIGINT UNSIGNED NULL FK users | Compte identifié si connu |
| email_attempted | VARCHAR(254) NULL | Pour tentative non résolue |
| ip_address | VARCHAR(45) | IPv4/IPv6 |
| user_agent | TEXT NULL | Client |
| event_type | VARCHAR(30) | Succès/échec |
| created_at | TIMESTAMP | |

Conservation : 12 mois, puis purge planifiée (la purge planifiée n'est pas encore implémentée ; à livrer avec les tâches planifiées).

Valeurs de `event_type` implémentées (lot A) : `SUCCESS`, `FAILURE`. Une tentative refusée par la limitation est consignée en `FAILURE`. Le motif détaillé d'échec (mauvais mot de passe, compte invité, désactivé) n'est pas stocké : la documentation ne prévoit pas de colonne dédiée.

Limiter les accès à cette table. Chaque utilisateur ne voit que ses propres événements. La gestion sportive peut consulter les journaux nécessaires à la sécurité.

## 4. Tables techniques Laravel

Selon les fonctionnalités et la version retenue :
- `sessions`
- `password_reset_tokens`
- `personal_access_tokens`
- `jobs`
- `job_batches`
- `failed_jobs`
- `cache`
- `cache_locks`

Ne pas dupliquer les tables que Laravel crée déjà.

## 5. Relations principales

```text
users
 ├── user_invitations
 ├── registrations
 │    ├── series
 │    │    └── competition_disciplines
 │    │         ├── competitions
 │    │         └── disciplines
 │    └── results
 ├── notifications
 ├── audit_logs (actor)
 └── login_logs

competitions
 ├── shooting_ranges
 ├── sport_seasons
 └── competition_disciplines
      └── series
           └── registrations
                └── results

sport_seasons
 └── season_age_categories
      └── age_categories
```

## 6. Index à prévoir

Au minimum :
- `users.email` UNIQUE.
- `users.uuid` UNIQUE.
- `users(role, status)`.
- `competitions(status, start_date)`.
- `competitions(sport_season_id)`.
- `competition_disciplines(competition_id, discipline_id)` UNIQUE.
- `series(competition_discipline_id, date)`.
- `registrations(series_id, active_user_id)` UNIQUE via colonne générée.
- `registrations(user_id, status)`.
- `registrations(series_id, status)`.
- `registrations(previous_registration_id)`.
- `results(registration_id)` UNIQUE.
- `notifications(user_id, read_at)`.
- `audit_logs(entity_type, entity_id, created_at)`.
- `audit_logs(actor_id, created_at)`.
- `login_logs(user_id, created_at)`.
- `login_logs(created_at)` pour purge.

Ajouter les index après examen des requêtes réellement utilisées et de leur plan d'exécution.

## 7. Suppression et conservation

- Les inscriptions ne sont jamais supprimées physiquement.
- Les résultats sont conservés.
- Les compétitions avec données historiques ne sont pas supprimées.
- Les séries avec inscriptions historiques ne sont pas supprimées.
- Les comptes désactivés sont conservés.
- Les disciplines et stands utilisés historiquement sont désactivés plutôt que supprimés.
- Les audits sont conservés sans limite de durée.
- Les journaux de connexion sont purgés au-delà de 12 mois.

Éviter `ON DELETE CASCADE` sur les entités historiques. Utiliser des contraintes `RESTRICT` ou `NO ACTION` adaptées à MariaDB.

## 8. Règles à implémenter dans les services, pas seulement en SQL

MariaDB ne fournit pas de contrainte d'exclusion temporelle générale équivalente à certains autres SGBD. Les règles suivantes doivent être contrôlées dans une transaction :

- Pas de dépassement de capacité.
- Pas de chevauchement de séries pour un compétiteur.
- Pas de chevauchement entre séries de même discipline dans une compétition.
- Série dans les dates de compétition.
- Compétition dans une seule saison.
- Résultat uniquement si présence `PRESENT`.
- Conditions de passage à `FINISHED`.
- Désactivation du dernier membre de gestion sportive interdite.
- Invalidation des inscriptions futures lors de la désactivation d'un compétiteur.

## 9. Décisions validées (Phase 0) et points restés ouverts

### 9.1 Décisions validées

1. Licence FFTir, date de naissance et sexe : obligatoires pour un compétiteur, facultatifs pour un membre de la gestion sportive (§3.1).
2. `sex` : valeurs `M` et `F`.
3. Capacité de série strictement positive (`>= 1`) (§3.10).
4. Fuseau de référence `Europe/Paris` pour les dates/heures métier ; horodatages techniques en UTC, convertis à l'affichage (§1).
5. Transitions de statut des compétitions : voir `REGLES_METIER.md` §5.2.
6. Sessions : user-agent brut, IP et dernière activité ; pas d'empreinte d'appareil ; libellé lisible calculé à l'affichage (§3.15.2).
7. Détection de connexion inhabituelle reportée à la Phase 8 ; en Phase 2 seul `login_logs` est implémenté.
8. Tentatives d'e-mail : table `email_attempts` liée à `email_logs`, une ligne par tentative (§3.15.1).
9. Catégorie FFTir en V1 : calcul et paramétrage côté gestion sportive, affichage dans le profil du compétiteur ; ni filtre ni export par catégorie.

10. Phase 2 (lot A) : le premier compte `SPORTS_MANAGEMENT` est créé par la commande Artisan `mytir:create-first-manager`, à exécuter une seule fois (mot de passe saisi de manière masquée, jamais en option ni par défaut ; refus si un compte de gestion sportive existe déjà, quel que soit son statut).
11. Phase 2 : l'annulation des inscriptions futures d'un compétiteur désactivé est branchée en Phase 6 (table `registrations` absente) ; la Phase 2 pose uniquement un point d'extension appelé à la désactivation.
12. Phase 2 : la récupération assistée de compte est hors Phase 2.

### 9.2 Points restés ouverts

- Modèle et paramètres de détection des connexions inhabituelles (Phase 8).
- Exceptions de catégorie propres à une discipline (non prévues en V1).
- ~~Forme exacte de l'unicité des inscriptions actives (§3.11)~~ : tranché en Phase 6, lot A (colonne générée `STORED` + index unique, vérifié sur MariaDB 12.3.4) ; le chevauchement reste un contrôle applicatif verrouillé.
- Nécessité de `CHECK` conditionnels (rôle, capacité, score) selon leur support sur la version MariaDB retenue.
- Stratégie de sauvegarde et restauration avant production.

Les migrations ne sont générées qu'une fois le schéma détaillé validé en Phase 1/2 ; les points ouverts non bloquants pour la table concernée ne doivent pas être tranchés arbitrairement.
