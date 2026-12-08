# Module Couple

**Interface utilisateur** : Oui (`/couple`, invitation `/couple/rejoindre/{code}`, rapport `/couple/rapport`, Sanctuaire du Couple : `/couple/autel`, `/couple/defis`, signal `/couple/signal`)

## Rôle

Un espace commun pour deux conjoints : vision et verset du couple, valeurs communes, projets communs
(Être / Faire / Avoir / Donner, échéance, avancement), thèmes de croissance (communication, vie spirituelle,
finances, intimité, parentalité, familles, temps, projets, santé, service), rituels de couple,
revue de couple mensuelle et rapport croisé des deux profils de personnalité. Depuis le 28/11/2026, les projets
communs font partie de **« Nos rêves à deux »** avec les voyages et les expériences à vivre ensemble.

## Règles

- **Accès** : les deux conjoints doivent être PRO. L'abonnement **Duo** (par défaut 119,99 € ou 78 500 FCFA par an) rend les deux PRO en un seul paiement, validé dans `/admin/paiements` (`SubscriptionManager`, période `DUO`).
- **Sanctuaire du Couple** (RFC-001, sur le web et dans l'application mobile, même service `CoupleSanctuaryService`) : bloc « Notre Sanctuaire » en tête de `/couple` (parole du jour, flamme commune, les 4 pièces, signal au conjoint) ; **L'Autel** `/couple/autel` (méditations à deux, intentions de prière `CoupleItem` INTENTION) ; **Le Jardin des défis** `/couple/defis` (le jour suivant s'ouvre quand les deux ont validé) ; **L'Atelier** (vision, verset, projets) et **Le Salon** (thèmes, rituels, revue du mois) sont les sections existantes de `/couple`. Contrôleur web : `CoupleSanctuaryController`. Textes d'origine dans `CoupleSanctuaryCatalog`, **modifiables dans Admin › Textes du site (partie « Sanctuaire du Couple »)** : versets (`couple.verset.N.reference|texte`), défis (`couple.defi.<code>.titre|sous_titre|jour.N`), méditations (`couple.meditation.<code>.titre|sous_titre|etape.N.titre|verset|reflexion|question`), signaux (`couple.signal.<code>.bouton|titre|message`, `{prenom}` = expéditeur). Toujours les lire via `CoupleSanctuaryTexts`, jamais par les constantes.
- **Rythme (décision du fondateur, 23/11/2026)** : un jour de défi et une étape de méditation par date du calendrier ; une étape de méditation n'avance que quand les deux conjoints l'ont validée. Message discret : « La suite s'ouvre demain. Ici, c'est la régularité qui fait grandir, pas la vitesse. » (`CoupleSanctuaryService::RHYTHM_MESSAGE`).
- **Temps de retraite** (`CoupleRetreat`) : proposé par un conjoint, effectif seulement après confirmation de l'autre ; dates choisies par le couple, date de fin obligatoire (se termine d'elle-même), pas de limite de durée ni de fréquence ; l'un ou l'autre peut l'arrêter. Pendant ces dates, plusieurs jours de défi et étapes de méditation le même jour. Historique visible (jours de défi vécus pendant chaque retraite). La flamme compte toujours un jour par date. Spécification : [RFC-001](../roadmap/RFC-001-sanctuaire-couple-360.md).
- **Confidentialité** : les espaces personnels (plans, journal) restent privés. Le rapport croisé n'utilise les résultats de tests que si chacun l'accepte (modifiable dans les réglages).
- **Fermeture** : supprime l'espace commun, jamais les espaces personnels. La suppression du compte d'un conjoint ferme aussi l'espace.
- **Nos rêves à deux** (section `#reves` de `/couple`, 28/11/2026, demande du fondateur) : trois parties. 1) **Nos projets communs** (PROJECT, inchangés : catégorie Être/Faire/Avoir/Donner, échéance, avancement). 2) **Voyages** (TRIP) et **À vivre ensemble** (EXPERIENCE) : titre, destination ou lieu, période en clair (« été 2027 »), budget estimé en clair (EUR ou FCFA), pourquoi ; état **On en rêve → C'est prévu → Vécu** (colonne `category` : DREAM/PLANNED/LIVED, `CoupleItem::DREAM_STATUSES`) ; « ajouté par » affiché. 3) **Ce que nous avons vécu** : les rêves vécus, avec la date (posée à aujourd'hui au passage à « Vécu », modifiable) et **le souvenir** du couple (texte libre) ; « Pas encore vécu » les remet en « C'est prévu ». Le conjoint reçoit une notification (type `COUPLE_SANCTUARY`, e-mail « Sanctuaire du Couple ») quand l'autre ajoute un voyage ou un rêve, et quand il le marque vécu. Pistes écartées de la première version : photo du souvenir, lien avec le Plan d'Intendance (épargne), rappel dans la revue du mois.
- Un conjoint sans compte ouvre le lien, s'inscrit, et revient automatiquement sur l'invitation (`PendingInvitation::COUPLE_KEY`).
- Un conjoint qui a déjà un compte (même adresse que l'invitation) voit l'invitation sur sa page `/couple` et reçoit une notification dans l'application (08/12/2026). `/couple?creer=1` : créer son propre espace malgré une invitation.

## Dans le code

- `CoupleService` : création, `join()`, `canUse()`, éléments communs, revue, `crossReport()` (Big Five, type, style, ennéagramme, avec des pistes quand les conjoints diffèrent).
- Entités : `Couple`, `CoupleItem` (VALUE, PROJECT, THEME, RITUAL, INTENTION, TRIP, EXPERIENCE ; champs des rêves : `place`, `period`, `budget`, `memory`, `livedAt`), `CoupleService::dreams()` (prévu d'abord, puis rêves, puis vécus du plus récent), `CoupleReview` (une par mois).
