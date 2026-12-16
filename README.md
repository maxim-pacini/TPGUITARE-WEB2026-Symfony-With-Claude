# TP-WEB2026-Symfony-With-Claude

[![CI](https://github.com/maxim-pacini/TPGUITARE-WEB2026-Symfony-With-Claude/actions/workflows/ci.yml/badge.svg)](https://github.com/maxim-pacini/TPGUITARE-WEB2026-Symfony-With-Claude/actions/workflows/ci.yml)

Boutique en ligne factice de **guitares et de matériel pour guitare**, construite avec **Symfony 7.4 LTS** et Claude Code. Projet de travaux pratiques (classes Webdev 2026, CF2m) : le code vise la qualité production, mais le paiement, l'expédition et les emails sont simulés.

[retour au JOURNAL](JOURNAL.md)

## Choix du projet

| Sujet | Choix |
| --- | --- |
| Famille d'instruments | **Guitares** et matériel pour guitare (électriques, acoustiques, classiques, basses, accessoires) |
| Public cible | Passionnés de musique et collectionneurs d'instruments rares |
| Langue du projet | Français (code commenté, messages, commits, documentation) |
| Langues de la future traduction | Anglais, espagnol, néerlandais (traduction reportée) |

Les décisions détaillées sont consignées dans [.claude/MEMORY.md](.claude/MEMORY.md).

## Fonctionnalités

- **Catalogue** : accueil paginé (12 produits par page), filtre par catégorie, fiche produit, miniatures des photos. Les URL publiques utilisent des UUID ou des slugs de catégorie.
- **Comptes** : inscription, connexion, déconnexion, option « Se souvenir de moi ». Rôles `ROLE_USER` et `ROLE_ADMIN`. Limitation des tentatives de connexion et d'inscription, blocage d'un compte par un administrateur.
- **Panier** : ajout, modification des quantités, suppression et sous-total en direct, avec des composants Symfony UX Live (sans JavaScript de requête maison). Panier conservé en session.
- **Commande** : création depuis le panier dans une transaction, lignes figées au moment de l'achat, référence `CMD-AAAA-NNNNNN`. Page « Mes commandes » et annulation d'une commande en attente de paiement.
- **Paiement factice** : écran imitant une passerelle bancaire (Succès, Échec, Abandon), derrière une interface `PaymentGatewayInterface` prête pour un futur passage à Stripe.
- **Après paiement** : décrémentation du stock sous verrou, email de confirmation capturé par Mailpit.
- **Cycle de vie** : `symfony/workflow`, machine à états `order_process` (`cart`, `pending_payment`, `paid`, `shipped`, `cancelled`, `refunded`). Aucun changement de statut direct.
- **Back-office EasyAdmin** (`/admin`, réservé à `ROLE_ADMIN`) : tableau de bord, CRUD produits avec upload d'image, catégories, utilisateurs (blocage), commandes en lecture seule avec les transitions « Marquer comme expédiée » et « Rembourser ».

Hors périmètre de cette version : Stripe en mode test, expédition réelle, remboursement réel, traduction, mise en production.

## Démarrage rapide

Prérequis : Windows 11 avec WSL2, Docker Desktop démarré, projet dans `/home/...`. Détail dans [PREREQUIS.md](PREREQUIS.md) et [docs/devops/docker-setup.md](docs/devops/docker-setup.md).

```bash
docker compose up -d --build
docker compose exec php composer install
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:fixtures:load -n
```

Avant ces commandes, créez `.env.local` avec un `APP_SECRET` (procédure complète dans [docker-setup.md](docs/devops/docker-setup.md), section 3).

Adresses de développement :

| Service | URL |
| --- | --- |
| Site | http://localhost:8000 |
| Back-office | http://localhost:8000/admin |
| phpMyAdmin | http://localhost:8080 |
| Mailpit (emails) | http://localhost:8025 |

Comptes de démo (mot de passe `demo1234`) : `admin@demo.test` (administrateur) et `client@demo.test` (client avec cinq commandes).

Tests : `docker compose exec php php bin/phpunit` (suite complète, d'une dizaine de minutes environ selon les mesures de l'équipe ; ne pas lancer deux exécutions en parallèle).

## Documentation

- [Architecture de la boutique](docs/architecture/overview.md) : couches, parcours d'achat, diagramme du workflow, règles métier, sécurité, back-office, tests.
- [Schéma de la base de données](docs/architecture/database-schema.md).
- Décisions d'architecture (ADR) :
  - [0001 — Modèle de données](docs/architecture/decisions/0001-modele-de-donnees.md) ;
  - [0002 — Caractéristiques propres aux guitares](docs/architecture/decisions/0002-caracteristiques-guitares.md) ;
  - [0003 — Workflow `order_process` et création de la commande](docs/architecture/decisions/0003-workflow-commande.md).
- [Environnement Docker](docs/devops/docker-setup.md) : services, premier démarrage, base de test, dépannage.
- Déploiement : GitHub Actions et préproduction sur VPS (`docs/devops/`), étape 13, à venir.

## Organisation du travail

- [CLAUDE.md](CLAUDE.md) : règles du projet pour Claude Code (stack, règles métier, agents).
- [PLAN.md](PLAN.md) : étapes du projet (0 à 13), avec l'agent à utiliser pour chacune.
- [Cahier des charges](Cahier%20des%20charges%20—%20TP-WEB2026%20Symfony%20With%20Claude.md) : périmètre fonctionnel, exigences techniques et critères d'évaluation.
- [.claude/MEMORY.md](.claude/MEMORY.md) : mémoire du projet (décisions, point de reprise, points ouverts).
- `documentation-dev/` : une fiche par action réalisée.

Chaque étape se fait sur sa branche (`feature/...`), et les commits sont faits par le développeur, pas par Claude Code.

Ressources : [Commandes Claude Code, version complète](https://github.com/WebDevCF2m2026/Cours-Claude-Code-novembre-2026/blob/main/README.md), [Résumé des commandes](RESUME.md).

## Statut

Étapes 0 à 11 réalisées (stack Docker, Symfony, modèle de données, catalogue, authentification, panier, commande et workflow, paiement factice, back-office). Étape 12 en cours (qualité, sécurité et documentation). Étape 13 à venir (CI GitHub Actions et préproduction).

[Prérequis à installer](PREREQUIS.md) · [Plan pour débuter](PLAN.md)
