# Schéma de la base de données

Modèle de données de la boutique de guitares (étape 4 de `PLAN.md`). Base : **MariaDB 11.4**, Doctrine ORM 3.8 / DBAL 4.6, mapping par attributs PHP.
Décisions structurantes : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md), [ADR 0002 — Caractéristiques propres aux guitares](decisions/0002-caracteristiques-guitares.md).

> Ce document décrit le schéma **en place** : entités et trois migrations (`Version20261214131219`, `Version20261214134127`, `Version20261214150256`). Vérifié le 2026-12-15 : `doctrine:schema:validate` ne signale aucune différence entre le mapping et la base `app`, et `doctrine:migrations:status` indique la dernière migration sur `app` comme sur `app_test`. Toute évolution du schéma (entité ou migration) met ce fichier à jour.

## Vue d'ensemble

| Entité | Table | Identifiant | Rôle |
| --- | --- | --- | --- |
| `User` | `app_user` | UUIDv7 | Compte client ou administrateur |
| `Category` | `category` | entier auto-incrémenté | Classement des produits (électrique, acoustique, classique, basse, accessoires…) |
| `Product` | `product` | UUIDv7 | Guitare ou accessoire vendu, avec stock et image |
| `Order` | `customer_order` | UUIDv7 | Commande d'un client, pilotée par le workflow `order_process` |
| `OrderItem` | `order_item` | entier auto-incrémenté | Ligne de commande figée (snapshot) |
| `OrderReferenceCounter` | `order_reference_counter` | année (`SMALLINT UNSIGNED`) | Compteur annuel des références de commande (technique, jamais exposé) |
| `OrderStatus` | — (enum PHP) | — | Statut de commande, `BackedEnum` de type `string` |
| `ProductCondition` | — (enum PHP) | — | État d'un produit (neuf, occasion, vintage), `BackedEnum` de type `string` |

Noms de tables explicites (`#[ORM\Table(name: ...)]`) au singulier : `order` et `user` sont des mots réservés ou ambigus en SQL, d'où `customer_order` et `app_user`.

Tables techniques hors entités : `doctrine_migration_versions` (suivi des migrations) et `messenger_messages` (transport Doctrine de Messenger, créée par la migration initiale). Les emails de confirmation ne passent pas par Messenger : ils partent de façon synchrone après le commit (`App\Payment\OrderConfirmationMailer`).

### Types SQL obtenus sous MariaDB 11.4

- **`uuid`** (type Doctrine `Symfony\Bridge\Doctrine\Types\UuidType`) : DBAL 4.6 sélectionne `MariaDB1010Platform` pour la version 11.4 (le type natif `UUID` n'est utilisé qu'à partir de MariaDB 11.7). La colonne est donc **`BINARY(16)`**. Conséquence : en DQL / QueryBuilder, passer le type du paramètre (`->setParameter('id', $uuid, UuidType::NAME)`) ; `find($uuid)` et `findOneBy(['id' => $uuid])` fonctionnent directement.
- **Montants et quantités** : `INT UNSIGNED` (type Doctrine `integer`, option `unsigned: true`). Plafond : 4 294 967 295 centimes, soit environ 42,9 millions d'euros, largement suffisant même pour des instruments de collection.
- **Dates** : `datetime_immutable` → `DATETIME` (`\DateTimeImmutable` côté PHP).
- **Enum** : `OrderStatus` et `ProductCondition` stockés en `VARCHAR(20)` via `enumType`.
- **Booléen** : type Doctrine `boolean` → `TINYINT(1)`.
- **Petits entiers** (année, nombre de cordes) : `smallint` unsigned → `SMALLINT UNSIGNED`.
- **Mots réservés** : Doctrine ORM 3 ne protège pas les identifiants ; une propriété dont le nom est un mot réservé MariaDB reçoit un nom de colonne explicite (`Product::$condition` → `product_condition`).

## Entités

### `User` (table `app_user`)

Implémente `UserInterface` et `PasswordAuthenticatedUserInterface`.

| Champ | Type PHP | Doctrine / SQL | Nullable | Contraintes |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` / `BINARY(16)` | non | PK, UUIDv7 généré dans le constructeur |
| `email` | `string` | `string(180)` / `VARCHAR(180)` | non | **unique** (`uniq_user_email`), `NotBlank`, `Email`, `Length(max: 180)`, normalisé en minuscules ; `UniqueEntity('email')` |
| `firstName` | `string` | `string(100)` / `VARCHAR(100)` | non | `NotBlank`, `Length(max: 100)` (décision utilisateur 2026-12-14) |
| `lastName` | `string` | `string(100)` / `VARCHAR(100)` | non | `NotBlank`, `Length(max: 100)` (décision utilisateur 2026-12-14) |
| `roles` | `list<string>` | `json` / `JSON` (LONGTEXT + CHECK sous MariaDB) | non | `ROLE_USER` toujours ajouté par `getRoles()` |
| `password` | `string` | `string(255)` / `VARCHAR(255)` | non | hash uniquement (jamais le mot de passe en clair) |
| `isBlocked` | `bool` | `boolean` / `TINYINT` (colonne `is_blocked`) | non | défaut `false` (PHP et `DEFAULT 0` en SQL) ; accesseurs `isBlocked()` / `setIsBlocked()` ; un compte bloqué est refusé à la connexion par `App\Security\UserChecker` (migration `Version20261214150256`) |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` / `DATETIME` | non | fixé dans le constructeur |

Pas de relation inverse vers `Order` (les commandes d'un client se lisent via `OrderRepository`). `getFullName()` renvoie « Prénom Nom » (email de confirmation, EasyAdmin). Un compte est **obligatoire pour commander** (décision utilisateur 2026-12-14). Le blocage se gère dans EasyAdmin (case « Bloqué », seul champ modifiable d'un compte).

### `Category` (table `category`)

| Champ | Type PHP | Doctrine / SQL | Nullable | Contraintes |
| --- | --- | --- | --- | --- |
| `id` | `?int` | `integer` / `INT` AUTO_INCREMENT | non | PK, jamais exposée en URL publique |
| `name` | `string` | `string(100)` / `VARCHAR(100)` | non | **unique** (`uniq_category_name`), `NotBlank`, `Length(max: 100)` ; `UniqueEntity('name')` |
| `slug` | `string` | `string(120)` / `VARCHAR(120)` | non | **unique** (`uniq_category_slug`), `NotBlank`, `Length(max: 120)`, `Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')` ; `UniqueEntity('slug')` |

Le slug sert d'identifiant public (`/categorie/{slug}`). Dans EasyAdmin, il est saisi à la main dans un `TextField` (`CategoryCrudController`) : aucun pré-remplissage à partir du nom. Relation unidirectionnelle : pas de collection `products` sur `Category`.

### `Product` (table `product`)

Classe annotée `#[Vich\Uploadable]` (`Vich\UploaderBundle\Mapping\Attribute`).

| Champ | Type PHP | Doctrine / SQL | Nullable | Contraintes |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` / `BINARY(16)` | non | PK, UUIDv7 généré dans le constructeur |
| `name` | `string` | `string(255)` / `VARCHAR(255)` | non | `NotBlank`, `Length(max: 255)` |
| `description` | `?string` | `text` / `LONGTEXT` | oui | — |
| `priceInCents` | `int` | `integer` unsigned / `INT UNSIGNED` | non | `Positive` (prix en centimes, TTC) |
| `stock` | `int` | `integer` unsigned / `INT UNSIGNED` | non | `PositiveOrZero`, défaut `0` ; `UNSIGNED` = garde-fou SQL contre un stock négatif |
| `category` | `Category` | ManyToOne → `category.id` | non | `NotNull`, **ON DELETE RESTRICT** |
| `brand` | `?string` | `string(100)` / `VARCHAR(100)` | oui | `Length(max: 100)` ; le setter applique `trim()` et convertit `''` en `null` ; index `idx_product_brand` (ADR 0002) |
| `manufactureYear` | `?int` | `smallint` unsigned / `SMALLINT UNSIGNED` (colonne `manufacture_year`) | oui | `Range(min: 1800)` ; borne haute = année courante et **obligatoire si `condition` vaut `Vintage`**, vérifiées par la méthode `#[Assert\Callback]` `validateManufactureYear()` (violations sur `manufactureYear`) |
| `condition` | `ProductCondition` | `string(20)` + `enumType` / `VARCHAR(20)` (colonne **`product_condition`**, `CONDITION` étant réservé) | non | défaut `ProductCondition::New` en PHP et `DEFAULT 'new'` en SQL |
| `leftHanded` | `bool` | `boolean` / `TINYINT(1)` (colonne `left_handed`) | non | défaut `false` (PHP) et `DEFAULT 0` (SQL) ; accesseurs `isLeftHanded()` / `setLeftHanded()` |
| `stringCount` | `?int` | `smallint` unsigned / `SMALLINT UNSIGNED` (colonne `string_count`) | oui | `Range(min: 4, max: 12)` |
| `imageFilename` | `?string` | `string(255)` / `VARCHAR(255)` | oui | nom de fichier généré par Vich (`Vich\UploaderBundle\Naming\UniqidNamer`, mapping `products` dans `config/packages/vich_uploader.yaml`), jamais de BLOB |
| `imageFile` | `?File` | **non mappé** | oui | `#[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]`, `Image(maxSize: '5M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])` |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` / `DATETIME` | non | fixé dans le constructeur |
| `updatedAt` | `\DateTimeImmutable` | `datetime_immutable` / `DATETIME` | non | mis à jour par `setImageFile()` (exigé par Vich pour déclencher le flush) et par `#[ORM\PreUpdate]` |

Index : clé étrangère `category_id` (index créé automatiquement) et `idx_product_brand` sur `brand` (`#[ORM\Index(name: 'idx_product_brand', columns: ['brand'])]`). Pas d'index sur l'état, le drapeau gaucher, l'année ni le nombre de cordes (cardinalité trop faible ou plage peu sélective, voir ADR 0002).

Caractéristiques propres aux guitares (`brand`, `manufactureYear`, `condition`, `leftHanded`, `stringCount`) : toutes facultatives sauf l'état, qui a une valeur par défaut. Un produit **vintage doit avoir une année** de fabrication (décision utilisateur du 2026-12-14). **Aucune règle liée à la catégorie** : pour un accessoire, on laisse l'année et le nombre de cordes vides et `leftHanded` à `false` (ADR 0002, décision 7). Le constructeur de `Product` est inchangé. Ces champs **ne sont pas copiés** dans le snapshot `OrderItem`.

### `Order` (table `customer_order`)

| Champ | Type PHP | Doctrine / SQL | Nullable | Contraintes |
| --- | --- | --- | --- | --- |
| `id` | `Uuid` | `uuid` / `BINARY(16)` | non | PK, UUIDv7 généré dans le constructeur |
| `reference` | `string` | `string(20)` / `VARCHAR(20)` | non | **unique** (`uniq_order_reference`), format `CMD-AAAA-NNNNNN` (produit par `App\Service\OrderReferenceGenerator`, sans contrainte de validation Symfony sur l'entité), fixée dans le constructeur, sans setter ; affichée au client, dans l'email et dans EasyAdmin |
| `customer` | `User` | ManyToOne → `app_user.id` | non | **ON DELETE RESTRICT** (l'historique des commandes est conservé) |
| `status` | `OrderStatus` | `string(20)` + `enumType` / `VARCHAR(20)` | non | valeur initiale `OrderStatus::Cart` ; **aucun setter** : modifié uniquement par le marking store du workflow `order_process` ; index `idx_order_status` |
| `totalInCents` | `int` | `integer` unsigned / `INT UNSIGNED` | non | somme figée des lignes, recalculée par `addItem()` uniquement |
| `items` | `Collection<int, OrderItem>` | OneToMany (`mappedBy: 'order'`) | — | `cascade: ['persist']`, `orphanRemoval: true`, tri `id ASC` |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` / `DATETIME` | non | fixé dans le constructeur ; index `idx_order_created_at` |
| `updatedAt` | `\DateTimeImmutable` | `datetime_immutable` / `DATETIME` | non | `#[ORM\PreUpdate]` (trace chaque transition) |

Pas d'adresse de livraison, de frais de port ni de détail de TVA : le cahier des charges ne les demande pas (expédition hors périmètre). Le total est donc la somme des lignes, prix TTC.

### `OrderItem` (table `order_item`) — snapshot immuable

| Champ | Type PHP | Doctrine / SQL | Nullable | Contraintes |
| --- | --- | --- | --- | --- |
| `id` | `?int` | `integer` / `INT` AUTO_INCREMENT | non | PK interne, jamais exposée |
| `order` | `Order` | ManyToOne → `customer_order.id` (`inversedBy: 'items'`) | non | **ON DELETE CASCADE** |
| `product` | `?Product` | ManyToOne → `product.id` | **oui** | **ON DELETE SET NULL** (lien de traçabilité, nécessaire pour décrémenter le stock) |
| `productName` | `string` | `string(255)` / `VARCHAR(255)` | non | copie de `Product::name` à l'achat |
| `productImage` | `?string` | `string(255)` / `VARCHAR(255)` | oui | copie de `Product::imageFilename` à l'achat |
| `unitPriceInCents` | `int` | `integer` unsigned / `INT UNSIGNED` | non | copie de `Product::priceInCents` à l'achat |
| `quantity` | `int` | `integer` unsigned / `INT UNSIGNED` | non | `>= 1`, vérifié dans le constructeur |

Contrainte d'unicité `uniq_order_item_order_product` sur (`order_id`, `product_id`) : un produit n'apparaît qu'une fois par commande (les `NULL` issus d'un produit supprimé ne sont pas concernés). Le total de ligne (`unitPriceInCents × quantity`) est calculé, pas stocké.

Toutes les propriétés sont fixées dans le constructeur, sans setter. `productName`, `productImage`, `unitPriceInCents` et `quantity` sont `private readonly`.

### `OrderReferenceCounter` (table `order_reference_counter`) — technique

Entité mappée (pour que `make:migration` ne propose jamais de supprimer la table), mais jamais manipulée par l'ORM en écriture : seul le service `App\Service\OrderReferenceGenerator` l'incrémente, en SQL natif atomique.

| Champ | Type PHP | Doctrine / SQL | Nullable | Contraintes |
| --- | --- | --- | --- | --- |
| `year` | `int` | `smallint` unsigned / `SMALLINT UNSIGNED` | non | PK (pas de génération), ex. `2026` |
| `lastValue` | `int` | `integer` unsigned / `INT UNSIGNED` | non | dernier numéro attribué pour l'année |

Attribution d'une référence (dans la transaction de création de la commande) :

```sql
INSERT INTO order_reference_counter (year, last_value) VALUES (:year, LAST_INSERT_ID(1))
ON DUPLICATE KEY UPDATE last_value = LAST_INSERT_ID(last_value + 1);
SELECT LAST_INSERT_ID();
```

L'instruction est atomique (verrou de ligne InnoDB tenu jusqu'au `COMMIT`) et `LAST_INSERT_ID()` est propre à la connexion : deux commandes simultanées ne peuvent pas obtenir le même numéro. Si la transaction est annulée, l'incrément l'est aussi (pas de trou). La numérotation repart à 1 chaque année ; la référence est formatée `sprintf('CMD-%d-%06d', $year, $n)`.

### Enum `App\Enum\OrderStatus`

`enum OrderStatus: string` — `Cart = 'cart'`, `PendingPayment = 'pending_payment'`, `Paid = 'paid'`, `Shipped = 'shipped'`, `Cancelled = 'cancelled'`, `Refunded = 'refunded'`. Les valeurs sont exactement les noms des places du workflow `order_process`. Une méthode `label(): string` fournit le libellé français (affichage front et EasyAdmin).

### Enum `App\Enum\ProductCondition`

`enum ProductCondition: string` — `New = 'new'`, `Used = 'used'`, `Vintage = 'vintage'`. Méthode `label(): string` : « Neuf », « Occasion », « Vintage » (libellés français en dur, comme `OrderStatus`, à passer en clés de traduction à l'étape de traduction).

## Relations

| Relation | Cardinalité | Côté propriétaire | Suppression |
| --- | --- | --- | --- |
| `Product.category` → `Category` | N:1, obligatoire | `Product` | RESTRICT : impossible de supprimer une catégorie qui contient des produits |
| `Order.customer` → `User` | N:1, obligatoire | `Order` | RESTRICT : impossible de supprimer un utilisateur qui a des commandes |
| `Order.items` ↔ `OrderItem.order` | 1:N, bidirectionnelle | `OrderItem` | CASCADE en base + `cascade: persist` / `orphanRemoval` côté ORM |
| `OrderItem.product` → `Product` | N:1, facultative | `OrderItem` | SET NULL : la ligne survit à la suppression du produit grâce au snapshot |

## Diagramme

```mermaid
erDiagram
    app_user ||--o{ customer_order : "passe"
    customer_order ||--|{ order_item : "contient"
    product |o--o{ order_item : "référencé par (SET NULL)"
    category ||--o{ product : "classe"

    app_user {
        BINARY16 id PK "UUIDv7"
        VARCHAR180 email UK
        VARCHAR100 first_name
        VARCHAR100 last_name
        JSON roles
        VARCHAR255 password
        TINYINT1 is_blocked "défaut 0"
        DATETIME created_at
    }
    category {
        INT id PK "auto-incrément"
        VARCHAR100 name UK
        VARCHAR120 slug UK
    }
    product {
        BINARY16 id PK "UUIDv7"
        INT category_id FK
        VARCHAR255 name
        LONGTEXT description "nullable"
        INT_UNSIGNED price_in_cents
        INT_UNSIGNED stock
        VARCHAR100 brand "nullable, indexé"
        SMALLINT_UNSIGNED manufacture_year "nullable"
        VARCHAR20 product_condition "ProductCondition, défaut new"
        TINYINT1 left_handed "défaut 0"
        SMALLINT_UNSIGNED string_count "nullable"
        VARCHAR255 image_filename "nullable"
        DATETIME created_at
        DATETIME updated_at
    }
    customer_order {
        BINARY16 id PK "UUIDv7"
        VARCHAR20 reference UK "CMD-AAAA-NNNNNN"
        BINARY16 customer_id FK
        VARCHAR20 status "OrderStatus"
        INT_UNSIGNED total_in_cents
        DATETIME created_at
        DATETIME updated_at
    }
    order_item {
        INT id PK "auto-incrément"
        BINARY16 order_id FK
        BINARY16 product_id FK "nullable"
        VARCHAR255 product_name
        VARCHAR255 product_image "nullable"
        INT_UNSIGNED unit_price_in_cents
        INT_UNSIGNED quantity
    }
    order_reference_counter {
        SMALLINT_UNSIGNED year PK
        INT_UNSIGNED last_value
    }
```

`order_reference_counter` n'a aucune relation : c'est un compteur technique.

## Justification des choix

- **UUIDv7 pour `User`, `Product`, `Order`** (imposé) : identifiants non devinables dans les URL, triables chronologiquement (meilleure localité d'index que l'UUIDv4). Générés dans le constructeur (`Uuid::v7()`) plutôt que par un générateur Doctrine : l'identifiant existe avant le `flush`, ce qui simplifie le panier en session et les tests unitaires.
- **Entier auto-incrémenté pour `Category` et `OrderItem`** : ces identifiants ne sortent jamais du système. La catégorie est exposée par son **slug** (lisible, utile au référencement), la ligne de commande n'est accessible qu'à travers sa commande. Le back-office, qui affiche les identifiants, est réservé à `ROLE_ADMIN`.
- **Centimes en `INT UNSIGNED`** (imposé) : aucun arrondi binaire, et la base refuse en mode strict une valeur négative (prix, stock, quantité).
- **Snapshot `OrderItem`** (imposé) : la commande reste exacte même si le produit change de nom, de prix, d'image ou disparaît. Le lien `product` est conservé (nullable, SET NULL) parce que le subscriber de paiement en a besoin pour décrémenter le stock.
- **Fichiers d'image conservés** : `productImage` référence un fichier de `public/uploads/products/`. Pour que le snapshot reste affichable, le mapping Vich `products` passe à `delete_on_update: false` et `delete_on_remove: false` (voir ADR 0001).
- **Statut sans setter** : le workflow `order_process` écrit le statut via un marking store dédié (voir ADR 0001) ; le code métier n'a aucun moyen de faire `setStatus()`.
- **Référence lisible `CMD-AAAA-NNNNNN`** (décision utilisateur) : l'UUID reste l'identifiant d'URL ; la référence sert au dialogue humain (client, email, back-office). Elle est attribuée **à la création de la commande**, dans la même transaction que les lignes, par un compteur annuel atomique (voir ADR 0001, décision 9). La colonne reste ainsi `NOT NULL` et unique dès l'insertion.
- **Caractéristiques des guitares en colonnes simples** (ADR 0002) : la marque reste un texte (pas d'entité `Brand` : aucun comportement propre, saisie plus simple, liste des marques obtenue par `DISTINCT`) ; l'état est un enum obligatoire défaut « neuf », valable aussi pour les accessoires ; année, nombre de cordes et marque sont facultatifs (l'année devient obligatoire pour un produit vintage), gaucher vaut `false` par défaut. Pas de règle par catégorie (fragile car les catégories sont éditables, et fausse pour un jeu de cordes). Pas de copie dans `OrderItem` : ces champs sont descriptifs, le nom copié suffit à identifier l'instrument vendu.
- **Migration sur base non vide** : colonnes nullables ou dotées d'une valeur par défaut SQL, donc `ALTER TABLE product ADD ...` réussit sur les produits existants (`product_condition = 'new'`, `left_handed = 0`, le reste à `NULL`).
- **Total stocké** : figé à la création, il évite de recalculer les sommes dans les listes (EasyAdmin, historique client) et reste cohérent par construction (seul `addItem()` le modifie, et seulement à l'état `cart`).
