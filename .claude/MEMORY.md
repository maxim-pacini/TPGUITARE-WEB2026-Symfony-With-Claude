# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-01** — Branche `feature/01-choice-instruments`. Étape 0 de `PLAN.md` terminée : famille d'instruments, public cible et langues décidés (voir « Décisions »). `CLAUDE.md` complété (thème, renvois vers le cahier des charges et `PLAN.md`, avertissement WSL, ImportMap et workflow dans la stack, tests exigés, §4.5 Sécurité). Dépôt toujours en pré-installation : documentation et configuration uniquement. Environnement vérifié le 2026-11-30 : Docker 29.9.3, Compose v5.7.1, ports 8000/8080/8025/3306 libres. Aucun squelette Symfony, aucun `compose.yaml`, aucun test. Prochaine étape : étape 1 (stack Docker, agent `devops`) de `PLAN.md`.

## À faire

- [ ] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [ ] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **guitares** (et matériel pour guitare) (2026-12-01).
- Public cible : passionnés de musique et collectionneurs d'instruments rares ; vente de matériel pour guitare (2026-12-01).
- Langues de la future traduction : anglais, espagnol, néerlandais (2026-12-01).

## Points ouverts

- Entité catégorie / type d'instrument (ex. : électrique, acoustique, classique, basse, accessoires) : **à décider à l'étape 4** — ne pas inventer.
