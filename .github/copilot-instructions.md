# Instructions GitHub Copilot — MyTir

## Contexte obligatoire

MyTir est une application web de gestion sportive destinée à un seul club de tir sportif.

Avant toute intervention :
1. Lire `AGENTS.md`.
2. Consulter les documents pertinents dans `docs/`.
3. Examiner le code existant avant de proposer une modification.
4. Respecter les décisions fonctionnelles et techniques déjà validées.

## Documents de référence

- `docs/ARCHITECTURE.md` : architecture technique.
- `docs/MODELE_DE_DONNEES.md` : modèle relationnel MariaDB.
- `docs/REGLES_METIER.md` : règles fonctionnelles.
- `docs/ROADMAP.md` : ordre de développement.

En cas de contradiction entre le code et la documentation, ne pas choisir arbitrairement : signaler la contradiction et demander une décision.

## Règles de développement

- Backend : PHP 8.4 et Laravel.
- Frontend : React et TypeScript.
- Base de données : MariaDB.
- API REST versionnée sous `/api/v1/`.
- Authentification avec Laravel Sanctum.
- Architecture frontend/backend séparée.
- Respecter les rôles SPORTS_MANAGEMENT et COMPETITOR.
- Toutes les autorisations doivent être contrôlées côté serveur.
- Respecter les contraintes transactionnelles et les règles de concurrence des inscriptions.
- Ne jamais supprimer physiquement les données historiques lorsqu'une règle métier impose leur conservation.

## Méthode de travail obligatoire

Pour chaque demande :
1. Identifier les fichiers concernés.
2. Vérifier les règles métier applicables.
3. Proposer une approche avant toute modification importante.
4. Réaliser des modifications limitées et cohérentes.
5. Ajouter ou modifier les tests automatisés.
6. Exécuter les tests et les vérifications pertinentes.
7. Signaler les éventuels écarts avec la documentation.

Ne pas inventer de règles métier.
Ne pas modifier une décision validée sans autorisation explicite.
Ne pas introduire de dépendance sans justification.
Ne pas effectuer de refactorisation hors périmètre de la demande.

## Qualité et sécurité

- Valider les données côté serveur.
- Utiliser les Policies et mécanismes d'autorisation Laravel.
- Protéger les opérations sensibles.
- Utiliser des transactions pour les opérations métier nécessitant une cohérence atomique.
- Ne jamais exposer de secrets, mots de passe ou jetons.
- Préserver les historiques et les journaux d'audit.
- Écrire des tests couvrant les cas nominaux, limites et erreurs.

## Gestion documentaire

Lorsqu'une décision fonctionnelle ou technique est validée et modifie le comportement attendu de MyTir, mettre à jour le document correspondant dans `docs/`.

Ne jamais considérer une proposition de Copilot comme une décision validée par le propriétaire du projet.