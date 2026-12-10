# Module Livres (« Mes livres »)

Bibliothèque personnelle des livres qu'on lit : notes, citations courtes, actions reliées aux six plans, fiche de fin
de lecture. Décision du fondateur du 08/12/2026 (proposition :
`../livre-et-ressources/propositions/module-mes-livres.md`) : nom « Mes livres », **réservé à PRO** (fonction
`livres` de `Entitlements`, sans interrupteur gratuit), accès par le **menu du compte** (en haut à droite ; dans
« Menu › Mon compte » sur téléphone), site et application.

## Ce qui existe

- `/mes-livres` : la bibliothèque en étagères (En cours avec l'avancement, À lire, Lus, Mis de côté) ; les filtres
  statut, étiquette, plan nourri par les actions donnent la liste d'avant.
- `/mes-livres` (lot 2, 09/12/2026) : recherche `q` (titres, auteurs, notes, citations ; la ligne trouvée s'affiche
  sous le livre), filtres cumulables (`statut`, `etiquette`, `plan` : chaque lien garde les autres, recliquer enlève),
  tri `tri` (`BookRepository::SORTS` : activité récente, mieux notés, auteur, titre, date de fin de lecture ; un tri
  choisi vaut pour toute la liste). « Prochain à lire » (`Book::nextUpAt`, 3 au plus, `/mes-livres/{id}/prochain`) :
  en tête de « À lire » avec une épingle ; commencer, finir ou mettre de côté le livre l'enlève.
- Étagères (= `BookTag`, appelées « étagères » à l'écran) : pastilles à cocher (`templates/livres/_shelves_picker.html.twig`,
  `tags[]` + `newTags`), dans la Fiche du livre et dès l'ajout (« Ranger ce livre sur une étagère »). `/mes-livres/etageres` :
  renommer, fusionner (donner le nom d'une autre étagère), supprimer (les livres restent). L'ancien format texte à
  virgules (`tags`) reste accepté.
- Page d'un livre, dans l'ordre (réorganisée le 09/12/2026) : en-tête (couverture, statut en simple rappel avec
  « Changer », « Mettre en prochain à lire » pour un livre à lire), **un seul formulaire** « Écrire une note » (`#noter` :
  note ou citation, page en cours pré-remplie, « Plus » pour le verset lié et le commentaire ; prêt pour une citation
  depuis l'onglet Citations ; le bouton flottant « Noter » des autres onglets y ramène), « Page … sur … OK » sur une ligne
  (`/mes-livres/{id}/page`) et, à 100 %, « Marquer comme lu » (ouvre la fiche de fin de lecture), onglets, puis « Lire
  et partager » (`#partage`). Les onglets Notes et Citations ne montrent que la liste, en « Plus récentes » ou « Ordre
  du livre » (`ordre=page`, `BookNote::getPageNumber`). Chaque note se corrige sur place (`/mes-livres/notes/{id}/modifier`,
  `Library::updateNote` ; les actions tirées gardent leur lien). Le verset lié ouvre la Bible du site (`bible_url()`,
  `App\Bible\Twig\BibleExtension`) ; une référence non reconnue reste du texte. Une note prise plus loin fait avancer la
  page en cours (`Library::advanceTo` : jamais en arrière, jamais au-delà du livre, pas pour un livre lu). Les boutons
  de statut sont dans l'onglet « Fiche du livre » (`#statut`).
- Ajout : un livre déjà présent (même ISBN, ou même titre et même auteur) n'est pas ajouté deux fois, on ouvre celui qui
  existe (`Library::duplicateOf`). La couverture vue dans les résultats (Open Library, `coverId`) est gardée quand la
  fiche de l'ISBN n'en donne pas.
- Lot 3 (09/12/2026) :
  - « Prêté à… » (`Book::lentTo`, `lentAt` posée quand le nom change) : champ dans « Informations », rappel en tête du
    livre avec « Il m'a été rendu » (vide le champ), bandeau sur la couverture et ligne dans la bibliothèque. Privé.
  - « En faire une action » depuis la fiche de fin de lecture : bouton `puis=faire` (« Qu'est-ce que je vais faire ? »)
    ou `puis=transmettre` (« À qui vais-je le transmettre ? », Plan de Transmission choisi). La fiche est enregistrée,
    puis l'onglet Actions s'ouvre avec la phrase (première ligne) déjà écrite (`?fiche=…`, `LivresController::prefill`).
    Rien n'est créé sans « Ajouter » : le choix du plan reste à la personne.
  - Fiche complète en PDF (`/mes-livres/{id}/fiche.pdf`, `templates/livres/fiche.pdf.twig`, `PdfFactory`) : couverture
    (JPEG ou PNG ; une WebP est omise, Dompdf ne la lit pas), fiche de fin de lecture, citations et notes dans l'ordre
    du livre, actions tirées. Seulement pour le propriétaire.
- Couverture après coup (10/12/2026) : sous la couverture, « Chercher une couverture » ou « Changer »
  (`/mes-livres/{id}/couverture`, `LivresController::coverPick` / `coverSet`, `templates/livres/cover_pick.html.twig`).
  `BookLookup::coverChoices` interroge Open Library (recherche par ISBN puis titre + auteur, puis la liste des éditions
  des deux premières œuvres : la recherche simple ne donne qu'une couverture par œuvre, souvent une traduction).
  Chaque choix porte éditeur · année · langue. On peut aussi retirer la couverture. Une seule demande comptée dans la
  limite `book_lookup` par ouverture de la page. Couverture gardée en taille moyenne (`searchCover(…, true)`, « -M ») ;
  la petite (« -S ») ne sert qu'aux vignettes des résultats.
- Sa propre couverture (lot B, 10/12/2026) : en haut de la même page, « Prendre une photo ou choisir une image »
  (`POST /mes-livres/{id}/couverture/photo`, `LivresController::coverUpload`, champ `photo`). Sur téléphone, le
  champ ouvre l'appareil photo ou la galerie. JPEG, PNG ou WebP, 15 Mo au plus (`CoverStore::MAX_UPLOAD_BYTES`), 50
  millions de pixels au plus. `CoverStore::saveUpload` redessine toujours l'image avec GD : remise à l'endroit
  (orientation EXIF des photos de téléphone), réduite à 600 px de côté, fond blanc, JPEG ≤ 400 Ko. Redessiner enlève
  les données cachées de la photo (lieu, appareil). Pas d'adresse d'image à coller : le serveur n'irait pas chercher
  n'importe quelle adresse (risque connu) ; une image trouvée sur internet s'enregistre d'abord sur l'appareil.
  L'application mobile n'a pas encore cet envoi.
- Décisions du fondateur (09/12/2026) : l'onglet garde le nom « Fiche du livre » ; un livre n'est relié à un plan que
  par une action (pas de choix de plan à l'ajout).
- Partager sa lecture (09/12/2026), toujours livre par livre : avec le conjoint (`/mes-livres/{id}/partage-couple`,
  section « Nous lisons » du Salon du couple) ; avec un Partenaire de Redevabilité (engagement de cible `BOOK`).
  Titre et avancement seulement, sauf si la personne choisit « Montrer mes notes » (`/mes-livres/{id}/partage-notes`,
  `pour` = `couple` ou `partenaire`) : notes et citations en lecture seule (`templates/livres/_shared_notes.html.twig`)
  dans le Salon (conjoint), sur la page du Partenaire de Redevabilité (`/redevabilite/{token}`, engagement actif) et
  dans Partenaires. Ne plus partager le livre avec le conjoint remet ses notes en privé. `ReadingNews` envoie un mot
  sobre au début et à la fin du livre.
- « Notre bibliothèque » (lot C, 10/12/2026), `/couple/bibliotheque` dans le cadre du couple
  (`CoupleLibraryController`, service `CoupleLibrary`, `templates/couple/library.html.twig`) : les livres des deux
  conjoints réunis. Chacun voit tous ses livres ; ceux de l'autre seulement s'il a choisi « Montrer toute ma
  bibliothèque » (`Couple::libraryA/B`, éteint au départ ; une notification dans l'application la première fois),
  sinon seulement ses livres partagés un par un. Un même livre (même ISBN, ou même titre et même auteur, sans accents
  ni majuscules ; un livre sans auteur rejoint celui de même titre) n'apparaît qu'une fois, avec l'exemplaire de chacun
  (statut, avancement, « Prêté à »). Filtres : Tous, Chez nous deux, En cours, Lus. « À lire ensemble »
  (`Book::togetherAt`) : posé ou retiré par l'un ou l'autre, sur tous les exemplaires. Jamais les notes, citations ni
  la fiche de fin de lecture ; le conjoint n'ouvre pas la fiche d'un livre qui n'est pas le sien. Réservé aux couples
  dont les deux sont PRO (`CoupleService::canUse`). Liens : Mes livres (« Notre bibliothèque avec … ») et la
  section « Nous lisons » du Salon. Tests : `tests/Livres/CoupleLibraryTest.php`.
- `/mes-livres/ajouter` : recherche par titre ou ISBN (Google Books puis Open Library pour un titre ; Open Library
  puis Google Books pour un ISBN), ou saisie à la main.
- `/mes-livres/{id}` : onglets Notes, Citations, Actions, Fiche du livre (informations, étiquettes, résumé, fiche de
  fin de lecture : « Qu'est-ce que ce livre m'a appris ? », « Qu'est-ce que je vais faire ? », « À qui vais-je le
  transmettre ? », note sur 5). Passer un livre à « Lu » ouvre cette fiche.
- Encadré « Tirées de mes lectures » (`templates/livres/_plan_actions.html.twig`) sur la page de chaque plan
  (Plan de Vie, page des stratégies pour Croissance, Développement, Hygiène, Transmission, et Plan d'Intendance).
- API mobile `/api/mobile/v1/livres` (`App\Mobile\Controller\MobileLivresController`) : liste, `objectifs`,
  `isbn/{isbn}`, `recherche?q=`, création, détail, modification (PATCH), suppression, notes, actions, couverture.

## Données

- `Book` (privé, `ON DELETE CASCADE` depuis `user`) : titre, auteur, ISBN-13, éditeur, année (`pub_year`),
  couverture, résumé, statut (`TO_READ`, `READING`, `READ`, `PAUSED`), dates de lecture, note, fiche de fin de lecture,
  `pageCount` / `currentPage` / `progressAt` (suivi), `readingHabit` (rituel « Lire chaque jour », `SET NULL`),
  `sharedWithCouple` (« Nous lisons »), `notesForCouple` / `notesForPartner` (notes montrées, faux par défaut),
  `nextUpAt` (« Prochain à lire »), `lentTo` / `lentAt` (« Prêté à… »), `togetherAt` (« À lire ensemble »).
- `BookTag` (étiquettes de la personne, uniques par nom), table de liaison `book_tag_link`.
- `BookNote` : `NOTE` ou `QUOTE`. Une citation fait au plus `BookNote::QUOTE_MAX` (1 000) caractères (droit
  d'auteur : un passage court, avec sa source). Aucune photo n'est gardée.
- `BookAction` : phrase, plan (clé de `PlanCatalog`), objectif facultatif (« PRÉFIXE:id » de `PlanGoals`, libellé
  gardé), note d'origine, et ce qu'elle est devenue : `Habit` (Rituels) ou `PlannerTask` (Agenda), sinon « à faire ».
  Supprimer l'action ou le livre garde le rituel et la tâche (`ON DELETE SET NULL` dans l'autre sens).
- `BookReference` : fiche publique trouvée par ISBN (nombre de pages compris), gardée pour tous (aucune donnée personnelle). Un numéro inconnu
  est redemandé après 30 jours.

## Règles

- `App\Livres\Service\Library` porte toutes les règles (site et application). Saisie refusée :
  `\InvalidArgumentException` au message montrable.
- `BookLookup` : seul le serveur interroge les bases ouvertes, avec le numéro ISBN ou les mots tapés seulement ;
  délai court (5 s) ; une base injoignable ne bloque jamais. Limite `book_lookup` : 60 recherches par heure et par compte.
- Couvertures : `CoverStore`, dans `var/couvertures/` (hors du dossier public), téléchargées seulement depuis
  `covers.openlibrary.org` et `books.google(usercontent).com`, ou envoyées par la personne (redessinées, voir plus
  haut), 400 Ko au plus, JPEG/PNG/WebP vérifiés ; servies aux
  membres connectés (`/mes-livres/couverture/…`, `/api/mobile/v1/livres/couverture/…`).
- Le Plan d'Intendance n'a pas de lien direct avec les Rituels : une action « rituel » de ce plan garde son lien
  dans `BookAction` seulement.
- Tests : `tests/Livres/`, `tests/Mobile/MobileLivresTest.php`. Les bases de livres sont simulées en test
  (`tests/Support/BookApiMock.php`, branché dans `config/services.yaml`, `when@test`).

## Application mobile

Écrans dans `mobile-v1/app/livres/` (voir le dépôt `kiini-mobile`) : caméra, lecture du code-barres et du texte sur
le téléphone ; seul le texte est envoyé à l'API.

## Présentation de l'éditeur, « Compléter », copie d'un livre (10/12/2026)

- `book.description` : présentation de l'éditeur (Open Library, `BookLookup::description`), distincte de `summary`
  (résumé privé de la personne). Cherchée à l'ajout d'un livre trouvé ; modifiable dans la fiche.
- `POST /mes-livres/{id}/completer` (`BookLookup::complete`) : remplit les cases vides seulement.
- Onglet « Fiche du livre » : lecture d'abord (carte « Le livre », fin de lecture), formulaire sur demande.
- `POST /mes-livres/copier/{id}` (`BookCopier`) : « Ajouter à ma bibliothèque » depuis le conjoint (livre visible dans
  Notre bibliothèque) ou la personne accompagnée (Partenaire de Redevabilité avec compte, engagement sur ce livre).
  Informations du livre seulement, en « À lire », sans doublon.

## Plusieurs livres d'un coup, scan dans le navigateur (lot A, 10/12/2026)

- Page « Ajouter un livre », section « Plusieurs livres d'un coup » : scan des codes-barres (`BarcodeDetector`,
  contrôleur `isbn_scanner`) ou numéros tapés, un par ligne ; envoi à `app_livres_bulk` (20 au plus).
- Caméra permise sur cette seule page (`Permissions-Policy: camera=(self)`). Sans lecteur intégré (Safari sur
  iPhone, Firefox) : ZXing (`@zxing/library`, importmap), chargé seulement au moment du scan.
- Sources : Open Library, puis Google Books, puis la BnF (catalogue SRU) pour un ISBN ; pour une recherche par titre,
  la BnF ne complète que si Open Library trouve moins de 4 livres. Un numéro déjà connu (`BookLookup::isKnown`) ne
  compte pas dans la limite de 60 recherches par heure.
- Pile scannée : aperçu en direct (`/mes-livres/apercu-isbn/{isbn}`), cases à cocher ; l'envoi garde tout sauf ce qui
  est décoché ou déjà là (les numéros introuvables sont signalés par le serveur). Textes du script : `livres.scan.*`.

