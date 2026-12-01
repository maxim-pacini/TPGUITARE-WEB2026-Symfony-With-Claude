# Étape 1 — Stack Docker de dev

- **Date** : 2026-12-01 15:10
- **Branche** : feature/03-devops-install-docker

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, contrôle `docker compose config` / `ps`, mise à jour de `PLAN.md` et `.claude/MEMORY.md`, rédaction de la fiche |
| devops | sonnet | Création de `compose.yaml` et du dossier `docker/`, build et démarrage de la stack, vérifications — OK |

**Échecs et reprises** : premier `docker compose up` en échec (`docker-credential-desktop.exe: exec format error`, dû à `"credsStore": "desktop.exe"` dans `~/.docker/config.json`). Contourné par `devops` avec un `DOCKER_CONFIG` temporaire vide pour les pulls, sans modifier la configuration de l'utilisateur.

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/php.ini` — créé
- `docker/nginx/default.conf` — créé
- `PLAN.md` — modifié (étape 1 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- 5 services : `nginx` (1.27-alpine, port 8000), `php` (image construite depuis `php:8.5-fpm`), `database` (MariaDB 11.4, volume `database_data`, healthcheck, 3306 non exposé), `phpmyadmin` (port 8080), `mailer` (Mailpit, UI 8025, SMTP interne `mailer:1025`).
- Dockerfile PHP : extensions `intl`, `pdo_mysql`, `gd`, `opcache`, `zip` ; Composer 2, git, unzip ; `www-data` réaligné sur UID/GID 1000 (fichiers générés appartenant à l'utilisateur hôte).
- `php.ini` de dev : `memory_limit` 512M, uploads 10M / POST 12M, fuseau Europe/Paris.
- Nginx : racine `public/`, front controller `index.php`, `client_max_body_size` 12M, `/uploads/products/` servi directement.
- Identifiants de dev en valeurs par défaut `${VAR:-défaut}` dans `compose.yaml` ; `DATABASE_URL` et `MAILER_DSN` passés au conteneur `php`. Aucun `.env` / `.env.local` créé.

## Raison

Étape 1 de `PLAN.md` : disposer d'une stack de dev isolée (séparation nginx / php-fpm) avant de générer le squelette Symfony 7.4 (étape 2).

## Vérification

`verificateur` : **non exécutable** (pas encore de squelette Symfony : ni `bin/console`, ni PHPUnit) — à lancer dès l'étape 2.
Contrôles effectués : `docker compose config -q` OK ; `docker compose ps` : `database` et `mailer` healthy, `nginx`, `php`, `phpmyadmin` Up ; PHP 8.5.13, Composer 2.11.3 ; phpMyAdmin et Mailpit répondent 200 ; `localhost:8000` répond 404 (attendu sans `public/index.php`).

Points ouverts : Imagick non installé (`gd` suffit pour LiipImagine) ; tag Mailpit `latest` à épingler ; `composer create-project` devra passer par un dossier temporaire (racine non vide) ; note `credsStore` à documenter dans `docs/devops/docker-setup.md`.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire », « Points ouverts ».

## Message de commit proposé

```
feat: ajouter la stack Docker de dev (nginx, php 8.5-fpm, MariaDB 11.4, phpMyAdmin, Mailpit)
```
