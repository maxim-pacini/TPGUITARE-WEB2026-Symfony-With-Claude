# Étape 4 — Modèle de données

- **Date** : 2026-12-14 14:13
- **Branche** : feature/04-install-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, recueil des décisions de l'utilisateur (catégorie, compte obligatoire, prénom/nom, référence lisible, catégorie obligatoire), consignation dans la mémoire, rédaction de la fiche |
| architecte | opus | Conception du schéma, `database-schema.md`, ADR 0001, plan d'implémentation, ajout de décisions dans la mémoire |
| architecte (reprise) | opus | Intégration des décisions de l'utilisateur : `firstName`/`lastName`, référence `CMD-AAAA-NNNNNN` par compteur annuel atomique |
| dev-symfony | sonnet | Enum, 7 entités, 4 repositories, exception, `OrderReferenceGenerator`, Vich sans suppression des fichiers ; mapping valide |
| migrations | sonnet | Migration initiale relue, appliquée, cycle `prev`/`migrate` testé, `schema:validate` OK |
| verificateur | haiku | Lints, `php -l`, `schema:validate`, `migrations:status`, PHPUnit, contrôles statiques : **OK** |

**Échecs et reprises** : `architecte` relancé une fois pour intégrer les réponses de l'utilisateur à ses points ouverts (pas un échec).

## Fichier(s) modifié(s)

- `docs/architecture/database-schema.md` — créé
- `docs/architecture/decisions/0001-modele-de-donnees.md` — créé
- `src/Enum/OrderStatus.php` — créé
- `src/Exception/InsufficientStockException.php` — créé
- `src/Entity/User.php` — créé
- `src/Entity/Category.php` — créé
- `src/Entity/Product.php` — créé
- `src/Entity/Order.php` — créé
- `src/Entity/OrderItem.php` — créé
- `src/Entity/OrderReferenceCounter.php` — créé
- `src/Repository/UserRepository.php` — créé
- `src/Repository/CategoryRepository.php` — créé
- `src/Repository/ProductRepository.php` — créé
- `src/Repository/OrderRepository.php` — créé
- `src/Service/OrderReferenceGenerator.php` — créé
- `migrations/Version20261214131219.php` — créé
- `config/packages/vich_uploader.yaml` — modifié (`delete_on_update` et `delete_on_remove` à `false`)
- `composer.json` — modifié (`symfony/uid` et `symfony/clock` déclarés explicitement)
- `composer.lock` — modifié
- `PLAN.md` — modifié (cases de l'étape 4 cochées)
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-14_14-13_Etape-4-modele-de-donnees.md` — créé

## Résumé des changements

- Entités : `User` (table `app_user`, email unique, prénom, nom), `Category` (nom et slug uniques), `Product` (Vich, prix et stock en `INT UNSIGNED`, catégorie obligatoire), `Order` (table `customer_order`, référence unique, statut `OrderStatus` sans setter, total en centimes), `OrderItem` (snapshot immuable en propriétés `readonly`, créé uniquement par `Order::addItem()`), `OrderReferenceCounter`.
- UUIDv7 générés dans le constructeur, stockés en `BINARY(16)` : MariaDB 11.4 n'a pas de type UUID natif utilisable par DBAL.
- Clés étrangères : catégorie et client en `RESTRICT`, lignes de commande `CASCADE` avec la commande, produit `SET NULL`.
- `OrderReferenceGenerator` attribue les références `CMD-AAAA-NNNNNN` par un compteur annuel atomique, à appeler dans la transaction de création de la commande.
- Les images ne sont plus supprimées par Vich, pour que l'image d'une ligne de commande reste affichable.
- La migration crée aussi `messenger_messages` (transport Doctrine de Messenger fourni par `--webapp`).

## Raison

Étape 4 de `PLAN.md` : poser le modèle de données conforme à CLAUDE.md §4.1 et §4.3, et aux décisions de l'utilisateur du 2026-12-14, avant les fixtures (étape 5).

## Vérification

Verdict de `verificateur` : **OK**. Conteneur, Twig et YAML valides. `php -l` OK sur 17 fichiers. `doctrine:schema:validate` : mapping et synchronisation OK. 1 migration exécutée. PHPUnit affiche « No tests executed » (attendu). `strict_types` partout. Aucun `float` ni `setStatus(` dans `src/`.

Restent à faire : tests unitaires des entités et du générateur (agent `testeur`), `security.yaml` encore sur `users_in_memory`, marking store du workflow à l'étape 9.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions » (par `architecte` et la session principale), « Points ouverts ».

## Message de commit proposé

```
feat: ajouter le modèle de données (User, Category, Product, Order, OrderItem), la référence de commande et la migration initiale
```
