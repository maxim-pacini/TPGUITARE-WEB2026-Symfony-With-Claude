# Caractéristiques des guitares sur Product

- **Date** : 2026-12-14 14:44
- **Branche** : feature/05-install-buddles-migration

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, recueil des décisions de l'utilisateur (marques fictives, année min. 1800, vintage ⇒ année obligatoire), alignement du message de validation vintage sur l'ADR, rédaction de la fiche et de la mémoire |
| architecte | opus | Conception, ADR 0002, mise à jour de `database-schema.md` et de la mémoire |
| architecte (reprise) | opus | Intégration des décisions de l'utilisateur dans l'ADR 0002 (décisions 7 et 10) |
| dev-symfony | sonnet | Enum `ProductCondition`, 5 champs et contrainte `#[Assert\Callback]` sur `Product` ; mapping valide |
| migrations | sonnet | `Version20261214134127` relue, appliquée en dev et en test ; 34 produits existants aux valeurs par défaut ; migration réversible, aucun écart de schéma |
| testeur | sonnet | `ProductFactory` et `AppStory` complétées (marques fictives), `ProductConditionTest`, `ProductTest`, 6 tests ajoutés à `AppStoryTest` ; 30 tests verts |
| verificateur | haiku | Lints, `schema:validate` en dev et en test, migrations, fixtures, PHPUnit, contrôles statiques : **OK** |

**Échecs et reprises** : le message de la règle vintage différait de l'ADR (brief de la session principale publié avant la mise à jour de l'ADR). Il a été corrigé dans `Product.php` par la session principale et par `dev-symfony`, avec un résultat identique.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0002-caracteristiques-guitares.md` — créé
- `docs/architecture/database-schema.md` — modifié
- `src/Enum/ProductCondition.php` — créé
- `src/Entity/Product.php` — modifié
- `migrations/Version20261214134127.php` — créé
- `src/Factory/ProductFactory.php` — modifié
- `src/Story/AppStory.php` — modifié
- `tests/Enum/ProductConditionTest.php` — créé
- `tests/Entity/ProductTest.php` — créé
- `tests/Story/AppStoryTest.php` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-14_14-44_Caracteristiques-guitares-Product.md` — créé

## Résumé des changements

- `brand` : `VARCHAR(100)` nullable, indexé (`idx_product_brand`), sans entité `Brand`. Le setter applique `trim` et convertit `''` en `null`.
- `manufactureYear` : `SMALLINT UNSIGNED` nullable. L'année doit être au moins 1800 et pas au-delà de l'année en cours, vérifiée par `#[Assert\Callback]`. Elle est obligatoire si l'état est `vintage`.
- `condition` : enum `ProductCondition` (`new` / `used` / `vintage`, libellés Neuf / Occasion / Vintage), défaut `new`. La colonne s'appelle `product_condition`, car `CONDITION` est un mot réservé de MariaDB.
- `leftHanded` : booléen, défaut `false`.
- `stringCount` : `SMALLINT UNSIGNED` nullable, entre 4 et 12.
- Aucune règle ne dépend de la catégorie, et ces champs ne sont pas copiés dans le snapshot `OrderItem`.
- Données de démo :
  - marques fictives ;
  - 4 produits vintage avec leur année, 1 d'occasion, 2 pour gaucher ;
  - nombre de cordes : 6 pour les guitares, 12 pour la douze cordes, 4 ou 5 pour les basses, 6 pour les jeux de cordes.
  - La « Stratus Vintage 1962 Reissue » reste neuve et sans année, puisque c'est une réédition.

## Raison

Le public visé (passionnés et collectionneurs) cherche par marque, état, année et latéralité. L'utilisateur a demandé ces champs avant l'étape 6 (catalogue et filtres).

## Vérification

Verdict de `verificateur` : **OK**. Lints OK. `schema:validate` synchronisé en dev et en test. 2 migrations exécutées, aucun changement en attente. `doctrine:fixtures:load -n` OK. PHPUnit : 30 tests, 260 assertions, tous verts. `strict_types` partout, aucun `float`, aucune colonne `condition`, aucune marque réelle.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions » (par `architecte`), « Points ouverts ».

## Message de commit proposé

```
feat: ajouter les caractéristiques des guitares sur Product (marque, année, état, gaucher, cordes)
```
