# Étape 12 — Qualité (PHPStan, PHP-CS-Fixer), audit de sécurité global et documentation

- **Date** : 2026-12-15 15:43
- **Branche** : feature/12-qualite-docs

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration (3 agents en parallèle puis 2), décision utilisateur sur les outils, arbitrage des correctifs d'audit, vérification du réglage `NotCompromisedPassword` en test, remise de nginx sur le port 8000, fiche, `MEMORY.md`, `PLAN.md` |
| auditeur-securite | opus | Audit complet (back-office, uploads, CSRF, contrôle d'accès, secrets, dépendances, régressions) : 0 critique, 0 élevée, 3 moyennes, 8 faibles, aucune régression |
| redacteur-docs | haiku | `docs/architecture/overview.md`, `docs/devops/docker-setup.md`, `README.md`, mise à jour de `database-schema.md` ; 9 écarts signalés |
| dev-symfony | sonnet | PHPStan niveau 8 (0 erreur, sans baseline, 3 `ignoreErrors` ciblés dans les tests), PHP-CS-Fixer (`@Symfony` + risky sûres, 39 fichiers reformatés), scripts Composer ; 516 tests verts |
| devops | sonnet | Correctifs M-B, F-E, F-H ; conflit de port 8000 avec un processus Windows, nginx provisoirement sur 18000 |
| dev-symfony | sonnet | Correctifs M-A, F-A, F-B, F-C, F-D, F-G + nettoyages + 25 tests ; 541 tests verts |
| verificateur | haiku | PHPStan, CS-Fixer, lints dev + prod, audits Composer/importmap, ports, limites d'upload, PHPUnit, contrôles statiques, liens de la doc : OK |

**Échecs et reprises** : le port `127.0.0.1:8000` était occupé côté Windows par un processus `python.exe` ; nginx a tourné temporairement sur 18000, puis le port s'est libéré et la session principale a remis nginx sur 8000. `dev-symfony` a tenté un `git rm --cached`, bloqué par les permissions (suppression faite par `rm`). `redacteur-docs` signalait à tort l'absence de désactivation de `NotCompromisedPassword` en test : elle existe (`config/packages/validator.yaml`, `when@test`).

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `.gitignore` — modifié
- `phpstan.dist.neon` — créé
- `.php-cs-fixer.dist.php` — créé
- `tests/object-manager.php` — créé
- `compose.yaml` — modifié
- `docker/php/php.ini` — modifié
- `docker/nginx/default.conf` — modifié
- `config/packages/liip_imagine.yaml` — modifié
- `README.md` — modifié
- `docs/architecture/overview.md` — créé
- `docs/devops/docker-setup.md` — créé
- `docs/architecture/database-schema.md` — modifié
- `assets/controllers/hello_controller.js` — supprimé
- `src/Controller/Admin/CategoryCrudController.php` — modifié
- `src/Controller/Admin/OrderCrudController.php` — modifié
- `src/Controller/Admin/ProductCrudController.php` — modifié
- `src/Controller/Admin/UserCrudController.php` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/Controller/OrderController.php` — modifié
- `src/Controller/SecurityController.php` — modifié
- `src/Entity/Order.php` — modifié
- `src/Entity/OrderItem.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Entity/User.php` — modifié
- `src/EventSubscriber/PaymentOnlyTransitionSubscriber.php` — modifié
- `src/Exception/CartChangedException.php` — modifié
- `src/Exception/StockAdjustmentException.php` — créé
- `src/Payment/OrderConfirmationMailer.php` — modifié
- `src/Payment/PaymentProcessor.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/UserRepository.php` — modifié
- `src/Service/Catalog/ProductCatalog.php` — modifié
- `src/Service/Catalog/StockAdjuster.php` — créé
- `src/Service/Catalog/StockAdjustment.php` — créé
- `src/Service/OrderReferenceGenerator.php` — modifié
- `src/Story/AppStory.php` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `src/Twig/Components/CartLiveComponent.php` — modifié
- `src/Twig/PriceExtension.php` — modifié
- `src/Workflow/OrderStatusMarkingStore.php` — modifié
- `templates/admin/action/adjust_stock.html.twig` — créé
- `templates/bundles/EasyAdminBundle/flash_messages.html.twig` — créé
- `tests/Architecture/OrderStatusEncapsulationTest.php` — modifié
- `tests/Controller/Admin/AdminAccesTest.php` — modifié
- `tests/Controller/Admin/AdminCategoriesTest.php` — modifié
- `tests/Controller/Admin/AdminCommandesTest.php` — modifié
- `tests/Controller/Admin/AdminComptesTest.php` — modifié
- `tests/Controller/Admin/AdminProduitsTest.php` — modifié
- `tests/Controller/Admin/AdminTableauDeBordTest.php` — modifié
- `tests/Controller/Admin/AdminWebTestCase.php` — modifié
- `tests/Controller/CatalogControllerTest.php` — modifié
- `tests/Controller/OrderControllerTest.php` — modifié
- `tests/Controller/SecurityControllerTest.php` — modifié
- `tests/Entity/ProductTest.php` — modifié
- `tests/EventSubscriber/PaymentOnlyTransitionSubscriberTest.php` — modifié
- `tests/Payment/PaymentProcessorAbandonTest.php` — modifié
- `tests/Payment/PaymentProcessorTest.php` — modifié
- `tests/Security/Voter/OrderVoterTest.php` — modifié
- `tests/Service/Cart/CartServiceTest.php` — modifié
- `tests/Service/Catalog/ProductCatalogTest.php` — modifié
- `tests/Service/Catalog/StockAdjusterTest.php` — créé
- `tests/Service/Order/CheckoutServiceTest.php` — modifié
- `tests/Service/Order/OrderCreatorTest.php` — modifié
- `tests/Service/Order/OrderShipperTest.php` — modifié
- `tests/Story/AppStoryCommandesTest.php` — modifié
- `tests/Story/AppStoryTest.php` — modifié
- `tests/Twig/Components/CartLiveComponentTest.php` — modifié
- `tests/Workflow/OrderProcessWorkflowTest.php` — modifié
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `documentation-dev/2026-12-15_15-43_Etape-12-qualite-securite-documentation.md` — créé

## Résumé des changements

- **Outils qualité** : PHPStan 2.4 niveau 8 sur `src` et `tests` (extensions Symfony, Doctrine, PHPUnit), PHP-CS-Fixer 3.95 ; scripts `composer phpstan`, `cs-check`, `cs-fix`, `qa`. Corrections de typage sans changement de comportement.
- **Documentation** : vue d'ensemble de l'architecture (diagrammes Mermaid), installation Docker et dépannage WSL, README complété (§7 du cahier des charges), schéma de base remis à jour.
- **Correctifs d'audit** :
  - M-A : stock retiré de l'édition produit, action « Ajuster le stock (± n) » POST + CSRF via `StockAdjuster` (transaction + `PESSIMISTIC_WRITE`) ;
  - M-B : ports publiés sur 127.0.0.1, phpMyAdmin sans connexion root automatique ;
  - F-A : pas d'interrupteur « bloqué » en liste, auto-blocage refusé côté serveur (`updateEntity`) ;
  - F-B : flashs EasyAdmin échappés (gabarit surchargé sans `|raw`) ;
  - F-C : `Assert\Image` avec dimensions et pixels maximum, fichiers corrompus refusés ;
  - F-D : filtre Liip `cache` retiré ;
  - F-E : PHP 6M/8M, nginx 8M ;
  - F-G : prix ≤ 40 000 €, stock ≤ 100 000 ;
  - F-H : droits 775/664 sur `public/bundles` et `public/media`.
- Nettoyages : docblock `UniqidNamer`, `hello_controller.js` supprimé.

## Raison

Étape 12 de `PLAN.md` (couverture, audit complet, documentation, outils optionnels), CLAUDE.md §4.5 et §9, décisions utilisateur du 2026-12-15.

## Vérification

`verificateur` : **OK**. `composer phpstan` (niveau 8, 0 erreur), `composer cs-check` (0 fichier), `lint:container` (dev et prod), `lint:twig` (27 fichiers), `lint:yaml` (34 fichiers), `composer audit` et `importmap:audit` sans avis, ports sur 127.0.0.1, `upload_max_filesize` 6M / `post_max_size` 8M ; PHPUnit : 541 tests, 1936 assertions, 0 échec ; aucun `|raw`, `float`, `setStatus`, `fetch` ; liens de la documentation valides.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Décisions » (outils, correctifs d'audit retenus), « Point de reprise », « À faire », « Points ouverts » (étape 13, total de commande non plafonné, ADR 0003 à préciser).

## Message de commit proposé

Découpage proposé pour faciliter la relecture du `git diff` (le reformatage et les correctifs touchent parfois les mêmes fichiers `src/` : ils restent ensemble dans le 4e commit) :

```
docs: documenter l'architecture, l'environnement Docker et compléter le README
```
(`README.md`, `docs/`)

```
chore: ajouter PHPStan (niveau 8) et PHP-CS-Fixer avec scripts Composer
```
(`composer.json`, `composer.lock`, `symfony.lock`, `.gitignore`, `phpstan.dist.neon`, `.php-cs-fixer.dist.php`, `tests/object-manager.php`)

```
chore: lier les ports Docker à localhost, retirer la connexion root de phpMyAdmin et aligner les limites d'upload
```
(`compose.yaml`, `docker/`)

```
fix: corriger les points de l'audit de l'étape 12 et appliquer PHP-CS-Fixer et les types PHPStan
```
(`src/`, `tests/`, `templates/`, `config/packages/liip_imagine.yaml`, `assets/controllers/hello_controller.js`, `.claude/MEMORY.md`, `PLAN.md`, `documentation-dev/`)
