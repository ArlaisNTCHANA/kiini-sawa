# Étude : lire la Bible dans KIINI SAWA

01/12/2026. Demande du fondateur : « télécharger les bibles » pour qu'on puisse **lire la Bible sur le site**.
Étude seulement : rien n'est codé. Les décisions à prendre sont numérotées en fin de document.

## 1. Ce qui existe déjà

- **Une Louis Segond 1910** sur l'ordinateur de développement (`var/bible/lsg.json`, 66 livres, 31 102 versets). Elle
  sert seulement à vérifier les citations (`bin/outils/bible.py`) et n'est pas en ligne. Sa source (midvash/bible-data)
  n'est pas vérifiée (`sourceVerified: false`) : pour le site, on reprendra le texte d'une source reconnue (eBible.org)
  et on recoupera les deux.
- **Environ 1 500 références de versets** déjà écrites dans le site : fiches des personnages bibliques (≈ 980),
  lectures des tests (≈ 350), livre KIINI (≈ 125), Académie (≈ 75). Aujourd'hui ce sont du texte simple : on ne peut
  pas cliquer pour lire le verset.
- **La lecture hors ligne** (lot 1, 29/11/2026, `docs/ETUDE-hors-ligne.md`) : le livre KIINI, les plans, les rapports
  et l'agenda se gardent sur l'appareil avec l'accord de la personne. La Bible peut suivre le même chemin.

## 2. Les traductions

| Traduction | Droits | Proposition |
|---|---|---|
| **Louis Segond 1910** | Domaine public | **Au lancement**, traduction par défaut (la plus lue en Afrique francophone, déjà celle des citations du site) |
| **Darby (1885)** | Domaine public | **Au lancement**, pour comparer |
| Néo-Crampon Libre (2022) | Licence libre CC BY-SA 4.0 (citer la Fraternité de Tibériade) | À décider : seule moderne libre, mais catholique (livres en plus) |
| Ostervald, Martin, Bovet-Bonnet, Crampon 1923 | Domaine public | Possibles plus tard, peu utiles au départ |
| Segond 21, Semeur, Parole de Vie, Français courant… | Protégées | Après la création de l'entreprise, par accord avec l'éditeur ou par API.Bible |

**YouVersion** : son API est réservée aux applications sans abonnement ni publicité ; KIINI SAWA a le PRO, donc non.

## 3. Ce que la personne pourra faire (lot 1)

1. **Lire** : choisir un livre, un chapitre, lire les versets numérotés ; chapitre précédent / suivant.
2. **Aller à un passage** : taper « Jean 3:16 » ou « Ps 23 » dans une barre de recherche.
3. **Chercher un mot** : « pardon », « sagesse »… avec la liste des versets trouvés.
4. **Comparer** : Louis Segond et Darby côte à côte, verset par verset.
5. **Cliquer sur une référence partout dans le site** : dans le livre KIINI, les fiches de personnages, les rapports de
   tests et l'Académie, « Jean 3:16 » devient un lien ; une petite fenêtre affiche le verset, avec « Lire le chapitre ».
6. **Hors ligne** : une case « Garder la Bible sur cet appareil » (environ 2 Mo par traduction). Sans réseau, la Bible
   reste lisible en entier.

## 4. Lot 2 : la Bible au service des plans (demande du fondateur, 01/12/2026)

- **Commenter** un verset, un groupe de versets ou un chapitre entier. Recommandation : un commentaire est une **note
  du journal** rattachée au passage (pas un second carnet). Il apparaît sous le passage dans la Bible *et* dans le
  journal, se cherche et s'exporte avec le reste. Il est attaché au passage, pas à la traduction : visible en Louis
  Segond comme en Darby.
- **« Mettre en pratique »** depuis un passage : créer une action dans l'un des 6 plans, un rituel ou une tâche de
  l'agenda. L'action garde le lien (« Inspiré de Jacques 1:22 ») ; le passage montre les actions qui en sont nées.
- Personnel et privé : rien n'est partagé (ni Partenaire de Redevabilité, ni couple) sans décision ultérieure.
- Ensuite, à décider : surligner, plans de lecture qui deviennent un rituel, verset du jour, Bible dans l'application
  mobile.

## 5. Comment ce serait construit (pour le développeur)

- **Module `Bible`** (`src/Bible`, `templates/bible`, `tests/Bible`, `docs/modules/bible.md`).
- **Données** : table `bible_verse` (traduction, livre, chapitre, verset, texte), remplie par une commande
  `app:bible:import` à partir des fichiers téléchargés (≈ 31 000 lignes par traduction). Index plein texte pour la
  recherche de mots (à tester sur MariaDB : accents, mots courts).
- **Noms des livres** : une seule liste française (66 livres, abréviations « Gn », « Ps », « 1 Co »…) partagée par la
  page de lecture, la recherche et les liens. Celle de `bin/outils/bible.py` sert de départ.
- **Liens automatiques** : un filtre Twig qui reconnaît les références dans les textes déjà affichés ; aucun texte de
  l'auteur n'est modifié.
- **Hors ligne** : un fichier par traduction, servi avec cache long ; le service worker l'ajoute à la lecture hors
  ligne (`/hors-ligne/lecture`).
- **Crédits** : une page « À propos des traductions » (source, domaine public, licence de la Néo-Crampon si retenue).
- **Contrôles** : test du nombre de livres, chapitres et versets ; recoupement eBible / midvash ; les citations déjà
  vérifiées par `BiblicalFiguresTest` doivent se retrouver mot pour mot.

Taille estimée : lot 1 en deux ou trois chantiers (lecture et recherche ; liens dans le site ; hors ligne).

## 6. Décisions du fondateur (01/12/2026)

Toutes les propositions sont validées :
1. Louis Segond 1910 et Darby (pas de Néo-Crampon pour l'instant) ; ajout demandé ensuite : Berean Standard Bible
   et World English Bible (anglais, domaine public). Chantier 1 livré le 01/12/2026 : `docs/modules/bible.md`.
2. Gratuite pour tous. 3. Lisible sans compte. 4. Menu « La Méthode » : Le livre · La Bible · L'Académie.
5. Références cliquables partout dans le site. 6. Ordre : lecture et recherche, puis liens, puis hors-ligne ; le lot 2
   (commentaires, « Mettre en pratique ») vient après.

Piège à vérifier dès le chantier 1 : la numérotation des versets peut différer entre Segond et Darby à quelques
endroits (titres des Psaumes, fin de Malachie…). Les passages sont repérés par livre, chapitre et verset selon la
Segond ; les écarts sont listés et testés.
