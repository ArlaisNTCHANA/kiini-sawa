# Module Bible

Lecture de la Bible, gratuite et publique (sans compte). Décisions du fondateur : `docs/ETUDE-bible.md` (01/12/2026).

## Ce que voit la personne

- `/bible` : sommaire (Ancien et Nouveau Testament), barre de recherche, choix de la traduction.
- `/bible/{livre}/{chapitre}` : le chapitre ; `?traduction=darby|bsb|web` (Segond par défaut), `?comparer=…` (deux
  colonnes, une seule sur téléphone), `?versets=16-18` (versets surlignés ; l'adresse se termine par `#v16`).
- `/bible/{livre}` renvoie au chapitre 1.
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

## Tests

`tests/Bible/BibleTest.php` : nombre de chapitres et de versets de chaque traduction, versets connus, nettoyage de la
Darby, références, pages publiques, comparaison, recherche, menu et plan du site.

## Reste à faire (étude, section 3 et 4)

1. Rendre les références du site cliquables (fenêtre avec le verset), y compris les passages sur plusieurs chapitres.
2. Lecture hors ligne (case « Garder la Bible sur cet appareil »).
3. Lot 2 : commentaires sur un passage (notes du journal), « Mettre en pratique » vers un plan, un rituel ou l'agenda.
