# Module Couple

**Interface utilisateur** : Oui (`/couple` accueil, `/couple/atelier`, `/couple/salon`, invitation `/couple/rejoindre/{code}`, rapport `/couple/rapport`, Sanctuaire du Couple : `/couple/autel`, `/couple/defis`, signal `/couple/signal`)

## Rôle

Un espace commun pour deux conjoints : vision et verset du couple, valeurs communes, projets communs
(Être / Faire / Avoir / Donner, échéance, avancement), thèmes de croissance (communication, vie spirituelle,
finances, intimité, parentalité, familles, temps, projets, santé, service), rituels de couple,
revue de couple mensuelle et rapport croisé des deux profils de personnalité. Depuis le 28/11/2026, les projets
communs font partie de **« Nos rêves à deux »** avec les voyages et les expériences à vivre ensemble.

## Pages (refonte du 08/12/2026, « A à F OK, avec C2 »)

- **Accueil `/couple`** (`couple/dashboard.html.twig`) : A. accueil du couple (deux monogrammes, prénoms, « ensemble depuis », flamme commune, vision et verset du foyer) ; B. **« Aujourd'hui, à deux »** (`#aujourdhui`), la **seule action principale** de la page, choisie par `CoupleHomeService::today()` : confirmer une retraite → valider le jour du défi → l'étape de méditation → la revue du mois (à partir du 20) → commencer un défi ; sinon « en attente de {conjoint} » ou « tout est vécu » (boutons secondaires) ; C. **« Entre nous »** (`#entre-nous`), fil des 6 derniers moments (`CoupleHomeService::moments()` : signaux, mots laissés dans un défi, défis commencés et vécus, méditations terminées, intentions, rêves ajoutés et vécus, projets, valeurs, revues, retraites, naissance de l'espace) et le formulaire « Un mot pour {conjoint} » ; D. les quatre pièces (`#sanctuaire`) avec un résumé vivant ; « Notre livre de bord » (3 derniers souvenirs) ; rapport croisé ; réglages.
- **L'Atelier `/couple/atelier`** : vision et verset, valeurs, Nos rêves à deux (projets, voyages et expériences, souvenirs). **Le Salon `/couple/salon`** : thèmes, rituels, revue du mois et décisions passées. Les formulaires et ancres (`#vision`, `#reves`, `#reve-N`, `#revue`…) n'ont pas changé ; les anciens liens `/couple#…` (e-mails, notifications déjà envoyés) sont renvoyés vers la bonne page par un petit script de l'accueil.
- **Signaux gardés** (`CoupleSignal`, table `couple_signal`, migration `Version20261208211329`) : chaque signal (site et appli) est enregistré par `CoupleSanctuaryService::sendPing` ; le libellé affiché est relu dans le catalogue, seul le mot libre est gardé.
- Textes de ces pages par `t()` (codes `couple.accueil.*`, `couple.aujourdhui.*`, `couple.moment.*`, `couple.pieces.*`, `couple.atelier.*`, `couple.salon.*`…). Styles communs : `couple/_styles.html.twig` (variables de la palette, terre cuite du couple et or).

## Un espace à part (08/12/2026, « A, B, C, D OK »)

- **Cadre propre**, comme l'administration : `couple/_layout.html.twig` remplace le menu du site (bloc `app_nav` de `base.html.twig`) par la barre du couple : photo ou monogrammes et prénoms, les pièces (Accueil, L'Autel, Le Jardin des défis, L'Atelier, Le Salon, Notre rapport) et « Quitter l'espace couple » (→ `/dashboard`). Sur téléphone, une barre du bas à cinq pièces. Fond du site ; terre cuite pour le bouton principal, la pièce active et ce qui attend, vert du site pour les liens et éléments secondaires, logo KIINI SAWA en bas de la colonne (09/12/2026). Les identifiants `ks-top-nav` / `ks-bottom-nav` sont gardés pour profiter du placement de `base.html.twig`. Pages dans ce cadre : accueil, Atelier, Salon, rapport, Autel, Jardin des défis, Notre bibliothèque (`/couple/bibliotheque`, lot C de Mes livres, 10/12/2026 ; ouverte depuis le Salon, pas dans la liste des pièces ; voir `docs/modules/livres.md`). Les pages d'invitation, d'attente et de verrou gardent le menu du site. L'application mobile ne change pas.
- **Colonne de gauche** (09/12/2026, « A, B, C OK ») : sur ordinateur, la barre du haut devient une colonne de 17rem (`#ks-top-nav.cn-side`) : photo, prénoms, « Ensemble depuis », flamme, les pièces avec leur nom en entier, « Quitter l'espace couple » en bas. Le contenu est décalé (`margin-left`) ; les doubles colonnes de l'accueil attendent donc un écran plus large (1140 et 1240 px). Téléphone inchangé (barre du bas).
- **Ce qui attend dans chaque pièce** : `CoupleNavigation::hints()` (fonction Twig `couple_nav_hints(couple)`), codes `couple.cadre.indice.*` : un mot du conjoint (moins d'un jour), l'étape de méditation ou le jour du défi (« {prenom} a validé, à vous »), retraite à confirmer, vision à écrire, revue du mois (dès le 20) ; sinon un simple repère (intentions, jour du défi). Sur téléphone, un point sur la pièce quand une action attend.
- **« Bienvenue chez vous »** : voile d'accueil une fois par jour et par appareil (`localStorage` `ks-couple-bienvenue-{id}`), jamais si l'appareil demande moins d'animations.
- **Photo du couple** (facultative) : `Couple::photo` / `photoUpdatedAt` (migration `Version20261208213735`), service `CouplePhotos` (JPEG, PNG ou WebP, 8 Mo et 40 mégapixels au plus, réenregistrée en WebP 1600 px sans métadonnées, rangée dans `var/photos-couple/<couple>/`). `GET /couple/photo` la sert aux deux seulement (cache privé) ; `POST /couple/photo` la met, la change ou la retire (`action=remove`), limite `couple_photo` (10 par heure). Effacée à la fermeture (`CoupleService::dissolve`) et avec le compte d'un conjoint (`AccountDeleter`). Politique de confidentialité v6. Tests : `tests/Couple/CouplePhotoTest.php`.

## Ordre des prénoms (09/12/2026)

Le prénom de la femme s'affiche en premier quand le profil le dit (`Couple::shownInOrder()`, utilisé par le cadre,
l'accueil et la page de l'abonnement Duo) ; sinon, l'ordre d'arrivée. La logique A / B (qui valide quoi) ne change pas.

## Règles

- **Accès** : les deux conjoints doivent être PRO. L'abonnement **Duo** (par défaut 119,99 € ou 78 500 FCFA par an) rend les deux PRO en un seul paiement, validé dans `/admin/paiements` (`SubscriptionManager`, période `DUO`).
- **Règles du 10/12/2026** : un compte gratuit ne crée ni ne rejoint un espace couple (`CoupleService::create()` /
  `join()`, avis `#couple-pro` sur les pages « Créer » et « Invitation »). Le Duo peut être réglé pendant que
  l'invitation attend : l'année PRO va alors à la personne invitée si elle a un compte (`CoupleRepository::duoPartnerOf`),
  qui peut ensuite accepter. Quand l'un des deux n'est plus PRO, l'espace reste ouvert **15 jours**
  (`Entitlements::GRACE_DAYS`, `graceUntil()`, `isProOrGrace()`, avis `#couple-grace` avec la date), puis il se ferme
  sans rien effacer.
- **Revue du mois** : l'auteur de la dernière modification (`CoupleReview.updatedBy`) et « Notre prochain moment au
  Salon » (`CoupleReview.nextDate`) sont des colonnes, hors des réponses (qui ne gardent que les 5 questions).
- **Mur des grâces** : date d'exaucement dans `CoupleItem.answeredAt` (distincte de `livedAt`, « Prié le »). L'API
  mobile (`GET /couple/intentions`) renvoie les intentions en prière dans `intentions` et les exaucées dans `answered`.
- **Sanctuaire du Couple** (RFC-001, sur le web et dans l'application mobile, même service `CoupleSanctuaryService`) : accueil `/couple` (parole du jour, flamme commune, les 4 pièces, signal au conjoint : voir « Pages ») ; **L'Autel** `/couple/autel` (méditations à deux, intentions de prière `CoupleItem` INTENTION) ; **Le Jardin des défis** `/couple/defis` (le jour suivant s'ouvre quand les deux ont validé) ; **L'Atelier** `/couple/atelier` (vision, verset, valeurs, projets, rêves) et **Le Salon** `/couple/salon` (thèmes, rituels, revue du mois). Contrôleur web : `CoupleSanctuaryController`. Textes d'origine dans `CoupleSanctuaryCatalog`, **modifiables dans Admin › Textes du site (partie « Sanctuaire du Couple »)** : versets (`couple.verset.N.reference|texte`), défis (`couple.defi.<code>.titre|sous_titre|jour.N`), méditations (`couple.meditation.<code>.titre|sous_titre|etape.N.titre|verset|reflexion|question`), signaux (`couple.signal.<code>.bouton|titre|message`, `{prenom}` = expéditeur). Toujours les lire via `CoupleSanctuaryTexts`, jamais par les constantes.
- **Rythme (décision du fondateur, 23/11/2026)** : un jour de défi et une étape de méditation par date du calendrier ; une étape de méditation n'avance que quand les deux conjoints l'ont validée. Message discret : « La suite s'ouvre demain. Ici, c'est la régularité qui fait grandir, pas la vitesse. » (`CoupleSanctuaryService::RHYTHM_MESSAGE`).
- **Temps de retraite** (`CoupleRetreat`) : proposé par un conjoint, effectif seulement après confirmation de l'autre ; dates choisies par le couple, date de fin obligatoire (se termine d'elle-même), pas de limite de durée ni de fréquence ; l'un ou l'autre peut l'arrêter. Pendant ces dates, plusieurs jours de défi et étapes de méditation le même jour. Historique visible (jours de défi vécus pendant chaque retraite). La flamme compte toujours un jour par date. Spécification : [RFC-001](../roadmap/RFC-001-sanctuaire-couple-360.md).
- **Confidentialité** : les espaces personnels (plans, journal) restent privés. Le rapport croisé n'utilise les résultats de tests que si chacun l'accepte (modifiable dans les réglages).
- **Fermeture** : supprime l'espace commun, jamais les espaces personnels. La suppression du compte d'un conjoint ferme aussi l'espace.
- **Nos rêves à deux** (section `#reves` de `/couple`, 28/11/2026, demande du fondateur) : trois parties. 1) **Nos projets communs** (PROJECT, inchangés : catégorie Être/Faire/Avoir/Donner, échéance, avancement). 2) **Voyages** (TRIP) et **À vivre ensemble** (EXPERIENCE) : titre, destination ou lieu, période en clair (« été 2027 »), budget estimé en clair (EUR ou FCFA), pourquoi ; état **On en rêve → C'est prévu → Vécu** (colonne `category` : DREAM/PLANNED/LIVED, `CoupleItem::DREAM_STATUSES`) ; « ajouté par » affiché. 3) **Ce que nous avons vécu** : les rêves vécus, avec la date (posée à aujourd'hui au passage à « Vécu », modifiable) et **le souvenir** du couple (texte libre) ; « Pas encore vécu » les remet en « C'est prévu ». Le conjoint reçoit une notification (type `COUPLE_SANCTUARY`, e-mail « Sanctuaire du Couple ») quand l'autre ajoute un voyage ou un rêve, et quand il le marque vécu. Pistes écartées de la première version : photo du souvenir, lien avec le Plan d'Intendance (épargne), rappel dans la revue du mois.
- Un conjoint sans compte ouvre le lien, s'inscrit, et revient automatiquement sur l'invitation (`PendingInvitation::COUPLE_KEY`).
- Un conjoint qui a déjà un compte (même adresse que l'invitation) voit l'invitation sur sa page `/couple` et reçoit une notification dans l'application (08/12/2026). `/couple?creer=1` : créer son propre espace malgré une invitation.

## Le regard de mon conjoint (RFC-003, lot R1, 10/12/2026)

- `/couple/regard` : chacun décrit l'autre (29 phrases, une par facette, + 8 blocs DISC, environ 15 minutes, page par
  page avec reprise). Banque : `Personnalite\Psychometrie\ObserverItemBank` (items IPIP réécrits avec {prenom}, même
  calcul que l'autoportrait par `Scorer::ipip`) ; textes modifiables dans Admin › Textes des tests (« Regard du conjoint »).
- Entité `PartnerView` (table `couple_partner_view`, cascade avec le couple), service `PartnerViewService`,
  contrôleur `PartnerViewController`, gabarits `templates/couple/regard/`.
- Règles : réciprocité (je vois le regard de l'autre seulement après avoir terminé le mien), retrait à tout moment,
  refaire au bout de 90 jours (`PartnerView::REDO_DAYS`), notification au conjoint (`COUPLE_SANCTUARY`).
- Affichage : 5 dimensions (niveau en mots), type de fonctionnement, style DISC ; jamais les facettes.
- Carte « Le regard de [prénom] » sur l'accueil du couple (`#regard`). À venir : rapport croisé refait (R2), option
  « Comment je pense que tu me vois » (R3, `PartnerView::KIND_GUESS`), mobile (R4).

## Rapport croisé du regard et « À aborder » (RFC-003, lots R2 et R3, 10/12/2026)

- **R3, « Comment je pense que tu me vois »** : `/couple/regard/supposition/{page}`, les 29 phrases au « vous »
  (`ObserverItemBank::TEXTS['guess']`), sans DISC, `PartnerView::KIND_GUESS` (rater = subject = moi). Proposée après
  mon regard sur l'autre ; visible de moi seul ; pas de notification ; effacée avec « Effacer mes réponses ».
- **R2, rapport croisé** (`/couple/rapport`, partiel `templates/couple/_mirror.html.twig`, fonction Twig
  `couple_mirror(couple)`, calcul `PartnerViewService::mirror`) : « Nos forces ensemble », « Le regard de l'autre »
  (ma carte : mon test et son regard sur moi, plus ma supposition ; sa carte : son test s'il partage, et mon regard
  sur lui), « À en parler ensemble » (une question par dimension marquée), puis « Nos différences » (l'ancien rapport).
  Seuils : `AGREE` 15, `GAP` 20. Jamais de « qui a raison ».
- **« À aborder » au Salon** : entité `CoupleTopic` (table `couple_topic`, cascade), `CoupleTopicService`,
  `CoupleTopicController` (`/couple/salon/sujets`, ajouter ; `/couple/salon/sujets/{id}`, cocher ou retirer),
  partiel `templates/couple/_topics.html.twig` en haut du Salon (fonction Twig `couple_topics`). 20 sujets ouverts
  au plus, pas de doublon.

## Nos jeux à deux (Le Salon, 10/12/2026)

- Paquets de 6 cartes dans `content/couple/jeux.yaml` (`CoupleGameCatalog`). Titres, thèmes et questions sont
  modifiables dans Admin › Textes du site (codes `couple.jeux.<paquet>.titre`, `.sous_titre`, `.<carte>.theme`,
  `.<carte>.moi`, `.<carte>.devine`) ; `CoupleGameService::decks()` applique ces modifications.
- Déroulé (`CoupleGameController`, `/couple/salon/jeux`) : chacun répond pour lui en secret, puis devine l'autre ; une
  fois les deux prêts, chacun retourne les cartes à son rythme (`?carte=N`) et réagit **seulement à la devinette faite
  sur lui** (`CoupleGame::sideJudgedBy`). La partie se termine quand les deux ont réagi à toutes les cartes.
- Une seule partie en cours par paquet (relancer rouvre la partie, sans nouvelle notification).
- Une carte « Belle surprise » peut être mise au prochain Salon (liste « À aborder », source `jeu`).
- Écriture des cartes : neutre (pas d'accord au masculin ou au féminin), tournure « Quelle est la … que {prenom} … ».

## Dans le code

- `CoupleHomeService` : « Aujourd'hui, à deux », fil « Entre nous », souvenirs de l'accueil.
- `CoupleService` : création, `join()`, `canUse()`, éléments communs, revue, `crossReport()` (Big Five, type, style, ennéagramme, avec des pistes quand les conjoints diffèrent).
- Entités : `Couple`, `CoupleItem` (VALUE, PROJECT, THEME, RITUAL, INTENTION, TRIP, EXPERIENCE ; champs des rêves : `place`, `period`, `budget`, `memory`, `livedAt`), `CoupleService::dreams()` (prévu d'abord, puis rêves, puis vécus du plus récent), `CoupleReview` (une par mois).
