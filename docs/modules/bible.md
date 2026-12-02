# Module Bible

Lecture de la Bible, gratuite et publique (sans compte). Décisions du fondateur : `docs/ETUDE-bible.md` (01/12/2026).

## Ce que voit la personne

- `/bible` : sommaire (Ancien et Nouveau Testament), barre de recherche, choix de la traduction.
- `/bible/{livre}/{chapitre}` : le chapitre ; `?traduction=darby|bsb|web` (Segond par défaut), `?comparer=…` (deux
  colonnes, une seule sur téléphone), `?versets=16-18` (versets surlignés ; l'adresse se termine par `#v16`).
- `/bible/{livre}` renvoie au chapitre 1.
- **Sélecteur livre → chapitre → verset** (`templates/bible/_picker.html.twig`, Alpine) : sur le sommaire (« Choisir un
  livre, un chapitre, un verset ») et sur chaque chapitre (« Aller à un chapitre ou un verset », ouvert sur le livre
  en cours). Le verset choisi s'ouvre surligné, la page descend jusqu'à lui. Données : `BibleLibrary::outline()`
  (dernier verset de chaque chapitre, gardé dans `var/cache/{env}/bible/{traduction}.outline.json`). Sans JavaScript :
  la liste des chapitres en liens.
- **Lecture continue** : bouton « Lecture continue, sans numéros » (texte justifié, comme un livre) ; le choix est
  gardé sur l'appareil (`localStorage` `ks-bible-plain`). Les éditions numériques n'ont pas de paragraphes : le texte
  reste d'un seul bloc.
- `/bible/recherche?q=` : une référence (« Jean 3:16 », « 1 Co 13 », « Ps 23 ») mène au passage ; sinon recherche de
  mots (tous les mots, début de mot, sans accents ni majuscules), 200 premiers versets affichés.
- `/bible/a-propos` : crédits des traductions ; le texte « D'où viennent les textes » est le document modifiable
  `bible.sources` (`content/textes/bible/sources.md`, Admin › Textes du site › La Bible).
- Menu : « La Méthode » › La Bible. Plan du site (`sitemap.xml`) : chaque chapitre de la Segond.

## Traductions

`BibleLibrary::TRANSLATIONS` : Louis Segond 1910 (`lsg`), Darby (`darby`, révision 2024 de Bibles et Publications
Chrétiennes), Berean Standard Bible (`bsb`, anglais), World English Bible (`web`, anglais, édition protestante
`engwebp`). Toutes dans le domaine public, téléchargées d'eBible.org le 01/12/2026. La BSB et la WEB ont été ajoutées à
la demande du fondateur.

- Chaque traduction garde sa numérotation. La Darby suit la Bible hébraïque à quelques endroits (Malachie 3:19-24 =
  Malachie 4 de la Segond ; 1 Chroniques 5-6 ; 1 Rois 4-5…) : la comparaison l'indique (`data-numbering-differs`).
- « World English Bible » est une marque d'eBible.org : **ne jamais modifier son texte** (sinon il faut la renommer).

## Données

- Pas de base de données : `content/bible/{traduction}/{CODE}.json` (versionné, ≈ 4,5 Mo par traduction), codes de
  livres d'eBible (`GEN`… `REV`). Liste des livres, noms français, abréviations : `BibleBooks`.
- Import : `php bin/console app:bible:import lsg chemin/fraLSG_vpl.txt` (fichier `{id}_vpl.txt` de l'archive
  `{id}_vpl.zip` d'eBible.org). Nettoyage dans `ImportBibleCommand::clean()` (Darby : `*` de paragraphe, signes ✶ ✝) ;
  coquilles corrigées dans `ImportBibleCommand::CORRECTIONS` (Segond, Genèse 12:1 « Vat'en »).
- Recherche : index replié construit au premier usage dans `var/cache/{env}/bible/{traduction}.idx` (refait après
  chaque vidage du cache).
- Références : `BibleReference::parse()` (« 1re Pierre 5,7 », « Jn 3.16 »…). Les ≈ 1 536 références de versets du
  contenu (`content/`) existent toutes dans la Segond, sauf un passage sur plusieurs chapitres (« Genèse 6:13 – 9 »),
  pas encore reconnu.

## Références cliquables dans tout le site (chantier 2)

- `base.html.twig` charge `/bible/liens.js` (gabarit `templates/bible/liens.js.twig`, noms des livres compris, gardé un
  jour par le navigateur ; `?v=` change avec `bible_links_version()`). Le script parcourt le texte de `main.ks-main`
  (et ce qui s'y ajoute ensuite : composants Alpine, listes) et entoure les références d'un lien `a.bible-ref` vers
  `/bible/{livre}/{chapitre}?versets=…`. Un clic ouvre une petite fenêtre (en bas de l'écran sur téléphone) remplie par
  `/bible/passage?ref=…` (JSON, 20 versets au plus) ; Ctrl/Cmd-clic ouvre le chapitre.
- Ignorés : liens, boutons, champs de saisie, `code`, `[contenteditable]`, `[data-no-bible-refs]`, les pages `/bible` et
  `/admin`. Pas de JavaScript : rien ne change (le texte reste du texte).
- Formes reconnues (avec majuscule) : noms complets avec ou sans accents et abréviations (`BibleController::linkNames()`),
  « 1re Pierre », `3:16`, `3.16`, `16-18`. Sans verset (« Romains 12 ») : seulement le nom complet d'un livre qui n'est
  pas aussi un prénom (`BibleBooks::AMBIGUOUS` : « Marc 2 » n'est pas un lien, « Marc 2:17 » l'est). Livres d'un seul
  chapitre (`SINGLE_CHAPTER`) : « 3 Jean 2 » = verset 2.
- Mesure du 01/12/2026 sur `content/` : ≈ 1 600 références reconnues ; une quinzaine de références sans verset sur des
  livres-prénoms (« Jean 11 », « Matthieu 25 ») restent du texte, volontairement.
- Pas couverts : PDF, e-mails, copie hors ligne (pas de script).

## Lecture hors ligne (chantier 3)

- Sur `/bible`, encadré « Lire la Bible sans réseau » : une case par traduction (« Garder la Louis Segond 1910 sur cet
  appareil »). Cocher télécharge `/bible/hors-ligne/{traduction}.json?v=…` (toute la traduction, ≈ 4,5 Mo, 1,2 à 1,3 Mo
  compressé ; construit une fois dans `var/cache/{env}/bible/`, `BibleLibrary::offlineFile()`) et le range dans le
  Cache Storage `ks-bible` (adresse sans `?v=`), avec la page `/bible/hors-ligne`. Décocher l'efface. Choix retenus dans
  `localStorage` `ks-bible-offline` (traduction => version) ; si le texte change (nouvelle version), la page La Bible le
  retélécharge discrètement.
- Rien de personnel : pas d'effacement à la déconnexion (contrairement à `ks-lecture`), pas de limite de 30 jours.
- `public/sw.js` (version `ks-v6`) : sans réseau, toute navigation `/bible…` reçoit `/bible/hors-ligne` (préchargée) ;
  `/bible/hors-ligne/*.json` sans `?v=` est servi depuis l'appareil ; le cache `ks-bible` survit aux nouvelles versions.
- `templates/bible/hors_ligne.html.twig` : page autonome (aucun fichier externe). Elle lit l'adresse demandée et affiche
  le sommaire, un chapitre (`?versets=` surligné, sélecteur chapitres et versets, lecture continue, chapitre
  précédent/suivant), ou la recherche (`/bible/recherche?q=` : référence ou mots, sur l'appareil). Choix de la
  traduction parmi celles gardées.
- Les références cliquables (chantier 2) mènent aussi à cette page sans réseau (la petite fenêtre ne peut pas se
  remplir : le lien ouvre alors le chapitre).
- Réponses identiques pour tous (texte, script des liens, passage) : cache public malgré la session
  (`BibleController::publicCache()`, en-tête `NO_AUTO_CACHE_CONTROL_HEADER`) ; avant, `liens.js` était retéléchargé à
  chaque page.

## Lot 2 : commenter un passage, le mettre en pratique (personne connectée)

- Sur un chapitre (lecture simple, pas en comparaison) : toucher un verset le choisit, un second prend le groupe, un
  troisième recommence. Une barre en bas propose « Commenter » et « Mettre en pratique » ; au-dessus du texte,
  « Commenter ce chapitre » et « Mettre en pratique » portent sur le chapitre entier. Formulaires dans un panneau en
  bas d'écran (`templates/bible/_mine.html.twig`, parties `toolbar`, `panel`, `list`).
- **Commentaire = note du journal** (`ReflectionNote.bibleRef`), types Pensée, Prière, Résolution, Déclic, Témoignage
  (libellés du journal, `ReflectionType::label()`). Visible sous le chapitre (« Mes notes et mises en pratique », versets commentés soulignés en
  pointillés dorés) et dans le journal (source « La Bible », pastille du passage avec lien).
- **« Mettre en pratique »** : action dans un objectif du Plan de Croissance (`GrowthAction`, objectif obligatoire,
  accès `croissance`), rituel (`Habit`, fréquence, objectif facultatif du Plan de Croissance ou du Plan de Vie, limite
  de l'offre gratuite respectée), tâche de l'agenda (`PlannerTask`, date, description « Inspiré de Jean 3:16 » qui
  devient un lien grâce au chantier 2). Chacun garde `bibleRef`.
- Clé du passage : `BibleReference::key()` (« JOH 3:16-18 », « PSA 23 »), relue par `fromKey()`. Migration
  `Version20261201233231` (colonne `bible_ref` sur `reflection_note`, `growth_action`, `habit`, `planner_task`).
- Service `BiblePractice` (`addNote`, `practice`, `goals`, `forChapter`) ; contrôleur `BiblePracticeController`
  (`POST /mes-passages/note`, `POST /mes-passages/pratique`, hors de `/bible` pour exiger la connexion ; jeton CSRF
  `bible_practice`). Un objectif d'un autre compte est refusé.
- Privé : rien n'est montré au Partenaire de Redevabilité ni au couple. Visiteur : un encadré invite à créer un compte.

## Dans l'application mobile (02/12/2026)

- API (`src/Mobile/Controller/MobileBibleController.php`, clés en français, jeton) :
  `GET /api/mobile/v1/bible` (traductions avec version et `fichier` à télécharger, 66 livres, abréviations, types de
  note, objectifs de la personne), `GET /api/mobile/v1/bible/{CODE}/{chapitre}` (notes, mises en pratique, versets
  commentés), `POST /api/mobile/v1/bible/notes` (`passage`, `contenu`, `type`), `POST /api/mobile/v1/bible/pratique`
  (`passage`, `type`, `titre`, `objectif`, `frequence`, `date`). Test : `tests/Mobile/MobileBibleTest.php`.
- Le texte : le téléphone télécharge le fichier public `/bible/hors-ligne/{t}.json?v=` (le même que la lecture hors
  ligne du site) et le garde dans sa table SQLite `bible_text` (non effacée à la déconnexion : rien de personnel). La
  première ouverture télécharge la Segond ; une nouvelle version est retéléchargée discrètement.
- Application (`../mobile-v1`) : `app/bible/index.tsx` (sommaire, recherche, traductions gardées),
  `app/bible/[livre]/[chapitre].tsx` (lecture avec ou sans numéros, chapitres, versets, choix d'un ou plusieurs versets,
  « Commenter », « Mettre en pratique », mes notes), `app/bible/recherche.tsx` (mots, sans réseau) ; logique pure
  `src/bible/reference.ts` (tests `__tests__/bible.test.ts`), état `src/bible/useBible.ts`. Menu : La Méthode › La Bible
  en premier. Comparaison (02/12/2026) : bouton « Comparer » du chapitre, seconde traduction sous chaque verset (bordure dorée),
  téléchargée si besoin, choix retenu (`bible_comparer`), avertissement si la numérotation diffère (`compareVerses`).
  Pas encore de références cliquables dans le livre sur mobile.

## Design du 02/12/2026 (lots 1 et 2 proposés au fondateur)

- **Surligner** : 5 couleurs (`BibleHighlight::COLORS` : jaune, vert, bleu, rose, orange), une ligne par verset
  (table `bible_highlight`, unique par personne/livre/chapitre/verset, repérée sur la numérotation Segond : visible dans
  toutes les traductions). Site : pastilles dans la barre de sélection, `POST /mes-passages/surligner` (JSON, sans
  recharger) ; mobile : `POST /api/mobile/v1/bible/surligner`, appliqué tout de suite sur le téléphone et mis en file
  (`bible_surlignages_en_attente`) sans réseau. Un chapitre entier ne se surligne pas.
- **Notes** : titre facultatif (`ReflectionNote.title`, 160 caractères) aussi dans le journal (saisie, affichage, filtre
  « La Bible » = `type=BIBLE`), l'export PDF/texte et l'application. Modifier/supprimer depuis la Bible
  (`/mes-passages/note/{id}`, `/supprimer` ; API `PATCH`/`DELETE /api/mobile/v1/bible/notes/{id}`).
- **Bulles** : icône sur le dernier verset d'un passage commenté (`forChapter()['notesByVerse']`), ouvre ses notes.
- **Mes surlignages et notes** : `/mes-passages` (site) et `app/bible/mes-passages.tsx` (API
  `/api/mobile/v1/bible/mes-passages`) : dans l'ordre de la Bible, surlignages regroupés par versets qui se suivent,
  filtres couleur, type, livre (`BiblePractice::overview()`).
- **Page du chapitre** : en-tête (livre en petit, « Chapitre N » ou « Psaume N », pastille de traduction), barre d'outils
  collante (Chapitres, Traduction, Comparer, Aa, Notes), réglages Aa (taille, interligne, numéros ou lecture continue,
  mode nuit ; `localStorage` `ks-bible-lecture`, mobile `bible_lecture`), copier/partager le passage avec sa référence.
  Composant Alpine `ksBibleChapter` dans `templates/bible/chapter.html.twig`. Visiteur : copier/partager seulement.
- Tests : `tests/Bible/BibleDesignTest.php`, `MobileBibleTest::testHighlightsAndEditableNotesFromThePhone`,
  mobile `__tests__/bible.test.ts`.

## Lot 3 (02/12/2026) : verset du jour et plans de lecture (le sens des couleurs n'a pas été retenu)

- **Verset du jour** (`VerseOfDay`) : sur « Aujourd'hui » (`templates/bible/_today.html.twig`) et dans l'application
  (`GET /api/mobile/v1/bible/aujourdhui`, carte `BibleTodayCard`). Un jour sur deux, un passage que la personne a
  surligné (« Un verset que vous avez surligné ») ; sinon la liste du fondateur, document modifiable
  `bible.versets_du_jour` (`content/textes/bible/versets_du_jour.md`, une référence par ligne « - Jean 3:16 », 62 au
  départ, toutes vérifiées). Le même verset toute la journée.
- **Plans de lecture** (`ReadingPlans::PLANS`) : la Bible en un an (365 j), le Nouveau Testament en 90 jours, les
  Évangiles en 30 jours, les Psaumes en un mois, les Proverbes en 31 jours. Calendriers calculés (chapitres de la Segond
  répartis régulièrement, rien en base). Suivi `ReadingPlanProgress` (table `bible_reading_plan` : départ, jours lus,
  rituel, fin, arrêt ; migration `Version20261202081316`). Commencer crée le rituel quotidien « Lecture biblique : … »
  (sauf limite de rituels de l'offre gratuite : le plan marche sans) ; « J'ai lu » coche aussi le rituel du jour.
  Rattrapage doux : on reprend au premier jour non lu, le retard est indiqué sans culpabiliser.
- Pages : `/bible/plans` (publique), `/mes-passages/plans/{clé}` (jour à lire, chapitres, « J'ai lu », calendrier à
  cocher, arrêter) ; carte « Lecture du jour » sur « Aujourd'hui ». API mobile : `/api/mobile/v1/bible/plans`,
  `/plans/{clé}`, `/commencer`, `/jour`, `/arreter` ; écrans `app/bible/plans.tsx`, `app/bible/plan/[cle].tsx`.
- Les libellés « Genèse 1-3 » ne sont pas transformés en liens (`data-no-bible-refs`) : ils désignent plusieurs chapitres.
- Tests : `tests/Bible/BibleDailyTest.php`, `MobileBibleTest::testVerseOfTheDayAndReadingPlansFromThePhone`.

## Tests

`tests/Bible/BibleTest.php` : nombre de chapitres et de versets de chaque traduction, versets connus, nettoyage de la
Darby, références, pages publiques, comparaison, recherche, menu et plan du site.

## Reste à faire (étude, section 3 et 4)

1. ~~Références cliquables~~ (fait le 01/12/2026 ; un passage sur plusieurs chapitres mène à son premier verset).
2. ~~Lecture hors ligne~~ (fait le 01/12/2026).
3. ~~Lot 2~~ (fait le 01/12/2026). Idées pour la suite : surligner, plans de lecture devenant un rituel, verset du
   jour, la Bible dans l'application mobile, notes sur un passage depuis la lecture hors ligne.
