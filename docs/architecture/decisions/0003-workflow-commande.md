# 0003 — Workflow `order_process` et création de la commande

- **Date :** 2026-12-15
- **Statut :** acceptée (décisions utilisateur du 2026-12-15 intégrées : décision 11)
- **Étape :** 9 de `PLAN.md`
- **Complète :** [ADR 0001 — Modèle de données](0001-modele-de-donnees.md) (décisions 6, 8 et 9)

## Contexte

`CLAUDE.md` (§4.3) et le cahier des charges imposent un `state_machine` nommé `order_process`, porté par l'enum `App\Enum\OrderStatus`, avec les états `cart` → `pending_payment` → `paid` → `shipped` et les sorties `cancelled` et `refunded`. Le statut ne change jamais par `setStatus()`. L'étape 10 écoutera `workflow.order_process.completed.pay` pour décrémenter le stock et envoyer l'email ; le bouton « Simuler Abandon » mène à `cancelled`.

Existant à l'issue de l'étape 8 :

- `Order::$status` privé, **sans setter**, initialisé à `OrderStatus::Cart` ; `Order::addItem()` n'accepte des lignes qu'à l'état `cart` et construit le snapshot `OrderItem` ;
- l'ADR 0001 (décision 6) prévoit le marking store dédié `App\Workflow\OrderStatusMarkingStore`, et (décision 9) que la commande n'existe en `cart` que le temps de la transaction de création, la référence étant obtenue par `OrderReferenceGenerator` dans cette transaction ;
- le panier vit en session (`CartService`, paires `[uuid => quantité]`), ses quantités sont plafonnées au stock à la lecture ; le stock n'est décrémenté qu'au paiement ;
- compte obligatoire pour commander, prix TTC, pas d'adresse de livraison ;
- `symfony/workflow` 7.4 (places configurables par `FQCN::glob`, enum accepté), `symfony/lock` installé (`LOCK_DSN=flock`), session de test en `mock_file` (sans verrou de session).

## Décisions

1. **Définition `order_process`** (`config/packages/workflow.yaml`) : `type: state_machine`, `supports: [App\Entity\Order]`, `marking_store: { service: App\Workflow\OrderStatusMarkingStore }`, `initial_marking: cart`, `places: 'App\Enum\OrderStatus::*'` (les places sont exactement les cas de l'enum, sans liste à maintenir en double), `audit_trail` activé en debug. Tous les événements du workflow restent émis (valeur par défaut).

2. **Transitions** (noms définitifs) :

   | Transition | De | Vers | Déclencheur |
   |---|---|---|---|
   | `checkout` | `cart` | `pending_payment` | création de la commande, dans la même transaction |
   | `pay` | `pending_payment` | `paid` | passerelle de paiement (étape 10) ; écoutée par `completed.pay` |
   | `cancel` | `pending_payment` | `cancelled` | abandon du paiement (étape 10) ou annulation par le client depuis la page de la commande (étape 9) |
   | `ship` | `paid` | `shipped` | expédition (back-office, étape 11) |
   | `refund` | `paid`, `shipped` | `refunded` | remboursement (back-office, étape 11) |

   Pas d'annulation après paiement (pas de `cancel` depuis `paid`, décision utilisateur, voir décision 11). Dans un `state_machine`, `refund` à deux origines produit deux objets `Transition` de même nom, chacun avec une seule origine : `$event->getTransition()->getFroms()[0]` indique d'où part le remboursement.

3. **Aucune garde de rôle dans la définition du workflow** (`guard: is_granted(...)`). Le contrôle d'accès se fait au point d'entrée (contrôleur, voter, EasyAdmin). Une garde liée au jeton de sécurité bloquerait les fixtures et les commandes console, qui n'ont pas d'utilisateur connecté. Les gardes métier (stock suffisant au paiement, par exemple) restent possibles à l'étape 10 via un écouteur `workflow.order_process.guard.pay`.

4. **Marking store `App\Workflow\OrderStatusMarkingStore`** (implémente `MarkingStoreInterface`) :
   - `getMarking()` : `new Marking([$order->getStatus()->value => 1])` ;
   - `setMarking()` : exige une seule place (machine à états), la convertit par `OrderStatus::from()` et l'écrit dans la propriété privée par une closure liée à la portée d'`Order` (`\Closure::bind(..., null, Order::class)`) ;
   - lève une `\InvalidArgumentException` si le sujet n'est pas une `Order` ou si le marquage contient zéro ou plusieurs places ; une place inconnue de l'enum lève une `\ValueError`.
   Le `MethodMarkingStore` de Symfony 7.4, qui sait pourtant gérer les `BackedEnum`, est écarté car il exige un setter public ou une propriété publique (ADR 0001, décision 6).

5. **Création de la commande en deux services** :
   - `App\Service\Order\OrderCreator::create(User $customer, list<OrderLine> $lines): Order` — cœur métier, **sans session**, réutilisable par les fixtures et les tests. Dans `EntityManagerInterface::wrapInTransaction()` : référence par `OrderReferenceGenerator::next()`, `new Order($customer, $reference)`, `addItem()` pour chaque ligne (snapshot nom, image, prix lus sur le `Product` au moment présent), `persist`, `apply($order, 'checkout')`, flush et commit. La commande quitte donc `cart` avant le commit : aucune ligne `cart` n'est jamais visible en base. `App\Service\Order\OrderLine` est une `final readonly class` (`Product $product`, `int $quantity >= 1`).
   - `App\Service\Order\CheckoutService::placeOrder(User $customer): Order` — orchestration HTTP : verrou anti double envoi, lecture du panier brut, contrôle du stock, appel d'`OrderCreator`, puis sort du panier.

6. **Contrôle du stock à la création, sans réservation ni verrou de ligne.** `CheckoutService` compare les quantités **brutes** de la session (nouvelle méthode `CartService::getRawItems()`, sans plafonnement) au stock relu en base : produit disparu, stock nul ou quantité supérieure au stock ⇒ `CartChangedException`, aucune commande créée, panier laissé tel quel (la page panier le corrige et l'affiche). On refuse plutôt que de réduire silencieusement une quantité. Le stock n'est **ni décrémenté ni réservé** : un `SELECT ... FOR UPDATE` à la création ne garantirait rien après le commit. Le contrôle qui fait foi a lieu au paiement (étape 10), sous verrou pessimiste des produits concernés. Le contrôle est fait **avant** d'ouvrir la transaction, qui ne contient que l'attribution de la référence et les écritures (verrou du compteur tenu le moins longtemps possible, et aucune exception métier ne ferme l'`EntityManager`).

7. **Protection contre le double envoi**, en trois couches :
   - côté navigateur : attribut Turbo `data-turbo-submits-with` sur le bouton (désactivé pendant l'envoi, sans JavaScript maison) ;
   - côté serveur : verrou `symfony/lock` non bloquant, clé `order-checkout-<uuid utilisateur>`, TTL 30 s, libéré en `finally` ; s'il est déjà pris ⇒ `CheckoutInProgressException` ;
   - le second envoi qui passe après le premier trouve un panier vide (`EmptyCartException`), puisque le panier est vidé à la création (décision 11).
   Le verrou de session PHP ne suffit pas : il n'existe pas en test (`mock_file`) et dépend du gestionnaire de session retenu en préproduction.

8. **Points d'entrée HTTP** (`App\Controller\OrderController`, contrôleur maigre) :
   - `POST /commande` (`app_order_create`) : `#[IsGranted('ROLE_USER')]` (une session « se souvenir de moi » suffit : aucune donnée bancaire n'est saisie ici), jeton CSRF à état d'identifiant `order_create` vérifié dans l'action (jeton invalide ⇒ message flash et retour au panier plutôt qu'une page 403, car un jeton périmé après expiration de session est un cas légitime). Succès ⇒ redirection `303` vers la page de la commande ; `EmptyCartException`, `CartChangedException`, `CheckoutInProgressException` ⇒ flash et redirection `303` vers `/panier`.
   - `GET /commande/{id}` (`app_order_show`, `requirements: id = Requirement::UUID`) : `#[MapEntity]`, puis `#[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: 404)]` ; le voter `App\Security\Voter\OrderVoter` n'accorde l'accès qu'au client propriétaire (comparaison des UUID). Un non-propriétaire reçoit une 404, comme une commande inexistante, pour ne pas révéler son existence. L'administrateur consulte les commandes dans EasyAdmin (étape 11). La page affiche la référence, la date, le libellé du statut, les lignes figées et le total ; les actions proposées sont conditionnées par `workflow_can(order, '...')`.
   - `GET /panier/connexion` (`app_cart_login`) : `#[IsGranted('ROLE_USER')]` puis redirection vers `/panier`. Le bouton affiché aux visiteurs anonymes pointe ici : le point d'entrée du pare-feu mémorise l'URL (requête GET) et y revient après connexion, sans paramètre `_target_path` manipulable (pas de redirection ouverte).
   - `GET /mes-commandes` (`app_order_index`) : `#[IsGranted('ROLE_USER')]`, liste des commandes du client connecté (plus récentes d'abord : référence, date, statut, total, lien vers la page de la commande), lue par une méthode d'`OrderRepository` filtrée sur le client ; lien dans l'en-tête pour l'utilisateur connecté.
   - `POST /commande/{id}/annuler` (`app_order_cancel`) : `#[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: 404)]`, jeton CSRF `order_cancel_<uuid>` vérifié dans l'action, `cancel` appliqué par le workflow seulement si `workflow_can` l'autorise (sinon flash d'erreur), puis flush et redirection `303` vers la page de la commande. Le bouton n'est affiché que si `workflow_can(order, 'cancel')`.
   - Défense en profondeur : règles `access_control` `^/commande` et `^/mes-commandes` ⇒ `ROLE_USER`.

9. **Commandes de démo** : `AppStory` crée les commandes par `OrderCreator` puis applique les transitions par le workflow (`pay`, `ship`, `cancel`, `refund`), jamais en forçant le statut ni par une factory Foundry d'`Order` (qui contournerait la référence et le workflow). Elles portent sur des produits à stock large (accessoires) pour rester valides quand l'abonné de l'étape 10 décrémentera le stock.

10. **Aucune migration** : les colonnes `status` et `reference`, la table `order_reference_counter` et les index existent depuis la migration initiale ; le verrou utilise le store `flock`.

11. **Décisions utilisateur du 2026-12-15** :
    - **Panier vidé à la création de la commande** : `CheckoutService` appelle `CartService::clear()` après le commit. Un échec de paiement ramène à la page de la commande, toujours `pending_payment`, d'où le paiement peut être relancé.
    - **Commande `pending_payment` abandonnée** : elle reste en attente, **sans expiration** automatique ; le client peut l'annuler (`cancel`) depuis la page de la commande. Une page **« Mes commandes »** lui permet de la retrouver (cela revient sur la décision « pas de page Mon compte » de l'étape 7 : seule cette liste est ajoutée, pas de page de profil).
    - **`ship` et `refund` réservés à l'administrateur, dans EasyAdmin** (étape 11) : `ship` depuis `paid`, `refund` depuis `paid` **et** `shipped` ; pas d'annulation après paiement.
    - **Remise en stock** : **automatique** pour un remboursement depuis `paid` (marchandise jamais expédiée), **manuelle** dans EasyAdmin pour un remboursement depuis `shipped`. L'abonné à `workflow.order_process.completed.refund` relève de l'**étape 10**, avec l'abonné de décrémentation sur `completed.pay` : il ne réincrémente le stock (`Product::increaseStock()`, ligne dont le produit est `null` ignorée) que si l'origine de la transition est `paid`, sous verrou pessimiste et dans la transaction du flush.

## Alternatives écartées

- **Commande persistée en `cart` puis `checkout` dans une seconde requête** : laisserait des commandes `cart` orphelines en base et doublonnerait le panier de session (contraire à l'ADR 0001, décision 9).
- **Commande créée directement en `pending_payment` sans transition** : exigerait d'initialiser le statut hors workflow ; `checkout` garde la trace de la transition (audit, événements).
- **Garde `is_granted('ROLE_ADMIN')` sur `ship` / `refund`** : bloque les fixtures et la console (décision 3).
- **`MethodMarkingStore` avec `setStatus()` public** : contourne la règle « jamais de `setStatus()` » (ADR 0001).
- **Réservation ou décrémentation du stock à la création** : le cahier des charges place la décrémentation au paiement ; une réservation imposerait une expiration et un mécanisme de libération.
- **`SELECT ... FOR UPDATE` sur les produits à la création** : ne protège rien au-delà du commit puisque rien n'est décrémenté.
- **Plafonner silencieusement les quantités (`CartService::getLines()`) au moment de commander** : le client paierait une quantité qu'il n'a pas vue.
- **Un seul service lisant la session** : inutilisable par les fixtures et la console.
- **Jeton d'idempotence en champ caché et colonne dédiée** : demande une migration ; verrou + panier vidé suffisent ici.
- **Panier vidé au paiement, ou restauré à l'annulation** (écarté par l'utilisateur) : risque de commandes en double, ou logique de restauration sans bénéfice.
- **Expiration automatique des commandes en attente** (écartée par l'utilisateur) : le stock n'étant pas réservé, une commande en attente ne bloque rien.
- **Remise en stock toujours automatique, ou jamais** (écartées par l'utilisateur) : un article expédié puis remboursé peut ne pas revenir ou revenir abîmé ; un article jamais expédié est, lui, toujours disponible.
- **`#[IsCsrfTokenValid]`** : échec en 403 générique, mauvais retour pour un jeton simplement périmé.
- **403 pour un non-propriétaire** : révèle l'existence de la commande.
- **`_target_path` en paramètre de requête pour revenir au panier après connexion** : risque de redirection ouverte, à valider ; la route GET protégée est plus simple.

## Conséquences

- L'étape 10 doit : appliquer `pay` / `cancel` uniquement par `WorkflowInterface::apply()` ; contrôler et décrémenter le stock **sous verrou pessimiste** (`PESSIMISTIC_WRITE`) dans la transaction du paiement, en traitant le produit supprimé (`OrderItem::getProduct()` à `null`) et le stock devenu insuffisant (garde sur `pay` ou échec contrôlé) ; prévoir que le rechargement des fixtures déclenche l'abonné (stock décrémenté, emails dans Mailpit).
- L'étape 10 écrit aussi l'abonné de remise en stock sur `completed.refund` (origine `paid` seulement, décision 11).
- L'étape 11 déclenche `ship` (depuis `paid`) et `refund` (depuis `paid` ou `shipped`) depuis EasyAdmin, en `ROLE_ADMIN`, par le workflow ; pour un remboursement depuis `shipped`, le stock s'ajuste à la main dans le CRUD `Product`.
- La page « Mes commandes » complète la décision de l'étape 7 ; `PLAN.md` (étape 9) est à compléter en conséquence par la session principale.
- Le prix figé est celui du produit **au moment de la commande**, pas celui affiché au panier : la page de la commande, affichée avant le paiement, montre le total qui fait foi.
- Si l'utilisateur change une quantité et clique aussitôt sur « Commander », la requête Live peut ne pas être terminée : la commande reprend l'état de la session ; la page récapitulative permet de le constater avant de payer.
- Le store `flock` ne protège qu'un seul conteneur `php` : en préproduction multi-conteneurs, passer à un store partagé (déjà noté pour les limiteurs, étape 13).
- `workflow:dump order_process` doit montrer six places et les cinq transitions de la décision 2 (six arcs, car `refund` en a deux).
- Libellés de statut (`OrderStatus::label()`) en français en dur, à traduire plus tard.
