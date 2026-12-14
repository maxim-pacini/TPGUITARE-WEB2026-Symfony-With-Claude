# Étape 3 — Installation des bundles

- **Date** : 2026-12-14 14:02
- **Branche** : feature/04-install-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Démarrage de la stack Docker (`docker compose up -d --build`), orchestration, ajout de `declare(strict_types=1);` aux deux squelettes de recette, rédaction de la fiche et de la mémoire |
| dev-symfony | sonnet | Installation des bundles via `composer require` dans le conteneur `php`, configuration minimale de Vich et Liip, `.gitignore` des uploads ; lints OK |
| verificateur | haiku | `cache:clear`, `lint:container`, `lint:twig`, `lint:yaml`, `php -l`, `doctrine:fixtures:load --help`, `bin/phpunit` : **OK** |

**Échecs et reprises** : première tentative bloquée, Docker Desktop était arrêté. Elle a repris après son redémarrage par l'utilisateur.

## Fichier(s) modifié(s)

- `.gitignore` — modifié
- `assets/controllers.json` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié
- `importmap.php` — modifié
- `phpunit.dist.xml` — modifié
- `symfony.lock` — modifié
- `config/packages/liip_imagine.yaml` — créé
- `config/packages/twig_component.yaml` — créé
- `config/packages/vich_uploader.yaml` — créé
- `config/packages/workflow.yaml` — créé
- `config/packages/zenstruck_foundry.yaml` — créé
- `config/routes/easyadmin.yaml` — créé
- `config/routes/liip_imagine.yaml` — créé
- `config/routes/ux_live_component.yaml` — créé
- `public/uploads/products/.gitkeep` — créé
- `src/DataFixtures/AppFixtures.php` — créé
- `src/Story/AppStory.php` — créé
- `PLAN.md` — modifié (cases de l'étape 3 cochées)
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-14_14-02_Etape-3-installation-des-bundles.md` — créé

## Résumé des changements

- Versions résolues : vich/uploader-bundle 3.0.0, liip/imagine-bundle 2.19.0, easycorp/easyadmin-bundle 5.11.1, symfony/ux-twig-component, ux-live-component et ux-turbo 3.9.0 (ux-turbo mis à jour depuis 3.8.0), symfony/workflow 7.4.26 (absent de `--webapp`). En `--dev` : doctrine/doctrine-fixtures-bundle 4.3.1 et zenstruck/foundry 2.17.1.
- Flex ignore les recettes contrib de Vich et Liip. Leurs bundles ont donc été déclarés à la main dans `config/bundles.php`, et leur configuration écrite à la main.
- Vich : `db_driver: orm`, mapping `products` (`/uploads/products` → `public/uploads/products`), `SmartUniqueNamer`, suppression du fichier à la mise à jour et à la suppression de l'entité.
- Liip : driver `gd`, resolver `web_path` (`media/cache`), filtre `product_thumbnail` (300×300, mode `outbound`, qualité 80), routes importées.
- `.gitignore` : le contenu de `public/uploads/` est ignoré, sauf `products/.gitkeep`. `public/media/` était déjà ignoré.
- `workflow.yaml` est livré vide (`workflows: null`) : le workflow `order_process` sera configuré plus tard. Aucune entité, aucun Dashboard EasyAdmin, aucune factory.
- Les squelettes de recette `AppFixtures.php` et `AppStory.php` ont reçu `declare(strict_types=1);`.

## Raison

Étape 3 de `PLAN.md` : disposer de toute la stack applicative (§2.2 de CLAUDE.md) avant la modélisation des données (étape 4).

## Vérification

Verdict de `verificateur` : **OK**. Conteneur, Twig (1 fichier) et YAML (32 fichiers) valides. PHPUnit 13.4.8 démarre avec l'extension Foundry et affiche « No tests executed » (attendu, aucun test écrit). La page :8000 répond toujours HTTP 404 (aucune route d'accueil).

Points à reprendre à l'étape 4 : le mapping Vich et le filtre Liip ne sont pas encore testés, faute d'entité. Les routes EasyAdmin sont importées, mais aucun contrôle d'accès `ROLE_ADMIN` n'existe encore : il faudra le poser avec le Dashboard.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Points ouverts ».

## Message de commit proposé

```
feat: installer les bundles (Vich, Liip, EasyAdmin 5, UX, Workflow, Foundry) et configurer les uploads produits
```
