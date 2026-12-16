# Étape 7 — Authentification durcie après audit

- **Date** : 2026-12-15 09:35
- **Branche** : feature/07-authentification

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration sur deux sessions (14 et 15 décembre), rédaction de la fiche, mise à jour de `MEMORY.md` et `PLAN.md` |
| dev-symfony | sonnet | Connexion `/connexion`, déconnexion POST `/deconnexion`, inscription `/inscription` (DTO `RegistrationData` + service `UserRegistration`), provider entity `User`, remember_me |
| migrations | sonnet | Migration `Version20261214150256` (champ `isBlocked`), appliquée en dev et en test |
| devops | sonnet | En-têtes de sécurité nginx, retrait du bloc CDN FrankenPHP |
| testeur | sonnet | Tests de l'authentification (contrôleur, DTO, entité, subscriber, checker, service) |
| auditeur-securite | opus | Premier audit : correctifs retenus par l'utilisateur (en-têtes, `when@prod`, `/admin` en `IS_AUTHENTICATED_FULLY`, CSRF, limitation des tentatives, blocage de compte) |
| dev-symfony | sonnet | Correctifs du premier audit (`login_throttling`, limiteur `registration`, `UserChecker`, `isBlocked`, etc.) |
| auditeur-securite | opus | Contre-audit : 6 points N1 à N6 |
| dev-symfony | sonnet | Correctifs N1 à N6 (session interrompue avant le compte rendu le 14/12) |
| dev-symfony | sonnet | Reprise le 15/12 : relecture de N1 à N6, lints dev et prod OK, sondes curl N1 (temps indiscernables, ~0,45 s) et N4 (message « bloqué » seulement avec le bon mot de passe), 2 retouches cosmétiques |
| testeur | sonnet | 3 tests obsolètes adaptés (hachage unique, `checkPostAuth`), tests ajoutés pour N2, N4 et N6 ; 113 tests, 0 échec |
| verificateur | haiku | Lints + PHPUnit : OK |

**Échecs et reprises** : le 14/12, la session a été interrompue à la demande de l'utilisateur pendant les correctifs N1 à N6, avant le compte rendu de `dev-symfony`. Le 15/12, la reprise de `dev-symfony` a d'abord échoué faute de Docker (Docker Desktop arrêté) : relecture seule, puis vérifications refaites une fois la stack démarrée.

## Fichier(s) modifié(s)

- `.env` — modifié
- `assets/styles/app.css` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/lock.yaml` — créé
- `config/packages/rate_limiter.yaml` — créé
- `config/packages/security.yaml` — modifié
- `config/packages/translation.yaml` — modifié
- `config/packages/twig.yaml` — modifié
- `config/reference.php` — modifié
- `docker/nginx/default.conf` — modifié
- `migrations/Version20261214150256.php` — créé
- `src/Controller/SecurityController.php` — créé
- `src/Dto/RegistrationData.php` — créé
- `src/Entity/User.php` — modifié
- `src/EventSubscriber/LoginTimingSubscriber.php` — créé
- `src/Exception/EmailAlreadyUsedException.php` — créé
- `src/Exception/TooManyRegistrationsException.php` — créé
- `src/Factory/UserFactory.php` — modifié
- `src/Form/RegistrationFormType.php` — créé
- `src/Security/UserChecker.php` — créé
- `src/Service/Security/UserRegistration.php` — créé
- `symfony.lock` — modifié
- `templates/base.html.twig` — modifié
- `templates/form/theme.html.twig` — créé
- `templates/security/login.html.twig` — créé
- `templates/security/register.html.twig` — créé
- `tests/Controller/SecurityControllerTest.php` — créé
- `tests/Dto/RegistrationDataTest.php` — créé
- `tests/Entity/UserTest.php` — créé
- `tests/EventSubscriber/LoginTimingSubscriberTest.php` — créé
- `tests/Security/UserCheckerTest.php` — créé
- `tests/Service/Security/UserRegistrationTest.php` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `documentation-dev/2026-12-15_09-35_Etape-7-authentification.md` — créé

## Résumé des changements

- Connexion, déconnexion (POST + CSRF), inscription (DTO validé, mot de passe de 12 caractères minimum + `NotCompromisedPassword`, compte actif immédiatement), « Se souvenir de moi ».
- Provider entity `User` (propriété `email`), rôles `ROLE_USER` / `ROLE_ADMIN`, `/admin` réservé à `ROLE_ADMIN` + `IS_AUTHENTICATED_FULLY`.
- Blocage de compte : champ `isBlocked` + `UserChecker` (contrôle dans `checkPostAuth`, donc message « bloqué » seulement après le bon mot de passe).
- Limitation des tentatives : `login_throttling` 5/15 min, limiteurs `registration` (5/h) et `registration_attempt` (20/h), `symfony/lock` (`LOCK_DSN=flock`) pour l'inscription concurrente sans erreur 500.
- Masquage de l'énumération par le temps de réponse : un seul hachage factice dans `LoginTimingSubscriber` si l'email est inconnu.
- `User::isEqualTo` compare email, mot de passe, `isBlocked` et rôles triés : la session est invalidée après une rétrogradation ou un blocage.
- En-têtes de sécurité nginx, `when@prod` (trusted hosts/proxies, cookies `Secure`), `TRUSTED_PROXIES` vide en attendant l'étape 13.

## Raison

Étape 7 de `PLAN.md` : authentification sécurisée, durcie par deux passes d'`auditeur-securite` (audit puis contre-audit) comme l'exige CLAUDE.md §4.5.

## Vérification

`verificateur` : **OK**. `lint:container`, `lint:twig` (11 fichiers) et `lint:yaml` (34 fichiers) passent ; PHPUnit : 113 tests, 471 assertions, 0 échec, 5 incomplets (attendus : `/admin` sans route avant EasyAdmin).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « À faire » (étape 7 cochée), « Points ouverts » (provider `users_in_memory` résolu, tests `/admin` incomplets).

## Message de commit proposé

```
feat: ajouter l'authentification (connexion, inscription, déconnexion, se souvenir de moi) durcie après audit
```
