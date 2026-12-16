# Report des décisions de l'étape 0 et amélioration du CLAUDE.md

- **Date** : 2026-12-01 14:19
- **Branche** : feature/01-choice-instruments

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Analyse du dépôt (`/init`), propositions d'amélioration, application des corrections, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié
- `documentation-dev/2026-12-01_14-19_Decisions-etape-0-et-CLAUDE-md.md` — créé

## Résumé des changements

- `.claude/MEMORY.md` : famille d'instruments (guitares), public cible et langues de traduction (anglais, espagnol, néerlandais) passés de « Points ouverts » à « Décisions » ; nouveau point ouvert sur l'entité catégorie / type d'instrument ; « Point de reprise » mis à jour (date et branche du jour).
- `PLAN.md` : cases de l'étape 0 cochées.
- `CLAUDE.md` :
  - §1 : thème (guitares), renvois vers le cahier des charges et `PLAN.md` ;
  - §2.1 : avertissement WSL (`/home/...`, jamais `/mnt/c/...`) ;
  - §2.2 : ImportMap et `symfony/workflow` ajoutés à la stack ;
  - §3 : tests exigés sur les parties critiques ;
  - §4.1 : entité catégorie / type d'instrument non encore décidée ;
  - §4.5 (nouveau) : règles de sécurité reprises du cahier des charges.

## Raison

Les choix de l'étape 0 avaient été faits dans le `README.md` (commit `a6a4b16`), mais `.claude/MEMORY.md` les marquait toujours « à définir — ne pas inventer », ce qui aurait bloqué les agents (notamment pour les fixtures). `CLAUDE.md` ne renvoyait pas vers le cahier des charges ni `PLAN.md`, et ne reprenait pas les exigences de sécurité et de tests.

## Vérification

Sans objet (documentation uniquement, aucun code modifié).

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise », « Décisions », « Points ouverts ».

## Message de commit proposé

```
docs: reporte les décisions de l'étape 0 et complète le CLAUDE.md
```
