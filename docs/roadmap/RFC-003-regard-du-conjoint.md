# RFC-003 : Le regard de mon conjoint (et le rapport croisé refait)

* **Statut** : validée le 10/12/2026 avec les choix par défaut du § 9 (phrases choisies par l'IA, à relire ; option R3 plus tard ; 90 jours ; seuils 15 / 20). Lot R1 déployé le 10/12/2026 ; **lots R2 et R3 faits** ; R4 (mobile) à faire.
* **Cible** : espace couple (PRO, Duo), web d'abord, puis l'application mobile.
* **Modules touchés** : `Couple` (nouvelles entités, rapport), `Personnalite\Psychometrie` (réutilisé, pas modifié).

---

## 1. Le problème

Le rapport croisé actuel (`CoupleService::crossReport`, `templates/couple/report.html.twig`) met côte à côte deux
autoportraits : les cinq grandes dimensions (conseil générique si l'écart dépasse 25), les lettres du type de
fonctionnement, le style DISC, l'ennéagramme. Il ne dit pas ce que chacun voit de l'autre, ne nomme pas les forces du
couple, ne donne aucune question à se poser et ne mène pas au Salon.

## 2. L'idée

Chaque conjoint remplit un questionnaire court **sur l'autre**. Le rapport compare, pour chacun :

| Vue | Qui répond | Obligatoire |
|---|---|---|
| **Moi vu par moi** | moi (tests existants : profil complet, DISC) | oui (déjà fait) |
| **Moi vu par toi** | mon conjoint, questionnaire « regard » | oui |
| **Comment je pense que tu me vois** | moi, même questionnaire, « à ta place » | non (option) |

On ne fait **pas** repasser les tests complets à l'autre : 120 phrases sur quelqu'un d'autre, c'est long et peu fiable.
On ne fait **pas** l'ennéagramme par le conjoint : il porte sur des motivations intérieures, l'autre devinerait.

## 3. Le questionnaire « regard »

Environ **15 minutes**, en deux parties.

### 3.1 Cinq grandes dimensions (30 phrases)
- Une phrase par facette retenue (30 facettes dans `IpipItemBank::FACETS`), choisie parmi les phrases existantes de la
  banque (celle qui se voit le mieux de dehors), **réécrite à la troisième personne** : « Il/Elle se fait du souci pour
  beaucoup de choses. » Le prénom remplace « il/elle » à l'affichage (« Paul se fait du souci… »).
- Même échelle de 1 à 5, libellés adaptés : « Pas du tout lui/elle » … « Tout à fait lui/elle ».
- Phrases dans une banque à part, `Psychometrie\ObserverItemBank` (numéro de l'item d'origine, facette, sens, texte),
  modifiables par l'administrateur comme les autres textes des tests (`Content::get`).
- Score : moyenne par dimension, ramenée sur 0–100 **de la même façon que l'autoportrait** pour pouvoir comparer.
  Le type de fonctionnement se déduit des facettes avec `Scorer::type()` (déjà utilisé pour l'autoportrait).
- Limite assumée et dite dans le rapport : une phrase par facette suffit pour les dimensions, pas pour juger une
  facette seule. Le rapport ne montre donc **que les 5 dimensions et le type**, jamais les facettes du regard.

### 3.2 Style DISC (8 blocs)
- 8 des blocs de `DiscBank::BLOCKS` : « le mot qui lui ressemble le plus / le moins », comme la confirmation par les
  proches (`ConfirmationService`), qui fait déjà ce travail.
- Résultat : le style principal vu par le conjoint (D, I, S ou C) et le second.

### 3.3 « Comment je pense que tu me vois » (option)
- Les mêmes 30 phrases, à la deuxième personne, remplies par moi : « Mon conjoint dirait que je… ».
- Proposé à la fin du questionnaire sur l'autre, en une ligne, jamais imposé.

## 4. Le nouveau rapport croisé

Ordre de la page (`/couple/rapport`), du plus encourageant au plus délicat :

1. **Nos forces ensemble** : les dimensions où les deux regards se rejoignent et où le couple est fort (par ex. deux
   personnes vues comme fiables et organisées), en trois phrases au plus.
2. **Pour chacun de nous** (une carte par conjoint), les quatre cases :
   - **Ce que nous voyons tous les deux** : écart autoportrait / regard < 15 points.
   - **Ce que ton conjoint voit et que tu ne vois pas** : le regard est nettement plus haut (≥ 20 points), souvent
     une force ignorée ; ou plus bas, un angle mort, dit avec douceur.
   - **Ce que tu vis et montres peu** : l'autoportrait est nettement plus haut que le regard (par ex. une
     sensibilité forte que l'autre ne remarque pas).
   - **Ce que tu croyais qu'il pensait** (si l'option est remplie) : là où ma supposition se trompe le plus.
3. **Nos différences** (existant, gardé) : écarts entre les deux personnes, types, styles DISC, ennéagramme.
4. **À en parler ensemble** : pour chaque écart marquant, une ou deux questions (textes modifiables), avec un bouton
   « Mettre au prochain Salon ». Le Salon n'a pas d'ordre du jour aujourd'hui : on en ajoute un, simple (liste
   « À aborder » sur la revue du mois, `CoupleReview`, affichée en haut du Salon, chaque sujet coché une fois parlé).

Le mot « juste », une note de justesse ou « qui a raison » n'apparaissent nulle part : ce sont des perceptions.

## 5. Règles et garde-fous

- **Réciprocité** : je vois le regard de mon conjoint sur moi seulement après avoir rempli le mien sur lui. Avant, la
  page dit « Votre conjoint a répondu ; remplissez le vôtre pour découvrir les deux. »
- **Autoportrait requis** pour la comparaison : sans profil complet, le regard s'affiche seul, avec l'invitation à
  passer le test.
- **Le partage des tests** (`Couple::sharesTests`) s'applique : si je ne partage pas mes tests, mon conjoint ne voit
  pas ma carte « Pour chacun de nous ».
- **Retirer son regard** : chacun peut effacer ce qu'il a répondu sur l'autre, à tout moment.
- **Refaire** : un regard par personne et par conjoint ; on peut le refaire au bout de 3 mois (on garde le précédent
  pour montrer l'évolution plus tard).
- **Personne d'autre** ne voit ce regard : ni le Partenaire de Redevabilité, ni l'organisation, ni l'administrateur
  dans ses pages (seulement des chiffres globaux : nombre de regards remplis).
- **Fin du couple** : quand l'un quitte l'espace (`CoupleService::dissolve`), les regards sont supprimés avec lui
  (suppression en cascade).
- **Accès** : PRO avec délai de grâce, comme le reste de l'espace couple (`CoupleService::canUse`).

## 6. Données

Nouvelle entité `Couple\Entity\PartnerView` (table `couple_partner_view`) :

| Champ | Type | Rôle |
|---|---|---|
| `couple` | ManyToOne Couple, CASCADE | |
| `rater` | ManyToOne User | qui répond |
| `subject` | ManyToOne User | sur qui |
| `kind` | `VIEW` ou `GUESS` | regard sur l'autre, ou supposition sur soi |
| `answers` | JSON | réponses brutes (item → 1–5, bloc DISC → plus/moins) |
| `scores` | JSON | dimensions 0–100, type, style DISC |
| `createdAt`, `completedAt` | DATETIME | brouillon possible, comme les tests |

Une seule ligne « en cours » par (couple, rater, subject, kind) ; les anciennes sont gardées pour l'évolution.

## 7. Écrans et routes (web)

- `/couple/regard` : présentation (pourquoi, 15 min, réciprocité), bouton principal « Décrire [prénom] ».
- `/couple/regard/questionnaire` : une page par groupe de 6 phrases, enregistrement au fil de l'eau, puis le DISC,
  puis l'offre de l'option « Comment je pense que tu me vois ».
- `/couple/rapport` : refait selon le § 4.
- Tableau de bord du couple : une carte « Le regard de [prénom] » avec l'état (à faire, en attente de l'autre, prêt).
- Notification au conjoint quand l'un a fini (via `Notifier`, avec préférence et anti-doublon).
- Mobile : mêmes données par `/api/mobile/v1/couple/regard` (lot séparé, dépôt `kiini-mobile`).

## 8. Découpage proposé

| Lot | Contenu | Taille |
|---|---|---|
| **R1** | Banque de 30 phrases + 8 blocs DISC, entité, questionnaire, réciprocité, retrait, tests | moyen |
| **R2** | Rapport refait : forces, quatre cases, questions ; « À aborder » dans le Salon | moyen |
| **R3** | Option « Comment je pense que tu me vois » et sa case | petit |
| **R4** | Application mobile | moyen, autre dépôt |

Chaque lot passe la suite de tests, est noté dans `docs/SUIVI-IA.md` et dans `docs/modules/couple.md`.

## 9. Questions pour le fondateur

1. **Les 30 phrases** : je les choisis et les réécris, puis vous les relisez avant la mise en ligne ? (Elles restent
   modifiables dans Admin › Textes des tests.)
2. **L'option « Comment je pense que tu me vois »** : dans le premier lot ou plus tard (R3) ?
3. **Refaire au bout de 3 mois** : la bonne durée ?
4. **Les seuils** (accord < 15 points, écart marquant ≥ 20) : à ajuster après les premiers retours ; on les garde ?
