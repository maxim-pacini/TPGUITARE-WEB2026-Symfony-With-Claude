# Design « À fleur de cordes » (maquette Figma Fretwood)

- **Date** : 2026-12-16 11:36
- **Branche** : design/v1

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | Analyse de la maquette `fretwood-design/` (React + Vite + Tailwind), recueil des décisions utilisateur, brief, rédaction de la fiche et de la mémoire |
| dev-symfony | sonnet (Sonnet 5.5) | Charte en CSS pur, templates publics, nom de boutique, polices auto-hébergées, bannière, photos de démo ; lints, `composer qa`, fixtures, tests ciblés (76 OK) et pages en 200 — OK |
| verificateur | haiku (claude-haiku-5-5) | Lints (conteneur, 32 Twig, 34 YAML), `composer qa`, PHPUnit complet 541 tests — OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `.gitignore` — modifié
- `assets/styles/app.css` — modifié
- `assets/fonts/` (16 fichiers woff2 DM Sans et Playfair Display, latin et latin-ext) — créé
- `assets/fonts/OFL-dm-sans.txt` — créé
- `assets/fonts/OFL-playfair-display.txt` — créé
- `assets/images/hero.webp` — créé
- `fixtures/images/acoustique-auditorium.webp` — créé
- `fixtures/images/acoustique-dreadnought.webp` — créé
- `fixtures/images/electrique-demi-caisse.webp` — créé
- `fixtures/images/electrique-single-cut-cerise.webp` — créé
- `fixtures/images/electrique-strat-sunburst.webp` — créé
- `fixtures/images/electrique-tele-blonde.webp` — créé
- `config/packages/liip_imagine.yaml` — modifié
- `src/Controller/Admin/DashboardController.php` — modifié
- `src/Story/AppStory.php` — modifié
- `templates/base.html.twig` — modifié
- `templates/_logo.html.twig` — créé
- `templates/_icons/arrow.html.twig` — créé
- `templates/_icons/bag.html.twig` — créé
- `templates/_icons/diagonal.html.twig` — créé
- `templates/_icons/mark.html.twig` — créé
- `templates/catalog/index.html.twig` — modifié
- `templates/catalog/_card.html.twig` — modifié
- `templates/catalog/_badges.html.twig` — modifié
- `templates/catalog/product.html.twig` — modifié
- `templates/components/CartCounter.html.twig` — modifié
- `templates/email/order_confirmation.html.twig` — modifié
- `templates/email/order_confirmation.txt.twig` — modifié
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Maquette Figma Make « Fretwood » reprise en **habillage seul** : CSS pur servi par AssetMapper (variables de couleur paper/card/ink/muted/pine/stone/line, grilles responsives, `focus-visible`, `prefers-reduced-motion`), sans Tailwind ni Node, appliqué à toutes les pages publiques (catalogue, fiche, panier, commandes, paiement factice, connexion, inscription). Back-office inchangé hormis le titre.
- Nom de boutique **« À fleur de cordes »** partout (en-tête, titre, pied, emails, tableau de bord admin) ; le nom « Fretwood » n'apparaît pas.
- Polices DM Sans et Playfair Display **auto-hébergées** (woff2, `font-display: swap`, licences OFL), aucun appel externe ; CSP nginx inchangée.
- Bannière « Bon bois. Beau son. » sur l'accueil (sans catégorie, page 1), via `<img>` et `asset()`, sans style inline.
- Cartes : image ratio 1,38, marque · année, nom en serif, badges (dont `badge-vintage`), prix et bouton Live « Ajouter au panier » (textuel). Miniature Liip `product_thumbnail` 300 → 480 px.
- 6 photos de la maquette (sans logo) utilisées pour les guitares électriques et acoustiques de démo ; marques fictives conservées ; anciennes silhouettes GD laissées dans `fixtures/images/`.
- `fretwood-design/` ignoré par Git (source non versionnée).

## Raison

Demande de l'utilisateur : intégrer un design Figma préfait. Décisions utilisateur : nom « À fleur de cordes », habillage seul, bannière + photos de démo, polices auto-hébergées.

## Vérification

Verdict de `verificateur` : **OK** — lints conteneur/Twig/YAML, `composer qa` (0 fichier CS, PHPStan sans erreur), PHPUnit `OK (541 tests, 1936 assertions)` en 9 min 41. Non vérifié : rendu visuel dans un navigateur (contraste, mobile, tableau du panier sur petit écran).

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, À faire, Décisions, Points ouverts.

## Message de commit proposé

```
feat: appliquer la charte « À fleur de cordes » (polices auto-hébergées, bannière, cartes, photos de démo)
```
