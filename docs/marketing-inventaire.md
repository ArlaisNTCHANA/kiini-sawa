# Inventaire marketing de KIINI SAWA (pour préparer des publicités)

Établi le **11/12/2026**, en lecture seule (aucun fichier du code ni du contenu n'a été modifié). Les chemins sont donnés
depuis le dossier `KIINI SAWA/` (racine de l'écosystème) ; `web/` est ce dépôt.

**Légende « vérifié »** : ✅ = image ouverte et regardée ; 🔎 = décrite d'après son nom, son dossier et les documents du
projet, non ouverte. Les rangées « _anciennes_versions », `_archives/` et `web-v0-nextjs/` sont exclues (anciennes copies).

> **À régler avant toute publicité** (incohérences relevées, détail en §8) : la palette et le nombre de plans du brief
> `web/docs/media/brief-lancement-media.md` ne correspondent plus à l'application ; les prix du brief diffèrent de ceux que
> calcule le code ; les aperçus de l'application montrent des prénoms de comptes d'essai ; le paiement en ligne est
> probablement ouvert (voir `docs/modules/abonnement.md`).

---

## 1. Images et médias

### 1.1 Logo et icônes

| Chemin | Type | Ce que ça montre |
|---|---|---|
| `web/public/icons/icon-512.png` (+ `icon-192.png`, `icon-maskable-512.png`, `apple-touch-icon.png` 180, `favicon-16/32.png`) ✅ | PNG 512×512 | **Logo actuel de l'application** : monogramme « KS » blanc en empattement sur carré vert `#2E6B53`, petit trait or dessous. |
| `mobile-v1/assets/images/icon.png`, `adaptive-icon.png`, `splash-icon.png` (512), `favicon.png` (32) 🔎 | PNG | Mêmes icônes pour l'application mobile (icône, icône adaptative Android, écran de démarrage). |
| `videos/pitch-30s/assets/icon-512.png`, `icon-maskable-512.png` 🔎 | PNG 512 | Copies de l'icône pour la vidéo pitch. |
| `formation/public/kiini_logo_final.png` ✅ (+ `kiini_logo_faithful.png`, `logo.png`, `logo-icon.png`, `icon.png`, `favicon.png`) | PNG 1024 | **Ancien logo (KIINI ACADEMY, abandonné)** : mot « KIINI » vert-bleu foncé et « SAWA » bronze en relief, sur blanc. Ne correspond plus à la charte actuelle. |
| `web/assets/images/livre/couverture.png` ✅ (copie : `videos/pitch-30s/assets/livre-couverture.png`, `livre-et-ressources/livre/KIINI_couverture_HD.png` 🔎) | PNG 750×1000 | **Couverture du livre** : fond vert forêt, cercles concentriques, pousse à deux feuilles dorée sur un point d'or, « KIINI » en blanc, filet or, « *Bâtis la vie pour laquelle tu as été créé* », « 6 plans pour aligner ta foi, ta croissance et ton quotidien ». Le **motif des cercles + point d'or** est le vrai signe graphique de la marque. |

### 1.2 Illustrations du livre (réutilisables en visuels)

| Chemin | Type | Ce que ça montre |
|---|---|---|
| `web/assets/images/livre/ouverture_partie1.png` à `ouverture_partie8.png` (copies dans `livre-et-ressources/illustrations/`) ; n° 1 ✅, 2 à 8 🔎 | PNG 1800×2700 (portrait) | Pages d'ouverture des 8 parties du livre : fond vert, cercles, boussole à quatre branches or/sauge, « PARTIE I », titre (« Avant de planifier »), phrase en italique (« Le plan est ta part. La providence est celle de Dieu. »). Bons fonds pour citations. |
| `web/assets/images/livre/fig_6plans.png` ✅ | PNG 1320×1040 | **Schéma des six plans** : Plan de Vie au centre (« Qui je suis, où je vais »), autour : Croissance (Qui je deviens), Développement (Ce que je développe), Hygiène de vie (Ce qui me soutient), Intendance (Ce que je gère), Transmission (Ce que je laisse), dans un cercle « Le système ». Le visuel le plus parlant de la méthode. |
| `web/assets/images/livre/fig_cascade, fig_convictions, fig_equation, fig_heritage, fig_horizons, fig_hygiene, fig_intendance, fig_racines, fig_reseaux, fig_revues, fig_saisons, fig_temoins.png` 🔎 | PNG 1320×(340 à 1040) | Schémas pédagogiques du livre (cascade, convictions, équation du But, héritage, horizons, hygiène, intendance, racines, réseaux, revues, saisons, témoins), même palette. |
| `livre-et-ressources/illustrations/` en plus : `fig_bedohavegive, fig_corde, fig_joseph, fig_projet_fonction, fig_providence, fig_voyage.png`, `ornament.png` (480×480) 🔎 | PNG | Schémas supplémentaires (Être-Faire-Avoir-Donner, la corde, Joseph, projet et fonction, providence, le voyage) et ornement. |
| `livre-et-ressources/livre/KIINI_Arlais_NTCHANA.pdf`, `…_2026-12-08.pdf`, `.docx` ; `web/content/livre/*.md` | PDF / DOCX / Markdown | Le livre complet (manuscrit). **Contient le nom de l'auteur : ne pas l'afficher dans une publicité** (voir §4). |

### 1.3 Aperçus de l'application (captures réelles)

| Chemin | Type | Ce que ça montre |
|---|---|---|
| `web/assets/images/vitrine/apercu-aujourdhui.jpg` ✅ | JPG 780×1688 (téléphone) | Écran « Aujourd'hui » : « Poser vos fondations », bouton « Commencer », carte verte « Bonjour, *Modeste* », verset Jérémie 29:11 (LSG), « 2/3 rituels du jour », barre de navigation (Aujourd'hui, Mes plans, Rituels, Journal, Menu). |
| `web/assets/images/vitrine/apercu-couple.jpg` ✅ | JPG 780×1688 | « Notre couple, *Modeste & Linda* », « Notre Sanctuaire », verset Cantique 8:7, cartes L'Autel, Le Jardin des défis, L'Atelier, Le Salon. |
| `web/assets/images/vitrine/apercu-boussole.jpg` 🔎 | JPG 780×1688 | Résultat de Ma Boussole 360 : score de cohérence et radar des 6 plans. |
| `videos/pitch-30s/assets/screens/{bible,dashboard,plan,rituels,social}.png` 🔎 | PNG 1000×4400 (pages entières) | Captures longues de l'application : Bible, tableau de bord, Plan de Vie, Rituels, Partenaires. |
| `web/docs/audit-visuel-2026-11-25/` (17 fichiers : vitrine, prix en euros, Boussole résultat…), `web/docs/parcours-nouvel-utilisateur-2026-11-25/` (38) 🔎 | JPG | Captures de revue interne (audits). Utilisables pour des maquettes, pas pour de la publicité telles quelles. |
| `captures-admin/` (≈ 63 : accueil, membres, avis, citations… « avant / maquette / après ») ; `captures-academie-vignettes/` (12) ; `captures-feedback/` (12) ; `captures-page-invitee/` (24) 🔎 | PNG / JPG | Captures de travail de l'administration, du catalogue de l'Académie, de la page du « feedback nourricier » et de la page invitée. **Internes** : à ne pas publier (l'administration en particulier). `captures-page-invitee/apres/telephone-*.jpg` et `captures-feedback/apres/*` montrent le parcours public d'un invité (utile pour une pub sur le feedback). |

### 1.4 Photos et illustrations d'ambiance

| Chemin | Type | Ce que ça montre |
|---|---|---|
| `web/public/images/couple/piece-autel.jpg` ✅ ; `piece-atelier.jpg`, `piece-jardin.jpg`, `piece-salon.jpg` 🔎 | JPG 800×450 | Illustrations peintes des quatre pièces du Sanctuaire du Couple. L'Autel : livre ouvert, bougie allumée et rameau d'olivier sur une table en bois près d'une fenêtre. **Style illustration générée** (voir §8). |
| `web/content/academie/sous-pression/couverture.jpg` ✅ ; `cadeaux-empiles, cinq-voix, elie-genet, priere-aube, talent-enterre.jpg` 🔎 | JPG 1280×720 | Parcours « Sous pression » : couverture = porte en bois ouverte sur un chemin de campagne au soleil levant. Les autres illustrent des leçons (cadeaux empilés, cinq voix, Élie, prière à l'aube, talent enterré). |
| `web/content/academie/mieux-et-plus-grand/` : `couverture, arche, elan-esprit, horizons, marcher-eaux, quatre-horizons.jpg` 🔎 | JPG 1400×787 | Illustrations du parcours « Mieux et plus grand » (arche, élan de l'Esprit, horizons, marcher sur les eaux). |
| `web/assets/images/partage/feedback-nourricier.jpg` ✅ | JPG 1200×630 | **Image de partage** (réseaux sociaux) : « KIINI SAWA · PLAN DE VIE », « FEEDBACK NOURRICIER », « Votre regard *compte* », « Quelques mots bienveillants pour aider un proche à mieux se connaître », pastilles « 3 minutes » et « kiinisawa.com ». Modèle prêt à décliner. |
| `formation/public/{hero-illustration, hero_balance_teal_bronze, philosophy_growth_alignment, academy_architecture_building, app_compass_hand_mockup, banner}.png` 🔎 | PNG 1024 | Illustrations de l'**ancienne** plateforme KIINI ACADEMY (teal et bronze). Hors charte actuelle. |
| `formation/public/uploads/*MILIS*`, `*PDC*` | PNG | Logos et visuels du projet **MILIS**, sans rapport avec KIINI SAWA : à ne pas utiliser. |

### 1.5 Vidéos

| Chemin | Type | Ce que ça montre |
|---|---|---|
| `videos/pitch-30s/KIINI-SAWA-pitch-30s.mp4` | MP4 1080×1920, 30 s, H.264 + AAC | **Pitch « Pour la vie de qui ? »** : notifications qui s'empilent (« Vous courez toute la journée… »), bascule « Donnez du poids à ce qui compte vraiment », cinq écrans réels de l'application (Plan de Vie, Rituels, Bible, Accueil, Partenaires), couverture du livre, fin « KIINI SAWA · Vivez la vie que Dieu a prévue pour vous · Gratuit · kiinisawa.com ». Scénario complet : `videos/pitch-30s/SPEC.md`. |
| `livre-et-ressources/video/KIINI_video_verticale.mp4` | MP4 1080×1920, 40 s | Vidéo verticale du livre (générée par `livre-et-ressources/sources/video/generer_video.py`) 🔎. |
| `web/docs/media/apercu-feedback-nourricier.html` 🔎 | HTML | Aperçu de l'image de partage du feedback. |

### 1.6 Supports de formation, coaching et livre (documents à décliner en contenus)

Dossiers `livre-et-ressources/formation/`, `coaching/`, `bibliotheque/` et `KIINI DOC/` 🔎 :
présentations PowerPoint (`KIINI_Presentation_du_livre`, `Lunch_and_Learn`, `Master_Class`, `Conference`, `Formation_Semaine`, `Coaching_Individuel`, `Coaching_Groupe`, `KIINI DOC/Formation_5_plans`, `Formation_complete`), manuel de l'apprenant, guide de l'animateur, guide du coach individuel (DOCX et PDF). Ils proposent **sept formats** : livre, Lunch & Learn, Master Class, formation, manuel, guide animateur, coaching. Le dossier `bibliotheque/` regroupe en plus les parcours « Mon Plan de Vie / Croissance / Développement personnel / Hygiène de vie / Intendance / Transmission », « Sous pression », « Mieux et plus grand », « Choix et engagement », « De la productivité à la fécondité ». `KIINI DOC/Extend your horizons in 2019 V3.pptx` est un ancien document sans lien direct.

### 1.7 Textes déjà prêts à publier

| Chemin | Contenu |
|---|---|
| `web/content/marketing/publications.yaml` (2 975 lignes) ✅ | **60 idées de publications** (mois 1 et 2), chacune déclinée en Facebook, Instagram, WhatsApp, vidéo courte (TikTok/Reels/Shorts), YouTube, avec citation du livre mot pour mot (48 idées tirées du livre), verset (référence seule) et lien suivi `{lien}`. Thèmes : raison d'être et foi, discipline et rituels, vision et organisation, caractère et relations, intendance, soin de soi, leadership et transmission, couple, se connaître, application. Consultable dans Admin › Marketing. |
| `web/content/textes/marketing/message.md` ✅ | Le message de marque (une phrase, 30 secondes, pour qui, ce qui distingue, ton, mots à employer, interdits). |
| `web/docs/media/brief-lancement-media.md` ✅ | Brief média complet : règles, plateformes, piliers, 30 accroches vidéo, modèles de script, UTM, calendrier 90 jours. |
| `videos/pitch-30s/SPEC.md` ✅ | Scénario image par image du pitch de 30 s. |
| `livre-et-ressources/sources/formation/choix-et-engagement-scripts-video.md` 🔎 | Scripts vidéo du parcours « Choix et engagement ». |

---

## 2. Textes et slogans existants

À reprendre tels quels (les versets sont en Louis Segond 1910, mot pour mot ; le livre « propose », la Bible « dit »).

| Texte | Où |
|---|---|
| **« Bâtis la vie pour laquelle tu as été créé »** (titre du livre) ; « 6 plans pour aligner ta foi, ta croissance et ton quotidien » | couverture ✅ |
| **« Bâtissez la vie pour laquelle Dieu vous a créé. »** (titre de la vitrine, vouvoiement) | `vitrine.s0.08` ✅ |
| « Découvrez le But de Dieu pour votre vie, écrivez-le en une phrase, puis bâtissez six plans concrets pour le vivre chaque jour : avec des rituels, des revues et des Partenaires de Redevabilité qui vous tiennent la main. » | `vitrine.s0.09` ✅ |
| **« KIINI SAWA : donnez du poids à ce qui compte vraiment. »** | `vitrine.s10.04` ✅, pitch ✅ |
| « Votre vie a un but. Commencez à le bâtir aujourd'hui. » / « Trois minutes suffisent pour poser vos fondations. » | `vitrine.s10.01-02` ✅ |
| « Votre vie tient en une phrase » ; « Se connaître, avec des outils sérieux » ; « Un livre qui se vit, une application qui le met en pratique » ; « Ce livre ne se lit pas, il se vit. » ; « Trois minutes pour commencer, une vie pour approfondir. » | vitrine ✅ |
| « Posez vos fondations / Bâtissez vos plans / Vivez-les chaque jour » (les 3 étapes) | `vitrine.s5` ✅ |
| « Ma Boussole 360 en 3 minutes » ; « Votre quotidien, sans surcharge » ; « Le Sanctuaire du Couple 360 » | légendes des aperçus ✅ |
| « Vivez la vie que Dieu a prévue pour vous. » ; « Pour la vie de qui ? » ; « Vous courez toute la journée… » | pitch 30 s ✅ |
| **« Le plan est ta part. La providence est celle de Dieu. »** | ouverture de la partie I ✅ |
| « Votre regard compte » ; « Quelques mots bienveillants pour aider un proche à mieux se connaître. » | feedback nourricier ✅ |
| « Bâtis. Grandis. Transmets. » | signature proposée, **à valider** (brief §2) |
| « Tu n'as pas un problème de motivation. Tu as un problème de direction. » ; « La vitesse n'a pas d'importance si tu vas dans la mauvaise direction. » (livre) | brief et publications ✅ |
| Qui je suis / deviens / développe / ce qui me soutient / ce que je gère / ce que je laisse (les 6 plans en une phrase chacun) | schéma ✅ |
| Vocabulaire officiel : Plan de Vie, But de Dieu, rituels, revue de la semaine, Partenaire de Redevabilité (en entier), Être / Faire / Avoir / Donner, score de cohérence, le livre KIINI, la méthode KIINI | `message.md` ✅ |
| Versets utilisés : Jérémie 29:11 ; Cantique 8:7 ; Lamentations 3:22-23 ; Galates 6:4 ; Proverbes 16:3 ; 1 Pierre 4:10 ; Philippiens 1:6 | aperçus et contenus ✅ |
| Bio proposée : « Bâtis une vie alignée sur le but de Dieu 🧭 · Discipline · Vision · Leadership · Couple · Ton Plan de Vie gratuit 👇 · kiinisawa.com » ; compte visé `@kiinisawa` | brief ✅ |
| Appels à l'action : « Commencer gratuitement » ; « Ma Boussole 360 (3 min) » ; « Commente PLAN » ; « Ton Plan de Vie gratuit : lien en bio » ; contact `contact@kiinisawa.com` | vitrine / brief ✅ |

Ton : **tutoiement sur les réseaux et dans le livre, vouvoiement dans l'application, la vitrine et les e-mails** ; chaleureux, direct, phrases courtes, exemples de Douala, Abidjan, Dakar, Paris, Bruxelles.

---

## 3. Charte graphique

Source de vérité : `web/docs/design.md` et `web/templates/shared/_design_tokens.html.twig` (palette du livre depuis le 17/11/2026).

**Couleurs**

| Rôle | Valeur |
|---|---|
| Vert de marque (principal, boutons, icône) | `#2E6B53` |
| Vert forêt foncé (fonds de couverture, encre) | `#1F4D3A` |
| Or du livre (point d'or, filets, mot mis en valeur) | `#C8962E` ; version texte : `#9A6B12` |
| Sauge / brume | `#7A9E7E` / `#C8D6CD` |
| Fond / fond secondaire / carte | `#F7F8F5` / `#EEF1EC` / `#FFFFFF` |
| Texte principal / secondaire / discret | `#1B1B1B` / `#374238` / `#66706A` |
| Bordures | `#E1E6DF` / `#C9D2C8` |
| Terre cuite du couple (uniquement l'espace couple) | `#B5562F` |
| États : succès, attention, danger, information | `#3A7D52`, `#B7791F`, `#B3402A`, `#3B6E8F` |

**Logo** : monogramme « KS » blanc sur carré vert `#2E6B53` avec petit filet or (icônes, avatar de profil) ; mot-symbole « KIINI SAWA » en capitales à empattement (feuille de partage) ; signe graphique **cercles concentriques + point d'or** (couverture, pages d'ouverture, partage) ; pousse à deux feuilles sur la couverture ; boussole à quatre branches dans les pages d'ouverture. Le fichier de logo vectoriel n'existe pas dans le dépôt (uniquement des PNG).

**Polices** : **Playfair Display** (titres, versets, italiques dorés) et **Inter** (texte), toutes deux auto-hébergées dans `web/assets/fonts/` (woff2 latin et latin-ext). La couverture du livre et les pages d'ouverture utilisent une serif d'aspect proche (non identifiée) et Lato pour les petites lignes 🔎.

**Style visuel** : fond papier ou vert forêt, un seul accent or sur UN mot (le pitch l'impose), ombres douces `0 24px 60px rgba(31,77,58,.18)`, cartes blanches à coins arrondis, pas de fond noir ou bleu nuit, pas de dégradé violet, pas de néon ni particules, pas de pilules, interface réelle plutôt qu'inventée (liste « BANNED » dans `videos/pitch-30s/SPEC.md`). Zone sûre vidéo verticale : x 120–888, y 288–1248.

---

## 4. Public visé

D'après `message.md` et le brief :

1. **Chrétiens francophones de 22 à 40 ans**, ambitieux et croyants, en quête de direction, de constance et d'impact (cœur de cible).
2. **Couples** qui veulent bâtir à deux (offre Duo, Sanctuaire du Couple 360).
3. **Responsables d'Église, d'association, coachs** qui accompagnent des personnes (offre Organisation).
4. Zones : **Afrique francophone** (Cameroun, Côte d'Ivoire, Sénégal, Gabon, Congo, RDC, Bénin, Togo, Burkina), **diaspora** en France, Belgique, Suisse, Canada, puis tous les chrétiens francophones. Facebook : Afrique, Églises, 30–50 ans ; TikTok / Instagram : découverte et diaspora ; WhatsApp : Afrique.
5. **Règles de ciblage et de ton** : foi assumée sans prédication ; aucune promesse de richesse, guérison ou succès garanti ; aucun conseil médical, psychologique ou financier personnalisé ; aucun témoignage, chiffre ou avis inventé ; pas de nom du fondateur sur le site public ni dans les publicités (décision du fondateur, `docs/SUIVI-IA.md`) ; les mineurs ne sont pas ciblés.

---

## 5. Offres mises en avant

| Offre | Contenu | Prix |
|---|---|---|
| **Gratuit** | Plan de Vie, **Ma Boussole 360** (diagnostic public en 3 minutes, sans compte), 3 premiers chapitres du livre en ligne, Bible, accès de base | 0 |
| **PRO** (annuel ou mensuel) | Tout l'outil : six plans, rituels, journal, revues, partenaires, tests de personnalité complets, méthode complète | voir « prix » ci-dessous |
| **Duo** (couple, annuel) | PRO pour deux + Sanctuaire du Couple 360 (L'Autel, Le Jardin des défis, L'Atelier, Le Salon, Rapport croisé, Nos jeux à deux) | idem |
| **Essai PRO** | 14 jours (`trialDurationDays = 14`), sans carte bancaire selon le brief | gratuit |
| **Organisations** (Églises, associations) | Places PRO par pack (10, 25, 50, 100, 250) avec remises croissantes ; suivi d'engagement sans accès aux journaux privés | par place et par an |
| **Défi 21 jours** | Défi collectif avec page publique `kiinisawa.com/defi/…` (Admin › Croissance › Défis) | gratuit |
| **Académie / parcours** | « Sous pression », « Mieux et plus grand », « Choix et engagement », « De la productivité à la fécondité », parcours guidés des 5 plans | inclus (PRO) |
| **Livre KIINI** | « KIINI, Bâtis la vie pour laquelle tu as été créé » (24 chapitres, 8 parties) ; imprimé : mise en page à faire | lecture en ligne ; vente non décrite |
| **Formations et coaching** | Lunch & Learn, Master Class, formation, conférence, coaching individuel et de groupe (supports existants) | non chiffré dans le dépôt |
| **Application mobile** | `mobile-v1` (Expo) : prête, **pas encore publiée sur les magasins** | n/a |

**Prix : sources contradictoires, à trancher avec le fondateur avant d'imprimer un chiffre.**
- Calcul du code (`AppConfig`, valeurs par défaut, modifiables dans l'administration) : mensuel **6 500 FCFA** (≈ 9,91 €), annuel = 12 mois − 32,7 % ≈ **52 500 FCFA** (≈ 80,03 €), Duo = 2 annuels − 25,2 % ≈ **78 500 FCFA** (≈ 119,67 €) ; parité fixe 1 € = 655,957 FCFA.
- Brief média (16/11/2026) : 9,99 € / mois, 79,99 € / an, 119,99 € / an pour deux ; 3 000 FCFA / mois, 25 000 FCFA / an, 39 000 FCFA / an pour deux ; organisations dès 19,50 € ou 6 500 FCFA par membre et par an. **Ces chiffres ne sont plus ceux du code (tarifs recalculés le 10/12/2026).**
- Les prix réels de production sont dans Admin › Réglages ; le serveur n'a pas été consulté. Le paiement en euros est **en pause** (décision du fondateur) : une publicité pour l'Europe ne doit pas promettre le paiement en euros.
- **Paiement** : Mobile Money (Orange Money) manuel, et **en ligne par SasPay (FCFA)**, probablement ouvert à tous (voir `docs/modules/abonnement.md`). Tant que le fondateur n'a pas confirmé, le brief demande d'appeler à **créer un compte gratuit** et à **essayer PRO** plutôt qu'à acheter.

---

## 6. Ce qui est réutilisable tel quel / à produire

- **Prêt** : pitch vertical de 30 s ; image de partage du feedback ; 60 idées de publications avec légendes par réseau ; schéma des six plans ; couverture ; pages d'ouverture (fonds de citations) ; aperçus « Aujourd'hui » et « Couple » ; illustrations du Sanctuaire et de l'Académie.
- **À produire** : visuels de **prix** (en attente de l'arbitrage §5) ; visuels **Duo / Églises** dédiés ; **logo vectoriel** (SVG) ; modèles Canva ; bannières (« Commence gratuitement : kiinisawa.com ») ; vidéos du défi 21 jours ; capture propre de l'application avec un compte neutre.

---

## 7. Liens suivis (convention du projet)

`https://kiinisawa.com/inscription?utm_source=PLATEFORME&utm_medium=CANAL&utm_campaign=CAMPAGNE` ; sources : tiktok, instagram, facebook, youtube, whatsapp, newsletter ; médias : bio, video, story, message, email, post ; campagnes : defi21-discipline, plan-de-vie, test-personnalite, couple, eglises. Générateur dans Admin › Croissance › Provenance des inscrits.

---

## 8. Incohérences et précautions relevées

1. **Palette du brief périmée** : `brief-lancement-media.md` §3 donne `#0F766E`, `#115E59`, `#CCFBF1`, `#B45309`, `#F8FAFC`, `#0F172A` (vert-bleu et ambre). La vraie charte est celle du §3 ci-dessus (`#2E6B53`, `#1F4D3A`, `#C8962E`…). La photo de profil du brief (« KS sur fond `#0F766E` ») ne correspond pas à l'icône réelle (`#2E6B53`). Le brief n'a **pas** été modifié ici ; à corriger avant de briefer un designer.
2. **Nombre de plans et de chapitres périmé** : le brief parle de « Plan de Vie et 4 plans stratégiques » et de « 15 chapitres » ; l'application a **6 plans** (Intendance ajouté le 17/11/2026) et le livre compte **24 chapitres** en 8 parties.
3. **Prénoms de comptes d'essai** visibles sur `apercu-aujourdhui.jpg` (« Modeste ») et `apercu-couple.jpg` (« Modeste & Linda ») : ce sont des comptes de démonstration, mais ils ressemblent à de vrais prénoms ; à refaire avec des prénoms clairement neutres ou à flouter avant publicité. Les dates (23 novembre 2026) y sont aussi lisibles.
4. **Images d'allure générée par IA** (illustrations du Sanctuaire et de l'Académie) : le brief (règle 5) impose l'étiquette « contenu généré par IA » sur les plateformes qui l'exigent quand des images réalistes sont générées ; l'origine exacte de ces fichiers n'est pas consignée.
5. **Ancien logo et visuels KIINI ACADEMY / MILIS** (`formation/`) : hors charte, ne pas mélanger avec le nouveau logo.
6. **Nom du fondateur** : présent dans le livre et ses PDF, interdit sur le site public et dans le média pour l'instant.
7. **Captures internes** (`captures-*`, `web/docs/audit-*`) : contiennent l'administration et des écrans de revue ; ne pas publier.
8. **Droits** : versets Louis Segond 1910 (domaine public) ; musique uniquement libre de droits ; la voix du pitch est une synthèse (dossier `.venv-tts` du projet vidéo) : à déclarer comme telle si la plateforme l'exige 🔎.
