# Instructions pour les agents de développement — MyTir

Ces instructions s'appliquent à toute intervention automatisée ou assistée par IA dans ce dépôt.

## 1. Source de vérité

Avant toute modification :
1. Lire `README.md`.
2. Lire les documents pertinents dans `docs/`.
3. Identifier les règles métier concernées.
4. Vérifier l'état réel du code et des migrations.

Documents de référence :
- `docs/ARCHITECTURE.md`
- `docs/MODELE_DE_DONNEES.md`
- `docs/REGLES_METIER.md`
- `docs/ROADMAP.md`

En cas de contradiction entre le code et une règle documentée, ne pas modifier silencieusement l'un ou l'autre. Expliquer le conflit et demander une décision si le comportement attendu n'est pas évident.

## 2. Ne pas inventer de règles

- Ne pas ajouter de fonctionnalité hors V1 sans demande.
- Ne pas inventer de règles métier manquantes.
- Ne pas supposer qu'une action est autorisée parce que l'interface la masque.
- Si une règle indispensable est ambiguë, poser une question ciblée.
- Toute décision validée doit être ajoutée au document de référence concerné.

## 3. Architecture

- Respecter la séparation backend Laravel / frontend React.
- Le backend expose une API REST/JSON sous `/api/v1/`.
- Ne pas placer de logique métier complexe dans les contrôleurs.
- Utiliser Form Requests pour valider les entrées.
- Utiliser Policies pour les autorisations.
- Centraliser les règles métier dans des Actions ou Services.
- Utiliser API Resources pour les réponses.
- Ne pas introduire une abstraction générique sans besoin concret.
- Le frontend ne constitue jamais une frontière de sécurité.

## 4. Sécurité et permissions

- Contrôler les droits côté serveur pour chaque opération.
- Un compétiteur ne peut accéder qu'à ses propres données.
- Le journal d'audit complet est réservé à la gestion sportive.
- La vue « Mon historique » est strictement limitée au compétiteur authentifié.
- Un compte désactivé ne peut pas s'authentifier.
- Ne jamais exposer les mots de passe, tokens, secrets ou données personnelles inutiles.
- Ne jamais enregistrer un mot de passe ou jeton en clair dans les logs.
- Les opérations sensibles nécessitent la réauthentification définie.
- Les sessions doivent être révocables côté serveur.

## 5. Intégrité et historique

- Ne jamais supprimer physiquement une inscription.
- Ne pas supprimer une compétition ou série liée à un historique.
- Conserver les résultats déjà saisis lorsqu'une série ou compétition est annulée.
- Conserver le créateur historique des données, même après désactivation du compte.
- Ne pas réécrire les anciennes règles de catégories FFTir.
- Journaliser les opérations prévues dans `REGLES_METIER.md`.
- Le journal d'audit est append-only depuis l'application.

## 6. Transactions et concurrence

Les opérations suivantes doivent être transactionnelles :
- Inscription.
- Annulation.
- Changement de série.
- Annulation d'une série et de ses inscriptions.
- Annulation d'une compétition.
- Désactivation d'un compétiteur et annulation de ses inscriptions futures.
- Modification d'un résultat avec audit.
- Changement de rôle nécessaire au remplacement du dernier gestionnaire.

Pour les inscriptions :
- Protéger la capacité contre les requêtes simultanées.
- Sérialiser les opérations de planning d'un même compétiteur.
- Contrôler les chevauchements dans la transaction.
- Employer des verrous explicites et un ordre de verrouillage stable.
- Ne pas se reposer uniquement sur les contrôles frontend.

Les tests de concurrence doivent utiliser MariaDB, car SQLite ne reproduit pas toutes les contraintes et stratégies de verrouillage ciblées.

## 7. Base de données et migrations

- Utiliser les migrations Laravel.
- Définir explicitement clés étrangères et index.
- Utiliser `BIGINT UNSIGNED` pour les clés internes.
- Utiliser UUID v7 en `CHAR(36)` pour les identifiants publics.
- Vérifier que le générateur choisi produit bien la version 7.
- Tester les colonnes générées et index uniques sur la version MariaDB cible.
- Ne pas créer de cascade de suppression qui détruirait l'historique.
- Ne jamais modifier une migration déjà exécutée en environnement partagé sans stratégie de migration corrective.
- Ne pas lancer de migration destructive sans validation explicite.

## 8. Backend Laravel

- Utiliser le typage PHP autant que possible.
- Utiliser des Enums pour les valeurs métier fermées lorsque pertinent.
- Utiliser des Form Requests.
- Utiliser des Policies.
- Retourner des Resources API cohérentes.
- Gérer les exceptions métier avec des réponses HTTP explicites.
- Éviter les requêtes N+1.
- Ajouter pagination et filtres aux listes volumineuses.
- Mettre les e-mails et opérations longues en queue.
- Prévoir l'idempotence des jobs relançables.

## 9. Frontend React

- TypeScript strict.
- TanStack Query pour l'état serveur.
- React Hook Form et Zod pour les formulaires.
- Composants accessibles et réutilisables.
- Gestion des états chargement, vide, succès et erreur.
- Ne pas dupliquer inutilement l'état serveur.
- Ne pas considérer une route masquée comme une protection d'accès.
- Respecter l'identité visuelle MyTir : thème clair, français, responsive.

## 10. Tests obligatoires

Pour chaque fonctionnalité, ajouter des tests adaptés :
- Tests unitaires des règles isolables.
- Tests feature des endpoints.
- Tests d'autorisation par rôle.
- Tests des cas limites.
- Tests de régression.
- Tests frontend des interactions importantes.

Scénarios particulièrement sensibles :
- Capacité atteinte et inscriptions concurrentes.
- Deux inscriptions qui se chevauchent.
- Changement de série dont la destination est complète.
- Annulation de série avec inscriptions.
- Désactivation d'un compétiteur.
- Désactivation du dernier gestionnaire.
- Résultat sans présence `PRESENT`.
- Passage à `FINISHED` avec données incomplètes.
- Consultation d'un historique appartenant à un autre compétiteur.
- Export PDF personnel ne contenant aucune donnée tierce.

## 11. Qualité et commandes

Respecter les outils configurés dans le dépôt :
- Pest / `php artisan test`.
- Laravel Pint.
- Vitest.
- React Testing Library.
- ESLint.
- Prettier.
- Vérification TypeScript.
- Build Vite.

Ne pas prétendre qu'un test a été exécuté si ce n'est pas le cas. Indiquer clairement les vérifications réellement effectuées.

## 12. API et documentation

- Documenter les endpoints OpenAPI.
- Conserver le préfixe `/api/v1/`.
- Documenter les permissions, paramètres, réponses et erreurs.
- Mettre à jour la documentation fonctionnelle et technique lorsqu'une règle évolue.
- Ne pas exposer directement les modèles Eloquent comme contrat public.

## 13. E-mails, notifications et journaux

- Distinguer notification interne, e-mail et log technique.
- Un échec d'e-mail ne doit pas annuler une opération métier validée.
- Enregistrer les tentatives d'envoi.
- Éviter les doublons lors des relances de jobs.
- Ne pas enregistrer de secrets dans les journaux.
- Audit métier : conservation sans limite de durée.
- Connexions : conservation 12 mois.
- Logs techniques : appliquer une politique d'exploitation séparée.

## 14. Workflow de travail attendu

Avant de coder :
1. Résumer le besoin.
2. Citer les règles et fichiers concernés.
3. Identifier tables, endpoints, permissions et composants touchés.
4. Lister les cas limites.
5. Définir les tests.

Pendant :
- Procéder par petits changements cohérents.
- Préserver les conventions du dépôt.
- Éviter les refactorings non nécessaires.
- Ne pas modifier le périmètre.

Après :
1. Exécuter les tests pertinents.
2. Exécuter formatters et linters pertinents.
3. Vérifier les migrations.
4. Mettre à jour la documentation.
5. Résumer les fichiers modifiés.
6. Signaler les points non vérifiés ou les décisions encore ouvertes.

## 15. Hors périmètre V1

Ne pas développer sans validation :
- Application mobile native.
- Multi-clubs.
- 2FA.
- Mode sombre.
- Internationalisation active.
- Anonymisation automatique.
- Classements et palmarès.
- Export des résultats.
- Gestion documentaire.
- Convocations individuelles.
- FAQ et recherche globale.
- Publication programmée.
- Ouverture/fermeture automatique des inscriptions.
- Personnalisation des e-mails.

## 16. Règle de prudence

En cas de doute sur une règle métier, une contrainte de sécurité, une suppression ou une migration destructive : ne pas deviner. Exposer précisément l'ambiguïté et demander confirmation avant d'implémenter.
