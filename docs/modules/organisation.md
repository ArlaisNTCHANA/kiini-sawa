# Module Organisation

**Interface utilisateur** : Oui (`/organisation`, lien d'invitation `/rejoindre/{code}`, administration `/admin/organisations`)

## Rôle

Offre B2B pour les églises, associations, entreprises et coachs : un pack de places pour un an,
chaque membre devient PRO, les responsables suivent l'engagement, les accompagnateurs suivent leurs membres.

## Décisions (15/11/2026)

- **Confidentialité** : responsables et accompagnateurs voient des indicateurs d'engagement ; le contenu des plans seulement si le membre l'accepte (modifiable à tout moment) ; le journal jamais.
- **Prix** : pack de places pour un an (10, 25, 50, 100, 250), remise de volume de 0 à 35 %. Prix d'une place réglable dans la configuration (par défaut 30 € ou 10 000 FCFA par an).
- **Rôles** : responsable principal (OWNER : tout, y compris l'achat de places), responsable (LEADER : membres et rôles), accompagnateur (MENTOR : seulement les membres qui lui sont confiés), membre.

## Parcours

1. Un responsable crée l'espace (gratuit) ou l'administrateur le crée pour un pilote, avec des places offertes.
2. Il partage le lien d'invitation (copie, WhatsApp, emails groupés). Un visiteur sans compte est accueilli, s'inscrit, et revient automatiquement sur l'invitation.
3. Le membre rejoint en choisissant de partager ou non ses plans. Il faut des places valides pour rejoindre (règle
   du 10/12/2026 : pas de membre gratuit) ; la place le rend PRO. Sans places valides, pas d'invitation par e-mail.
   - **Fin des places** : 15 jours de grâce (`Organisation::GRACE_DAYS`, `openUntil()`, `isOpen()`, `isInGrace()`),
     avec un avis `#org-grace` ; les membres restent PRO jusque-là. Ensuite l'organisation est fermée : les membres
     voient `organisation/closed.html.twig`, le propriétaire est mené aux places ; « Ma place » reste ouverte pour
     partir. Rien n'est effacé, tout revient au renouvellement.
4. Le responsable principal commande un pack et déclare son paiement ; l'administrateur valide dans `/admin/paiements` ; un reçu est émis (numérotation commune aux abonnements).

## L'espace organisation (09/12/2026)

Une fois l'organisation créée ou rejointe, `/organisation` ouvre un **espace à part** : le menu du site laisse la place
à une colonne à gauche sur ordinateur (médaillon aux initiales, nom, type, rôle, places utilisées, changement
d'organisation si l'on en a plusieurs, pièces, logo, « Quitter l'espace » vers Aujourd'hui) et à une barre du bas sur
téléphone. Couleurs du site (vert, touche d'or). Cadre commun réutilisable : `templates/shared/space/_nav.html.twig`.

| Pièce | Route | Qui la voit |
|---|---|---|
| Accueil | `/organisation?org=ID` (`app_organisation_index`) | tout le monde ; indicateurs et « À regarder » pour responsables et accompagnateurs |
| Membres | `/organisation/ID/membres` | responsables (tous les membres), accompagnateurs (leurs membres) |
| Inviter | `/organisation/ID/invitations` (GET) | responsables |
| Places et paiements | `/organisation/ID/places` (GET) | responsable principal |
| Ma place | `/organisation/ID/moi` (GET) | tout le monde |

Une pièce non permise ramène à l'accueil ; une organisation dont on n'est pas membre répond 404. Chaque action (POST)
ramène à sa pièce. Ce qui attend dans chaque pièce (« Plus de place libre », « Commande en vérification », « À
renouveler avant le… », « Places non actives »…) : `OrganisationNavigation::rooms()` (fonction Twig
`organisation_rooms`), textes `organisation.cadre.indice.*`. Tous les textes passent par `t('organisation.…')`.

## Dans le code

- `OrganisationService` : création, `join()` (contrôle des places), `leave()`, `canSee()`, `canReadPlans()`, `stats()` (aucun contenu personnel), packs et commandes.
- `Entitlements::proUntil()` prend en compte la meilleure date entre l'abonnement personnel et les organisations.
- L'export RGPD ne suit pas les relations vers les autres membres (`UserDataExporter::SKIPPED_ASSOCIATIONS`).

## Emplacements

| Élément | Chemin |
|---|---|
| Code | `src/Organisation/` |
| Templates | `templates/organisation/` |
| Tests | `tests/Organisation/` |

## « Mes lectures » pour l'accompagnateur (lot E1, 10/12/2026)

- Le membre coche « Je montre mes lectures à mon accompagnateur » dans « Ma place » (éteint au départ, seulement
  s'il a un accompagnateur) : `Membership.shareReadings`.
- Seul son accompagnateur voit ses livres en cours et les 5 derniers lus (`app_organisation_member_readings`) ;
  jamais les notes. Les responsables ne les voient pas.

