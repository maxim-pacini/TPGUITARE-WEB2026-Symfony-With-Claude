# Environnement de développement Docker

Stack de développement : cinq services orchestrés par `compose.yaml`, le PHP tourne dans le conteneur `php`. Toutes les commandes Symfony, Composer et PHPUnit s'exécutent dans ce conteneur. Ce document couvre le premier démarrage, les comptes de démo, la base de test et le dépannage. Les environnements de préproduction (GitHub Actions, VPS) relèvent de l'étape 13 et ne sont pas traités ici.

## 1. Prérequis

- **Windows 11 avec WSL2** (distribution Ubuntu). Procédure pas à pas : [PREREQUIS.md](../../PREREQUIS.md), sections 1 à 3.
- **Projet dans le système de fichiers Linux** (`/home/...`). Ne jamais le placer dans `/mnt/c/...` : les performances et les droits des volumes Docker en souffrent.
- **Docker Desktop démarré côté Windows**, avec l'intégration de la distribution WSL activée (PREREQUIS.md, section 5). Sans lui, toutes les commandes `docker` échouent (voir section 8).
- Git. Composer et Symfony CLI sont utiles en local, mais le projet s'exécute toujours dans Docker.

## 2. Services

| Service | Image | Port sur l'hôte | Rôle |
| --- | --- | --- | --- |
| `nginx` | `nginx:1.27-alpine` | **8000** → 80 | Sert `public/` (dont les uploads) et transmet le PHP à `php:9000` |
| `php` | construite depuis `docker/php/Dockerfile` (`php:8.5-fpm`) | aucun (9000 interne) | PHP-FPM, Composer, extensions `intl`, `pdo_mysql`, `gd`, `opcache`, `zip` |
| `database` | `mariadb:11.4` | aucun (3306 interne) | Base `app` (dev) et `app_test` (tests), volume `database_data` |
| `phpmyadmin` | `phpmyadmin:5` | **8080** → 80 | Interface d'administration de la base |
| `mailer` | `axllent/mailpit:latest` | **8025** (interface web) | Capture des emails envoyés par l'application (SMTP interne `mailer:1025`) |

Ports publiés : 8000, 8080 et 8025 uniquement, **liés à la boucle locale** (`127.0.0.1:...`) : ils ne sont pas joignables depuis le réseau local. La base et PHP-FPM ne sont joignables que depuis le réseau Compose.

Points de configuration (`compose.yaml`) :

- `HOST_UID` et `HOST_GID` (défaut `1000`) alignent l'utilisateur `www-data` du conteneur sur votre utilisateur WSL, pour que les fichiers générés restent modifiables. Vérifiez votre UID avec `id -u` ; si ce n'est pas 1000 : `HOST_UID=$(id -u) HOST_GID=$(id -g) docker compose up -d --build`.
- Identifiants de dev, surchargeables par un fichier `.env` Compose local non versionné : `DB_NAME` (défaut `app`), `DB_USER` (`app`), `DB_PASSWORD`, `DB_ROOT_PASSWORD`.
- `DATABASE_URL` et `MAILER_DSN` sont fixés dans le service `php` (`smtp://mailer:1025`).
- L'image `axllent/mailpit` est référencée par le tag `latest`, non épinglé : à figer avant la préproduction.

## 3. Premier démarrage

Depuis la racine du projet (chemin Linux) :

```bash
# 1. Construire et démarrer les cinq services
docker compose up -d --build

# 2. Générer APP_SECRET dans .env.local (fichier non versionné)
#    Attention : cette commande remplace le contenu de .env.local.
printf 'APP_SECRET=%s\n' "$(docker compose exec -T php php -r 'echo bin2hex(random_bytes(16));')" > .env.local

# 3. Installer les dépendances PHP (le conteneur monte le dépôt, vendor/ reste sur l'hôte)
docker compose exec php composer install

# 4. Appliquer les migrations sur la base de développement
docker compose exec php php bin/console doctrine:migrations:migrate -n

# 5. Créer la base de test et appliquer les migrations (voir section 5)
docker compose exec php php bin/console doctrine:database:create --env=test
docker compose exec php php bin/console doctrine:migrations:migrate --env=test -n

# 6. Charger les données de démo
docker compose exec php php bin/console doctrine:fixtures:load -n
```

Ouvrez ensuite `http://localhost:8000`.

Notes :

- La base `app` est créée par l'image MariaDB (`MARIADB_DATABASE`) au premier démarrage ; l'étape 4 ne la crée pas.
- `doctrine:fixtures:load` **vide la base avant de charger** les données, sauf avec `--append`. Il est donc à réserver à un environnement de démo.
- `.env.local` n'est jamais versionné (`.gitignore`). Chaque poste génère son propre secret.

## 4. Comptes de démo

Créés par `src/Story/AppStory.php` (chargés par `doctrine:fixtures:load`). Mot de passe commun : `demo1234`.

| Email | Rôle | Usage |
| --- | --- | --- |
| `admin@demo.test` | `ROLE_ADMIN` | Back-office `http://localhost:8000/admin` |
| `client@demo.test` | `ROLE_USER` | Client avec cinq commandes couvrant les statuts (en attente, payée, expédiée, annulée, remboursée) |
| 5 comptes aléatoires `…@demo.test` | `ROLE_USER` | Comptes de remplissage (même mot de passe) |

Le catalogue compte cinq catégories (électriques, acoustiques, classiques, basses, accessoires) et des produits de démo, dont des guitares vintage. Les marques sont fictives.

## 5. Base de test `app_test`

Les tests PHPUnit utilisent la base `app_test` : Doctrine ajoute le suffixe `_test` à `DATABASE_URL` en environnement `test` (`config/packages/doctrine.yaml`).

- **Script d'initialisation** : `docker/database/init/01-test-database.sh`. Il crée `app_test` et accorde à l'utilisateur applicatif les droits sur `app\_test%`. Il ne contient aucun mot de passe : il lit `MARIADB_DATABASE`, `MARIADB_USER` et `MARIADB_ROOT_PASSWORD` de l'image.
- **Quand il s'exécute** : uniquement au premier démarrage d'un volume vide (comportement de `docker-entrypoint-initdb.d`).
- **Volume existant** : rejouer le script. Il est idempotent (`CREATE DATABASE IF NOT EXISTS`, `GRANT` répétable) :

  ```bash
  docker compose exec database bash /docker-entrypoint-initdb.d/01-test-database.sh
  ```

- **Créer et migrer la base de test** (si elle n'existe pas encore) :

  ```bash
  docker compose exec php php bin/console doctrine:database:create --env=test
  docker compose exec php php bin/console doctrine:migrations:migrate --env=test -n
  ```

  Si `app_test` existe déjà, `doctrine:database:create` échoue avec « database exists ». Ce n'est pas une erreur grave : passez directement à la migration.

## 6. Commandes utiles

Toutes les commandes passent par le conteneur `php`.

```bash
# Démarrer / arrêter la stack
docker compose up -d --build
docker compose down

# Dépendances
docker compose exec php composer require <package>

# Lints (CLAUDE.md §3)
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/

# Migrations (jamais de doctrine:schema:update --force)
docker compose exec php php bin/console make:migration
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:migrations:status

# Données de démo
docker compose exec php php bin/console doctrine:fixtures:load -n

# Workflow de commande (sortie au format DOT ; 6 places, 5 transitions, refund a 2 origines)
docker compose exec php php bin/console workflow:dump order_process
docker compose exec php php bin/console debug:config framework workflows

# Routes
docker compose exec php php bin/console debug:router

# Tests (voir section 7)
docker compose exec php php bin/phpunit
docker compose exec php php bin/phpunit tests/Service/Order/OrderCreatorTest.php
docker compose exec php php bin/phpunit --filter nomDeLaMethode
```

Outils d'analyse statique, déclarés dans `composer.json` (scripts `phpstan`, `cs-check`, `cs-fix`, `qa`) :

```bash
docker compose exec php composer qa
```

Accès aux interfaces :

| Interface | URL |
| --- | --- |
| Site (via Nginx) | http://localhost:8000 |
| Back-office | http://localhost:8000/admin (`ROLE_ADMIN`) |
| phpMyAdmin | http://localhost:8080 (connexion manuelle : utilisateur `app` et mot de passe `DB_PASSWORD`, ou `root` et `DB_ROOT_PASSWORD` ; valeurs de dev dans `compose.yaml`) |
| Mailpit | http://localhost:8025 |

## 7. Emails et paiement factice

- **Emails** : tous les emails de l'application (dont la confirmation de commande) passent par le SMTP `mailer:1025` et s'affichent dans Mailpit (`http://localhost:8025`). Pour voir la confirmation, passez une commande, cliquez sur « Payer » puis « Simuler Succès ». L'email part après le commit de la transaction de paiement.
- **`FAKE_PAYMENT_ENABLED`** : active la passerelle factice. Valeurs : `1` en développement (`.env`) et en test (`.env.test`), `0` en production (`.env.prod`). Si elle vaut `0`, les routes `/paiement-factice/...` répondent 404 et « Payer » affiche le message « paiement momentanément indisponible ». Surcharge ponctuelle : `FAKE_PAYMENT_ENABLED=0` dans l'environnement ou le `.env.local`.
- Le paiement factice propose trois boutons : Simuler Succès (`pay`), Simuler Échec (la commande reste en attente, un message explique le refus), Simuler Abandon (`cancel`).

## 8. Dépannage

### `credsStore: desktop.exe` sous WSL (`exec format error`)

Sous WSL, `~/.docker/config.json` peut contenir :

```json
{
  "credsStore": "desktop.exe"
}
```

Cet assistant d'identification Windows peut faire échouer `pull` et `build` avec `exec format error`. Au moment de la rédaction, le `pull` de `nginx:1.27-alpine` réussissait avec et sans contournement : le symptôme n'a pas été reproduit. Deux solutions :

- retirer la ligne `credsStore` de `~/.docker/config.json` (le fichier doit rester un JSON valide, par exemple `{}`). Sans effet sur les images publiques utilisées ici ;
- ou pointer Docker vers une configuration vide, sans modifier `~/.docker` :

  ```bash
  mkdir -p ~/.docker-noauth && echo '{}' > ~/.docker-noauth/config.json
  DOCKER_CONFIG=~/.docker-noauth docker compose up -d --build
  ```

### Docker Desktop arrêté

Message typique : `error during connect ... dockerDesktopLinuxEngine ...`. Cause : Docker Desktop n'est pas lancé côté Windows, ou son intégration WSL est désactivée. Démarrez Docker Desktop, attendez l'état « running », puis relancez la commande.

### Port déjà utilisé

Les ports 8000, 8080 et 8025 doivent être libres. Un autre projet Docker ou un serveur local peut les occuper ; arrêtez-le ou modifiez le mapping dans `compose.yaml`.

### Miniatures obsolètes après rechargement des fixtures

Les images de démo (`demo-*`) sont recréées à chaque chargement, mais les miniatures générées par LiipImagine (`public/media/cache`) ne sont pas nettoyées. Supprimez le dossier si une image ne se met pas à jour.

## 9. Suite de tests longue

- La suite complète dure environ 9 minutes (mesure de la session principale, non revérifiée à la rédaction).
- **Ne jamais lancer deux `bin/phpunit` en parallèle** : ils partagent la base `app_test` et `var/test-uploads/products`.
- Pour une vérification ciblée, lancez un fichier ou un `--filter` (section 6).

## Limites d'upload et droits des dossiers publics

- Images produits : contrainte applicative de 5 Mo. Limites techniques proches : PHP `upload_max_filesize = 6M`, `post_max_size = 8M` (`docker/php/php.ini`) ; nginx `client_max_body_size 8M` (`docker/nginx/default.conf`, réponse 413 au-delà).
- `public/bundles` et `public/media` : dossiers en 775, fichiers en 664 (pas de 777). Utilisateur `www-data` des conteneurs = UID/GID 1000 (`HOST_UID`/`HOST_GID`), propriétaire des fichiers sur l'hôte ; nginx monte le projet en lecture seule. En préprod : propriétaire `www-data` (ou groupe partagé) sur `public/media` et `public/uploads/products`, jamais de 777.
