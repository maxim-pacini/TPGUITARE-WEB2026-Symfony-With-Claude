# CI GitHub Actions

Workflow : `.github/workflows/ci.yml`. Il joue le rôle d'environnement de préproduction automatisé : il vérifie, à chaque push et pull request, que le code est propre, que les migrations s'appliquent sur une base vide et que les tests passent.

## 1. Périmètre et limites

- **Pas de déploiement** : la CI ne publie rien. Il n'y a pas de VPS de préproduction à ce jour (décision du 2026-12-15) ; `docs/devops/vps-preprod.md` n'existe pas et les réglages de production (CSP, HSTS, `php.ini` de production, `TRUSTED_PROXIES`) restent à faire.
- **Pas de secret réel** : aucun secret GitHub n'est utilisé. `APP_SECRET` de test vient de `.env.test` (versionné, non sensible) ; le mot de passe root de MariaDB est un identifiant jetable propre au job.
- **Pas de test navigateur** : les composants Live ne sont pas testés en JavaScript.

## 2. Déclenchement

- `push` et `pull_request` sur `main` et `feature/**`.
- `concurrency` : un nouveau commit sur la même branche annule le run en cours.
- `permissions: contents: read` (droits minimaux du jeton).

## 3. Jobs

### `qualite` (timeout 15 min)

1. `actions/checkout`, `shivammathur/setup-php` (PHP 8.5, extensions `ctype, iconv, intl, pdo_mysql, gd, opcache, zip, mbstring` alignées sur `docker/php/Dockerfile`, `coverage: none`), cache Composer.
2. `composer validate --strict --no-check-publish` : sans `--no-check-publish`, l'échec porte sur l'absence de `name` et `description`, sans objet pour une application.
3. `composer install` : lance aussi les scripts automatiques (`cache:clear`, `assets:install`, `importmap:install`, sans Node.js).
4. `composer audit` : vulnérabilités connues des dépendances.
5. `cache:warmup --env=dev` : PHPStan lit le conteneur `var/cache/dev/App_KernelDevDebugContainer.xml` (`phpstan.dist.neon`) ; il doit exister avant l'analyse.
6. `composer qa` : PHP-CS-Fixer en dry-run puis PHPStan niveau 8.
7. `lint:container`, `lint:twig templates/`, `lint:yaml config/`.

Environnement : `APP_ENV=dev`, `APP_SECRET` factice (démarrage du noyau seulement).

### `tests` (timeout 40 min ; la suite dure ~10 min en local, 541 tests)

1. Service `mariadb:11.4` avec healthcheck (`healthcheck.sh --connect --innodb_initialized`), publié sur `127.0.0.1:3306`.
2. Installation de PHP et des dépendances (comme ci-dessus ; `importmap:install` et `assets:install` rendent les templates utilisables par les `WebTestCase`).
3. `doctrine:database:create --env=test --if-not-exists` : la base finale est `app_test` (suffixe `_test` ajouté par `config/packages/doctrine.yaml` en env test). L'utilisateur est `root` : aucun GRANT nécessaire, contrairement au script `docker/database/init/01-test-database.sh` du poste de dev.
4. `doctrine:migrations:migrate --env=test -n` : prouve que les migrations s'appliquent sur base vide.
5. `doctrine:schema:validate --env=test` : le mapping des entités correspond au schéma migré (cohérence entités / migrations).
6. `bin/phpunit` (reset de base géré par Foundry). Les envois d'images de test vont dans `var/test-uploads/products` (`app.demo_uploads_dir`), créé à la demande, hors `public/`.

Environnement : `APP_ENV=test`, `DATABASE_URL=mysql://root:...@127.0.0.1:3306/app?serverVersion=11.4.0-MariaDB`.

## 4. Variables

| Variable | Valeur en CI | Origine |
| --- | --- | --- |
| `APP_ENV` | `dev` (qualité), `test` (tests) | job |
| `APP_SECRET` | factice (qualité) ; `.env.test` (tests) | job / dépôt, non sensible |
| `DATABASE_URL` | service MariaDB, utilisateur `root` | job (tests) |
| `MAILER_DSN`, `FAKE_PAYMENT_ENABLED` | `.env.test` | dépôt |

## 5. Lire un échec

- Onglet **Actions** du dépôt, run concerné, job en rouge, étape en rouge : ouvrir son journal.
- `composer audit` : une dépendance a une faille publiée ; mettre à jour le paquet (`composer update <paquet>`).
- `composer qa` : `cs-check` affiche le diff attendu (corriger avec `composer cs-fix`) ; PHPStan indique fichier et ligne.
- `migrate` : une migration échoue sur base vide (souvent un ordre ou une dépendance à des données).
- `schema:validate` : une entité a changé sans migration (`make:migration`).
- `PHPUnit` : le nom du test et l'assertion sont en fin de journal. Un échec qui n'existe pas en local peut venir d'une différence de version (PHP, MariaDB) ou de l'ordre des tests.

## 6. Reproduire en local

```bash
docker compose up -d
docker compose exec php composer validate --strict --no-check-publish
docker compose exec php composer audit
docker compose exec php php bin/console cache:warmup --env=dev
docker compose exec php composer qa
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/
docker compose exec php php bin/console doctrine:migrations:migrate --env=test -n
docker compose exec php php bin/console doctrine:schema:validate --env=test
docker compose exec php php bin/phpunit
```

Ne jamais lancer deux `bin/phpunit` en parallèle (base `app_test` partagée).

## 7. Actions utilisées

Épinglées par version majeure (`actions/checkout@v4`, `actions/cache@v4`, `shivammathur/setup-php@v2`). Un épinglage par SHA de commit serait plus strict face à une compromission d'action tierce ; non retenu ici faute de dépôt sensible et pour garder les mises à jour automatiques de correctifs. À revoir avant une vraie production.
