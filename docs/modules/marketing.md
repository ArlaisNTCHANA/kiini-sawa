# Module Marketing (09/12/2026)

**Admin › Les contenus › Marketing (réseaux sociaux)** (`/admin/marketing`, administrateurs seulement) : la réserve
d'idées à publier sur Facebook, Instagram, WhatsApp, TikTok / Reels / Shorts et YouTube. Le site **prépare**, le
fondateur **publie** lui-même : rien ne part automatiquement, aucun compte de réseau social n'est relié.

## Ce qu'on y trouve

- **Le message** : `doc('marketing.message')` (`content/textes/marketing/message.md`), modifiable dans Admin › Textes
  du site : KIINI SAWA en une phrase et en 30 secondes, pour qui, ton, mots à employer, interdits, appels à l'action.
- **Les 14 prochains jours** : publications datées, retards, et « Préparer le calendrier » (une idée par jour à partir
  d'une date, sur tous ses réseaux ; une idée déjà datée ou publiée garde ses dates et ne prend pas de jour, si bien
  qu'un nouveau mois s'enchaîne au précédent ; la date proposée est le lendemain de la dernière publication prévue).
- **La réserve d'idées** : filtres mois (30 idées par mois, dans l'ordre du fichier) / thème / réseau / état. Chaque idée a sa page (`/admin/marketing/idee/{id}`) :
  les mots de départ (citation du livre avec son chapitre, verset de la Bible du site), les images, puis un bloc par
  réseau (texte à copier, lien suivi, « Retoucher », « C'est publié », date prévue).

## Où vivent les données

- **Les idées** : `content/marketing/publications.yaml` (versionné, lu à chaque affichage ; pas de commande d'import).
  Champs : `id`, `theme`, `source` (livre / academie / application), `title`, `link` (page d'arrivée publique),
  `quote` (phrase du livre, **mot pour mot**), `verse` (**référence seule**), `slides` (carrousel), puis un texte par
  réseau : `facebook`, `instagram`, `whatsapp`, `video` (script 30-60 s : accroche, tension, enseignement, action,
  appel), `youtube` (facultatif : titre, plan, description). L'ordre du fichier est l'ordre suggéré.
- **Le suivi** : table `marketing_publication` (idée × réseau, unique) : date prévue, date de publication, texte
  retouché par le fondateur (null = texte d'origine). Ajouter, retirer ou réordonner des idées dans le YAML ne casse
  rien ; une idée retirée garde ses lignes de suivi, sans effet.

## Règles vérifiées par `tests/Marketing/MarketingTest.php`

- `MarketingLibrary::problems()` vide pour chaque idée : citation retrouvée dans `content/livre` (texte normalisé :
  Markdown, apostrophes, espaces), verset trouvé, thème et réseaux connus, **versets cités dans les textes conformes à
  Segond 1910** (`misquotedVerses` : « … » suivi ou précédé de la référence sur la même ligne ; « … » marque une coupe).
- Au moins 30 idées, identifiants uniques, Facebook / Instagram / WhatsApp / vidéo remplis.
- Le nom du fondateur n'apparaît ni dans le YAML ni dans le message.
- Accès : anonyme redirigé, membre 403 ; actions texte, remise à l'origine, date, publié, calendrier.

## Liens suivis

`{lien}` dans un texte est remplacé par `MarketingLibrary::trackedLink()` (convention de
`docs/media/brief-lancement-media.md` § 10) : `utm_source` = réseau, `utm_medium` = post / message / video,
`utm_campaign` = thème, `utm_content` = identifiant de l'idée. Instagram et TikTok n'ont de lien cliquable que dans la
bio : on y affiche le lien de la bio (`/?utm_source=instagram&utm_medium=bio`). Résultats : Admin › Provenance des
inscrits (module Media).

## Les images

`assets/js/marketing-cards.js` dessine dans le navigateur (canvas, rien n'est stocké) : carré 1080×1080, vertical
1080×1920 (Statut, Story), verset sur fond clair, carrousel 1080×1350 (une image par `slides`). Couleurs lues dans les
variables CSS du site, polices Playfair Display et Inter, monogramme KS et « kiinisawa.com ». Bouton « Télécharger »
(PNG). Pas de photo, pas de visage.

## Écrire de nouvelles idées

Tutoiement (réseaux) ; la Bible « dit », le livre KIINI « propose » ; première mention en entier *KIINI, Bâtis la vie
pour laquelle tu as été créé* ; formulations neutres ; Partenaire de Redevabilité en entier ; aucun chiffre, avis ni
témoignage inventé ; pas l'histoire personnelle du fondateur ; un seul appel à l'action. Lancer
`php bin/phpunit tests/Marketing` après chaque ajout.
