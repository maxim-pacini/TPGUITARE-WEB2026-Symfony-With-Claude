# Étape 2 — Squelette Symfony 7.4 LTS

- **Date** : 2026-12-01 15:37
- **Branche** : feature/04-install-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, contrôle git/secrets, ajout de `declare(strict_types=1);` dans 3 fichiers, mise à jour de `PLAN.md` et `.claude/MEMORY.md`, rédaction de la fiche |
| dev-symfony | sonnet | Génération du squelette 7.4 `--webapp` dans le conteneur `php`, copie sans écrasement, configuration `.env`, vérifications — OK |
| verificateur | haiku | Linters, PHPUnit, `about`, connexion BDD, HTTP — OK, réserve `strict_types` |

**Échecs et reprises** :
- `dev-symfony` s'est d'abord arrêté sans transmettre son compte rendu ; relancé par la session principale, il l'a livré (travail déjà terminé).
- `verificateur` a relevé l'absence de `declare(strict_types=1);` dans les fichiers du squelette (CLAUDE.md §2.2) ; corrigé par la session principale dans `src/Kernel.php`, `public/index.php`, `tests/bootstrap.php` (`php -l`, `lint:container`, `phpunit` et HTTP revérifiés). `config/bundles.php`, `config/preload.php`, `config/reference.php` laissés en l'état (réécrits par Flex).

## Fichier(s) modifié(s)

- `.gitignore` — modifié
- `.editorconfig` — créé
- `.env` — créé
- `.env.dev` — créé
- `.env.test` — créé
- `composer.json` — créé
- `composer.lock` — créé
- `symfony.lock` — créé
- `importmap.php` — créé
- `phpunit.dist.xml` — créé
- `bin/` — créé (squelette)
- `config/` — créé (squelette)
- `src/` — créé (squelette ; `src/Kernel.php` complété par `strict_types`)
- `public/` — créé (squelette ; `public/index.php` complété par `strict_types`)
- `tests/` — créé (squelette ; `tests/bootstrap.php` complété par `strict_types`)
- `templates/` — créé (squelette)
- `assets/` — créé (squelette)
- `migrations/` — créé (vide)
- `translations/` — créé (vide)
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Symfony v7.4.25 LTS (`symfony/skeleton:"7.4.*"` + `webapp`) généré dans `/tmp/skeleton` du conteneur `php` puis copié à la racine avec `cp -an` (aucun fichier existant écrasé ; `compose.yaml` / `compose.override.yaml` de la recette non copiés).
- Bundles `webapp` uniquement : Doctrine, security, form, validator, mailer, messenger, AssetMapper, Stimulus, ux-turbo, Twig, Monolog, Maker, Web Profiler. Aucun bundle de l'étape 3, pas de Node.js.
- `.env` : `DATABASE_URL` vers `database:3306/app` (`serverVersion=11.4.0-MariaDB`), cohérent avec `compose.yaml` ; `MAILER_DSN=smtp://mailer:1025` ; `APP_SECRET` vide (valeur de dev dans `.env.dev`, selon la recette).
- `.gitignore` : ajout de `/config/secrets/prod/prod.decrypt.private.php` et `/assets/vendor/`.

## Raison

Étape 2 de `PLAN.md` : disposer d'un squelette Symfony 7.4 LTS fonctionnel dans la stack Docker, relié à MariaDB et Mailpit, avant l'installation des bundles (étape 3).

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig templates/` (1 fichier), `lint:yaml config/` (24 fichiers) verts ; `phpunit` : « No tests executed! » (aucun test encore) ; `about` : Symfony 7.4.25, PHP 8.5.13 ; `dbal:run-sql "SELECT 1"` OK (MariaDB 11.4.14) ; `localhost:8000` : page « Welcome to Symfony! » en HTTP 404 (attendu sans route). Après l'ajout de `strict_types` : `php -l`, `lint:container`, `phpunit` et HTTP revérifiés par la session principale, OK.

Points ouverts : `APP_SECRET` de dev versionné dans `.env.dev` (décision utilisateur) ; `composer.json` `"php": ">=8.2"` à passer à `>=8.5` ; `MESSENGER_TRANSPORT_DSN` doctrine de la recette, sans effet pour l'instant.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Points ouverts ».

## Message de commit proposé

```
feat: ajouter le squelette Symfony 7.4 LTS (webapp) configuré pour MariaDB et Mailpit
```
