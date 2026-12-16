# Étape 6 — Catalogue public

- **Date** : 2026-12-14 14:59
- **Branche** : feature/06-catalogue

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, recueil des décisions de l'utilisateur (filtre par catégorie seul, 12 produits par page, CSS maison), consignation dans la mémoire, rédaction de la fiche |
| dev-symfony | sonnet | Layout, CSS, contrôleur, DTO de pagination, service catalogue, repositories, extension Twig de prix, composant de navigation, templates ; codes HTTP vérifiés à la main |
| testeur | sonnet | 24 tests : prix (unitaire), service catalogue (intégration), contrôleur (fonctionnel) ; aucun bug trouvé |
| verificateur | haiku | Lints, `schema:validate`, routes, fixtures, PHPUnit (54 tests), sondes HTTP, contrôles statiques : **OK** |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `src/Controller/CatalogController.php` — créé
- `src/Dto/CatalogQuery.php` — créé
- `src/Service/Catalog/ProductCatalog.php` — créé
- `src/Service/Catalog/ProductPage.php` — créé
- `src/Repository/ProductRepository.php` — modifié (`paginateCatalog()`)
- `src/Repository/CategoryRepository.php` — modifié (`findAllOrderedByName()`)
- `src/Twig/PriceExtension.php` — créé
- `src/Twig/Components/CategoryNav.php` — créé
- `templates/base.html.twig` — modifié
- `templates/components/CategoryNav.html.twig` — créé
- `templates/catalog/index.html.twig` — créé
- `templates/catalog/product.html.twig` — créé
- `templates/catalog/_card.html.twig` — créé
- `templates/catalog/_image.html.twig` — créé
- `templates/catalog/_badges.html.twig` — créé
- `templates/catalog/_pagination.html.twig` — créé
- `config/packages/liip_imagine.yaml` — modifié (filtre `product_detail`, 800×800)
- `assets/styles/app.css` — modifié (réécrit : thème sombre / bois, grille responsive)
- `assets/app.js` — modifié (`console.log` de démo retiré)
- `tests/Twig/PriceExtensionTest.php` — créé
- `tests/Service/Catalog/ProductCatalogTest.php` — créé
- `tests/Controller/CatalogControllerTest.php` — créé
- `PLAN.md` — modifié (cases de l'étape 6 cochées)
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-14_14-59_Etape-6-catalogue-public.md` — créé

## Résumé des changements

- Boutique fictive « Lutherie du Marais ». Layout en français avec en-tête, navigation par catégorie (composant Twig `CategoryNav`), pied de page et lien d'évitement.
- Routes :
  - `/` : catalogue ;
  - `/categorie/{slug}` : catalogue filtré, 404 si le slug est inconnu ;
  - `/produit/{id}` : fiche produit, UUID uniquement, 404 sinon.
- Pagination de 12 produits par page, via le `Paginator` de Doctrine. `?page` est lu par `#[MapQueryString]` dans le DTO `readonly` `CatalogQuery`. Une page à 0, non numérique ou au-delà de la dernière renvoie 404. Un catalogue vide s'affiche en page 1 (200).
- Contrôleurs maigres : la requête paginée est dans `ProductRepository`, avec jointure de la catégorie (pas de N+1) et un tri stable `createdAt DESC, id`. La logique de page est dans `ProductCatalog`.
- Le filtre Twig `price` formate les centimes en euros (`1 890,00 €`) avec `intdiv` et modulo sur des entiers, sans float.
- Cartes et fiche :
  - miniatures LiipImagine, avec un placeholder CSS quand le produit n'a pas d'image ;
  - badges d'état, « Pour gaucher », « Rupture de stock » et « Dernier exemplaire » ;
  - caractéristiques des guitares sur la fiche ;
  - aucun bouton panier, prévu à l'étape 8.

## Raison

Étape 6 de `PLAN.md` et module « Catalogue » du cahier des charges (liste, détail, miniatures, URL avec UUID, contrôleurs maigres).

## Vérification

Verdict de `verificateur` : **OK**. Lints OK (8 templates, 32 YAML). `schema:validate` OK. PHPUnit : 54 tests, 337 assertions, tous verts. Codes HTTP conformes (200 / 404). Aucun `float`, `fetch(` ou `setStatus(`. Aucune requête Doctrine ni `$request->query` dans les contrôleurs.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions » (choix du catalogue), « Points ouverts ».

## Message de commit proposé

```
feat: ajouter le catalogue public (liste paginée, filtre par catégorie, fiche produit) et le thème CSS
```
