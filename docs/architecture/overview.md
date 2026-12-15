# Architecture de la boutique

Vue d'ensemble de l'application : couches, parcours d'achat, règles métier, sécurité, back-office et tests. Le schéma de données est détaillé dans [database-schema.md](database-schema.md). Les décisions structurantes sont dans les ADR :

- [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md) (UUIDv7, centimes, snapshot, référence de commande) ;
- [ADR 0002 — Caractéristiques propres aux guitares](decisions/0002-caracteristiques-guitares.md) ;
- [ADR 0003 — Workflow `order_process` et création de la commande](decisions/0003-workflow-commande.md).

Stack : Symfony 7.4 LTS (`--webapp`), PHP 8.5, Doctrine ORM 3.8, MariaDB 11.4, Twig, AssetMapper / ImportMap (aucun Node.js), Symfony UX (Live Components, Turbo), EasyAdmin 5, VichUploaderBundle, LiipImagineBundle, `symfony/workflow`, `symfony/rate-limiter`, `symfony/lock`.

## 1. Couches

| Couche | Emplacement | Rôle |
| --- | --- | --- |
| Contrôleurs (maigres) | `src/Controller/` | Routage, validation des entrées (`#[MapEntity]`, `#[MapQueryString]`), contrôle d'accès (`#[IsGranted]`), appel d'un service, redirection. Pas de requête complexe. |
| Services métier | `src/Service/` | Panier (`Cart/CartService`), catalogue (`Catalog/ProductCatalog`), création et expédition de commande (`Order/OrderCreator`, `Order/CheckoutService`, `Order/OrderShipper`), inscription (`Security/UserRegistration`), référence de commande (`OrderReferenceGenerator`). |
| DTO | `src/Dto/` | `readonly` ou validés par attributs : `CatalogQuery` (filtre et page du catalogue), `RegistrationData` (inscription, mot de passe de 12 caractères minimum). |
| Repositories | `src/Repository/` | Requêtes Doctrine : `ProductRepository::paginateCatalog()`, `findByUuids()`, `OrderRepository::findByCustomer()`, etc. |
| Entités et enums | `src/Entity/`, `src/Enum/` | `User`, `Category`, `Product`, `Order`, `OrderItem`, `OrderReferenceCounter` ; `OrderStatus` et `ProductCondition` (`BackedEnum`). |
| Workflow | `src/Workflow/`, `config/packages/workflow.yaml` | `OrderStatusMarkingStore` : seul point d'écriture du statut de commande. |
| Passerelle de paiement | `src/Payment/` | `PaymentGatewayInterface` (seule frontière avec le prestataire), `FakePaymentGateway`, `PaymentProcessor`, `ProductStockLocker`, `OrderConfirmationMailer`. |
| Abonnés d'événements | `src/EventSubscriber/` | Réactions aux transitions du workflow et au login. |
| Sécurité | `src/Security/` | `UserChecker` (compte bloqué), `Voter/OrderVoter` (accès à une commande). |
| Composants Live | `src/Twig/Components/`, `templates/components/` | Panier et bouton d'ajout, sans JavaScript de requête maison. |
| Back-office | `src/Controller/Admin/` | Dashboard et CRUD EasyAdmin, réservés à `ROLE_ADMIN`. |
| Exceptions métier | `src/Exception/` | Erreurs attendues (panier modifié, stock insuffisant, paiement refusé, etc.) traduites en messages flash. |

### Arborescence de `src/`

```text
src/
├── Controller/
│   ├── CatalogController.php      # accueil, catégorie (slug), fiche produit (UUID)
│   ├── CartController.php         # page du panier (/panier)
│   ├── OrderController.php        # création, détail, annulation, « Mes commandes »
│   ├── PaymentController.php      # lance le paiement (/commande/{id}/payer)
│   ├── FakePaymentController.php  # écran factice : Succès, Échec, Abandon
│   ├── SecurityController.php     # connexion, déconnexion, inscription
│   └── Admin/                     # Dashboard et CRUD EasyAdmin (Product, Category, Order, User)
├── Dto/                           # CatalogQuery, RegistrationData
├── Entity/                        # User, Category, Product, Order, OrderItem, OrderReferenceCounter
├── Enum/                          # OrderStatus (6 états), ProductCondition (neuf, occasion, vintage)
├── EventSubscriber/
│   ├── OrderPaidSubscriber.php          # completed.pay : décrémente le stock, planifie l'email
│   ├── OrderRefundedSubscriber.php      # completed.refund : remet le stock si origine « paid »
│   ├── PaymentOnlyTransitionSubscriber.php  # pay et refund refusés hors PaymentProcessor
│   └── LoginTimingSubscriber.php        # temps de réponse constant sur utilisateur inconnu
├── Exception/                     # 9 exceptions métier
├── Factory/                       # Foundry : CategoryFactory, ProductFactory, UserFactory
├── DataFixtures/AppFixtures.php   # point d'entrée de doctrine:fixtures:load → AppStory
├── Story/AppStory.php             # données de démo (catalogue, comptes, commandes)
├── Form/RegistrationFormType.php  # formulaire d'inscription
├── Payment/                       # passerelle, processeur de paiement, verrou de stock, email
├── Repository/                    # Category, Product, Order, User
├── Security/
│   ├── UserChecker.php            # refuse la connexion d'un compte bloqué
│   └── Voter/OrderVoter.php       # ORDER_VIEW, ORDER_CANCEL, ORDER_PAY
├── Service/
│   ├── Cart/                      # CartService (session), CartLine
│   ├── Catalog/                   # ProductCatalog, ProductPage (pagination 12 par page)
│   ├── Order/                     # CheckoutService, OrderCreator, OrderLine, OrderShipper
│   ├── Security/UserRegistration.php
│   └── OrderReferenceGenerator.php  # CMD-AAAA-NNNNNN, compteur annuel atomique
├── Twig/
│   ├── Components/                # AddToCartButton, CartCounter, CartLive, CategoryNav
│   └── PriceExtension.php         # filtre « price » : centimes → euros
└── Workflow/OrderStatusMarkingStore.php
```

## 2. Parcours d'achat

Le parcours va du catalogue au stock décrémenté et à l'email. Le panier vit en session (`CartService`, paires `[uuid => quantité]`, clé `cart`), la commande est créée dans une transaction, le paiement est factice.

```mermaid
sequenceDiagram
    autonumber
    actor C as Client
    participant Cat as CatalogController
    participant Panier as "AddToCartButton / CartLive (Live)"
    participant Co as CheckoutService
    participant OC as "OrderCreator (transaction)"
    participant WF as Workflow order_process
    participant PP as "PaymentProcessor (transaction)"
    participant FP as FakePaymentController
    participant Mail as OrderConfirmationMailer
    participant DB as MariaDB

    C->>Cat: GET / , /categorie/{slug}, /produit/{uuid}
    Cat->>DB: catalogue paginé (12 par page)
    C->>Panier: ajout / quantité (Live Component, sans fetch manuel)
    Panier->>Panier: CartService (session « cart »)
    C->>Co: POST /commande (ROLE_USER, CSRF order_create)
    Co->>Co: verrou symfony/lock « order-checkout-{uuid utilisateur} » (non bloquant, 30 s)
    Co->>DB: relit les produits, contrôle stock et présence
    Co->>OC: create(client, lignes)
    OC->>DB: BEGIN, référence CMD-AAAA-NNNNNN, Order + OrderItem (snapshot)
    OC->>WF: apply checkout (cart → pending_payment)
    OC->>DB: COMMIT
    Co->>Co: vide le panier
    C->>FP: GET /paiement-factice/{uuid} (via /commande/{uuid}/payer)
    C->>FP: POST /succes (CSRF fake_payment_{uuid})
    FP->>PP: pay(commande)
    PP->>DB: BEGIN, verrou PESSIMISTIC_WRITE sur la commande puis les produits
    PP->>PP: contrôle statut, stock et présence des produits
    PP->>WF: apply pay (contexte via_payment_processor)
    WF-->>PP: completed.pay : OrderPaidSubscriber décrémente le stock, planifie l'email
    PP->>DB: flush et COMMIT
    PP->>Mail: envoi de l'email après commit
    Mail-->>C: confirmation visible dans Mailpit (dev)
```

Points d'attention :

- **Contrôle au moment de commander, contrôle qui fait foi au paiement.** `CheckoutService` refuse un panier incohérent (`CartChangedException`) sans rien créer. Le stock n'est ni réservé ni décrémenté à la création : c'est `PaymentProcessor::pay()` qui revérifie le stock sous verrou pessimiste (ADR 0003, décision 6).
- **Échec ou abandon.** « Échec » reste en `pending_payment` (le paiement peut être relancé) ; « Abandon » applique `cancel`. Le client peut aussi annuler sa commande en attente depuis sa page (`POST /commande/{id}/annuler`).
- **Email.** Envoyé après le commit uniquement : un paiement annulé par rollback ne déclenche aucun email. Hors requête HTTP (fixtures, console), l'envoi est reporté à la fin de la commande console.

### Diagramme d'états du workflow `order_process`

Le `state_machine` compte 6 états et 5 transitions. `refund` a deux origines (`paid` et `shipped`), ce qui donne 6 arcs sur le graphe (vérifié avec `workflow:dump order_process`).

```mermaid
stateDiagram-v2
    [*] --> cart
    cart --> pending_payment : checkout (création de la commande)
    pending_payment --> paid : pay (PaymentProcessor)
    pending_payment --> cancelled : cancel (abandon ou annulation client)
    paid --> shipped : ship (back-office)
    paid --> refunded : refund (back-office, remise en stock auto)
    shipped --> refunded : refund (back-office, stock ajusté à la main)
    cancelled --> [*]
    refunded --> [*]
```

Qui applique quoi :

| Transition | De → vers | Déclenchée par | Restriction |
| --- | --- | --- | --- |
| `checkout` | `cart` → `pending_payment` | `OrderCreator` | dans la transaction de création |
| `pay` | `pending_payment` → `paid` | `PaymentProcessor::pay()` | `PaymentOnlyTransitionSubscriber` |
| `cancel` | `pending_payment` → `cancelled` | `PaymentProcessor::abandon()` (abandon factice et annulation par le client) | aucune annulation après paiement |
| `ship` | `paid` → `shipped` | `OrderShipper` (EasyAdmin, `ROLE_ADMIN`) | verrou pessimiste |
| `refund` | `paid`, `shipped` → `refunded` | `PaymentProcessor::refund()` (EasyAdmin) | `PaymentOnlyTransitionSubscriber` |

## 3. Règles métier et leur application

| Règle (CLAUDE.md §4) | Où elle est appliquée |
| --- | --- |
| **Montants en centimes `int`**, jamais `float` | `Product::$priceInCents`, `Order::$totalInCents`, `OrderItem::$unitPriceInCents` en `INT UNSIGNED` ; formatage à l'affichage par le filtre Twig `price`. |
| **Identifiants UUIDv7** pour `User`, `Product`, `Order` | `Uuid::v7()` dans les constructeurs ; routes publiques avec `requirements: ['id' => Requirement::UUID]`. `Category` est exposée par son slug, `OrderItem` n'est jamais exposée. |
| **Snapshot `OrderItem`** immuable | Constructeur de `OrderItem` : copie `productName`, `productImage`, `unitPriceInCents` ; propriétés `readonly`, sans setter. Le lien `product` passe à `null` si le produit est supprimé (`SET NULL`). |
| **Statut modifié uniquement par transition** | `Order::$status` sans setter ; seul `OrderStatusMarkingStore` écrit la propriété. Le test `tests/Architecture/OrderStatusEncapsulationTest.php` vérifie l'absence de `setStatus()`, `setState()`, `setMarking()` publics. |
| **`pay` et `refund` réservés à `PaymentProcessor`** | `PaymentOnlyTransitionSubscriber` lève une `LogicException` si le contexte `via_payment_processor` manque. `cancel` et `ship` ne sont pas soumis à cette restriction : `cancel` passe par `PaymentProcessor::abandon()` (abandon factice et annulation par le client), `ship` par `OrderShipper`. |
| **Stock décrémenté au paiement, sous verrou** | `ProductStockLocker` (`PESSIMISTIC_WRITE`, ordre croissant des identifiants pour éviter les interblocages), `OrderPaidSubscriber` ; `Product::decreaseStock()` refuse de passer sous zéro. |
| **Remise en stock** | `OrderRefundedSubscriber` : automatique seulement si l'origine est `paid` ; depuis `shipped`, ajustement manuel (ADR 0003, décision 11). |
| **Paiement derrière une interface** | Les contrôleurs ne dépendent que de `PaymentGatewayInterface` (service `FakePaymentGateway` par défaut). |
| **Aucun `fetch()` manuel** | Panier et bouton d'ajout en `#[AsLiveComponent]` avec `#[LiveAction]` ; aucun `fetch(` dans `src/`, `templates/` ou `assets/` (hors `assets/vendor/`). |
| **Contrôleurs maigres** | Les contrôleurs délèguent à des services (`CheckoutService`, `PaymentProcessor`, `UserRegistration`). |
| **Validation des entrées** | `#[MapQueryString]` sur le catalogue (`CatalogQuery`), `#[MapEntity]` sur les commandes, DTO validés pour l'inscription. |
| **`declare(strict_types=1)`** | En tête de tous les fichiers de `src/`, `tests/` et `migrations/`. |

## 4. Sécurité

- **Authentification** : `form_login` sur `/connexion` avec CSRF, déconnexion en `POST /deconnexion` (CSRF). Fournisseur d'entités sur `User::$email`, mots de passe hachés (`auto`). Pare-feu `main` configuré dans `config/packages/security.yaml`.
- **Limitation des tentatives** : `login_throttling` (5 tentatives sur 15 minutes) ; `LoginTimingSubscriber` effectue un hachage factice quand l'utilisateur n'existe pas, pour rapprocher le temps de réponse de celui d'un mot de passe vérifié et limiter l'énumération des comptes.
- **Inscription** : limiteur `registration` (5 par heure et par IP) et `registration_attempt` (20 par heure) dans `config/packages/rate_limiter.yaml`. Mot de passe de 12 caractères minimum et contrainte `NotCompromisedPassword` (`RegistrationData`).
- **Compte bloqué** : `User::$isBlocked` (migration `Version20261214150256`) ; `UserChecker::checkPostAuth()` refuse la connexion avec le message « Ce compte est bloqué. ».
- **Se souvenir de moi** : 7 jours (`lifetime: 604800`), cookie `secure` en production (`when@prod`).
- **Rôles** : `ROLE_USER` par défaut, `ROLE_ADMIN` inclut `ROLE_USER` (`role_hierarchy`).
- **Contrôle d'accès aux URL** (`access_control`) : `^/commande`, `^/mes-commandes`, `^/paiement-factice`, `^/panier/connexion` réservés à `ROLE_USER` ; `^/admin` exige `ROLE_ADMIN` **et** `IS_AUTHENTICATED_FULLY`. Chaque contrôleur d'administration porte aussi `#[IsGranted('ROLE_ADMIN')]`.
- **Accès à une commande** : `OrderVoter` n'accorde `ORDER_VIEW`, `ORDER_CANCEL`, `ORDER_PAY` qu'au client propriétaire. Un non-propriétaire reçoit une 404 (`statusCode: 404`), comme pour une commande inexistante.
- **CSRF** : formulaires Symfony (jeton par défaut) ; jetons explicites pour `order_create`, `order_cancel_<uuid>`, `fake_payment_<uuid>` et les actions `ship` / `refund` du back-office.
- **Uploads d'images** : contrainte `Image` (5 Mo maximum, JPEG, PNG ou WebP) sur `Product::$imageFile` ; nom de fichier généré par `Vich\UploaderBundle\Naming\UniqidNamer` ; nginx limite le corps à 12 Mo (`client_max_body_size`) et PHP à 10 Mo (`upload_max_filesize`). Le dossier `public/uploads/products/` est servi par nginx, sans exécution de PHP.
- **En-têtes HTTP** (`docker/nginx/default.conf`) : `X-Frame-Options: DENY`, `Content-Security-Policy` (sans `script-src` pour l'instant : l'importmap utilise des scripts inline), `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`. HSTS volontairement absent en développement.
- **Production** (`when@prod`) : `trusted_hosts`, `trusted_proxies`, cookies de session `secure`. `TRUSTED_PROXIES` est vide dans `.env` : sa valeur réelle se fixe à l'étape 13 (préproduction).
- **Secrets** : `APP_SECRET` uniquement dans `.env.local` (non versionné).

## 5. Back-office (EasyAdmin 5)

Accès réservé à `ROLE_ADMIN`, route `/admin` (`DashboardController`, nommée `admin`).

| CRUD | Ce qu'il permet | Restrictions |
| --- | --- | --- |
| Produits (`ProductCrudController`) | Création, modification, upload d'image (Vich), filtres | Suppression autorisée |
| Catégories (`CategoryCrudController`) | Création, modification (slug saisi à la main) | Suppression refusée si la catégorie contient des produits (`ON DELETE RESTRICT`) |
| Commandes (`OrderCrudController`) | Consultation, recherche par référence, email ou nom | Lecture seule (`NEW`, `EDIT`, `DELETE`, `BATCH_DELETE` désactivés) ; actions « Marquer comme expédiée » (`ship`) et « Rembourser » (`refund`) passant par le workflow |
| Utilisateurs (`UserCrudController`) | Consultation, filtre et case « Bloqué » | Création, suppression et mot de passe désactivés ; un administrateur ne peut pas bloquer son propre compte |

Le tableau de bord (`DashboardController`) affiche le nombre de commandes à expédier (`paid`) et en attente de paiement (`pending_payment`), les produits à stock faible (`ProductRepository::findLowStock()`) et le chiffre d'affaires des commandes `paid` et `shipped`.

## 6. Tests

- **Organisation de `tests/`** : miroir de `src/`, avec `Architecture/` (règles transverses), `Controller/` (dont `Controller/Admin/`), `Dto/`, `Entity/`, `Enum/`, `EventSubscriber/`, `Payment/`, `Repository/`, `Security/` (dont `Voter/`), `Service/` (`Cart/`, `Catalog/`, `Order/`, `Security/`), `Story/`, `Twig/` (dont `Components/`), `Workflow/`. `Support/CreeCommandes.php` est un utilitaire de création de commandes pour les tests (utilisé notamment par les tests de paiement). Point d'entrée : `tests/bootstrap.php`.
- **Volume** : 47 fichiers de test et 402 méthodes `test*` (comptage statique). La session principale indique environ 516 cas exécutés (data providers inclus) et une durée d'environ 9 minutes ; ces deux chiffres n'ont pas été revérifiés pour ce document.
- **Parties critiques couvertes** : panier (`CartServiceTest`, composants Live), création de commande (`OrderCreatorTest`, `CheckoutServiceTest`), stock (`PaymentProcessorTest`, `OrderPaidSubscriberTest`), trois scénarios de paiement (`FakePaymentControllerTest` : succès, échec, abandon ; `PaymentProcessorAbandonTest`).
- **Base de test** : `app_test` (suffixe Doctrine `_test`), voir [docker-setup.md](../devops/docker-setup.md).
- **Une seule exécution à la fois** : ne pas lancer deux `bin/phpunit` en parallèle. Ils partagent la base `app_test` et le dossier `var/test-uploads/products` : les données de l'un fausseraient les résultats de l'autre.

Commandes (depuis la racine du projet, via le conteneur `php`) :

```bash
docker compose exec php php bin/phpunit
docker compose exec php php bin/phpunit tests/Service/Order/OrderCreatorTest.php
docker compose exec php php bin/phpunit --filter nomDeLaMethode
```

## 7. Documents liés

- Schéma de données : [database-schema.md](database-schema.md)
- Décisions : [ADR 0001](decisions/0001-modele-de-donnees.md), [ADR 0002](decisions/0002-caracteristiques-guitares.md), [ADR 0003](decisions/0003-workflow-commande.md)
- Docker et environnement de développement : [docker-setup.md](../devops/docker-setup.md)
