# Règles métier — MyTir

Ce document décrit les règles fonctionnelles qui doivent être appliquées par l'API, quel que soit le client utilisé.

## 1. Utilisateurs et rôles

### 1.1 Rôles

- `SPORTS_MANAGEMENT` : accès aux fonctions de gestion sportive.
- `COMPETITOR` : accès aux fonctions personnelles de compétiteur.

Tous les membres de la gestion sportive ont les mêmes permissions.

### 1.2 Invitation et activation

- La gestion sportive invite un compétiteur par adresse e-mail.
- Un membre de la gestion sportive peut inviter un autre membre de gestion sportive.
- Le destinataire reçoit un lien sécurisé.
- Il définit son mot de passe lors de l'activation.
- Le jeton d'activation est stocké haché, à usage unique et limité dans le temps.
- Un compte invité ne peut pas se connecter avant activation.

Mise en œuvre (Phase 2, lot B ; décisions validées par le propriétaire) :
- Durée de validité d'une invitation : 7 jours par défaut, configurable (`INVITATION_TTL_HOURS`) ; la documentation métier ne la fixait pas.
- Ré-invitation : un compte `INVITED` est réutilisé (données mises à jour) et les jetons précédents non acceptés sont invalidés ; seul le dernier lien fonctionne. Une adresse déjà rattachée à un compte `ACTIVE` ou `DISABLED` est refusée (422).
- Licence, date de naissance et sexe sont obligatoires pour un compétiteur (validation serveur) ; seule la gestion sportive peut inviter.
- À l'activation, l'invité choisit son mot de passe (12 caractères minimum) : le compte passe à `ACTIVE`, sans connexion automatique, et `email_verified_at` n'est pas renseigné (la validation d'e-mail relève du lot C).
- Jeton expiré, déjà utilisé ou invalide : refus explicite (422) sans autre information sur le compte.
- Réinitialisation du mot de passe : parcours distinct, réservé aux comptes `ACTIVE` ; la réponse est identique que le compte existe ou non. Jeton haché, à usage unique, valable 60 minutes ; un nouveau jeton remplace le précédent. Après réinitialisation, toutes les sessions du compte sont révoquées.
- E-mails mis en file d'attente ; un échec d'envoi n'annule pas l'opération. Le suivi des envois et la relance manuelle restent en Phase 8. Le jeton n'est jamais journalisé (en développement, le mailer `log` écrit toutefois le lien dans les logs : usage local uniquement).
- Audit : `USER_INVITED` et `USER_ACTIVATED` (sans mot de passe ni jeton). La réinitialisation n'est pas auditée (non demandée).

### 1.3 Modification du profil

Chaque utilisateur peut modifier ses propres données personnelles. Le changement d'e-mail n'est effectif qu'après validation de la nouvelle adresse.

Le changement de mot de passe depuis le profil nécessite le mot de passe actuel. La réinitialisation par e-mail suit un parcours distinct.

### 1.4 Désactivation d'un compétiteur

Lors de la désactivation :
1. Bloquer les connexions et nouvelles inscriptions.
2. Annuler les inscriptions futures encore confirmées.
3. Libérer les places.
4. Notifier la gestion sportive.
5. Journaliser la désactivation et les annulations.
6. Conserver les inscriptions passées, présences et résultats.

La désactivation ne supprime pas le compte ni son historique.

### 1.5 Désactivation d'un gestionnaire

Il doit rester au moins un compte actif `SPORTS_MANAGEMENT`.

Avant de désactiver le dernier gestionnaire actif, attribuer le rôle à un autre compte actif et vérifier la présence d'au moins un gestionnaire actif après opération.

Les entités créées par un gestionnaire gardent leur créateur historique.

## 2. Sécurité des comptes

- Mot de passe de 12 caractères minimum.
- Pas de règles artificielles de complexité.
- Hachage sécurisé.
- Limitation progressive des tentatives répétées.
- Limitation complémentaire par IP.
- Pas de blocage définitif du compte à la suite d'échecs de connexion.
- Pas de validation e-mail supplémentaire à chaque connexion depuis un nouvel appareil.
- Alerte e-mail en cas de connexion considérée inhabituelle (Phase 8, voir §2.2).
- Sessions simultanées autorisées.
- Consultation et révocation des sessions depuis le profil.
- Déconnexion après 30 minutes d'inactivité pour la gestion sportive et 2 heures pour les compétiteurs.
- Réauthentification pour les opérations sensibles définies.
- Récupération assistée possible si l'adresse e-mail est inaccessible.
- Après récupération assistée, valider la nouvelle adresse, notifier l'ancienne si accessible et révoquer toutes les sessions actives.
- Pas d'e-mail supplémentaire à chaque révocation de session.

### 2.0 Mise en œuvre (Phase 2, lot A)

- Mot de passe : minimum 12 caractères, aucune règle de complexité, hachage Laravel.
- À la connexion, un compte inexistant, `INVITED`, `DISABLED` ou un mot de passe incorrect produisent la même réponse (« Identifiants incorrects. ») afin de ne pas révéler l'état d'un compte. Chaque tentative est journalisée.
- Limitation progressive (paramètres de départ configurables dans `backend/config/auth_throttle.php`, non fixés par les décisions précédentes) : à partir de 5 échecs consécutifs pour un compte (20 pour une adresse IP), attente de 1, 5, 15 puis 30 minutes (plafond). Aucun blocage définitif ; les compteurs expirent après 24 h sans échec et un succès remet le compte à zéro.
- La déconnexion après inactivité (30 min / 2 h) et le refus des comptes devenus non actifs sont appliqués côté serveur à chaque requête authentifiée.
- Le premier gestionnaire est créé par la commande `mytir:create-first-manager` (décision validée).
- Décision validée : l'annulation des inscriptions futures d'un compétiteur désactivé (§1.4, points 2 et 3) a été branchée en Phase 6, lot B (§7.8) ; la Phase 2 fournit seulement un point d'extension appelé à la désactivation.
- Décision validée : la récupération assistée de compte est hors Phase 2.

### 2.0.1 Mise en œuvre (Phase 2, lot C : profil, sessions, réauthentification)

Hypothèses retenues par défaut à la livraison du lot C, **à valider par le propriétaire** (le plan présenté n'a pas reçu de réponse explicite sur ces points) :

- Q1 : un utilisateur ne modifie lui-même que son nom, son prénom et son téléphone. Licence, date de naissance et sexe (qui déterminent la catégorie FFTir) relèvent de la gestion sportive (lot D). L'e-mail suit la procédure de validation ci-dessous.
- Q2 : les opérations sensibles exigeant une réauthentification récente sont le changement d'adresse e-mail et la révocation de toutes les autres sessions. Le changement de mot de passe exige le mot de passe actuel. La révocation d'une seule session n'exige pas de réauthentification. Fenêtre de réauthentification : 10 minutes (`reauth_window_minutes`) ; une connexion récente compte comme réauthentification. Mot de passe erroné : mêmes limitations progressives que la connexion.
- Q3 : le lien de validation d'un nouvel e-mail est à usage unique et valable 24 h (`email_change_ttl_hours`) ; l'ancienne adresse reste active jusqu'à validation et reçoit une notification après changement ; une nouvelle demande annule la précédente. La réponse à la demande est identique que l'adresse soit libre ou non. La confirmation est publique (le jeton suffit, limitée par IP) car le lien peut être ouvert hors session ; elle met `email_verified_at` à jour.
- Q4 : « déconnecter toutes les autres sessions » est proposé.
- Q5 : les révocations de session et les consultations ne sont pas auditées ; changement de profil, de mot de passe et d'e-mail le sont (sans secret). Aucun e-mail n'est envoyé à la révocation de session.
- Q6 : le changement de mot de passe révoque les autres sessions.

Un utilisateur ne voit et ne révoque que ses propres sessions ; la session courante n'est pas révocable par cette voie (utiliser la déconnexion). L'identifiant exposé d'une session est opaque. L'historique de connexions personnel liste les événements `login_logs` du compte (succès et échecs ciblant le compte), paginés, sans l'adresse saisie. La purge à 12 mois reste à livrer avec les tâches planifiées.

### 2.0.2 Mise en œuvre (Phase 2, lot D : gestion des comptes)

Hypothèses retenues par défaut à la livraison du lot D, **à valider par le propriétaire** :

- D1 : désactiver ou rétrograder le dernier gestionnaire actif est refusé (422) ; il faut d'abord attribuer le rôle `SPORTS_MANAGEMENT` à un autre compte actif (modification du rôle). Aucun remplacement automatique. Le contrôle est fait dans la transaction, après verrouillage ordonné par id de la cible et de tous les gestionnaires actifs.
- D2 : la gestion sportive ne peut ni désactiver son propre compte ni modifier son propre rôle.
- D3 : aucune réauthentification n'est exigée pour ces opérations (la liste du lot C reste limitée au changement d'e-mail et à la révocation de toutes les autres sessions).
- D4 : l'e-mail n'est pas modifiable par la gestion sportive (changement validé par l'intéressé) ; la récupération assistée reste hors Phase 2.
- D5 : seules les transitions `ACTIVE` vers `DISABLED` et `DISABLED` vers `ACTIVE` existent. Un compte `INVITED` est consultable et modifiable mais non désactivable (ré-invitation possible). La réactivation conserve le mot de passe et ne restaure aucune inscription annulée.
- D6 : la notification de la gestion sportive (§1.4 point 4) est reportée avec les notifications (Phase 8) ; seul l'audit est écrit. Les points 2 et 3 restent en Phase 6 : la désactivation d'un compétiteur appelle le point d'extension `CompetitorDeactivationHooks` dans la transaction (un échec du handler annule la désactivation).
- D7 : la gestion sportive modifie nom, prénom, téléphone, licence, date de naissance, sexe et rôle. Un compétiteur conserve licence, date de naissance et sexe obligatoires (état résultant). Aucune contrainte d'unicité de la licence n'est documentée : aucune n'est ajoutée.
- D8 : la désactivation et le changement de rôle révoquent toutes les sessions du compte.
- Audit : `USER_UPDATED` (anciennes/nouvelles valeurs des seuls champs modifiés, rien si aucun changement), `USER_ROLE_CHANGED`, `USER_DEACTIVATED`, `USER_REACTIVATED`.

### 2.1 Journaux de connexion

Enregistrer les connexions réussies et tentatives échouées, horodatage, IP, compte identifié si possible et user-agent.

Conserver 12 mois, puis supprimer automatiquement.

Chaque utilisateur consulte uniquement ses propres connexions. La gestion sportive a accès aux journaux nécessaires à la sécurité.

### 2.2 Connexion inhabituelle

Décision validée : la détection de connexion inhabituelle et l'alerte e-mail associée sont reportées à la Phase 8. En Phase 2, seul le journal de connexion (§2.1) est implémenté. Une nouvelle IP pourra servir de signal, sans être présentée comme une preuve d'accès frauduleux. Les règles précises de détection restent à définir (point ouvert).

## 3. Saisons et catégories FFTir

- Une saison possède un début et une fin.
- Les catégories sont configurées par saison.
- Les codes et plages de naissance doivent être paramétrables.
- Les bornes de naissance sont inclusives.
- Le calcul utilise date de naissance, sexe et saison.
- Pour un compétiteur, licence FFTir, date de naissance et sexe (`M` ou `F`) sont obligatoires ; pour un membre de la gestion sportive, ils sont facultatifs (décision validée).
- Les anciennes règles restent conservées.
- La saison d'une compétition est calculée automatiquement à partir de ses dates.
- Une compétition doit être intégralement comprise dans une seule saison.
- Une compétition qui traverse deux saisons est refusée.

Les règles FFTir ne doivent pas être codées en dur.

### 3.1 Mise en œuvre (Phase 3, lot A) — décisions validées

- Gestion (CRUD, règles, audit) réservée à `SPORTS_MANAGEMENT`.
- Deux saisons ne peuvent pas se chevaucher (bornes inclusives) ; noms de saison et de catégorie uniques.
- Les règles de catégorie d'une saison déjà commencée (début ≤ aujourd'hui, Europe/Paris) ou passée ne peuvent plus être créées, modifiées ni supprimées (`SEASON_RULES_LOCKED`) : pas de réécriture rétroactive. Les dates d'une saison commencée sont figées (`SEASON_DATES_LOCKED`) ; nom et `is_active` restent modifiables.
- Pour une saison et un sexe, les plages de naissance ne peuvent pas se chevaucher (NULL = borne ouverte) ; les trous sont autorisés et donnent « non calculée » (`no_matching_rule`). Le code est unique par saison et par sexe.
- Date de naissance ou sexe manquant : pas de catégorie, affichage « non calculée » (`missing_data`) ; aucune saison courante : `no_season`.
- Le profil utilise la saison contenant la date du jour ; `?season=` permet de consulter une autre saison (y compris passée ou inactive).
- Une saison inactive reste consultable mais n'accepte plus de nouvelles compétitions (`SEASON_INACTIVE`).
- Une période (compétition) à cheval sur deux saisons est refusée (`PERIOD_SPANS_SEASONS`) ; hors saison : `PERIOD_NOT_IN_SEASON`.
- Pas de suppression physique des saisons ni des catégories ; pas d'exception de catégorie par discipline en V1.
- Audit : `SEASON_CREATED/UPDATED`, `AGE_CATEGORY_CREATED/UPDATED`, `SEASON_CATEGORY_RULE_CREATED/UPDATED/DELETED`.

Décision validée (V1) : la catégorie est calculée et paramétrée côté gestion sportive, et affichée dans le profil du compétiteur. Il n'y a pas de filtre ni d'export par catégorie en V1.

## 4. Référentiels

### 4.1 Disciplines

La gestion sportive peut créer, modifier, activer et désactiver les disciplines. Une discipline inactive ne peut pas être ajoutée à une nouvelle compétition, mais reste visible dans l'historique.

### 4.2 Stands

La gestion sportive peut créer, modifier, activer et désactiver les stands. Un stand inactif reste référencé dans les compétitions historiques.

### 4.3 Mise en œuvre (Phase 3, lot B) — défauts proposés, à confirmer par le propriétaire

- Accès réservé à `SPORTS_MANAGEMENT` (API `/api/v1/disciplines` et `/api/v1/shooting-ranges`) ; aucun accès compétiteur à la gestion. L'exposition aux compétiteurs des disciplines et stands d'une compétition passera par les compétitions (Phase 4), y compris inactifs pour l'historique.
- Aucune suppression (pas de route DELETE) : seule la désactivation existe ; l'état actif ne change que par les opérations d'activation/désactivation, idempotentes.
- Unicité : nom de discipline unique (insensible à la casse) ; stand unique sur (nom, code postal, ville), insensible à la casse.
- La désactivation d'un élément est toujours autorisée ; l'interdiction d'une discipline ou d'un stand inactif ne vaut que pour une nouvelle compétition (garde-fou `assertActive()` des modèles, code d'erreur `DISCIPLINE_INACTIVE` / `SHOOTING_RANGE_INACTIVE`, à appliquer en Phase 4).
- Audit : `DISCIPLINE_*` et `SHOOTING_RANGE_*` (`CREATED`, `UPDATED` avec anciennes/nouvelles valeurs, `ACTIVATED`, `DEACTIVATED`) ; pas d'entrée si rien ne change.

## 5. Compétitions

### 5.1 Données

Une compétition comporte nom, stand, dates, description facultative, saison calculée et statut.

Elle peut durer plusieurs jours.

### 5.2 Statuts

- `DRAFT`
- `PUBLISHED`
- `REGISTRATIONS_OPEN`
- `REGISTRATIONS_CLOSED`
- `FINISHED`
- `CANCELLED`

La gestion sportive change les statuts manuellement. Aucun changement automatique selon les dates n'est prévu en V1.

- `DRAFT` : visible uniquement par la gestion sportive.
- `PUBLISHED` : visible par les compétiteurs.
- `REGISTRATIONS_OPEN` : inscriptions, changements et annulations ordinaires autorisés.
- `REGISTRATIONS_CLOSED` : opérations d'inscription ordinaires interdites.
- `FINISHED` : compétition terminée, résultats et présences immuables.
- `CANCELLED` : compétition annulée, séries et inscriptions confirmées annulées.

Transitions autorisées (décision validée), codées dans une machine à états ou un service centralisé :

| Depuis | Vers autorisé |
|---|---|
| `DRAFT` | `PUBLISHED`, `CANCELLED` |
| `PUBLISHED` | `REGISTRATIONS_OPEN`, `DRAFT` (tant qu'aucune inscription n'existe), `CANCELLED` |
| `REGISTRATIONS_OPEN` | `REGISTRATIONS_CLOSED`, `CANCELLED` |
| `REGISTRATIONS_CLOSED` | `REGISTRATIONS_OPEN` (réouverture), `FINISHED`, `CANCELLED` |
| `FINISHED` | aucune : statut définitif, sans retour en arrière |
| `CANCELLED` | aucune : statut définitif |

`CANCELLED` est possible depuis tout statut sauf `FINISHED`. Toute autre transition est refusée. Les conditions de passage à `FINISHED` restent celles définies dans ce document.

### 5.3 Annonce

La publication et l'envoi de l'annonce sont deux opérations distinctes. La gestion sportive choisit quand envoyer l'annonce.

L'annonce contient nom de compétition, lieu, dates et lien vers la compétition.

### 5.4 Annulation

L'annulation d'une compétition :
- Annule les séries.
- Annule les inscriptions confirmées.
- Libère les places.
- Envoie notification et e-mail aux compétiteurs concernés.
- Conserve l'historique et les résultats déjà saisis.
- Rend les résultats existants non modifiables.

### 5.5 Archivage et suppression

L'archivage masque la compétition des listes ordinaires, mais elle reste consultable par la gestion sportive.

Une compétition avec inscriptions ou données historiques ne peut pas être supprimée physiquement. Une compétition en brouillon sans association historique peut l'être.

### 5.6 Mise en œuvre Phase 4, lot A (socle)

Décisions validées :
- Modifications selon le statut : tout est modifiable en brouillon ; ensuite nom, description et stand restent modifiables ; dates et disciplines ne le sont qu'en brouillon ou publié sans inscription ; plus rien en `FINISHED` / `CANCELLED`. Codes d'erreur 422 : `COMPETITION_NOT_EDITABLE`, `COMPETITION_DATES_LOCKED`, `COMPETITION_DISCIPLINES_LOCKED`. L'existence d'inscriptions passe par `CompetitionRegistrationInspector` (renvoie `false` jusqu'à la Phase 6).
- Visibilité : la gestion voit tout ; les compétiteurs ne voient ni les brouillons ni les archivées (404 y compris en accès direct) ; les compétitions `CANCELLED` non archivées leur restent visibles avec leur statut.
- L'archivage (réservé à `FINISHED` / `CANCELLED`) et l'annulation sont livrés au lot B (§5.7).
- Les dates passées sont autorisées à la création par la gestion.
- La saison est calculée par `SeasonResolver` : refus 422 si la compétition est à cheval sur deux saisons, hors saison, ou si la saison est inactive.
- `assertActive()` est appliqué aux disciplines et stands lors d'une création ou d'un ajout ; une discipline ou un stand devenu inactif reste visible et associé.
- Audit : `COMPETITION_CREATED`, `COMPETITION_UPDATED` (anciennes et nouvelles valeurs).

Défauts proposés, à confirmer :
1. Une liste de disciplines vide est admise en brouillon.
2. Le retrait d'une discipline suit les règles d'édition ; ses liens avec séries et inscriptions seront contrôlés en Phases 5 et 6.
3. La saison inactive est contrôlée à la création et lorsque les dates changent de saison.
4. Pas de suppression (`DELETE`) de compétition au lot A (ajoutée au lot B, §5.7).
5. `PATCH` : `discipline_ids` est la liste complète.
6. Pas d'unicité du nom.
7. Archivées exclues par défaut côté gestion (`archived=exclude|include|only`).
8. Tri par `start_date` décroissante.

Limite connue : la sérialisation concurrente des saisons (ordre de verrouillage saison → stand → disciplines) est vérifiée par l'ordre des requêtes `FOR UPDATE`, car les tests sous `RefreshDatabase` ne permettent pas deux connexions réellement concurrentes. Les inscriptions, annulations et changements de série, eux, sont validés par des tests multi-processus sur MariaDB réelle (voir §7.6).

### 5.7 Mise en œuvre Phase 4, lot B (cycle de vie)

Un service unique, `CompetitionLifecycle`, applique la machine à états (`CompetitionStatus::allowedTargets()`) : chaque opération verrouille la compétition (`FOR UPDATE`), relit son état dans la transaction, puis écrit l'audit dans la même transaction. Seule la gestion sportive peut agir (403 pour un compétiteur). Aucun changement automatique selon les dates. Toute transition hors table, y compris vers le même statut, est refusée en 422.

Endpoints : `POST /api/v1/competitions/{id}/status` (corps `{status}`), `POST …/archive`, `POST …/unarchive`, `DELETE …/{id}`. Codes 422 : `COMPETITION_TRANSITION_NOT_ALLOWED`, `COMPETITION_PUBLISH_REQUIRES_DISCIPLINE`, `COMPETITION_DRAFT_HAS_REGISTRATIONS`, `COMPETITION_FINISH_CONDITIONS_UNMET`, `COMPETITION_ARCHIVE_NOT_ALLOWED`, `COMPETITION_ALREADY_ARCHIVED`, `COMPETITION_NOT_ARCHIVED`, `COMPETITION_DELETE_NOT_ALLOWED`.

Défauts retenus (proposés par l'agent, à confirmer par le propriétaire) :
1. **Publication** : exige au moins une discipline associée. La publication n'envoie aucune annonce (l'annonce par e-mail est une opération distincte, Phase 8).
2. **Retour en `DRAFT`** : refusé dès qu'une inscription existe (point d'extension `CompetitionRegistrationInspector`).
3. **`FINISHED`** : les conditions de §8.3 portent sur séries, présences et résultats, qui n'existent qu'aux Phases 5 à 7. Le contrat `CompetitionCompletionInspector` les contrôlera ; la condition sur les séries est branchée au lot B de la Phase 5 (§6.3), celles sur présences et résultats sont branchées au lot B de la Phase 7 (§8.2.1). Aucune condition fondée sur les dates.
4. **Annulation** : sans motif obligatoire. Elle ne supprime ni ne modifie aucune inscription ni aucun résultat. L'annulation des séries et des inscriptions confirmées (§5.4) est réalisée par `CompetitionCancellationHandler`, appelé dans la même transaction (séries : Phase 5 lot B, §6.3 ; inscriptions : Phase 6, lot B, §7.8) ; notifications et e-mails relèvent de la Phase 8. Une compétition annulée non archivée reste visible des compétiteurs.
5. **Archivage** (`archived_at`) : uniquement depuis `FINISHED` ou `CANCELLED`, réversible par la gestion ; une compétition archivée est masquée des compétiteurs (404) et des listes par défaut de la gestion.
6. **Suppression physique** : uniquement un brouillon sans inscription ni donnée historique (`CompetitionHistoryInspector` pour les séries à venir) ; ses liens avec les disciplines sont supprimés avec lui. La suppression est auditée (`COMPETITION_DELETED`).
7. Aucune réauthentification n'est exigée (hors liste de §2.0.1).
8. **Audit** : `COMPETITION_PUBLISHED`, `COMPETITION_CANCELLED`, `COMPETITION_STATUS_CHANGED` (ancien et nouveau `status`), `COMPETITION_ARCHIVED`, `COMPETITION_UNARCHIVED`, `COMPETITION_DELETED`. Rien n'est journalisé lorsqu'une opération est refusée.

La représentation API pour la gestion expose `allowed_transitions`, `can_archive`, `can_unarchive` et `can_delete` ; le serveur reste l'unique arbitre.

## 6. Séries

- Une série appartient à une discipline d'une compétition.
- Sa date doit être comprise dans les dates de compétition.
- L'heure de fin doit être strictement après l'heure de début.
- Une série ne peut être créée ou modifiée dans une compétition annulée.
- Une série complète n'accepte plus d'inscription.
- Deux séries de même discipline dans une compétition ne peuvent pas se chevaucher.
- Deux séries de disciplines différentes peuvent se chevaucher.
- Une capacité est strictement positive (`>= 1`) à la création et à la modification (décision validée).
- Une capacité peut être augmentée librement.
- Une capacité ne peut pas être diminuée sous le nombre d'inscriptions confirmées.
- La capacité ne déclenche pas de notification.
- Si une série possède des inscriptions confirmées, sa date et ses horaires ne peuvent pas être modifiés.
- Il faut alors annuler l'ancienne série et créer une nouvelle.
- Une série avec inscriptions historiques, même annulées, ne peut pas être supprimée.

### 6.1 Annulation de série

L'annulation :
- Annule les inscriptions confirmées.
- Libère les places.
- Informe les compétiteurs concernés par notification et e-mail.
- Conserve l'historique.
- Peut proposer des liens vers d'autres séries disponibles de la même discipline.
- Ne réinscrit jamais automatiquement les compétiteurs.

### 6.2 Mise en œuvre Phase 5, lot A (socle des séries)

Décisions validées :
- Création, consultation et modification réservées à la gestion sportive pour l'écriture ; lecture selon la visibilité de la compétition (404 pour un compétiteur sur brouillon ou archivée, y compris en accès direct).
- Écriture autorisée en `DRAFT`, `PUBLISHED`, `REGISTRATIONS_OPEN` et `REGISTRATIONS_CLOSED` ; refusée en `FINISHED` et `CANCELLED` (`SERIES_COMPETITION_CLOSED`).
- La discipline d'une série doit déjà être associée à la compétition (`SERIES_DISCIPLINE_NOT_IN_COMPETITION`). Désactiver une discipline n'affecte pas ses séries existantes. La discipline d'une série n'est pas modifiable.
- Retrait d'une discipline de compétition refusé si elle a des séries (`COMPETITION_DISCIPLINE_HAS_SERIES`).
- Pas de capacité maximale ni de durée minimale ; capacité >= 1. Séries consécutives (fin = début) autorisées ; séries annulées ignorées pour le chevauchement.
- Séries annulées visibles mais non modifiables (`SERIES_CANCELLED_NOT_EDITABLE`). Tri par date puis heure de début.
- Contrôles transactionnels : verrou `FOR UPDATE` de la compétition (puis de la série en modification), qui sérialise toutes les écritures de séries d'une compétition.
- Codes 422 : `SERIES_COMPETITION_CLOSED`, `SERIES_DISCIPLINE_NOT_IN_COMPETITION`, `SERIES_DATE_OUTSIDE_COMPETITION`, `SERIES_TIME_RANGE_INVALID`, `SERIES_OVERLAP`, `SERIES_CANCELLED_NOT_EDITABLE`, `SERIES_SCHEDULE_LOCKED`, `SERIES_CAPACITY_BELOW_REGISTRATIONS`, `COMPETITION_DISCIPLINE_HAS_SERIES`.
- Audit : `SERIES_CREATED`, `SERIES_UPDATED` (anciennes et nouvelles valeurs ; rien si aucun changement).
- Point d'extension `SeriesRegistrationInspector` (inscriptions confirmées / historiques), neutre jusqu'à la Phase 6.

Compléments retenus pour préserver l'intégrité, **à confirmer par le propriétaire** :
1. Le retrait d'une discipline est refusé dès qu'une série existe, y compris annulée (la clé étrangère et la conservation de l'historique l'imposent ; la règle initiale ne visait que les séries non annulées).
2. Un changement de dates de compétition est refusé si une série non annulée sortirait de la période (`COMPETITION_DATES_EXCLUDE_SERIES`).
3. Un brouillon ayant des séries n'est pas supprimable (les séries se suppriment au lot B, §6.3).
4. La liste des séries d'une compétition n'est pas paginée.

Hors lot A : annulation et suppression de séries (lot B, §6.3), inscriptions.

### 6.3 Mise en œuvre Phase 5, lot B (annulation et suppression)

Décisions validées :
- Annulation d'une série par la gestion sportive (`POST /api/v1/series/{id}/cancel`) : changement de statut (`is_cancelled`) audité (`SERIES_CANCELLED`), historique conservé, série ensuite non modifiable. Refus 422 : `SERIES_COMPETITION_CLOSED` (compétition `FINISHED`/`CANCELLED`), `SERIES_ALREADY_CANCELLED`.
- Annulation des inscriptions confirmées, libération des places, notifications et e-mails (§6.1) : **non réalisés au lot B**, branchés aux Phases 6 et 8 via le point d'extension `SeriesCancellationHandler` (neutre ; appelé dans la transaction, série déjà marquée annulée, sans jamais supprimer d'inscription ni de résultat).
- `CompetitionCancellationHandler` (implémenté par `CancelCompetitionSeries`) : l'annulation d'une compétition annule ses séries non annulées dans la même transaction (§5.4), une entrée d'audit `SERIES_CANCELLED` par série, sans toucher aux inscriptions ni résultats. Ordre de verrouillage : compétition, puis séries par identifiant ; l'échec d'un traitement annule toute l'opération.
- Suppression physique d'une série (`DELETE /api/v1/series/{id}`, audit `SERIES_DELETED`) : uniquement sans inscription historique, même annulée, contrôlée par `SeriesRegistrationInspector::hasHistory` ; sinon 422 `SERIES_HAS_REGISTRATION_HISTORY`. Refusée aussi si la compétition est `FINISHED`/`CANCELLED` (`SERIES_COMPETITION_CLOSED`). Une série annulée sans inscription peut être supprimée.
- `CompetitionHistoryInspector` : toute série, même annulée, est une donnée historique ; un brouillon ayant des séries n'est pas supprimable (`COMPETITION_DELETE_NOT_ALLOWED`) tant que ses séries ne sont pas supprimées.
- Aucune réauthentification ni motif obligatoire. L'API expose `can_cancel` et `can_delete` à la gestion.

**Point non tranché — §8.3 « toutes les séries sont terminées ou annulées »** : aucun état « terminée » n'est défini pour une série (seul `is_cancelled` existe) et aucune règle fondée sur les dates n'est validée. En conséquence `SeriesCompletionInspector` ne bloque jamais le passage à `FINISHED` à cause des séries. À préciser par le propriétaire (une série est-elle « terminée » lorsque sa date/heure de fin est passée ?).

Dépend des Phases 6 et 8 : annulation des inscriptions confirmées et libération des places, notifications et e-mails, liens vers d'autres séries (Phase 6/8) ; conditions de présence et de résultat de §8.3 (Phases 6 et 7).

## 7. Inscriptions

### 7.1 Conditions

Une inscription est autorisée si :
- Le compétiteur est actif.
- La compétition est `REGISTRATIONS_OPEN`.
- La série n'est pas annulée.
- La capacité n'est pas atteinte.
- Le compétiteur n'est pas déjà inscrit à la série.
- Aucun autre créneau confirmé du compétiteur ne chevauche la série demandée.

Un compétiteur peut s'inscrire à plusieurs séries d'une compétition si elles ne se chevauchent pas.

Deux séries exactement consécutives sont autorisées. Aucun délai minimum n'est imposé.

### 7.2 Acteurs

Le compétiteur et la gestion sportive peuvent inscrire, modifier ou annuler une inscription pendant l'ouverture.

La gestion sportive peut inscrire manuellement un compétiteur actif.

L'inscription d'une personne sans compte MyTir actif est interdite.

### 7.3 Annulation

L'annulation libère immédiatement la place et conserve la ligne avec statut `CANCELLED`.

Motifs :
- `USER_REQUEST`
- `MANAGEMENT_REQUEST`
- `SERIES_CANCELLED`
- `COMPETITION_CANCELLED`

Conserver auteur, date et motif. Le commentaire interne facultatif est réservé à la gestion sportive.

Lorsqu'un compétiteur annule, la gestion sportive reçoit une notification interne et un e-mail. L'information inclut compétiteur, compétition, discipline, série et date/heure d'annulation.

### 7.4 Modification / changement de série

Le changement est atomique :
- Valider la destination et sa capacité.
- Contrôler les chevauchements.
- Annuler l'inscription précédente.
- Créer une nouvelle inscription liée à l'ancienne.
- Envoyer une confirmation au compétiteur.

En cas d'échec d'une validation, aucune modification n'est appliquée.

La gestion sportive peut modifier une inscription d'un compétiteur. Celui-ci reçoit un e-mail avec les nouvelles informations.

### 7.5 Clôture

Après `REGISTRATIONS_CLOSED`, les opérations normales sont interdites pour tous.

Une correction exceptionnelle par la gestion sportive est possible avec confirmation explicite, justification obligatoire, audit et maintien des contrôles de capacité et d'intégrité.

### 7.6 Concurrence

Toute création, annulation ou modification est transactionnelle et protégée contre les accès concurrents.

Le contrôle de capacité et de chevauchement doit être fait au sein de la transaction avec verrous adaptés. Les opérations concurrentes d'un même compétiteur doivent être sérialisées pour éviter deux réservations incompatibles.

Vérification (Phase 11, lot C) : `tests/Concurrency` lance de vrais processus PHP simultanés sur MariaDB (hors `RefreshDatabase`, avec `migrate:fresh`). `RegistrationLoadTest` fait s'inscrire ~100 tentatives en même temps sur des séries de capacités 5, 3, 1 et 4, 3, 2 (doublons et séries qui se chevauchent compris) et vérifie : exactement K inscriptions `CONFIRMED` sur les séries saturées, jamais plus que la capacité, aucun doublon compétiteur/série, aucun chevauchement confirmé, seules les refus métier `REGISTRATION_SERIES_FULL`, `REGISTRATION_DUPLICATE` et `REGISTRATION_OVERLAP`, aucune erreur technique (deadlock ou délai de verrou). Aucun deadlock n'ayant été observé, aucune relance automatique n'est implémentée. Aucun quota n'étant défini dans les règles, aucun n'est contrôlé.

### 7.7 Mise en œuvre Phase 6, lot A (inscription) — décisions

- Endpoints : `POST /api/v1/series/{series}/registrations`, `GET /api/v1/me/registrations` (paginée, triée par date puis heure de série), `GET /api/v1/registrations` (gestion sportive, filtres compétition, discipline, série, nom, prénom, statut). Le compétiteur ne s'inscrit que lui-même (403 sinon) ; la gestion sportive désigne le compétiteur par `user_id`.
- Ordre de contrôle et codes 422 : `REGISTRATION_USER_NOT_COMPETITOR` (le compte désigné n'est pas un compétiteur), `REGISTRATION_COMPETITOR_INACTIVE`, `REGISTRATION_NOT_OPEN` (compétition hors `REGISTRATIONS_OPEN`), `REGISTRATION_SERIES_CANCELLED`, `REGISTRATION_DUPLICATE`, `REGISTRATION_SERIES_FULL`, `REGISTRATION_OVERLAP`. Le doublon est contrôlé avant la capacité.
- Chevauchement : toutes les inscriptions confirmées du compétiteur (toutes compétitions et disciplines) sont comparées sur la même date ; comparaison stricte (séries consécutives autorisées) ; les séries annulées sont ignorées.
- Concurrence : transaction ; verrous `FOR UPDATE` dans l'ordre compétition, série, compétiteur, acquis avant toute lecture non verrouillante (sous REPEATABLE READ le snapshot est pris à la première lecture simple). Le verrou de compétition sérialise donc les inscriptions d'une même compétition. La contrainte unique en base est une seconde barrière (`REGISTRATION_DUPLICATE`).
- Défauts validés : aucune limite du nombre de séries par compétiteur hors chevauchement ; pas de liste d'attente (hors V1) ; une réinscription après annulation crée une nouvelle ligne.
- Audit : `REGISTRATION_CREATED` (auteur, compétiteur, série, compétition). Les e-mails et notifications (Phase 8) se branchent sur `RegistrationCreatedHandler`, neutre au lot A.
- `previous_registration_id` n'est renseigné qu'avec le changement de série (lot C).

### 7.8 Mise en œuvre Phase 6, lot B (annulation et historique) — décisions

- Endpoint : `POST /api/v1/registrations/{registration}/cancel`. Le compétiteur n'annule que ses propres inscriptions (404 sur celle d'un tiers) ; la gestion sportive annule n'importe laquelle. Motif : `USER_REQUEST` si l'inscrit annule lui-même, `MANAGEMENT_REQUEST` si la gestion annule. Le commentaire interne (facultatif) n'est accepté que de la gestion (422 pour un compétiteur) et n'est jamais exposé au compétiteur.
- Codes 422 : `REGISTRATION_ALREADY_CANCELLED`, `REGISTRATION_NOT_OPEN` (compétition hors `REGISTRATIONS_OPEN`). Hors ouverture, l'annulation par la gestion passe par la correction exceptionnelle (lot C) ; un compétiteur peut annuler une série déjà commencée tant que la compétition est `REGISTRATIONS_OPEN`.
- Effets : ligne conservée en `CANCELLED` (auteur, date, motif, commentaire), place libérée immédiatement, réinscription possible (nouvelle ligne). Audit `REGISTRATION_CANCELLED` (le commentaire interne figure dans `new_values`, réservé à la gestion).
- Concurrence : transaction ; verrous dans l'ordre compétition, série, compétiteur, inscription ; contrôles après les verrous.
- Cascades dans la transaction de l'opération parente : `SeriesCancellationHandler` (motif `SERIES_CANCELLED`), `CompetitionCancellationHandler` (motif `COMPETITION_CANCELLED`) ; l'auteur est le gestionnaire, l'origine affichée au compétiteur est « Système ». Aucune réinscription automatique.
- Désactivation d'un compétiteur (décision Phase 2) : annulation des inscriptions confirmées « futures », c'est-à-dire dont la série n'est pas annulée, dont le début est strictement postérieur à l'instant courant et dont la compétition n'est ni `FINISHED` ni `CANCELLED` ; motif `MANAGEMENT_REQUEST`. Le verrou utilisateur déjà posé par la désactivation sérialise les nouvelles inscriptions ; les inscriptions sont verrouillées par identifiant.
- Historique : `GET /api/v1/me/registrations/history` (compétiteur, strictement le sien, sans commentaire interne ni identité du gestionnaire), `GET /api/v1/series/{series}/registrations/history` et `GET /api/v1/users/{user}/registrations/history` (gestion sportive, avec auteur et commentaire interne). Contenu : inscriptions annulées incluses, chronologie inscription / annulation avec origine et motif. Changements de série (lot C) et résultats (Phase 7) s'y ajouteront.
- Les notifications et e-mails (gestion lors d'une annulation par un compétiteur, compétiteurs touchés par les cascades) restent en Phase 8 via `RegistrationCancelledHandler`, neutre.

### 7.9 Mise en œuvre Phase 6, lot C (changement de série, clôture) — décisions

- Endpoint : `POST /api/v1/registrations/{registration}/change` avec `series_id`. Le compétiteur change uniquement sa propre inscription (404 sur celle d'un tiers) ; la gestion sportive change celle de n'importe quel compétiteur. La destination doit appartenir à la même compétition (`REGISTRATION_CHANGE_DIFFERENT_COMPETITION`) et différer de la série actuelle (`REGISTRATION_CHANGE_SAME_SERIES`).
- Atomicité : une transaction ; verrous dans l'ordre compétition, séries (source et destination par identifiant croissant), compétiteur, inscription ; contrôles après les verrous : inscription confirmée, compétiteur actif, ouverture (ou correction), destination non annulée, doublon, capacité, chevauchement. Le chevauchement ignore l'inscription remplacée, mais pas les autres inscriptions du compétiteur. Au moindre échec, rien n'est modifié.
- Effets : l'ancienne inscription est conservée en `CANCELLED` ; la nouvelle est créée avec `previous_registration_id`. Motif de l'ancienne : `USER_REQUEST` (compétiteur) ou `MANAGEMENT_REQUEST` (gestion), sans nouveau motif (§7.3 n'en prévoit pas pour le changement) ; l'enchaînement est identifiable par `previous_registration_id`. L'historique affiche un événement `SERIES_CHANGED`.
- Audit : `REGISTRATION_SERIES_CHANGED` (anciennes et nouvelles valeurs), sans doublon `REGISTRATION_CANCELLED`/`REGISTRATION_CREATED`.
- Clôture (§7.5) : après `REGISTRATIONS_CLOSED`, création, annulation et changement ordinaires sont refusés à tous (`REGISTRATION_NOT_OPEN`). La correction exceptionnelle est réservée à la gestion sportive, uniquement pour une compétition `REGISTRATIONS_CLOSED`, avec `exceptional_correction=true` (confirmation explicite) et `justification` (texte non vide, 1000 caractères maximum, sans minimum). Les mêmes contrôles de capacité, de doublon, de chevauchement, de série annulée et de compétiteur actif s'appliquent. Compétition ouverte : `REGISTRATION_CORRECTION_NOT_APPLICABLE` ; `FINISHED` ou `CANCELLED` : `REGISTRATION_CORRECTION_NOT_ALLOWED` ; `DRAFT`/`PUBLISHED` : `REGISTRATION_NOT_OPEN`. Un compétiteur ne peut jamais envoyer ces champs (422).
- Audit de la correction : entrée supplémentaire `REGISTRATION_CORRECTION` (opération `CREATE`, `CANCEL` ou `CHANGE_SERIES`, justification, compétition, série, compétiteur), en plus de l'entrée normale.
- Points non tranchés, non inventés : le comportement pour `FINISHED` est un refus par prudence (§5.2 ne le précise pas) ; l'intégrité vis-à-vis des présences et résultats (Phase 7) n'est pas contrôlée faute de données, point d'extension à prévoir.
- Phase 8 : confirmation et e-mail au compétiteur (`RegistrationSeriesChangedHandler`, neutre), e-mail à la gestion lors d'une annulation par un compétiteur (`RegistrationCancelledHandler`), e-mails de création (`RegistrationCreatedHandler`).

## 8. Présences et résultats

### 8.1 Présence

Valeurs :
- `NOT_RECORDED`
- `PRESENT`
- `ABSENT`

La gestion sportive peut modifier la présence jusqu'à la fin de la compétition.

Toute modification de présence est tracée avec ancienne valeur, nouvelle valeur, auteur et horodatage.

### 8.1.1 Mise en œuvre Phase 7, lot A (présences et émargement) — décisions validées

- La présence se saisit pour une inscription `CONFIRMED` d'une série non annulée, **uniquement lorsque la compétition est `REGISTRATIONS_CLOSED`** (pas pendant `REGISTRATIONS_OPEN`, sans contrainte horaire). Une compétition `FINISHED` ou `CANCELLED`, une série annulée ou une inscription annulée ne sont plus modifiables.
- Saisie par la gestion sportive uniquement, une inscription à la fois (pas de saisie en masse en V1) : `PATCH /api/v1/registrations/{registration}/attendance`. Retour vers `NOT_RECORDED` autorisé. Une valeur identique est un no-op sans audit.
- Transaction avec verrous (compétition, série, inscription) ; audit `ATTENDANCE_UPDATED` (ancienne et nouvelle valeur, auteur, horodatage).
- Codes 422 : `ATTENDANCE_COMPETITION_CANCELLED`, `ATTENDANCE_COMPETITION_FINISHED`, `ATTENDANCE_SERIES_CANCELLED`, `ATTENDANCE_REGISTRATION_CANCELLED`, `ATTENDANCE_NOT_OPEN`, `ATTENDANCE_RESULT_EXISTS`.
- Quitter `PRESENT` sera refusé (`ATTENDANCE_RESULT_EXISTS`) si un résultat existe : le contrôle passe par le contrat `RegistrationResultInspector` (implémentation neutre au lot A, remplacée au lot B avec la table `results`).
- Liste des participants : `GET /api/v1/series/{series}/participants` (inscriptions confirmées, triées par nom et prénom).
- Feuille d'émargement : `GET /api/v1/series/{series}/attendance-sheet` et page HTML imprimable de l'interface ; disponible uniquement pour une compétition `REGISTRATIONS_CLOSED` ou `FINISHED` et une série non annulée (`ATTENDANCE_SHEET_NOT_AVAILABLE` sinon). Colonnes : nom, prénom, licence, discipline, série (date et plage horaire), signature/présence ; inscriptions annulées exclues. Ni PDF ni export. *Écart assumé (Phase 11, lot B)* : une feuille ne concerne qu'une série ; la discipline et la date/plage horaire de la série figurent donc une seule fois dans l'en-tête de la feuille (avec le nom de la compétition) et non en colonnes répétées ; le tableau comporte les colonnes nom, prénom, licence et signature/présence, dans l'ordre alphabétique (nom, prénom). La feuille est imprimable en A4 (en-têtes répétés sur chaque page, lignes insécables, navigation et boutons masqués).
- Les changements de présence ne sont pas ajoutés à « Mon historique » (§13) en V1.

### 8.2 Résultats

- Score numérique `DECIMAL(8,2)`.
- Score >= 0.
- Pas de score maximal V1.
- Saisie possible uniquement si la présence est `PRESENT`.
- Un résultat courant par inscription.
- Le compétiteur voit uniquement ses propres résultats.
- Les résultats deviennent immédiatement visibles après saisie.
- La gestion sportive peut corriger un résultat avant la fin de la compétition.
- Une correction est tracée avec ancienne et nouvelle valeur, auteur et horodatage.
- Une compétition `FINISHED` rend les résultats immuables.
- Un résultat existant est conservé si la série ou compétition est ensuite annulée.

### 8.2.1 Mise en œuvre Phase 7, lot B (résultats et conditions de fin) — décisions validées

Les décisions du lot A sont en §8.1.1 (il n'existe pas de §8.4).

- Saisie et correction : `PUT /api/v1/registrations/{registration}/result` (corps `{score}`), gestion sportive uniquement, une inscription à la fois. Aligné sur la présence (§8.1.1) : inscription `CONFIRMED`, série non annulée, présence `PRESENT`, **compétition `REGISTRATIONS_CLOSED` uniquement** (pas de score pendant `REGISTRATIONS_OPEN`). Corrections illimitées tant que la compétition n'est pas `FINISHED`. Aucune suppression de résultat (pas de route DELETE).
- Score : nombre à deux décimales au plus, `>= 0`, sans maximum métier ; la seule borne est celle de la colonne `DECIMAL(8,2)` (999999.99). Contrainte `CHECK (score >= 0)` en base (MariaDB 12.3) en plus de la validation.
- Transaction avec verrous dans l'ordre fixe compétition, série, inscription. Une valeur identique est un no-op sans audit. Audit `RESULT_RECORDED` (saisie) et `RESULT_CORRECTED` (ancienne et nouvelle valeur, auteur, horodatage).
- Codes 422 : `RESULT_COMPETITION_CANCELLED`, `RESULT_COMPETITION_FINISHED`, `RESULT_SERIES_CANCELLED`, `RESULT_REGISTRATION_CANCELLED`, `RESULT_NOT_OPEN`, `RESULT_ATTENDANCE_NOT_PRESENT`. Un score invalide échoue en 422 de validation sans `code`.
- `RegistrationResultInspector` est implémenté sur la table `results` : quitter `PRESENT` est refusé (`ATTENDANCE_RESULT_EXISTS`) tant qu'un résultat existe.
- Consultation : le résultat (`result.score`, `updated_at`) est ajouté aux inscriptions du compétiteur (« Mes inscriptions » et son historique, propriétaire uniquement) et à la gestion sportive (liste des inscriptions, participants d'une série). Visible dès la saisie. Conservé, et toujours affiché, si l'inscription, la série ou la compétition est ensuite annulée.
- Fin de compétition (§8.3) : `CompetitionCompletionRules` (contrat `CompetitionCompletionInspector::unmetCondition`), évalué sous le verrou de la compétition. Codes 422 : `COMPETITION_FINISH_ATTENDANCE_INCOMPLETE` (une inscription `CONFIRMED` de la compétition est `NOT_RECORDED`), `COMPETITION_FINISH_RESULT_MISSING` (un `PRESENT` sans résultat). Les inscriptions annulées et les absents sont ignorés. `COMPETITION_FINISH_CONDITIONS_UNMET` est conservé pour les points d'extension génériques.
- Immuabilité : après `FINISHED`, présences et résultats sont refusés (`ATTENDANCE_COMPETITION_FINISHED`, `RESULT_COMPETITION_FINISHED`).
- **Point toujours ouvert** : la condition « toutes les séries sont terminées ou annulées » reste neutre (§6.3). La visibilité des résultats dans les notifications et e-mails dépend de la Phase 8.

### 8.3 Conditions de fin

Une compétition peut devenir `FINISHED` uniquement si :
- Toutes les séries sont terminées ou annulées.
- Toutes les inscriptions confirmées ont une présence `PRESENT` ou `ABSENT`.
- Chaque présence `PRESENT` possède un résultat.

Les absents ne nécessitent pas de résultat.

## 9. Actualités

La gestion sportive crée, modifie, publie, dépublie, archive, republie et supprime (brouillons jamais publiés) les actualités.

Champs : titre (200 caractères), contenu (texte brut, sauts de ligne conservés), date de publication, statut (`DRAFT`, `PUBLISHED`, `ARCHIVED`).

Publication immédiate en V1. La première publication déclenche une notification interne et un e-mail (un e-mail par destinataire) à tous les comptes actifs, compétiteurs et gestionnaires. Les comptes invités ou désactivés ne reçoivent rien, et il n'y a pas de rattrapage pour un compte activé plus tard.

Une correction d'une actualité déjà publiée, une dépublication, un archivage ou une republication ne déclenchent jamais de nouvelle annonce.

Décisions validées (Phase 8, lot B) :
- Transitions : publier `DRAFT` → `PUBLISHED` ; dépublier `PUBLISHED` → `DRAFT` ; archiver `PUBLISHED` → `ARCHIVED` ; republier `ARCHIVED` → `PUBLISHED`. Toute autre transition est refusée (422 `NEWS_TRANSITION_NOT_ALLOWED`). Publier de nouveau un brouillon déjà publié une fois n'envoie pas d'annonce.
- Suppression physique réservée à un brouillon jamais publié (422 `NEWS_DELETE_NOT_ALLOWED` sinon) ; une actualité déjà publiée est archivée, jamais supprimée.
- La date de publication (`published_at`) est celle de la première publication et n'est pas modifiée par une republication.
- Visibilité : un compétiteur ne voit que les actualités `PUBLISHED` (404 pour les autres). La gestion sportive voit toutes les actualités.
- Un e-mail d'annonce échoué peut être relancé tant que l'actualité n'est pas en brouillon ; il ne contient que le titre et un lien.
- Une correction (titre ou contenu) est possible quel que soit le statut et est auditée (`NEWS_UPDATED`).
- Audit : `NEWS_CREATED`, `NEWS_UPDATED`, `NEWS_PUBLISHED`, `NEWS_UNPUBLISHED`, `NEWS_ARCHIVED`, `NEWS_REPUBLISHED`, `NEWS_DELETED`.

## 10. Notifications et rappels

Les notifications internes restent non lues jusqu'à consultation.

Rappels envoyés aux compétiteurs inscrits :
- 7 jours avant.
- 48 heures avant.
- La veille au soir.

Éviter les doublons en cas de réexécution des jobs.

Décisions validées (Phase 8, lot D) — rappels automatiques :
- Calcul à partir du début de chaque série (date + heure de début) en `Europe/Paris` : J-7 = 7 jours calendaires avant à la même heure locale ; H-48 = 48 heures écoulées avant ; veille au soir = 18:00 (heure locale) la veille. Les changements d'heure sont gérés (heure locale conservée pour J-7 et la veille ; 48 heures réelles pour H-48).
- Destinataires : compétiteurs avec une inscription `CONFIRMED` à une série non annulée, d'une compétition `PUBLISHED`, `REGISTRATIONS_OPEN` ou `REGISTRATIONS_CLOSED`, et dont le compte est actif. Aucun rappel pour une inscription, une série ou une compétition annulée, terminée ou en brouillon, ni une fois la série commencée. Les inscriptions créées par la gestion sportive sont incluses.
- Un message par destinataire, série et type : notification interne + e-mail (lien « Mes inscriptions »). Pas de préférences ni de désinscription en V1 ; pas d'audit par rappel (traçabilité par `reminder_deliveries` et `email_logs`).
- Idempotence : contrainte unique `(destinataire, série, type)` ; un rejeu ou un rattrapage ne crée jamais de doublon, y compris après annulation puis réinscription à la même série.
- Pas de rappel rétroactif : un rappel dont l'échéance précède la création de l'inscription n'est jamais envoyé (une inscription créée à J-5 reçoit H-48 et la veille, pas J-7).
- Rattrapage : après une panne du scheduler, un rappel échu est envoyé tant que l'échéance date de moins de 6 heures (`REMINDERS_CATCH_UP_HOURS`) ; au-delà il est abandonné.
- Une modification de série ne peut intervenir avec des inscriptions confirmées (§6.2) ; un changement de série annule l'ancienne inscription (plus de rappel) et la nouvelle suit son propre calendrier. Un rappel déjà envoyé n'est jamais renvoyé.
- Un e-mail de rappel échoué ne peut être relancé que si l'inscription est toujours `CONFIRMED` (série et compétition non annulées, compte actif).
- L'alerte de connexion inhabituelle reste hors Phase 8.

Les e-mails utilisent une adresse générique MyTir pour From et Reply-To. Les modèles sont prédéfinis et non personnalisables.

L'historique des e-mails présente destinataire, sujet, date/heure, type, statut, motif d'échec et tentatives. La gestion sportive peut relancer un e-mail échoué.

Décisions validées (Phase 8, lot A) :
- Chaque tentative d'envoi est tracée ; 3 tentatives automatiques (reprises à 1 min puis 5 min). Un échec d'e-mail n'annule jamais l'opération métier.
- Seul un e-mail `FAILED` peut être relancé ; la relance ajoute une tentative au même enregistrement, est auditée, et pour les e-mails à jeton régénère un nouveau jeton (l'ancien est invalidé). Aucun secret n'est stocké dans le journal.
- Une notification n'est visible que par son destinataire (y compris pour la gestion sportive) ; elle devient lue uniquement à sa consultation explicite.
- Pas de préférences de notification ni de désinscription en V1 ; pas de purge automatique des notifications. L'alerte de connexion inhabituelle reste hors lot A (règles non définies).

Décisions validées (Phase 8, lot C) — événements métier notifiés (notification interne + un e-mail par destinataire et par événement, comptes actifs uniquement) :

| Événement | Destinataires | Lien |
|---|---|---|
| Inscription créée par la gestion sportive pour un compétiteur | Le compétiteur (jamais en cas d'auto-inscription) | Mes inscriptions |
| Annulation par le compétiteur | Tous les comptes `SPORTS_MANAGEMENT` actifs, auteur exclu | Inscriptions |
| Annulation d'une inscription par la gestion sportive | Le compétiteur | Mes inscriptions |
| Changement de série (par le compétiteur ou la gestion sportive) | Le compétiteur (confirmation) | Mes inscriptions |
| Annulation d'une série | Chaque compétiteur dont l'inscription confirmée est annulée | Compétition |
| Annulation d'une compétition | Chaque compétiteur concerné, un seul message regroupant ses inscriptions | Compétition |
| Désactivation d'un compétiteur | Comptes `SPORTS_MANAGEMENT` actifs, auteur exclu : nombre d'inscriptions futures annulées | Compte |

- Aucune notification pour une auto-inscription ni pour l'annulation de ses propres inscriptions par le compétiteur ; aucune pour les résultats ni pour les changements de statut d'une compétition.
- Les notifications sont créées dans la transaction métier, l'e-mail est envoyé après validation ; tout échec de notification ou d'e-mail est isolé (point de sauvegarde) et n'annule jamais l'opération. Une relance d'e-mail métier reconstruit le message depuis les références du journal et est refusée si le compte est devenu inactif.
- Reste à trancher : l'annonce de la publication d'une compétition (§5.3), non implémentée.

## 11. Tableaux de bord

Gestion sportive :
- Compétitions à venir et statuts.
- Nombre d'inscriptions.
- Taux de remplissage et séries complètes.
- Inscriptions et annulations récentes.
- Notifications non lues.
- Actions nécessitant une intervention.

Compétiteur :
- Ses prochaines inscriptions.
- Compétitions ouvertes.
- Ses derniers résultats.
- Notifications non lues.
- Accès rapide à ses compétitions et inscriptions.

Décisions du lot B de la Phase 10 (tableau de bord compétiteur) :
- Le contenu du tableau de bord compétiteur n'étant pas détaillé ci-dessus, le périmètre validé est : prochaines compétitions où le compte est inscrit, inscriptions en cours, derniers résultats, catégorie de la saison courante et rappels à venir. « Compétitions ouvertes » et « notifications non lues » ne sont pas des blocs : la page propose des liens rapides vers les compétitions, les inscriptions, les notifications et l'historique.
- `GET /api/v1/me/dashboard` : tout compte actif authentifié (la gestion sportive y voit ses propres données), strictement limité au compte connecté ; aucune donnée d'un autre compte, aucun identifiant interne, aucune identité de gestionnaire ; dates en Europe/Paris.
- « À venir » : inscription `CONFIRMED`, série non annulée et non commencée (début en Europe/Paris postérieur à l'instant courant), compétition `PUBLISHED`, `REGISTRATIONS_OPEN` ou `REGISTRATIONS_CLOSED` (mêmes statuts que les rappels, §10).
- Prochaines compétitions : compétitions distinctes, triées par première série à venir, 5 au plus (nombre de séries du compte et première série). Inscriptions en cours : 10 au plus par date/heure croissante, avec le total. Derniers résultats : 5 au plus, de la série la plus récente à la plus ancienne, conservés même si l'inscription, la série ou la compétition est annulée (§8.2).
- Catégorie : calcul existant (§3), états calculée / non calculée (données manquantes, aucune règle, aucune saison courante).
- Rappels à venir : 5 au plus, échéances futures (calcul de §10) des inscriptions éligibles, hors rappels déjà envoyés (`reminder_deliveries`) et hors rappels rétroactifs.
- Pas de graphiques en V1. Accueil : un compétiteur est redirigé de `/` vers `/tableau-de-bord` ; l'accueil de la gestion sportive est inchangé (son tableau de bord reste `/statistiques`).

## 12. Listes et exports

La gestion sportive peut filtrer les inscriptions par compétition, discipline, série, nom et prénom.

Exports CSV et XLSX :
- Compétition complète.
- Discipline.
- Série.

Colonnes : nom, prénom, licence FFTir, compétition, discipline, série.

Les inscriptions annulées sont exclues par défaut, avec possibilité de les inclure.

Feuille d'émargement par série : nom, prénom, licence, discipline, série, date/heure et colonne de signature/présence. Exclure les inscriptions annulées.

Décisions du lot A (Phase 11) :
- `GET /api/v1/registrations/export?format=csv|xlsx`, réservé à `SPORTS_MANAGEMENT` (401 anonyme, 403 compétiteur), limité à 10 requêtes par minute et par utilisateur.
- Filtres identiques à ceux de la liste de gestion (compétition, discipline, série, nom, prénom), appliqués par le même code (`RegistrationFilters`). Sans filtre : toutes les inscriptions. Pas d'export par catégorie, ni de résultats ou de statistiques (hors V1).
- Inscriptions annulées exclues par défaut ; `include_cancelled=true` les inclut et ajoute la colonne `Statut` (`Confirmée` ou `Annulée`). Les inscriptions des comptes désactivés figurent comme dans la liste de gestion.
- Colonnes identiques en CSV et XLSX : Nom, Prénom, Licence FFTir (vide si absente), Compétition, Discipline, Série (`jj/mm/aaaa HH:MM-HH:MM`). Tri par date et heure de série, nom, prénom. Une sélection vide produit un fichier d'en-tête seul.
- CSV : UTF-8 avec BOM, séparateur `;`, fins de ligne CRLF (Excel FR). XLSX : toutes les cellules sont du texte.
- Injection de formules : toute valeur débutant par `=`, `+`, `-`, `@`, tabulation ou retour chariot est préfixée d'une apostrophe, en CSV et en XLSX.
- Génération en flux, lecture de la base par lots de 500, aucun fichier d'export conservé (le XLSX utilise un dossier temporaire système le temps de la génération, supprimé à la fermeture). En-têtes : `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`, nom de fichier neutre `inscriptions-AAAAMMJJ.csv|xlsx`.
- Chaque export est journalisé (`REGISTRATIONS_EXPORTED`, acteur = gestionnaire, sans sujet : absent de « Mon historique ») avec format, filtres appliqués, `include_cancelled` et nombre de lignes. Le journal d'audit affiche le code d'action tel quel.
- Interface : boutons « Exporter en CSV / XLSX » et case « Inclure les inscriptions annulées » sur la liste des inscriptions, reprenant les filtres affichés.
- La feuille d'émargement imprimable reste à livrer dans un lot ultérieur de la Phase 11.

## 13. Mon historique

Le compétiteur voit une rubrique personnelle distincte du journal d'audit complet.

Événements :
- Inscriptions et confirmations.
- Changements de série.
- Annulations.
- Modifications faites par la gestion sportive sur ses inscriptions.
- Résultats et corrections.

Afficher date et heure, ainsi que l'origine de l'action (compétiteur, gestion sportive ou système). Ne pas exposer inutilement l'identité d'un gestionnaire ni des informations concernant d'autres compétiteurs.

Décisions du lot B (Phase 9) :
- Tout compte actif consulte `GET /api/v1/me/history` ; seules les entrées dont il est le sujet (`audit_logs.subject_user_id`) et d'une action retenue sont renvoyées : inscription confirmée (il n'existe pas d'état d'attente, la confirmation est la création), changement de série, annulation, résultat saisi, résultat corrigé.
- Sont exclus : changements de présence (décision Phase 7), corrections exceptionnelles après clôture (l'action de base est déjà affichée ; la justification reste interne), comptes, profil et tout autre événement.
- Origine affichée : « Vous » (action du compétiteur), « Gestion sportive » (sans nom ni identité du gestionnaire) ou « Système » (annulations automatiques : série ou compétition annulée, désactivation du compte).
- Affichage : type lisible, compétition, discipline, date et horaires de la série, motif d'une annulation, score pour un résultat (nouveau score seul) ; date et heure en Europe/Paris ; tri décroissant, pagination, filtre par période (dates inclusives). Aucune ancienne/nouvelle valeur brute ni identifiant interne ; série ou compétition introuvable : champs vides.
- Les entrées antérieures sont rattachées par migration quand le compétiteur est identifiable, sinon elles restent hors de l'historique personnel.

Export PDF de l'intégralité de l'historique, comprenant nom, prénom, licence FFTir, période couverte, date/heure de génération et chronologie.

Décisions du lot C (Phase 9) :
- `GET /api/v1/me/history/export` : tout compte actif, uniquement ses propres données, historique intégral sans filtre ni troncature ; limité à 10 exports par minute et par utilisateur.
- Contenu : mêmes événements, libellés et origines que la vue (liste blanche du lot B), aucune identité de gestionnaire, aucun identifiant interne ni valeur brute ; chronologie en ordre ascendant (du plus ancien au plus récent) ; période couverte = dates extrêmes des événements (« Aucun événement » si vide) ; licence absente : « Non renseignée » ; dates et heures en Europe/Paris.
- Le PDF n'est jamais stocké ; nom de fichier neutre `mon-historique-mytir-AAAAMMJJ.pdf`, `Cache-Control: no-store`. L'export n'est pas journalisé (simple lecture de ses propres données).

## 14. Statistiques

Gestion sportive uniquement :
- Compétiteurs actifs et désactivés.
- Compétitions organisées.
- Participations effectives.
- Inscriptions et annulations.
- Taux moyen de remplissage.
- Activité par saison sportive.

Pas d'export statistique en V1.

Décisions du lot A (Phase 10) :
- `GET /api/v1/stats` : gestion sportive uniquement (403 compétiteur, 401 anonyme). Totaux uniquement, aucune donnée nominative ; agrégats calculés à la volée en SQL (aucune table d'agrégats, aucun cache, aucun export). Pas de graphiques en V1 : cartes de chiffres et tableau.
- Filtre `?season=` (UUID de saison ; inconnu : 422), saison courante par défaut (celle qui contient la date du jour, Europe/Paris). Sans saison courante ni filtre : `season = null`, indicateurs saisonniers à 0 (taux de remplissage non calculable), compétiteurs et activité par saison toujours renseignés. Une saison inactive reste consultable.
- Compétiteurs actifs / désactivés : instantané actuel des comptes de rôle compétiteur, indépendant de la saison (pas d'historique d'activation) ; comptes invités non activés et gestionnaires exclus.
- Compétitions organisées : compétitions de la saison hors brouillon et hors annulées ; le nombre de compétitions annulées est affiché à titre informatif.
- Participations effectives : inscriptions confirmées dont la présence est `PRESENT`, sur les séries de la saison ; le nombre de compétiteurs distincts ayant participé (comptés une seule fois) est affiché en plus.
- Inscriptions et annulations : comptées par statut final (confirmées, annulées, total), sans ventilation par motif ; les annulations dues à une série ou une compétition annulée sont incluses. Une inscription remplacée lors d'un changement de série (annulée et dotée d'une inscription successeur) n'est comptée ni comme annulation ni dans le total.
- Taux moyen de remplissage : moyenne simple, en pourcentage (une décimale), des ratios inscriptions confirmées / capacité, sur les séries non annulées des compétitions organisées de la saison (capacité nulle exclue) ; sans série éligible : non calculable (« — »), jamais de division par zéro.
- Activité par saison : toutes les saisons (de la plus récente à la plus ancienne) avec compétitions organisées, inscriptions (mêmes définitions que ci-dessus) et participations effectives ; indépendante du filtre de saison.

## 15. Paramètres et contact

La gestion sportive modifie :
- Nom du club.
- Adresse.
- Code postal.
- Ville.
- E-mail de contact.
- Téléphone.

La page de contact est accessible à tous et affiche l'e-mail du club avec lien `mailto:`.

Décisions du lot C (Phase 3) :
- Consultation et modification réservées à la gestion sportive (`GET`/`PATCH /api/v1/club-settings`) ; les compétiteurs n'y ont pas accès. Aucune exposition publique n'est faite en Phase 3 : l'endpoint public servant la page de contact (nom, e-mail) reste à définir dans la phase concernée.
- Une seule ligne de paramètres, toujours présente (nom initial « Club de tir »). Seul le nom du club est obligatoire ; adresse, code postal, ville, e-mail de contact et téléphone sont facultatifs (e-mail validé s'il est renseigné, téléphone sans format imposé).
- Chaque modification est auditée (`CLUB_SETTINGS_UPDATED`) avec les anciennes et nouvelles valeurs des seuls champs modifiés ; aucune entrée si rien ne change.

L'adresse de contact du club n'est pas utilisée comme expéditeur des e-mails MyTir.

## 16. Journal d'audit

Conservation sans limite de durée. Non modifiable et non supprimable depuis l'application.

Tracer au minimum :
- Comptes : invitation, activation, désactivation, réactivation, changement de rôle, données sportives et e-mail.
- Compétitions : création, modifications, changements de statut, archivage, annulation.
- Séries : création, capacité, annulation, suppression autorisée.
- Inscriptions : création, annulation, changement de série, inscription manuelle, correction après clôture.
- Présences : ancienne/nouvelle valeur.
- Résultats : saisie et correction, ancienne/nouvelle valeur.
- Actualités : création, publication, modification, archivage, remise en publication.
- Paramètres du club : anciennes/nouvelles valeurs.
- Récupération assistée de compte (hors V1 à ce jour : rien n'est implémenté, donc rien à tracer).
- Réinitialisation de mot de passe par lien : seule la fin de l'opération (`PASSWORD_RESET_COMPLETED`, acteur = l'intéressé) est journalisée ; les demandes ne le sont pas.

Chaque entrée comporte acteur (ou système), action, cible, date/heure, description et anciennes/nouvelles valeurs lorsque pertinentes.

Ne jamais enregistrer mot de passe, token ou secret : toute clé de valeur évoquant un mot de passe, un jeton ou un secret est remplacée par `[REDACTED]` avant l'enregistrement.

Consultation par la gestion sportive : filtres par acteur (ou « système »), action, type et identifiant de cible, période (dates inclusives, heure Europe/Paris) ; date et heure affichées en Europe/Paris ; les adresses e-mail figurant dans les anciennes/nouvelles valeurs restent visibles de la gestion sportive. Le journal ne peut être ni modifié ni supprimé depuis l'application (aucune route d'écriture ; le modèle refuse update/delete, y compris en masse).

La gestion sportive voit le journal complet. Un compétiteur voit uniquement la vue personnelle des événements le concernant, y compris les actions effectuées par la gestion sportive sur ses inscriptions.

## 17. Conservation des données

- Pas de suppression physique d'inscription.
- Pas de suppression de données sportives historiques.
- Comptes désactivés conservés.
- Anonymisation éventuelle ultérieure, hors V1.
- Audit sans limite de durée.
- Journaux de connexion 12 mois.
- Les entités référentielles utilisées historiquement sont désactivées, pas supprimées.

## 18. Éléments explicitement hors V1

- Application mobile native.
- Multi-clubs.
- Mode sombre.
- Traductions autres que français.
- Anonymisation automatique.
- Classements, palmarès et statistiques avancées.
- Comparaison de résultats entre compétiteurs.
- Export des résultats.
- Documents de compétition.
- Convocations individuelles.
- FAQ.
- Recherche globale.
- Page de maintenance personnalisée.
- 2FA.
- Publication programmée des actualités.
- Ouverture/fermeture automatique des inscriptions.
- Personnalisation des e-mails.
- Sauvegardes automatiques gérées par l'application.
