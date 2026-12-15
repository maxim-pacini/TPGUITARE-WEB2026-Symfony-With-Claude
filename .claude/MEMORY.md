# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-15 12:41** — Branche `feature/09-commande-workflow`. Étapes 1 à 8 commitées. **Étape 9 (commande et workflow) terminée et vérifiée, en attente du commit par l'utilisateur.**
  - Workflow `order_process`, `OrderCreator`, `CheckoutService`, annulation client, « Mes commandes », 5 commandes de démo (ADR 0003). `verificateur` OK : 321 tests, 0 échec, 5 incomplets (/admin). Fiche `documentation-dev/2026-12-15_12-41_Etape-9-commande-et-workflow.md`, étape 9 cochée dans `PLAN.md`.
  - Commit proposé : `feat: ajouter la commande (OrderCreator, checkout, annulation, mes commandes) et le workflow order_process`.
  - Prochaine étape : étape 10 (paiement factice : `FakePaymentController`, `PaymentGatewayInterface`, abonné `workflow.order_process.completed.pay` pour décrémenter le stock sous verrou pessimiste + email Mailpit, abonné `completed.refund` pour la remise en stock si départ de `paid`), puis audit `auditeur-securite`. Bouton « Payer » de la page commande = emplacement inactif à brancher. Branche proposée : `feature/10-paiement-factice`.
  - Topologie de préprod et valeur réelle de `TRUSTED_PROXIES` : à trancher à l'étape 13 (constat N3).
  - Docker Desktop doit être démarré côté Windows, puis `docker compose up -d`, avant toute vérification.

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-12-01)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (2026-12-01)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry) — agent `dev-symfony` (2026-12-14)
- [x] Concevoir et implémenter le modèle de données + migration initiale — `architecte`, `dev-symfony`, `migrations` (2026-12-14)
- [x] Données de démo (Foundry) et base de test PHPUnit `app_test` — `testeur`, `devops` (2026-12-14)
- [x] Catalogue public (liste paginée, filtre par catégorie, fiche produit, thème CSS) — `dev-symfony`, `testeur` (2026-12-14)
- [x] Authentification (connexion, inscription, déconnexion, remember_me, blocage, limitation des tentatives), audit + contre-audit — `dev-symfony`, `testeur`, `auditeur-securite`, `devops`, `migrations` (2026-12-15)
- [x] Panier en session (CartService, composants Live, compteur d'en-tête, page /panier) — `dev-symfony`, `testeur` (2026-12-15)
- [x] Commande et workflow `order_process` (création transactionnelle, annulation client, mes commandes, démo) — `architecte`, `dev-symfony`, `testeur` (2026-12-15)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **guitares** (et matériel pour guitare) (2026-12-01).
- Public cible : passionnés de musique et collectionneurs d'instruments rares ; vente de matériel pour guitare (2026-12-01).
- Langues de la future traduction : anglais, espagnol, néerlandais (2026-12-01).
- Aucun secret versionné, même de dev : `APP_SECRET` uniquement dans `.env.local` (chaque poste crée le sien, commande dans `.env.dev`) ; `composer.json` exige `php >=8.5` (2026-12-01).
- Classement des produits : entité `Category` (nom, slug) reliée en ManyToOne à `Product`, gérée dans EasyAdmin (ex. : électrique, acoustique, classique, basse, accessoires) — décision de l'utilisateur (2026-12-14).
- Modèle de données (ADR `docs/architecture/decisions/0001-modele-de-donnees.md`, schéma `docs/architecture/database-schema.md`) : UUIDv7 généré dans le constructeur pour `User`/`Product`/`Order`, id entier pour `Category` (URL par slug unique) et `OrderItem` ; montants `INT UNSIGNED` en centimes ; `OrderItem` snapshot construit par `Order::addItem()`, lien `product` nullable `ON DELETE SET NULL` ; images Vich conservées (`delete_on_update`/`delete_on_remove` à `false`) ; pas d'adresse de livraison (2026-12-14).
- Statut de commande : `Order::$status` (`OrderStatus`) sans setter, écrit uniquement par le marking store dédié `App\Workflow\OrderStatusMarkingStore` du workflow `order_process` (2026-12-14).
- Décisions utilisateur sur le modèle : compte obligatoire pour commander (`Order.customer` non nullable) ; `User::firstName` et `User::lastName` obligatoires ; catégorie obligatoire sur `Product` ; prix TTC, pas d'adresse de livraison, nettoyage des images orphelines reporté, transitions fixées à l'étape 9 (2026-12-14).
- Référence de commande `CMD-AAAA-NNNNNN` (`Order::reference`, unique, l'UUID reste l'identifiant d'URL) : attribuée à la création de la commande, dans sa transaction, par un compteur annuel atomique (`order_reference_counter`, `INSERT ... ON DUPLICATE KEY UPDATE ... LAST_INSERT_ID()`) via `App\Service\OrderReferenceGenerator` — ADR 0001, décision 9 (2026-12-14).
- Base de test : `app_test` (suffixe Doctrine), droits de l'utilisateur applicatif sur `app_test%` via le script d'init versionné `docker/database/init/01-test-database.sh` (volume neuf seulement ; sur un volume existant, rejouer le GRANT en root) — décision de l'utilisateur (2026-12-14).
- Données de démo : une seule voie (`AppFixtures` → `AppStory`), images copiées depuis `fixtures/images/` en `demo-*` ; dossier d'uploads paramétré par `app.demo_uploads_dir` (`var/test-uploads` en env test) ; pas de commandes de démo avant le workflow (étape 9) (2026-12-14).
- Caractéristiques des guitares sur `Product` (ADR `docs/architecture/decisions/0002-caracteristiques-guitares.md`) : `brand` `VARCHAR(100)` nullable indexé (pas d'entité `Brand`), `manufactureYear` `SMALLINT UNSIGNED` nullable (1800 ≤ année ≤ année courante, et obligatoire si état `vintage`, via `#[Assert\Callback]` — décision utilisateur), `condition` enum `App\Enum\ProductCondition` (`new`/`used`/`vintage`) non nullable défaut `new`, colonne `product_condition` (`CONDITION` réservé), `leftHanded` booléen défaut `false`, `stringCount` `SMALLINT UNSIGNED` nullable (4 à 12) ; aucune règle par catégorie ; pas de copie dans le snapshot `OrderItem` ; marques **fictives** dans les données de démo — décision utilisateur (2026-12-14).
- Catalogue (étape 6) : filtre par **catégorie uniquement** (slug), pagination simple à 12 produits par page (Paginator Doctrine, sans bundle), CSS maison sobre via AssetMapper (sans framework CSS) — décision utilisateur (2026-12-14).
- Authentification (étape 7) : compte actif dès l'inscription (pas de confirmation d'email) ; mot de passe de 12 caractères minimum + `NotCompromisedPassword` (désactivée en env test) ; option « Se souvenir de moi » ; pas de page « Mon compte » — décision utilisateur (2026-12-14).
- Correctifs de l'audit de l'étape 7, tous retenus par l'utilisateur (2026-12-14) : en-têtes de sécurité nginx, `when@prod` (trusted_hosts/proxies, cookies `Secure`), `/admin` en `IS_AUTHENTICATED_FULLY`, inscription concurrente sans 500, CSRF double-submit sur connexion/déconnexion, retrait du bloc CDN FrankenPHP ; **limitation des tentatives** (`symfony/rate-limiter`, connexion et inscription) avec masquage du délai d'énumération ; **blocage de compte** (champ `isBlocked` sur `User` + `UserChecker`).
- Workflow `order_process` (ADR `docs/architecture/decisions/0003-workflow-commande.md`) : `state_machine`, places `App\Enum\OrderStatus::*`, marking store `App\Workflow\OrderStatusMarkingStore` ; transitions socle `checkout` (cart→pending_payment), `pay` (pending_payment→paid), `cancel` (pending_payment→cancelled), `ship` (paid→shipped), `refund` (paid et shipped→refunded), pas de `cancel` après paiement ; aucune garde de rôle dans la définition (contrôle d'accès au point d'entrée) (2026-12-15).
- Création de commande (ADR 0003) : `OrderCreator` (sans session, réutilisé par les fixtures) crée la commande et applique `checkout` dans une seule transaction ; `CheckoutService` contrôle le stock sur les quantités brutes du panier (refus si changé, sans plafonnement silencieux), sans réservation ni décrémentation ; double envoi bloqué par `symfony/lock` (clé par utilisateur) + `data-turbo-submits-with` ; `POST /commande` en `ROLE_USER` + CSRF `order_create`, `GET /commande/{id}` réservé au propriétaire via `OrderVoter` (404 sinon) ; commandes de démo via `OrderCreator` + workflow ; pas de migration (2026-12-15).
- Décisions utilisateur de l'étape 9 (ADR 0003, décision 11) : panier vidé à la création de la commande ; commande `pending_payment` sans expiration, annulable par le client (`cancel`) depuis sa page ; page « Mes commandes » (`/mes-commandes`), qui revient sur « pas de page Mon compte » de l'étape 7 ; `ship`/`refund` réservés à l'admin dans EasyAdmin (étape 11) ; remise en stock automatique pour un remboursement depuis `paid` (abonné `completed.refund`, étape 10, avec la décrémentation), manuelle depuis `shipped` (2026-12-15).
- Panier (étape 8) : panier invité en session autorisé (compte exigé seulement pour commander, panier conservé à la connexion) ; quantité plafonnée au stock (produit épuisé = bouton désactivé, stock décrémenté seulement au paiement) ; bouton « Ajouter au panier » sur la fiche (avec quantité) et sur les cartes du catalogue (quantité 1) ; compteur d'articles en direct dans l'en-tête — décision utilisateur (2026-12-15).

## Points ouverts

- Docker sous WSL : `~/.docker/config.json` contient `"credsStore": "desktop.exe"`, qui fait échouer les `pull`/`build` (`exec format error`). Retirer cette ligne ou utiliser un `DOCKER_CONFIG` vide ; à documenter dans `docs/devops/docker-setup.md`.
- Imagick non installé dans l'image `php` (`gd` suffit pour LiipImagine) ; tag Mailpit `latest` à épingler.
- `config/bundles.php`, `config/preload.php`, `config/reference.php` sans `declare(strict_types=1);` : fichiers réécrits par Flex, laissés tels quels.
- Routes EasyAdmin importées par la recette, mais aucun contrôle d'accès `ROLE_ADMIN` : à poser avec le Dashboard. Mapping Vich et filtre Liip validés par les fixtures (nginx 200, miniature générée) ; upload HTTP réel à tester avec l'admin.
- 5 tests `/admin` marqués incomplets (pas de route avant le Dashboard EasyAdmin) : à compléter avec l'admin.
- Table `messenger_messages` créée par la migration initiale (transport Doctrine de Messenger, `--webapp`) : conservée par défaut (utile pour l'envoi asynchrone des emails) ; à retirer seulement sur décision.
- Commandes de démo (étape 9) : les références de commande doivent passer par `OrderReferenceGenerator` (ou initialiser `order_reference_counter` en cohérence) ; changer les statuts par le workflow, jamais en forçant la propriété.
- `docs/devops/docker-setup.md` à rédiger (`redacteur-docs`) : inclure la base de test (`app_test`, script d'init, GRANT manuel sur volume existant, `doctrine:database:create --env=test` + `migrations:migrate --env=test`).
- Images de démo : silhouettes simples générées avec GD, à remplacer si on veut un rendu plus réaliste ; miniatures Liip (`public/media/cache`) non nettoyées au rechargement des fixtures.
- Libellés de `ProductCondition::label()` en français en dur : à passer en clés de traduction à l'étape de traduction.
- Catalogue : page 404 non personnalisée en français ; pas de `<meta description>` ; nom de boutique « Lutherie du Marais » codé en dur dans `base.html.twig` ; contraste des couleurs non mesuré avec un outil ; `CategoryNav` fait une requête par page (cache possible plus tard).
- Tests du catalogue : sélecteurs fondés sur des classes CSS (`.card`, `.badge-out`, `.placeholder`…) — renommer ces classes casse les tests ; pagination `rel=prev/next` et `aria-current` non testés.
- Étape 13 (préprod) : fixer `TRUSTED_PROXIES` à l'IP/CIDR exact du seul proxy frontal (jamais `REMOTE_ADDR` ni plage privée si nginx est joignable directement), proxy qui écrase `X-Forwarded-For` et envoie `X-Forwarded-Proto`/`Host`, nginx non publié ; surcharger `TRUSTED_HOSTS` ; activer HSTS ; stockage partagé des limiteurs si plusieurs conteneurs `php` ; CSP `script-src` à compléter ; documenter dans `docs/devops/vps-preprod.md`.
- Panier : comportement JavaScript des composants Live non testé dans un vrai navigateur (surtout la saisie de quantité `quantities[uuid]`) ; panier perdu à la déconnexion (`invalidate_session` par défaut, conservé faute d'autre décision) ; `CartCounter` lit la session sans requête et peut compter un produit disparu tant que le panier n'est pas affiché.
- Suite PHPUnit : ~5 min (au-delà du timeout Bash de 120 s : lancer avec un timeout long ou en arrière-plan) ; ne jamais lancer deux `bin/phpunit` en parallèle (base `app_test` partagée, reset Foundry cassé). Tests fonctionnels de commande fondés sur les classes `.alert-error`, `.alert-success`, `.order-status`, `.cart-empty`, `.cart-total`, `.cart-count`.
- Parcours de commande non audité : audit `auditeur-securite` prévu après le paiement (étape 10). Verrou de checkout sur store `flock` : un seul conteneur `php` (à revoir à l'étape 13).
