# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-01 15:37** — Branche `feature/04-install-symfony`. Étapes 1 (stack Docker, commitée) et 2 de `PLAN.md` terminées. Étape 2 (agent `dev-symfony`) : squelette Symfony v7.4.25 LTS `--webapp` (AssetMapper, ux-turbo, Doctrine, maker…) sous PHP 8.5.13, `.env` relié à MariaDB (`database`) et Mailpit (`smtp://mailer:1025`), connexion BDD vérifiée, page « Welcome to Symfony! » sur :8000 (HTTP 404 faute de route), `verificateur` OK. Fiches : `documentation-dev/2026-12-01_15-37_Etape-2-squelette-Symfony.md` et `documentation-dev/2026-12-01_15-45_APP_SECRET-et-PHP-8-5.md` (`APP_SECRET` sorti du dépôt vers `.env.local`, `php >=8.5`). Aucun test écrit. Prochaine étape : étape 3 (installation des bundles) de `PLAN.md`.

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-12-01)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-12-01)
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **guitares** (et matériel pour guitare) (2026-12-01).
- Public cible : passionnés de musique et collectionneurs d'instruments rares ; vente de matériel pour guitare (2026-12-01).
- Langues de la future traduction : anglais, espagnol, néerlandais (2026-12-01).
- Aucun secret versionné, même de dev : `APP_SECRET` uniquement dans `.env.local` (chaque poste crée le sien, commande dans `.env.dev`) ; `composer.json` exige `php >=8.5` (2026-12-01).

## Points ouverts

- Entité catégorie / type d'instrument (ex. : électrique, acoustique, classique, basse, accessoires) : **à décider à l'étape 4** — ne pas inventer.
- Docker sous WSL : `~/.docker/config.json` contient `"credsStore": "desktop.exe"`, qui fait échouer les `pull`/`build` (`exec format error`). Retirer cette ligne ou utiliser un `DOCKER_CONFIG` vide ; à documenter dans `docs/devops/docker-setup.md`.
- Imagick non installé dans l'image `php` (`gd` suffit pour LiipImagine) ; tag Mailpit `latest` à épingler.
- `config/bundles.php`, `config/preload.php`, `config/reference.php` sans `declare(strict_types=1);` : fichiers réécrits par Flex, laissés tels quels.
