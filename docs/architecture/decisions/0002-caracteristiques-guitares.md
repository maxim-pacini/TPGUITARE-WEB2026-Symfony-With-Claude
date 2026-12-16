# 0002 — Caractéristiques propres aux guitares sur `Product`

- **Date :** 2026-12-14
- **Statut :** acceptée (décisions utilisateur du 2026-12-14 intégrées : marques fictives, année minimale 1800, règle « vintage ⇒ année obligatoire »)
- **Étape :** complément de l'étape 4 de `PLAN.md`, avant l'étape 6 (catalogue)
- **Détail du schéma :** [database-schema.md](../database-schema.md)
- **Complète :** [ADR 0001 — Modèle de données](0001-modele-de-donnees.md)

## Contexte

La boutique s'adresse à des passionnés et à des collectionneurs d'instruments rares. Le nom et la description d'un produit ne suffisent pas à ce public : il cherche par marque, par état (un instrument vintage n'a pas la même valeur qu'un neuf), par année, et les gauchers doivent pouvoir trouver les rares instruments qui leur conviennent. L'utilisateur a validé l'ajout de cinq caractéristiques sur `Product` : **marque**, **année de fabrication**, **état (neuf / occasion / vintage)**, **gaucher / droitier**, **nombre de cordes**.

Contraintes :

- une seule table `product` porte à la fois les instruments (catégories électriques, acoustiques, classiques, basses) et les accessoires (câbles, médiators, cordes, pédales, capodastres…), pour lesquels la plupart de ces caractéristiques n'ont pas de sens ;
- les catégories sont des données (entité `Category` éditable dans EasyAdmin), pas du code ;
- la base contient déjà 34 produits de démo : la migration doit être correcte sur une base non vide, même si la base de dev est rechargeable par les fixtures ;
- le catalogue (étape 6) pourra filtrer sur ces champs, le back-office (étape 11) doit permettre de les saisir simplement ;
- `CONDITION` est un **mot réservé** de MariaDB : une colonne de ce nom casserait les requêtes générées par Doctrine (pas de protection automatique des identifiants).

## Décisions

1. **Marque : simple colonne**, `Product::$brand` (`?string`, `VARCHAR(100)`, nullable), pas d'entité `Brand`.
   - Le setter applique `trim()` et convertit la chaîne vide en `null` (évite « Gibson » et « Gibson␠ » comme deux marques distinctes au filtre).
   - Validation : `Length(max: 100)`. Nullable car une pièce de luthier anonyme ou un accessoire générique peut ne pas avoir de marque, et pour la migration des lignes existantes.
   - Liste des marques pour un futur filtre : `SELECT DISTINCT brand ... ORDER BY brand` (méthode de repository), alimentée par les données réelles.
2. **État : enum `App\Enum\ProductCondition`** (`BackedEnum` de type `string`), cas `New = 'new'`, `Used = 'used'`, `Vintage = 'vintage'`, méthode `label(): string` → « Neuf », « Occasion », « Vintage ».
   - Propriété `Product::$condition` (`ProductCondition`), **non nullable**, valeur par défaut `ProductCondition::New` côté PHP **et** `DEFAULT 'new'` côté SQL (`options: ['default' => 'new']`).
   - Colonne nommée explicitement **`product_condition`** (`VARCHAR(20)`, `enumType`) pour éviter le mot réservé `CONDITION`. La propriété PHP et le nom DQL restent `condition`.
   - Obligatoire pour tous les produits : un accessoire a lui aussi un état (une pédale peut être d'occasion ou vintage).
3. **Année de fabrication** : `Product::$manufactureYear` (`?int`, `SMALLINT UNSIGNED`, nullable).
   - Borne basse statique `Range(min: 1800)` (confirmée par l'utilisateur le 2026-12-14) : le public cible collectionne des instruments rares et des guitares classiques du XIXᵉ siècle existent sur ce marché ; 1900 les exclurait.
   - Borne haute **dynamique** (année courante) : une contrainte par attribut n'accepte que des constantes, donc la vérification se fait dans une **méthode de validation de classe** `#[Assert\Callback]` (voir décision 7). Pas de borne haute codée en dur, qui deviendrait fausse au 1er janvier. La même méthode porte la règle « vintage ⇒ année obligatoire » (décision 7).
4. **Gaucher** : `Product::$leftHanded` (`bool`, `TINYINT(1)`, **non nullable**, `DEFAULT 0`), accesseurs `isLeftHanded()` / `setLeftHanded()`.
   - Pas de troisième état `null` pour les accessoires : `false` signifie « pas spécifiquement pour gaucher », ce qui est vrai pour un câble. Le filtre « gaucher » (`leftHanded = true`) exclut donc naturellement les accessoires, et l'affichage ne montre un badge « Gaucher » que lorsque la valeur est vraie.
5. **Nombre de cordes** : `Product::$stringCount` (`?int`, `SMALLINT UNSIGNED`, nullable), `Range(min: 4, max: 12)` : basses 4 à 6 cordes, guitares 6, 7, 8 et 12 cordes. Les guitares-harpes (plus de 12 cordes) sont hors catalogue.
6. **Index** : un seul nouvel index, `idx_product_brand` sur `brand` (filtre par marque et `DISTINCT` de la liste des marques). Aucun index sur `product_condition`, `left_handed`, `string_count`, `manufacture_year` : cardinalité très faible (3 valeurs, 2 valeurs, une poignée) ou filtre par plage peu sélectif, catalogue de quelques dizaines à quelques centaines de lignes ; l'index de clé étrangère `category_id` existe déjà. Un index composite pourra être ajouté si un plan d'exécution (`EXPLAIN`) le justifie.
7. **Cohérence par catégorie : aucune règle liée à la catégorie.** Les cinq champs sont facultatifs (sauf l'état, qui a une valeur par défaut valable partout) ; pour un accessoire, l'administrateur les laisse vides. Les seules contraintes de classe portent sur l'année (borne haute, et obligation pour un produit vintage) :
   - méthode `Product::validateManufactureYear(ExecutionContextInterface $context): void` annotée `#[Assert\Callback]` ;
   - si `manufactureYear !== null` et `manufactureYear > (int) (new \DateTimeImmutable())->format('Y')`, violation sur le chemin `manufactureYear`, message « L'année de fabrication ne peut pas être postérieure à l'année en cours. ».
   - **règle « vintage ⇒ année obligatoire »** (décision utilisateur du 2026-12-14), dans la même méthode : si `condition === ProductCondition::Vintage` et `manufactureYear === null`, violation sur le chemin `manufactureYear`, message « L'année de fabrication est obligatoire pour un instrument vintage. ». Pour un collectionneur, l'année est l'information qui fonde la valeur d'une pièce vintage. Cette règle ne dépend pas de la catégorie : un accessoire vintage (pédale, ampli) doit lui aussi avoir une année.
8. **Pas de copie dans le snapshot `OrderItem`.** Le snapshot (ADR 0001, décision 3) fige ce qui fait foi pour la commande : libellé, image, prix unitaire, quantité. Les caractéristiques sont descriptives ; elles ne servent ni au total ni au workflow, et l'email de confirmation comme l'historique client n'affichent que le snapshot. Lorsque l'état ou l'année importent juridiquement (instrument d'occasion ou vintage), l'usage est de les faire figurer dans le **nom** du produit, déjà copié (ex. « Parlor Antique 1931 »).
9. **Migration non destructive** : une seule migration `ALTER TABLE product ADD ...` ; les colonnes nullables reçoivent `NULL`, `product_condition` reçoit `'new'` et `left_handed` reçoit `0` grâce aux valeurs par défaut SQL. Aucune mise à jour de données dans la migration : les valeurs réalistes viennent des fixtures (`AppStory`). La méthode `down()` supprime l'index puis les cinq colonnes.
10. **Marques fictives dans les données de démo** (décision utilisateur du 2026-12-14) : `ProductFactory` et `AppStory` n'utilisent aucune marque réelle, par cohérence avec les noms pastiches des produits (« Stratus », « Lespaul ») et pour éviter tout usage de marques déposées. La colonne accepte n'importe quelle marque en saisie réelle.
11. **Constructeur inchangé** (`new Product(string $name, int $priceInCents, Category $category)`) : les cinq champs ont une valeur par défaut et des setters, ce qui ne casse ni `ProductFactory`, ni les tests existants, ni les appels futurs.

## Alternatives écartées

- **Entité `Brand`** (ManyToOne) : libellés garantis uniques et `EntityFilter` EasyAdmin prêt à l'emploi, mais il faudrait une table, une migration de plus, un CRUD, une factory, des règles de suppression (RESTRICT ?) et une étape de saisie supplémentaire pour l'administrateur, pour une information qui n'a aucun comportement propre. Le risque de doublons de libellé est limité par la normalisation (`trim`) et par le faible volume ; il reste accepté. À reconsidérer si l'on veut une page par marque (logo, description) — voir « Conséquences ».
- **État nullable** : obligerait chaque affichage et chaque filtre à traiter un quatrième cas « inconnu » sans valeur métier ; « neuf » est la valeur juste pour la quasi-totalité du stock d'une boutique.
- **État en `ENUM` SQL natif** (`columnDefinition`) : non portable, invisible pour le comparateur de schéma de Doctrine (`make:migration` régénère des différences), et l'ajout d'une valeur imposerait un `ALTER TABLE`. Le `VARCHAR(20)` + `enumType` est déjà la convention du projet (`OrderStatus`).
- **Colonne `condition`** protégée par des guillemets inverses : Doctrine ORM 3 ne protège pas les identifiants automatiquement ; un oubli dans une requête native casserait silencieusement. Le nom `product_condition` supprime le problème.
- **Borne haute d'année codée en dur** (`Range(max: 2026)`) : fausse dès 2027. **Contrainte `Expression`** : l'ExpressionLanguage n'a pas de fonction de date par défaut, il faudrait un fournisseur de fonctions sur mesure. **Service horloge (`ClockInterface`)** dans un validateur dédié : plus propre pour figer le temps en test, mais une classe de contrainte et un validateur pour une seule comparaison ; le test s'appuie sur l'année courante calculée dans le test, ce qui suffit.
- **Gaucher nullable** : trois états (`null` / `false` / `true`) sans bénéfice pour l'utilisateur et filtre plus complexe.
- **Contrainte de classe « champs d'instrument interdits pour la catégorie accessoires »** : elle dépendrait du slug `accessoires`, alors que les catégories sont éditables dans EasyAdmin (renommage = règle silencieusement désactivée). Elle serait en outre fausse : un jeu de cordes a un nombre de cordes, un étui ou une sangle peuvent être conçus pour gaucher. **Drapeau `Category::isInstrument`** : rendrait la règle robuste, mais ajoute une colonne et une notion métier non demandées pour un gain faible.
- **Héritage Doctrine** (`Product` → `Instrument` / `Accessory`, table unique ou jointe) : modèle plus « juste », mais casse le panier, le snapshot et EasyAdmin (un CRUD par sous-classe) pour cinq colonnes.
- **Colonne JSON `specs`** (attributs libres) : souple, mais ni typage, ni validation, ni index, et filtres en `JSON_EXTRACT`.
- **Copier les caractéristiques dans `OrderItem`** (colonnes ou JSON `productAttributes`) : alourdit le snapshot sans usage actuel ; ajout possible plus tard par une migration si une facture détaillée le demande.

## Conséquences

- **Schéma** : 5 colonnes et 1 index sur `product` ; nouvel enum `App\Enum\ProductCondition` ; schéma documenté dans `database-schema.md`.
- **Requêtes** : en DQL, le champ s'appelle `p.condition` ; en SQL natif, la colonne est `product_condition`. Le paramètre d'état se passe sous forme d'enum (`ProductCondition::Vintage`) ou de sa valeur `'vintage'`.
- **Catalogue (étape 6)** : filtres possibles par catégorie, marque, état, gaucher, nombre de cordes, plage d'années — à décider à l'étape 6, via un DTO `readonly` mappé par `#[MapQueryString]` et une méthode de `ProductRepository`. Le badge « Gaucher » ne s'affiche que si `leftHanded` est vrai ; les champs `null` ne s'affichent pas.
- **Back-office (étape 11)** : `TextField` (marque), `ChoiceField` alimenté par `ProductCondition::cases()` avec `label()` (état), `IntegerField` (année, cordes), `BooleanField` (gaucher, sans bascule en ligne dans la liste) ; filtres `TextFilter`, `ChoiceFilter`, `BooleanFilter`. La saisie libre de la marque reste un point d'attention (pas d'autocomplétion native sur une colonne texte).
- **Fixtures** : `ProductFactory` et `AppStory` doivent renseigner des valeurs réalistes avec des **marques fictives** (état et année cohérents avec le nom et la description, **année renseignée pour tout produit vintage**, l'état `vintage()` de la factory exigeant l'année, au moins un instrument gaucher, nombre de cordes pour les instruments, champs d'instrument vides pour les accessoires).
- **Traductions futures** (anglais, espagnol, néerlandais) : `ProductCondition::label()` renvoie du français en dur, comme `OrderStatus::label()` ; à remplacer par des clés de traduction à l'étape de traduction.
- **Évolution vers une entité `Brand`** : possible par une migration de données (`INSERT INTO brand SELECT DISTINCT brand ...` puis clé étrangère), sans changement d'URL publique.
