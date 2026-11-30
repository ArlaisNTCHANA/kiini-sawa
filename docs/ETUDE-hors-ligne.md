# Étude : une application KIINI SAWA utilisable hors ligne (Mac, Windows, tablettes)

29/11/2026. Demande du fondateur : « publier une version hors ligne, Mac, Windows et tablette, téléchargeable sur le
site ». Étude seulement : rien n'est codé.

## 1. Ce qui existe déjà

- **Application installable** (PWA) : `public/manifest.webmanifest`, `public/sw.js`, page « Installer l'application »
  (`app_install`). Elle s'installe avec Chrome ou Edge sur Mac et Windows, depuis le navigateur sur tablette Android,
  par Safari « Ajouter à l'écran d'accueil » sur iPad.
- **Mode rapide hors ligne** (`src/Rapide`, `templates/rapide`) : c'est le modèle à reprendre.
  - la page `/rapide` ne contient aucune donnée personnelle : l'appareil la garde ;
  - les données du jour viennent de `/api/rapide/aujourdhui` et sont copiées dans le navigateur (IndexedDB `ks-rapide`) ;
  - les saisies faites sans réseau (rituels cochés, notes) attendent dans une file et partent par `/api/rapide/sync`,
    chacune avec un identifiant unique (`SyncOperation`) : une saisie envoyée deux fois n'est appliquée qu'une fois ;
  - les saisies portent la clé du compte : si quelqu'un d'autre est connecté au retour du réseau, rien n'est appliqué ;
  - à la déconnexion, `ksLogoutCleanup()` efface la copie locale.
- **Le reste du site exige le réseau** : sans connexion, toute page renvoie vers `/rapide` (écrans du quotidien) ou
  vers « hors ligne ».
- **L'API de l'application mobile** (`/api/mobile/v1/…`, jeton) sait déjà mettre en forme les plans, le livre, le
  journal, les rituels, les revues, les tests, l'Académie : ses « sérialiseurs » peuvent servir aussi au hors-ligne du
  site.

## 2. Pourquoi pas des fichiers .dmg / .exe / iPad à télécharger

- Une application emballée (Electron, Tauri) ne marche pas mieux hors ligne : les données restent sur le serveur, il
  faudrait le même travail de copie et de synchronisation.
- Sans certificat de signature, Mac et Windows affichent « application non vérifiée » (Apple : environ 100 € par an ;
  Windows : 200 à 400 € par an).
- Sur iPad, une application ne s'installe que par l'App Store (hors marchés alternatifs de l'Union européenne).
- Une seule application installable couvre Mac, Windows et tablettes, se met à jour toute seule, sans store.

**Recommandation** : étendre le hors-ligne de l'application installable, sur le modèle du mode rapide.

## 3. Ce qui peut marcher sans réseau

| Écran | Hors ligne | Comment | Difficulté |
|---|---|---|---|
| Livre KIINI (la méthode) | Lecture | Chapitres gardés sur l'appareil (≈ 0,3 Mo pour tout le livre) ; texte intégral seulement pour un compte PRO, comme en ligne | Faible |
| Mes plans (les 6) | Lecture | Copie du dernier état de chaque plan, affichée en lecture | Moyenne |
| Rapports de tests | Lecture | Le dernier rapport de chaque test, en lecture (sans PDF) | Moyenne |
| Rituels du jour | Lecture et écriture | Déjà fait (mode rapide) | Fait |
| Journal | Écriture, lecture des notes récentes | Déjà fait pour la note rapide ; à étendre à la lecture des 30 dernières notes | Faible |
| Revue de la semaine | Écriture | Brouillon gardé, envoyé au retour du réseau | Moyenne |
| Académie | Lecture des leçons commencées | Leçons du parcours en cours ; exercices envoyés au retour | Moyenne |
| Agenda | Lecture | Copie des 30 prochains jours | Moyenne |
| Modifier un plan | Non, au début | Risque de conflit (même plan modifié sur deux appareils) : réservé au réseau dans un premier temps | Élevée |
| Tests (passer un test), couple, Partenaires de Redevabilité, organisation, abonnement, administration | Non | Ont besoin du serveur ou d'une autre personne | — |

## 4. Règles proposées

1. **Avec l'accord de la personne, appareil par appareil** : une case « Garder mes données sur cet appareil pour
   les lire sans réseau », décochée par défaut. Sur un ordinateur partagé, rien n'est gardé.
2. **Effacement** : à la déconnexion (déjà en place), à la fin de l'abonnement PRO pour le contenu PRO, et après 30
   jours sans connexion.
3. **Rien de sensible ne quitte le serveur sans raison** : pas de coordonnées de Partenaires de Redevabilité, pas de
   données du couple, pas de données d'une organisation.
4. **Les saisies hors ligne** suivent le modèle du mode rapide : identifiant unique, clé du compte, application une
   seule fois, message clair si un autre compte est connecté.
5. **Écrans en lecture** : un bandeau « Hors ligne : version du jj/mm à hh:mm » pour savoir que ce n'est pas à jour.

## 5. Limites à connaître

- **iPad et iPhone** : l'application doit être ajoutée à l'écran d'accueil ; dans Safari seul, l'appareil peut effacer
  les données gardées après quelques jours sans visite. Les tablettes Android et les ordinateurs (Chrome, Edge) n'ont
  pas cette limite.
- **Firefox sur ordinateur** ne sait pas installer l'application (le site reste utilisable).
- **Première ouverture** : il faut avoir ouvert l'application une fois avec réseau et coché la case pour que la copie
  existe.
- **Conflits** : en écriture, seuls le journal (ajout de notes), les rituels (une case par jour) et les brouillons de
  revue sont proposés, parce qu'ils ne se contredisent pas d'un appareil à l'autre.

## 6. Découpage proposé

- **Lot 1, lecture** : livre KIINI, plans, derniers rapports de tests, agenda ; case d'accord, bandeau « hors ligne »,
  effacements. Réutilise les sérialiseurs de l'API mobile derrière des adresses réservées à la personne connectée.
- **Lot 2, écriture** : journal étendu, brouillon de la revue de la semaine, leçons et exercices de l'Académie en cours.
- **Lot 3, plus tard et seulement si besoin** : modifier un plan hors ligne (gestion des conflits).

Chaque lot : tests automatiques (bascule hors ligne simulée), vérification sur Chrome (Mac et Windows), Edge,
tablette Android et iPad, puis déploiement avec l'accord du fondateur.

## 7. Décisions à prendre par le fondateur

1. La case « Garder mes données sur cet appareil » décochée par défaut : d'accord ?
2. Le livre complet hors ligne réservé aux comptes PRO (comme en ligne) : d'accord ?
3. Commencer par le lot 1 (lecture) ?
