# Roadmap de développement — MyTir

## Principes de pilotage

- Développer une phase à la fois.
- Chaque phase doit produire un livrable exécutable et vérifiable.
- Toute règle métier doit être couverte par des tests.
- Ne pas commencer une phase dépendante tant que les fondations nécessaires ne sont pas validées.
- Les changements de périmètre sont documentés et approuvés.
- La roadmap est une séquence de livraison, pas une autorisation à ignorer les décisions non tranchées.

## Phase 0 — Décisions et préparation — TERMINÉE

### Travaux
- [x] Valider le modèle relationnel détaillé (décisions consignées dans `MODELE_DE_DONNEES.md` §9 ; les migrations seront rédigées aux phases concernées).
- [x] Confirmer les valeurs des enums et nullabilités.
- [x] Choisir versions exactes PHP, Laravel, Node et MariaDB (`ARCHITECTURE.md` §6.0).
- [x] Définir conventions de nommage et formatage (`ARCHITECTURE.md` §6.0.2).
- [x] Définir stratégie de fuseau horaire (`ARCHITECTURE.md` §6.0.1).
- [x] Définir les secrets et environnements (`ARCHITECTURE.md` §6.0.3).
- [x] Préparer le dépôt GitHub (branches `main` et `develop` présentes).

### Critères d'acceptation
- Les documents fonctionnels et techniques sont versionnés.
- Les décisions bloquantes pour les migrations sont résolues ; les points restés ouverts (non bloquants) sont listés en `MODELE_DE_DONNEES.md` §9.2.
- Les versions sont compatibles et documentées ; leur verrouillage technique (lockfiles, `.nvmrc`, tag d'image) est réalisé en Phase 1.

## Phase 1 — Initialisation — TERMINÉE

### Travaux
- [x] Monorepo.
- [x] Docker Compose avec backend, frontend et MariaDB.
- [x] Initialisation Laravel.
- [x] Initialisation React/TypeScript/Vite.
- [x] Configuration lint, format, tests et build.
- [x] GitHub Actions.
- [x] README d'installation.

### Critères d'acceptation
- Démarrage local documenté.
- API Laravel accessible.
- Frontend accessible.
- Connexion MariaDB fonctionnelle.
- CI verte sur une Pull Request.

## Phase 2 — Authentification et comptes — TERMINÉE

Découpage en quatre lots, une Pull Request par lot : **A** socle et authentification ; **B** invitations, activation et mot de passe (réinitialisation) ; **C** profil, validation d'e-mail et sessions ; **D** gestion des comptes (désactivation, réactivation, dernier gestionnaire). La phase n'est terminée qu'à l'issue des quatre lots.

Décisions validées : l'annulation des inscriptions futures d'un compétiteur désactivé est reportée en Phase 6 (la table `registrations` n'existe pas encore) ; la Phase 2 ne pose qu'un point d'extension appelé à la désactivation (lot D). La récupération assistée de compte est hors Phase 2 (phase de rattachement à décider).

### Travaux
- [x] Migration users (lot A ; ainsi que `user_invitations`, `sessions`, `audit_logs`, `login_logs`).
- [x] Authentification Sanctum (lot A : cookies de session SPA, `/auth/login`, `/auth/logout`, `/me`).
- [x] Rôles et Policies (lot A : enums, `UserPolicy`, middleware de rôle).
- [x] Création du premier compte de gestion sportive par commande Artisan (lot A).
- [x] Invitations et activation (lot B).
- [x] Réinitialisation de mot de passe (lot B).
- [x] Profil personnel (lot C).
- [x] Validation de changement d'e-mail (lot C).
- [x] Gestion des comptes par gestion sportive (lot D).
- [x] Désactivation et réactivation (lot D).
- [x] Règle du dernier gestionnaire actif (lot D).
- [x] Sessions et révocation (lot C ; inclut réauthentification pour opérations sensibles et historique de ses propres connexions).
- [x] Inactivité et limitations de connexion (lot A).
- [x] Journaux de connexion (lot A ; seul le journal est implémenté en Phase 2 ; la détection de connexion inhabituelle est en Phase 8).

### Critères d'acceptation
- Un utilisateur non authentifié ne peut pas accéder aux fonctions privées (lot A).
- Les autorisations sont contrôlées côté serveur.
- Un compte désactivé ne peut plus se connecter.
- Un compétiteur désactivé ne peut plus se connecter (lots A et D). *Reporté en Phase 6 : la perte de ses inscriptions futures confirmées selon les règles (dépend de la table `registrations` ; la Phase 2 fournit seulement le point d'extension appelé à la désactivation).*
- Il reste toujours au moins un gestionnaire actif.
- Un utilisateur ne voit que ses propres sessions et connexions.

## Phase 3 — Référentiels sportifs

### Travaux
- [x] Lot A : saisons, catégories et règles par saison, calcul automatique de saison, calcul de catégorie.
- [x] Lot B : disciplines et stands de tir (CRUD, activation/désactivation, audit, garde-fou `assertActive()` pour la Phase 4).
- [x] Lot C : paramètres du club (ligne unique garantie par `CHECK (id = 1)`, consultation/modification par la gestion sportive, audit des anciennes/nouvelles valeurs, service `ClubSettings` réutilisable en Phase 8).

### Critères d'acceptation
- Une compétition ne peut pas traverser deux saisons. *Socle livré (lot A : `SeasonResolver` refuse les périodes à cheval ou hors saison) ; l'application à une compétition réelle dépend de la table `competitions` et est reportée en Phase 4 (« Contrôle saison/date »).*
- Les règles historiques restent consultables (lot A).
- Une discipline ou un stand désactivé reste référencé dans l'historique. *Désactivation sans suppression et garde-fou `assertActive()` livrés (lot B) ; le maintien effectif des références dépend des tables `competitions` / `series` (Phase 4).*

## Phase 4 — Compétitions

### Travaux
- [x] Lot A : CRUD autorisé des compétitions, association aux disciplines, contrôle saison/date, audit de création/modification.
- [x] Lot B : statuts et transitions (service `CompetitionLifecycle`), publication, archivage/désarchivage, annulation, suppression d'un brouillon, audit, actions frontend.

### Critères d'acceptation
- [x] Une compétition en brouillon n'est pas visible aux compétiteurs (lots A et B ; 404 y compris après retour en `DRAFT`).
- [x] Les transitions de statut respectent la machine à états (matrice complète testée).
- [x] L'annulation préserve les inscriptions et résultats historiques : aucune suppression, points d'extension prévus. *Reporté : l'annulation effective des séries et des inscriptions confirmées (Phases 5 et 6, `CompetitionCancellationHandler`) ; les conditions de passage à `FINISHED` de §8.3 (Phases 5 à 7, `CompetitionCompletionInspector`) ; le contrôle de séries/inscriptions pour le retour en brouillon et la suppression (`CompetitionRegistrationInspector`, `CompetitionHistoryInspector`).*
- [x] Les opérations sont auditées.

## Phase 5 — Séries

### Travaux
- [x] Lot A (PR #11) : socle des séries.
- [x] Lot B : annulation (`is_cancelled`, audit), annulation en cascade des séries d'une compétition annulée (`CompetitionCancellationHandler`), suppression physique sans inscription historique, `CompetitionHistoryInspector` et `CompetitionCompletionInspector`, actions frontend.
*Dépend des Phases 6 et 8 (point d'extension `SeriesCancellationHandler`) : annulation des inscriptions confirmées, libération des places, notifications et e-mails, liens vers d'autres séries. Dépend des Phases 6 et 7 : conditions de présence et de résultat de §8.3. Point à trancher : définition de « série terminée » (REGLES_METIER §6.3).*
- [x] Création et consultation des séries.
- [x] Contrôle dates et horaires.
- [x] Contrôle des chevauchements par discipline.
- [x] Capacité.
- [x] Modification de capacité.
- [x] Annulation et notifications.
- [x] Politique de suppression.
- [x] Audit.

### Critères d'acceptation
- [x] Une série est dans les dates de sa compétition.
- [x] Les horaires sont valides.
- [x] Deux séries d'une même discipline/compétition ne se chevauchent pas.
- [x] La capacité ne passe jamais sous le nombre d'inscriptions confirmées.
- [x] Une série historique ne peut pas être supprimée.

## Phase 6 — Inscriptions

### Travaux
- [x] Inscription par compétiteur (lot A).
- [x] Inscription manuelle par gestion sportive (lot A).
- [x] Annulation (lot B).
- [x] Changement de série (lot C).
- [x] Correction exceptionnelle après clôture (lot C).
- [x] Motifs d'annulation (lot B).
- [x] Historique des inscriptions (lot B : compétiteur, série, compétiteur vu par la gestion).
- [x] Vérification des chevauchements individuels (lot A).
- [x] Transactions, verrous et gestion de concurrence (lot A, inscription).
- [x] E-mails et notifications : *livrés en Phase 8, lot C* (points d'extension neutres `RegistrationCreatedHandler`, `RegistrationCancelledHandler`, `RegistrationSeriesChangedHandler`).
- [x] Audit (`REGISTRATION_CREATED`, `REGISTRATION_CANCELLED`, `REGISTRATION_SERIES_CHANGED`, `REGISTRATION_CORRECTION`).

### Critères d'acceptation
- [x] Impossible de dépasser la capacité.
- [x] Impossible de créer deux inscriptions confirmées identiques.
- [x] Impossible de réserver deux séries qui se chevauchent pour le même compétiteur.
- [x] Changement de série atomique.
- [x] Une erreur ne laisse pas une inscription partiellement modifiée.
- [x] Les annulations restent historisées.

Phase 6 terminée ; e-mails et notifications livrés en Phase 8 (lot C).

## Phase 7 — Présences et résultats (réalisée)

### Travaux
- [x] Liste des participants par série.
- [x] Feuille d'émargement imprimable.
- [x] Saisie présence.
- [x] Saisie et correction score.
- [x] Consultation des résultats.
- [x] Conditions de fin de compétition.
- [x] Audit des changements de présence et résultats.

Découpage en deux lots. **Lot A (présences et émargement) : réalisé** — liste des participants, saisie de présence et audit, feuille d'émargement imprimable (REGLES_METIER §8.1.1). **Lot B : réalisé** — table `results`, saisie et correction du score, consultation, conditions de fin `FINISHED` et immuabilité (REGLES_METIER §8.2.1). *Dépend de la Phase 8 : notifications et e-mails liés aux résultats (aucun prévu à ce jour). Reste à trancher : définition de « série terminée » (§6.3).*

### Critères d'acceptation
- [x] Un résultat n'est possible que pour `PRESENT`.
- [x] Un résultat est visible uniquement par son propriétaire côté compétiteur.
- [x] Les corrections sont historisées.
- [x] Une compétition ne passe à `FINISHED` que si toutes les conditions sont respectées (hors condition sur les séries, §6.3).
- [x] Présences et résultats sont immuables après fin.

## Phase 8 — Communication et actualités (réalisée)

Découpage en 4 lots. **Lot A (infrastructure e-mail et notifications internes) : réalisé** — `email_logs`/`email_attempts`, `DeliverEmail`, relance manuelle, journal des e-mails, notifications internes (cloche et page), services `queue-worker` et `scheduler`, migration des e-mails existants. **Lot B (actualités) : réalisé** — table `news`, cycle de vie (publier, dépublier, archiver, republier, supprimer un brouillon), annonce unique à la première publication (notification interne et e-mail à tous les comptes actifs), pages de gestion et de consultation. **Lot C (notifications métier) : réalisé** — 7 événements d'inscription et d'annulation (REGLES_METIER §10), notification interne et un e-mail par destinataire, branchés sur les points d'extension des Phases 5 à 7 ; non traités : annonce d'une compétition (à trancher), résultats, changements de statut de compétition. **Lot D (rappels) : réalisé** — rappels J-7, H-48 et veille au soir (commande `reminders:send` planifiée chaque minute, table `reminder_deliveries` d'idempotence, fenêtre de rattrapage de 6 h, pas de rappel rétroactif). **Phase 8 terminée**, à l'exception de l'alerte de connexion inhabituelle (règles non définies, hors Phase 8).

### Travaux
- Notifications internes.
- E-mails.
- Journal des e-mails et tentatives.
- Relance manuelle des échecs.
- Publication d'actualités.
- Rappels à J-7, H-48 et veille au soir.
- Alertes de connexion inhabituelle (détection reportée ici depuis la Phase 2 ; règles à définir) : *hors Phase 8, non implémentée*.
- Queue et Scheduler.

### Critères d'acceptation
- Les jobs peuvent être relancés sans doublon métier.
- Un échec d'e-mail ne défait pas une opération métier validée.
- Les notifications restent non lues jusqu'à consultation.
- Une correction d'actualité publiée ne renvoie pas une annonce.
- Les rappels ne sont envoyés qu'une fois par destinataire et événement.

## Phase 9 — Audit et historique personnel

### Découpage
- [x] Lot A : journal d'audit complet (append-only applicatif, acteur système, masquage des secrets, `GET /api/v1/audit-logs` réservé à la gestion sportive avec filtres et pagination, page `/journal-audit`, audit de la fin de réinitialisation de mot de passe).
- [x] Lot B : vue personnelle « Mon historique » (colonne `subject_user_id` et backfill, `GET /api/v1/me/history`, page `/mon-historique`).
- [x] Lot C : export PDF (`GET /api/v1/me/history/export`) et vérification finale des accès (tests de bout en bout, revue de non-fuite). Phase 9 terminée.

### Travaux
- Journal d'audit append-only.
- Filtres gestion sportive.
- Vue personnelle « Mon historique ».
- Export PDF intégral.
- Traçabilité de toutes les opérations décidées.
- Vérification des accès et de l'absence de fuite de données.

### Critères d'acceptation
- Le journal complet est réservé à la gestion sportive.
- Le compétiteur ne voit que les événements qui le concernent.
- Les opérations réalisées par la gestion sportive sur ses inscriptions apparaissent dans son historique personnel.
- Les événements affichent date et heure.
- Le PDF contient uniquement les informations du compétiteur connecté.

## Phase 10 — Tableaux de bord et statistiques

### Découpage
- [x] Lot A : statistiques et tableau de bord de la gestion sportive (`GET /api/v1/stats` réservé à la gestion sportive, filtre par saison, page `/statistiques`, décisions en `REGLES_METIER.md` §14).
- [x] Lot B : tableau de bord compétiteur (`GET /api/v1/me/dashboard`, page `/tableau-de-bord`, accueil des compétiteurs ; décisions en `REGLES_METIER.md` §11). **Phase 10 terminée.**

### Travaux
- Tableau de bord gestion sportive.
- Tableau de bord compétiteur.
- Indicateurs et agrégations par saison.

### Critères d'acceptation
- Les données correspondent aux règles métier.
- Les compétiteurs ne voient que leurs propres informations.
- Les statistiques sont réservées à la gestion sportive.

## Phase 11 — Exports et stabilisation

### Découpage
- [x] Lot A : exports CSV et XLSX.
- [x] Lot B : feuilles d'émargement et vérification responsive.
- [x] Lot C : tests de sécurité et de charge.
- [x] Lot D : documentation API et exploitation, préparation production (`docs/API.md`, `docs/EXPLOITATION.md`, `backend/.env.production.example`, `TRUSTED_PROXIES`). **Phase 11 terminée.**

### Travaux
- [x] Exports CSV (lot A).
- [x] Exports XLSX (lot A).
- [x] Feuilles d'émargement : vérifiées et mise en page d'impression (lot B).
- [x] Vérification responsive : menu mobile, tableaux défilables, cibles tactiles (lot B ; rendu navigateur non vérifié automatiquement, aucun navigateur disponible dans la session).
- [x] Tests de sécurité (lot C : `backend/tests/Security`).
- [x] Tests de charge ciblés sur inscriptions (lot C : `backend/tests/Concurrency/RegistrationLoadTest.php`, multi-processus sur MariaDB).
- [x] Documentation API et exploitation (lot D : `docs/API.md`, `docs/openapi.yaml` concordant avec les routes, `docs/EXPLOITATION.md`).
- [x] Préparation production (lot D : modèle `.env.production.example`, proxys de confiance, build sans Docker documenté, guide de sauvegarde/restauration ; pas de Dockerfile de production).

### Critères d'acceptation
- Les exports respectent filtres et permissions.
- Les inscriptions annulées sont exclues par défaut.
- Les tests critiques passent.
- Les procédures de déploiement et restauration sont documentées.
- La CI est entièrement verte.

## État de la V1 et points ouverts restants

Toutes les phases (0 à 11) sont réalisées : **la V1 est prête pour validation finale** par le propriétaire. Les points suivants restent ouverts ; aucun n'a été tranché ni implémenté par un agent :

- Règles de détection d'une connexion inhabituelle (paramètres précis, Phase 8).
- Récupération assistée de compte (compte gestionnaire perdu, etc.).
- Annonce de compétition (`REGLES_METIER.md` §5.3).
- Définition de « série terminée » (`REGLES_METIER.md` §6.3).
- Messages de validation générés par Laravel non traduits en français (proposition : ajouter les fichiers de langue `fr` pour la validation ; non traité).
- Hébergeur de production non choisi.
- Environnement de préproduction non décidé.
- Politique de rétention et d'emplacement des sauvegardes (la procédure est documentée, pas l'automatisation).
- Nettoyage automatique des journaux de connexion de plus de 12 mois (`REGLES_METIER.md` §17) : non implémenté à ce jour.
- Politique de logs techniques en exploitation.

## Definition of Done

Une fonctionnalité est terminée lorsque :
- Les règles métier sont implémentées côté serveur.
- Les autorisations sont testées.
- Les migrations et index sont cohérents.
- Les cas limites sont couverts.
- Les tests automatisés passent.
- L'interface gère chargement, succès et erreurs.
- L'API est documentée.
- Les documents concernés sont mis à jour.
- Aucun secret ou donnée personnelle inutile n'est exposé dans les logs.
