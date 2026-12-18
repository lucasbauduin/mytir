# Modèle de données MariaDB — MyTir

## 1. Conventions générales

- MariaDB est le SGBD cible.
- Clés primaires internes : `BIGINT UNSIGNED`.
- Identifiants publics : UUID v7 en `CHAR(36)`, index `UNIQUE`.
- Dates métier : `DATE`.
- Heures : `TIME` lorsque le créneau est nécessairement dans une seule journée.
- Horodatages techniques : `DATETIME` ou types Laravel cohérents, stockés selon une convention UTC.
- Scores : `DECIMAL(8,2)`.
- Données structurées d'audit : `JSON`.
- Les noms SQL sont en `snake_case`.
- Les clés étrangères et index doivent être nommés de manière explicite.

Les migrations définitives doivent être vérifiées sur la version MariaDB retenue. Ne pas supposer que toutes les syntaxes MySQL sont identiques dans toutes les versions MariaDB.

## 2. Identifiants et UUID

Chaque entité principale exposée par l'API possède :
- `id BIGINT UNSIGNED` comme clé primaire interne.
- `uuid CHAR(36) NOT NULL UNIQUE` comme identifiant public.

Utiliser UUID version 7 généré par un composant compatible avec la version de Laravel/PHP installée. Ne pas supposer que `Str::uuid()` produit nécessairement un UUID v7 : vérifier l'API disponible et écrire un test de version.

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
| email | VARCHAR(254) | Obligatoire, unique |
| password | VARCHAR(255) NULL | NULL avant activation |
| phone | VARCHAR(40) NULL | Facultatif |
| license_number | VARCHAR(60) NULL | Licence FFTir |
| birth_date | DATE NULL | Date de naissance |
| sex | VARCHAR(20) NULL | Valeur contrôlée par enum |
| role | VARCHAR(40) | `SPORTS_MANAGEMENT` ou `COMPETITOR` |
| status | VARCHAR(30) | `INVITED`, `ACTIVE`, `DISABLED` |
| email_verified_at | TIMESTAMP NULL | Vérification e-mail |
| created_at / updated_at | TIMESTAMP | Laravel |

Contraintes :
- `email` unique après normalisation cohérente.
- Le mot de passe est haché.
- Ne jamais stocker de mot de passe en clair.
- Ne pas supprimer physiquement un compte ayant des références historiques.
- Les règles de nullabilité de licence, date de naissance et sexe doivent être confirmées dans la validation métier avant de les rendre `NOT NULL`.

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
- Les saisons ne doivent pas se chevaucher si elles représentent une chronologie annuelle unique.
- Une compétition doit être entièrement comprise dans une saison.
- Les règles historiques d'une saison ne doivent pas être réécrites rétroactivement sans décision explicite.

### 3.4 `age_categories`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| name | VARCHAR(100) | Nom générique |
| created_at / updated_at | TIMESTAMP | |

Cette table contient les catégories génériques indépendantes d'une saison.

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
- Vérifier l'absence de chevauchement incohérent entre plages pour une saison et un sexe.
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

### 3.9 `competition_disciplines`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| competition_id | BIGINT UNSIGNED FK | |
| discipline_id | BIGINT UNSIGNED FK | |
| created_at / updated_at | TIMESTAMP | |

Contrainte :
- UNIQUE `(competition_id, discipline_id)`.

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
- `capacity >= 0` (la décision d'autoriser zéro capacité doit être confirmée à l'implémentation ; par défaut, préférer une capacité strictement positive).
- `start_time < end_time`.
- La date est dans l'intervalle de la compétition.
- Séries d'une même discipline et compétition : pas de chevauchement.
- Une série avec inscriptions historiques n'est pas supprimable.
- Une série avec inscriptions confirmées ne peut pas changer de date ou d'horaire ; elle doit être annulée et remplacée.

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

Une correction met à jour le score courant et crée une entrée d'audit avec ancienne et nouvelle valeurs.

Un résultat déjà saisi est conservé si l'inscription, la série ou la compétition est ensuite annulée.

### 3.13 `news`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| title | VARCHAR(200) | |
| content | LONGTEXT | |
| status | VARCHAR(30) | `DRAFT`, `PUBLISHED`, `ARCHIVED` |
| published_at | TIMESTAMP NULL | |
| created_by | BIGINT UNSIGNED FK users | Créateur historique |
| created_at / updated_at | TIMESTAMP | |

La première publication déclenche les notifications. Une correction après publication ne doit pas redéclencher l'annonce.

### 3.14 `notifications`

La table Laravel `notifications` peut être utilisée si son format JSON convient.

Chaque notification doit permettre :
- L'identification du destinataire.
- Le type.
- Les données utiles.
- La date de lecture.
- La date de création.

L'utilisateur ne peut consulter que ses propres notifications.

### 3.15 `email_logs`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| recipient | VARCHAR(254) | Destinataire |
| subject | VARCHAR(255) | Sujet |
| type | VARCHAR(100) | Type d'e-mail |
| status | VARCHAR(20) | `PENDING`, `SENT`, `FAILED` |
| error_message | TEXT NULL | Échec |
| attempt_count | UNSIGNED INT | Nombre de tentatives |
| sent_at | TIMESTAMP NULL | Envoi |
| created_at / updated_at | TIMESTAMP | |

Pour tracer précisément chaque tentative, préférer une table enfant `email_attempts` ou une ligne par tentative plutôt que d'écraser l'historique dans un simple compteur. Le choix final doit garantir l'affichage des relances et de leurs résultats.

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

### 3.17 `audit_logs`

| Colonne | Type indicatif | Règle |
|---|---|---|
| id | BIGINT UNSIGNED PK | |
| uuid | CHAR(36) UNIQUE | |
| actor_id | BIGINT UNSIGNED NULL FK users | Auteur, NULL pour système |
| action | VARCHAR(100) | Type d'action |
| entity_type | VARCHAR(100) | Type de cible |
| entity_id | VARCHAR(64) | Identifiant stable de cible |
| description | TEXT | Description |
| old_values | JSON NULL | Anciennes valeurs |
| new_values | JSON NULL | Nouvelles valeurs |
| created_at | TIMESTAMP | Horodatage |

Le journal est append-only depuis l'application :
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

Conservation : 12 mois, puis purge planifiée.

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

## 9. Points à confirmer avant migrations définitives

Ne pas inventer les choix suivants :
1. Nullabilité définitive de la licence, date de naissance et sexe.
2. Valeurs autorisées exactes pour `sex`.
3. Possibilité d'une capacité de série égale à zéro.
4. Fuseau horaire de référence et stratégie de stockage UTC.
5. Politique exacte de transition entre tous les statuts de compétition.
6. Champs et format exacts de l'identification d'appareil pour les sessions.
7. Modèle de détection des connexions inhabituelles.
8. Détail du schéma des tentatives d'e-mail.
9. Si des catégories FFTir doivent être calculées et affichées dans les vues compétiteur dès la V1, au-delà de leur paramétrage.

Les migrations doivent être générées seulement après validation du schéma détaillé.
