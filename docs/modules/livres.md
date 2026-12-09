# Module Livres (« Mes livres »)

Bibliothèque personnelle des livres qu'on lit : notes, citations courtes, actions reliées aux six plans, fiche de fin
de lecture. Décision du fondateur du 08/12/2026 (proposition :
`../livre-et-ressources/propositions/module-mes-livres.md`) : nom « Mes livres », **réservé à PRO** (fonction
`livres` de `Entitlements`, sans interrupteur gratuit), accès par le **menu du compte** (en haut à droite ; dans
« Menu › Mon compte » sur téléphone), site et application.

## Ce qui existe

- `/mes-livres` : la bibliothèque en étagères (En cours avec l'avancement, À lire, Lus, Mis de côté) ; les filtres
  statut, étiquette, plan nourri par les actions donnent la liste d'avant.
- Page d'un livre, dans l'ordre (réorganisée le 09/12/2026, soir) : en-tête (couverture, statut en simple rappel
  avec « Changer »), grand bouton « Écrire une note » (`#noter` : note ou citation, page en cours pré-remplie),
  « Page … sur … OK » sur une ligne (`/mes-livres/{id}/page`), onglets, puis « Lire et partager » (`#partage`) :
  rituel « Lire chaque jour » (`/mes-livres/{id}/rituel`), partage couple et Partenaire de Redevabilité. Les boutons
  de statut (À lire, En cours, Lu, Mis de côté) sont dans l'onglet « Fiche du livre » (`#statut`) ; le statut passe
  seul à « En cours » quand on note sa page. Le bouton flottant « Noter » reste pour les autres onglets.
- Partager sa lecture (09/12/2026), toujours livre par livre : avec le conjoint (`/mes-livres/{id}/partage-couple`,
  section « Nous lisons » du Salon du couple) ; avec un Partenaire de Redevabilité (engagement de cible `BOOK`).
  Titre et avancement seulement, sauf si la personne choisit « Montrer mes notes » (`/mes-livres/{id}/partage-notes`,
  `pour` = `couple` ou `partenaire`) : notes et citations en lecture seule (`templates/livres/_shared_notes.html.twig`)
  dans le Salon (conjoint), sur la page du Partenaire de Redevabilité (`/redevabilite/{token}`, engagement actif) et
  dans Partenaires. Ne plus partager le livre avec le conjoint remet ses notes en privé. `ReadingNews` envoie un mot
  sobre au début et à la fin du livre.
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
  `sharedWithCouple` (« Nous lisons »), `notesForCouple` / `notesForPartner` (notes montrées, faux par défaut).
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
  `covers.openlibrary.org` et `books.google(usercontent).com`, 400 Ko au plus, JPEG/PNG/WebP vérifiés ; servies aux
  membres connectés (`/mes-livres/couverture/…`, `/api/mobile/v1/livres/couverture/…`).
- Le Plan d'Intendance n'a pas de lien direct avec les Rituels : une action « rituel » de ce plan garde son lien
  dans `BookAction` seulement.
- Tests : `tests/Livres/`, `tests/Mobile/MobileLivresTest.php`. Les bases de livres sont simulées en test
  (`tests/Support/BookApiMock.php`, branché dans `config/services.yaml`, `when@test`).

## Application mobile

Écrans dans `mobile-v1/app/livres/` (voir le dépôt `kiini-mobile`) : caméra, lecture du code-barres et du texte sur
le téléphone ; seul le texte est envoyé à l'API.
