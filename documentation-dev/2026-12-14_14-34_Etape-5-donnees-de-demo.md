# Étape 5 — Données de démo et base de test

- **Date** : 2026-12-14 14:34
- **Branche** : feature/05-install-buddles-migration

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, recueil de la décision de l'utilisateur sur la base de test (script d'init Docker), rédaction de la fiche et de la mémoire |
| testeur | sonnet | Factories Foundry, story de démo, images de fixtures, chargement des fixtures vérifié deux fois ; base de test bloquée (erreur 1044), décision remontée |
| verificateur | haiku | Contrôle intermédiaire des fixtures : **OK** |
| devops | sonnet | Script d'init MariaDB `app_test%` monté dans `compose.yaml`, GRANT appliqué une fois sur le volume existant, migrations en env test OK |
| testeur (reprise) | sonnet | `AppStoryTest` (7 tests, 115 assertions), dossier d'uploads paramétrable pour isoler les images de test |
| verificateur | haiku | Contrôle final : **OK** |

**Échecs et reprises** : première tentative de test bloquée, l'utilisateur `app` n'avait pas le droit de créer `app_test` (1044). L'utilisateur a choisi le script d'init Docker, `devops` l'a mis en place, puis `testeur` a repris.

## Fichier(s) modifié(s)

- `src/Factory/UserFactory.php` — créé
- `src/Factory/CategoryFactory.php` — créé
- `src/Factory/ProductFactory.php` — créé
- `src/Story/AppStory.php` — modifié (squelette de recette remplacé par la story de démo)
- `src/DataFixtures/AppFixtures.php` — modifié (appelle `AppStory`)
- `fixtures/images/accessoire-cable.jpg` — créé
- `fixtures/images/basse.jpg` — créé
- `fixtures/images/guitare-acoustique.jpg` — créé
- `fixtures/images/guitare-classique.jpg` — créé
- `fixtures/images/guitare-electrique-rouge.jpg` — créé
- `fixtures/images/guitare-electrique-sunburst.jpg` — créé
- `fixtures/images/mediators.jpg` — créé
- `config/services.yaml` — modifié (paramètre `app.demo_uploads_dir`, surchargé en `when@test`)
- `tests/Story/AppStoryTest.php` — créé
- `docker/database/init/01-test-database.sh` — créé
- `compose.yaml` — modifié (montage de `docker/database/init` dans `/docker-entrypoint-initdb.d`, lecture seule)
- `PLAN.md` — modifié (cases de l'étape 5 cochées)
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-14_14-34_Etape-5-donnees-de-demo.md` — créé

## Résumé des changements

- Une seule voie de chargement : `AppFixtures` appelle `AppStory`.
- La story crée 5 catégories (électriques, acoustiques, classiques, basses, accessoires) et 34 produits en français, de 5,90 € à 8 900 €. Quatre produits ont un stock de 0, cinq un stock de 1, et 12 n'ont pas d'image.
- Comptes de démo : `admin@demo.test` (ROLE_ADMIN), `client@demo.test` et 5 clients aléatoires. Mot de passe de démo `demo1234`, haché par la factory.
- Les 7 images générées avec GD sont versionnées dans `fixtures/images/`. Au chargement, elles sont copiées vers `public/uploads/products/demo-<hex>.jpg`, après suppression des seuls fichiers `demo-*`.
- Aucune commande de démo : le workflow `order_process` n'existe qu'à l'étape 9, et le panier vit en session.
- Base de test `app_test` : un script d'init versionné accorde à l'utilisateur applicatif les droits sur `app_test%`. Il ne s'exécute que sur un volume neuf, c'est pourquoi le GRANT a aussi été appliqué une fois à la main.
- `AppStoryTest` vérifie les catégories et leurs slugs, le nombre de produits, le compte admin et son mot de passe haché, le client, les prix et stocks positifs, et la présence d'une rupture de stock. En test, les images vont dans `var/test-uploads/`, supprimé dans `tearDown`.

## Raison

Étape 5 de `PLAN.md` : disposer de données de démo réalistes (thème guitares) pour le catalogue, l'admin et les tests. La base de test devait aussi fonctionner, puisque les tests PHPUnit sont exigés sur les parties critiques.

## Vérification

Verdict de `verificateur` : **OK**. Lints OK. `schema:validate` OK en dev et en test. `doctrine:fixtures:load -n` OK. PHPUnit : 7 tests verts, 115 assertions. `docker compose config -q` et `bash -n` OK. Le dossier de dev n'est pas pollué par les tests, et aucun mot de passe n'est en dur.

Non testé : l'exécution automatique du script d'init sur un volume neuf, qui demanderait de supprimer le volume.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Décisions », « Points ouverts ».

## Message de commit proposé

```
feat: ajouter les données de démo (factories Foundry, story, images) et la base de test PHPUnit
```
