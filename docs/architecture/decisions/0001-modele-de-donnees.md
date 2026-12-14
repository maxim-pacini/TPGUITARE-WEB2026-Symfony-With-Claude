# 0001 — Modèle de données

- **Date :** 2026-12-14
- **Statut :** acceptée
- **Étape :** 4 de `PLAN.md`
- **Détail du schéma :** [database-schema.md](../database-schema.md)

## Contexte

La boutique vend des guitares et du matériel pour guitare. Le cahier des charges et `CLAUDE.md` (§4.1, §4.3) imposent : UUIDv7 pour `Product`, `Order` et `User` ; montants en centimes `int` (jamais `float`) ; `imageFilename` en `VARCHAR(255)` ; `OrderItem` en snapshot immuable ; statut porté par `App\Enum\OrderStatus` ; changement de statut **uniquement** par les transitions du `state_machine` `order_process`. L'utilisateur a décidé d'une entité `Category` (nom, slug) reliée en ManyToOne à `Product` et gérée dans EasyAdmin.

Contraintes techniques constatées : MariaDB 11.4 avec DBAL 4.6 (plateforme `MariaDB1010Platform`, donc UUID stockés en `BINARY(16)`) ; VichUploaderBundle 3.0 avec le mapping `products` configuré en `delete_on_update: true` et `delete_on_remove: true` ; `MethodMarkingStore` de Symfony 7.4 qui exige une méthode `setStatus()` publique ou une propriété publique.

## Décisions

1. **Identifiants.** UUIDv7 (`Uuid::v7()` dans le constructeur, type Doctrine `uuid`) pour `User`, `Product`, `Order`. Entier auto-incrémenté pour `Category` (exposée publiquement par son **slug** unique, jamais par son id) et pour `OrderItem` (accessible uniquement via sa commande).
2. **Montants et quantités** en `int`, colonnes `INT UNSIGNED` : `Product::priceInCents`, `Product::stock`, `Order::totalInCents`, `OrderItem::unitPriceInCents`, `OrderItem::quantity`. Prix TTC, ni TVA détaillée ni frais de port (non demandés).
3. **Snapshot `OrderItem`.** Construit uniquement par `Order::addItem(Product, int)`, qui copie nom, nom de fichier d'image et prix. Aucun setter ; propriétés copiées en `private readonly`. Le lien `product` est gardé, **nullable avec `ON DELETE SET NULL`**, car le subscriber de `workflow.order_process.completed.pay` en a besoin pour décrémenter le stock ; la ligne survit à la suppression du produit.
4. **Conservation des images.** Le mapping Vich `products` passe à `delete_on_update: false` et `delete_on_remove: false` : un fichier référencé par un `OrderItem::productImage` ne doit jamais disparaître. Les fichiers orphelins sont acceptés (un nettoyage par commande pourra venir plus tard).
5. **`Category`.** `name` (unique) et `slug` (unique, format `kebab-case`), relation unidirectionnelle `Product.category` obligatoire, `ON DELETE RESTRICT`.
6. **Statut et marking store.** `Order::$status` est une propriété privée typée `OrderStatus` (colonne `VARCHAR(20)` avec `enumType`), initialisée à `OrderStatus::Cart`, avec un **getter seul**. Le workflow `order_process` (étape 9) utilisera un marking store dédié `App\Workflow\OrderStatusMarkingStore` (implémente `MarkingStoreInterface`, déclaré par `marking_store: { service: App\Workflow\OrderStatusMarkingStore }`) qui écrit la propriété privée via une closure liée à la portée de `Order` (`\Closure::bind(..., null, Order::class)`). Ainsi, la seule voie d'écriture du statut est `WorkflowInterface::apply()`.
7. **Suppressions.** `Order.customer` en `ON DELETE RESTRICT` (historique conservé), `OrderItem.order` en `ON DELETE CASCADE` avec `cascade: ['persist']` et `orphanRemoval: true`.
8. **Total de commande stocké** (`totalInCents`), recalculé par `addItem()` uniquement, et seulement tant que la commande est à l'état `cart`.
9. **Référence de commande lisible** (décision utilisateur du 2026-12-14) : colonne `Order::reference` `VARCHAR(20)` `NOT NULL` unique, format `CMD-AAAA-NNNNNN`, numérotation qui repart à 1 chaque année. L'UUID reste l'identifiant d'URL.
   - **Génération** : table compteur `order_reference_counter` (`year` PK, `last_value`), mappée par l'entité technique `OrderReferenceCounter`, incrémentée par le service `App\Service\OrderReferenceGenerator` en une instruction atomique : `INSERT ... VALUES (:year, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE last_value = LAST_INSERT_ID(last_value + 1)` suivie de `SELECT LAST_INSERT_ID()`. Le verrou de ligne InnoDB sérialise les attributions concurrentes, `LAST_INSERT_ID()` est propre à la connexion, et un `ROLLBACK` annule l'incrément.
   - **Moment** : à la **création** de la commande (état `cart`), dans la même transaction que les lignes. La commande n'existe en `cart` que le temps de cette transaction (le panier vit en session) : attribuer au passage à `pending_payment` n'apporterait rien et obligerait à rendre la colonne nullable. La référence est passée au constructeur d'`Order` et n'a pas de setter.
10. **Décisions utilisateur du 2026-12-14** : compte obligatoire pour commander (`Order.customer` non nullable) ; `User::firstName` et `User::lastName` obligatoires ; catégorie obligatoire sur `Product` ; prix TTC sans TVA détaillée ni frais de port ; pas d'adresse de livraison ; nettoyage des images orphelines reporté ; noms des transitions fixés à l'étape 9.

## Alternatives écartées

- **UUIDv7 pour `Category`** : uniformité, mais aucun gain de sécurité puisque l'URL publique utilise le slug ; clé étrangère plus lourde sur `product`. **Slug comme clé primaire** : un renommage casserait les clés étrangères.
- **Générateur Doctrine `doctrine.uuid_generator`** : l'identifiant n'existerait qu'après le `flush`, ce qui complique le panier et les tests.
- **`setStatus()` public appelé par `MethodMarkingStore`** (même marqué `@internal`) : contredit la règle « jamais de `setStatus()` » ; n'importe quel code pourrait contourner le workflow. **Propriété `public private(set)`** : `MethodMarkingStore` la voit publique mais ne peut pas l'écrire depuis l'extérieur de la classe (erreur à l'exécution). **`ReflectionProperty::setValue()`** : équivalent à la closure liée, mais moins lisible.
- **`OrderItem.product` non nullable** : interdirait de supprimer un produit déjà vendu. **Pas de lien du tout** : le stock ne pourrait plus être décrémenté de façon fiable.
- **Copier l'image dans un dossier d'archive à chaque commande** : duplication de fichiers et complexité sans bénéfice pour un bac à sable.
- **Total recalculé à la volée** : requêtes d'agrégat dans chaque liste ; le total stocké reste cohérent car une seule méthode le modifie.
- **Référence calculée par `MAX(reference) + 1` ou `COUNT(*) + 1`** : deux transactions concurrentes lisent la même valeur, d'où des doublons (rejet par l'index unique et donc des commandes en échec). **`SEQUENCE` MariaDB** : atomique, mais non transactionnelle (trous à chaque rollback), sans remise à zéro annuelle simple, et ignorée par le schéma Doctrine (absente d'une base créée par `schema:create`). **Référence dérivée de l'UUID ou aléatoire** : pas de numérotation lisible et risque de collision. **Attribution au passage à `pending_payment`** : colonne nullable sans bénéfice (voir décision 9).
- **Drapeau « produit actif » / suppression logique** : non demandé ; `ON DELETE SET NULL` suffit pour préserver l'historique.

## Conséquences

- Les requêtes DQL sur un UUID doivent typer le paramètre (`UuidType::NAME`) : la colonne est `BINARY(16)`.
- Le subscriber de paiement (étape 10) doit traiter le cas d'une ligne dont `product` vaut `null` (produit supprimé entre la commande et le paiement) et le cas d'un stock insuffisant.
- EasyAdmin (étape 11) : la suppression d'une catégorie non vide ou d'un utilisateur ayant des commandes échoue (RESTRICT) ; il faudra désactiver l'action ou afficher un message clair. Le CRUD `Order` reste en lecture seule (pas de setter).
- Les fixtures (étape 5) doivent créer les commandes dans un état autre que `cart` en appliquant les transitions du workflow, pas en forçant la propriété.
- La création d'une commande (étape 9) et les fixtures (étape 5) doivent obtenir la référence via `OrderReferenceGenerator` **dans une transaction** ; le verrou sur la ligne de l'année est tenu jusqu'au `COMMIT`, d'où des transactions de checkout courtes. Les tests qui créent des commandes doivent utiliser une base issue des migrations (ou un schéma complet), puisque la table compteur est nécessaire.
- `public/uploads/products/` grossit avec les anciennes images (acceptable en sandbox).
