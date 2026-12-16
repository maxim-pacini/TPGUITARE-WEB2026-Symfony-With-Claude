# Étape 13 — CI GitHub Actions (sans VPS)

- **Date** : 2026-12-16 10:23
- **Branche** : feature/13-vps

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Reprise, choix du périmètre avec l'utilisateur (pas de VPS : CI seule), démarrage de la stack Docker, migrations rejouées sur une base vide jetable, rédaction de la fiche et de la mémoire |
| devops | sonnet | Workflow `.github/workflows/ci.yml` (jobs `qualite` et `tests`), `docs/devops/github-actions.md`, badge CI dans le README ; `composer validate` et `composer audit` vérifiés, le reste non rejoué (Docker injoignable pendant sa mission) |
| verificateur | haiku | Étapes de la CI rejouées dans le conteneur `php` : `composer validate`, `audit`, `qa` (PHP-CS-Fixer + PHPStan), lints (y compris `.github/`), `schema:validate --env=test`, PHPUnit 541 tests — OK |

**Échecs et reprises** : `devops` n'a pas pu rejouer les commandes dans Docker (stack arrêtée) ; la session principale a démarré la stack puis confié la vérification à `verificateur`. Les migrations sur base vide (non rejouées par `verificateur`) ont été rejouées par la session principale sur une base jetable `app_test_ci_test`, supprimée ensuite.

## Fichier(s) modifié(s)

- `.github/workflows/ci.yml` — créé
- `docs/devops/github-actions.md` — créé
- `README.md` — modifié
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

## Résumé des changements

- Workflow GitHub Actions déclenché sur push et pull request (`main`, `feature/**`), annulation des runs obsolètes, `permissions: contents: read`, actions épinglées par version majeure (`checkout@v4`, `cache@v4`, `setup-php@v2`).
- Job `qualite` : PHP 8.5 (extensions du Dockerfile), cache Composer, `composer validate --strict --no-check-publish`, `composer install`, `composer audit`, `cache:warmup --env=dev` (requis par PHPStan), `composer qa`, `lint:container`, `lint:twig`, `lint:yaml`.
- Job `tests` : service MariaDB 11.4 éphémère, base `app_test` créée, migrations sur base vide, `doctrine:schema:validate --env=test`, `bin/phpunit` (timeout 40 min).
- Documentation `docs/devops/github-actions.md` et badge CI dans le README.

## Raison

Étape 13 du `PLAN.md`, réduite à la CI faute de VPS (décision utilisateur du 2026-12-16) : contrôler à chaque push la qualité, les migrations sur base neuve et les tests.

## Vérification

Verdict de `verificateur` : **OK** — `composer validate`, `audit`, `qa` (0 fichier CS, PHPStan sans erreur), lints (27 Twig, 34 YAML config, 1 YAML `.github/`), `schema:validate --env=test` en phase, PHPUnit `OK (541 tests, 1936 assertions)` en 9 min 06. Migrations sur base vide + `schema:validate` rejoués par la session principale : OK. Non vérifiable localement : l'exécution réelle sur GitHub (disponibilité de PHP 8.5 dans `setup-php`, `composer install` propre) — à confirmer au premier push.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire, Décisions.

## Message de commit proposé

```
ci: ajouter le workflow GitHub Actions (qualité, migrations, PHPUnit) et sa documentation
```
