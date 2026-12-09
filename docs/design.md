# Système visuel de KIINI SAWA

Un seul style pour toutes les pages de l'application. Les valeurs sont dans `templates/base.html.twig` (`:root`),
les composants dans `assets/styles/app.css` (classes `ks-…`).

## Palette (celle du livre, depuis le 17/11/2026)

Source : la palette des schémas du livre (`livre-et-ressources/sources/livre/figs.py`) : vert forêt, vert, sauge, or.
Le livre et l'application doivent sembler sortir du même atelier.

| Rôle | Variable | Valeur |
|---|---|---|
| Fond / fond secondaire / carte | `--bg` / `--bg-alt` / `--card-bg` | #F7F8F5 / #EEF1EC / #FFFFFF |
| Bordures | `--border` / `--border-strong` | #E1E6DF / #C9D2C8 |
| Texte : principal, secondaire, discret, très discret | `--fg` / `--fg-light` / `--fg-muted` / `--fg-subtle` | #1B1B1B / #374238 / #66706A / #9AA39C |
| Marque (vert du livre) | `--primary` (+ `-dark` #1F4D3A, `-light`, `-soft` #EEF3EF, `-tint`) | #2E6B53 |
| Or du livre (le point d'or, le noyau) | `--gold` (+ `-light`, `-soft`) ; texte : `--accent` | #C8962E ; #9A6B12 |
| Sauge, brume | `--sage`, `--mist` | #7A9E7E, #C8D6CD |
| Sens : succès, attention, danger, information, couple | `--success`, `--warning`, `--danger`, `--info`, `--couple` (+ `-soft`) | #3A7D52, #B7791F, #B3402A, #3B6E8F, #B5562F |

**Les plans** (`--plan-vie`, `--plan-croissance`, `--plan-developpement`, `--plan-hygiene`, `--plan-intendance`,
`--plan-transmission`, chacun avec `-soft`) suivent la figure Être/Faire/Avoir/Donner du livre : Croissance (Être)
vert forêt, Développement (Faire) vert, Intendance (Avoir) sauge, Transmission (Donner) or ; Hygiène (le socle)
vert gris ; Plan de Vie, le point d'or. Plus de couleur arc-en-ciel par plan.

Les classes Tailwind `teal-*` sont redéfinies sur les verts du livre (`assets/styles/app.css`, `@theme`). Depuis le
25/11/2026, les autres couleurs vives le sont aussi : `blue`, `sky`, `cyan` → information (bleu-gris) ; `emerald`,
`green`, `lime` → verts du livre ; `amber`, `yellow`, `purple`, `indigo`, `violet`, `fuchsia` → or ; `orange`, `rose`,
`pink` → terre cuite. `red` reste le rouge d'alerte.

**Schémas du livre** : `assets/images/livre/` (copiés de `livre-et-ressources/illustrations`), insérés avec
`{% include 'methode/_figure.html.twig' with {name, alt, caption, collapsed, max} only %}`. Ne pas utiliser
`fig_bedohavegive` tant qu'il dit « De quoi ai-je besoin ? » (contraire au chapitre 18) et BE/DO/HAVE/GIVE.

Règle : pas de nouvelle couleur en dur dans un gabarit de l'application. Exceptions : PDF et emails (les variables CSS
n'y fonctionnent pas), graphiques et cartes (JavaScript).

## Logo (25/11/2026)

Un seul logo : `{% include 'shared/_logo.html.twig' with {tone, sub, size} only %}` (monogramme « KS » au filet d'or,
comme l'icône de l'application, + « KIINI SAWA » sur une ligne). `tone: 'dark'` sur un fond vert. Icônes de
l'application (`public/icons/`) au vert `#2E6B53`. Les e-mails reprennent le même logo en tableau HTML.

## Largeurs de page (25/11/2026)

Trois seulement, en variables : `--page-reading` 720 px (chapitre du livre, questionnaire), `--page-standard` 820 px
(la plupart des pages), `--page-wide` 1100 px (Agenda, Plans, Intendance, Académie, Couple). Toujours centrées.

## Pages d'entrée (25/11/2026)

Connexion, inscription, vérification, accueil des nouveaux inscrits, assistant du Plan de Vie : fond clair `--bg`,
bandeau vert en haut, carte blanche. Plus de fond vert sombre « en verre ».

## Typographie

- Titres : `var(--font-serif)` (Playfair Display). Texte : `var(--font-sans)` (Inter).
- Titre de page : `.ks-header__title` ; titre de section : `.ks-section-title` ; surtitre : `.ks-header__eyebrow` / `.ks-eyebrow`.

## Composants

| Besoin | Classe ou gabarit |
|---|---|
| Conteneur de page | `.ks-page` (`--narrow` 820 px, `--reading` 720 px) |
| En-tête de page | `{% include 'shared/_page_header.html.twig' with {title, eyebrow, icon, lead, back, center} %}` (ou `embed` avec un bloc `actions`) |
| Carte | `.ks-card` (`--flat`, `--accent`, `--link`), grille `.ks-grid` |
| Boutons | `.ks-btn` + `--primary` (une seule action principale par écran), `--secondary`, `--ghost`, `--danger`, `--sm` |
| Onglets | `.ks-tabs` > `.ks-tab.is-active` |
| État vide | `.ks-empty` (`__icon`, `__title`, `__text`) + un bouton principal |
| Messages | `.ks-alert--info / success / warning / danger`, pastille `.ks-badge` |
| Formulaires | `.ks-field` > `.ks-label` (minuscules, depuis le 25/11/2026) + `.ks-input` |
| Rangée d'onglets ou de filtres qui défile | `.ks-scroll-row` (une ligne, fondu à droite sur téléphone) |

## Navigation (17/11/2026)

Une seule définition pour l'ordinateur et le téléphone : `App\Shared\Twig\NavigationExtension` (`nav_sections()`,
`nav_mobile_bar()`, `nav_active_section()`). Six rubriques qui suivent la méthode :

| Rubrique | Pages |
|---|---|
| Aujourd'hui | Accueil |
| Me connaître | Mes tests, Mon profil KIINI SAWA, Mon évolution, Feedback nourricier |
| Mes plans | Plan de Vie, Plan de Croissance, Plan de Développement, Plan de Transmission, Plan d'Hygiène de Vie, Vue d'ensemble de mes plans |
| Mon quotidien | Rituels, Agenda, Journal, Bilan |
| Ensemble | Partenaires, Notre couple, Défis, Mon organisation, Inviter mes proches |
| La Méthode | Le livre (chapitres), L'Académie (parcours pratiques) |

- Ordinateur : barre du haut, un panneau par rubrique (survol ou clic, Échap pour fermer).
- Téléphone : barre du bas (Aujourd'hui, Mes plans, Rituels, Journal, Menu) ; « Menu » ouvre les six rubriques puis le compte.
- Menu du compte : profil, abonnement, notifications, installation, avis, déconnexion ; **jamais de fonctionnalité**,
  sauf « Mes livres » (bibliothèque personnelle, PRO), placé là par décision du fondateur (08/12/2026).
- Ajouter une page : l'inscrire dans `NavigationExtension::SECTIONS` (et son préfixe d'adresse dans `match`) ;
  `tests/Shared/NavigationTest.php` vérifie que chaque page du menu s'ouvre.

### « Commencer ici » (09/12/2026)
Tant que « Vos premiers pas » ne sont pas faits, le premier non fait (`start_here()`, `App\Dashboard\Twig\StartHereExtension`)
est montré : carte en tête de l'accueil, avant « Bonjour » (badge or foncé `--accent`, `#commencer-ici`) ; en premier dans
le menu du téléphone (`.ks-sheet__start`) ; sur ordinateur, petite pastille dans la barre du haut, à gauche de la cloche,
sur toutes les pages sauf l'accueil (`.ks-start-pill`, 10/12/2026 : le bandeau `.ks-start-bar` a été jugé trop présent).
La barre du haut est pleine : la pastille montre « Commencer ici · 1/4 » dès 1600 px, « 1/4 » de 1381 à 1599 px, l'icône
seule en dessous (le titre et `aria-label` donnent le pas en entier). Tout disparaît quand les premiers pas sont faits.

### Barre du haut sur les écrans moyens (10/12/2026)
Son contenu fait ≈ 1300 px : elle débordait entre 1024 et 1440 px. Elle se resserre par étapes, sans jamais perdre les
mots des rubriques : ≤ 1440 px espacements réduits ; ≤ 1380 px accroche du logo et nom de la personne masqués (déjà) ;
≤ 1240 px icônes des rubriques masquées ; ≤ 1100 px nom « KIINI SAWA » masqué (le carré KS reste). Mesuré sans débord
de 1024 à 1600 px. Toute nouvelle entrée dans la barre doit être mesurée à 1024, 1280 et 1440 px.

### Mes livres : étagères et avancement (09/12/2026)

- Étagère « En cours » : cartes avec liseré `--gold` à gauche, barre d'avancement `.lv-progress` (fond `--border`,
  remplissage `--primary`). Autres étagères : grille de couvertures (`.lv-covers`, 96 px mini, 3 par ligne sur téléphone).
- Statut d'un livre : boutons-pastilles `.lv-status` (actif en `--primary`), pas de liste déroulante.
- Un livre montré à un proche : `templates/livres/_shared_progress.html.twig` (titre, auteur, statut, barre ; jamais
  les notes), réutilisé dans le Salon du couple et chez le Partenaire de Redevabilité.
- Bouton flottant « Noter » `.lv-note-fab` au-dessus de la barre du bas sur téléphone.

## Administration (23/11/2026)

Même système visuel que l'application. Gabarit `templates/admin/layout.html.twig` (menu latéral, tiroir sur téléphone,
fil d'Ariane, en-tête `ks-header`, messages), menu unique `App\Admin\Twig\AdminNavigationExtension`. Les variables
de couleur vivent dans `templates/shared/_design_tokens.html.twig`, partagé par `base.html.twig` et l'administration.
Tableaux : `ks-table ks-table--cards` (en fiches sous 720 px, libellé de chaque cellule dans `data-label`).
Détail : `docs/modules/admin.md`.

## Espace couple (08/12/2026)

Seule autre exception au menu unique : l'espace couple a son propre cadre (`templates/couple/_layout.html.twig`,
bloc `app_nav` de `base.html.twig`), avec sa colonne de gauche sur ordinateur (barre du bas sur téléphone) et « Quitter l'espace couple ». Mêmes variables de
palette ; la terre cuite et l'or du couple sont définis dans `couple/_styles.html.twig`. Détail : `docs/modules/couple.md`.

## Espaces à part : cadre commun (09/12/2026)

`templates/shared/space/_nav.html.twig` donne le même cadre à tout espace à part (colonne de gauche dès 1024 px,
bandeau du haut et barre du bas sur téléphone, pièces avec ce qui y attend, « Quitter l'espace »). Il s'inclut dans le
bloc `app_nav` ; l'accent vient de `--sp-accent` (vert du site par défaut). Usages : l'espace organisation
(`templates/organisation/_layout.html.twig`) et l'Académie (`templates/academie/_layout.html.twig`, avec sommaire,
barre d'avancée et couleur du plan : paramètres `outline`, `progress`, `accent`). L'espace couple garde son propre cadre.
