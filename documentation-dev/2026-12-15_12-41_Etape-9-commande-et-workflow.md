# Étape 9 — Commande et workflow `order_process`

- **Date** : 2026-12-15 12:41
- **Branche** : feature/09-commande-workflow

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, soumission des 4 questions métier à l'utilisateur, fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| architecte | opus | Conception (ADR 0003, plan d'implémentation, liste de tests) et 4 questions ouvertes |
| architecte | opus | Intégration des réponses de l'utilisateur dans l'ADR 0003 (acceptée) et dans « Décisions » de `MEMORY.md` |
| dev-symfony | sonnet | Workflow, marking store, création de commande transactionnelle, checkout verrouillé, voter, contrôleur, annulation, « Mes commandes », 5 commandes de démo ; lints OK, `workflow:dump` conforme, parcours curl complet ; bug `findByCustomer` trouvé et corrigé |
| testeur | sonnet | 153 tests ajoutés (unitaires, noyau, fonctionnels, démo) ; 321 tests, 0 échec ; aucun bug |
| verificateur | haiku | Lints, `workflow:dump`, PHPUnit, contrôles statiques : OK |

**Échecs et reprises** : aucun. (`OrderRepository::findByCustomer()` ne renvoyait rien — entité passée en paramètre alors que l'id est en `BINARY(16)` ; corrigé par `dev-symfony` en typant le paramètre `uuid`, test de non-régression ajouté.)

## Fichier(s) modifié(s)

- `config/packages/workflow.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `src/Workflow/OrderStatusMarkingStore.php` — créé
- `src/Service/Order/OrderLine.php` — créé
- `src/Service/Order/OrderCreator.php` — créé
- `src/Service/Order/CheckoutService.php` — créé
- `src/Service/Order/OrderCancellation.php` — créé
- `src/Service/Cart/CartService.php` — modifié
- `src/Exception/EmptyCartException.php` — créé
- `src/Exception/CartChangedException.php` — créé
- `src/Exception/CheckoutInProgressException.php` — créé
- `src/Security/Voter/OrderVoter.php` — créé
- `src/Controller/OrderController.php` — créé
- `src/Repository/OrderRepository.php` — modifié
- `src/Story/AppStory.php` — modifié
- `templates/order/show.html.twig` — créé
- `templates/order/index.html.twig` — créé
- `templates/components/CartLiveComponent.html.twig` — modifié
- `templates/base.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `docs/architecture/decisions/0003-workflow-commande.md` — créé
- `tests/Support/CreeCommandes.php` — créé
- `tests/Workflow/OrderStatusMarkingStoreTest.php` — créé
- `tests/Workflow/OrderProcessWorkflowTest.php` — créé
- `tests/Architecture/OrderStatusEncapsulationTest.php` — créé
- `tests/Entity/OrderTest.php` — créé
- `tests/Entity/OrderItemTest.php` — créé
- `tests/Security/Voter/OrderVoterTest.php` — créé
- `tests/Service/Order/OrderLineTest.php` — créé
- `tests/Service/Order/OrderCreatorTest.php` — créé
- `tests/Service/Order/CheckoutServiceTest.php` — créé
- `tests/Service/Order/OrderCancellationTest.php` — créé
- `tests/Service/OrderReferenceGeneratorTest.php` — créé
- `tests/Service/Cart/CartServiceRawItemsTest.php` — créé
- `tests/Repository/OrderRepositoryTest.php` — créé
- `tests/Controller/OrderControllerTest.php` — créé
- `tests/Story/AppStoryCommandesTest.php` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `documentation-dev/2026-12-15_12-41_Etape-9-commande-et-workflow.md` — créé

## Résumé des changements

- `state_machine` `order_process` : 6 places (`OrderStatus::*`), transitions `checkout`, `pay`, `cancel`, `ship`, `refund` (depuis `paid` et `shipped`) ; statut écrit uniquement par `OrderStatusMarkingStore` (aucun setter).
- `OrderCreator` : création en transaction (référence `CMD-AAAA-NNNNNN`, snapshot `OrderItem`, `checkout`) ; `CheckoutService` : verrou anti-double envoi, contrôle du stock avant la transaction, panier vidé après le commit ; stock non décrémenté (étape 10).
- `POST /commande`, `GET /commande/{id}` (propriétaire seul, 404 sinon), `POST /commande/{id}/annuler` (client, commande en attente), `GET /mes-commandes`, `GET /panier/connexion` ; CSRF sur chaque formulaire ; bouton « Payer » inactif en attendant l'étape 10.
- 5 commandes de démo pour `client@demo.test`, une par état final ou intermédiaire, toutes passées par le workflow.

## Raison

Étape 9 de `PLAN.md`, CLAUDE.md §4.1 et §4.3, ADR 0003 et décisions utilisateur du 2026-12-15 (panier vidé à la création, pas d'expiration, annulation client, « Mes commandes », `ship`/`refund` réservés à l'admin, remise en stock automatique si non expédiée).

## Vérification

`verificateur` : **OK**. `lint:container`, `lint:twig` (17 fichiers), `lint:yaml` (34 fichiers) ; `workflow:dump order_process` conforme ; PHPUnit : 321 tests, 1048 assertions, 0 échec, 5 incomplets (attendus : `/admin` sans route). Contrôles statiques sans violation.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Décisions » (par `architecte`), « Point de reprise », « À faire », « Points ouverts » (durée de la suite de tests, sélecteurs CSS des tests, tests unitaires en attente soldés).

## Message de commit proposé

```
feat: ajouter la commande (OrderCreator, checkout, annulation, mes commandes) et le workflow order_process
```
