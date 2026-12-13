# Journal de passation (pour l'IA ou le développeur qui prend la suite)

À lire après `AGENTS.md`. Ce fichier est mis à jour **à chaque chantier** : ce qui a été fait, où, pourquoi, ce qui
reste ouvert et les pièges rencontrés. Le plus récent en haut. Le détail technique de chaque module est dans
`docs/modules/*.md`.

**Règles de travail avec le fondateur** (à jour au 04/12/2026) :
- Il écrit en français, n'est pas développeur : expliquer simplement, proposer avant d'écrire, attendre son accord
  (« Oui », « A, B OK »…) pour chaque chantier.
- On livre, teste (`php -d memory_limit=-1 bin/phpunit`), complète ce journal (le plus récent en haut), commit
  (`Co-Authored-By` en fin de message). **Déploiement seulement sur « Oui, déploie »** (`bin/ops/envoyer-hostinger.sh`),
  puis vérification : page d'accueil 200, `var/log/prod-AAAA-MM-JJ.log` sans nouvelle ligne. **`git push` seulement
  quand il l'écrit.**
- **Pas d'accès de l'IA à la base de production** (sauf lecture précise qu'il autorise explicitement, à chaque fois) ;
  les données de production ne changent que par des migrations jouées au déploiement, qui ne touchent qu'un texte
  encore intact. Lire les journaux par SSH est permis.
- Jamais de mot de passe, code ou coordonnée bancaire demandé, affiché ou saisi ; secrets dans `.env.prod.local`
  (jamais lu). Pas de compte créé ni de connexion sur kiinisawa.com ; comptes d'essai locaux seulement.
- Son nom n'apparaît jamais sur le site public ; il est permis dans les lettres du fondateur (signées « Arlais NTCHANA,
  Co-fondateur de KIINI SAWA », envoyées de contact@) et dans le livre. Ne jamais inventer son histoire personnelle.
- Écriture : formulations neutres (pas d'accord au masculin par défaut) ; « Partenaire de Redevabilité » toujours en
  entier ; la Bible « dit », le livre est « le livre KIINI » ; versets mot pour mot (Segond, `content/bible/lsg`) ; une
  correction doit être plus claire que l'original ; textes visibles par `t()` / `doc()`.
- Sauvegarder le manuscrit avant toute passe (il n'est pas sous git).

**Où en est le projet (passation du 04/12/2026, complétée par l'audit du 11/12/2026)** : tout ce qui suit est en production sur kiinisawa.com, sauf mention
contraire. Application mobile : `../mobile-v1` (dépôt `kiini-mobile`), alignée sur l'API ; publication sur les magasins
à faire. Ce qui reste ouvert : `AGENTS.md` § 8.

## 13/12/2026 — Équilibre de Vie, version 2 — déployé (deploy66, 13/12)

Accord du fondateur : « Oui, intègre-le » (spécification en 6 messages). Travail fait dans une copie à part
(`../web-equilibre-v2`, branche `feature/equilibre-v2`) : `main` n'est pas touchée ; rien n'est poussé ni déployé.

- **Questionnaire** : écran d'entrée, 7 écrans (satisfaction de 0 à 10 et un fait non noté par cercle), un écran de
  place voulue, puis la partie 3 sur le cercle prioritaire (second écran après l'envoi). Textes de la spécification mot
  pour mot dans `EquilibreV2::CONTENT`, modifiables dans Admin › Textes des tests (`self.equilibre_v2`).
- **Calcul** (`EquilibreV2::analyse`) : taille (moyenne), forme (écart max − min), quatre profils de roue ; un seul
  cercle prioritaire (plus grand écart positif, puis satisfaction la plus basse, puis choix de la personne) ; creux choisi ;
  alerte seulement si Moi ≤ 3 ou trois cercles ≤ 3 ; observation quand la note et le fait ne concordent pas. Phrase
  enregistrée corrigée : elle coupait à 7, elle coupe à 7,5 comme les niveaux (aussi pour l'appli mobile).
- **Rapport** (`report/equilibre_v2.html.twig`, écran et PDF PRO) : profil, roue avec la place voulue en pointillé,
  bloc « Votre cercle prioritaire » (ligne satisfaction / place voulue / écart, durée et choix, réponse libre, action avec
  jour et moment, bouton « Ajouter à mes rituels », deux suites), « Cercle par cercle ». Les 3 priorités, les 2 appuis,
  l'exemple « votre vie sociale » et « Domaine par domaine » disparaissent du nouveau rapport.
- **Compatibilité** : résultat versionné (`"version": 2`) ; les anciens résultats gardent leur rapport ; l'API mobile
  ne change pas (7 questions notées de 1 à 10, réponse du rapport identique).
- **Migration** `Version20261213120000` (écrite, **non jouée**, même en local) : retire les 7 anciennes questions du
  site de `personality_question` ; `down()` les remet. Pas de changement de structure.
- **Textes ajoutés hors spécification, à valider** : message « entretenir », creux choisi (2 phrases), égalité,
  « Commencer », « Une autre action », « Quel jour ? », « À quel moment ? », jours et moments, « Passer ces questions et
  voir mes résultats », « Répondre aux dernières questions sur ce cercle », « Choisir mon cercle prioritaire »,
  « Comment lire ce rapport » (nouvelle version), « Le pointillé montre… », « Votre cercle prioritaire est celui où… ».
- Tests : `tests/Personnalite/EquilibreV2Test.php` (nouveau), `ScaleAnswersTest` adapté.
- **Relecture validée par le fondateur** : « cercle » au lieu de « domaine » ; « Ce n'est pas un examen » ; question de
  l'action « Qu'allez-vous faire concrètement dans les 7 prochains jours, et quand ? » + « Une seule chose suffit. » ;
  rapport avec les définitions du questionnaire ; faits Société (« une cause ou une association ») et Ministère
  (« une personne, dans votre Église ou autour de vous ») ; « 1 à 4 nuits » ; alerte « sans aide » ; trois textes des
  cercles au neutre ; fautes « car ils reflètent », « n'a plus de sens », « Vous restez responsable » (tous les rapports).
  « Creux choisi » remplacé (incompris) : « c'est un choix, pas un oubli » et « Nous vous proposons donc de travailler
  plutôt le cercle … » (deploy67). Décision : on garde « cercle », pas « domaine ».
  **Refusé** : tournures neutres des questions (« satisfait » gardé : plus naturel), étiquette « À soigner ».
- Déploiement : fusion directe de la branche dans `main`, migration jouée sur le serveur (2 requêtes), accueil 200,
  aucune erreur au journal après l'envoi.
- **Reste à faire** : valider les textes ajoutés hors spécification (ci-dessus) ; définition de Ministère dans le
  rapport (texte d'aide court) ; mettre l'appli mobile à la version 2 (elle garde l'ancien questionnaire) ; les 8 anciennes fiches de profil
  `personality_profile` (EQUILIBRE) ne servent plus à rien.

## 12/12/2026 — Académie : plus de texte perdu quand une page reste ouverte longtemps — déployé (deploy65, 13/12)

Constat (journal du serveur, 12/12 vers 16 h 48) : un membre écrivait dans « Votre But de Dieu » ; 12 envois refusés en
3 minutes (« Jeton de sécurité invalide ») : brouillons automatiques, « Terminer », une note. Cause : l'hébergeur efface
une session après 24 minutes sans activité (`session.gc_maxlifetime` = 1440) ; « Se souvenir de moi » reconnecte dans une
nouvelle session, et la page déjà ouverte garde l'ancien jeton.
- `config/packages/framework.yaml` (prod) : `gc_maxlifetime: 86400` (1 jour sans activité).
- `AcademyController` : jeton périmé → brouillon : réponse 409 avec un nouveau jeton, que la page pose sur ses formulaires
  (`#pratique`, `#notes`) avant de renvoyer (`_practice.html.twig`) ; « Terminer » : rien n'est validé, le texte envoyé est
  gardé en brouillon et le membre revient sur la leçon ; note : pas enregistrée, remise dans le champ (flash
  `academie_note`). Sans risque : l'origine est déjà contrôlée (`SameOriginRequestSubscriber`) et une autre origine ne
  peut pas lire la réponse. Les autres actions de l'Académie gardent le refus.
- Tests : `PlanRubricsTest::testDraftIsKeptThenResumedThenClearedWhenTheSessionEnds`, `AcademyMemberTest::testSecurity`.
- Le même cas s'est reproduit le 13/12 entre 4 h 04 et 4 h 15 (13 refus, même leçon), avant le déploiement. Après :
  `gc_maxlifetime: 86400` vérifié sur le serveur.
- À voir ensuite : les autres pages où l'on écrit longtemps (Journal, Plan de Vie) profitent de la session d'un jour,
  mais n'ont pas ce filet.

## 12/12/2026 — Deux corrections de texte (validées par le fondateur) — déployé (deploy64)

- Accueil public : « Votre vie tient en une phrase » → « Votre but tient en une phrase » (`vitrine.s2.01`).
- « Mon Plan de Vie », 1re séance, « Écrire dans mon plan » : « Écrivez le But de Dieu pour ma vie » → « pour votre vie »
  (`content/academie/parcours-plan-de-vie.yaml`).
- **Après déploiement** : le parcours publié est en base, le YAML ne le met pas à jour. Lancer
  `app:academie:remplacer-phrase mon-plan-de-vie "Écrivez le But de Dieu pour ma vie" "Écrivez le But de Dieu pour votre vie" --enregistrer`.
  **Fait le 12/12/2026** : 1 changement enregistré. Constat : la consigne publiée en base garde une ancienne formule
  (« Je suis créé pour… afin d'apporter… chez… ») alors que le YAML dit « À ce jour, je discerne que Dieu m'a fait pour…
  afin que… » ; non modifié, à décider par le fondateur.

## 11/12/2026 — Audit de l'état réel (code, configuration, paiement en ligne) et mise à jour des documents

Audit demandé par le fondateur, **sans toucher au code** (aucun commit, aucun push). Constats, à `441b906` (`main`, propre,
aligné sur `origin/main`) :
- **Tests** : `php -d memory_limit=-1 bin/phpunit` -> **942 tests, 50 042 assertions, tout vert** (3 min 54). `lint:container`
  et `lint:twig` (324 modèles) sans erreur ; `composer audit` : aucune faille connue ; migrations à jour (dernière :
  `Version20261211080207`, 94 fichiers).
- **Taille** : 114 contrôleurs, 133 entités, 324 modèles Twig, 186 fichiers de tests.
- **Configuration** : `.env` et `.env.prod` sont suivis par git mais ne contiennent que des valeurs de développement
  (`APP_ENV=dev`, `MAILER_DSN=null:`, base PostgreSQL locale, `APP_SECRET` vide) ; les secrets de production vivent dans
  `.env.prod.local` (ignoré par git, non lu). Attention : la base locale par défaut est PostgreSQL, la production MySQL /
  MariaDB. `app:launch:check` lancé en local signale 3 points (mode production, `DEFAULT_URI`, `MAILER_DSN`) : normal hors
  production, à relancer sur le serveur.
- **Paiement en ligne SasPay** : code complet et relu (voir `docs/modules/abonnement.md`, « Audit du 11/12/2026 ») ; aucun
  défaut bloquant. **Correction des documents** : `AGENTS.md` et le module Abonnement disaient « fermé » ; le journal
  (deploy60, 10/12) indique au contraire une clé **réelle** posée et un paiement **ouvert à tous**, sans essai de bout en
  bout. La question « refermer le temps d'un essai ? » n'a pas de réponse consignée. L'état du serveur n'a pas été consulté
  par cet audit ; **vérifié ensuite le 11/12/2026** (`app:saspay:verifier --connexion`) : mode réel, clé acceptée, ouvert
  à tous. Reste un premier paiement réel faible.
- **Documents mis à jour** : `AGENTS.md` (§1 et §8), `docs/modules/abonnement.md`, `docs/mise-en-ligne.md` (§8, application
  mobile et paiement), ce journal. Restent à relire : `docs/subscription.md` (décrit encore Stripe, avertissement en tête
  déjà présent) et `docs/modules/couple.md` pour la refonte de « Nos jeux à deux ».
- **Ouvert** : décision du fondateur sur le tutoiement des jeux de couple ; structure juridique ; publication mobile ;
  mise en page du livre imprimé.

## 11/12/2026 — Nos jeux à deux : relecture du travail d'Antigravity (98e91d1, fce7228) — déployé (deploy63)

Refonte gardée (3 catégories, comparaison / un rôle par partie). Deux corrections :
- **Parties passées** : Antigravity avait changé les questions en gardant les mêmes numéros de carte (q1…q6), or les
  réponses d'une partie sont rangées par numéro : une ancienne soirée aurait montré ses réponses sous d'autres
  questions (Cœur à cœur 6/6 cartes, Du rire au cœur 5/6, Petites habitudes 5/6, Notre histoire 4/6, Foi & rêves 1/6).
  Les paquets modifiés ont un nouveau code (notre-histoire-debuts, habitudes-et-gouts, rire-et-confidences,
  foi-et-reves-2, coeur-a-coeur-ecoute) ; les anciens restent en bas de `content/couple/jeux.yaml` avec
  `retired: true` : plus proposés (liste, `CoupleGameService::start`), absents d'Admin › Textes du site, mais ils
  affichent les parties déjà jouées avec leurs questions d'origine (règles d'avant : chacun répond et devine).
  **Règle : ne jamais changer la question d'une carte existante ; créer un nouveau paquet.**
- **« moi / ma part »** : les questions « self » de « Ce que tu penses de moi » et « Cœur à cœur & écoute » nomment
  le conjoint par {prenom} (retour en arrière de fce7228 sur 98e91d1). `play.html.twig` remplit {prenom} partout où
  la question s'affiche (`selfName` : celui qui devine en mode un rôle) ; avant, le texte brut s'affichait au moment
  de retourner les cartes.
- Tutoiement des écrans du jeu (choix d'Antigravity, alors que l'application vouvoie) : gardé en attendant la
  décision du fondateur.
Tests : `CoupleGameTest::testPastGamesKeepTheirOriginalQuestions`, `testPerspectiveCardsNameTheSpouse`. Suite verte.
Écrans vérifiés dans le navigateur (copies rendues par l'environnement de test) : réponse, retournement, liste sur
téléphone sans débordement.

## 11/12/2026 — Couple (« Nos jeux à deux ») : refonte en 3 catégories, 2 mécaniques claires et révélation progressive — déployé (deploy63)

- Refonte demandée par le fondateur pour supprimer toute confusion de rôle et de pronoms (*moi / toi / sa*) lors de la lecture à voix haute en couple :
  1. **Souvenirs & espérances communes** (`category: memories`, mode `compare`) : chacun répond en secret aux 6 cartes (sans étape devinette), puis comparaison côte à côte carte par carte (révélation en 1 clic, verdicts *Même souvenir !* / *Complémentaires !* / *Belle surprise*). Deux paquets : `notre-histoire` (passé) et `nos-esperances` (nouveau paquet orienté avenir).
  2. **Connaissance de l'autre** (`category: knowledge`, mode `spotlight`) : 1 rôle par partie (*« Les réponses de {Prénom} »*, ~5 min) — le sujet répond aux 6 cartes, l'autre devine, puis révélation progressive en 2 clics (bandeau de rôle *« {Devin} lit la question à {Sujet} »*, clic 1 = devinette, clic 2 = vraie réponse, réaction du sujet) + bouton *« Inverser les rôles »* en fin de partie. Trois paquets : `petites-habitudes`, `du-rire-au-coeur`, `foi-et-reves`.
  3. **Ce que tu penses de moi** (`category: perspective`, mode `spotlight`) : 1 sens par partie avec les formulations directes naturelles (*« chez moi »*, *« de ma part »*) qui se lisent naturellement à voix haute quand le devin pose la question au sujet. Deux paquets : `ce-que-tu-penses-de-moi` (nouveau) et `coeur-a-coeur`.
- `src/Couple/Entity/CoupleGame.php` + `migrations/Version20261211080207.php` : colonne nullable `subject_side` (`'a' | 'b' | null`) pour conserver la rétrocompatibilité complète des parties déjà en cours ou terminées en production.
- `src/Couple/Service/CoupleGameCatalog.php`, `CoupleGameService.php`, `CoupleGameController.php` : gestion des 3 catégories, des modes `compare` / `spotlight` / `legacy` et de l'inversion des rôles.
- `templates/couple/games/index.html.twig` & `play.html.twig` : regroupement par catégorie avec règle explicite, tutoiement chaleureux, révélation progressive 1 bloc par carte, libellés éditables via `t()`.
- Tests : `CoupleGameTest` + gardes `DesignRules`, `InlineScriptTurbo`, `Lexicon` (`13 tests, 358 assertions` OK).

## 10/12/2026 — Couple (« Nos jeux à deux ») : restitution par bloc guidée, tutoiement et questions sans ambiguïté — déployé (deploy63)

- `content/couple/jeux.yaml` : remplacement des formulations ambiguës *« chez moi / de ma part / tu me racontes / que je prie »* par `{prenom}` sur les 6 questions réciproques (`du-rire-au-coeur.q5`, `notre-histoire.q1`, `coeur-a-coeur.q1/q3/q4`, `foi-et-reves.q6`), pour éviter toute inversion entre Étape 1 et Étape 2.
- `templates/couple/games/play.html.twig` :
  - **Tutoiement chaleureux** sur toutes les étapes du jeu (les couples ne se vouvoient pas).
  - **Restitution par bloc guidée** à l'Étape 3 :
    - **Bloc 1 (mis en avant)** : *« 1 · Ta réponse — à toi de réagir »* + guide de rôle (*« Lis ta réponse, puis découvre sa devinette »*) + la question exacte qui t'était posée + **Ta vraie réponse** en premier + **Ce que {nom} pensait que tu répondrais** + verdict.
    - **Bloc 2 (lecture)** : *« 2 · La réponse de {nom} »* + guide de rôle (*« {nom} lit sa réponse · à son tour de réagir »*) + la question posée à `{nom}` + **La vraie réponse de {nom}** en premier + **Ce que tu pensais que {nom} répondrait** + statut de sa réaction.
  - Même ordre clair (*Vraie réponse → Devinette*) dans la relecture du bilan final (`#cartes`), tous les libellés via `t()`.
- Tests : `CoupleGameTest` + gardes `DesignRules`, `InlineScriptTurbo`, `Lexicon` (`12 tests, 359 assertions` OK).

## 10/12/2026 — Rapport croisé : relecture du travail d'Antigravity (f5c13cc, dfed046) — déployé (deploy62)

Idée gardée (pourcentage + phrase avec les prénoms, repère sous chaque barre). Trois corrections :
- Repères : Antigravity utilisait 65 / 38 et des textes en dur, alors que « Le regard » dit « plutôt marqué » dès 60
  et « plutôt discret » à 40. Un seul seuil désormais, `PartnerViewService::level()` (utilisé par
  `PartnerViewController` et `CoupleDynamicsAnalyzer`, champs `aLevel` / `bLevel` = high / mid / low), et les mêmes
  textes modifiables `couple.regard.niveau.*` (macro `level` de `couple/report.html.twig`).
- Facettes : « X y accorde nettement plus de place que Y » laissait entendre un choix (Anxiété, Colère…). Remplacé
  par « X se reconnaît nettement plus que Y dans « facette » », dans la nuance cachée et dans la synthèse.
- Phrase peu claire « vous ne le vivez pas au même endroit » retirée ; « sur sensibilité émotionnelle » (article
  manquant) corrigé en citant le nom de la dimension entre guillemets.
Tests : `CoupleDynamicsAnalyzerTest` (formulation, seuils 59 / 40), `CoupleTest::testCrossReportRespectsConsent`
(repère affiché). Suite complète verte. Page non regardée dans le navigateur (il faut deux profils complets).

## 10/12/2026 — Couple (Rapport croisé) : pourcentages accompagnés d'explications humaines — déployé (deploy62)

- `CoupleDynamicsAnalyzer.php` & `templates/couple/report.html.twig` :
  - Dans **« Votre dynamique en un coup d'œil »**, conservation des pourcentages (`74 % / 34 %`) immédiatement suivis
    d'explications concrètes nommées par les prénoms (complémentarités, terrains d'entente, nuances cachées dans les
    facettes, vigilances d'amplification) avec liens directs vers chaque dimension (`#dim-N`, `#dim-E`, …).
  - Sur les **5 barres de dimensions**, affichage combiné pourcentage + repère humain (*74 % · Plutôt marqué* / *Entre les deux* / *Plutôt discret*).
- Tests : `CoupleDynamicsAnalyzerTest` (y compris garde-fou *Awa / Paul*), `CoupleTest`, `PartnerViewTest`
  (`24 tests, 1 757 assertions` OK).

## 10/12/2026 — CGV v3 et confidentialité v9 : paiement en ligne SasPay — déployé (deploy61)

Demande du fondateur (« Ajoute alors ») après l'ouverture du paiement SasPay en mode réel. Avant : vérifié que les
textes en ligne étaient les textes d'origine (aucune version modifiée dans Admin › Textes du site, rien d'écrasé).
- `content/textes/legal/cgv_v3.md` : article 3, deux façons de payer (en ligne avec SasPay, frais à la charge de
  KIINI SAWA ; paiement déclaré, texte inchangé). Le reste est identique à la v2.
- `content/textes/legal/confidentialite_v9.md` : destinataires, SasPay (données transmises : nom affiché, e-mail,
  montant ; téléphone et compte Mobile Money saisis chez SasPay, jamais reçus). Phrase « Si un prestataire… sera
  indiqué ici » retirée. Le reste est identique à la v8.
- Nouveaux codes (`LegalController::DOCS`), dates « 10 décembre 2026 » (`legal.mise_a_jour_cgv_v3`,
  `legal.mise_a_jour_confidentialite_v9`). Test : `LegalPagesTest`.
- Non trouvé : raison sociale et pays de SasPay (rien de public) ; non inventés. À ajouter si le fondateur les obtient.

## 10/12/2026 — SasPay : l'adresse du webhook répond « ok » à l'essai de SasPay — déployé (deploy60)

À la création du webhook, SasPay a refusé l'adresse (« Cet endpoint webhook ne répond pas correctement ») : elle
répondait 405 en GET/HEAD et 401 à un avis non signé ou signé d'un secret encore inconnu du site. Désormais
`/paiement/saspay/avis` répond toujours 200 ; seul un avis bien signé déclenche la vérification des paiements ouverts
(un avis ne valide jamais rien par lui-même). Un avis ignoré est noté (`notice`) dans le journal.
Constat au même moment : la clé posée par le fondateur est une **clé réelle** et un texte a été saisi comme secret de
signature : le paiement en ligne est **ouvert à tous**, sans essai de bout en bout. Question posée au fondateur :
refermer le temps de créer le webhook et d'essayer.

## 10/12/2026 — SasPay : poser la clé d'API seule d'abord — déployé (deploy59)

Le fondateur a sa clé d'API mais pas encore le secret de signature (créé avec le webhook). `bin/ops/configurer-saspay.sh`
accepte maintenant une réponse vide à chaque question (la valeur déjà enregistrée est gardée) : on pose la clé, elle est
vérifiée (`app:saspay:verifier --connexion` teste la clé même sans secret), puis on relance le script pour le secret.
**Le paiement en ligne reste fermé tant que le secret n'est pas posé** (`SasPayClient::isConfigured()` inchangé).
Test : `SasPayPaymentTest::testKeyCanBeCheckedBeforeTheWebhookSecretExists`.

## 10/12/2026 — Paiement en ligne par Mobile Money avec SasPay — déployé (deploy58, migration Version20261210194610 appliquée ; fermé : aucune clé posée)

Demande du fondateur : « intégrer l'option de paiement SasPay ». Construit et testé contre un faux SasPay ; **fermé**
tant que les clés ne sont pas posées sur le serveur. Détail complet : `docs/modules/abonnement.md` (section SasPay).
- Parcours : « Payer en ligne » sur `/abonnement` (francs CFA ; le paiement déclaré à la main passe dans le volet
  « Payer autrement ») -> page de paiement SasPay -> retour `/abonnement/retour/{id}` + avis signé
  `POST /paiement/saspay/avis` -> on interroge SasPay -> `SubscriptionManager::confirmOnline()` (reçu, PRO, Duo).
- Transaction : méthode `SASPAY`, statuts `ONLINE` (en cours, invisible) et `ABANDONED` ; colonne
  `provider_reference` (migration Version20261210194610). Exclus de l'historique client, des paiements traités et des exports.
- Sécurité : avis vérifiés (HMAC-SHA256, 5 min) puis revérifiés auprès de SasPay ; montant et devise contrôlés ; verrou
  de ligne contre la double prolongation ; clé d'essai en production = bouton visible des seuls administrateurs ;
  `form-action https://*.saspay.me` dans la CSP ; route publique ajoutée à `SecurityGuardsTest`.
- Ops : `bin/ops/configurer-saspay.sh` (saisie masquée, `--retirer`), `app:saspay:verifier` (+ `--connexion`) dans
  `cron-rappels.sh`, lignes commentées dans `env.prod.local.exemple`. Aucune nouvelle dépendance (symfony/http-client déjà là).
- Tests : `tests/Abonnement/SasPayPaymentTest.php` (5 tests), faux service `tests/Support/SasPayApiMock.php`.
- Pièges : SasPay répond dans `data` ; ses avis ne disent pas quelle session ils concernent (on revérifie les sessions
  ouvertes) ; pas de clé d'idempotence sur `/checkout-sessions/` ; documentation muette sur le Ghana, l'euro et les
  réseaux du Cameroun : à vérifier avec le compte d'essai.
- Reste (fondateur) : compte marchand SasPay et sa vérification d'identité (l'exemple de SasPay demande RCCM et numéro
  fiscal), clé + webhook, mention dans les CGV et la confidentialité. Reste (code) : application mobile, places d'organisation.

## 10/12/2026 — L'Autel : la réponse du conjoint se lit après avoir vécu l'étape — déployé (deploy57)

Relecture de l'entrée suivante (fb35e3e, partages par étape) : gardée, un choix changé après accord du fondateur.
- La réponse écrite par le conjoint à l'**étape en cours** reste cachée tant qu'on n'a pas validé l'étape soi-même ; une
  ligne l'annonce : « {prénom} a écrit un partage : vous le lirez après avoir vécu cette étape » (`#partage-en-attente`,
  texte `couple.autel.partage_attend`). Même logique que « Le regard » et les jeux à deux : répondre sans être influencé.
- Fait dans `CoupleSanctuaryService::serializeMeditation` (`partnerNote`, nouvel indicateur `partnerNoteWaiting`, et
  l'historique « Nos partages » sans le texte du conjoint pour l'étape en cours) : vaut aussi pour l'API mobile.
- Test : `CoupleSanctuaryWebTest::testMeditationStepNotesAreSharedAndReadable` adapté.
- Reste : l'application mobile ne permet pas encore d'écrire ces partages.

## 10/12/2026 — Couple (L'Autel) : répondre et partager sur chaque étape de méditation — déployé (deploy57, migration Version20261210165900 appliquée)

- `CoupleMeditation` + migration `Version20261210165900` (colonne JSON `step_notes`) : chacun des deux conjoints peut
  écrire une réponse ou un partage facultatif (jusqu'à 1 000 caractères) en validant l'étape de méditation (et le
  modifier tant que le conjoint n'a pas encore validé).
- `CoupleSanctuaryService::completeMeditationStep()` / `serializeMeditation()` et `CoupleSanctuaryController::completeStep()` :
  enregistrement et lecture des partages (`myNote`, `partnerNote`, `lastMyNote`, `lastPartnerNote`, `notesHistory`).
- `templates/couple/sanctuary/altar.html.twig` : champ facultatif *« Ma réponse à la question ou ce qui m'a touché »*
  au-dessus du bouton de validation, affichage immédiat du partage du conjoint, relecture des deux partages dans
  *« Relire l'étape vécue aujourd'hui »*, et fil pliable *« Nos partages de ce parcours »* (tous les libellés via `t()`).
- Tests : `CoupleSanctuaryWebTest::testMeditationStepNotesAreSharedAndReadable` + suite Couple, Mobile Couple et gardes
  (`73 tests, 2 312 assertions` OK).

## 10/12/2026 — Sanctuaire remis au propre : trois défauts corrigés — déployé (deploy56)

Relecture du travail d'Antigravity (entrée suivante, b3fbf58) : gardé, trois défauts corrigés.
- **Accueil, couple avec photo, sur ordinateur** (`templates/couple/dashboard.html.twig`) : la grande photo était cachée
  et la règle censée élargir le texte visait une classe inexistante (`ch-hero__grid--photo`) : texte serré à gauche,
  moitié droite vide. La grande photo est rétablie ; seuls prénoms, date et flamme restent masqués (déjà à gauche).
- **Menu : « Vos regards sont prêts »** (`CoupleNavigation`) restait affiché pour toujours, contre la règle du menu
  (rien quand rien n'attend). Signalé 7 jours après que le second regard est rempli. Il n'existe pas de marque « vu » :
  si un jour il en faut une, ce sera une colonne et une migration.
- **Menu : Salon** : à partir du 20, « Revue du mois à faire » passe avant une partie de jeu en cours (une partie peut
  rester ouverte des semaines, la revue a une échéance) ; même logique que l'ouverture du Salon sur la revue.
- Tests : `tests/Couple/CoupleNavigationTest.php` (nouveau, 2 tests) ; la photo vérifiée à la main en local.

## 10/12/2026 — Couple : remise au propre du Sanctuaire (Accueil, Navigation, Atelier en 3 onglets, Autel & Jardin) — déployé (deploy56, avec les corrections ci-dessus)

- **Navigation (`CoupleNavigation.php`)** : ajout des indices vivants dans le menu du couple pour les **propositions en attente**, les parties de **Nos jeux à deux** (en cours / prêtes à révéler), les sujets **À aborder** ouverts et **Le regard du conjoint** (en attente ou prêts).
- **Accueil (`dashboard.html.twig`)** : suppression du doublon photo/prénoms/flamme sur ordinateur (déjà dans la colonne gauche), mise à jour de la carte *Le Salon* (jeux à deux + sujets à aborder), création de la section dédiée **Mieux nous connaître** (*Le regard* + *Rapport croisé*) au-dessus du livre de bord, et repli des **Réglages & confidentialité** (dont la fermeture de l'espace couple) dans un `<details>` discret avec avertissement clair.
- **L'Atelier (`workshop.html.twig`)** : réorganisé en **3 onglets accessibles** (*Nos fondations* · *Nos projets* · *Rêves & souvenirs*) avec ouverture automatique selon l'ancre URL (`#vision`, `#value`, `#project`, `#reves`, `#a-vivre`, `#vecu`, `#reve-*`).
- **L'Autel & Le Jardin (`CoupleSanctuaryService.php`, `altar.html.twig`, `challenges.html.twig`, `report.html.twig`)** : relecture possible de l'étape / du défi vécu aujourd'hui quand la suite est verrouillée jusqu'à demain (`lastStep` / `lastPrompt`), suppression du doublon de versets à L'Autel quand une méditation active affiche son propre verset, et passage des titres/intros/boutons par `t()`.
- Tests : `tests/Couple` + `MobileCoupleSanctuaryTest` + gardes Design/Lexicon/Turbo (`70 tests, 2 298 assertions` OK).

## 10/12/2026 — « Nos différences » : français corrigé (accords) — déployé (deploy55)

Relecture de l'entrée « Nos différences » d'Antigravity (plus bas, ef37161) : le fond est gardé tel quel, deux fautes
corrigées dans `src/Couple/Service/CoupleDynamicsAnalyzer.php` :
- **Accord avec les prénoms** : « {a} et {b} vivez… » (20 phrases) devient « {a} et {b}, vous vivez… ».
- **Masculin imposé** : le site ne connaît pas le sexe des membres ; 9 phrases accordaient au masculin (« Linda peut se
  sentir seul », « peut sembler excessif alors qu'il… »). Réécrites en tournures neutres ; « excessif » (jugeant) retiré.
- Garde-fou : `CoupleDynamicsAnalyzerTest::testEveryTextIsCorrectForAWifeAndAHusband` produit tous les textes (toutes
  configurations, paires DISC, axes) avec « Awa » et « Paul » et refuse ces deux fautes. Pour un nouveau texte nommant un
  conjoint : jamais d'adjectif ou de participe accordé sur le prénom.
- Reste : ces ~120 phrases sont écrites en dur dans le code (comme les anciens conseils `DOMAIN_TIPS`), donc non
  modifiables dans Admin › Textes du site.

## 10/12/2026 — Salon en onglets : la revue et « À aborder » retrouvent leur place — déployé (deploy54)

Les onglets d'Antigravity (entrée suivante) sont gardés, après avis du fondateur. Deux reculs corrigés dans
`templates/couple/salon.html.twig` :
- **Revue du mois** : à partir du 20, si la revue n'est pas faite (`reviewFirst`), le Salon s'ouvre sur l'onglet
  « Revue du mois » (avant, elle passait en tête de page ; avec les onglets, il ne restait qu'un point doré).
- **À aborder** : quand un sujet attend (`couple_topics(couple).open`), il passe en tête de « Ce soir ensemble », avant la
  question du soir ; sans sujet, il reste en bas.
- L'onglet ouvert d'office n'a pas `x-cloak` (visible sans attendre Alpine). Tests : `CoupleTopicTest` (+2) ; le test de
  la revue dépend du jour (avant ou après le 20), le cas « après le 20 » a été vérifié à la main en local.
- **Mise en ligne sans « Nos différences »** (ef37161, pas encore relu) : envoyée depuis une copie du dépôt arrêtée sur
  7dc5e8a (`git archive 7dc5e8a` + `hostinger.local`, puis `envoyer-hostinger.sh` de cette copie), après un essai à blanc de
  rsync (seuls le Salon et ce journal changeaient). « Nos différences » est parti ensuite avec deploy55.

## 10/12/2026 — Couple : « Nos différences » approfondi (psychologie conjugale, facettes cachées, dynamiques croisées) — déployé (deploy55, avec les corrections ci-dessus)

- Nouveau service `src/Couple/Service/CoupleDynamicsAnalyzer.php` branché dans `CoupleService::crossReport()` (100 % rétrocompatible avec l'API mobile) :
  - **5 configurations cliniques par dimension Big Five** (`complementarity`, `nuance`, `both_high`, `both_low`, `balanced`), nommées par les prénoms des conjoints, avec **Force du duo**, **Malentendu possible**, **Geste concret** et question prête pour **« Mettre au prochain Salon »** (`source=rapport`).
  - **Variance cachée sur les 29 facettes** : révèle les écarts précis dans les facettes (`>= 22 pts`) même lorsque les moyennes globales d'une dimension semblent proches.
  - **Synthèse « Votre dynamique en un coup d'œil » + dynamiques croisées** (cycle poursuite/retrait EFT, équilibre cadre/spontanéité, franchise/harmonie, doubles pôles élevés ou discrets).
  - **4 axes de fonctionnement** affichés avec leurs vrais libellés français (préférences partagées et complémentaires) + guide **« Quand une tension monte entre vous deux »** adapté à la combinaison exacte des deux styles DISC.
- Rendu enrichi dans `templates/couple/report.html.twig` (libellés via `t()`, impression PDF préservée, sans migration SQL).
- Tests : `tests/Couple/CoupleDynamicsAnalyzerTest.php` + toute la suite Couple, Mobile Couple et gardes (`69 tests, 1049 assertions` OK).

## 10/12/2026 — Couple : Le Salon réorganisé en 3 onglets — déployé (deploy54, avec les corrections ci-dessus)

- `templates/couple/salon.html.twig` : remplacement de l'empilement de 7 blocs par 3 onglets accessibles (`role="tablist"` /
  `role="tabpanel"`, libellés via `t('couple.salon.onglet_*')`) adaptés mobile et ordinateur :
  1. **Ce soir ensemble** (par défaut) : Question du soir, Nos jeux à deux (pastille si partie en cours), À aborder.
  2. **Notre rythme** : Nos rituels de couple, Nos thèmes de croissance, Nous lisons.
  3. **Revue du mois** (pastille à partir du 20 du mois si pas encore enregistrée).
- Conservation des ancres URL (`#ritual`, `#theme`, `#nous-lisons`, `#revue`, `#a-aborder`, `#jeux`) : après soumission d'un
  formulaire ou clic depuis un lien externe, le bon onglet s'ouvre automatiquement.
- Tests : `tests/Couple` + gardes `DesignRules`, `DesignSystem`, `InlineScriptTurbo`, `Lexicon` (`61 tests, 919 assertions` OK).

## 10/12/2026 — Audit d'Antigravity : tri, tâches en retard au retour, garde-fou |raw — déployé

Audit d'Antigravity relu (10/12, 11 h 55) ; le fondateur m'a laissé juger. Constats vérifiés :
- « Pas de protection CSRF/Origin sur les /api/* en session » : **faux**. `Shared/Security/SameOriginRequestSubscriber`
  couvre toutes les requêtes POST/PUT/PATCH/DELETE ; vérifié en ligne (POST d'une autre origine sur
  `/api/journal/entries/create` → 403). Rien à faire.
- « 2 connexions MySQL par requête » (`PdoSessionHandler` avec `DATABASE_URL`) : vrai, mais la cause des pannes de
  ce matin (rafales d'aperçus ISBN) est corrigée depuis b3e9a3a ; plus aucune erreur 2002 après 10 h 09. Partager la
  connexion Doctrine touche au verrouillage des sessions de tout le site : **à faire seulement si les pannes reviennent**.
- CSP `unsafe-inline` / `unsafe-eval` : vrai, dette connue (Alpine, scripts en ligne) ; gros chantier, plus tard.
- Raccourci permanent vers `/rapide` depuis l'accueil : écarté (l'accueil est déjà « Aujourd'hui » ; deux pages
  « aujourd'hui » côte à côte troubleraient). Parcours de l'Académie en organisation : décision produit, non lancé.

Fait :
- **Garde-fou `|raw`** : `tests/Shared/Security/RawOutputGuardTest.php` liste les 10 gabarits (19 usages) relus et
  justifiés ; tout nouvel usage fait échouer le test tant qu'il n'est pas vérifié.
- **« Repartir en paix » + tâches en retard** : si l'Agenda garde des tâches non faites datées d'avant aujourd'hui, le
  mot de bienvenue propose « Les remettre à aujourd'hui » (`#taches-en-retard`). Rien n'est supprimé ; même heure pour
  les tâches horaires. `Planner/Service/OverdueTasks`, `OverdueTasksController` (`POST /planner/retard/aujourdhui`, jeton
  `agenda_retard`), redirection vers l'Agenda. Textes `accueil.retour.taches*`. Tests `WelcomeBackTest` (+2).
- **Piège** : `tests/Dashboard/NextStepTest` et `DashboardTest` lancés seuls peuvent échouer selon l'état de la base de
  test (un parcours de l'Académie publié par un autre test change le « premier pas ») ; ils passent dans la suite complète.

## 10/12/2026 — Application mobile : propositions entre conjoints — déployé (API ; appli dans la prochaine version d'essai)

Suite du chantier ci-dessous : l'application mobile suit les mêmes règles.
- API (`MobileCoupleController`) : `POST /couple/defis/commencer` et `/couple/meditations/commencer` **proposent**
  (`202 { proposal, started: false }`) ; `201` avec le défi ou le parcours seulement si les deux l'avaient proposé.
  Nouvelles routes `GET /couple/propositions`, `POST /couple/propositions/{id}/accepter|decliner|retirer`. Les catalogues
  renvoient `proposals` et `partnerName`, l'accueil `proposals`. `CoupleProposals::serialize`. Doc : `docs/api-mobile.md` §13.
- Application (`../mobile-v1`, commit 903e2f2) : boutons « Proposer à {prénom} » (L'Autel, Défis), composant
  `src/components/couple/ProposalActions.tsx`, encadré « Propositions en attente » sur l'accueil couple (livres compris),
  notification `/couple#propositions` → accueil couple. Tests `__tests__/coupleProposals.test.ts`.
- **Piège** : `npx expo lint` installe ESLint tout seul la première fois (dépendances + `eslint.config.js`) ; annulé,
  car toute nouvelle dépendance demande l'accord du fondateur. Les erreurs de lint signalées (setState dans un effet)
  existaient déjà dans tous les écrans du couple.
- Une version de l'application déjà installée qui reçoit 202 n'affiche pas le défi (il attend l'accord) : sans
  conséquence, l'application n'est pas encore publiée dans les magasins.
- Tests : `tests/Mobile/MobileCoupleSanctuaryTest.php` (proposer, accepter, décliner, accord mutuel). Écrans mobiles
  non vérifiés sur un téléphone (types et tests seulement).

## 10/12/2026 — Couple : proposer puis accepter (parcours, défi, livre à lire ensemble) — déployé

Remarque du fondateur : un conjoint pouvait lancer seul un parcours de L'Autel, un défi ou un livre « à lire
ensemble » ; lancer un parcours ou un défi **abandonnait** même celui en cours. Désormais l'un propose, l'autre accepte.
- Entité `CoupleProposal` (table `couple_proposal`, migration `Version20261210131043`) : genre MEDITATION, CHALLENGE ou
  BOOK, code (identifiant du livre pour BOOK), titre figé, mot facultatif, statut PENDING / ACCEPTED / DECLINED /
  WITHDRAWN / REPLACED.
- Service `Couple/Service/CoupleProposals` : `propose`, `accept`, `decline` (mot facultatif), `withdraw`. Une seule
  proposition en attente par genre pour parcours et défi (la nouvelle remplace l'ancienne) ; une par livre. Si le
  conjoint avait déjà proposé la même chose, c'est un accord : elle démarre. Notifications COUPLE_SANCTUARY vers
  `/couple#propositions`. Le parcours ou le défi en cours continue tant que rien n'est accepté.
- Accepter un livre de l'autre que l'on ne voyait pas : le livre devient montré au couple (`sharedWithCouple`).
- Routes inchangées pour proposer (`app_couple_altar_start`, `app_couple_challenge_start`, `app_couple_library_together`) ;
  nouvelles routes `/couple/propositions/{id}/accepter|decliner|retirer` (`CoupleProposalController`). Retirer un livre
  de « À lire ensemble » reste immédiat.
- Écrans : boutons « Proposer à {prénom} » ; gabarit commun `couple/_proposal_actions.html.twig` ; encadré
  « Propositions en attente » en haut de l'accueil couple (y compris une retraite à confirmer). Textes `couple.propositions.*`.
- `CoupleSanctuaryService::startChallenge/startMeditation` prennent `$notify` (faux à l'acceptation : une seule
  notification « a accepté »).
- Application mobile alignée le même jour (entrée ci-dessus).
- Tests : `tests/Couple/CoupleProposalTest.php` (4) ; tests existants du Sanctuaire, des textes et de la bibliothèque
  passés au circuit proposer → accepter. Vérifié dans le navigateur (couple d'essai local) : proposer, voir « en attente »,
  côté conjoint accepter ou décliner avec un mot, au format téléphone.

## 10/12/2026 — Partager le verset du jour sur WhatsApp — déployé

Le partage « collectif » d'Antigravity, en version impersonnelle (décision du fondateur) : seulement le verset du jour.
- Lien « Partager sur WhatsApp » sous le verset de l'accueil (`bible/_today.html.twig`) et dans la carte « Verset du
  jour » de `/rapide` (masqué hors ligne). Il ouvre `https://wa.me/?text=…` comme les autres partages du site.
- Message (texte `bible.partage.texte`, modifiable) : le verset, sa référence, puis « Lu aujourd'hui sur KIINI SAWA,
  pour bâtir sa vie sur l'essentiel : » et le **lien de parrainage** du membre (`/i/{code}?via=verset`). Rien d'autre :
  ni nom, ni plan, ni progrès.
- `ReferralController::link` : avec `via=verset`, la visite arrive avec `utm_medium=whatsapp`, `utm_campaign=verset`
  (la source reste « parrainage »). Le parrain garde sa récompense habituelle.
- Tests : `tests/Bible/VerseShareTest.php`.

## 10/12/2026 — Les chiffres du lundi (e-mail aux administrateurs) — déployé

Dernière idée d'Antigravity retenue (le fondateur a suivi la recommandation : chiffres du lundi oui, partage seulement
impersonnel plus tard, pas de rappel du soir pour l'instant).
- `Media\Service\WeeklyFigures` : chaque lundi (tâche du matin `app:reminders:send`), un e-mail à chaque
  administrateur vérifié. Semaine = les 7 jours jusqu'à la veille, comparée à la semaine d'avant :
  nouveaux inscrits (+ 3 premières sources), membres venus dans la semaine, paiements PRO validés (hors cadeaux) et
  essais terminés, retours après 7 jours d'absence et ouvertures de `/rapide` depuis le rappel du matin. En plus :
  paiements en attente (et depuis combien de jours le plus ancien), paiements refusés.
  Une seule fois par lundi (marque `envoi:chiffres-lundi` dans `usage_count`). Gabarit
  `admin/email/chiffres_lundi.html.twig`, textes `admin.chiffres.*`.
- Compteurs anonymes (`UsageReport::countSignal`, lignes `signal:retour` et `signal:rappel` de `usage_count`, sans
  migration) : posés par `WelcomeBackSubscriber` et par `/rapide?depuis=rappel` (lien du rappel du matin).
  Un retour peut compter deux fois si le membre revient sur deux appareils : ordre de grandeur, pas comptabilité.
- Tests : `tests/Media/WeeklyFiguresTest.php`, `tests/Notification/PushTest.php`.
- Reste : le partage impersonnel (verset du jour, défi) vers WhatsApp, quand le fondateur le voudra.

## 10/12/2026 — Rendez-vous du jour : le rappel du matin ouvre /rapide, avec le verset du jour — déployé

Troisième idée d'Antigravity (« trois minutes matin et soir »), en version simple, sans nouvelle tâche planifiée :
- Rappel du matin (`ReminderService::dailyRituals`, sur le téléphone seulement, comme avant) : le verset du jour en
  tête du message, et le lien ouvre `/rapide` au lieu de l'accueil.
- `/rapide` : carte « Verset du jour » en haut (`QuickDay::snapshot` → `verse`, même verset que sur l'accueil via
  `VerseOfDay`, texte `rapide.verset`). Elle se garde hors ligne avec le reste du jour.
- `/rapide#bilan` ouvre directement « Mon bilan du jour » (pour un futur rappel du soir).
- Pas fait, décision du fondateur : **l'heure choisie par chaque membre et le rappel du soir**. La tâche planifiée
  `cron-rappels.sh` ne tourne qu'une fois par jour (7 h UTC, réglée dans hPanel) ; il faudrait la lancer toutes les
  heures et ajouter une préférence d'heure.
- Tests : `tests/Rapide/QuickDayTest.php`, `tests/Notification/PushTest.php`.

## 10/12/2026 — Abonnement : « Ce que vous avez déjà bâti » avant et après la fin de l'essai — déployé

Deuxième idée d'Antigravity retenue (après « Repartir en paix ») : rappeler ce que le membre a déjà construit, pour
qu'il choisisse de continuer un élan plutôt que de payer une promesse.
- `Abonnement\Service\TrialFootprint` : compteurs seulement (plans commencés sur 6, rituels tenus, notes du journal,
  revues de la semaine, tests passés, livres, Partenaires de Redevabilité) ; jamais le contenu. `items()` et
  `sentence()` (« Vous avez déjà bâti : 3 rituels tenus et 1 note dans votre journal. »).
- Page `/abonnement` : carte `#deja-bati` pendant l'essai, et après l'essai tant qu'il n'y a pas d'abonnement.
  Textes `abonnement.bati.*`.
- E-mails « Votre essai PRO se termine dans 3 jours » et « Votre essai PRO est terminé » : la phrase en tête du
  message (`ReminderService::builtSoFar`). Un modèle d'e-mail modifié dans l'administration la garde s'il contient
  `{message}`. Rien n'est ajouté si le membre n'a encore rien bâti.
- Tests : `tests/Abonnement/TrialFootprintTest.php`.

## 10/12/2026 — Accueil : « Repartir en paix » après une absence — déployé

Première des idées d'Antigravity retenues par le fondateur (ordre décidé : retour après absence, puis bilan avant
la fin de l'essai, puis rendez-vous quotidien).
- `Compte\Security\WelcomeBackSubscriber` : si la dernière visite date d'au moins 7 jours, note le nombre de jours
  dans la session (clé `ks_retour`), à la connexion (`LoginSuccessEvent`) ou à la première page d'une session restée
  ouverte. Il faut le relever avant `LastActivitySubscriber`, qui met la dernière visite à jour en fin de requête.
- L'accueil (`DashboardController::index`) l'affiche **une fois** : carte `#bon-retour` (« Heureux de vous revoir »,
  rien à rattraper, Lamentations 3:22-23, lien « Mon pas d'aujourd'hui : cocher un rituel » vers `/rapide`). Pas
  montrée en même temps que la carte « Bravo » des nouveaux inscrits. Textes : `accueil.retour.*`.
- Tests : `tests/Dashboard/WelcomeBackTest.php` (10 jours oui, une seule fois ; 3 jours non ; attend l'accueil ;
  retour par la page de connexion).
- En local, la dernière visite du compte admin a été reculée de 9 jours pour voir la carte (remise à jour depuis).

## 10/12/2026 — Santé du site : contrôle de la file d'e-mails seulement s'il y a une file — déployé

- Relecture des corrections d'Antigravity (3005e22, b3e9a3a) : saines. Un défaut : le contrôle « E-mails en attente
  depuis plus de 30 min » (Admin › Santé du site) n'a pas de sens en mutualisé (`MESSENGER_TRANSPORT_DSN=sync://`,
  envoi immédiat) et son conseil (tâche « messenger:consume async » dans hPanel) aurait été trompeur.
- `SiteHealth` lit `MESSENGER_TRANSPORT_DSN` et n'affiche ce contrôle que si les e-mails passent par une file.
  « E-mails en échec » reste. Test : `SiteHealthTest::testMailQueueCheckOnlyWhenEmailsUseAQueue`.

## 10/12/2026 — Mes livres : éviter la saturation MySQL lors de la vérification d'une pile d'ISBN — déployé

- Incident observé dans `prod-2026-12-10.log` (rafales `SQLSTATE[HY000] [2002] Operation not permitted` à 06:09, 07:15,
  07:39 et 09:46) : cliquer « Vérifier ces livres » lançait jusqu'à 20 appels simultanés à `/mes-livres/apercu-isbn/{isbn}`,
  ouvrant chacun une connexion session + une connexion Doctrine et saturant la limite Hostinger.
- Correctif :
  - `assets/controllers/isbn_scanner_controller.js` : vérification bornée à **2 requêtes simultanées maximum** + gestion
    propre des réponses 5xx (`slow: true`, relançable).
  - `src/Livres/Controller/LivresController.php` (`isbnPreview`) : libération du verrou de session (`$session->save()`)
    avant l'appel réseau externe (Open Library / BnF).
- Tests : `tests/Livres` (`60 tests, 492 assertions` OK).

## 10/12/2026 — Optimisations techniques transversales (mobile, cache CSS, SQL, Messenger) — déployé

- **Confort mobile & chargement (`templates/base.html.twig`, `assets/styles/layout.css`)** :
  - Balise `viewport` assouplie (`width=device-width, initial-scale=1`, fin du blocage du zoom au doigt) + `font-size: max(16px, 1em)` sur les champs de saisie mobile pour éviter le zoom involontaire sur iOS.
  - Bloc `<style>` socle (345 lignes) extrait de `base.html.twig` vers `assets/styles/layout.css` (mis en cache navigateur via AssetMapper).
  - `lucide-1.73.0.min.js` passé en `defer` et appels `lucide.createIcons()` regroupés via `requestAnimationFrame` (évite les 4–5 rescans du DOM par navigation).
- **Mémoïsation par requête du menu** (`NotificationExtension`, `AbonnementExtension`, `StartHereExtension`, toutes munies de `ResetInterface`) : évite les requêtes SQL répétées entre le menu ordinateur et le menu mobile.
- **4 index SQL composites** (`migrations/Version20261210090758.php`) sur `notification (user_id, read, created_at)`, `habit_log (habit_id, date)`, `planner_task (user_id, date)` et `couple_item (couple_id, kind)`.
- **Surveillance de la file d'e-mails asynchrones** dans *Santé du site* (`SiteHealth::checks`) : alerte en cas de messages en échec (`failed`) ou en attente depuis plus de 30 min (`default`).
- Tests : `104 tests, 1407 assertions` OK (`Shared`, `SiteHealthTest`, `Notification`, `Abonnement`, `CoupleGameTest`).

## 10/12/2026 — Couple : « Nos jeux à deux » repris après relecture — déployé (avec 3005e22 et b3e9a3a d'Antigravity)

Relecture du travail d'Antigravity (976a0e4), corrections demandées par le fondateur :
- Textes : les deux pages et le bloc du Salon passent par `t()` ; les 30 cartes et les titres des paquets sont
  modifiables dans Admin › Textes du site (`CoupleGameCatalog` implémente `EditableTextProvider`).
- Cartes réécrites : accords, tournures sans inversion, prénom répété, passif ; écriture neutre.
- Retourner les cartes : chacun réagit seulement à la devinette faite sur lui, à son rythme (la carte vient de
  l'adresse, `currentIndex` n'est plus utilisé) ; la partie se termine quand les deux ont réagi partout. Réaction et
  carte inconnues refusées.
- Une seule partie en cours par paquet. « Belle surprise » → « Mettre au prochain Salon » (`CoupleTopic` source `jeu`).
- Pas de migration. Tests : `CoupleGameTest` (déroulé à deux, une partie par paquet, réactions refusées, textes).
- Piège : la suite complète s'arrêtait par manque de mémoire sur `DosProtectionTest` (rappels envoyés aux 2 899
  comptes de la base de test). Base de test recréée (AGENTS.md §5) : 905 tests OK.
- Journal de production : nouvelles coupures d'accès à la base chez l'hébergeur à 09 h 46 et 10 h 09
  (« SQLSTATE[HY000] [2002] Operation not permitted »), comme à 07 h 39. Pas lié au code ; à surveiller.

## 10/12/2026 — Couple : « Nos jeux à deux » (cartes de complicité dans Le Salon) — en local, pas encore déployé

- Nouveau jeu de cartes à deux dans **Le Salon** (`/couple/salon/jeux`) :
  - Catalogue extensible en YAML (`content/couple/jeux.yaml`, chargé par `CoupleGameCatalog`) : 5 paquets de 6 cartes
    chacun (« Du rire au cœur », « Petites habitudes & fous rires », « Notre histoire », « Cœur à cœur », « Foi & rêves »)
    allant du plus drôle au plus profond, prêts à être enrichis par simple ajout YAML sans toucher au code PHP.
  - Entité `CoupleGame` (`migrations/Version20261210080400.php`, table `couple_game`), service `CoupleGameService` et
    contrôleur `CoupleGameController` : chacun écrit ses 6 réponses en secret, devine celles de son conjoint, puis le
    couple révèle les cartes une par une en comparant leurs réponses avec des réactions humaines (« Dans le mille ! »,
    « Presque ! », « Belle surprise »), avant le bilan et l'historique « Nos soirées jeu ».
  - Intégré dans `CoupleController::salon` et `templates/couple/salon.html.twig` (accès rapide + carte dédiée).
  - Tests : `tests/Couple/CoupleGameTest.php` + suite Couple + gardes Design/Lexicon (`49 tests, 793 assertions` OK).

## 10/12/2026 — Couple : rapport croisé du regard, « À aborder », supposition (RFC-003, lots R2 et R3) — déployé (avec les jeux à deux d'Antigravity, 976a0e4)

- R3 : « Comment je pense que tu me vois » (`/couple/regard/supposition`), 29 phrases au « vous », privée, sans
  notification. R2 : rapport croisé refait (forces, ma carte / sa carte, supposition, questions) et liste « À aborder »
  dans le Salon (`CoupleTopic`). Détail : `docs/modules/couple.md`.
- **Antigravity travaillait en même temps sur le Salon** (jeux à deux : `CoupleGame*`, migration `Version20261210080400`,
  modifications de `CoupleController::salon` et `salon.html.twig`). Pour ne pas se marcher dessus : aucune modification
  de `CoupleController` ; données par fonctions Twig ; une seule ligne ajoutée dans `salon.html.twig` (l'include),
  commitée seule. Les fichiers d'Antigravity ne sont pas dans ce commit.
- Migration `Version20261210080545` (table `couple_topic`). Tests : `PartnerViewTest` (supposition, rapport, forces),
  `CoupleTopicTest`.
- En local, le compte admin a maintenant un profil complet de personnalité (rempli pour vérifier l'écran).

## 10/12/2026 — Couple : « Le regard de mon conjoint » (RFC-003, lot R1) — déployé

- Vu au déploiement : à 07:39 UTC (avant ce déploiement), 13 erreurs « SQLSTATE[HY000] [2002] Operation not permitted »
  en moins d'une minute (connexion, aperçu d'ISBN) : la base de l'hébergeur a refusé les connexions un court moment.
  Rien côté code ; à surveiller si cela revient.

- Chacun décrit l'autre : `/couple/regard`, 29 phrases (une par facette, items IPIP réécrits à la troisième personne,
  `ObserverItemBank`) puis 8 blocs DISC ; 6 pages, réponses gardées au fil de l'eau, pas de saut en avant.
- Scores calculés comme l'autoportrait (`Scorer::ipip`, `DiscBank::score`) : dimensions 0-100, type, style DISC.
  Affichés : dimensions (« plutôt marqué / entre les deux / plutôt discret »), type, style ; jamais les facettes.
- Réciprocité, retrait (`/couple/regard/retirer`), refaire après 90 jours, notification au conjoint, carte sur
  l'accueil du couple. PRO avec grâce (`CoupleService::canUse`) et couple actif obligatoires.
- Migration `Version20261210075314` (table `couple_partner_view`). Tests : `tests/Couple/PartnerViewTest.php`.
- **À faire relire par le fondateur** : les 29 phrases (`ObserverItemBank::TEXTS`, modifiables dans Admin › Textes des
  tests). Suite : R2 (rapport croisé refait, « À aborder » dans le Salon), R3, R4 (mobile).

## 10/12/2026 — Mes livres : une base de livres en panne ne bloque plus l'ajout — déployé

Suite de l'incident de 07:15 UTC (Open Library muette depuis le serveur, ajout groupé arrêté par « MySQL server has
gone away ») :
- **Base mise de côté** (`BookLookup::send`) : après deux essais sans réponse, la base est sautée pendant 5 minutes
  (`DOWN_SECONDS`, clé `livres_source_down_*` dans `cache.app`, exception `SourceDown`) ; les autres bases prennent le
  relais. `forgetDown()` la remet en service.
- **Pas de faux « introuvable »** : si une base n'a pas répondu (`wasIncomplete()`), le livre n'est pas noté absent
  pour 30 jours. À l'ajout groupé il est « gardé pour plus tard » ; dans l'aperçu du scan : « Pas encore vérifié ».
- **Ajout groupé borné à 20 secondes** (`LivresController::BULK_SECONDS`) : au-delà, les numéros encore à chercher
  reviennent sur la page avec « Les bases de livres répondent lentement en ce moment ».
- Second essai : client injectable (`$fallback`), branché sur les fausses bases pendant les tests (`config/services.yaml`).
- Test : `BulkAddTest::testAnUnreachableSourceIsSetAsideAndNothingIsLost` (`BookApiMock::$openLibraryDown`).

## 10/12/2026 — Mes livres : corrections de la refonte de l'ajout (Antigravity) — déployé

- **Incident vu au déploiement (07:15 UTC)** : Open Library ne répondait pas depuis le serveur (délai dépassé à
  12 s ; la BnF répondait en 0,15 s). Un ajout de plusieurs livres (`app_livres_bulk`) a attendu Open Library pour
  chaque numéro, puis s'est arrêté sur « MySQL server has gone away » (requête trop longue). Pas causé par ces
  corrections ; à traiter : ne plus réessayer une source qui vient d'échouer, et borner la durée d'un ajout groupé.

Relecture de 293a879 et d078dec (3 onglets, BnF, aperçu en direct du scan, « Vérifier ces livres »), déjà en ligne :
- **Plus de livre perdu en silence** (`isbn_scanner_controller.js`, `kept()` / `prepareSubmit()`) : l'envoi garde tout
  sauf ce qui est décoché et ce qui est déjà dans la bibliothèque. Les numéros non trouvés ou pas encore vérifiés
  partent aussi : le serveur les signale (« à ajouter à la main ») ou les garde pour plus tard. Avant, ils étaient
  retirés, et tout décocher envoyait toute la liste ; maintenant rien n'est envoyé.
- **Limite de recherches** : un numéro déjà connu ici (`BookLookup::isKnown`, fiche gardée ou absence récente) ne compte
  plus, à l'aperçu comme à l'ajout. Avant, une pile de 20 livres comptait 40 recherches sur 60 par heure.
- **BnF** de nouveau appelée seulement si Open Library trouve moins de 4 livres (jusqu'à 8 s d'attente, anciennes
  éditions sans ISBN).
- **Textes** de la page et du script passés par `t()` (codes `livres.ajout.*`, `livres.scan.*` ; ceux du script via
  `data-isbn-scanner-labels-value`). Un seul bouton principal par onglet (« Scanner avec la caméra » en secondaire).
- Tests : `BulkAddTest` (limite non recomptée, BnF en complément) ; `BookApiMock::$bnfRequests`. Vérifié à l'écran :
  tout décocher bloque l'envoi, un seul coché n'envoie que lui.

## 10/12/2026 — Couple et organisation : pas de compte gratuit rattaché, 15 jours de grâce ; trois corrections du Sanctuaire — déployé

Décision du fondateur : un abonné gratuit ne peut être rattaché ni à un couple, ni à une organisation ; quand
l'organisation (ou le PRO d'un conjoint) expire, ce qui est dedans n'est plus accessible, après une période de grâce.

- **Couple** : `CoupleService::create()` et `join()` refusent un compte qui n'est pas PRO (avis `#couple-pro` à la
  place des formulaires). Le Duo peut se régler pendant que l'invitation attend : l'année PRO va à la personne invitée
  si elle a un compte (`CoupleRepository::duoPartnerOf`, utilisé par la déclaration, la validation et le
  remboursement). Grâce de 15 jours quand l'un n'est plus PRO (`Entitlements::GRACE_DAYS`, `graceUntil()`,
  `isProOrGrace()`, `CoupleService::canUse()` / `closesOn()`, avis `#couple-grace`).
- **Organisation** : rejoindre et inviter par e-mail demandent des places valides. Places échues : 15 jours de grâce
  (`Organisation::openUntil()` / `isOpen()` / `isInGrace()`, avis `#org-grace` dans le cadre ; les membres restent
  PRO jusque-là, `Entitlements::organisationProUntil`). Ensuite fermée : page `organisation/closed.html.twig` pour les
  membres, le propriétaire est mené aux places (`OrganisationController::closed()`). « Ma place » reste ouverte.
- **Déjà rattachés sans PRO** : personne n'est détaché ; leur espace reste fermé jusqu'à ce qu'ils soient PRO (ou
  jusqu'au renouvellement des places).
- **Corrections du travail d'Antigravity (Sanctuaire du Couple)**, migration `Version20261210064053` :
  - Mur des grâces : date d'exaucement dans `CoupleItem.answeredAt` (avant : la date du dernier « Prié aujourd'hui »).
    Les intentions déjà exaucées reprennent cette ancienne date.
  - Revue du mois : `_updatedBy` (nom figé) et `nextDate` sortent des réponses vers `CoupleReview.updatedBy` (compte)
    et `CoupleReview.nextDate` ; la migration déplace les dates et retire les deux clés (l'ancien « par … » disparaît
    pour les revues déjà faites).
  - API mobile : `GET /couple/intentions` sépare `intentions` (en prière) et `answered` (exaucées) ; la revue renvoie
    `updatedBy` et `nextDate` à part, et accepte `nextDate`. **L'application mobile n'affiche pas encore le Mur des
    grâces** (dépôt `kiini-mobile`, à faire).
- Tests : `CoupleTest` (compte gratuit, Duo qui ouvre l'invitation, grâce), `OrganisationTest` (grâce, fermeture,
  pas de membre sans places), assertions ajoutées dans `CoupleSanctuaryWebTest` et `MobileCoupleSanctuaryTest`.

## 10/12/2026 — Mes livres, lot A : scanner les codes-barres et ajouter plusieurs livres — déployé

- **Page « Ajouter un livre »**, section « Plusieurs livres d'un coup » (`livres/add.html.twig`) : bouton « Scanner
  avec la caméra », liste des numéros ISBN (un par ligne, modifiable à la main), statut commun, étagères choisies en
  haut de page. Bouton « Ajouter ces N livres ».
- **Scan** : contrôleur Stimulus `assets/controllers/isbn_scanner_controller.js` (chargé seulement sur cette page),
  lecteur intégré au navigateur `BarcodeDetector` (Chrome, Android, Edge ; macOS avec Chrome). Seuls les EAN-13
  978/979 au chiffre de contrôle juste entrent dans la liste ; vibration à chaque livre. L'image reste sur l'appareil.
  **Safari (iPhone) et Firefox n'ont pas ce lecteur** : ZXing (`@zxing/library` 0.23.0, licence Apache 2.0, ajouté
  à `importmap.php` avec l'accord du fondateur ; ~450 Ko, hébergé sur le site, chargé seulement au moment du scan)
  lit la bande centrale de l'image. Sans accès à la caméra, un message invite à taper les numéros.
- **Caméra** : `Permissions-Policy` passe à `camera=(self)` sur `/mes-livres/ajouter` seulement
  (`SecurityHeadersSubscriber`) ; partout ailleurs `camera=()`.
- **Envoi** : `POST /mes-livres/ajouter-plusieurs` (`app_livres_bulk`), 20 numéros au plus. Pour chacun : déjà là
  (même ISBN, ou même titre et auteur sous une autre édition) → signalé ; fiche trouvée → livre créé avec couverture ;
  introuvable → signalé (à ajouter à la main) ; limite `book_lookup` atteinte ou plus de 20 → numéros restants remis
  dans la liste (`?isbns=`). La présentation de l'éditeur n'est pas cherchée (bouton « Compléter » sur la fiche).
- Tests : `tests/Livres/BulkAddTest.php` (4). Vérifié au format téléphone (affichage, contrôle des numéros, compte du
  bouton) ; ZXing vérifié dans le navigateur sur un code-barres dessiné et sur une vidéo, lecteur du navigateur
  retiré. La caméra d'un vrai téléphone n'a pas pu être essayée ici.
- Déploiement : `assets/vendor` n'est pas envoyé ; `mise-a-jour.sh` télécharge ZXing sur le serveur (importmap:install).

## 10/12/2026 — Admin › Réglages : tableaux des prix plus lisibles — déployé

- Déploiement : le premier `cache:clear` de `mise-a-jour.sh` a échoué (« Failed opening required
  var/cache/pro_/…/getUx_TwigComponent_ComponentPropertiesService.php », 06:09 UTC) ; relancer
  `bin/ops/mise-a-jour.sh` sur le serveur a suffi. Probablement une demande arrivée pendant la reconstruction du cache.

- Deux cartes : « Abonnement personnel » (prix mensuel FCFA, remises annuel et Duo, essai) et « Offre Organisation »
  (remise d'une place, remises des packs). Chacune : 1. les réglages, 2. les prix obtenus.
- Tableaux : formule et repère (par mois, par personne, par place), prix avant remise (barré, avec le calcul, ex.
  « 12 × 6 500 FCFA »), remise, prix final en FCFA et en euros. Le JavaScript refait tout pendant la saisie.
  `ConfigurationController::tarifs()` renvoie `perso` et `orga`.
- Rappel affiché : une organisation achète un pack entier (10, 25, 50, 100 ou 250 places) ; pas de pack de 12.
- Au format téléphone, chaque ligne devient une petite fiche. Couleurs : variables du thème seulement.

## 10/12/2026 — Organisation, lot E1 : « Mes lectures » pour l'accompagnateur — déployé

- **Interrupteur côté membre, éteint au départ** : `Membership.shareReadings` (migration `Version20261210054946`),
  case « Je montre mes lectures à mon accompagnateur » dans « Ma place » (`organisation/me.html.twig`), affichée
  seulement si le membre a un accompagnateur ; enregistrée avec le partage des plans (`app_organisation_self`).
- **Qui voit** : son accompagnateur seulement (`OrganisationService::canSeeReadings`), pas les responsables. Lien
  « Ses lectures → » dans la liste des membres, page `/organisation/{id}/membre/{memberId}/lectures`
  (`app_organisation_member_readings`, gabarit `organisation/readings.html.twig`).
- **Ce qui est montré** : comme pour le Partenaire de Redevabilité (lot D) : livres en cours avec avancement et les
  5 derniers lus ; jamais les notes. Requête commune déplacée dans `Livres/Service/SharedReadings`
  (utilisée aussi par `PartnerFollowPages::readings`).
- Si l'accompagnateur change, le nouveau voit les lectures (l'accord porte sur « mon accompagnateur », comme pour
  les plans). Pas de notification à l'accompagnateur.
- Tests : `tests/Organisation/MemberReadingsTest.php` (2). Pas vérifié à l'écran : aucun compte local
  d'accompagnateur avec un mot de passe de démonstration connu.

## 10/12/2026 — Tarifs : un prix mensuel en FCFA, des remises en pour cent — déployé

Demande du fondateur : un seul prix saisi (le mensuel PRO), tout le reste calculé ; parité fixe, donc pas de prix
euros saisis à part.
- **`AppConfig`** : il reste `proMonthlyPriceXaf` (le seul prix saisi) et des remises en % : annuel (par rapport à
  12 mois), Duo (par rapport à deux annuels), place d'organisation (par rapport à l'annuel), et remise en plus par
  pack de 25, 50, 100 et 250 places (10 places : aucune). Les anciens prix (euros, annuel, Duo, place) ne sont plus
  enregistrés : ils se calculent (`getProYearlyPriceXaf()`, `getDuoYearlyPriceXaf()`, `getOrgSeatYearlyPriceXaf()`,
  et les mêmes en euros par `toEur()`). FCFA arrondis à la centaine, euros au centime, 1 € = 655,957 FCFA
  (`AppConfig::XAF_PER_EUR`). `OrganisationService::PACKS` devient `PACK_SIZES` + `AppConfig::orgPackDiscounts()`.
- **Migration `Version20261210052531`** : calcule les remises de départ à partir des prix FCFA déjà réglés (une
  décimale), pour que les prix FCFA restent les mêmes ; les prix en euros suivent la parité (ex. 52 500 FCFA =
  80,04 € au lieu de 79,99 €). À regarder une fois en ligne : Admin › Réglages, tableau « Prix obtenus ».
- **Admin › Réglages** : champs du prix et des remises (0 à 90 %), tableau « Prix obtenus » qui suit la saisie
  (même calcul en JavaScript) ; `ConfigurationController::tarifs()`.
- Ce qui a déjà été payé (montants des transactions et reçus) ne change pas.
- Vitrine : phrase de l'offre Organisation modifiable (`vitrine.s8.prix_orga`), remise maximale calculée.
- Tests : `ConfigurationControllerTest` (calcul, tableau, remise hors limites), `OrganisationTest`,
  `SubscriptionTest`, `SiteTextsTest` mis à jour.

## 10/12/2026 — Partenaires, lot D : « Mes lectures » par Partenaire de Redevabilité — déployé

- **Interrupteur par partenaire, éteint au départ** : `PartnerFollowPage.showReadings` (+ `readingsSharedAt`,
  migration `Version20261209220643`), donc par personne et par adresse du partenaire, comme le lien de suivi. Dans
  `/social`, fiche de chaque Partenaire de Redevabilité, bloc « Mes lectures » (« Montrer mes lectures » / « Ne plus
  montrer mes lectures »), affiché seulement avec « Mes livres » (PRO) et un engagement ouvert avec lui. Route
  `POST /social/redevabilite/{id}/lectures` (`app_accountability_readings`), service `PartnerFollowPages::setReadings`.
- **Ce que voit le partenaire** (`PartnerFollowPages::readings`, gabarit `social/_readings.html.twig`) : livres en
  cours (8 au plus, les plus récemment avancés d'abord) avec page et avancement, et les 5 derniers lus. Jamais les
  livres « À lire », les notes, citations ni fiches de fin de lecture. Sans compte : section « Les lectures de … » sur
  sa page de suivi. Avec un compte : repli « Les lectures de … » dans « Je suis Partenaire de Redevabilité de… »
  (une fois par personne), et une notification la première fois seulement.
- Rien n'est montré si la personne n'a plus « Mes livres ».
- Tests : `tests/Social/PartnerReadingsTest.php` (3). Vérifié au format téléphone sur la page de suivi locale.

## 10/12/2026 — Mes livres : couvertures servies sans connexion ni base de données — déployé

Constat (journal de production du 09/12/2026, 21:22, 21:25 et 21:34 UTC) : des couvertures cassées dans Mes livres.
Chaque couverture était une demande complète (session rangée en base, utilisateur chargé) ; une page en demande une
vingtaine à la fois et l'hébergeur refuse une partie des connexions à la base (« SQLSTATE[HY000] [2002] Operation not
permitted »), parfois aussi pour une autre page ouverte au même instant (deux erreurs sur `app_login`). Le
navigateur gardant les images reçues, un rechargement semblait tout réparer.
- **Route à part** `Livres/Controller/CoverController` (`/mes-livres/couverture/{nom}`, même nom de route
  `app_livres_cover`), **pare-feu `livres_couvertures` sans sécurité** (`config/packages/security.yaml`) : ni session
  ni utilisateur, donc aucune requête à la base. Réponse publique, gardée un an (`immutable`) : le contenu d'un nom ne
  change jamais.
- Conséquence assumée (accord du fondateur) : une couverture est visible par qui connaît son adresse (32 caractères
  au hasard). Le Partenaire de Redevabilité sans compte voit donc maintenant la couverture du livre suivi (page de
  suivi, page d'accord).
- Deux écouteurs lisaient la session sur toute demande : `BoussolePendingSubscriber` (regarde l'utilisateur d'abord)
  et `PreviewBannerSubscriber` (regarde d'abord si la réponse est une page HTML). Corrigés.
- Test : `tests/Livres/CoverServingTest.php` (aucune requête à la base, aucun cookie, même connecté).
- Reste possible : la vignette de recherche `/mes-livres/apercu/{id}` (page d'ajout) passe encore par la connexion ;
  6 résultats au plus, non changée.

## 10/12/2026 — Mes livres : présentation de l'éditeur, « Compléter », fiche à lire d'abord, « Ajouter à ma bibliothèque » — déployé

Demandes : aller chercher une description du livre (ou la quatrième de couverture) ; dans la fiche, voir les
informations avant le formulaire ; pouvoir ajouter dans sa bibliothèque un livre vu chez son conjoint ou son
Partenaire de Redevabilité.
- **Présentation de l'éditeur** : nouveau champ `book.description` (migration `Version20261209214407`), distinct du
  « Résumé (privé) » de la personne. Source : **Open Library seulement** (`BookLookup::description`) — l'édition par
  l'ISBN (`/isbn/{isbn}.json`), sinon son œuvre (`/works/…json`), sinon l'œuvre trouvée par titre et auteur.
  Google Books n'est pas utilisé : il répond « quota dépassé » aux demandes sans clé du serveur. Texte nettoyé
  (`BookLookup::olText` : liens Markdown, « ---- Also contained in… »), gardé 30 jours en cache. Souvent en anglais
  pour un livre anglais. La vraie quatrième de couverture n'existe dans aucune base gratuite : la personne peut la
  coller dans le champ.
- **À l'ajout** (recherche ou ISBN), la présentation est cherchée tout de suite.
- **« Compléter depuis les bases de livres »** (fiche, `POST /mes-livres/{id}/completer`, `app_livres_complete`,
  `BookLookup::complete`) : remplit seulement les cases vides (auteur, éditeur, année, pages, ISBN, couverture,
  présentation) ; sans ISBN, un résultat n'est retenu que si son titre est le même. Message « Ajouté : … » ou « Rien
  de nouveau ». Compte dans la limite de 60 recherches par heure.
- **Fiche du livre à lire d'abord** (`livres/show.html.twig`, onglet `fiche`) : carte « Le livre » (informations,
  présentation repliée sur 6 lignes avec « Lire la suite », mon résumé) puis « Fiche de fin de lecture » (réponses
  déjà écrites). Le formulaire est caché (Alpine `edit`) et s'ouvre par « Modifier les informations » ou « Remplir /
  Modifier la fiche de fin de lecture ». Il s'ouvre seul sur la fin de lecture quand le livre est lu et la fiche vide,
  ou avec l'ancre `#fin-de-lecture`.
- **« Ajouter à ma bibliothèque »** (`Livres/Service/BookCopier`, `POST /mes-livres/copier/{id}`,
  `livres/_copy_button.html.twig`, fonction Twig `book_copy_state`) : sous un livre du conjoint (Notre bibliothèque,
  Salon « Nous lisons ») ou du livre suivi par un engagement dont on est le Partenaire de Redevabilité (avec compte,
  page Partenaires). Il faut « Mes livres » (PRO) et pouvoir voir ce livre. Copie : titre, auteur, ISBN, éditeur,
  année, pages, couverture, présentation, en « À lire ». Jamais l'avancement, les notes ni la fiche de fin de lecture.
  Pas de doublon (« déjà dans votre bibliothèque »). Le partenaire sans compte n'a pas de bouton (pas de bibliothèque).
- Tests : `tests/Livres/BookDetailsTest.php` (6) ; `BookApiMock` connaît les présentations du Petit Prince et de
  The Let Them Theory. Vérifié dans le navigateur local au format téléphone (vraie recherche Open Library).

## 10/12/2026 — Partenaires, lot D0 : page de suivi du Partenaire de Redevabilité sans compte — déployé

Demande : le Partenaire de Redevabilité sans compte n'avait pas de page à lui, seulement des e-mails ponctuels. Il a
maintenant une page de suivi permanente.
- **Un lien par personne suivie et par partenaire** (adresse e-mail, sans tenir compte des majuscules), le même dans
  tous les e-mails : entité `Social/Entity/PartnerFollowPage` (table `partner_follow_page`, migration
  `Version20261209211420`), service `Social/Service/PartnerFollowPages`, fonction Twig `partner_follow_url(c)`
  (`Social/Twig/PartnerFollowExtension`).
- **La page** `/redevabilite/suivi/{jeton}` (`AccountabilityController::follow`, gabarit
  `social/accountability/follow.html.twig`) : tous les engagements ouverts avec ce partenaire (actifs d'abord, puis
  ceux qui attendent sa réponse, puis en pause), le livre suivi (progression, notes si la personne les partage), la
  dernière avancée (« il y a N jours »), les 5 dernières demandes avec la réponse ou un lien « Répondre », « Ne plus
  recevoir de messages » par engagement, « Envoyer un encouragement » (mot facultatif, 300 caractères, notification
  dans l'application, **un par jour** grâce à la clé anti-doublon du Notifier), une invitation discrète à créer un
  compte gratuit. Rien d'autre (ni journal, ni plans, ni tests).
- **Le lien s'éteint** (404) quand plus aucun engagement avec ce partenaire n'est ouvert. **La personne peut le
  renouveler** dans la fiche de l'engagement (`/social`, « Renouveler le lien de sa page », route
  `app_accountability_renew_link`) : l'ancien ne marche plus, le partenaire reçoit le nouveau par e-mail
  (`email/follow_link.html.twig`) ; limité comme les invitations (`accountability_invite`).
- **E-mails** : le lien de suivi est ajouté en bas de l'interpellation et du mot sur un livre
  (`email/_follow_link.html.twig`) ; la page d'accord (`/redevabilite/{jeton}`) affiche « Ma page de suivi de … » une
  fois le rôle accepté. L'e-mail d'invitation garde son seul bouton « Répondre ».
- Tests : `tests/Social/PartnerFollowPageTest.php` (4). Vérifié dans le navigateur local au format téléphone.
- Reste (lots suivants) : D (interrupteur « Mes lectures » par Partenaire de Redevabilité), E1, A, E2.

## 10/12/2026 — Mes livres, lot C : « Notre bibliothèque » du couple — déployé

- `/couple/bibliotheque` (cadre du couple, ouverte depuis « Nous lisons » du Salon et depuis Mes livres) :
  `Livres\Controller\CoupleLibraryController`, `Livres\Service\CoupleLibrary`, `templates/couple/library.html.twig`.
- Choix du fondateur : « Montrer toute ma bibliothèque » éteint au départ (`Couple::libraryA/B`) ; réservé aux couples
  de deux PRO (ou Duo). Le conjoint voit titre, statut, avancement, « Prêté à » ; jamais les notes.
- Un même livre une seule fois : même ISBN, ou même titre et auteur. **Piège trouvé à l'écran** : un exemplaire trouvé
  par recherche a un ISBN, l'autre saisi à la main non ; grouper par ISBN seul les séparait. Regroupement par
  union (ISBN ou titre + auteur sans accents) ; deux auteurs différents restent deux livres.
- « À lire ensemble » (`Book::togetherAt`), posé par l'un ou l'autre sur tous les exemplaires.
- Migration `Version20261209205332` (`book.together_at`, `couple.library_a/b`).
- Tests : `tests/Livres/CoupleLibraryTest.php` (4). Vérifié dans le navigateur avec le couple d'essai local
  (Esther et Samuel) : partage, regroupement, « À lire ensemble », au format téléphone.

## 10/12/2026 — Mes livres, lot B : sa propre photo comme couverture — déployé

Demande du fondateur : remplacer une couverture introuvable par une photo du livre ou une image trouvée sur internet.
Premier des lots proposés le 10/12 (ordre décidé : B, C bibliothèque du couple, D0 page de suivi du Partenaire de
Redevabilité sans compte, D lectures pour le Partenaire de Redevabilité, E1 lectures pour l'accompagnateur, A scan du
code-barres et ajout de plusieurs livres dans la PWA, E2 bibliothèque partagée de l'organisation). Décisions : couple
éteint au départ ; le couple est réservé à deux PRO (ou Duo) ; limite `book_lookup` gardée à 60 par heure.
- Page « Changer la couverture » : bloc « Votre propre photo » en haut, puis « Ou une couverture d'Open Library ».
  Le bouton « Utiliser cette image » n'apparaît qu'une fois l'image choisie (petit script en ligne, permis par la CSP).
- `CoverStore::saveUpload` (GD, présent en local et sur le serveur avec exif) : remise à l'endroit, 600 px, fond blanc,
  JPEG ≤ 400 Ko ; les données cachées de la photo (lieu…) disparaissent. Route `app_livres_cover_upload`.
- Tests : `ReadingToolsTest::testOwnPhotoOrImageCanBecomeTheCover`, `testPhonePhotoIsTurnedUprightAndLosesItsHiddenData`.
- Vérifié dans le navigateur (téléphone 375 px) : choix d'une image, envoi, couverture affichée sur la fiche.
- Pièges : sur iPhone, Safari transforme d'habitude les photos HEIC en JPEG à l'envoi (le champ n'accepte pas HEIC) ;
  à confirmer sur un vrai iPhone. L'application mobile n'a pas l'envoi de photo.

## 10/12/2026 — Barre du haut : plus de débordement sur les écrans moyens — déployé

Le contenu de la barre du haut (logo, six rubriques, pastille, cloche, compte) fait ≈ 1300 px : entre 1024 et 1440 px,
la droite sortait de l'écran (compte et cloche coupés). `templates/base.html.twig` la resserre par étapes, sans retirer
les mots des rubriques : ≤ 1440 px espacements réduits ; ≤ 1240 px icônes des rubriques masquées ; ≤ 1100 px nom
« KIINI SAWA » masqué à côté du logo (le carré KS reste). Mesuré dans le navigateur : aucun débord de 1024 à 1600 px.
Test : `tests/Shared/NavigationTest.php::testTopBarTightensOnSmallerComputerScreens`. Détail : `docs/design.md`.

## 10/12/2026 — « Commencer ici » : une pastille dans la barre du haut au lieu du bandeau — déployé

Le fondateur trouvait le bandeau doré sous le menu (ordinateur) trop intrusif ; il a choisi une petite pastille.
- `templates/base.html.twig` : bandeau `.ks-start-bar` retiré ; pastille `.ks-start-pill` dans `.topnav-user-zone`, avant la
  cloche, sur toutes les pages sauf l'accueil (la carte `#commencer-ici` y suffit). Le menu du téléphone ne change pas.
- **Piège** : la barre du haut est déjà pleine (à 1280 px elle tient au pixel près ; à 1100 px elle déborde déjà, sans la
  pastille). D'où trois formes : « Commencer ici · 1/4 » ≥ 1600 px, « 1/4 » de 1381 à 1599 px, l'icône seule en dessous ;
  `title` et `aria-label` donnent le pas en entier.
- Test : `tests/Dashboard/StartHereTest.php` (pastille présente ailleurs, absente sur l'accueil, plus de bandeau).
- La barre du haut débordait entre 1024 et ~1270 px : corrigé juste après (entrée suivante).

## 10/12/2026 — Mes livres : chercher ou changer la couverture d'un livre — déployé

- Constat du fondateur : « The Let Them Theory » sans couverture. Ajouté avant la mise à jour du 09/12 (13 h 40), la
  couverture vue dans les résultats n'avait pas été gardée, et rien ne permettait d'en chercher une ensuite.
- Sous la couverture d'un livre : « Chercher une couverture » / « Changer ». La page propose les couvertures de chaque
  édition (Open Library, éditeur · année · langue) ; la personne choisit, ou retire la couverture.
- Correction en passant : la couverture gardée depuis les résultats était la petite vignette (environ 40 × 60 px, floue
  sur la page du livre) ; c'est maintenant la taille moyenne.
- Test : `ReadingToolsTest::testABookCoverCanBeFoundOrChangedAfterwards` ; fausse liste d'éditions dans
  `tests/Support/BookApiMock.php`.
- Non résolu : sur l'ordinateur du fondateur, la barre de recherche et « Trier par » de la bibliothèque s'empilent en
  colonne (capture du 10/12) ; pas reproduit ici (fichiers identiques sur le serveur, affichage correct de 1000 à 1440 px).
  Navigateur à demander.

## 09/12/2026 — Mes livres, lot 3 (retour d'Antigravity) — déployé

- « Prêté à… » sur un livre (migration `Version20261209144120` : `book.lent_to`, `book.lent_at`), avec « Il m'a été
  rendu ».
- « En faire une action » et « En faire une action du Plan de Transmission » dans la fiche de fin de lecture : la fiche
  est enregistrée, puis l'action s'ouvre pré-remplie (rien n'est créé sans « Ajouter »).
- « Fiche complète en PDF » d'un livre (`/mes-livres/{id}/fiche.pdf`).
- Piège : Dompdf ne lit pas le WebP ; une couverture WebP est simplement absente du PDF.
- Tests : 3 de plus dans `tests/Livres/ReadingToolsTest.php`.

## 09/12/2026 — Mes livres, lots 1 et 2 (retour d'Antigravity) — déployé

- Lot 1 (page d'un livre) : un seul formulaire pour noter (les formulaires des onglets Notes et Citations sont retirés,
  leurs champs passent sous « Plus ») ; corriger une note ou une citation sur place ; une note « p. 68 » fait avancer la
  page en cours ; le verset lié ouvre la Bible du site (`bible_url()`) ; « Marquer comme lu » à 100 % ; pas de doublon
  à l'ajout (même ISBN, ou même titre et auteur : on ouvre l'existant) ; couverture des résultats Open Library gardée.
- Lot 2 (bibliothèque) : recherche dans titres, auteurs, notes et citations ; notes « Ordre du livre » ; filtres
  cumulables et « Trier par » ; étiquettes devenues « étagères » en pastilles (fiche et ajout) avec `/mes-livres/etageres`
  (renommer, fusionner, supprimer) ; « Prochain à lire » (3 au plus, migration `Version20261209140524`).
- Décisions : onglet « Fiche du livre » gardé ; pas de lien livre → plan sans action. Lot 3 (PDF, « En faire une
  action » depuis la fiche de fin de lecture, « Prêté à… ») : plus tard.
- Pièges : un test existant ajoutait deux fois le même ISBN sous deux titres, refusé désormais (ISBN changé dans le
  test). Les épingles ont la même seconde quand on les pose très vite : ordre alors indifférent entre elles.
- Tests : `tests/Livres/ReadingToolsTest.php` (9).

## 09/12/2026 — Mes livres : « Écrire une note » en haut, notes montrées au choix — déployé

- Demande du fondateur : en ouvrant un livre, pouvoir écrire tout de suite ; les boutons « À lire / En cours / Lu /
  Mis de côté » en tête de page ne servaient pas. Page réorganisée (`templates/livres/show.html.twig`) : bouton
  « Écrire une note » (note ou citation) sous l'en-tête, page en cours sur une ligne, statut déplacé dans « Fiche du
  livre » (`#statut`, rappel + « Changer » en tête), rituel et partage descendus sous les onglets (« Lire et partager »).
  Rien n'est retiré.
- Notes et citations montrées au conjoint et/ou au Partenaire de Redevabilité, livre par livre, seulement si la
  personne le choisit (auparavant : jamais). `Book::notesForCouple` / `notesForPartner` (migration
  `Version20261209135003`), route `app_livres_share_notes`, vue en lecture seule `livres/_shared_notes.html.twig`.
  Piège : la page `/redevabilite/{token}` est ouverte sans connexion ; les notes n'y paraissent que pour un engagement
  actif et si la personne l'a choisi (dit dans le message de confirmation).
- Tests : `tests/Livres/ReadingTrackTest.php` (2 nouveaux).

## 10/12/2026 — Sanctuaire du Couple : L'Autel, Le Jardin, L'Atelier, L'Accueil (4 illustrations) et Rapport croisé — déployé

- **L'Autel** (`CoupleSanctuaryController`, `CoupleSanctuaryService`, `templates/couple/sanctuary/altar.html.twig`) : bouton « Prié aujourd'hui » (`app_couple_intention_pray`), bouton « Exaucé » + **Notre Mur des grâces** (`app_couple_intention_answer` avec mot de reconnaissance et possibilité de remettre en prière), badge « Vécu » sur les parcours de méditation déjà terminés. Zéro migration SQL.
- **Le Jardin des défis** (`templates/couple/sanctuary/challenges.html.twig`) : tiroir « Nos mots de ce défi » pour relire les mots échangés jour après jour, **L'Herbier de nos défis vécus**, badge « Déjà vécu » sur les tuiles du catalogue.
- **L'Atelier** (`CoupleService::VALUE_IDEAS`, `templates/couple/workshop.html.twig`) : barre d'accès rapide en haut, 6 pastilles d'idées cliquables pour les valeurs, édition complète des projets (titre, détails, avancement, échéance) et badge vert « Accompli » à 100 %.
- **Accueil & Rapport croisé** (`templates/couple/dashboard.html.twig`, `templates/couple/report.html.twig`) : 4 illustrations éditoriales dans `public/images/couple/piece-{autel,jardin,atelier,salon}.jpg` en bandeau sur les cartes des 4 pièces, badge « Revue du mois à faire » aligné sur le 20 du mois + rappel du prochain rendez-vous au Salon, lien cliquable vers les thèmes et bouton « Imprimer / PDF » sur le rapport croisé.
- Tests ajoutés : `CoupleSanctuaryWebTest::testAltarPrayerWallOfGraces`, `CoupleSanctuaryWebTest::testChallengeNotesAndWorkshopPolish`.

## 10/12/2026 — Sanctuaire du Couple › Le Salon : enrichissement UX et continuité — déployé

- `src/Couple/Service/CoupleService.php`, `src/Couple/Controller/CoupleController.php`, `templates/couple/salon.html.twig` (zéro migration SQL) :
  - **Une question pour ce soir** : 18 questions de couple en écriture neutre (`CoupleService::SALON_QUESTIONS`), tirées selon la date et changeables en un clic sans rechargement (Alpine.js).
  - **Mémoire et continuité de la Revue du mois** : rappel de la décision du mois précédent au-dessus du formulaire, affichage de la personne qui a complété en dernier (`_updatedBy`), champ « Notre prochain moment au Salon » (`nextDate`), journal complet des revues passées repliable en accordéon par mois, et case « Déposer aussi nos sujets de prière sur notre Autel » (crée l'intention sans doublon).
  - **Rituels de couple vivants** : bouton discret « Vécu » qui note `livedAt` (dernière fois vécue), et pastilles d'idées cliquables en 1 clic quand la liste est vide (`CoupleService::RITUAL_IDEAS`).
  - **Hiérarchie et finitions** : barre d'accès rapide en haut, remontée automatique de la Revue du mois en tête à partir du 20 si pas encore enregistrée, bouton « Notre bibliothèque » aligné dans l'en-tête de « Nous lisons », engagement des thèmes affiché en phrase posée avec lien discret « Modifier ».
- Tests ajoutés : `CoupleTest::testSalonEnhancements`.

## 09/12/2026 — Passe linguistique approfondie (« Mieux et plus grand » et « Choix et engagement ») — déployé

- Relecture intégrale (titres, corps, puces, commentaires/notes de l'orateur, schémas, quiz, exercices, manuels, guides et descriptions) de tous les supports créés pour **« Mieux et plus grand »** et **« Choix et engagement »** :
  - `web/content/academie/mieux-et-plus-grand.yaml` : corrections de fond (métaphores cassées *sortir d'un plafond*, *foulées aux pieds*, *bâtir un impact*, *changer de dépendance*, *renouveler sa clarté* ; suppression du juridisme *précédent* et de l'anglicisme *intentionnels* ; « le Saint-Esprit » partout hors citations bibliques ; « changer sa méthode / de méthode » ; écriture neutre). Textes mis à jour en local et en production (`app:academie:import --textes`, 6 leçons mises à jour) ; commit `ad05b27` poussé sur `main`.
  - `livre-et-ressources/sources/formation/content_mc_mieux_et_plus_grand.js`, `content_ll_mieux_et_plus_grand.js`, `build_manuel_mieux_et_plus_grand.js`, `build_guide_mieux_et_plus_grand.js`, `content_mc_choix_et_engagement.js`, `build_manuel_choix_et_engagement.js` : suppression des `**` Markdown bruts dans les notes PowerPoint, métaphores cassées, accords au masculin par défaut, espaces insécables, « le Saint-Esprit » et « changer sa méthode ».
- Bibliothèque envoyée sur Hostinger (`envoyer-bibliotheque.sh`, 13 nouveaux fichiers versionnés : `Mieux et plus grand` en `2026-12-09-2`, `Choix et engagement` en `2026-12-09-2` pour le Manuel et `2026-12-09-3` pour Master Class & Guide). 96 tests PHPUnit (1 318 assertions) OK.

## 09/12/2026 — Admin › Marketing : deuxième mois de publications — déployé

- `content/marketing/publications.yaml` : idées 31 à 60 (mois 2). 30 publications Facebook, Instagram, WhatsApp et
  vidéo courte, 4 plans YouTube (sept cercles, saisons, système et volonté, sous pression), 7 carrousels. Sources :
  livre (citations encore inutilisées : comparaison, sept cercles, saisons, trois témoins, colombe et serpent, talent
  enterré, système, action minimale, feedback nourricier, quand le plan échoue…), Académie (Choix et engagement, De la
  productivité à la fécondité, Sous pression : PRO, essai 14 jours), application (Bible gratuite, défis collectifs,
  revue de la semaine, Partenaire de Redevabilité).
- Calendrier : une idée déjà datée ou publiée ne prend plus de jour, le mois 2 s'enchaîne donc sans trou ; la date
  proposée est le lendemain de la dernière publication prévue. Filtre « Mois » et mention « Mois n » dans la liste
  (30 idées par mois, `MarketingLibrary::IDEAS_PER_MONTH`).
- Les citations peuvent venir de « Comment lire ce livre » (`00_COMMENT_LIRE.md`, page publique), plus seulement des
  chapitres.
- Images : espace insécable avant « ? ! : ; » et après « (un « ? » se retrouvait seul sur sa ligne).

## 09/12/2026 — Admin › Marketing : publications pour les réseaux sociaux — déployé

Demande du fondateur : un espace marketing **dans l'administration**, limité à ce qui se publie sur Facebook,
Instagram, WhatsApp, TikTok / Reels / Shorts et YouTube (pas de présentations ni de flyers). Détail :
`docs/modules/marketing.md`.

- Nouveau module `src/Marketing` (entité `MarketingPublication`, migration `Version20261209125717`), pages
  `/admin/marketing` et `/admin/marketing/idee/{id}`, entrée « Marketing (réseaux sociaux) » dans Les contenus.
- Contenu : `content/textes/marketing/message.md` (le message, modifiable dans Textes du site) et
  `content/marketing/publications.yaml` : **30 idées** (un mois), chacune pour Facebook, Instagram, WhatsApp et une
  vidéo courte (30 scripts), 4 plans de vidéo YouTube, 6 carrousels. Sources : livre KIINI (citations mot pour mot),
  application (Boussole 360, Mes livres, couple, Plan de Vie de l'Académie). Tutoiement (brief média).
- Images dessinées dans le navigateur (`assets/js/marketing-cards.js`) : carré, vertical, verset, carrousel ; PNG.
- Liens suivis par réseau et par idée (`{lien}`), lisibles dans Provenance des inscrits.
- Garde-fous testés (`tests/Marketing/MarketingTest.php`) : citations retrouvées dans le livre, versets cités
  conformes à Segond (la vérification a corrigé une vingtaine de majuscules et de coupes), nom du fondateur absent.
- Piège : un verset cité dans un texte doit reprendre la Bible du site, majuscules de début de vers comprises
  (« Mais c'est l'Éternel… ») ; une coupe se marque par « … ».
- Reste ouvert (brief média § 13, décisions du fondateur) : visage ou voix dans les vidéos, noms de séries et
  signature, rythme de validation, pays prioritaires. Lots suivants possibles : parcours de l'Académie, témoignages
  réels (avec accord écrit), idées par saison (Noël, rentrée).

## 09/12/2026 — Mes livres : suivi de lecture et partage (Lots 1 et 2) — déployé

Demande du fondateur (« Lots 1 et 2 ») : mieux présenter Mes livres, suivre sa lecture, et pouvoir dire à un proche
« j'ai commencé tel livre ».
- **Suivi de lecture** : `Book` gagne `pageCount`, `currentPage`, `progressAt` (migration `Version20261209113004`,
  aussi `book_reference.page_count`). « J'en suis à la page… » (`/mes-livres/{id}/page`, `Library::setProgress`) :
  noter une page passe un livre « à lire » ou « mis de côté » en « en cours » ; une page au-delà du livre est refusée ;
  « Lu » met la page à la fin (100 %). Nombre de pages pris dans Open Library / Google Books quand il est connu,
  sinon tapé.
- **Présentation** : étagères sur `/mes-livres` (En cours avec barre d'avancement, puis À lire, Lus, Mis de côté en
  couvertures, 3 par ligne sur téléphone ; la liste filtrée d'avant reste dès qu'un filtre est choisi). Page du livre :
  statut en boutons, carte « J'en suis à la page », bouton « Noter » flottant (hors onglet Notes), la page en cours
  pré-remplie dans les notes et citations. Couvertures et nombre de pages dans les résultats de recherche
  (`/mes-livres/apercu/{coverId}`, vignette Open Library copiée sur le serveur, gardée 30 jours en cache).
- **Lire chaque jour** : `/mes-livres/{id}/rituel` crée un rituel quotidien « Lire « titre » (20 min) » relié au livre
  (`Book::readingHabit`, un seul par livre).
- **Partenaire de Redevabilité** : nouvelle cible `AccountabilityCommitment::TARGET_BOOK` (« BOOK:id »), proposée dans
  le formulaire (groupe « Mes livres ») et depuis la page du livre (`?cible=BOOK:id`). Le partenaire voit titre,
  couverture (s'il est connecté) et avancement (`templates/livres/_shared_progress.html.twig`), jamais les notes.
  Alerte « n'avance pas dans ce livre depuis N jours » (réutilise `alertGoalDays`, date = `progressAt`).
- **Couple, « Nous lisons »** : `Book::sharedWithCouple`, bouton sur la page du livre ; section `#nous-lisons` du
  Salon (livres partagés des deux, « Lu ensemble » si même titre).
- **Mots de début et de fin** : `App\Livres\Service\ReadingNews` (appelé par `Library` au changement de statut) :
  notification dans l'application au conjoint (type `COUPLE_SANCTUARY`, coupable dans ses préférences) et au
  partenaire qui a un compte (`ACCOUNTABILITY`) ; court e-mail au partenaire sans compte
  (`livres/email/news.html.twig`, ajouté au catalogue d'Admin › E-mails, lien « ne plus recevoir »). Une seule fois
  par livre et par événement (clé anti-doublon).
- Décisions prises par défaut (le fondateur n'a pas tranché) : « Mes livres » reste dans le menu du compte ; voir un
  livre partagé ne demande pas PRO au Partenaire de Redevabilité (le conjoint, lui, est dans l'espace couple, qui
  demande déjà PRO aux deux) ; mots sobres et arrêtables.
- API mobile : `pageCount`, `currentPage`, `progressPercent` ajoutés au livre (rien de retiré).
- Tests : `tests/Livres/ReadingTrackTest.php` (6), `BookApiMock` (pages et couverture). Suite complète : 831 tests.
- Piège : Open Library donne parfois la couverture d'une autre édition (traduction) dans les résultats de recherche ;
  le livre choisi garde la couverture de son ISBN.
- Reste : groupes de lecture d'organisation (plus tard) ; écrans mobiles pour la page et le partage.

## 09/12/2026 — Nouveau parcours « Mieux et plus grand » (Académie + Bibliothèque) — déployé et envoyé en production

Demande du fondateur : développer un parcours complet à partir de son texte « Better and Greater — Mieux et plus grand » (sans mention de l'année 2025 ni du détail personnel, parcours intemporel).
- **Parcours Académie** (`web/content/academie/mieux-et-plus-grand.yaml`) : 2 modules, 7 leçons (≈ 50 min), 5 schémas déclaratifs (`mieux-plafond-vision`, `mieux-fendre-marcher`, `mieux-vitesse-echelle`, `mieux-quatre-horizons`, `mieux-boucle-progres`), 7 quiz, encadrés `:::mediter`/`:::retenir`/`:::avous`, 7 exercices reliés aux vrais plans (`JOURNAL`, `VIE`, `DEVELOPPEMENT`, `CROISSANCE`, `RITUEL`, `TRANSMISSION`), versets exacts Louis Segond 1910 (`content/bible/lsg/`). Importé en brouillon en local (`app:academie:import`), 96 tests PHPUnit (`tests/Academie` + `DesignRulesTest` + `LexiconTest`) OK (1318 assertions).
- **Illustrations** (`web/content/academie/mieux-et-plus-grand/` et `sources/formation/img-mieux-et-plus-grand/`) : 5 peintures éditoriales aux couleurs du livre KIINI (`horizons`, `arche`, `marcher-eaux`, `elan-esprit`, `quatre-horizons`) + couverture `cover.png` (1200 × 1800 px, vérifiée visuellement).
- **Supports Bibliothèque** (`livre-et-ressources/bibliotheque/Mieux et plus grand/`, datés `2026-12-09`, avec `.description.txt` et script `outils-mac/build_mieux_et_plus_grand.sh`) :
  - `1 Livre/` : `Couverture_2026-12-09.png`, `Livret_2026-12-09.docx` et `.pdf`
  - `2 Lunch & Learn/` : `Lunch_and_Learn_2026-12-09.pptx` (15 diapositives, 58 min, 2 ateliers)
  - `3 Master Class/` : `Master_Class_2026-12-09.pptx` (42 diapositives, 5 h 18 hors pauses, 5,3 min/diapo en moyenne hors ateliers, 4 ateliers, notes détaillées)
  - `5 Manuel de l'apprenant/` : `Manuel_de_l_apprenant_2026-12-09.docx` et `.pdf`
  - `6 Guide de l'animateur/` : `Guide_de_l_animateur_2026-12-09.docx` et `.pdf`
- **Choix et engagement** : Master Class étoffée en `Master_Class_2026-12-09-2.pptx` (38 diapositives, 5 h 04 hors pauses, 5,6 min/diapo en moyenne hors ateliers, notes détaillées) et `Guide_de_l_animateur_2026-12-09-2.docx` / `.pdf` (envoyés par `envoyer-bibliotheque.sh` sans écraser la version précédente).
- **Mise en ligne** : bibliothèque envoyée (`envoyer-bibliotheque.sh`, 15 fichiers pour *Mieux et plus grand* + 3 fichiers v2 pour *Choix et engagement*), site déployé (`envoyer-hostinger.sh`) et parcours chargé en brouillon en production (`app:academie:import`, à relire et publier dans Admin › Académie). Accueil `https://kiinisawa.com/` → 200 OK, 0 erreur dans `var/log/prod-2026-12-09.log`.

## 09/12/2026 — Bibliothèque : supports complets « Choix et engagement » — envoyé en production

Demande du fondateur : produire les ressources manquantes de la bibliothèque en commençant par le dernier parcours thématique (« Choix et engagement »), avec autorisation de créer des illustrations.
- **Sources** : `sources/formation/parcours-choix-et-engagement.json` (converti depuis `web/content/academie/choix-et-engagement.yaml` + les 6 schémas exacts `choix-trois-puissances`, `choix-graine-recolte`, `motivation-vs-engagement`, `sentimental-vs-finisseur`, `cycle-engagement`, `trois-cles-finisseur`), `livret_choix_et_engagement.js`, `content_ll_choix_et_engagement.js`, `content_mc_choix_et_engagement.js`, `build_manuel_choix_et_engagement.js`, `build_guide_choix_et_engagement.js`, `outils-mac/apply_theme_kiini.js`, `outils-mac/build_choix_et_engagement.sh`.
- **Illustrations** (`sources/formation/img-choix-et-engagement/`) : 5 peintures éditoriales aux couleurs du livre KIINI (`carrefour`, `pierre-lac`, `seuil`, `montee`, `sommet-partage`) et couverture `cover.png` (1200 × 1800 px, relue visuellement et ajustée sur deux lignes pour le sous-titre).
- **Livrables rangés dans `livre-et-ressources/bibliotheque/Choix et engagement/`** (chacun avec son `.description.txt`, datés `2026-12-09`) :
  - `1 Livre/` : `Couverture_2026-12-09.png`, `Livret_2026-12-09.docx` et `.pdf` (export Word)
  - `2 Lunch & Learn/` : `Lunch_and_Learn_2026-12-09.pptx` (17 diapositives, 59,5 min, 2 ateliers)
  - `3 Master Class/` : `Master_Class_2026-12-09.pptx` (29 diapositives, 5 h 55 hors pauses, 4 ateliers)
  - `5 Manuel de l'apprenant/` : `Manuel_de_l_apprenant_2026-12-09.docx` et `.pdf` (export Word)
  - `6 Guide de l'animateur/` : `Guide_de_l_animateur_2026-12-09.docx` et `.pdf` (export Word, sommaire à jour)
  - `4 Formation/` et `7 Coaching/` laissés vides comme pour les deux autres parcours thématiques.
- **Relecture & envoi** : relecture linguistique complète (21 corrections : grammaire, calques, « Ce avec quoi vous repartez », écriture neutre, régénération complète + ré-export PDF du Manuel et du Guide). Envoyé sur Hostinger par `bash bin/ops/envoyer-bibliotheque.sh` (15 fichiers vérifiés par SSH dans `var/bibliotheque/Choix et engagement/`).

## 09/12/2026 — Parcours d'un nouveau membre : « Commencer ici » — déployé
Retour reçu par le fondateur : un nouveau membre s'est dit perdu jusqu'à la lettre d'Arlais, qui lui disait par quoi
commencer. Parcours refait (inscription, code, 4 étapes de bienvenue, accueil) : tout marche, mais l'accueil proposait
huit portes d'entrée, dont deux « pour commencer » vers deux endroits différents. Accord : « Oui, fais 1 à 4 ».
1. **Accueil** : tant que les premiers pas ne sont pas faits, la carte « Ma prochaine étape » passe avant « Bonjour » et
   s'annonce par un badge « Commencer ici » (`startFirst`, `#commencer-ici`).
2. **Un seul chemin** : la carte « Vos fondations sont posées » n'a plus de bouton principal vers « Par où commencer ? » ;
   elle renvoie à « Commencer ici », juste en dessous (la page de choix reste dans La Méthode).
3. **Menu** : « Commencer ici » en premier dans le menu du téléphone ; sur ordinateur, bandeau sous le menu sur les autres
   pages (`start_here()`, `src/Dashboard/Twig/StartHereExtension.php`). Disparaît quand les premiers pas sont faits.
4. Bienvenue, dernière étape : « ← Retour » ne se coupe plus en deux lignes.
- Textes modifiables : `accueil.commencer_ici`, `accueil.bravo.suite`, `menu.commencer_ici`, `menu.commencer_ici.aller`.
- À faire par le fondateur s'il le souhaite (Admin › E-mails) : bouton de la lettre de bienvenue « Poser mes fondations »
  → « Commencer ici ».
- Piège : `tests/Dashboard` lancé seul échoue si des parcours de test sont restés publiés dans la base de test (la suite
  complète les repasse en brouillon d'abord, `PlanRubricsTest`).
- Test : `tests/Dashboard/StartHereTest.php` (+ `RegistrationTest`, `NextStepTest`).

## 09/12/2026 — Tour sur téléphone : quatre pages et les liens de retour — déployé
Tour de 46 pages à 375 px (accord : « Les 4 et les retours »).
- **Mon profil** : les champs dépassaient (largeur propre de la case de date) → `minmax(0, 1fr)`, champs `width: 100%`.
- **Mes plans** : le bouton « Prochaine étape » ne passait pas à la ligne (`.pc__next`) ; il écrivait « but de dieu »
  (`|lower`) → seule la première lettre passe en minuscule.
- **Agenda** : sur téléphone, ouverture sur la vue **Jour** (mois et semaine trop serrés, toujours accessibles) ;
  flèches de 44 px avec un nom (« Période précédente / suivante ») ; marges de la vue Jour (classes Tailwind `p-5`, `p-6`
  absentes du CSS construit : ne pas compter dessus dans l'agenda).
- **Aperçus à imprimer** (5 plans, `visualize.html.twig`) : titre réduit, en-tête empilé, barre de boutons sur deux lignes.
- **Liens de retour** : zone à toucher de 44 px (`.ks-header__back` dans `app.css`, `.back-btn`, `.cs-room-head__back`).
- Pas touché : pages longues (La Méthode, Plan d'Intendance, parcours de 90 jours, couple), boutons d'icônes de
  l'Atelier du couple (27 px).
- Test : `tests/Shared/PhoneLayoutTest.php`.

## 09/12/2026 — Mes livres : le bon éditeur, et la couverture, pour un livre choisi — déployé
La recherche Open Library mêle les éditeurs de toutes les éditions (« ΔΙΟΠΤΡΑ » pour The Let Them Theory).
- Liste des résultats : premier éditeur en lettres latines (`BookLookup::publisher`).
- Livre choisi (champ caché `choisi`) : `LivresController::create` lit la fiche de son ISBN (`byIsbn`, gardée en base)
  et prend son éditeur ; la couverture suit (BookReference). Une saisie à la main garde l'éditeur tapé.
- Test : `testChosenResultTakesThePublisherOfItsIsbn`.

## 09/12/2026 — Mes livres : la recherche par titre ne trouvait rien en ligne — déployé (vérifié par le fondateur : le livre est trouvé)
Signalé par le fondateur (« The Let Them Theory »). Constats :
- Google Books répond 429 à toute demande sans clé (quota nul), du serveur comme d'ici.
- Open Library trouve le livre, depuis le serveur en ligne de commande. Sur le site lui-même (LiteSpeed), la cause exacte
  n'a pas pu être vue : `BookLookup::getJson` avalait toute erreur au niveau « info », jamais écrit dans le journal de
  production (fingers_crossed au niveau error). D'où « Aucun livre trouvé » sans trace.
Corrections (`src/Livres/Service/BookLookup.php`) :
- recherche par titre : Open Library d'abord, Google Books ensuite ;
- `send()` : si le client HTTP du site échoue avant toute réponse, nouvel essai avec `NativeHttpClient` ;
- une base injoignable est maintenant écrite au niveau error (hôte et message, jamais la personne).
À faire après déploiement : refaire la recherche ; si elle échoue encore, lire `var/log/prod-AAAA-MM-JJ.log`.
Test : `LivresControllerTest::testSearchAsksOpenLibraryFirst`.

## 09/12/2026 — Cinq retouches de design (« 1 à 5 ») — déployé
- **Mon profil** : un seul formulaire « Mes informations » (`#mes-informations`) avec date de naissance et « Vous êtes »,
  un seul bouton. `ProfileController::updateInfo` enregistre aussi la date (mêmes contrôles) et le genre. Les adresses
  `/profil/date-de-naissance` et `/profil/vous-etes` restent (encadrés de l'accueil).
- **Inscription** : deux groupes, « Votre compte » et « Vous » (`fieldset.auth-group`) ; libellés par `t()`.
- **Académie, ordinateur** : dans un parcours, le lien de retour et la ligne de stations sont masqués (la colonne les
  montre) ; ils restent sur téléphone et dans l'aperçu du studio (`body:has(#ks-top-nav .sp-outline)`).
- **Catalogue** : « Mes parcours en cours » remplacé par un rappel « Reprendre… » vers Mes parcours.
- **Membres d'une organisation, téléphone** : une fiche par membre (`data-label` sur chaque case).
- Couleur en dur `#EAD49A` (parcours terminé) remplacée.

## 09/12/2026 — L'Académie, un espace à part avec un mode leçon — déployé
Accord du fondateur : « A à E OK ».
- Cadre `templates/academie/_layout.html.twig` ; nouvelle page **Mes parcours** (`/academie/mes-parcours`) ; le
  catalogue garde son adresse `/academie`. Mode leçon : sommaire du parcours dans la colonne, couleur du plan.
- `src/Academie/Service/AcademyNavigation.php`, `Twig/AcademyNavigationExtension.php` ; cadre commun étendu
  (`outline`, `progress`, `back`, `icon`, `bottom`, `accent`).
- Nettoyage : « Sanctuaire du Couple » et l'aperçu du studio par `t()`, durée de la leçon par `t()`, couleur `#fff` remplacée.
- Tests : `tests/Academie/AcademySpaceTest.php` ; `AcademyMemberTest` vérifie le cadre au lieu du menu du site.
- Rien n'est retiré (notes, rythme, pratique, métro, gratuit / PRO) ; studio et application mobile inchangés.

## 09/12/2026 — Pays de résidence : liste à l'inscription et dans le profil — déployé
Accord du fondateur : « Liste de pays dans le profil, et à l'inscription » (la nationalité n'est pas demandée).
- `CountryList`, `CountryExtension`, `_country_select.html.twig` ; inscription : pays obligatoire, dans la liste ;
  profil : liste, ancien texte libre gardé. `CurrencyResolver` reconnaît les noms de la liste.
- Politique de confidentialité **v8** (`confidentialite_v8.md`) : ligne « Pays de résidence ».
- Tests : `tests/Compte/CountryTest.php` ; les tests qui créent un compte envoient `country`.
- **Reste** : liste de pays dans l'application mobile ; comptes existants sans pays : rien ne leur est demandé.

## 09/12/2026 — « Vous êtes : une femme / un homme » et prénom de la femme en premier dans le couple — déployé
Accord du fondateur : « Ajouter la question » (revient sur la décision du 24/11/2026 de ne pas la poser).
- Question obligatoire à l'inscription, modifiable dans le profil, encadré unique sur l'accueil pour les comptes existants
  (après celui de la date de naissance). Migration `Version20261209052114` (`genderPromptDismissedAt`).
- Couple : `Couple::shownInOrder()`. Mobile : champs `gender` / `askGender` (l'application ne les affiche pas encore).
- Politique de confidentialité **v7** (`content/textes/legal/confidentialite_v7.md`) : ligne du tableau et section
  « Femme ou homme ».
- Tests : `tests/Compte/GenderTest.php` ; les 13 tests qui créent un compte par le formulaire envoient `gender`.
- Piège : les comptes existants ne sont pas remplis par l'IA (pas d'accès à la base de production) : chacun répond.
- **Reste** : afficher la question dans l'application mobile.

## 09/12/2026 — Espace organisation : un espace à part, découpé en pièces — déployé
Accord du fondateur : « A à E OK » (le logo de l'organisation, F, n'est pas retenu).
- **Cadre** : `templates/organisation/_layout.html.twig` sur le cadre commun `templates/shared/space/_nav.html.twig`
  (réutilisable, prévu ensuite pour l'Académie, accord du fondateur le 09/12/2026).
- **Pièces** (une page chacune, selon le rôle) : Accueil (`dashboard.html.twig`, avec « À regarder » : membres pas
  démarrés / inactifs cette semaine), Membres (`members`), Inviter (`invite`), Places et paiements (`seats`), Ma place
  (`me`). Routes GET ajoutées dans `OrganisationController` ; les POST ramènent à leur pièce. Aucune fonction retirée.
- **Indications vivantes** : `src/Organisation/Service/OrganisationNavigation.php` + `Twig/OrganisationNavigationExtension`.
- **Nettoyage** : textes par `t('organisation.…')`, plus de couleur en dur (#DCFCE7, #166534, #fff), deux messages
  rendus neutres (« confié(e) », « retiré(e) »).
- Tests : `OrganisationTest::testOrganisationSpaceHasItsOwnFrameAndRoomsByRole` ; deux tests lisent désormais le jeton
  dans la bonne pièce. Docs : `docs/modules/organisation.md`, `docs/design.md`.
- Piège : `start.html.twig` (pas encore d'organisation) garde le menu du site, c'est voulu.

## 09/12/2026 — Espace couple : couleurs rapprochées du reste du site — déployé

Remarque du fondateur : les couleurs de l'espace couple semblent différentes du reste. Proposition validée « A, B, C OK » :
- **A.** Fond du site (halos crème et rosés retirés de `couple/_layout.html.twig`) ; la touche crème et or reste dans la colonne.
- **B.** Terre cuite gardée pour le bouton principal, la pièce active, les indications « à vous », la colonne, la flamme,
  les avatars et les plaques des pièces. Vert du site (`--primary`) pour les liens, « Modifier… », les petites étiquettes
  au-dessus des titres, les icônes de titres, les petits boutons de choix (mots, étapes) et le focus des champs
  (`_styles`, `dashboard`, `report`, `salon`, `workshop`).
- **C.** Logo KIINI SAWA (`shared/_logo.html.twig`) en bas de la colonne, au-dessus de « Quitter ».

## 09/12/2026 — Académie : tests d'import instables, cause trouvée et corrigée — déployé

Symptôme : la suite complète échouait parfois sur `AcademyImportTest` (« un brouillon jamais publié peut être remplacé »)
ou `SousPressionCourseTest` (2 images au lieu de 1), jamais quand on les relançait seuls.
- **Cause** : les images d'un parcours sont rangées par numéro de parcours (`var/academie-images/<numéro>/`). Ce dossier
  était partagé par le site local et les tests, et un parcours supprimé autrement que par le bouton du studio laissait ses
  images. La base de test ayant été recréée, ses numéros repartaient de 1 : un nouveau parcours tombait sur un dossier
  orphelin (133 dossiers, jusqu'au numéro 4500+) et « héritait » d'images qui n'étaient pas les siennes.
- **Correction** : `Academie/EventListener/CourseImagesListener` (images effacées à toute suppression d'un parcours ;
  dossier vidé à la création d'un parcours) ; paramètre `app.academie_images_dir`, dossier propre aux tests
  (`var/test/academie-images`). En production, protège d'une base restaurée qui reprendrait des numéros.
- Test : `tests/Academie/CourseImagesFolderTest.php` (échoue sans le correctif, passe avec ; `tests/Academie` 3 fois de
  suite OK). Piège : MySQL 8 garde en cache le prochain numéro (`information_schema`) ; le test le lit à jour.
- Les dossiers orphelins de `var/academie-images` (sur cet ordinateur) n'ont pas été supprimés : ils ne gênent plus.

## 09/12/2026 — Espace couple : colonne de gauche et pièces vivantes — déployé

Sur la refonte d'Antigravity (vérifiée et enregistrée telle quelle, commit 67cffe1), proposition validée « A, B, C OK » ;
couleurs du site gardées (décision du fondateur sur proposition : une pièce de la même maison).
- **A.** Sur ordinateur, menu en colonne à gauche (`couple/_layout.html.twig`, `#ks-top-nav.cn-side`) : photo, prénoms,
  « Ensemble depuis », flamme, pièces avec leur nom entier, « Quitter » en bas. Téléphone inchangé.
- **B.** Indications vivantes : `Couple/Service/CoupleNavigation`, `Couple/Twig/CoupleNavigationExtension`
  (`couple_nav_hints`), codes `couple.cadre.indice.*` ; point sur la barre du bas du téléphone.
- **C.** « Aujourd'hui, à deux » reste en vue (sticky) à côté d'« Entre nous » ; doubles colonnes de l'accueil à partir de
  1140/1240 px (place prise par la colonne) ; « sera prévenu(e) » → `couple.defis.aucun` « nous préviendrons {prenom} ».
- Tests : `CouplePhotoTest::testMenuShowsWhatWaitsInEachRoom` (+ sélecteurs `cn-side`).
- La suite complète échouait parfois sur un test d'import de l'Académie : corrigé le 09/12/2026 (entrée ci-dessus).

## 08/12/2026 — Espace couple (web) : refonte visuelle éditoriale & chaleureuse — enregistré (67cffe1), pas encore déployé

Demande du fondateur : présentation de l'espace couple jugée trop utilitaire ; direction choisie « Éditorial & chaleureux » (papier crème, terre cuite, filets d'or, typographie Playfair mise en valeur, respiration) sur le web (`web/`) d'abord, sans régression fonctionnelle.
- **Système visuel unifié** (`templates/couple/_styles.html.twig`) : en-tête de pièce éditorial (`.cs-room-head`), cartes différenciées (`.cs-card`, `--featured`, `--warm`, `--quiet`), encadrés Parole (`.cs-scripture`), appels au partage (`.cs-callout`), indicateurs de présence à deux (`.cs-who`), souvenirs de livre de bord (`.cs-memory`). Aucune couleur en dur : uniquement les variables de `_design_tokens.html.twig` et `color-mix()`.
- **Cadre & accueil** (`templates/couple/_layout.html.twig`, `dashboard.html.twig`) : toile de fond papier crème réchauffée par des halos subtils, barre du haut translucide au filet fin, couverture « Bienvenue chez vous » encadrée (fermable au clic), en-tête du couple en double colonne éditoriale quand une photo est chargée (portrait encadré + vision en citation), chronique « Entre nous » reliée par un filet vertical, plaques numérotées I à IV pour les quatre pièces, livre de bord en grille de souvenirs, réglages visuellement plus discrets.
- **Toutes les pièces harmonisées** : `sanctuary/altar.html.twig`, `sanctuary/challenges.html.twig`, `sanctuary/_retreat.html.twig`, `workshop.html.twig`, `salon.html.twig`, `report.html.twig` (suppression du rose `#DB2777` hors palette au profit de `var(--couple)`), et écrans d'entrée (`start.html.twig`, `pending.html.twig`, `locked.html.twig`, `join.html.twig`).
- **Piège vérifié** : `DesignSystemTest` attend `main h1.ks-header__title` sur `/couple` — classe conservée sur tous les `<h1>`.
- **Vérification** : `lint:twig templates/couple` (15/15 OK) et PHPUnit (`tests/Couple` + `DesignRulesTest`, `InlineScriptTurboTest`, `LexiconTest`, `DesignSystemTest`) : **36 tests, 590 assertions, OK**.

## 08/12/2026 — Espace couple : un espace à part, avec la photo du couple — déployé

Demande du fondateur : en ouvrant l'espace couple, « un vrai shifting », comme quand on entre dans l'administration,
« même s'il faut charger une photo de couple ». Proposition validée : « A, B, C, D OK, et la ligne de confidentialité OK ».
- **A. Cadre propre** : `templates/couple/_layout.html.twig` remplace le menu du site par la barre du couple (photo ou
  monogrammes, prénoms, pièces, « Quitter l'espace couple ») ; barre du bas à cinq pièces sur téléphone. `base.html.twig` :
  le menu est désormais dans un bloc `app_nav` (rien ne change pour les autres pages).
- **B. « Bienvenue chez vous »** : voile une fois par jour et par appareil, sauté si l'appareil demande moins d'animations.
- **C. Photo du couple** : `Couple::photo`, migration `Version20261208213735` (deux colonnes ajoutées), `CouplePhotos`
  (réenregistrée en WebP sans métadonnées, `var/photos-couple/`), `GET/POST /couple/photo`, limite `couple_photo`.
  Effacée à la fermeture de l'espace et avec le compte d'un conjoint (`AccountDeleter`).
- **D. Toutes les pièces** (accueil, Atelier, Salon, rapport, Autel, Défis) dans ce cadre. Application mobile inchangée.
- **Confidentialité v6** (`content/textes/legal/confidentialite_v6.md`, code `legal.confidentialite_v6`) : ligne du
  tableau, section « La photo du couple », durée de conservation. Au déploiement, la v6 remplace la v5 publiée : si le
  fondateur avait retouché la v5 dans Admin › Textes du site, reporter ses retouches.
- Tests : `tests/Couple/CouplePhotoTest.php` (cadre, photo partagée par les deux seulement, retrait, refus d'un faux
  fichier, effacement à la fermeture et à la suppression du compte), `LegalPagesTest`.
- À savoir : `var/` n'est pas touché par le déploiement (rsync l'exclut) ; comme les preuves de paiement, les photos ne
  sont pas dans la sauvegarde de la base (`sauvegarde.sh` ne copie que la base).
- Déployé le 08/12/2026 (« Oui, déploie ») : migration `Version20261208213735` jouée, accueil 200, `/confidentialite`
  affiche la v6, `/couple` et `/couple/photo` renvoient vers la connexion, pas de journal d'erreurs du jour.

## 08/12/2026 — Espace couple : un vrai espace à deux (refonte) — déployé

Constat du fondateur : l'espace couple est « très plat ». Proposition validée : « A à F OK, avec C2 ».
- **A. Accueil du couple** (`/couple`, `couple/dashboard.html.twig`) : deux monogrammes, prénoms, « ensemble depuis »,
  flamme commune, vision et verset du foyer en grand (ou invitation à l'écrire).
- **B. « Aujourd'hui, à deux »** : la seule action principale de la page (`CoupleHomeService::today`) : confirmer une
  retraite, valider le jour du défi, l'étape de méditation, la revue du mois (dès le 20), commencer un défi ; sinon
  « en attente de {conjoint} » ou « tout est vécu ». Les deux conjoints côte à côte (fait / pas encore).
- **C2. « Entre nous »** : fil des 6 derniers moments (`CoupleHomeService::moments`) et « Un mot pour {conjoint} ».
  Les signaux sont désormais **gardés** : entité `CoupleSignal`, migration `Version20261208211329` (nouvelle table
  seulement), enregistrés par `CoupleSanctuaryService::sendPing` (site et appli). L'API mobile ne change pas.
- **D. Les pièces deviennent des pages** : `/couple/atelier` (vision, verset, valeurs, projets, rêves, souvenirs) et
  `/couple/salon` (thèmes, rituels, revue, décisions passées). Les formulaires postent aux mêmes adresses et reviennent
  sur la bonne page ; les notifications pointent vers `/couple/atelier#reves` et `/couple/salon#revue` ; les anciens
  liens `/couple#…` sont renvoyés par un petit script. « Notre livre de bord » (3 derniers souvenirs) sur l'accueil.
- **E. Visuels** : composants `ks-`, styles communs `couple/_styles.html.twig` (variables seulement : plus de rose en
  dur ni de « × »), formulaires repliés (« Ajouter un projet »…), barres d'avancement, cartes de rêves, souvenirs en
  carnet. Pages « commencer », « en attente » (plus de « il (elle) »), « verrouillé », « invitation » refaites.
  `couple/sanctuary/_home.html.twig` supprimé (remplacé par l'accueil).
- **F.** Textes nouveaux ou déplacés par `t()` (codes `couple.accueil.*`, `couple.aujourdhui.*`, `couple.moment.*`…).
- Rien de supprimé : tous les champs et actions de l'ancienne page sont dans L'Atelier ou Le Salon.
- Tests : `CoupleTest` et `CoupleSanctuaryWebTest` adaptés, plus `testTodayCardFollowsTheChallengeAndTheWordAppearsBetweenUs`
  et le signal retrouvé dans « Entre nous ». Vérifié dans le navigateur local (ordinateur et téléphone) avec deux comptes
  d'essai locaux. Suite complète : 801 OK. Déployé (« Oui, déploie ») : migration jouée, accueil 200, pages couple
  protégées (302 vers la connexion), aucun journal d'erreurs du jour.
- **Pièges** : la date d'un mot laissé dans un défi est approchée (pas d'heure par conjoint : jour validé à deux, sinon
  jour prévu du défi). Au déploiement, la migration crée la table `couple_signal` ; les signaux envoyés avant ne sont
  pas dans le fil.
- Reste possible (non demandé) : montrer « Entre nous » dans l'appli mobile (il faudrait l'ajouter à l'API).

## 08/12/2026 — Politique de confidentialité v5 : les proches invités — déployé

Demande du fondateur : ajouter la ligne sur les adresses des proches invités. Nouveau code `legal.confidentialite_v5`
(`content/textes/legal/confidentialite_v5.md`, copie de la v4 plus : une ligne du tableau, une section « Si vous invitez
un proche » (Partenaire de Redevabilité, conjoint : prénom et e-mail, usage, refus possible, effacement), une durée de
conservation), date « 8 décembre 2026 » (`legal.mise_a_jour_confidentialite_v5`). `LegalController::DOCS`, gabarits
`legal/confidentialite.html.twig` et `legal/_layout.html.twig`. **Piège** : si le fondateur avait retouché la v4 dans
Admin › Textes du site, ses retouches ne passent pas dans la v5 (même règle qu'aux versions précédentes).
Test : `LegalPagesTest`. Suite complète : 800 OK.

## 08/12/2026 — Partenaire de Redevabilité : demande de partage gardée sans compte ; demandes en attente dans l'appli — déployé

Demande du fondateur : « règle les deux limites ».
- **Partage à une adresse sans compte** : nouvelle table `connection_invitation` (entité `Social/Entity/ConnectionInvitation`,
  migration `Version20261208190000`, création seule). `PartnerDirectory::requestConnection` la garde (une par adresse et
  par membre) et envoie « X vous invite à devenir son Partenaire de Redevabilité » (`social/email/connection_invitation.html.twig`,
  e-mail `partner_share_invite`, toujours envoyé, limite `accountability_invite` 3 par jour ; pas d'e-mail si un
  engagement part en même temps). `claimInvitations()` la change en demande ordinaire (Connection en attente +
  notification) à la vérification de l'e-mail (`RegistrationController::verifyEmail`), et à chaque ouverture de
  `/social` et de `GET /api/mobile/v1/partenaires`. La réponse reste la même qu'un compte existe ou non.
- Une demande gardée **compte dans la limite gratuite** de Partenaires, comme une demande en attente à un membre.
- `POST /api/mobile/v1/partenaires/invitation` passe désormais par `PartnerDirectory` (même logique que le site).
- **Appli** : `GET /api/mobile/v1/redevabilite` renvoie `pendingAsPartner` (`respondUrl` : page publique de réponse) ;
  `mobile-v1/app/partenaires/index.tsx` affiche « On vous demande d'être Partenaire de Redevabilité » et ouvre la page.
  Il faut une nouvelle version de l'appli pour le voir.
- **À décider par le fondateur** : la politique de confidentialité ne parle pas des adresses de proches gardées pour
  une invitation (déjà le cas des engagements) ; une ligne serait à ajouter (nouvelle version).
- Tests : `PartnersPageTest::testShareRequestToAnAddressWithoutAccountWaitsForTheSignUp`, `AccountabilityTest`
  (partie appli), `MobileLot5Test` (membre PRO).

## 08/12/2026 — Partenaire de Redevabilité : la demande apparaît dans l'espace de la personne choisie — déployé

Demande du fondateur : « même principe que le couple ». Deux façons d'inviter :
- **Partage des plans** (`Connection`, `PartnerDirectory::requestConnection`) : déjà bon pour qui a un compte (demande
  dans `/social` + notification). Sans compte, rien n'est gardé (le message le dit) : **non changé**, ce serait un
  changement de table (`receiver` obligatoire). L'engagement couvre ce cas.
- **Engagement** (`AccountabilityCommitment`) : la demande en attente n'était visible que par le lien de l'e-mail.
  Maintenant `AccountabilityService::pendingAsPartner` (par compte, ou par adresse e-mail si `partner_user` est vide,
  qu'il rattache alors au compte) ; bloc « On vous demande d'être Partenaire de Redevabilité » sur `/social`, lien vers
  la page de réponse ; notification dans l'application et sur le téléphone à la création (`ACCOUNTABILITY`, sans
  second e-mail, clé « accountability-request-<id> »). L'API mobile n'affiche pas encore ces demandes.
- Test : `AccountabilityTest::testPartnerWithAccountSeesTheRequestInTheirSpace`. Suite complète : 799 OK.

## 08/12/2026 — Espace couple : l'invitation apparaît dans l'espace de la personne invitée — déployé

Constat du fondateur : une invitation couple envoyée, mais la personne ne la voyait pas dans son espace. Cause : on ne
rejoignait que par le lien de l'e-mail ; sa page Couple montrait « Créer notre espace couple » (et la créer l'aurait
empêchée de rejoindre). Correction validée (« Oui, corrige ») :
- `CoupleRepository::findPendingInvitationFor` / `CoupleService::pendingInvitationFor` : invitation en attente adressée
  à son e-mail (pas encore rejointe, d'un autre membre), si elle n'a pas déjà son espace.
- `/couple` affiche alors la page d'invitation (`couple/join.html.twig`, formulaire posté vers `app_couple_join`) ;
  lien « Créer mon propre espace couple » (`/couple?creer=1`) si l'invitation ne la concerne pas.
- À la création, si l'adresse invitée a déjà un compte vérifié : notification dans l'application et sur le téléphone
  (`CONNECTION_REQUEST`, sans second e-mail, clé « couple-invitation <id> »).
- API mobile : code `no_couple` inchangé, mais message « X vous invite… Acceptez l'invitation sur le site » (l'appli
  affiche le message du serveur ; aucune modification de l'appli).
- Les invitations déjà envoyées s'affichent aussi (recherche par e-mail) ; seule la notification ne part pas pour elles.
- Test : `CoupleTest::testInviteeWithAccountSeesTheInvitationInTheirSpace`.

## 08/12/2026 — « Saviez-vous que… » : six nouvelles fonctions ; e-mail « Votre essai PRO est terminé » — déployé

Demande du fondateur : une série « Saviez-vous… » pour les nouveautés et les fonctions peu utilisées ; savoir s'il y a
des e-mails pour les comptes inactifs et à l'approche de la fin d'essai.
- **Constat** : les « Saviez-vous que… » existaient (8 messages, 24/11, `TipSender`). Comptes inactifs : lettres d'Arlais
  « 14 jours » et « 45 jours sans visite » (actives depuis le 04/12), plus de « Saviez-vous » après 60 jours. Essai :
  e-mail J9 (pendant l'essai) et « se termine dans 3 jours » ; **rien quand l'essai se termine**.
- **Fait** : `TipCatalog` + `TipSender::hasUsed` : `bible` (après la Boussole), `intendance`, `agenda`, `livres`,
  `couple`, `installer` (textes `astuce.*` modifiables, cases dans Admin › Réglages de l'application, actives par défaut).
  `ReminderService::trialEnded` : le lendemain de la fin de l'essai, sans abonnement, « Votre essai PRO est terminé »
  (ce qui est gardé, ce qui passe en lecture limitée). E-mail `trial_ended` dans `EmailCatalog` et `EmailRules` (délai
  réglable, coupable, réécrivable) ; même type `TRIAL_ENDING`, reconnu par sa clé « essai-termine ».
- **Pièges** : le message `livres` suppose « Mes livres » en ligne (commits antérieurs au déploiement de la
  Bibliothèque du 08/12, donc normalement déjà en production). Si le fondateur a créé dans l'admin
  un e-mail automatique « Jours après la fin de l'essai », il ferait doublon : en couper un des deux.
- Tests : `TipSenderTest::testRecentFeaturesAreIntroducedToo`, `SubscriptionTest::testTrialEndedEmailTheDayAfterWithoutSubscription`.
- Reste ouvert (proposé, non décidé) : un encart « Saviez-vous que… » dans l'application, sur l'accueil.

## 08/12/2026 — Formation « Sous pression » : livret, deux présentations, manuel et guide — envoyés dans Admin › Bibliothèque

Décision du fondateur : mêmes supports que la productivité (livret, Lunch & Learn 1 h, Master Class « Une journée »,
manuel, guide) ; pas de formation d'une semaine, coaching optionnel (dossiers 4 et 7 vides). Il a autorisé la création
d'illustrations ; la trame proposée a été validée (« Oui, vas-y »). Vouvoiement, aucun verset ajouté, écriture neutre.

- Fichiers datés du 08/12 et descriptions : `livre-et-ressources/bibliotheque/Sous pression/` (livret 47 p. A5,
  Lunch & Learn 16 diapositives et 2 ateliers, Master Class 43 diapositives et 4 ateliers, environ 6 h, manuel 11 p. A4,
  guide 22 p.). Envoyés le 08/12 sur accord du fondateur (`envoyer-bibliotheque.sh`) : les 15 fichiers sont dans
  `var/bibliotheque/Sous pression/` (vérifié par SSH). L'affichage dans l'admin reste à regarder par le fondateur.
- Sources : `content_ll_sous_pression.js`, `content_mc_sous_pression.js`, `livret_sous_pression.js` (réglages lus par
  `build_livret.js` via `CONF=`), `build_manuel_sous_pression.js`, `build_guide_sous_pression.js`,
  `parcours-sous-pression.json`, images dans `img-sous-pression/` ; `outils-mac/build_sous_pression.sh` (présentations)
  et `outils-mac/illustrations_sous_pression.js` (5 illustrations vectorielles : volant, balance, tour, porte, boussole).
- `build_livret.js` modifié (sauvegarde `build_livret.avant-sous-pression.js`) : réglages par `CONF`, schémas du parcours
  convertis automatiquement, images `![…](…)` des leçons, encadré `:::mediter` sans fond ni titre, `keepNext` sur les
  encadrés « À vous ». Le livret productivité déjà livré n'est pas touché ; régénéré, sa mise en page bougerait un peu.
- Piège : des encadrés « méditer » ombrés ont bloqué Word (100 % CPU plus de 10 min). Rendus sans fond, la conversion
  passe en 3 min environ (`keepNext` la ralentit).
- À signaler au fondateur, non corrigé (c'est son texte) : accords au masculin par défaut dans ses leçons et schémas
  repris dans le livret (« seul », « fatigué », « paresseux », « jugé », « Je fais pour être aimé », « Je préfère me
  débrouiller seul ») ; les présentations utilisent des tournures neutres. Les nouvelles illustrations sont des dessins
  vectoriels simples, d'un style différent de ses peintures.
- Ensuite : « Choix et engagement », puis les « Mon Plan de… ».

## 08/12/2026 — Formation « De la productivité à la fécondité » : livret, deux présentations, manuel et guide — envoyés dans Admin › Bibliothèque

Décision du fondateur : supports « au cas par cas ». Pour ce parcours : un livret (rédigé depuis les leçons de
l'Académie), un Lunch & Learn (1 h), une Master Class (1 jour), un manuel de l'apprenant et un guide de l'animateur.
Pas de livre ni de formation d'une semaine ; le coaching de groupe reste optionnel (dossiers « 4 Formation » et
« 7 Coaching » vides). Vouvoiement, aucun verset ajouté. Règle générale : le dossier « 1 Livre » contient le livre
ou un livret ; les trois parcours thématiques ont un livret, les six « Mon Plan de… » utilisent le livre KIINI.

- Fichiers datés du 08/12 et leurs descriptions : `livre-et-ressources/bibliotheque/De la productivité à la fécondité/`
  (livret 61 p. A5, Lunch & Learn 21 diapositives, Master Class 42 diapositives et 4 ateliers, manuel 10 p. A4,
  guide 25 p.). Envoyés le 08/12 sur accord du fondateur (`envoyer-bibliotheque.sh`) : les 15 fichiers sont dans
  `var/bibliotheque/` sur le serveur.
- Sources : `livre-et-ressources/sources/formation/` : `content_ll_productivite.js`, `content_mc_productivite.js`,
  `build_livret.js`, `build_manuel_productivite.js`, `build_guide_productivite.js`, images `img-productivite/`,
  leçons `parcours-productivite.json`. `build_deck.js` a reçu des réglages (`COVER`, `COVER_ALT`, `PRES_TITLE`,
  `ATELIER_LABEL`), une diapositive « photo » et une illustration possible sur les sections ; les présentations du
  livre KIINI sortent identiques. Commandes : `outils-mac/build_prod.sh` et la section ajoutée dans
  `outils-mac/LISEZ-MOI.md`.
- Pièges : dans Word, les encadrés faits de tableaux (surtout avec listes ou tableaux imbriqués) rendent la mise en
  page très lente, voire bloquante : encadrés en paragraphes ombrés à bordure gauche, lignes d'écriture en tabulations
  à points de conduite. Après un arrêt forcé de Word, les fenêtres « mettre à jour les champs » bloquent AppleScript.
- À décider par le fondateur : accords au masculin par défaut dans le texte de ses leçons, repris tels quels dans le
  livret (« productif », « seul devant un écran ») et dans le quiz (« dispersé », « épuisé », « débordé, seul »).
- Mode opératoire pour la suite (décisions, ordre de travail, contrôles, pièges, envoi) :
  `livre-et-ressources/CONSIGNE-FORMATIONS-IA.md`, cité dans `AGENTS.md` et `CONTEXTE_POUR_IA.md`.
- Ensuite : « Sous pression » (fait le 08/12, voir plus haut), puis « Choix et engagement », puis les « Mon Plan de… ».

## 08/12/2026 — Bibliothèque : une description par document (et date d'un fichier envoyé gardée) — déployé

Demande du fondateur : sous chaque document de la Bibliothèque, une courte description (durée ou pages, usage, contenu).
- `Admin/Service/Bibliotheque` : un fichier `<nom de base>.description.txt` à côté du document (sans date, donc valable
  pour toutes les versions), lu par `supports()` et affiché une seule fois par document (PDF et Word d'un même livre :
  une fois), sous sa version en cours ; jamais listé ni mis dans le kit ni téléchargeable. `saveDescription()` n'écrit
  que pour un nom de base qui existe vraiment dans le dossier (le nom venu du formulaire ne construit pas de chemin) ;
  texte vide = description retirée ; 1 000 caractères au plus.
- Écran : « Ajouter / Modifier la description » (formulaire replié, sans JavaScript) sous chaque document en cours ;
  champ « Description (facultatif) » dans « Ajouter une version » ; route `admin_library_description` (POST, CSRF).
- Pourquoi un fichier par document et pas un fichier par thème : l'envoi depuis le Mac n'ajoute que les fichiers
  absents ; ainsi un nouveau document arrive avec sa description, et une description corrigée en ligne n'est jamais
  écrasée. En contrepartie, une correction faite sur le Mac après coup ne part pas : c'est le site qui fait foi.
- Défaut corrigé au passage : un fichier envoyé avec une date dans son nom (`Livre_KIINI_2026-12-20.pdf`) la perdait (le
  nettoyage changeait les tirets en « _ » et ajoutait la date du jour). La date est maintenant gardée.
- Les douze descriptions du Livre KIINI sont écrites dans `livre-et-ressources/bibliotheque/Livre KIINI/*/` et envoyées
  sur le serveur après le déploiement (08/12, sur « Oui, déploie » ; accueil 200, journal d'erreurs vide).
- Tests : `tests/Admin/BibliothequeTest.php` (2 tests ajoutés). Suite complète verte (795) après avoir recréé la base de
  test, qui avait trop grossi (`DosProtectionTest` s'arrêtait).
- Compte d'essai local créé pour vérifier l'écran : `verif-biblio@kiinisawa.local` (base locale seulement).

## 08/12/2026 — Supports du Livre KIINI mis à jour (livre du 08/12), deux présentations, manuel et guide — dans Admin › Bibliothèque

Demande du fondateur : mettre à jour les présentations, construire le manuel de l'apprenant, créer les présentations
manquantes, pour le Livre KIINI d'abord (les parcours suivront). Tout se passe dans `../livre-et-ressources/`, rien
dans `web/`.
- **Mises à jour** (Lunch & Learn, Master Class, Formation, coaching individuel et de groupe) : alignées sur le livre
  du 08/12 (nouvelle Équation du But et ses trois tests, sept cercles, saisons préparation / progression /
  accomplissement / repos, réseau de redevabilité et Partenaire de Redevabilité, sept champs d'intendance, 1 Co 6:19-20,
  « fils d'exhortation »). Versets revérifiés contre `content/bible/lsg`.
- **Nouveaux** : Présentation du livre (≈ 25 min) et Conférence (≈ 1 h, quatre mouvements, sans atelier) ; manuel de
  l'apprenant (Word + PDF, 48 p., ateliers de la Formation avec lignes d'écriture, réutilisable en Master Class) ;
  guide de l'animateur (Word + PDF, 96 p., déroulé minuté et texte de l'orateur des trois formats) ; guide du coach
  individuel régénéré.
- Rangés, datés `_2026-12-08`, dans `bibliotheque/Livre KIINI/` (les deux nouvelles présentations dans « 1 Livre ») et
  copiés dans `formation/` et `coaching/` (anciennes versions dans `_anciennes_versions/`). **Envoyés sur le serveur le
  08/12** (`bin/ops/envoyer-bibliotheque.sh`, accord du fondateur), tailles vérifiées.
- Tout est généré : texte dans `sources/formation/content_*.js`, générateurs `build_*.js`, mode d'emploi Mac dans
  `sources/formation/outils-mac/LISEZ-MOI.md`. Sauvegardes `*.avant-2026-12-08.*` à côté des fichiers modifiés.
- **Reste ouvert** : le PDF du livre figé le 08/12 contient encore les anciens schémas des saisons (Hiver / Semis…),
  des réseaux et de la cascade ; les nouveaux sont dans `illustrations/` (anciens dans `_anciennes_versions/`).
  **Fait le 08/12 avec son accord** : livre refait (même manuscrit figé, 176 pages, schémas pages 78, 102, 146), rangé
  et envoyé comme `Livre_KIINI_2026-12-08-2.pdf/.docx`. Le fichier figé `livre/KIINI_Arlais_NTCHANA_2026-12-08.pdf`
  garde les anciens schémas (non remplacé, sans décision du fondateur) ; la copie
  durable du livre refait est celle de la bibliothèque.

## 08/12/2026 — Admin › Bibliothèque : le livre et le matériel de chaque parcours, avec leurs versions — déployé (commit 045f515)

Demande du fondateur : voir depuis l'administration (pas seulement sur le Mac) le livre KIINI en Word et en PDF, et les
supports (Lunch & Learn, Master Class, Formation, manuel de l'apprenant…), avec leurs versions, et emporter le matériel
d'un parcours pour l'animer hors ligne. Structure validée : un dossier par thème (Livre KIINI, puis un par parcours),
et dans chacun les mêmes 7 dossiers : 1 Livre, 2 Lunch & Learn, 3 Master Class, 4 Formation, 5 Manuel de l'apprenant,
6 Guide de l'animateur, 7 Coaching.

- Sur le Mac : `../livre-et-ressources/bibliotheque/` (10 thèmes, LISEZ-MOI.md). Livre KIINI rempli par copie (livre
  du 17/11 et du 08/12, couverture, présentations et guides de coaching du 17/11) ; les originaux restent en place.
- Sur le site : `var/bibliotheque/` (même arborescence ; var/ n'est pas touché par le déploiement). Pas de base de
  données : le dossier est la seule source. Chaque fichier porte sa date à la fin de son nom ; le plus récent (même nom
  de base, même format) est la « version en cours », les autres restent en historique.
- Pages : `/admin/bibliotheque` (thèmes, création d'un thème avec ses 7 dossiers) et `/admin/bibliotheque/{thème}`
  (fichiers par dossier, téléchargement, envoi d'une nouvelle version datée du jour, « Télécharger le kit » = ZIP des
  versions en cours). Code : `Admin/Service/Bibliotheque.php`, `Admin/Controller/BibliothequeController.php`, gabarits
  `admin/bibliotheque/`. Test : `BibliothequeTest` (racine de test `var/bibliotheque-test`, voir `services.yaml`).
- Sécurité : les noms venus de l'URL ne construisent jamais un chemin, ils sont cherchés parmi les fichiers existants ;
  formats acceptés en liste fermée (pas de .php) ; CSRF sur les deux formulaires ; ROLE_ADMIN.
- Scripts : `bin/ops/envoyer-bibliotheque.sh` (Mac → serveur) et `bin/ops/recuperer-bibliotheque.sh` (serveur → Mac),
  qui ne copient que les fichiers absents : rien n'est jamais effacé ni remplacé.
- Reste : aucun manuel de l'apprenant n'existe encore ; les présentations datent du 17/11 (avant les sept cercles et
  les sept champs) ; les autres thèmes sont vides, à remplir par le fondateur.

## 08/12/2026 — Le livre est figé : version du 08/12/2026, PDF de 176 pages

- Copie figée du manuscrit : `livre-et-ressources/sources/livre/manuscrit-version-2026-12-08.md` (ne plus la modifier).
- PDF et Word mis en page comme la version du 17/11 (même couverture, mêmes figures) :
  `livre-et-ressources/livre/KIINI_Arlais_NTCHANA_2026-12-08.pdf` et `.docx`. Les fichiers du 17/11 sont gardés.
- Repère git `livre-2026-12-08` (étiquette annotée, à pousser avec `git push origin livre-2026-12-08`) : le livre tel
  qu'il est publié sur le site ce jour-là.
- Scripts de fabrication sur Mac : `livre-et-ressources/sources/livre/pdf-mac/` (Word pour la conversion, PDFKit pour
  la table des matières ; les balises d'extrait sont ignorées). Mode d'emploi dans `LISEZ-MOI.md`.

## 08/12/2026 — Test d'intrusion web et mobile (2e) : trois défauts corrigés, bibliothèques à jour — pas encore déployé

- Rapport : `docs/securite/pentest-2026-12-08.md`. Ce qui a changé depuis le 04/12 a été vu en priorité : Mes livres
  (site, API, appli avec caméra), tests de personnalité, Plan d'Intendance. **Aucun accès aux données d'autrui ni à
  Mes livres sans PRO** : 16 tentatives croisées refusées (404), gratuit 403, CSRF refusé.
- Corrigé, avec tests :
  - l'envoi de 20 000 réponses à `/api/mobile/v1/tests/hygiene/reponses` épuisait la mémoire du serveur. Désormais :
    100 réponses au plus, questions lues une seule fois (`MobileTestController::MAX_SELF_ANSWERS`) ;
  - les notes des auto-évaluations sont ramenées entre 1 et 10, site compris (`PersonalityScoreService::onScale` ;
    avant, un rapport pouvait afficher « 139/10 ») ;
  - Mes livres refuse proprement une liste à la place d'un texte, un nombre démesuré et une date impossible
    (`Library::text` / `int`).
- Bibliothèques PHP : correctifs de Symfony 8.1, Twig 3.31.1, ux 3.8, pki-framework et jwt-library (gardée en 4.2.10,
  car la 4.3 ajoute des paquets d'algorithmes faibles). `composer audit` ne signale plus rien. Le dossier par défaut
  des sessions change, sans effet en production (sessions en base).
- Comptes d'essai locaux créés : `pt-a@`, `pt-b@` (PRO d'essai), `pt-free@exemple.test`, base locale seulement.
  Production : lectures passives seulement (TLS 1.2/1.3, en-têtes, réponses sans connexion).
- **Pièges** :
  - `cache:clear` en dev manque de mémoire à 128 Mo, et c'était déjà le cas avant la mise à jour. Utiliser
    `php -d memory_limit=1G` ; le déploiement le fait déjà.
  - La suite complète s'arrête encore sur `DosProtectionTest` (base de test trop grosse, voir § 5 d'`AGENTS.md`).
    Lancée avec `--exclude-filter testRemindersAreProcessedInBatchesWithoutSkippingAnyone`, elle donne 787 tests
    verts.
- À décider (rapport, fin) :
  - borner le téléchargement des couvertures ;
  - plafonds de quantité dans Mes livres ;
  - redirection de `www` vers `kiinisawa.com` (hPanel) ;
  - `TRUSTED_PROXIES` et code administrateur, toujours ouverts depuis le 04/12.

## 08/12/2026 — « Mes livres » : le site et l'API (étape 1), puis l'appli (étape 2) — pas encore déployé

- **Décisions du fondateur** (proposition `livre-et-ressources/propositions/module-mes-livres.md`) : nom « Mes livres » ;
  **réservé à PRO** (fonction `livres` d'`Entitlements`, sans interrupteur gratuit) ; site **et** appli ; accès par le
  **menu du compte** en haut à droite (et « Menu › Mon compte » sur téléphone, exception notée dans `docs/design.md`) ;
  fiche de fin de lecture à trois questions (appris, faire, transmettre).
- Module `src/Livres` (doc : `docs/modules/livres.md`), migration `Version20261208160000` (6 tables nouvelles, rien
  d'existant modifié). Pages `/mes-livres` : bibliothèque (filtres statut, étiquette, plan), ajout par titre ou ISBN
  (Open Library et Google Books, interrogés par le serveur avec le seul numéro ou les mots tapés ; fiches gardées dans
  `book_reference` ; couvertures copiées dans `var/couvertures/`), fiche du livre (Notes, Citations limitées à
  1 000 caractères, Actions, Fiche). Une action est reliée à un des six plans (et à un objectif) et devient un rituel,
  une tâche de l'Agenda ou reste « à faire ». Encadré « Tirées de mes lectures » sur la page de chaque plan.
- API mobile `/api/mobile/v1/livres` (`MobileLivresController`) : liste, objectifs, `isbn/{isbn}`, `recherche`, création,
  détail, PATCH, notes, actions, couverture ; 403 `pro_required` en gratuit. Limite `book_lookup` : 60 recherches/heure.
- Tests : `tests/Livres/`, `tests/Mobile/MobileLivresTest.php` (bases de livres simulées : `tests/Support/BookApiMock.php`,
  branché dans `config/services.yaml` `when@test`). Vérifié aussi à la main en local, avec les vraies bases.
- **Pièges** : `DosProtectionTest::testRemindersAreProcessedInBatchesWithoutSkippingAnyone` manque de mémoire tant que
  la base de test n'est pas recréée (elle a grossi, voir `AGENTS.md` § 5) ; pas lié à ce chantier. Les étoiles « ★ »
  comptent comme des émojis (`DesignRulesTest`) : utiliser l'icône Lucide `star`.
- **Étape 2, l'appli** (`../mobile-v1`, commit `38c6f61` sur `main`, pas de version publiée) : écrans `app/livres`
  (liste, ajout, fiche à quatre onglets), code-barres (`expo-camera`), texte lu sur le téléphone (`expo-text-extractor`,
  chargé seulement s'il est présent : dans Expo Go, saisie à la main). La photo n'est ni envoyée ni rangée dans la
  galerie (elle reste dans le cache de l'appli, vidé par le téléphone). Accès : Menu › Mon compte, icône sur Aujourd'hui
  (PRO). Il faut une nouvelle version construite (dev build ou magasin) pour avoir la caméra et la lecture du texte.
- Reste : essayer la caméra sur un vrai téléphone (non fait : pas d'appareil ici) ; au déploiement, vérifier que le
  serveur peut joindre openlibrary.org et googleapis.com (sinon la saisie à la main reste possible).

## 08/12/2026 — Test « Équilibre de Vie » aligné sur les sept cercles ; la saison est gardée

- **Décision du fondateur : la notion de saison est gardée** dans le livre et sur le site (plus de remise en cause).
- Le test « Équilibre de Vie / Roue de la vie » passe de 8 domaines aux sept cercles du chapitre 10 (dieu, moi,
  famille, amis, societe, travail, ministere). Contenu des rapports : `SelfAssessmentProfiles::EQUILIBRE` (textes repris
  des anciens domaines quand ils existaient ; Société et Ministère écrits à neuf, références LSG vérifiées : Jérémie
  29.7, Matthieu 5.14-16, 1 Pierre 4.10, Marc 10.45). Questions du site : migration `Version20261208150000`
  (remplace les questions EQUILIBRE) et `app:seed:personality`.
- Anciens résultats : gardés tels quels et lus avec `EQUILIBRE_HUIT_DOMAINES` (`equilibreKeysOf`) ; « Mon évolution »
  ne compare que des passations du même questionnaire. Le rapport dit « sept cercles » ou « huit domaines » selon le cas.
- Bug corrigé au passage : les réponses envoyées par l'appli (« equilibre:dieu ») n'étaient pas reconnues (tout à 5).
  Même défaut pour Hygiène de Vie dans l'appli (« hygiene:ID » : aucune réponse comptée, tous les axes à 5), corrigé :
  l'API envoie désormais « hygiene:<catégorie> », et le serveur traduit encore l'ancien « hygiene:<identifiant> »
  (`MobileTestController::submit`). Test : `MobileTestTest::testSelfAssessmentAnswersFromTheAppAreScored`.
- Tests : `ScaleAnswersTest` (sept cercles, réponses de l'appli, ancien résultat). Migration essayée sur la base locale.

## 08/12/2026 — Plan d'Intendance : les sept champs revus par le fondateur (chapitre 18 et site)

- Liste du fondateur, dans son ordre : **Corps** (1 Corinthiens 6:19), **Dons, talents et ressources intellectuelles**,
  **Foyer et enfants**, **Ressources financières et matérielles**, **Temps** (absorbe « Opportunités et accès », avec
  Galates 6:10), **Influence et positions** (« ce qui est à toi »), **Responsabilités confiées** (« ce qui est à
  autrui », Luc 16:12). La phrase d'ouverture perd « Au-delà de tes dons » (extrait `c18-au-dela-de-tes-dons`, clé gardée).
  Sauvegarde : `manuscrit.avant-sept-champs-2026-12-08.md`.
- Site : `Stewardship::DOMAINS` réordonné, clé `CORPS` ajoutée, `OPPORTUNITES` retirée ; clés `SAVOIR`, `FINANCES`
  gardées (seuls les libellés changent). Migration `Version20261208120000` : les éléments `OPPORTUNITES` passent en
  `TEMPS`. Tests `PlanDIntendanceControllerTest` et `MobilePlanTest` mis à jour. L'appli reçoit les libellés par l'API.
- Vérifié en lecture seule : aucune leçon de l'Académie ne cite les anciens noms de champs.

## 08/12/2026 — Les sept cercles de la vie remplacent les « domaines de vie » (chapitre 10)

- Après l'avis de 7 relecteurs (comparé aux 7 domaines du séminaire de 2019 du fondateur), le fondateur a choisi :
  **Dieu, Moi, Famille, Amis, Société, Travail, Ministère**, appelés « les sept cercles ». Phrase à retenir :
  « Dieu au cœur, puis moi, ma famille, mes amis, la société, mon travail, mon ministère : les sept cercles de ma vie. »
- Version B (allégée) : plus de tableau à remplir par domaine. Les cercles servent de contrôle (« lequel est oublié ? »)
  après avoir écrit ses objectifs à partir de la vision ; on garde trois objectifs par saison. Les finances ne sont pas
  un cercle (renvoi au ch. 18). Sauvegarde : `manuscrit.avant-sept-cercles-2026-12-08.md`.
- Rappels adaptés : ch. 10 (Sanctuaire, Plan de Vie, groupes), ch. 18 (extrait `c18-au-dela-de-tes-dons`), ch. 21
  (cascade : « ce que tu dois accomplir pour t'en rapprocher », aussi dans `BookFigures.php`), ch. 23, annexes A et B.
- À suivre : valider les champs d'intendance (5 proposés) ; aligner plus tard le test « Roue de la vie » du site
  (8 domaines, `SeedPersonalityCommand.php`) sur les sept cercles ; décision finale sur la notion de saison.
  Le lot 4 (bdcdead) et ce changement ne sont pas encore déployés.

## 07/12/2026 — Plan de correction du livre (18 points restants), lot 1 : la Bible

- Plan complet dans `livre-et-ressources/sources/livre/plan-corrections-2026-12-07.md` (4 lots : Bible, langue,
  cohérence, structure ; chaque passage entier, proposition, raison). Sauvegarde : `manuscrit.avant-plan-lot1-2026-12-07.md`.
- Lot 1 validé et appliqué : Gédéon et Jonas présentés comme des lectures (ch. 4 et 24, Jonas 1:12 cité) ; « ce disciple,
  que la tradition identifie à Jean » (ch. 1) ; la joie se mesure dans la durée (Jérémie 20:9, ch. 6) ; Psaume 1:2
  (ch. 22) ; Luc 14:33, le prix à payer pour suivre Jésus (ch. 21) ; Matthieu 13:23 remplace 1 Pierre 1:23 (ch. 20).
- Lot 2 validé et appliqué (sauvegarde `manuscrit.avant-plan-lot2-2026-12-07.md`) : « toute ton existence » (début),
  BJ Fogg et James Clear (ch. 22), récit des faux pas au passé (ch. 5), « le Parrain de Deido » (ch. 4).
- Lot 3, points 12 à 15 appliqués (sauvegarde `manuscrit.avant-plan-lot3-2026-12-07.md`) : Joseph, but = Équation du
  ch. 4, sans « appel » (ch. 3) ; Être/Faire/Avoir/Donner (ch. 10, annexe B) ; vision concrète + phrase pour les
  célibataires (ch. 9) ; trios seulement au-delà de six (annexe C). Point 11 (karaté, ch. 4) appliqué à partir du
  récit du fondateur (le président à la télévision, Bruce Lee et Jackie Chan, l'écart imagination/réalité).
- Lot 4 appliqué (sauvegarde `manuscrit.avant-plan-lot4-2026-12-07.md`) : l'intendance compte « sept champs » (ch. 18,
  annexe B, titre du Plan d'Intendance sur le site, test `MethodeControllerTest` mis à jour) ; chaque saison de 3 mois
  a une nature (ch. 11) ; revue de la semaine et rattrapage à lire dès la semaine 2 (annexe A, tableau inchangé).
- À suivre : le fondateur veut réexaminer la notion de saison (impact d'un retrait) et faire chercher par 7 profils
  différents les champs d'intendance et les domaines de vie (5 ou 7, à partir de la Bible ou de la vie).

## 06/12/2026 — Relecture du livre par 9 lecteurs (3 professeurs de français, 3 théologiens, 3 lecteurs cibles)

- Neuf relectures indépendantes (sous-agents), croisées ; seules les remarques faites par plusieurs lecteurs d'un même
  groupe ont été proposées. Le fondateur a validé les lots 1 (Bible) et 2 (langue) : 26 corrections dans le manuscrit
  (sauvegarde `manuscrit.avant-relecture-9-2026-12-06.md`), puis `app:livre:sync`.
- Bible : « Dieu ne reprend pas ce qu'il donne » → « ne revient pas sur son appel » (ch. 3 et 4, Job 1:21) ; Samson
  « a livré le secret de sa consécration (Juges 16:17) » et sa dernière prière de vengeance (Juges 16:28) ; Proverbes
  29:18 replacé dans son sens premier ; Daniel 1:20 cité mot pour mot (« magiciens et astrologues ») ; Genèse 45:7
  (ce que Dieu faisait à travers Joseph) ; Barnabas (le surnom, Actes 11:23, ch. 4 et 13) ; Matthieu 25:26 (« par
  peur et par paresse ») ; Marie, sœur de Moïse et d'Aaron ; Éphésiens 2:10 « écrit aux croyants » ; « Le repos »
  au lieu de « Le sabbat ».
- Langue : « réseau de redevabilité » (2 questions), tu/vous, sujets ambigus (Moïse, Paul), « Plan de Vie »,
  phrase redondante supprimée, Joseph « traverse tout ce livre », etc.
- Aucune de ces phrases dans `BookFigures` ni dans les leçons de l'Académie (vérifié en lecture seule).
- Équation du But de l'auteur gardée telle quelle, suivie d'un « N.B. » écrit par le fondateur (l'Équation n'est pas un
  moule) ; paragraphe « C'est mon appel pour cette saison » retiré (il contredisait l'appel « donnée stable » du ch. 3).
  Moïse « puissant en paroles » (Actes 7:22) : le fondateur garde « appelé avec son handicap » (Exode 4:10).
  Saison 1 : phrase ajoutée après la règle (« écris-les toutes […] mais n'en vis qu'une cette saison »).
  Nombre d'objectifs (ch. 10) : un objectif SMART pour chacun des trois domaines entourés, une intention pour les autres.
  Carte stratégique (ch. 21) : ligne Plan de Transmission ajoutée à l'exemple et à `BookFigures`.
  Application KIINI présentée dès « Comment lire » ; test de personnalité de l'appli nommé (ch. 8) ; l'Organisateur défini
  comme l'agenda (papier, téléphone ou Agenda de l'appli, ch. 22).
  Carnet : page 2 laissée vide au ch. 1 pour la Carte stratégique du ch. 21 (plus de « deux premières pages »).
  En attente, à reprendre avec le fondateur : la semaine 13 de l'annexe A (gardée telle quelle pour l'instant ; la changer
  touche aussi `Methode/Service/Journey.php` et les parcours en cours) ; les deux listes de « sept domaines » (il les trouve confuses) et les deux
  sens de « saison » (le site lie déjà les deux : chaque saison de 3 mois a une nature ; ne pas renommer sans lui).
  Reste ouvert : chantier de cohérence de la méthode (deux listes des sept domaines, double sens de « saison », semaine 13, Organisateur et
  test non présentés, application non présentée, Plan de Transmission absent de l'exemple de Carte stratégique).

## 06/12/2026 — Relecture du livre avec ChatGPT, Parties V à VIII (fin de la relecture)

- 9 corrections validées (sauvegarde `manuscrit.avant-chatgpt-parties5-8-2026-12-06.md`) :
  - ch. 17 : maxime remplacée (le fondateur ne l'aimait pas) : « Ta santé ne s'improvise pas : elle se cultive, jour
    après jour. » Aussi dans `templates/bilan/daily_review.html.twig` ;
  - ch. 18 : le temps, reçu « chaque jour » en quantité égale ; parabole : « l'argent reste celui du maître… et lui en
    rendent compte » (Mt 25:28 : le premier serviteur garde ce qu'il a gagné) ;
  - ch. 19 : « qu'en restera-t-il après toi ? » ;
  - ch. 20 : 1 P 1:23 : « Or une semence est faite pour se multiplier. De la même manière… » ; héritage : « ce que
    deviennent les gens… et ce qu'ils transmettent à leur tour » ;
  - ch. 21 : noms complets « Plan de Développement personnel », « Plan d'Hygiène de vie » (aussi dans `BookFigures.php`) ;
  - ch. 22 : « Ce n'est pas un défaut de foi : c'est la fatigue. » (l'annexe D signale que l'épuisement de la volonté
    est contesté) ;
  - annexe A : « une première version de tes six plans » (aussi dans `templates/methode/journey.html.twig`).
- Refusé : toutes les maximes (« Le meilleur reste à venir », « Ne manque jamais deux fois de suite »…), et deux erreurs
  de lecture de ChatGPT (le troisième serviteur a bien « tout perdu » ; Esther « fut prise », Est 2:8).
- La relecture des huit parties est terminée.

## 06/12/2026 — Relecture du livre avec ChatGPT, Partie IV (chapitre 16)

- 1 correction validée (sauvegarde `manuscrit.avant-chatgpt-partie4-2026-12-06.md`) : après avoir écarté le faux
  « 85 % », « Ce que rapportent en revanche beaucoup de recruteurs et de dirigeants » (plus « Ce qui reste solide »).
  CHAP_16 régénéré. Pas encore déployé (sera mis en ligne avec la Partie V).

## 06/12/2026 — Relecture du livre avec ChatGPT, Partie III (chapitres 13 à 15)

- 6 corrections validées (sauvegarde `manuscrit.avant-chatgpt-partie3-2026-12-06.md`) : « C'est aussi cela, le
  caractère » (la vraie définition suit) ; Samson : « des désirs qu'il ne maîtrisait pas » au lieu d'« une vision
  floue » (la vision au sens du chapitre 3 n'apparaît pas dans le récit) ; « sa force vient de Dieu, pas de lui » ;
  Néhémie 13:25 cité dans le tableau ; le réseau « te protège, te corrige et te fait avancer » ; une même personne peut
  tenir plusieurs rôles, dont celui de Partenaire de Redevabilité. Chapitres 13 à 15 régénérés.

## 06/12/2026 — Relecture du livre avec ChatGPT, Partie II (chapitres 4 à 12)

- ChatGPT propose, Claude donne son avis, le fondateur tranche. 10 corrections retenues (sauvegarde
  `manuscrit.avant-chatgpt-partie2-2026-12-06.md`) : balance interne « t'aide à exercer » (plus « garantit ») ;
  contre-valeur « à la place de tes valeurs » ; Moïse : « **Son handicap** » (choix du fondateur : ni faiblesse, ni
  personnalité) ; demande en mariage « je leur avais demandé leur avis » ; « Cet ordre n'est pas un calendrier : tu peux
  donner dès aujourd'hui » ; horizons **1 à 6 mois / 6 mois à 3 ans / 3 à 10 ans** (aussi dans `BookFigures.php`) ;
  récapitulatif + « ta personnalité » ; 2 Co 13:1 « On peut appliquer ce principe » ; « devient solide » (×2, plus
  « certitude »). Le reste des remarques de ChatGPT est refusé (maximes affaiblies, aucun gain).
- Chapitres 5, 8, 10, 11, 12 régénérés. Puis, après analyse biblique (Exode 4:10-14 ne dit pas que le handicap
  « faisait partie » de l'appel) : titre « Moïse : appelé avec son handicap » et phrase « Dieu ne l'a pas guéri de son
  handicap ; il l'a appelé avec. »

## 06/12/2026 — « Le But de Dieu pour ma vie / ta vie / votre vie » : plus jamais « mon / ton / votre But de Dieu »

- **Décision du fondateur** (relecture du livre avec ChatGPT) : « ton But de Dieu, mon But de Dieu, ça sonne faux ».
  On écrit « le But de Dieu pour ma vie » quand la personne parle, « pour ta vie » (livre) ou « pour votre vie »
  (application) quand on s'adresse à elle. « Le But de Dieu » seul reste le but **commun** à tous les croyants
  (chapitre 3) : ne jamais raccourcir la forme personnelle en « le But de Dieu ».
- **Manuscrit** (hors dépôt, sauvegarde `manuscrit.avant-chatgpt-ouverture-2026-12-06.md`) : toutes les formes
  remplacées, plus 3 corrections de l'ouverture acceptées par le fondateur. Chapitres du site **pas encore régénérés**
  (`app:livre:sync` à la fin de la relecture, partie par partie).
- **Application** : `plan_de_vie/index` et `wizard`, `bilan/monthly_review`, `PlanProgress`, `Journey`,
  `Stewardship` (libellé), `content/academie/parcours-plan-de-vie.yaml`, et les 3 tests qui citaient l'ancien texte.
  Appli mobile : aucune forme possessive (seulement le titre « But de Dieu »), rien à changer.
- **En production** : seule la leçon 36 (« Votre vision ») contient encore « fidèle à ton But de Dieu ». À corriger
  après déploiement : `app:academie:remplacer-phrase tous "fidèle à ton But de Dieu" "fidèle au But de Dieu pour ta vie"
  --lecons --enregistrer`. Aucun texte publié de l'administration (`site_text`) ne contient d'ancienne forme.

## 04/12/2026 — Test d'intrusion web et mobile : aucune faille exploitable

- Rapport : `docs/securite-pentest-2026-12-04.md`.
- Production testée en lecture seule. Code relu en entier. Attaques réelles sur la copie locale. Application mobile relue.
- Aucune correction faite : 4 points ouverts, en attente de l'accord du fondateur.
  - `TRUSTED_PROXIES` derrière le CDN Hostinger, à vérifier.
  - ~~Limite de taille des images en pixels~~ : faite. Au-delà de 30 mégapixels, une image est refusée avant d'être décodée, dans `PaymentProofs` et `AcademyImages`. Test : `tests/Abonnement/ImageBombTest.php`. Déployée le 04/12/2026.
  - CSP encore permissive.
  - Contrôle du code administrateur en production.

## 04/12/2026 — Passation : guides à jour, mobile aligné, consigne de relecture du livre

- **Guides** : `AGENTS.md` § 7 (le livre, source unique : balises d'extraits à garder) et § 8 (ce qui reste ouvert,
  état au 04/12/2026) ; règles de travail en tête de ce journal.
- **Mobile** : l'API ajoute `rubrique.butAttente` (phrase proposée dans la séance « Le But de Dieu ») ;
  `../mobile-v1` l'affiche avec un bouton (commit `876b857` du dépôt `kiini-mobile`, non poussé, pas encore dans une
  version publiée). Le reste de ce qui a été fait le 04/12 ne demandait rien au mobile : textes des leçons rendus par le
  serveur (passages du livre compris), pas de formule ni de phrase d'attente codée en dur dans l'application.
  Le rappel du but d'attente (carte du Plan de Vie, revue du mois) n'existe que sur le site.
- **Relecture du livre par une autre IA** : consigne prête, `../livre-et-ressources/CONSIGNE-RELECTURE-IA.md` (liste de
  propositions plutôt que livre réécrit ; balises `<!-- extrait -->`, versets, Équation du But, termes de la méthode
  intouchables). À l'application des corrections : sauvegarder le manuscrit, appliquer, `app:livre:sync` (il s'arrête si
  une balise a sauté), relancer les tests (`BookFiguresTest` signale les phrases recopiées à reporter).
- **Reste ouvert (non validé par le fondateur)** : 5 phrases des parcours de plan, dans des paragraphes mêlant livre et
  cours, ont gardé l'ancienne version du livre (passe des accords neutres du 03/12) : « es-tu devenu la personne… »
  (Croissance), « Tu n'as pas besoin d'être un expert » (Transmission), « les œuvres pour lesquelles tu as été conçu »,
  « Qui es-tu devenu ? Quel genre de personne ? », « écris un objectif pour les 12 prochains mois » (Plan de Vie).
  Liste à jour : `../livre-et-ressources/accords-neutres-2026-12-03.md` ; même méthode que l'étape 3 (YAML + migration
  sur texte intact).

## 04/12/2026 — But d'attente : proposé au choix, plus jamais pré-rempli

- **Décision du fondateur** (« On suit tes reco ») : la phrase « En attendant de discerner plus clairement le But de
  Dieu pour ma vie… » n'est plus pré-remplie ni affichée à la place du But d'un membre. Elle est **proposée** par un
  bouton « Je ne vois pas encore clair : partir de cette phrase » (assistant étape 1, séance « Le But de Dieu » des
  parcours), que le membre garde ou modifie. Fidèle au livre, chapitre 4 (« La clarté vient en marchant »).
- Nouvelle formulation (« But de Dieu », « soutien et valeur », « qu'Il place sur mon chemin ») :
  `WaitingPurpose::DEFAULT`, migration `Version20261204220000` (texte d'origine seulement). Toujours réglable dans
  Admin › Réglages (« But d'attente proposé »).
- **But d'attente reconnu** à son début (« En attendant de discerner », ou les 4 premiers mots de la phrase réglée) :
  `App\PlanDeVie\Service\WaitingPurpose`, Twig `but_attente()` / `but_attente_phrase()`. Rappel doux sur la carte
  du Plan de Vie et dans la revue du mois (PRO). Les membres qui avaient enregistré l'ancienne phrase pré-remplie sont
  reconnus aussi.
- But vide : « Pas encore écrit » + lien vers l'assistant (Plan de Vie, documents des 5 plans).
- Tests : `tests/PlanDeVie/WaitingPurposeTest.php` ; `UserPlanControllerTest` adapté. Suite : 762 tests OK.

## 04/12/2026 — Le livre, source unique (étape 3) : chantier clos

- **Surveillance** : `tests/Methode/BookFiguresTest.php` (constante `COPIED`) vérifie aussi 5 phrases du livre recopiées
  ailleurs (bilan de saison, feedback, Plan d'Intendance, « De la productivité à la fécondité »), trop courtes pour être
  des extraits nommés : si le livre change, le test dit où reporter la correction. Les schémas interactifs
  (`BookFigures`) l'étaient déjà.
- **Alignement** : trois phrases de « Mon Plan de Vie » reprennent le livre relu (« Quand tu t'y plonges », « ce pour
  quoi tu existes », « sans l'avis des autres ») : YAML + migration `Version20261204210000` (texte intact seulement).
- **Mode d'emploi** (à garder) :
  1. Corriger le livre : modifier le manuscrit, puis `php bin/console app:livre:sync`. Vitrine, assistant, feedback,
     schéma de l'Équation et parcours de plan suivent ; la commande s'arrête si un passage cité disparaît.
  2. Citer un nouveau passage : l'entourer dans le manuscrit de `<!-- extrait: cle -->` / `<!-- /extrait -->`
     (paragraphes entiers, sur leurs propres lignes), synchroniser, puis écrire `[[livre:cle]]` seul sur sa ligne
     dans la leçon (YAML ; dans la base, par migration). Ailleurs : Twig `livre_extrait('cle')`.
  3. Hors du mécanisme, volontairement : textes de l'application au vouvoiement (réécrits, modifiables dans
     Admin › Textes du site), versets bibliques (Segond), passages dans un encadré ou mêlés au texte d'un cours,
     image `fig_equation.png` et ses textes alternatifs (à refaire à la main si la formule change).
- Suite : 759 tests OK.

## 04/12/2026 — Le livre, source unique (étape 2) : les parcours de plan citent le livre

- **38 passages** recopiés mot pour mot dans les 6 parcours de plan (plus l'Équation du But) sont devenus des extraits
  nommés du manuscrit (`<!-- extrait: c04-prends-un-couteau-pour-quoi -->`…, clé = chapitre + premiers mots) et, dans
  les leçons, une ligne `[[livre:cle]]`. Le texte lu par les membres est identique (vérifié leçon par leçon).
- Retenus : paragraphes entiers identiques au manuscrit, hors versets bibliques (Segond), hors encadrés. Les passages
  qui mêlent livre et texte propre au cours restent recopiés. Liste pour le fondateur :
  `../livre-et-ressources/academie-passages-du-livre.md`. Sauvegarde : `manuscrit.avant-extraits-academie-2026-12-04.md`.
- **Rendu** : `BookExcerpts::expand` dans `LessonRenderer` (pages, application mobile, aperçu du studio) et
  `CourseExporter` (PDF, Word). L'export YAML garde la ligne `[[livre:cle]]`.
- **Studio** : bloc « Passage du livre » (`LessonBlocks` type `livre`), aperçu, chapitre, bouton « Reprendre ce texte pour
  l'adapter » (le passage devient un texte avancé, qui ne suit plus le livre).
- **Base** : migration `Version20261204200000`. Elle ne remplace qu'un passage encore intact (paragraphes entiers, mot
  pour mot) ; une leçon retouchée dans le studio garde son texte. En local : 36 renvois sur 39.
- **Garde-fou** : `app:livre:sync` s'arrête si un passage cité par `content/academie/*.yaml` disparaît.
- Tests : `tests/Academie/AcademyBookPassagesTest.php`. Suite : 758 tests OK.
- **À suivre** : étape 3 (chiffres de `BookFigures` et autres phrases).

## 04/12/2026 — Le livre, source unique (étape 1) : l'Équation du But vient du livre

- **Principe** : un passage du manuscrit entouré de `<!-- extrait: cle -->` … `<!-- /extrait -->` devient un extrait
  nommé. `app:livre:sync` les relève dans `content/livre/extraits.json` (texte sans mise en forme) et retire les balises
  des chapitres publiés. Service `App\Methode\Service\BookExcerpts` ; Twig `livre_extrait('cle')`, `livre_equation()` ;
  `[[livre:cle]]` dans les indications des schémas (`BookFigures`).
- **Garde-fou** : la synchronisation s'arrête sans rien écrire si un extrait utilisé (`BookExcerpts::REQUIRED`) manque,
  si une balise est mal fermée ou en double, ou si l'Équation perd [ACTION] / [CHANGEMENT].
- **Étape 1** : extrait `equation-du-but` (chapitre 4). Repris à la vitrine, dans l'assistant du Plan de Vie (formule,
  libellés, exemple, phrase composée en JS via `data-eq-*`), dans le feedback nourricier et dans l'indication du schéma
  « L'Équation du But ». Le livre garde le tutoiement, l'application le vouvoiement autour.
- **Reste manuel** : l'image `fig_equation.png` et ses textes alternatifs (vitrine, assistant) décrivent la formule ;
  à reprendre à la main si elle change. Sauvegarde du manuscrit : `manuscrit.avant-extraits-2026-12-04.md`.
- Tests : `tests/Methode/BookExcerptsTest.php`. Suite : 754 tests OK.
- **À suivre** : étape 2 (cours de l'Académie, directive `[[livre:cle]]` dans `LessonMarkdown`, liste des passages à
  montrer au fondateur avant remplacement), étape 3 (chiffres et autres phrases).

## 04/12/2026 — Paiement Mobile Money : essai complet, et francs CFA obligatoires

- Champ Mobile Money de production vérifié (lecture autorisée par le fondateur, ce seul champ) : les consignes Orange Money sont en place.
- Essai complet en local, avec deux comptes d'essai (`essai-paiement@exemple.test`, `essai-admin@exemple.test` ; mots de passe dans `var/dev-essai-paiement.txt`, non versionné) : déclaration en FCFA avec capture, « Voir la preuve », « Reçu, valider ». PRO a été activé et le reçu KS-2026-00001 émis. Tout a fonctionné.
- Constat : qui voit les prix en euros (pays du profil ou langue du navigateur hors zone CFA) se voyait proposer Orange Money avec un montant en euros. Deux corrections :
  - la page Abonnement affiche « Le paiement par Mobile Money se fait en francs CFA. » avec un bouton « Voir les prix en francs CFA » (textes `abonnement.mobile_money_fcfa` et `abonnement.mobile_money_fcfa_bouton`) ;
  - le serveur refuse une déclaration Mobile Money qui n'est pas en XAF et renvoie vers `/abonnement?devise=XAF`.
- Test : `SubscriptionTest::testManualPaymentValidatedByAdmin`.
- Le paiement en euros reste en attente (décision du fondateur : « non pour l'instant »).

## 04/12/2026 — Lettres d'Arlais : vœu d'anniversaire, phrase PRO ; expéditeur par défaut bonjour@

- Choix du fondateur : « 1A, 2 et 4 OK ».
- Migration `Version20261204180000` :
  - **anniversaire** : le vœu d'Arlais remplace le passage « [À ÉCRIRE… » (Philippiens 1.6, Segond vérifié mot pour mot dans `content/bible/lsg`), et la lettre est activée à partir d'aujourd'hui (pas sur la base `_test`) ;
  - **bienvenue** : la phrase « Le Plan de Vie est gratuit. D'autres outils font partie de l'offre PRO : l'application vous le signale quand vous y arrivez. » est ajoutée après la liste des fonctionnalités.
  - Seuls les textes encore intacts changent. Si le fondateur avait déjà retouché ces lettres dans l'admin, rien ne bouge : il faut alors vérifier dans Admin › E-mails.
- Expéditeur par défaut de l'équipe : `bonjour@` au lieu de `noreply@` (`.env`, `config/services.yaml`, page Admin › E-mails, test). Rien ne change en production, où `.env.prod.local` disait déjà bonjour@.
- Le paiement en euros reste ouvert : le fondateur collera lui-même les coordonnées d'un compte en euros dans Admin › Réglages › Virement bancaire, s'il en a un.

## 04/12/2026 — Livre : passe d'harmonisation (« But », nombres en lettres)

- Validation du fondateur : « A, B, C OK ». Le manuscrit a été sauvegardé avant (`manuscrit.avant-harmonisation-2026-12-04.md`).
- A. Majuscule seulement dans les noms de la méthode, **But de Dieu** et **Équation du But** ; ailleurs « ton but ». 4 majuscules ajoutées (l. 301, 496, 525, 1329) et 5 retirées (l. 1760, 1813, 1837, 1865, 1895).
- B. Nombres en lettres : « Mes trois principes », « Mes trois compétences », « sept heures », « quatre-vingts ans ». Restent en chiffres : versets, tableaux, échelles, heures, minutage des groupes, ainsi que « 90 jours » et « 30 jours », qui sont les durées de la méthode.
- C. Le « & » des noms de section (Dons & Talents…) est gardé : c'est le style de tout le livre et les noms de l'application.
- Application alignée : `BookFigures` (sommeil), Académie (`de-la-productivite-a-la-fecondite.yaml`, `parcours-plan-d-intendance.yaml`), `Stewardship` (« votre but », « mon but ») et le test correspondant.
- Reste avant impression : poser les espaces insécables à la mise en page.

## 04/12/2026 — Admin › Utilisation : ce qui est utilisé, jamais par qui

- Décision du fondateur : mesurer l'usage sans surveiller les personnes. Nouvelle page **Admin › Les chiffres › Utilisation** (`/admin/utilisation`, `Media/Controller/Admin/UsageAdminController`, `templates/media/admin/usage.html.twig`).
- Deux totaux par jour, sans aucun identifiant (migration `Version20261204170000`) :
  - `usage_count(day, section, hits)` : rubriques ouvertes par les membres, et chapitres du livre KIINI (`livre:<slug>`, seulement les vrais chapitres de `BookLibrary::CHAPTERS`). Le comptage est fait par `Media/EventSubscriber/UsageSubscriber`, après l'envoi de la page. Ne sont pas comptés : les administrateurs, les pré-chargements (`Sec-Purpose`, `Purpose`), les cadres Turbo, ce qui n'est pas du HTML et ce qui ne renvoie pas un code 200.
  - `daily_active(day, members)` : +1 à la première visite du jour d'un membre (hors administrateurs), dans `Compte/Security/LastActivitySubscriber`.
- La correspondance entre pages et rubriques est dans `UsageReport::SECTIONS` (préfixes de noms de routes). **Une nouvelle rubrique doit y être ajoutée**, sinon elle n'est pas comptée.
- La page affiche :
  - les membres venus aujourd'hui, sur 7 jours et sur 30 jours, et la fidélité (venus sur 7 jours ÷ venus sur 30 jours), calculés depuis `user.last_active_at` ;
  - une courbe sur 90 jours ;
  - les rubriques et les chapitres sur 30 jours, avec l'évolution par rapport aux 30 jours précédents ;
  - les rubriques ouvertes moins de 10 fois ;
  - les 20 dernières visites (prénom, date) : rien de plus que la date de dernière visite, déjà affichée dans Admin › Utilisateurs.
- Ce qui n'est **pas** fait, volontairement : pas d'historique des connexions par personne, pas de parcours individuel, pas d'outil extérieur. L'entité `UserSession` reste dormante.
- Politique de confidentialité **v4** (`legal.confidentialite_v4`) : nouvelle section « Mesure de l'utilisation » et nouvelle durée de conservation (totaux sans limite).
- Correction au passage : `AcademyAdminController::export` appelait `set_time_limit(120)`, ce qui coupait toute la suite de tests en ligne de commande. L'appel est maintenant réservé aux pages web.
- Tests : `tests/Media/UsageTest.php` (6). La suite complète passe (749).

## 04/12/2026 — Brevo : contact@ validé comme expéditeur

- L'essai de la lettre « Un an » n'arrivait pas : Brevo refusait l'envoi (« the sender you used contact@kiinisawa.com is not valid »). Le site, lui, n'enregistrait aucune erreur, car Brevo accepte d'abord le message et le refuse ensuite ; seul le journal Brevo (Transactionnel › Journaux) le montre.
- Le fondateur a ajouté contact@kiinisawa.com dans Brevo › Expéditeurs (validation par code) : les lettres d'Arlais partent.
- Les lettres d'Arlais envoyées avant la validation (le 04/12 au matin) ont été refusées par Brevo, mais elles figurent quand même dans `email_send`. Le fondateur a choisi de ne pas les renvoyer.
- Le domaine n'est pas entièrement authentifié chez Brevo : le DKIM (brevo1/brevo2) est en place, mais le SPF ne mentionne qu'Hostinger. Toute nouvelle adresse d'expéditeur doit d'abord être validée dans Brevo.

## 04/12/2026 — Paiement manuel : preuve jointe

- Décision du fondateur : paiement manuel par Orange Money (+237 699 44 46 15, au nom de OUNTCHA ; consignes à coller par lui dans Admin › Réglages de l'application, champ Mobile Money), preuve chargée dans le système.
- `Abonnement/Service/PaymentProofs` : capture ou reçu (JPEG, PNG, WebP réenregistrés en WebP ; PDF gardé s'il commence par « %PDF », ouvert en téléchargement), 5 Mo, rangés dans `var/preuves-paiement/<membre>/` (hors du dossier public ; le déploiement exclut `var/`). Colonne `transaction.proof_file` (`Version20261204101107`).
- Déclaration (`/abonnement/declarer`) : preuve **obligatoire en Mobile Money**, facultative sinon ; référence toujours demandée. Admin › Paiements : lien « Voir la preuve » (`admin_payments_proof`, administrateurs seulement).
- Suppression du compte : `AccountDeleter` efface aussi les fichiers. Politique de confidentialité **v3** (`legal.confidentialite_v3`, date « 4 décembre 2026 » propre à cette page) : preuve conservée tant que le compte existe, vue seulement par les administrateurs.
- Tests : `SubscriptionTest` (sans preuve refusé, faux fichier refusé, capture acceptée, preuve visible par l'administrateur seulement, effacée avec le compte). 743 tests OK (suite complète avec `-d memory_limit=-1` : la base de test a grossi).
- Consignes Orange Money écrites par `Version20261204160000` (demande du fondateur, seulement si le champ était vide ; pas sur la base de test). Elles ouvrent le paiement Mobile Money sur `/abonnement`.
- **Reste** : un essai réel de paiement avec preuve ; décision ouverte pour les paiements en euros.

## 04/12/2026 — Essai d'une lettre d'Arlais : même expéditeur que la vraie lettre

- Essai du fondateur : il arrivait de « KIINI SAWA <bonjour@kiinisawa.com> » (adresse générale `MAILER_FROM` du serveur), alors que la vraie lettre part de « Arlais NTCHANA <contact@kiinisawa.com> » (`app.founder_from`, vérifié en production). `testAutomation` prend désormais l'expéditeur de la lettre. Réponses : contact@ dans les deux cas (`mailer.yaml`).
- Adresses en production (lues le 04/12/2026, paramètres seuls) : lettres d'Arlais contact@, autres e-mails bonjour@ (pas noreply@, valeur par défaut du code).

## 04/12/2026 — Admin : voir ce qui part à qui

- Demande du fondateur. **Envois récents** (`/admin/emails/envois`, bouton sur Admin › Réglages › Les e-mails) : les 100 derniers e-mails partis (table `email_send`, gardée 90 jours), avec le nom du membre et un lien vers sa fiche. **Derniers envois** (20) sur la fiche de chaque e-mail automatique. Gabarits `notification/admin/sends.html.twig`, `_sends_table.html.twig`.
- **Avertissement** sur une lettre qui garde « [À ÉCRIRE » (fiche : « ne partira pas… » ; liste : badge « à écrire : ne part pas »).
- **Défaut corrigé** : les lettres d'Arlais (clé `lettre-<id>-…`) n'étaient pas enregistrées dans `email_send` (compteurs « Envoyés » à zéro). `EmailRules::keyForNotification` les rattache à `auto_<id>`. En-tête `X-KS-Lettre` : comme avant, une lettre d'Arlais n'est jamais retenue par la limite d'e-mails par jour. Les lettres déjà parties (une bienvenue, ce matin) restent absentes de l'historique.
- Lecture de production autorisée par le fondateur (04/12/2026, une fois, sans rien modifier) : table `email_automation`, puis un comptage des lettres parties depuis le 03/12 dans `notification` (une bienvenue ; l'anniversaire n'est jamais parti).
- Tests : `FounderLettersTest::testTheAdminSeesWhatWentToWhom`, `EmailControlTest::testTheDailyCapHoldsBackAutomaticEmailsOnly` (complété). 742 tests OK.

## 04/12/2026 — Lettres d'Arlais : relecture « tout doit être vrai »

- Le fondateur a activé les lettres lui-même. **Garde-fou** : `AutomationSender::isDraft()`, une lettre dont l'objet ou le texte contient « [À ÉCRIRE » ne part jamais, même activée (la lettre d'anniversaire attend encore le vœu d'Arlais). Test `testADraftNeverLeavesEvenWhenActivated`.
- `migrations/Version20261204150000.php` (validé « 1 à 6 OK ») remplace six phrases par ce que l'application sait vraiment : 90 jours (« Vous avez suivi le parcours jusqu'au bout »), trois regards (réponses parfois anonymes : « Trois réponses sont arrivées », objet « Trois réponses à votre demande de feedback »), plan de lecture (« Passage après passage »), 45 jours (« sauf si vous revenez sur KIINI SAWA »), anniversaire (« ce pour quoi vous existez »), un an (« bénissez-le aussi pour mon épouse, Laprincesse »). Remplacement de la phrase seule : une lettre retouchée garde le reste.
- **Reste** : le vœu d'anniversaire ; une précision « certaines avec l'offre PRO » dans la bienvenue, proposée, non décidée.

## 04/12/2026 — Lettres d'Arlais corrigées et publiées

- Décision du fondateur : « Corriger les lettres du fondateur ; et publier ». `migrations/Version20261204120000.php` :
  lettre « 30 jours » (« Cela fait maintenant trente jours que vous cochez vos rituels »), lettres « 45 jours » et « Un an » justes aussi pour qui n'a rien écrit (la phrase sur Laprincesse est gardée). Seuls les textes intacts changent.
- **Publication** : la migration active toutes les lettres en pause, sauf celles qui gardent un « [À ÉCRIRE… » (l'anniversaire attend le vœu d'Arlais). L'activation repart du jour du déploiement : rien n'est envoyé pour le passé. Rien n'est activé sur la base de test (suffixe `_test`).
- Test : `FounderLettersTest::testTheLettersSayTheRightThingToEveryone`.
- **Reste** : le vœu de la lettre d'anniversaire, puis l'activer dans Admin › Réglages › Les e-mails.

## 04/12/2026 — Livre, questions ouvertes tranchées

- **Manuscrit** (sauvegarde `manuscrit.avant-marqueurs-2026-12-04.md`) : 9 marqueurs « [HISTOIRE PERSONNELLE] » et le « [À COMPLÉTER] » du ch. 5 supprimés (plus aucun marqueur de travail : prêt pour l'impression sur ce point) ; ch. 4 « le Dr François Tchidje, équipier à Campus pour Christ » ; ch. 17, la seconde citation de 1 Corinthiens 6:19 devient un rappel de l'exergue.
- **Application** : rapport d'auto-évaluation, 3 Jean 2 remplacé par 1 Thessaloniciens 5.23 (`templates/personnalite/assessment/report/self.html.twig`, lectures de `SelfAssessmentProfiles`).

## 04/12/2026 — Livre, langue tranche 3 (chapitre 13 à la fin)

- **Manuscrit** (sauvegarde `manuscrit.avant-langue-t3-2026-12-04.md`) : 9 fautes et typographie (« naziréen », « laquelle », récit du ch. 14 au passé composé avec « marché Sandaga », « À l'Éternel », « six plans », annexe B accordée), une trentaine de corrections de clarté (dont « Corps, âme, esprit : prends soin de l'instrument de ton appel », « ce que je veux voir demeurer », phrases « paresse / sagesse » et « gland » retirées), théologie : David (2 Samuel 11), Daniel 1:17, Proverbes 22:6 comme sagesse et non garantie, Job « intègre et droit » (Job 1:1). Citations : 1 écart sur 102, voulu (« À l'Éternel » accentué, la Segond imprime « A »).
- **Application** : `BookFigures.php` (sommeil), `parcours-plan-d-hygiene.yaml` (sabbat, encadré), `parcours-plan-de-transmission.yaml` et `wizard.html.twig` (phrase d'éternité), commentaire de `PlanDeTransmission`. 739 tests OK.
- **Reste** : questions ouvertes (tranchées le même jour, entrée ci-dessus).

## 04/12/2026 — Livre, langue tranche 2 (chapitres 5 à 12)

- **Manuscrit** (sauvegarde `manuscrit.avant-langue-t2-2026-12-04.md`) : fautes (« héritée », Wilberforce au passé composé, nombres en lettres, « moins que les autres », « d'être venu », « Le peuple d'Israël… lui »), référence Jean 18:10, une quarantaine de corrections de clarté validées (intertitre « Quatre pistes pour repérer ta passion », « Ta valeur vécue », « demandes de conseil », « le Plan de Vie décrit »), Aaron (Exode 4:14-16). Citations : 0 écart sur 100.
- **Application** : `content/academie/parcours-plan-de-vie.yaml` aligné (exemple de l'agenda, encadré valeur vécue, pistes de la passion, question des qualités).
- **Reste** : tranche 3 (chapitres 13 à la fin).

## 03/12/2026 — Livre, langue tranche 1 (début → chapitre 4)

- **Manuscrit** (sauvegarde `manuscrit.avant-langue-t1-2026-12-03.md`) : fautes (« que tu te poseras », phrases de Joseph chez Potiphar et en prison, points doublés après citation, nombres en lettres, « Dons et talents », « Faire confiance à Dieu ») et une trentaine de corrections de clarté validées (intertitre « Le paradoxe du Faire sans l'Être », « cernes d'un arbre », « le disciple que Jésus aimait », « Mettre sa fonction au service du mal », but commun aligné ch. 3 / ch. 4, troisième Romains 11:29 remplacé par un renvoi). Citations : 0 écart sur 100.
- **Application** : question du Sanctuaire alignée dans `content/academie/parcours-plan-de-vie.yaml`.
- **Reste** : tranches 2 (ch. 5 à 12) et 3 (ch. 13 à la fin).

## 03/12/2026 — Livre, famille « International et inclusion »

- **Manuscrit** (sauvegarde `manuscrit.avant-inclusion-2026-12-03.md`) : Débora dans le tableau de l'Équation du But, « Marie, sœur de Moïse » chez les leaders, Priscille et Aquilas / Ruth dans les cinq réseaux ; exemples moins centrés sur un lecteur marié et salarié ; phrase « lectrice / lecteur » dans « Comment lire » et 22 accords neutralisés (liste pour l'auteur : `livre-et-ressources/accords-neutres-2026-12-03.md`) ; « marché Sandaga », « Douala, au Cameroun ».
- **Saisons renommées** (choix de l'auteur, la métaphore agricole ne lui parlait pas) : Préparation, Progression, Accomplissement, Repos. Les clés en base restent `SEMIS`, `CROISSANCE`, `RECOLTE`, `HIVER` (aucune migration) ; libellés dans `Bilan/Service/Seasons.php`, `templates/bilan/season.html.twig`, `templates/academie/schemas/saisons.html.twig`, signal « Préparation (patience) » du bilan ; encadré « L'accomplissement ne vient pas en saison de préparation… » ; figure `assets/images/livre/fig_saisons.png` redessinée (source `livre-et-ressources/sources/livre/figs.py` mise à jour ; rendu fait avec Chrome sans interface et les polices Cambria/Calibri, `rsvg-convert` absent du Mac).
- **Application alignée** : `BookFigures.php` (réseaux, hygiène), Académie (sommeil, Sanctuaire du ch. 17, citation des saisons), test `SeasonAndDailyReviewTest`.
- **Reste** : l'auteur relit la liste des accords avant mise en ligne ; puis corrections de langue (annexe 2 du rapport).

## 03/12/2026 — Livre, famille « Structure »

- **Manuscrit** (sauvegarde `manuscrit.avant-structure-2026-12-03.md`) : « Comment lire » dit que le Plan de Vie est la racine et annonce une rencontre de lancement ; le titre « Partie I. Avant de planifier » passe avant le chapitre 1 (la synchronisation le place en tête de `CHAP_01.md`) ; ch. 3, notion 4 renommée « La providence (le plan de Dieu) », sous-titre, liste et tableau alignés ; la conclusion rappelle la question « Si je mourais demain » ; annexe C : même découpage que l'annexe A, rencontre de lancement, tour de table en trios au-delà de six personnes ; « À propos de l'auteur » déplacé avant les annexes (toujours retiré du site par `app:livre:sync`).
- **Gardé** (décision de l'auteur) : ouverture, gabarit des chapitres, questions de Sanctuaire. Pas d'exemple de plan rempli aux ch. 16-17.
- **Reste** : familles « International et inclusion », puis langue (annexe 2 du rapport).

## 03/12/2026 — Livre, famille « Faits, sources, juridique »

- **Manuscrit** (sauvegarde `manuscrit.avant-sources-2026-12-03.md`) : nouvelle **annexe D « Sources »** (Wilberforce, cinq grands traits, Sinek, SMART, chiffre « 85 % », sommeil, OMS, volonté, Fogg, Clear, Welwood ; mention des marques) ; crédits à BJ Fogg (fin de « La loi de l'action minimale », ch. 22) et James Clear (« ne manque jamais deux fois », ch. 23) ; « Beaucoup font l'expérience que la volonté ressemble à la batterie… » ; ligne Extraversion du tableau des cinq grands traits (ch. 8) ; santé ch. 17 : « au moins 7 heures », « 150 à 300 minutes (OMS) » ; « Comment lire » : renvoi à l'annexe D et avertissement (médecin, psychologue, juriste, conseiller financier) ; *kiini* = « le noyau, le cœur, le centre » ; page auteur : « Coach certifié Maxwell Leadership », « Distinguished Toastmaster (DTM) » (choix de l'auteur).
- **Application alignée** : `BookFigures.php` (figure Hygiène, test `testTheTextIsTheBooksText`), `content/academie/de-la-productivite-a-la-fecondite.yaml` (sommeil).
- **Marque** : recherche TMview indicative, résultat dans `livre-et-ressources/relecture-livre-2026-12-02.md` (pas de KIINI en France ; KIINI dans l'UE pour des bougeoirs en béton ; OAPI à vérifier à part).
- **Reste** : Aya Gertrude Konan sans source primaire (texte prudent, non cité en annexe) ; familles « Structure », « International et inclusion », puis langue.

## 03/12/2026 — Livre, paquet D (exemples bibliques, ouverture, versets de tête) : famille « Bible et théologie » terminée

- Saül (ch. 1) : il était déjà rejeté pour désobéissance (1 S 15:23) ; la comparaison « achève de le détruire ». Samson (ch. 13 et Académie, Plan de Croissance) : « ce manque a un nom dans l'Écriture : il a méprisé sa consécration ».
- Ouverture : « catholiques » ajouté (ch. 3) ; « Toute parole reçue se mesure à l'Écriture » (ch. 4) ; « un pasteur, un prêtre ou un accompagnateur spirituel » (ch. 17, guide pour groupes, schéma `fig_hygiene` de `BookFigures`).
- Versets : ch. 17, 3 Jean 2 devient 1 Corinthiens 6:19-20 (également dans l'Académie, Plan d'Hygiène de vie ; le rapport d'auto-évaluation garde 3 Jean 2, hors du livre). Ch. 20, 1 Pierre 1:23 : la semence est la Parole. Ch. 3, Romains 11:29 : « Paul le dit d'abord d'Israël… il ne reprend pas ce qu'il donne. »
- Vérification des citations : 0 écart sur 101. Sauvegarde : `manuscrit.avant-paquetD-2026-12-03.md`.

## 03/12/2026 — Livre, paquet C (la grâce et l'effort humain)

- Chapitre 22 : « n'a aucune valeur si… dans les prochaines vingt-quatre heures » devient « ne portera pas de fruit s'il ne descend pas dans tes journées, par des gestes concrets ». Le fondateur a jugé le délai de 24 h arbitraire.
- Chapitre 22 : Philippiens 2:13 ajouté après « la volonté humaine s'épuise » (« Le système ne remplace pas la grâce : il lui fait de la place. »). L'encadré « Le système bat la volonté… vingt-quatre heures… » est **gardé** : là, 24 h désigne une journée.
- Chapitre 21 : « Tu as maintenant posé tes six plans, au moins en partie. »
- Annexe A, semaine 13, et parcours de l'application (`JourneyController`, `methode/journey.html.twig`) : « Tu as fait ce que la plupart des gens ne feront jamais » (une comparaison, contraire au chapitre 1) devient « rends grâce pour le chemin parcouru ».
- Gardé : « architecte de ta vie » (introduction). Sauvegarde : `manuscrit.avant-paquetC-2026-12-03.md`.

## 03/12/2026 — Livre : citations bibliques vérifiées contre la Segond 1910 (paquet A)

- Les 99 citations suivies d'une référence ont été comparées automatiquement au texte de `content/bible/lsg/*.json` (script de session : normalisation de la ponctuation, fragments coupés par « […] »). 92 étaient exactes ; 7 corrigées : 2 Co 10:12, Actes 4:36 ×2 (« fils d'exhortation », c'est-à-dire d'encouragement), Exode 4:10, Juges 13:5, Juges 16:30, Habacuc 3:17. Galates 5:22 devient 5:22-23. Résultat après correction : 0 écart.
- Proverbes 27:17 : la leçon ne s'appuie plus sur « excite la colère » (traduction discutée) mais sur l'image du fer contre le fer.
- « Comment lire » : mention « Sauf mention contraire, les citations bibliques sont tirées de la Bible Louis Segond 1910. »
- Limite : une citation entre guillemets sans référence juste à côté n'est pas vérifiée automatiquement. Sauvegarde : `manuscrit.avant-citations-2026-12-03.md`.

## 03/12/2026 — Livre, relecture « Bible et théologie » : points 5 et 6

- Chapitre 4 : « Dieu ne change pas ce que tu es » devient « Dieu ne change pas la fonction qu'il a mise en toi ; il change ce que tu en fais » (2 Corinthiens 5:17 : la nouvelle naissance change la personne ; c'est la fonction qui demeure).
- Chapitre 8, encadré « À retenir », également dans l'Académie (`content/academie/parcours-plan-de-vie.yaml`) : « Dieu ne te demande pas d'être quelqu'un d'autre. Il t'appelle à être pleinement toi-même… » (Actes 17:25 : Dieu n'a besoin de rien).
- Décision de l'auteur : **garder « ton but ne change pas » et « immuable »** tels quels ; ne pas les reproposer.
- Accords écrits de Laprincesse et du Dr Tchidje obtenus (03/12/2026). Son titre et son rôle restent à confirmer.
- Le reste de la famille Bible et théologie (paquets A, C, D du rapport) n'est pas encore tranché. Sauvegarde : `manuscrit.avant-theologie-5-6-2026-12-03.md`.

## 03/12/2026 — Livre, chapitre 5 : l'étape « Retrouver l'origine » complétée ; les autres histoires abandonnées

- La consigne « d'où vient cette phrase dans ton histoire ? » s'affichait en ligne au milieu de l'exemple du fondateur. Elle est remplacée par sa réponse honnête : il ne sait pas d'où vient la phrase, et on ne retrouve pas toujours ce point de départ. Sauvegarde : `manuscrit.avant-ch5-origine-2026-12-03.md`.
- Décision du fondateur : **pas d'autres histoires personnelles pour le moment**. Les marqueurs « [HISTOIRE PERSONNELLE] » restants sont retirés par `app:livre:sync` et ne laissent pas de trou. Avant toute impression, il faudra les supprimer du manuscrit.

## 03/12/2026 — Livre, histoires personnelles : chapitre 12 (la bagarre et les lentilles de la petite sœur)

- Histoire tirée d'un discours du fondateur (seule l'histoire est reprise, pas le reste du discours). Placée au chapitre 12, juste après « Pour grandir, nous avons besoin de miroirs », avant « Demander conseil » ; l'ancien marqueur facultatif de fin de chapitre est retiré.
- Leçon retenue : le fondateur veut **sa voix** (humour, exagération d'enfant, rythme), pas un résumé factuel. Garder ses tournures, n'ajouter que le strict nécessaire et le signaler.
- Sauvegarde : `manuscrit.avant-histoire-ch12-2026-12-03.md`. Sœur d'accord pour figurer (sans prénom).
- Mise de côté : l'histoire de la course scolaire (classe de première, dernier sur 83, puis 82e après quatre semaines d'entraînement à 5 h). Place à décider (chapitre 22 ?). Son lien avec « Tout le monde regarde mes moindres faux pas » est incertain : ne pas l'utiliser comme origine de la phrase au chapitre 5.

## 03/12/2026 — Nouvelle Équation du But : « À ce jour, je discerne que Dieu m'a fait pour… afin que… »

- **Décision du fondateur** : l'ancienne formule (« Je suis créé pour [verbe] afin d'apporter [impact] chez [cible] ») était trop catégorique (comme si l'on connaissait la pensée de Dieu avec certitude) et trop étroite (une cible, une catégorie de personnes). Le but doit être vrai avant et après la conversion, et dans tous les domaines. « À ce jour » dit que la compréhension du but grandit (précisé aux ch. 3 et 4).
- Nouvelle formule : **À ce jour, je discerne que Dieu m'a fait pour [action] afin que [changement].** Plus de cible ; « m'a fait » évite l'accord au masculin. Trois tests ajoutés au ch. 4 (temps, matières, humilité). Personnages bibliques à la 3ᵉ personne (« Dieu l'a fait pour… »).
- Encart de l'auteur rédigé avec ses mots (ch. 4) : ancienne phrase (« leaders christocentriques », confirmée par lui), nouvelle phrase, et « former des leaders » présenté comme son **appel** de cette saison, distinct du but.
- Modifié partout : manuscrit (sauvegarde `manuscrit.avant-equation-2026-12-03.md`, puis `app:livre:sync`), assistant du Plan de Vie (2 champs `data-eq="action|change"`, élision « afin qu' »), vitrine (`vitrine.s2.action`, `vitrine.s2.changement`), synthèse du feedback (codes `_v2`, pour ne pas garder d'anciennes versions publiées dans Admin › Textes), `BookFigures` (le test exige que chaque phrase figure dans le chapitre), Académie, image `assets/images/livre/fig_equation.png` (et `figs.py` de l'auteur). Les plans déjà écrits par les inscrits ne sont pas touchés.
- Piège : la base de test avait grossi (dépassements de 120 s) ; recréée selon AGENTS.md.

## 03/12/2026 — Livre KIINI : relecture par 8 lecteurs, points bloquants corrigés

- Le fondateur a fait relire le manuscrit par 8 agents (structure, théologie, international, faits et droits, 3 lecteurs types, 3 correcteurs). Rapport complet avec cases à cocher : `livre-et-ressources/relecture-livre-2026-12-02.md` (synthèse + ≈ 200 corrections ligne par ligne, rien d'autre appliqué).
- Sauvegarde avant correction : `manuscrit.avant-bloquants-2026-12-03.md`. Puis `app:livre:sync` (8 fichiers `content/livre/` modifiés).
- Appliqué après validation : traces de brouillon retirées (l. 3 et « premier jet ») ; une phrase de grâce à la place où le livre dit ce qu'il ne promet pas (Éphésiens 2:8-9) et Romains 8:1 au « rattrapage bienveillant » ; Habacuc 2:3 précisé (révélation au prophète, la vision personnelle reste une proposition humaine) ; Romains 8:19 remplacé par Matthieu 5:14-16 en conclusion ; encadré « Saison 1 : le socle » dans « Comment lire » et 3 domaines sur 7 au ch. 10 ; « Partenaire de Redevabilité » introduit au ch. 15 et repris au ch. 23 ; chiffres non vérifiables sur Aya Gertrude Konan retirés.
- **Décision du fondateur** : ne jamais mêler grâce et but. Le but s'identifie (il est inscrit en nous, comme le groupe sanguin), il ne « se reçoit » pas ; la grâce répond à une autre question (on ne gagne pas l'amour de Dieu). Ajout refusé au ch. 4.
- En attente du fondateur : 13 encarts personnels à écrire (liste dans le rapport), accords écrits de Laprincesse (livre) et du Dr François Tchidje, puis les points « Important » et la langue.

## 02/12/2026 — Page d'inscription : la dimension de foi dite dès le début

- Phrase du fondateur sous « Créer mon compte » : « KIINI SAWA : donnez du poids à ce qui compte vraiment. Vivez la vie que Dieu a prévue pour vous, pas celle de quelqu'un d'autre. » Puis, en petit, « Gratuit, sans carte bancaire. »
- Il proposait « la vie pour laquelle vous avez été créé ». Il a choisi la version avec Dieu, qui reste neutre (pas d'accord au masculin).
- Textes modifiables : `inscription.accroche`, `inscription.gratuit` (`templates/compte/register.html.twig`, styles `.auth-text--lead` et `--note` dans `_auth_layout`). Test : `RegistrationTest::testTheSignupPageSaysWhatKiiniSawaIs`.
- Remarqué, non modifié : le titre de la vitrine « Bâtissez la vie pour laquelle Dieu vous a créé » est au masculin.

## 02/12/2026 — Lettres d'Arlais : promesse des 45 jours tenue, « 90 jours » après 90 jours réels

- Le fondateur a vérifié les déclencheurs des 10 lettres. Les points déjà bons : fondations (écran enregistré et valide), 30 jours distincts de rituels, comptes supprimés et désabonnés exclus, lettre 8 annulée si la personne revient, « Un an » envoyée une seule fois, anniversaire envoyé une fois par an (tournée à 7 h UTC).
- **Règle des 45 jours** (`AutomationSender::FOUNDER_SILENCE_DAYS`, dans `matches()`) : après 45 jours sans visite, plus aucune lettre d'Arlais, sauf les lettres d'absence. La lettre 8 promet « Je ne vous écrirai plus ». Les lettres reprennent si la personne revient. Les e-mails de l'équipe ne sont pas concernés.
- **Lettre « 90 jours »** (`JOURNEY_DAYS`) : 13 semaines cochées ET 90 jours réels depuis le début (`GREATEST(finished_at, started_at + 90 j)`). Cocher toutes les semaines le premier jour ne déclenche plus de « bravo ».
- Écartés par le fondateur (pas utiles) : lettre 5 (« trois personnes »), lettre 6 (une lettre par plan terminé), lettre 9 (29 février).
- Tests : `FounderLettersTest::testNoLetterAfterFortyFiveDaysAway`, `testTheJourneyLetterWaitsForNinetyRealDays`.
- Recommandé au fondateur, non fait : une phrase « méthode d'inspiration chrétienne » sur la page d'inscription. En attente : les textes des lettres 3, 8 et 10 (sa version de la phrase sur Laprincesse).

## 02/12/2026 — Formule de fin des e-mails : « Donnez du poids à ce qui compte vraiment, »

- Décision du fondateur : « Avec vous sur le chemin » le dérangeait (« je ne suis pas Christ qui a promis d'être avec nous »). Remplacé **partout** : lettres d'Arlais, e-mails de l'équipe (annonces, conseils, premiers jours), Académie (`t('academie.email.signature')`), aperçu de l'administration.
- `migrations/Version20261202210000.php` ne remplace que la formule dans `email_automation` et `site_text` ; le reste d'un texte retouché ne bouge pas.
- Test : `FounderLettersTest::testTheClosingIsGiveWeightToWhatTrulyMatters` (aucun gabarit ne garde l'ancienne formule).
- En attente de validation du fondateur : lettre 3 (« trente jours que vous cochez »), lettres 8 et 10 réécrites pour qui n'a rien construit, et règle « plus aucune lettre après 45 jours d'absence ». La lettre anniversaire attend son vœu.

## 02/12/2026 — Lettre de bienvenue d'Arlais (relue par six lecteurs)

- Six lecteurs fictifs (Douala, Abidjan, Lyon, Bruxelles, Kinshasa, un éditeur) ont relu le premier texte : début « CV », pas de question, foi peu concrète (notes 5 à 7/10).
- Version finale réécrite par Arlais lui-même (le rappel de son épouse, 1 Pierre 4.10, la raison d'être comme premier pas, une question). Seul changement de ma part : « quelqu'un… ce qu'il porte en lui » devient « une personne… ce qu'elle porte en elle » (tournure neutre). Signature retirée du corps : le gabarit l'ajoute.
- La phrase sur la prière pour son épouse, Laprincesse (en un mot, avec son accord), va dans la lettre « Un an », pas dans la bienvenue.
- `migrations/Version20261202190000.php` ne modifie que les brouillons restés intacts (corps identique). Les lettres restent en pause.
- Puis `Version20261202200000` : les fonctionnalités présentées une à une (livre et parcours, 6 plans, rituels, tests et feedback, Partenaires de Redevabilité expliqués, puis « et bien d'autres choses encore » pour ne pas allonger).
- Test : `tests/Notification/FounderLettersTest.php`.
- Reste à faire par le fondateur : relire dans Admin › Réglages › Les e-mails, s'envoyer un essai, puis activer.

## 02/12/2026 — Lettres du fondateur (e-mails personnels aux moments clés)

Demande du fondateur : des e-mails signés de lui (bienvenue où il se présente, jalons, relâche, anniversaires), depuis
« Arlais NTCHANA <contact@kiinisawa.com> », signature « Arlais NTCHANA, Co-fondateur de KIINI SAWA » ; tous les autres
restent en noreply@. Fait avec les e-mails automatiques existants : choix « Qui signe », 6 nouveaux moments, une
lettre par semaine au plus, dix brouillons **en pause** à réécrire par le fondateur. Migrations `Version20261202164502`
(expéditeur, `user.foundations_at`, `journey_progress.finished_at`) et `Version20261202170000` (brouillons). Détail :
`docs/modules/notification.md`. Mémoire : son nom est permis dans ces lettres seulement.

## 02/12/2026 — La Bible, lot 3 : verset du jour et plans de lecture (site et application)

Validé par le fondateur (« tout sauf le sens des couleurs »). Verset du jour sur « Aujourd'hui » (un jour sur deux un
verset surligné, sinon la liste modifiable `bible.versets_du_jour`) ; 5 plans de lecture qui deviennent un rituel
quotidien, « J'ai lu » coche le rituel, rattrapage doux. Migration `Version20261202081316`. Détail :
`docs/modules/bible.md`. Application : carte sur Aujourd'hui, écrans des plans ; `tsc`, tests, export iOS OK, non
essayée dans le simulateur. Idée non faite : suivi de la régularité par un Partenaire de Redevabilité.

## 02/12/2026 — Feedback nourricier : mieux transformer les proches en membres

Question du fondateur : exploite-t-on l'occasion quand un proche donne un feedback ? En partie (Boussole, compte,
découverte). Ajouts validés : phrase « miroir » avec les qualités choisies, deux choix (recevoir son propre feedback,
découvrir son DISC) qui mènent après l'inscription directement au bon endroit (`SignupIntent`, après la vérification
de l'e-mail, avant l'accueil complet), provenance distincte par choix et tableau « Par contenu » dans Admin ›
Provenance des inscrits. Piège : la classe `.fb-choice` existait déjà (boutons radio du formulaire) : nouvelles cartes
en `.fb-path`. 726 tests. Détail : `docs/modules/feedback.md`.

## 02/12/2026 — La Bible : surligner, notes avec titre, design de lecture (site et application)

Lots 1 et 2 proposés au fondateur et validés (« lot 1 et ensuite lot 2 ») : surligner en 5 couleurs, titre des notes
(aussi dans le journal et l'export), modifier/supprimer une note, bulles dans la marge, page « Mes surlignages et
notes » ; barre d'outils, réglages Aa (taille, interligne, lecture continue, mode nuit), copier/partager. Migration
`Version20261202070927` (table `bible_highlight`, `reflection_note.title`). Détail : `docs/modules/bible.md`.
Site : 721 tests ; vérifié dans le navigateur sur une copie de page connectée (supprimée). Application : `tsc`,
`npm test` (59), export iOS ; **non essayée dans le simulateur**. Lot 3 (sens des couleurs, verset du jour, plans de
lecture) non commencé.

## 02/12/2026 — Application mobile : comparer deux traductions de la Bible

Bouton « Comparer » sur un chapitre : seconde traduction sous chaque verset, sans réseau (téléchargée si besoin), avec
l'avertissement de numérotation différente (Darby). Sélection, notes et mise en pratique restent possibles.
`tsc`, `npm test` (58) et export iOS OK ; non essayé dans le simulateur. Commit `mobile-v1`. Rien à déployer côté site.

## 02/12/2026 — La Bible dans l'application mobile ; La Bible en premier dans La Méthode

Demande du fondateur : « la mise à jour de la Bible dans l'application mobile » et « Bible vient en premier ».
- Site : menu La Méthode = La Bible, Le livre, L'Académie (`NavigationExtension`) ; API mobile `MobileBibleController`
  (4 routes) ; `SecurityGuardsTest` passe (la route du chapitre accepte tout code court et renvoie 401 sans jeton).
- Application `mobile-v1` : écrans Bible (sommaire, chapitre, recherche), texte gardé sur le téléphone, notes et mises en
  pratique (en ligne seulement), menu. `npx tsc --noEmit`, `npm test` (57) et `npx expo export --platform ios` passent.
  **Non essayé dans le simulateur** (connexion nécessaire ; mot de passe d'un compte d'essai inaccessible à l'IA).
  `npx expo lint` n'est pas installé dans le projet (il tente d'ajouter eslint : modification annulée).
- Pour que les téléphones l'aient : nouvelle version de l'application (EAS, par le fondateur).
Détail : `docs/modules/bible.md`.

## 01/12/2026 — Exporter son journal (PDF ou texte)

Demande du fondateur. Page `/journal/export` (bouton sur le journal) : période (ce mois, 3 mois, année, tout, entre deux
dates), carnet, format. Texte ouvert à tous ; PDF selon la règle « Export PDF » des autres PDF (PRO sauf si
l'administrateur l'ouvre aux comptes gratuits) — **confirmé par le fondateur le 01/12/2026**. Détail : `docs/modules/journal.md`.
Au passage : libellés des types de note partagés (`ReflectionType::label()`) ; la Bible disait « Réflexion » et « Ce que
je comprends » au lieu de « Pensée » et « Déclic » (lexique : un seul mot par chose).
Tests : `tests/Journal/JournalExportTest.php` (3). Aperçu du PDF vérifié (exemple fabriqué puis supprimé).

## 01/12/2026 — La Bible, lot 2 : commenter un passage, le mettre en pratique

Toucher un verset (puis un second pour un groupe) ou agir sur le chapitre : « Commenter » crée une note du journal
rattachée au passage ; « Mettre en pratique » crée une action du Plan de Croissance, un rituel ou une tâche de l'agenda
qui gardent le passage. Notes et mises en pratique listées sous le chapitre ; pastille du passage dans le journal.
Migration `Version20261201233231` (4 colonnes `bible_ref`). Détail : `docs/modules/bible.md`.
Tests : `tests/Bible/BiblePracticeTest.php` (4). Interface vérifiée dans le navigateur sur une copie de la page connectée
(sélection 16-18, panneaux, téléphone : panneau au-dessus du menu du bas).
Piège : le compte d'essai local n'a pas pu servir (lecture du mot de passe refusée par l'environnement) ; une copie de
la page rendue par un test (`loginUser`) a été affichée puis supprimée.

## 01/12/2026 — La Bible, chantier 3 : lecture hors ligne

Case « Garder la … sur cet appareil » par traduction (page La Bible) ; sans réseau, toute adresse /bible ouvre une
page de lecture autonome (chapitre, verset surligné, sélecteur, lecture continue, recherche de références et de mots)
qui lit le Cache Storage `ks-bible`. Service worker `ks-v6`. Vérifié dans le navigateur, serveur arrêté : Jean 3:16,
recherche « Éternel berger » (11 versets), « ps 23 ». Détail : `docs/modules/bible.md`.
Au passage : `liens.js`, `/bible/passage` et les fichiers hors ligne étaient servis « private, max-age=0 » (session lue
par le pare-feu) : `publicCache()` les rend cachables.
Test : `BibleTest::testTheBibleCanBeKeptForOfflineReading` ; `SecurityGuardsTest` (2 routes publiques de plus).
Non vérifié : sur un vrai téléphone (iPhone : le Cache Storage d'une application installée peut être vidé par iOS
après plusieurs semaines sans ouverture).

## 01/12/2026 — La Bible : choisir jusqu'au verset, lecture continue

Demande du fondateur : « descendre au verset » dans la sélection et « afficher le chapitre sans verset (comme un
livre) ». Sélecteur livre → chapitre → verset (sommaire et chapitres), défilement jusqu'au verset choisi, bouton
« Lecture continue, sans numéros » mémorisé sur l'appareil. Détail : `docs/modules/bible.md`.
Test : `BibleTest::testThePickerGoesDownToTheVerseAndTheChapterReadsLikeABook`.

## 01/12/2026 — La Bible, chantier 2 : références cliquables dans tout le site

Un seul script (`/bible/liens.js`, chargé par `base.html.twig`) transforme « Jean 3:16 », « 1 Co 13:4-7 »,
« Psaume 23 », « Romains 12 » en liens ; un clic ouvre une petite fenêtre avec le texte (Segond) et « Lire le
chapitre ». Couvre le livre KIINI, les fiches de personnages, les rapports, l'Académie, le Sanctuaire du couple, les
citations… sans modifier aucun texte ni gabarit de contenu. ≈ 1 600 références reconnues dans `content/`.
Détail, règles et limites : `docs/modules/bible.md`. Tests : `BibleTest::testReferencesInTheSiteBecomeLinks`,
`testSingleChapterBooks` ; `SecurityGuardsTest` (2 routes publiques de plus). Piège : `XssHardeningTest` impose
`|json_safe` (pas `|json_encode|raw`), y compris dans un gabarit JavaScript.

## 01/12/2026 — La Bible sur le site (chantier 1 : lecture, recherche, comparaison)

Décisions du fondateur dans `docs/ETUDE-bible.md` (tout validé ; Segond et Darby, puis il a demandé d'ajouter la
Berean Standard Bible et la World English Bible). Détail : **`docs/modules/bible.md`**.
- Module `src/Bible` : `/bible` (sommaire, recherche), `/bible/{livre}/{chapitre}` (traduction, comparaison,
  versets surlignés), `/bible/recherche`, `/bible/a-propos`. Public et gratuit (`security.yaml`, `SecurityGuardsTest`).
- 4 traductions du domaine public (eBible.org), en fichiers `content/bible/` (≈ 18 Mo), sans base de données ;
  `app:bible:import` pour en ajouter. Segond : coquille « Vat'en » corrigée ; Darby : signes de notes retirés,
  numérotation hébraïque gardée ; WEB : texte non modifiable (marque).
- Menu « La Méthode » › La Bible ; `sitemap.xml` : 1 189 chapitres ; robots.txt : `/bible` autorisé.
- Texte modifiable `bible.sources` (Admin › Textes du site › La Bible).
- Les 1 536 références de versets du contenu existent dans la Segond (sauf « Genèse 6:13 – 9 », sur plusieurs chapitres).
- Piège : la suite complète peut s'arrêter à 120 s (le `set_time_limit(120)` d'`AcademyAdminController` s'applique au
  processus de test) ; lancer `tests/Shared` à part si besoin.
- Reste : références cliquables, hors ligne, puis lot 2 (commentaires, « Mettre en pratique »).

## 01/12/2026 — Étude : lire la Bible sur le site (rien de codé)

Demande du fondateur : « télécharger les bibles » pour les lire dans KIINI SAWA. Plan dans **`docs/ETUDE-bible.md`** :
Louis Segond 1910 et Darby (domaine public) au lancement ; les Bibles modernes (Segond 21, Semeur…) sont protégées,
à négocier après l'immatriculation ; l'API YouVersion est exclue (interdite aux applications avec abonnement).
≈ 1 500 références de versets déjà présentes dans le contenu, à rendre cliquables. 6 décisions attendues du fondateur
(section 6 de l'étude) avant de coder.

## 01/12/2026 — Mentions d'entreprise retirées (pas encore de structure)

Demande du fondateur : retirer tout ce qui suppose une entreprise, qu'il ajoutera quand elle existera.
- Mentions légales (nouveau code `legal.mentions_legales_v2`) : « KIINI SAWA est un projet indépendant, en cours de
  création », contact, hébergeur ; plus de raison sociale, capital, SIREN, TVA ni directeur de la publication.
- Confidentialité : responsable = « L'équipe KIINI SAWA » ; ligne « compte inactif 3 ans [À CONFIRMER] » retirée (la
  suppression automatique n'existe pas). CGU : article 11 « Litiges » (solution amiable), sans droit applicable ni
  médiateur. CGV : plus de « factures conformes » ni de médiateur (article 7 « Réclamations »). Les codes `_v2` de ces
  trois pages sont gardés (mis en ligne le matin même, non modifiés dans l'admin).
- Reçus PDF (abonnement, organisation) : plus de ligne d'entreprise ni de TVA.
- Le bandeau `legal.en_cours` ne s'affiche plus (aucun « [À COMPLÉTER] ») ; `app:launch:check` : pages légales OK.
- Pour remettre l'entreprise : **`docs/modele-mentions-entreprise.md`** (textes prêts à remplir, où les coller).
  Les plateformes de paiement exigeront le nom et l'adresse du vendeur : à faire avant de s'y inscrire.
- Tests : `LegalPagesTest::testNoCompanyPlaceholderIsLeft`, `SiteTextsTest` (l'avertissement revient si on ajoute un
  « [À COMPLÉTER] » dans l'admin), `LaunchReadinessTest`. Suite : 698 tests OK.
- Piège : `php bin/console cache:clear --env=test` sans `-d memory_limit=1G` manque de mémoire et laisse un dossier
  `var/cache/tes_` (à supprimer).

## 01/12/2026 — Pages légales corrigées et remboursement dans l'admin

Le fondateur réside au Ghana, sans structure juridique pour l'instant. Paiements : on démarre en manuel (Mobile Money,
virement) ; le paiement automatique (Notch Pay ou Campay au Cameroun, Flutterwave plus tard) attend un compte ouvert
par le fondateur ou une associée.
- **Nouveaux codes** des documents légaux (`LegalController::DOCS`) : `legal.cgu_v2`, `legal.cgv_v2`,
  `legal.confidentialite_v2` (fichiers `content/textes/legal/*_v2.md`), pour qu'une version modifiée dans l'admin ne
  masque pas la correction. `LaunchChecker` et `SiteTextsTest` lisent `DOCS`. Date : `legal.mise_a_jour_v2`.
- CGV : tableau des prix tiré des réglages (`{pro_mensuel_eur}`…, `LegalController::prices()`, `doc(code, vars)`) ;
  l'ancien texte affichait 3 000 / 25 000 / 39 000 FCFA. Article 4 : comment demander un remboursement. Article 7 :
  la plateforme européenne de règlement des litiges (fermée en juillet 2025) est retirée.
- CGU : article 5 (couple, organisation, défis, feedback des proches), copie hors ligne (article 4), droit applicable
  passé en « [À COMPLÉTER] » (plus de « droit français »). Confidentialité : feedback des proches, copie sur l'appareil.
- **Remboursement** : `Transaction::refundedAmount/refundedAt` (migration `Version20261201064727`),
  `SubscriptionManager::refund()` (montant ≤ payé, une fois par paiement, pas sur un PRO offert ; retire la durée
  payée, au conjoint aussi en Duo, jamais avant aujourd'hui), route `admin_payments_refund`, formulaire repliable dans
  « Derniers paiements traités ». Le paiement reste VALIDATED (reçu valable) ; le montant rendu sort des revenus de
  l'admin et figure dans l'export comptable (2 colonnes). Notification `PAYMENT_REFUNDED` (e-mail « refunded »,
  modifiable, toujours envoyé). Historique du membre : `abonnement.historique.rembourse`.
- Délai de rétractation : le fondateur voulait 7 jours ; laissé à 14 (minimum légal pour les clients de l'Union
  européenne), en attente de sa décision.
- Tests : `tests/Compte/LegalPagesTest.php`, `SubscriptionTest::testAdminRecordsARefund`,
  `testARefundCanKeepProAndAGiftCannotBeRefunded`. Suite : 697 tests OK.
- Reste : le bandeau « en cours d'immatriculation » (`legal.en_cours`) ; la statistique de revenus par provenance
  (`SignupOriginRepository`) ne déduit pas les remboursements.

## 30/11/2026 — Feedback : une réponse anonyme ne se déduit plus des réponses signées

Question du fondateur : « 3 réponses, deux signées et une anonyme… je saurais, non ? ». Oui : la synthèse s'ouvrait à
3 réponses. En retirant les réponses signées, on retrouvait les textes, le mot, les qualités et le lien de la personne
anonyme.

- Nouvelle règle (`FeedbackService::summary`) :
  - les réponses signées comptent tout de suite ;
  - les réponses anonymes n'entrent dans **aucune** donnée (qualités, mots, textes, « apporte », liens) tant qu'il n'y en a pas 3 (`MIN_FOR_DETAIL`). Elles entrent alors toutes ensemble ;
  - la synthèse s'ouvre quand 3 réponses peuvent être montrées (`shown`) ;
  - mode « prénom obligatoire » : tout compte (anciennes réponses anonymes comprises).
- Nouvelles clés de `summary` :
  - `shown` ;
  - `anonymousShown` ;
  - `anonymous` (le nombre total de réponses anonymes).
- Page :
  - les points de progression comptent `shown` ;
  - « N réponse(s) anonyme(s) sur 3 » ;
  - après ouverture, une ligne `[data-anonymes-attente]` si des réponses anonymes attendent.
- Notification :
  - nouveau texte `feedback.notif.reponse.anonyme` pour une réponse anonyme pas encore comptée ;
  - la relance quotidienne se fonde sur `shown`.
- Piège Twig : `false|default(true)` donne `true` (le filtre `default` remplace les valeurs vides). Utiliser `?? true`.
- Test : `FeedbackTest::testAnAnonymousAnswerCannotBeDeducedFromTheSignedOnes`. Suite : 693 tests OK.

## 30/11/2026 — Feedback : questions obligatoires, liste complète des questions

Décision du fondateur (« Oui, ta proposition ») : 5 réponses obligatoires au lieu de 3, pas tout.
- Obligatoires :
  - le lien ;
  - au moins une qualité ;
  - **le mot** (nouveau) ;
  - ce que la personne fait de mieux ;
  - **au moins une des trois questions « Ce que {prénom} apporte »** (nouveau).
- Restent facultatifs, pour ne pas faire abandonner ni forcer des réponses creuses, et pour garder l'anonymat :
  - qualité ajoutée ;
  - ce que la personne n'est pas ;
  - point à faire grandir ;
  - prénom.
- Contrôle dans le navigateur (`check(3)` et `check(4)` de `form.html.twig`) et sur le serveur (`FeedbackService::submit`).
- Textes changés, avec de nouvelles clés pour ne pas garder un ancien texte modifié dans l'admin :
  - `feedback.public.un_mot_requis` ;
  - `feedback.public.apporte_intro_une` ;
  - `err_mot` ;
  - `err_apporte`.
- « Les questions posées à vos proches » (page du membre) : les 11 questions mot pour mot (clés `feedback.membre.q_*`), chacune avec « obligatoire », « facultatif » ou « au moins une des trois ». Avant : 6 lignes résumées.
- Les anciennes réponses sans mot ni « apporte » restent valides et lues normalement.

## 30/11/2026 — Feedback : la page n'est plus vide en attendant 3 réponses

Constat du fondateur : notification reçue, mais la page affichait « 0 réponse ». Les deux « 0 » venaient d'anciennes
demandes vides ; la vraie réponse était sur la demande en cours, cachée par le seuil de 3 (anonymat).

- `FeedbackService::summary()` renvoie aussi `named` (réponses signées, contenu complet) et `anonymous` (un nombre).
- `templates/feedback/_summary.html.twig`, avant le seuil :
  - points de progression « N réponses sur 3 » ;
  - « Qui a répondu » : chaque réponse signée, dépliable ;
  - « N réponse(s) anonyme(s) » sans contenu ni lien avec la personne ;
  - bouton « Relancer mes proches » (`#partager`) ;
  - « Les questions posées à vos proches ».
- Après le seuil : la ligne « Ont signé leur réponse : … ».
- `index.html.twig` : les anciennes demandes sans réponse sont masquées ; la notification pointe vers `#synthese`.
- Règle tenue : une réponse anonyme ne montre ni son contenu ni le lien avec la personne avant 3 réponses.
- Test : `FeedbackTest::testWhileWaitingSignedAnswersAreShownAndAnonymousOnesStayHidden`. Suite : 692 tests OK.
- Proposé, non validé : « Votre propre regard » (la personne répond elle-même pour comparer).

## 30/11/2026 — Feedback nourricier : « Ce que {prénom} apporte »

Demande du fondateur : recueillir dans le feedback de quoi aider la personne à formuler le But de Dieu pour sa vie.
- Étape 4 (le questionnaire passe à 5 étapes), facultative, réponses libres sans liste à cocher (pour ne pas orienter) :
  « Qu'est-ce que {prénom} fait spontanément, même quand personne ne le lui demande ? » (la fonction), « Racontez un
  moment où vous avez vu {prénom} faire une vraie différence. Qu'est-ce qui a changé ? » (l'impact, par un fait),
  « Pour quoi vient-on chercher {prénom} ? » (livre KIINI, chapitre 4). Conseil d'anonymat si la personne ne donne pas
  son prénom. Pas de question sur la « cible » : chaque proche ne voit qu'un cadre.
- Enregistré dans le JSON `answers` de `CommunityFeedback` (clés `spontane`, `difference`, `cherche`), sans migration.
- Synthèse (`_summary.html.twig`, dès 3 réponses) : mots employés par au moins deux proches
  (`FeedbackService::recurringWords`, mots-outils et prénom ignorés), récits mélangés, exercice guidé vers l'Équation
  du But et bouton vers l'assistant du Plan de Vie (étape 1). **Aucune équation toute faite** (décision du fondateur).
- Test : `FeedbackTest::testWhatThePersonBringsHelpsToWriteThePurpose`.

## 29/11/2026 — Lecture hors ligne, lot 1

Étude : `docs/ETUDE-hors-ligne.md` (décisions du fondateur : case décochée par défaut, livre complet réservé au PRO,
lot 1 = lecture). Module `src/HorsLigne` :
- `/hors-ligne/lecture` : coquille publique sans donnée personnelle (livre, plans, tests, agenda) qui lit la copie
  gardée dans IndexedDB `ks-lecture` ; `/api/hors-ligne/copie` : copie JSON de la personne connectée (no-store),
  préparée par `OfflineCopy` (livre comme en ligne, vues imprimables des plans ouverts avec `variant` EMAIL, Intendance
  par `StewardshipInventory`, dernier rapport de chaque test en version imprimable, agenda 30 jours).
- Accord par appareil : case « Garder mes données sur cet appareil » sur `/installer#hors-ligne` (`window.ksLecture`
  dans `shared/_pwa_head.html.twig`) ; mise à jour au plus une fois par heure avec réseau ; effacement à la
  déconnexion (`ksLogoutCleanup` efface aussi l'accord), après 30 jours sans mise à jour, ou en décochant.
- Service worker `ks-v5` : la coquille est gardée ; sans réseau, /methode, /mes-plans, /plan-…, /mes-tests, /agenda
  ouvrent la lecture hors ligne (les écrans du quotidien restent sur le mode rapide).
- Tests : `tests/HorsLigne/OfflineReadingTest.php`. Pas encore vérifié sur un vrai appareil coupé du réseau.
- Lot 2 à faire : journal étendu, brouillon de revue de la semaine, Académie en cours.

## 29/11/2026 — DISC : calcul de l'effort d'adaptation corrigé

- **Déployé le 29/11/2026** (accord du fondateur).

Constat : l'écart naturel / adapté comparait point par point deux profils d'échelles différentes (adapté : « le plus »,
0-100 % ; naturel : « le moins » inversé, 0-33 %). Toute personne au profil net obtenait « Écart marqué… signal de
fatigue » (simulation : 100 % des profils D nets sans aucune adaptation), et des réponses au hasard un écart faible.
Formule écrite le 17/11/2026 avec le questionnaire ; le modèle et les items ne sont pas en cause.
- `DiscBank::adaptation()` : part des 6 paires de dimensions classées en sens inverse par les deux profils (tolérance
  1 choix, égalités ignorées) ; `shifts` = paires gagnées/perdues ; `clear` = netteté des réponses (sinon « Écart non
  lisible »). Seuils `DiscProfiles::gapReading` : < 17 faible, < 33 modéré, sinon marqué.
- Passations anciennes recalculées à l'affichage depuis leurs réponses (`DiscBank::current`, clé `v` = 2), rien n'est
  réécrit en base. Rapport : échelles des graphiques expliquées, colonne « Dans votre contexte », boussole (naturel ×3),
  jauge 0-67. `InsightEngine` et `TestHistory` adaptés. Test : `DiscTest::testAdaptationCountsOnlyInvertedPairs`.
- Inchangés : profil (dominante, secondaire, nom), textes.
- **Encadré « Les 16 profils DISC »** (déployé le 29/11/2026) : page après « Comment lire ce rapport » (écran et PDF),
  grille 4 × 4 avec le profil du membre marqué, règle de la dimension secondaire (25 % du profil naturel, 0-33 %), profil
  voisin signalé près du seuil (`ReportBuilder::discMap`, test `DiscTest::testSixteenProfilesMap`).

## 29/11/2026 — Relecture anti-IA : le livre KIINI

Décision du fondateur : relire **tout ce qui est publié sur le site, livre compris**, pour retirer les traces
d'écriture IA (style seulement, jamais le sens). Méthode et leçons du fondateur : compétence
`.claude/skills/relecture-kiini/SKILL.md` (à suivre pour toute relecture ; corrections présentées **numérotées**,
validées une à une).
- **Livre** : 28 corrections validées dans `../livre-et-ressources/sources/livre/manuscrit.md` (copie d'avant :
  `manuscrit.avant-relecture-2026-11-29.md`), puis `app:livre:sync`. Déployé le 29/11/2026.
- **Académie** (29/11/2026) : les 8 parcours relus, corrections validées (« Sous pression », « Choix et engagement »,
  « De la productivité à la fécondité » : « La Méthode » devient « le livre KIINI », « Mon Plan de Transmission » ;
  les autres parcours de plan étaient propres). En ligne après `app:academie:import <fichier> --textes` sur le serveur
  (lancé par le fondateur ; refusé sans dégât si une leçon a été modifiée dans le studio). **Tout est en ligne** :
  « Sous pression » et « Choix et engagement » par --textes ; « De la productivité à la fécondité » et « Mon Plan de
  Transmission », retouchés dans le studio, par `app:academie:remplacer-phrase tous --fichier=content/academie/corrections/relecture-2026-11-29.yaml --lecons --enregistrer`
  (12 leçons). Méthode à réutiliser pour tout parcours retouché dans le studio.
- **Personnages et lectures** (29/11/2026) : relus, 5 corrections validées (déjà très propres). Une fiche modifiée
  dans l'administration garde la version du fondateur.
- **Textes du site** (29/11/2026) : textes modifiables (t()) et écrans relus, 6 corrections validées (vitrine,
  feedback, bas de page des plans imprimés). « Partenaire » seul remplacé par « Partenaire de Redevabilité » (≈ 45 endroits visibles, Boussole JS comprise, fixture de parité régénérée) ; **les boutons gardent la version courte** (décision du fondateur).
- **E-mails, Sanctuaire du Couple, tests, pages légales** (29/11/2026) : 8 corrections validées (citations
  bibliques exactes, « Partenaire de Redevabilité », Plan d'Intendance ajouté à l'article 1 des CGU). Les textes des
  tests ont ensuite été relus en entier (29/11/2026) : 15 corrections validées, dont des erreurs de psychologie
  (« 21 jours » pour une habitude, DISC et Big Five présentés à tort comme mesurant des choses de nature différente,
  don faible supposé présent) ; limite du DISC ajoutée au rapport. Pages de résultats vérifiées (saines).
- **Relecture terminée** pour tout ce qui est publié. Anciennement à relire : textes du site, pages légales, tests,
  Sanctuaire du Couple, e-mails.

## 28/11/2026 — Couple : « Nos rêves à deux »

- **Pas encore déployé** (attend l'accord du fondateur). Migration `Version20261128211203` (5 colonnes ajoutées à
  `couple_item`, aucune donnée touchée).

Demande du fondateur : « capturer les projets communs, les voyages à faire ensemble… ». La section « Nos projets
communs » de `/couple` devient **« Nos rêves à deux »** (`#reves`) : les projets restent tels quels, s'y ajoutent les
**voyages** (TRIP) et les **expériences à vivre** (EXPERIENCE) avec l'état On en rêve → C'est prévu → Vécu, puis
**« Ce que nous avons vécu »** avec le souvenir écrit par le couple. Notification au conjoint à l'ajout et au passage à
« Vécu ». Détail : `docs/modules/couple.md`. Test : `CoupleTest::testDreamsGoFromDreamToLivedWithAMemory`.
- Pièges : la colonne `kind` fait 10 caractères (EXPERIENCE tient juste) ; après suppression, l'ancre de retour est
  `#reves` (l'identifiant de l'élément n'existe plus). L'API mobile n'expose pas encore voyages et expériences.

## 28/11/2026 — Exports pour la comptabilité (administration)

- **Déployé le 28/11/2026** (accord du fondateur) : pages contrôlées, aucune erreur au journal du serveur.

Demande du fondateur (dernier manque de la liste). Admin › Les chiffres › Exports pour la comptabilité (`/admin/exports`,
`Abonnement/Service/AccountingExport`, `Abonnement/Controller/Admin/AccountingExportController`).
- **Paiements des membres** et **commandes de places** par année ou par mois ; **liste des membres** (coordonnées,
  offre, organisation, dernière visite ; jamais le contenu de leurs plans ; sans les administrateurs).
- CSV pour Excel en français : point-virgule, marque UTF-8 (accents), montants à virgule ; une cellule qui
  commencerait par = + - @ est neutralisée (pas de formule involontaire). Un PRO offert apparaît « Offert », 0 €.
- Téléchargements en POST (jeton) et **notés au journal des actions** (`AdminActionRecorder::write`, nouvelle méthode
  publique pour les actions sans redirection).
- Test : `tests/Admin/AccountingExportTest.php`.

**Les 8 manques de l'administration relevés le 27/11/2026 sont faits** (fiche membre, écrire aux membres, suivi de
l'Académie, Boussole dans les chiffres, aperçu des e-mails, santé du site, administrateurs et journal, exports).

## 28/11/2026 — Administrateurs et journal des actions (administration)

- **Déployé le 28/11/2026** (accord du fondateur) : migration passée (table `admin_action`), pages contrôlées, aucune erreur au journal. Le fondateur doit relire la liste des administrateurs en ligne.

Demande du fondateur (manque n° 7). Admin › Réglages › Administrateurs et journal (`/admin/administrateurs`,
`Admin/Controller/AdministratorsController`, entité `AdminAction`, migration `Version20261128064442`).
- **Administrateurs** : liste (dernière visite) ; donner l'accès à un compte existant à l'adresse vérifiée (case de
  confirmation) ; retirer l'accès (jamais soi-même, toujours au moins un administrateur ; le compte de membre reste).
- **Journal** : `Admin/EventSubscriber/AdminActionRecorder` note **toute action réussie** dans /admin (POST suivi d'une
  redirection avec un message de réussite) : qui, quand, le message lu (« Paiement validé : PRO activé… ») et ce qui
  était concerné (adresse du membre, paiement n°…, organisation, annonce). Seuls les messages ajoutés par l'action
  comptent (un message d'une action précédente pas encore affiché ne fait pas noter une action refusée). Rien d'autre
  du formulaire n'est gardé ; une nouvelle page d'administration est tracée d'elle-même. 150 dernières actions affichées.
- Test : `tests/Admin/AdministratorsTest.php`.

## 27/11/2026 — Santé du site (administration)

- **Déployé le 28/11/2026** (accord du fondateur) : pages contrôlées, aucune erreur au journal. Correction le même jour : la trace de la tournée des rappels (cache) est vidée à chaque mise à jour ; la date de `var/log/rappels.log` sert de repli (sinon fausse alerte après chaque déploiement).

- Suite complète revalidée le 28/11/2026 : la base de test avait grossi (4 000+ comptes) et faisait manquer de mémoire
  la suite (et `DosProtectionTest` depuis des jours). Base recréée (étapes complétées dans `AGENTS.md`, dont
  `app:seed-data` que plusieurs tests attendent) : **666 tests au vert d'un seul passage**, sans exclusion.
  `AdminNavigationTest` compte aussi l'alerte de santé.

Demande du fondateur (manque n° 6). Admin › Réglages › Santé du site (`/admin/sante`, `Admin/Service/SiteHealth`,
`Admin/Controller/HealthController`).
- **Au jour le jour** : dernière sauvegarde (`~/sauvegardes`, à côté du dossier du site : date, taille, nombre gardé ;
  problème après 36 h), dernière tournée des rappels (cache `reminders_last_run` ; problème après 36 h), erreurs du
  journal d'hier et d'aujourd'hui, place libre sur le disque, date de la dernière mise à jour (écrite par
  `bin/ops/mise-a-jour.sh` dans `var/derniere-mise-a-jour.txt`), annonces en cours d'envoi, paiements en attente depuis
  plus de 48 h. Chaque point : bon, à surveiller ou problème, avec ce qu'il faut faire.
- **Contrôle avant ouverture** : les contrôles de `app:launch:check`, sortis dans `Admin/Service/LaunchChecker` (la
  commande l'utilise toujours).
- Un point « problème » s'affiche dans le menu (compteur) et dans « À traiter » du tableau de bord.
- Test : `tests/Admin/SiteHealthTest.php`.

## 27/11/2026 — Aperçu des e-mails (administration)

- **Déployé le 27/11/2026** (accord du fondateur) : pages contrôlées, aucune erreur au journal du serveur.

Demande du fondateur (manque n° 5). Admin › Réglages › Aperçu des e-mails (`/admin/emails/{clé}`,
`Notification/Service/EmailCatalog`, `EmailPreviewAdminController`). Les 34 e-mails de l'application, rangés par
famille (compte, deux premières semaines, rappels, Académie, paiements, proches, défis et annonces) : quand il part,
son objet réel, et l'e-mail lui-même (vrai gabarit, données d'exemple « Esther », « Samuel »). « M'envoyer cet
e-mail » : à l'administrateur seulement, objet préfixé « [Essai] ».
- `EmailPreviewTest` rend chaque e-mail et **refuse un gabarit d'e-mail absent du catalogue** : en ajoutant un e-mail
  à l'application, l'ajouter à `EmailCatalog`.
- Non couvert : l'e-mail « Votre plan » (il réutilise les pages des plans, pas un gabarit d'e-mail).

## 27/11/2026 — La Boussole 360 dans les chiffres (administration)

- **Déployé le 27/11/2026** (accord du fondateur) : migration passée (table `boussole_daily`), pages contrôlées, aucune erreur au journal. Le compteur des visiteurs démarre ce jour.

Demande du fondateur (manque n° 4). Admin › Les chiffres › La Boussole 360 (`/admin/boussole`, `Boussole/Service/BoussoleStats`,
`Boussole/Controller/Admin/BoussoleStatsAdminController`), périodes 7 jours, 30 jours, 3 mois, 12 mois.
- **Visiteurs** : jusqu'ici, une passation sans compte n'était comptée nulle part (elle n'est enregistrée que si la
  personne s'inscrit ou se connecte). Nouveau compteur anonyme par jour `boussole_daily` (migration
  `Version20261127221312`) : passations de visiteurs (`keepPending`), gardées en créant un compte (compte de moins de
  24 h) ou en se connectant (`flushPending`). Ni IP, ni cookie, ni donnée personnelle. Colonne `returning_members`
  (« returning » est un mot clé de MariaDB). Les chiffres démarrent au déploiement.
- **Membres** : passations, membres qui l'ont passée, repassée, part sur téléphone.
- **Ce que disent les passations** (la plus récente de chaque membre) : cohérence moyenne, score moyen par plan, plan
  le plus fort, plan à soigner le plus fréquent (pour choisir quel parcours proposer ou écrire).
- Totaux seulement. Test : `tests/Admin/BoussoleStatsTest.php`.

## 27/11/2026 — Suivi de l'Académie (administration)

- **Déployé le 27/11/2026** (accord du fondateur) : pages contrôlées, aucune erreur au journal du serveur.

Demande du fondateur (troisième manque de la liste). Admin › Les chiffres › Suivi de l'Académie (`/admin/academie/suivi`,
`Academie/Service/AcademyStats`, `AcademyStatsAdminController`) et bouton « Suivi » sur chaque parcours du studio.
- Vue d'ensemble : par parcours, inscrits, actifs sur 7 jours, allés au bout (et %), rythmes par e-mail en cours ou en
  pause.
- Un parcours : séance par séance, combien l'ont faite (barre et %), combien ont écrit dans leur plan, la perte depuis
  la séance précédente ; « Là où l'on s'arrête le plus » (plus forte perte, avec une réserve sous dix inscrits) ;
  nouveaux inscrits des 8 dernières semaines.
- **Totaux seulement, jamais un nom ni une réponse** (test dédié). Test : `tests/Admin/AcademyStatsTest.php`.

## 27/11/2026 — Admin › Écrire aux membres (annonces)

- **Déployé le 27/11/2026** (accord du fondateur) : migration passée (1 migration, 3 requêtes), commande de reprise présente, tâche planifiée mise à jour, aucune erreur au journal.

Demande du fondateur (deuxième manque de la liste). `/admin/messages` (`Notification/Controller/Admin/AnnouncementAdminController`,
`Notification/Service/AnnouncementSender`, entité `Announcement`, migration `Version20261127215716`).
- Rédiger (titre, message en texte simple, bouton facultatif vers une page « /… » ou « https:// »), choisir le public
  (tous, gratuits, essai, PRO, absents depuis 30 jours, membres d'une organisation), avec ou sans e-mail ; relire
  (aperçu « dans l'application » et e-mail réel), s'envoyer un essai (à l'administrateur seulement), envoyer.
- Jamais aux administrateurs ni aux adresses non vérifiées ; nouveau type `ANNOUNCEMENT` et préférence
  `notifyAnnouncements` (profil, API mobile, désabonnement en un clic) : coupée = rien, ni e-mail ni notification.
- Envoi par lots de 25 (hébergement mutualisé) : la page enchaîne les lots ; `app:annonces:envoyer` (ajoutée à
  `bin/ops/cron-rappels.sh`) termine un envoi interrompu ; la clé « annonce-<id> » empêche tout doublon. Candidats
  filtrés en base (l'aperçu parcourait sinon tous les comptes un par un). Une annonce partie ne se modifie plus.
- Piège : la colonne de reprise s'appelle `last_user_id` (« cursor » est réservé dans MariaDB).
- Test : `tests/Admin/AnnouncementTest.php`.

## 27/11/2026 — Fiche d'un membre dans l'administration

- **Déployé le 27/11/2026** (accord du fondateur) : pages contrôlées, aucune erreur au journal du serveur.

Demande du fondateur (premier manque de la liste). `/admin/utilisateurs/{id}` (`UserAdminController::show`,
`Compte/Service/MemberFile`, `templates/compte/admin/user.html.twig`), ouverte en cliquant sur un nom dans Membres.
- **Compte** : inscription, dernière visite, adresse vérifiée ou non, accueil terminé, provenance (SignupOrigin).
- **Offre** : gratuit / essai / PRO et date, « Offrir PRO » (revient sur la fiche), organisation(s) et couple.
- **Paiements** : les 20 derniers, avec reçu ou motif de refus.
- **Ce qu'il construit** : **compteurs et dates seulement** (6 plans commencés ou non, rituels et dernière coche, nombre
  de notes, tests passés et date sans résultat, Boussole, parcours de l'Académie et avancement, Partenaires de
  Redevabilité). Jamais le texte du journal, des plans ni les résultats de tests (test dédié).
- **Assistance** (pas pour un administrateur) : renvoyer le code de vérification (une minute entre deux) ; corriger
  l'adresse (libre, redevient « à vérifier », code envoyé à la nouvelle) ; supprimer le compte à la demande du membre
  (adresse recopiée pour confirmer, `AccountDeleter` + e-mail de confirmation). Correction et suppression sont écrites
  au journal du serveur (qui, quand). Test : `tests/Admin/MemberFileTest.php`.

## 27/11/2026 — Menu de l'administration réorganisé

- **Déployé le 27/11/2026** (accord du fondateur) : pages contrôlées, aucune erreur au journal du serveur.

Demande du fondateur : « optimise les menus de l'administration, et dis-moi ce qui manque ».
- `AdminNavigationExtension::GROUPS` : Accueil ; **À traiter** (Paiements, Avis reçus, avec leurs compteurs) ; Les
  membres (Membres, Organisations) ; Les contenus (L'Académie, **Atelier de schémas** désormais au menu, Textes du site,
  Citations du jour, Défis collectifs) ; **Les tests** (Questions et profils, Textes des tests, Qualité des tests) ; Les
  chiffres ; Réglages. Un préfixe « =nom » vaut pour ce nom exact (l'Académie et son atelier partagent un début de nom) ;
  `AdminNavigationTest` le comprend.
- Tableau de bord : le **Plan d'Intendance** manquait dans « Plans commencés » (compté par membre ayant au moins un
  élément, puisqu'il n'a pas d'entité « plan »).
- Ce qui manque (proposé au fondateur, rien de fait) : fiche d'un membre, message à tous les membres, suivi de
  l'Académie, Boussole 360 dans les chiffres, aperçu des e-mails, contrôle avant ouverture et tâches planifiées, gestion
  des administrateurs et journal de leurs actions, export pour la comptabilité.

## 27/11/2026 — Relecture des e-mails « comme un destinataire » ; la Bible et le livre KIINI

- **Déployé le 27/11/2026** (accord du fondateur) : Reply-To actif sur le serveur, page d'accueil sans « livre KIINI SAWA », aucune erreur au journal. Commande des parcours lancée par le fondateur le 27/11/2026 : 25 changements enregistrés en production.

Demande du fondateur : lire tous les e-mails comme quelqu'un qui ne connaît pas KIINI SAWA. Méthode : un écouteur
temporaire (jamais committé, supprimé) a rendu chaque e-mail envoyé pendant la suite de tests (51 e-mails différents).
Attention : les rappels « vides » vus pendant la relecture (« Dans 3 jours », « Prenez 15 minutes ») étaient des
données de test ; les vrais textes de `ReminderService` sont complets.
- **Livre** (décision du fondateur) : le livre KIINI propose, il ne « dit » pas comme une autorité ; on le nomme
  (« le livre KIINI »). Règle dans `docs/lexique.md` et `LexiconTest` (écrans et parcours). « Éclairé par la Parole »
  refusé par le fondateur (on ne peut pas l'affirmer). E-mails, écrans, vitrine (« livre KIINI SAWA » → « livre KIINI »)
  et phrases d'introduction des 6 parcours de plan (`content/academie/reformulations-livre.yaml`). Le texte du livre
  cité ne change pas.
- **E-mails** : réponses vers contact@ (`Reply-To` dans `config/packages/mailer.yaml`) ; pieds de page qui disent la
  vraie raison du message (rappel activé, paiement, anniversaire, invitation) ; pas de désabonnement sur un message de
  paiement ; invitations couple, organisation et Partenaire de Redevabilité : ce qu'est KIINI SAWA, gratuit ou non, ce
  que l'autre voit, libre de refuser ; plus de « (e) » ni de « lui/elle » (libellés : Appel passé, Message envoyé, Nous
  nous sommes vus, J'ai prié) ; copie au membre sans boutons morts ; sujet de la copie avec « Partenaire de
  Redevabilité » en entier ; bienvenue (PRO expliqué, rien prélevé) ; jour 3 (bouton « Passer le test DISC », plus de
  faux témoignage) ; jour 9 (Intendance ajoutée) ; « station » → « séance » ; « (test DISC) » ; fin d'essai et fin
  d'abonnement plus claires ; e-mail « Votre plan » : un bonjour, plus de mots anglais ni de « Axe non configuré ».
- **Reste** : le Plan d'Intendance n'a pas de version e-mail dédiée (sa page part telle quelle) ; se désabonner de
  « Revue de couple mise à jour » coupe aussi le rappel de revue du mois ; identité et adresse de l'éditeur dans les
  e-mails après la création de la structure juridique.
- **En production**, après déploiement, le fondateur lance pour les parcours déjà chargés :
  `app:academie:remplacer-phrase tous --fichier=content/academie/reformulations-livre.yaml --lecons` (aperçu), puis
  avec `--enregistrer`.
- **Piège connu** : `DosProtectionTest::testRemindersAreProcessedInBatchesWithoutSkippingAnyone` manque de mémoire
  (données de débogage de Doctrine), même sans ces changements : la base de test grossit à chaque passage. À traiter
  (vider la base de test, ou désactiver le profileur Doctrine dans ce test).

## 27/11/2026 — Accueil connecté réorganisé (Note rapide retirée)

- **Déployé le 27/11/2026** (accord du fondateur) : pages contrôlées, aucune erreur au journal du serveur.

Demande du fondateur : « est-ce nécessaire de mettre les notes ? », puis, à titre exceptionnel, accord pour **retirer
la Note rapide** de l'accueil (`templates/dashboard/index.html.twig`) et faire le reste.
- **Note rapide retirée de l'accueil** (exception à la charte, accord explicite) : elle doublait le Journal. Un lien
  « Noter une pensée » (texte `accueil.noter`) dans la carte du jour ouvre `/journal#ecrire` : la zone d'écriture du
  Journal prend le curseur. Rien n'est perdu : l'écriture du Journal et l'API `/api/journal/entries/create` restent.
- **Carte du jour plus compacte** : guillemets français autour du verset, plus de pastille décorative vide, plus de
  tiret seul quand aucun rituel n'est prévu (les chiffres n'apparaissent que s'il y a des rituels ou une série).
- **Un seul bloc** « Ma prochaine étape » : les premiers pas (barre, liste, essai PRO) sont dans la même carte (plus de
  doublon) ; le bloc « Vos premiers pas » seul ne s'affiche que s'il n'y a pas de prochaine étape.
- **Ordre** : bonjour, prochaine étape, défis, rituels, raison d'être et échéances, parcours de 90 jours, date de
  naissance (bandeau en bas). Espacements resserrés sur ordinateur.
- Tests : `DashboardTest::testHomeIsFocusedOnTheDay`, `PlanRubricsTest` adapté. Vérifié en local sur ordinateur et
  téléphone.

## 27/11/2026 — Parcours vitrine « Sous pression » (les cinq pressions et dire non)

Idée et tableau du fondateur : « Apprendre à dire non » et déconstruire les cinq « drivers » (Taibi Kahler, analyse
transactionnelle, 1974 ; citée comme source, jamais « PCM », marque déposée). Demandes : Plan de Croissance et Plan
d'Hygiène, contenu « eyes opener », parcours vitrine soigné, visuels, histoires bibliques racontées sans présumer.
- `content/academie/sous-pression.yaml` : 8 séances (2 modules), noms français (« Sois parfait », « Fais plaisir »,
  « Dépêche-toi », « Sois fort », « Fais des efforts » ; l'anglais une seule fois, séance 1), place CROISSANCE + plans
  [HYGIENE], accès PRO (à confirmer : parcours vitrine), 16 questions, exercices reliés (Journal, Croissance, Rituel,
  Hygiène), un temps « Méditer » par séance, 10 schémas d'atelier fournis dans le fichier + `chronos-kairos` et
  `oscillation`. Histoires racontées en entier : baptême de Jésus, talents, Saül, Pilate, Sara et Agar, Lazare, Moïse et
  Jéthro, Élie, Gethsémané, la tour inachevée, Néhémie, Capharnaüm (Marc 1), Daniel. Versets Louis Segond 1910.
- Import : `diagrams:` et illustrations locales (voir `docs/modules/academie.md`). Chargé en brouillon en local et relu
  dans l'aperçu. Déployé le 27/11/2026 (fichier et illustrations sur le serveur, `--verifier` OK) ; **chargement en
  production à faire par le fondateur** (commande `app:academie:import content/academie/sous-pression.yaml`), puis relecture et publication dans le studio.
- Illustrations peintes (accord du fondateur) : générées avec l'outil d'images connecté (offre gratuite), fichiers dans
  `content/academie/sous-pression/` (vignette « porte ouverte », séance 1 « cinq rubans », séance 2 « talent enterré »).
  L'offre gratuite s'est arrêtée à 3 images par jour : **6 restent à faire** (séances 3 à 8 : cadeaux empilés, prière à
  l'aube, Élie sous le genêt, muraille achevée, carrefour, table de Daniel), consignes de dessin dans la conversation
  du 27/11/2026 (même style : gouache, vert sauvage, crème, lumière dorée, silhouettes sans visage, 16:9).

## 27/11/2026 — Studio : écrire « comme dans Word » ; exporter un parcours (PDF, Word, fichier)

- **Déployé le 27/11/2026** (accord du fondateur) : PhpWord installé sur le serveur (création d'un .docx vérifiée, WebP lu par GD), route d'export et script de l'éditeur en ligne, aucune erreur au journal.

Demandes du fondateur : « plus de * pour gras ou tiret » dans le Studio (garder l'aperçu), et exporter un cours en
plusieurs formats. Détail : `docs/modules/academie.md` (« Écrire comme dans Word », « Exporter un parcours »).
- **Éditeur** : `assets/js/ks-rich-text.js` + `templates/academie/admin/lesson.html.twig` (blocs paragraphe, liste,
  citation, encadré en zone mise en forme ; coller depuis Word nettoyé). Même Markdown enregistré qu'avant. Un bloc à la
  mise en forme particulière reste en texte (rien ne se perd). Essayé dans le navigateur (saisie, gras, liste, liste
  numérotée, coller depuis Word) sur une copie de la page ; vérifié hors dépôt sur les 341 blocs livrés.
- **Export** : `CourseExporter`, route `admin_academie_export`, menu « Exporter » (`course.html.twig`). PDF et Word
  relus page par page sur trois parcours locaux (images, encadrés, questions, exercices). Nouvelle dépendance
  **phpoffice/phpword** (ext zip, xml, gd présentes sur le serveur). L'import lit `video:` et `hidden:`.
- **Livre** : pas d'éditeur dans l'application (voulu) ; le fondateur demande ses changements, l'IA modifie le
  manuscrit (`livre-et-ressources/sources/livre/manuscrit.md`), lance `app:livre:sync` et déploie avec accord.
- Pièges : PhpWord ignore le style `width` des images (attributs `width`/`height` posés) et les largeurs en % des
  tableaux selon les lecteurs (encadrés en 480pt). `Settings::setOutputEscapingEnabled(true)` : PhpWord échappe le texte.
- Reste possible : tableaux sans symboles (éditeur de tableau), présentation du parcours et consignes aussi en zone mise
  en forme, import d'un fichier de parcours depuis le studio (aujourd'hui en ligne de commande).

## 26/11/2026 — « Le But de Dieu pour ma vie » ; impression complète du Plan de Vie

- **Déployé le 26/11/2026** (accord du fondateur) : pages contrôlées, aucune erreur au journal du serveur. Le parcours, déjà publié, reste à corriger par le fondateur dans le studio (voir ci-dessous).
- **Formulation** (demande du fondateur) : jamais « Votre But de Dieu » dans l'application, mais « le But de Dieu pour
  ma vie » : `DashboardData` (accueil) et le parcours `content/academie/parcours-plan-de-vie.yaml` (titre de la 1re
  séance, présentation, consigne). Le texte du livre (« ton But de Dieu ») n'est pas touché.
  En production, le parcours est en fait **déjà publié** (`--remplacer` refusé le 27/11/2026 : « Un parcours publié
  porte déjà cette adresse »). `--textes` ne convient pas non plus (il ne touche que le texte des leçons, et le titre
  renommé change l'adresse de la leçon). Reste à corriger à la main dans Admin › Académie : présentation du parcours,
  titre de la 1re séance (« Votre But de Dieu » → « Le But de Dieu pour ma vie »), consigne d'écriture de cette séance.
- **Commande de correction** (27/11/2026, demande du fondateur) : `app:academie:remplacer-phrase` remplace une phrase
  exacte dans les titres, la présentation et les consignes d'un parcours même publié (jamais le texte des leçons ni les
  adresses ; aperçu sans `--enregistrer`). Pour « Mon Plan de Vie », deux passages : « Votre But de Dieu » puis
  « votre But de Dieu ». Doc : `docs/modules/academie.md`. **Déployée le 27/11/2026** (accord du fondateur) : commande présente
  sur le serveur, pages contrôlées, aucune erreur au journal. Lancée par le fondateur le 27/11/2026 : titre, présentation et consigne corrigés en production.
- **Règle de dessin** : les cases ☑/☐ ajoutées aux jalons imprimés (`visualize.html.twig`) étaient refusées par
  `DesignRulesTest` (pas d'émoji) ; remplacées par des icônes Lucide `check-square` / `square`. Ce test échouait donc
  déjà dans la version déployée le 26/11 (sans effet pour les membres, les cases s'affichaient).
- **Impression du Plan de Vie** (« je ne vois pas tous les détails ») : sur `visualize.html.twig`, l'en-tête et le pied
  en `position: fixed` recouvraient le haut et le bas de chaque page à partir de la 2e (titres et objectifs cachés),
  et le message « Plan de Vie envoyé avec succès » s'imprimait sur chaque page. Retirés à l'impression ; les titres de
  rubrique restent avec leur contenu. Les objectifs imprimés et le PDF téléchargeable donnent maintenant priorité,
  mesure, progression et jalons, comme la page. Test : `tests/PlanDeVie/PlanPrintViewTest.php`.

## 26/11/2026 — Parcours des tests jamais essayés (DISC, Type, Profil complet, Ennéagramme, Hygiène, PDF)

- **Déployé le 26/11/2026** (accord du fondateur) : pages contrôlées, aucune erreur au journal du serveur.
Passés en local avec le compte de test, résultats et PDF lus page par page. Corrigé :
- **PDF du Plan de Vie** : la rubrique « Profil » affichait le résultat brut des tests (`{"D":34,…}`, et pour l'Hygiène
  un long bloc qui débordait de la page). `PlanDataProvider` donne maintenant un résumé lisible (les trois dimensions
  les plus fortes) et lit les notes de l'Hygiène et de l'Équilibre sous `axes` (sur 10, ramenées en %) ; la carte de
  l'écran en profite aussi. Mots alignés sur les rapports : Dominant/Influent/Stable/Conforme, Conscience,
  Sensibilité émotionnelle ; « 3 w4 » devient « 3, aile 4 ». Test : `tests/PlanDeVie/PlanTestResultsReadableTest.php`.
- **Rapports de tests (PDF)** : l'avertissement « Vous avez répondu très vite » apparaissait après la page de garde
  (page 2 presque vide) puis une 2e fois (DISC). Il n'apparaît plus qu'une fois, en haut de « L'essentiel en une page »
  (`report/_essentials.html.twig`) : DISC passe de 20 à 19 pages.
- **Questionnaires** : des clics rapides sur « Suivant » pouvaient dépasser la dernière page (« Page 15 sur 10 », plus
  de bouton pour envoyer). Garde dans `assessment/take.html.twig` (et « Continuer » de l'accueil, `onboarding`).
- **Audit Hygiène** : le rapport annonçait « 24 habitudes » et « vingt-quatre questions » pour 30 questions ; le nombre
  vient de la base, il n'est plus écrit en dur. La consigne « Répondez à toutes les questions » disparaît une fois tout
  répondu (`personnalite/test.html.twig`).
- Ennéagramme PDF : un espace avant « Pour grandir » quand le verset final s'y place.

Rien à corriger : Type, Profil complet, synthèse « Mon profil KIINI SAWA », Plan de Croissance (PDF).
À signaler au fondateur : les fiches bibliques des rapports portent « Fiche en cours de relecture. » ; l'assistant du
Plan de Vie propose encore « Névrosisme », « Conscienciosité » dans la liste Big Five (`wizard.html.twig`, l. 665+).
Non testé : reçus PDF (abonnement, organisation) faute de paiement sur le compte de test.

## 26/11/2026 — Intendance sans rechargement ; séances guidées dans l'appli (« Tout ce qui reste »)

- **Déployé le 26/11/2026** (accord du fondateur) : pages contrôlées (accueil 200, /login 200, Intendance, Partenaires, Organisation 302 hors connexion, API 401 sans jeton), aucune erreur au journal du serveur. L'appli mobile (séances) attend une nouvelle version publiée.
- **Plan d'Intendance** : ajouter, enregistrer, retirer un élément, marquer une action faite se font en arrière-plan
  (script de `templates/plan_d_intendance/index.html.twig`, conteneur `[data-stewardship-page]`) : la page renvoyée
  remplace le contenu, l'écran reste à sa place, l'élément ajouté vient à l'écran, ouvert. Sans script ou en cas
  d'erreur : envoi normal, comme avant. **Pièges** : un champ nommé « action » masque `form.action`
  (`getAttribute('action')`) ; défilement fixé dans `requestAnimationFrame`, sans animation.
- **Bogues trouvés en production et corrigés** : enregistrer un élément d'Intendance avec « Aucun objectif précis »
  renvoyait une erreur 400 (`InputBag::getInt('')` lève une exception) ; même cas pour « Aucun accompagnateur » d'une
  organisation et les places. Les messages `warning` ne s'affichaient nulle part : ajoutés à `_flashes.html.twig`
  (qui a maintenant un conteneur `#ks-flashes` toujours présent).
- **Appli mobile (`mobile-v1`)** : les séances des parcours de plan (`pratique.type = seance`) s'affichent et
  s'enregistrent : texte (+ horizon), lignes d'une rubrique, lignes par groupe (`src/academie/seance.ts`,
  `SeanceRubrique.tsx`) ; ce qui est déjà dans le plan s'affiche sans pouvoir être retiré. API : `rubrique.exemple`.
  Vérifié : `tsc`, 53 tests vitest. **Non vu dans le simulateur** : l'accès au simulateur attend l'accord du fondateur.

## 26/11/2026 — Points 3, 5, 7, 8 et 9 du parcours nouvel utilisateur (« Attaque tout »)

- **Point 5, anglais et jargon** : catégories Être/Faire/Avoir/Donner dans les blocs ajoutés de l'assistant (libellé
  envoyé dans `allLifeGoals`), fréquences des rituels (`HabitFrequency::label()`, formulaire, cartes, page des plans),
  axes de croissance (`axisLabel`), « page Rituels » dans l'agenda, exemples concrets et chrétiens (fini pitcher,
  masterminds, levée de fonds, consultant), « Binômes d'imputabilité » → Partenaires de Redevabilité, audit Hygiène,
  « Ex. : » partout, majuscule aux lignes des schémas du livre (affichage seulement, texte du livre intact).
  Garde-fou : `LexiconTest::testTemplatesDoNotShowEnglishOrJargon`.
- **Point 3, fin du Plan de Vie** : l'assistant complet mène à `/plan-de-vie?onglet=analysis` avec la carte « Bravo »
  (flash `plan_bravo` : score de cohérence et 3 premières pistes). Bouton de l'accueil : « Enregistrer mes fondations ».
- **Point 7, relier aux plans** : rituel relié à un objectif de n'importe quel plan, Hygiène comprise (`link` =
  `GOAL|GROWTH|SKILL|HYGIENE|LEGACY:id`, un seul lien, contrôle d'appartenance) ; après création, l'enracinement s'ouvre
  (`?relier=`). Rapport Dons spirituels : « Ajouter à mon Plan de Vie (dons et talents) » (`TestAction` cible `talent`).
  Priorités d'Intendance reliées à un objectif = objectif soutenu (score) ; elles passent en revue de la semaine
  (`WeeklyReviewService::PLANS['INTENDANCE']`, l'appli mobile lit les plans sans liste fixe). Boussole 360 dans
  « Mes tests » (compte dans la progression) ; « Mon profil » dit « N des 5 tests qui la nourrissent ».
- **Point 8, livre** : « Lire le chapitre » passe `?retour=` (adresse du site seulement, testé contre les redirections
  ouvertes) ; fin de chapitre : « Revenir à mon plan et écrire » (ferme l'onglet s'il a été ouvert par le lien).
  Encart de la page Plan de Vie : chapitre 2 « Le Plan et la Providence » au lieu de « Comment lire ».
- **Point 9, détails** : « e-mail » partout ; prénom non redemandé à l'accueil (départ à l'étape 2) ; valeurs
  suggérées surlignées ; bandeaux de confirmation qui se ferment seuls (7 s) et bouton × ; pas de « 0/0 rituels » ; pas
  de raison d'être en double avec la carte « Bravo » ; Journal : type Prière (`ReflectionType::PRAYER`, aussi dans
  `QuickDay::JOURNAL_TYPES` donc dans l'appli), humeur affichée sur la note, humeurs en français ; agenda : fenêtre de
  tâche tenue dans l'écran, bouton Enregistrer réparé (son padding était annulé), confirmation « Tâche enregistrée pour
  le … » ; tests : réponses une par ligne et assez grandes sur téléphone, bouton final au-dessus de la barre du bas ;
  Équilibre de Vie et Hygiène de Vie dans la palette ; question 5 d'Équilibre qui nomme Dieu (migration
  `Version20261126150000`, et le profil Spiritualité) ; Abonnement : « Passer à PRO » et lien vers
  contact@kiinisawa.com tant que le paiement n'est pas ouvert ; Académie : « Ce que vous écrivez ici sera enregistré
  dans votre … » et « Bravo, c'est juste ! » ; barre du bas nommée pour les lecteurs d'écran ; Boussole : plus de
  surlignage collé au toucher, progression comptée sur les réponses, bouton « Voir mon résultat » amené à l'écran ;
  vitrine : l'offre Duo rappelle l'autre devise, le fuseau horaire ne force plus les francs CFA si la langue donne un
  pays ; Intendance : priorités en cartes sur téléphone.
- **Pas fait** : rechargement de la page Intendance à chaque ajout ; « blocs en retard » d'Aujourd'hui (non reproduit).
- **Validé par le fondateur (26/11/2026)** : la question 5 d'Équilibre de Vie qui nomme Dieu ; le chapitre 2 pour
  l'encart du Plan de Vie ; Journal : rien à changer (« un seul type surligné » était une remarque). Reste à relire :
  les nouveaux exemples de l'assistant.
- **Déployé le 26/11/2026** : migration `Version20261126150000` passée ; accueil, Boussole, chapitre 2 en 200, pages
  connectées en 302 vers la connexion, page inconnue en 404, offre Duo avec l'autre devise en ligne, aucune erreur au
  journal.

## 26/11/2026 — Une seule rubrique « Mes Partenaires de Redevabilité » (chantier 6)

- **Décision du fondateur (« Oui, fusionne »)** : « Partenaires » (réseau de membres, `/social`) et « Ma redevabilité »
  (engagements par e-mail, `/social/redevabilite`) ne font plus qu'une rubrique. Un Partenaire de Redevabilité est une
  personne, inscrite ou non ; sa fiche a deux volets : « Ce que je lui montre » (partage entre membres, `Connection`)
  et « Ce sur quoi … m'interpelle » (engagements, `AccountabilityCommitment`). Rien n'est supprimé, aucune donnée
  déplacée, pas de migration.
- **Fait** :
  - `Social\Service\PartnerDirectory` : `people()` regroupe partages et engagements par personne (clé `u<id>` pour un
    membre, `e<email>` sinon) ; `requestConnection()` (logique sortie de `SocialController::addConnection`, toujours
    utilisée par l'API) ; `hasAny()` pour le premier pas.
  - `/social` : titre « Mes Partenaires de Redevabilité », bouton unique « Inviter un Partenaire de Redevabilité »,
    onglet des fiches ouvert par défaut (puis Activité, Consulter leurs plans), demandes de partage en attente, « Je suis
    Partenaire de Redevabilité de… ». Carte d'engagement : `templates/social/_commitment.html.twig` (ancienne page
    `accountability/index.html.twig` retirée).
  - Invitation unique `/social/inviter` (`app_partner_invite`) : prénom, e-mail, et deux cases (« m'interpeller sur un
    objectif ou un rituel », « voir mes plans dans KIINI SAWA »). Le partage ne révèle jamais si un compte existe.
    L'engagement continue sur `/social/redevabilite/nouveau`, prérempli par la session (jamais d'e-mail dans l'adresse).
    Depuis une fiche : « Lui confier un engagement » (`?partenaire=<partage>` ou `?pour=<engagement>`).
  - `/social/redevabilite` renvoie vers `/social#partenaires` (liens des e-mails et notifications) ; les actions sur un
    engagement reviennent sur `/social#engagement-<id>`.
  - Menu Ensemble : une seule entrée « Partenaires de Redevabilité ». Premier pas « Inviter un Partenaire de
    Redevabilité » → `/social/inviter`, coché par un partage **ou** un engagement.
  - « Partenaire de Redevabilité » écrit en entier et en capitales partout (sauf `BoussoleContent` : texte comparé au
    moteur JavaScript d'origine par `BoussoleParityTest`, à changer des deux côtés si le fondateur le veut).
  - Lexique (`docs/lexique.md`) mis à jour.
- **Bogue trouvé en production et corrigé** : le formulaire d'engagement (« Voir ce qui sera envoyé ») ne faisait
  rien, Turbo refusant une réponse de formulaire qui n'est pas une redirection. Personne ne pouvait créer d'engagement
  depuis le site. Correctif : `data-turbo="false"` sur ce formulaire. **Piège général** : tout formulaire POST qui
  répond par une page (200) doit porter `data-turbo="false"`.
- **Tests** : `tests/Social/PartnersPageTest.php` (7) ; `AccountabilityTest` adapté. Vu à l'écran en local (bureau et
  375 px) : invitation → engagement prérempli → aperçu → fiche « Samuel · Par e-mail ».
- **Application mobile alignée (même jour, dépôt `mobile-v1`)** : l'onglet « Partenaires de Redevabilité » de l'écran
  Ensemble (`app/partenaires/index.tsx`) montre une fiche par personne (`src/partenaires/people.ts`, regroupement par
  `partnerKey`) avec ses engagements (`src/partenaires/CommitmentCard.tsx`, ex-écran « Ma redevabilité ») ; un seul
  bouton « Inviter un Partenaire de Redevabilité » ouvre `/social/inviter` sur le site (l'ancien champ e-mail de
  l'appli est remplacé, l'API d'invitation reste) ; « Lui confier un engagement » ouvre le formulaire prérempli ;
  `/redevabilite` renvoie vers `/partenaires` (anciennes notifications aussi) ; menu à une entrée. API : `partnerKey`
  sur les partages et les engagements, `inviteUrl` dans `/api/mobile/v1/redevabilite` (l'appli tolère leur absence).
  Vérifié : `tsc`, 50 tests vitest. **Non vu à l'écran** (pas de build lancé) ; `expo lint` n'est pas configuré
  dans le dépôt.
  API déployée le 26/11/2026 : API mobile en 401 sans jeton (normal), aucune erreur au journal.
- **Déployé le 26/11/2026** (pas de migration) : accueil et connexion en 200, `/social`, `/social/inviter` et
  `/social/redevabilite` en 302 vers la connexion, page inconnue en 404, aucune erreur au journal, correctif Turbo
  présent sur le serveur.

## 26/11/2026 — Premiers pas = parcours guidé ; une seule prochaine étape (chantier 4)

- **Question du fondateur** : « si on met les parcours à l'accueil, plus besoin des assistants ? Les premiers pas
  seraient les parcours ? » **Décision (« Oui, fais-le »)** : on garde les assistants (mode libre : seul endroit pour
  tout remplir et corriger : valeurs déclarées, contre-valeurs, croyances limitantes, échéances, stratégies, liens
  entre plans ; charte : non-régression), mais ils ne sont plus la porte d'entrée.
- **Fait** (seulement quand le parcours de plan « VIE » est publié ; sinon rien ne change) :
  `DashboardData::nextSteps` remplace « Poser vos fondations » et « Écrire votre vision » par « Poser votre Plan de Vie,
  séance après séance » (station et séance suivante, « Commencer » / « Reprendre » ; fait quand le parcours est fini
  ou que raison d'être et vision sont écrites) ; chaque premier pas a une clé (`data-first-step`) ; « Inviter un
  Partenaire de Redevabilité » en entier. `NextStep` (règle 0 bis) : le premier pas non fait est « Ma prochaine étape »,
  et « Ensuite » montre les premiers pas suivants : plus de doublon entre les deux cartes. Carte « Bravo » : bouton
  « Choisir mon parcours guidé » aussi dans ce cas.
- **Tests** : `PlanRubricsTest` (15) ; 623 tests verts. Vu à l'écran en local (375 px) : les deux cartes concordent.
- **Reste** : le premier pas « Partenaire de Redevabilité » mène encore à `/social` (réseau) et se coche avec une mise
  en relation : à revoir avec le chantier 6 (deux espaces à clarifier, décision du fondateur).
- **Déployé le 26/11/2026** avec le chantier 1 (pas de migration) : accueil, Boussole et connexion en 200, pages
  connectées en 302 vers la connexion, page inconnue en 404, aucune erreur au journal, nouveau script des assistants
  servi. Effet visible seulement après publication de « Mon Plan de Vie ».

## 26/11/2026 — Assistants des plans lisibles sur téléphone (chantier 1)

- **Demande du fondateur** : « commence par le point 1 » (`docs/A-FAIRE-parcours-nouvel-utilisateur.md`).
- **Fait** : `templates/plan_de_vie/wizard.html.twig` (classes `wizard-card`, `wizard-form`, `wizard-scroll` et règles
  sous 640 px : la carte suit la page, plus de hauteur fixe ni de défilement intérieur, listes d'objectifs dépliées,
  grilles en une colonne, marges réduites) ; `assets/controllers/wizard_controller.js` (chaque étape s'ouvre en haut,
  la page remonte au changement d'étape) ; `templates/shared/_cycle_figure.html.twig` (le schéma interactif des
  convictions débordait : colonnes `minmax(0, 1fr)`, mot long coupé). Test : `tests/PlanDeVie/WizardMobileLayoutTest.php`.
- **Vérifié à 375 px** sur les 13 étapes des 5 assistants : largeur de page 375, aucun élément qui dépasse, aucun
  défilement intérieur ; après « Ajouter » (Croissance), rien ne glisse ; « Suivant » ramène en haut et l'enregistrement
  automatique marche. Ordinateur inchangé (règles limitées au téléphone). 622 tests verts.
- **Déployé le 26/11/2026** (voir l'entrée suivante, plus haut).

## 26/11/2026 — Parcours guidés, lot 4 et « un seul message par jour »

- **Demande du fondateur** : « suite ? » (après le chargement des 5 parcours en brouillon en production).
- **Fait** (détail : `docs/modules/academie.md`, « Parcours de plan ») : `PlanJourneyMap` ; page du parcours de 90 jours
  avec « Vos six lignes » et « Séances guidées » par semaine (`JourneyController`, `templates/methode/journey.html.twig`) ;
  `Notifier::holdRemindersForSessionDay` appelé par `app:reminders:send` après l'envoi de l'Académie (désormais en
  premier).
- **Tests** : `PlanRubricsTest` (14), `SessionDayEmailTest` ; 621 tests verts. Vu à l'écran en local (375 px, onglet
  séparé : le fondateur utilisait le navigateur intégré) : six lignes aux couleurs des plans, pas de défilement
  horizontal.
- **Piège** : dans les tests, les e-mails du `Notifier` se comptent avec `getMailerMessages()` dans un `WebTestCase`
  (`assertEmailCount` ne les voit pas).
- **Déployé le 26/11/2026** (pas de migration) : accueil, Boussole et connexion en 200, `/parcours` et `/academie`
  redirigent vers la connexion (302), page inconnue en 404, aucune erreur au journal, `app:reminders:send` se charge.
- **Reste** : relecture et publication des 6 parcours par le fondateur ; écrans mobiles des séances (API prête,
  `type: seance`).

## 26/11/2026 — Parcours guidés, lot 3 : les cinq autres parcours de plan

- **Demande du fondateur** : « Oui, lot 3 ».
- **Fait** (détail : `docs/modules/academie.md`, « Parcours de plan ») : `PlanRubrics` couvre les 6 plans (8 nouvelles
  séances-rubriques) ; 5 parcours en premier jet (`content/academie/parcours-plan-*.yaml`, 11 séances, PRO).
- **Pièges** : l'assistant efface aussi les **liens** vers les objectifs du Plan de Vie et la **liste sœur** d'une même
  étape (compétences/connaissances, phrase d'éternité/déplacement de trésor) : tout est renvoyé. Les tests le vérifient.
- **Tests** : `PlanRubricsTest` (13 tests) ; 619 tests verts. Vu à l'écran en local (375 px, compte de test passé en
  essai PRO dans la base locale) : « Par où commencer ? » montre les 6 parcours dans l'ordre du livre ; séance
  d'inventaire de l'Intendance enregistrée et visible dans le plan ; boutons longs repliés dans la carte.
- **Déployé le 26/11/2026** (pas de migration) : accueil, Boussole et connexion en 200, page inconnue en 404, aucune
  erreur au journal, les 5 fichiers de parcours présents sur le serveur (pas encore chargés).
- **Reste** : chargement en production puis relecture et publication par le fondateur ; lot 4 (parcours de 90 jours) ;
  « un seul message par jour toutes sources confondues ».

## 26/11/2026 — Parcours guidés, lot 2 : rendez-vous, brouillon, Boussole

- **Demande du fondateur** : « Tu peux attaquer ? » (après le chargement en brouillon de « Mon Plan de Vie » en
  production par le fondateur lui-même).
- **Fait** (détail : `docs/modules/academie.md`, « Parcours de plan ») : e-mail quotidien au vocabulaire « séance »
  (`AcademyPaceMailer`, `templates/academie/email/seance.html.twig`) ; brouillon serveur des séances
  (`CourseEnrollment::drafts`, route `app_academie_draft`, script dans `_practice.html.twig`) ; proposition du parcours
  dans « Et maintenant ? » du résultat de la Boussole (`BoussoleController`, code `boussole.suite.parcours`).
- **Tests** : `PlanRubricsTest` (10 tests) ; 616 tests verts. Vu à l'écran en local (375 px) : brouillon enregistré
  pendant la frappe puis repris après rechargement, console propre.
- **Piège** : `XssHardeningTest` refuse `|json_encode|raw` dans un gabarit : utiliser `|json_safe`.
- **Déployé le 26/11/2026** (migration `Version20261126081226` appliquée) : accueil, Boussole et connexion en 200, page
  inconnue en 404, aucune erreur au journal. « Mon Plan de Vie » est chargé en production **en brouillon** (par le
  fondateur) : rien de visible pour les membres tant qu'il n'est pas publié.
- **Reste** : « un seul message par jour toutes sources confondues » (proposition § 5) non fait ; lots 3 (cinq autres
  parcours de plan et leurs rubriques) et 4 (parcours de 90 jours).

## 26/11/2026 — Parcours guidés, lot 1 : « Mon Plan de Vie » séance après séance

- **Demande du fondateur** : après l'étape 1, « passe à la suite, n'attends pas » (lot 1 de
  `docs/PROPOSITION-parcours-guides.md`, décisions du § 9).
- **Fait** (détail : `docs/modules/academie.md`, « Parcours de plan ») : genre de parcours `PLAN` (migration
  `Version20261126070037`, studio, YAML `kind`) ; `PlanRubrics` (une séance écrit une rubrique entière du Plan de Vie via
  `LifePlanWizardSaver`, en ajoutant sans rien retirer) ; encadré `:::mediter` ; ligne de métro `_metro.html.twig` ;
  célébration et fin vers le plan ; rythme quotidien par défaut ; section en tête de `/academie`, page
  `/academie/par-ou-commencer`, règle 0 de `NextStep` (« Par où commencer ? » puis « Reprendre »), bouton de la carte
  « Bravo » ; API mobile `type: seance`. Contenu : `content/academie/parcours-plan-de-vie.yaml` (8 séances, extraits du
  livre vérifiés mot pour mot par programme).
- **Tests** : `tests/Academie/PlanRubricsTest.php` (7 tests) ; 613 tests verts.
- **Vérifié à l'écran en local** (375 px) avec un compte de test local (identifiants dans `var/dev-compte-parcours.txt`,
  non versionné) : accueil → carte « Bravo » avec « Choisir mon parcours guidé » → page « Par où commencer ? » →
  séance 1 (texte de l'accueil prérempli, « J'ai pris ce temps ») → enregistrement → séance 2 avec la ligne avancée →
  « Reprendre » sur Aujourd'hui. Pas de défilement horizontal.
- **Pièges** : l'assistant (`LifePlanWizardSaver::reconcile`) supprime ce qui n'est pas renvoyé : toujours renvoyer
  l'existant. Les tests qui publient un parcours de plan doivent le repasser en brouillon (`tearDown`), sinon
  « Ma prochaine étape » change pour les autres tests. La route `/academie/par-ou-commencer` a `priority: 10` (sinon
  `/academie/{slug}` la prend).
- **Déployé le 26/11/2026** (migration `Version20261126070037` appliquée) : accueil, Boussole et connexion en 200, page
  inconnue en 404, aucune erreur au journal du jour. Le parcours n'est **ni chargé ni publié** en production : rien ne
  change pour les membres tant que le fondateur ne l'a pas fait.
- **Reste** : relecture du contenu par le fondateur (prières d'une ligne, découpage) ; confirmer l'assouplissement
  « raison d'être / Vision » pour les parcours de plan ; e-mail du rythme encore au vocabulaire « leçon » ; écrans
  mobiles ; lots 2 à 4.

## 26/11/2026 — Remises en ordre avant les parcours guidés (étape 1)

- **Erreur JavaScript entre deux pages sans rechargement (Turbo)** : « Identifier 'allLifeGoals' has already been
  declared ». Cause : un `const`/`let` au premier niveau d'un `<script>` en ligne, rejoué par Turbo dans la même
  fenêtre. Même défaut trouvé dans `personnalite/test.html.twig` (`currentIndex`, `total`… : passer d'un test à
  l'autre cassait les boutons) et dans deux pages d'administration des tests (`csrfTokens`). Remplacés par `var`.
  Garde-fou : `tests/Shared/InlineScriptTurboTest.php` refuse tout `const`/`let` au premier niveau d'un script en ligne
  (utiliser `var`, `window.x` ou une fonction anonyme `(() => { … })()`).
- **Promesses du gratuit sur le résultat de la Boussole** (« 6 plans dans votre espace gratuit », « vos 5 tests
  approfondis ») : le texte suit désormais l'offre réelle (`BoussoleController` passe `essaiJours` et `testsGratuits`
  depuis `Entitlements`) : Plan de Vie gratuit, essai PRO de N jours à l'inscription (si réglé), tests gratuits nommés.
  Textes modifiables : `boussole.suite.priorite`, `boussole.suite.essai`, `boussole.suite.loin_titre`,
  `boussole.suite.tests_gratuits`, `boussole.suite.tests_pro`. Test : `BoussoleWebTest::testResultPromisesOnlyTheRealFreeOffer`.
  **Texte à faire valider par le fondateur.**
- **Passations Équilibre/Hygiène fausses** : le défaut existait depuis le 15/11 (avant la mise en ligne) : toutes les
  passations de ces deux tests enregistrées avant le déploiement du 26/11 sont à 0. Le comptage en production n'a pas
  pu être fait par l'IA (accès à la base refusé) : commande à lancer par le fondateur, voir le message de fin de
  chantier. Rien n'est supprimé.
- **Déployé le 26/11/2026** avec le lot 1 : nouveau texte de la Boussole vu en ligne (Plan de Vie gratuit, essai de
  14 jours, « dont DISC et Dons spirituels gratuitement »). Texte à valider par le fondateur ; vérification à l'écran
  avec le compte « Testeur » toujours en attente.

## 26/11/2026 — Proposition : remplir ses plans par parcours guidés

- **Ressenti du fondateur** après avoir essayé : découragé, enchaînement qui n'aide pas, aucune vue d'ensemble du
  remplissage. **Proposition** : `docs/PROPOSITION-parcours-guides.md` (6 parcours de plan + parcours de 90 jours ;
  séance en 5 temps ; ligne de métro ; rendez-vous par e-mail ; réutilise l'Académie, `Journey` et
  `LifePlanWizardSaver`). **Validée le 26/11/2026** : proposés à la fin de l'accueil, contenu repris du livre, méditation en simple invitation, une séance par jour par défaut, dans l'Académie (« parcours de plan ») avec raccourci « Par où commencer ? » sur Aujourd'hui, premier jet écrit par l'IA (§ 9). Prochaine étape : lot 1. Ajoutée en « Priorité 0 » de
  `docs/A-FAIRE-parcours-nouvel-utilisateur.md`.

## 26/11/2026 — Passation : feuille de route des corrections du parcours « nouvel utilisateur »

- **À lire en premier par l'IA suivante** : `docs/A-FAIRE-parcours-nouvel-utilisateur.md` (déjà fait, reste à vérifier,
  9 chantiers classés avec fichiers, pistes et tests), puis le rapport `docs/parcours-nouvel-utilisateur-2026-11-25.md`.

## 26/11/2026 — Correction des deux bugs graves du parcours « nouvel utilisateur »

- **Plan de Transmission en erreur 500** (journal prod : `UniqueConstraintViolationException … UNIQ_DD2DC8E9A76ED395`) :
  `LifePlanWizardSaver` créait le plan avec `(new PlanDeTransmission())->setUser($user)` sans renseigner
  `$user->planDeTransmission` ; le 2ᵉ bloc de la même étape (projets après phrase d'éternité) ne le voyait pas et en
  persistait un second. Même défaut latent pour Croissance (étapes 9 et 10 ensemble) et Hygiène. Corrigé : helpers
  `planDeCroissance()`, `planDeTransmission()`, `planDHygiene()` qui passent par `User::setPlanDe…()`.
  Test : `tests/PlanDeVie/WizardFirstSaveTest.php`.
- **Équilibre de Vie à 0/10** (et audit Hygiène de Vie touché) : dans `templates/personnalite/test.html.twig`, le champ
  caché `answers[catégorie]` était dans la boucle des 10 boutons ; le dernier (vide) écrasait la réponse, `(int) ''` = 0.
  Champ sorti de la boucle ; `PersonalityController::submit` ignore les réponses vides et refuse un envoi incomplet.
  Test : `tests/Personnalite/ScaleAnswersTest.php`. 604 tests verts.
- **Reste** : les passations Équilibre/Hygiène déjà enregistrées depuis la mise en place de ce gabarit sont fausses
  (à repasser).
- **Déployé le 26/11/2026** : correctifs présents sur le serveur, accueil en 200, aucune erreur critique au journal.
  Vérification à l'écran (Transmission, Équilibre) en attente : la session du compte de test a expiré.

## 25/11/2026 — Parcours « nouvel utilisateur » en production (test à l'écran, utilisateur assidu)

- **Demande du fondateur** : se comporter comme un nouvel inscrit sur kiinisawa.com, à l'écran (téléphone puis
  ordinateur), et remplir les 6 plans comme un utilisateur très assidu. Compte réel créé (prénom « Testeur ») ; le
  fondateur a tapé lui-même le mot de passe et le code.
- **Rapport** : `docs/parcours-nouvel-utilisateur-2026-11-25.md` (carnet étape par étape, top 10) + captures
  `docs/parcours-nouvel-utilisateur-2026-11-25/`. Aucun code modifié.
- **Bugs graves trouvés** : (1) Plan de Transmission, `POST /plan-de-vie/assistant?step=11&single=0&plan=TRANSMISSION`
  → 500 à chaque essai, rien enregistré, aucun message (voir `var/log/prod-2026-11-25.log`) ; erreur JS
  « allLifeGoals has already been declared » en navigation Turbo entre assistants. (2) Test Équilibre de Vie :
  rapport à 0,0/10 partout malgré des réponses 4 à 8 (« consulter un médecin »).
- **Reste** : corriger le top 10 du rapport selon le choix du fondateur ; e-mails reçus par le compte à confirmer.

## 25/11/2026 — Page de connexion : panneau du livre, œil du mot de passe, champs préremplis

- **Remarque du fondateur** (capture de la connexion sur ordinateur) : champs bleu pâle, grand vide en bas.
- **Fait** (`templates/compte/_auth_layout.html.twig`, toutes les pages d'entrée) : sur ordinateur (≥ 1024 px), couverture
  du livre, Jérémie 29:11 et une phrase sur la méthode à côté du formulaire (codes `connexion.verset`,
  `connexion.verset_ref`, `connexion.aside`) ; bouton œil pour afficher ou masquer le mot de passe (petit script sans
  dépendance) ; champs préremplis par le navigateur en vert très pâle (`:-webkit-autofill`, aussi dans `app.css`) ;
  « Adresse e-mail ».
- **Déployé le 25/11/2026** : panneau, œil et libellé vérifiés en ligne, console et journal sans erreur.
- **Reste** : la couleur des champs préremplis n'a pas pu être vue (le navigateur de test ne les remplit pas).

## 25/11/2026 — Suite du contre-audit visuel : vérification par une autre IA

- **Trois points signalés, confirmés et corrigés** :
  - appli mobile : la leçon n'affichait ni images, ni encadrés, ni schémas. `mobile-v1/src/academie/lecture.ts`
    (`htmlEnBlocs` lit `aside.academie-encadre`, `img` du studio, `figure.academie-schema` → cartes) et
    `src/components/academie/BlocsLecon.tsx` (affichage aux couleurs du site) ; test dans `__tests__/academie.test.ts` ;
  - site : classes Tailwind `slate-*` et `gray-*` redéfinies sur les neutres du livre (`assets/styles/app.css`, `@theme`) ;
    gris bleutés codés en dur retirés des 5 vues `visualize.html.twig` ;
  - mobile : trois couleurs du couple écrites en `color="#…"` (ma recherche ne visait que les apostrophes).
- **En plus** : Bilan, le bouton flottant « Bilan Hebdomadaire » recouvrait le contenu et doublait l'action principale ;
  il devient un bouton secondaire en fin de page (même fonction `openWizard()`).
- **Déployé le 25/11/2026** : pages publiques en 200, feuille de styles en ligne à jour, journal sans erreur.
- **Reste** : 21 gabarits contiennent encore des gris bleutés codés en dur (`#64748b`, `#e2e8f0`…), mineur ; leçons
  mobiles à voir sur un vrai téléphone.

## 25/11/2026 — Contre-audit visuel puis corrections (lots 1 à 8)

- **Demande du fondateur** : contre-audit visuel de toute l'application (cohérence, beauté, parcours). Rapport :
  `docs/audit-visuel-2026-11-25.md` (captures dans `docs/audit-visuel-2026-11-25/`). Puis « Lots 1, 2 et 3 » et
  « après tu lances les autres lots, n'attends pas ma validation ».
- **Fait** (détail et captures avant/après : section 6 du rapport) :
  - plans : `plans.html.twig` passait le plan initial avec `|json_safe` dans un attribut `x-init` entre guillemets
    doubles → code brut affiché et page bloquée sur le hub. Test `PlanPagesOpenOnTheirPlanTest`.
  - logo unique `shared/_logo.html.twig` ; icônes PNG recolorées (`#0F766E` → `#2E6B53`), manifeste, cache du service
    worker `ks-v4` ;
  - `_auth_layout`, `onboarding`, `wizard`, `legal/_layout`, page d'erreur : fond clair + bandeau vert ;
  - largeurs `--page-reading/standard/wide` (`_design_tokens`) ; couleurs vives de Tailwind redéfinies dans `@theme` ;
  - Bilan : une action principale ; Journal : en-tête d'abord ; Plan de Vie et plans : en-tête commun ;
  - onboarding → `/dashboard` avec une carte « Bravo » (flash `welcome` : raison d'être, valeurs, objectif) ; l'analyse
    de cohérence devient des « pistes » dorées (`RegistrationTest` mis à jour) ;
  - `.ks-scroll-row`, `.ks-label` en minuscules, encart `methode/_panel` en deux lignes ;
  - Revue du mois vide : `MonthlyReviewEmptyStateTest` ; point d'or « Journée tenue », paliers de série ;
  - e-mails : palette du livre, logo, « e-mail » ;
  - mobile (dépôt `mobile-v1`, commit séparé) : `type.eyebrow` / `type.screenTitle` dans `src/theme/tokens.ts`.
- **Tests** : 599 (web), mobile `tsc` 0 erreur et 46 tests.
- **Pièges** : `|json_safe` dans un attribut entre guillemets doubles casse l'attribut (écrire l'attribut entre
  apostrophes ou passer une chaîne JS) ; dans les captures pleine page de Playwright, les éléments fixés (toast, barre
  du bas) apparaissent au milieu : ce ne sont pas des défauts ; un élément `position: absolute` (ex. `.sr-only`) dans
  un cadre `overflow-x: auto` non positionné fait déborder la page.
- **Déployé le 25/11/2026** (`bin/ops/envoyer-hostinger.sh`) : pages publiques en 200, page introuvable en 404, nouveau
  logo et pages claires visibles en ligne, journal du serveur sans erreur, console du navigateur propre.
- **Reste** : voir la fin de la section 6 du rapport (mobile sur vrai téléphone, Boussole connecté hors
  menu, vitrine longue, doublon « prochaine étape »).

## 25/11/2026 — Académie : parcours en cartes à vignette et page de présentation visuelle

- **Demande du fondateur** : « que les parcours s'affichent avec une image vignette… et quand on clique, une description
  et les plans que cela couvrirait, ainsi que le programme du parcours. Au max visuel. » Maquette (captures
  `../captures-academie-vignettes/avant/` et `maquette/`), accord « Oui, construis-la ».
- **Fait** (détail : `docs/modules/academie.md`, « Vignettes et page de présentation ») : catalogue en cartes à vignette
  (image du studio ou vignette dessinée aux couleurs du plan avec son icône et un mot), pastilles des plans ; page d'un
  parcours avec bandeau, une seule action principale, chiffres, plans travaillés (plan principal + plans déduits des
  exercices + plans ajoutés dans le studio ; Rituels et Journal à part ; Sanctuaire du Couple toujours à part), programme
  détaillé avec progression. L'aperçu du studio montre la même page. Studio : encadré « Vignette et plans couverts »
  avec aperçu de la carte. YAML : `cover`, `cover_word`, `plans`. Mobile : API et écrans alignés.
- **Rien retiré** : rythme, notes, accès PRO, parcours retiré, Boussole 360 après la fin, filtres, recommandation.
- **Migration** : `Version20261125061749` (3 colonnes facultatives sur `academy_course`).
- **Tests** : `AcademyCoverTest` (6 tests), `MobileAcademyTest` complété ; mobile : `tsc` 0 erreur, Vitest 46 tests.
- **Vérifié en local** (ordinateur 1280 px, téléphone 375 px) : catalogue, page d'un parcours, aperçu du studio, envoi
  du mot et des plans dans le studio, pas de défilement horizontal, console sans erreur.
- **Reste** : les parcours en ligne n'ont pas encore de vignette ni de mot (à renseigner dans le studio : « De la
  productivité à la fécondité » → mot « Fécondité » proposé) ; écrans mobiles non vus sur un vrai téléphone ; le
  champ fichier du navigateur affiche son texte d'origine (« Choose File » selon la langue du navigateur).

## 25/11/2026 — Application mobile : deux raccords de l'audit global (C1, T1) avant Google Play

- **C1** : réglage « Saviez-vous que… » (`notifyTips`) dans `mobile-v1/app/notifications.tsx` (type `NotificationPreferences`,
  libellé `fr.notifications.notifyTips` repris du profil web). L'API l'exposait déjà (`MobileNotificationController`).
- **T1** : `mobile-v1/src/notifications/routing.ts` ouvre `/boussole` et `/academie` (catalogue, `/academie/{parcours}`,
  `/academie/{parcours}/{leçon}`) dans les écrans natifs ; tout autre chemin sous `/academie` (images, actions POST) → catalogue.
- Tests : `__tests__/notifications.test.ts` (44 tests mobile, `tsc` 0 erreur). Rien à déployer côté serveur.
- **Reste** : voir les écrans récents sur un vrai téléphone, puis `EXPO_PUBLIC_API_URL=https://kiinisawa.com` et premier build Play Store.

## 24/11/2026 — Feedback nourricier : la page de la personne invitée devient une vraie porte d'entrée

- **Demande du fondateur** : « que le professionnalisme de la page vende ; c'est quoi KIINI SAWA, pourquoi le feedback,
  les trois témoins, l'enchaînement du feedback… ça peut l'amener à créer aussi son compte ». Page concernée : celle
  que la personne invitée ouvre depuis WhatsApp ou l'e-mail, sans compte (`/avis/{jeton}`, merci, lien terminé).
  Proposition avec maquette (captures `../captures-page-invitee/maquette/`), accord « Oui, réalise-la ».
- **Fait** (détail : `docs/modules/feedback.md`) : accueil « [prénom] vous demande d'être son témoin » + KIINI SAWA en
  une phrase + une seule action ; « Pourquoi votre regard compte » (livre, chapitres 12 et 23, mot pour mot) ; schéma
  des trois témoins **réutilisé** (`_temoins.html.twig`, ouvert) ; « Comment ça se passe » (étapes, temps,
  confidentialité, ce que la personne en retire) ; questionnaire en 4 étapes avec barre de progression (sans
  JavaScript : tout s'affiche) ; merci avec citation du chapitre 12 puis invitation (Boussole 360 gratuite et sans
  compte en action principale, création de compte, découverte) ; page « lien terminé » soignée ; aperçu WhatsApp
  « [prénom] vous demande d'être son témoin ». Aucune question ni protection retirée (CSRF, piège, limites).
- **Codes de textes** : nouveaux codes quand le sens change (`feedback.public.accueil_titre`, `accueil_intro`,
  `temoins_principe`, `feedback.apercu.titre_temoin`, `description_temoin`) pour qu'un texte déjà retouché dans
  l'administration ne s'affiche pas à contresens.
- **Partagé** : `_discover.html.twig` sert aussi après une confirmation de test (DISC, dons) : la Boussole 360 y devient
  aussi l'action principale.
- **Tests** : `FeedbackTest::testGuestPageWelcomesExplainsAndInvites`, `testGuestPagesQuoteTheBookWordForWord` ; titres
  mis à jour dans `testFriendsAnswerAndSummaryAppearsAfterThreeAnswers`.
- **Vérifié en local** (téléphone 375 px et ordinateur 1280 px, en visiteur) : 4 étapes, messages si une réponse
  manque, qualité ajoutée, envoi enregistré, merci, lien expiré (410), pas de défilement horizontal, console sans erreur.
- **Piège local** : le navigateur intégré est connecté sur `localhost` et `127.0.0.1` ; pour voir la page en visiteur,
  `invite.localhost` a été ajouté à `TRUSTED_HOSTS` dans `.env.local` (non versionné).
- **Reste** : vrai téléphone non essayé ; la page `/confirmer/{jeton}` (confirmation de test par les proches) garde
  l'ancien style et pourrait recevoir le même accueil.

## 24/11/2026 — Feedback nourricier : textes clarifiés pour une première lecture

- **Remarque du fondateur** : des formulations « bancales » et déroutantes pour qui découvre la page : « Le livre parle
  de… » (quel livre ?), « La méthode appelle cela… » (quelle méthode ?), et les phrases du livre au « tu » (« Un acte
  concret que tu as posé » : moi ? quand ? où ?), un exemple à la première personne sans dire qui parle.
- **Fait** :
  - Page du proche (`form.html.twig`) : le livre est présenté une fois par son titre (*KIINI : Bâtis la vie pour
    laquelle tu as été créé*, « le livre KIINI »), plus de « la méthode », plus de citation au « tu ». Les trois témoins
    (`_temoins.html.twig`, mode public) suivent **un seul exemple**, à la troisième personne avec le prénom (« imaginons
    qu'Arlais se dise « je suis à l'écoute des autres » »), et nomment la part du proche (« C'est votre part »).
  - Page du membre : définitions des témoins au « vous » ; l'exemple du livre (mot pour mot) est présenté comme tel
    (« Exemple du livre KIINI : quelqu'un pense… »). Page de remerciement : la citation au « tu » devient une phrase
    claire (« {prenom} a pensé à vous pour cela »).
  - **Élision** : `SiteTextExtension::fill` écrit « qu'Arlais », « d'Élodie » (et garde « de Marie ») partout où un
    texte modifiable insère une valeur après « que » ou « de ». Test : `tests/Contenu/TextElisionTest.php`.
- **Tests** : `FeedbackTest` mis à jour (pas de « la méthode », pas de citation au « tu » chez le proche, exemple suivi).

## 24/11/2026 — Académie : éditeur de leçon par blocs

- **Demande du fondateur** : la suite de l'atelier, « l'éditeur par blocs ».
- **Fait** (détail : `docs/modules/academie.md`, « Éditeur de leçon par blocs ») : `LessonBlocks` (texte ↔ blocs, sans
  perte, contrôlé sur les 22 leçons du parcours livré), éditeur Alpine dans `academie/admin/lesson.html.twig` (8 sortes
  de blocs, glisser-déposer, « + » entre deux blocs, aperçu en direct), mode « Texte (avancé) » conservé, route
  `admin_academie_blocks`. Tests : `tests/Academie/AcademyBlockEditorTest.php`.
- **Vérification** : éditeur essayé sur une copie de la page générée comme administrateur (5 blocs reconnus, ajout,
  déplacement, passage texte ↔ blocs) ; pas de connexion administrateur locale (mot de passe de test non lu).
- **Piège** : le formulaire sans JavaScript envoie `editor` vide, donc le champ texte : les anciens tests passent tels quels.

## 24/11/2026 — Académie : atelier de schémas dans le studio

- **Demande du fondateur** : « que le studio fasse ce que le code fait, mais en visuel ». Proposition : un atelier de
  schémas à modèles d'abord, un éditeur de leçon par blocs ensuite ; réponse « l'atelier d'abord ».
- **Fait** (détail : `docs/modules/academie.md`, « Atelier de schémas ») : 6 modèles, aperçu en direct (ordinateur /
  téléphone), schémas proposés dans le panneau de la leçon, bouton « Atelier de schémas » sur la page de l'Académie du
  studio. Tests : `tests/Academie/AcademyDiagramWorkshopTest.php`.
- **Vérification** : rendu des 6 modèles vu chez un membre en local (téléphone et ordinateur) ; éditeur vérifié sur une
  copie de la page générée comme administrateur (frappe → aperçu relancé, ajout d'élément). Connexion administrateur
  locale non utilisée (mot de passe de test non lu).

## 24/11/2026 — Académie : leçons plus visuelles (encadrés, schémas, images)

- **Demande du fondateur** : « je ne vois pas les images ; c'est très plat ». Réponse : le studio n'acceptait pas
  d'image (sa décision du matin). Proposition : schémas et encadrés, et autoriser les images ; réponse « Les deux ».
- **Fait** (détail : `docs/modules/academie.md`, « Leçons plus visuelles ») : encadrés `:::…`, schémas `[[schema:…]]`
  (11 gabarits dans `templates/academie/schemas/`), envoi d'images dans le studio (`AcademyImages`, route publique
  `/academie/images/…`), panneau d'insertion dans l'éditeur de leçon, images dans la sauvegarde nocturne. Parcours
  « De la productivité à la fécondité » enrichi (11 schémas, 17 encadrés). Le fondateur l'avait **publié** entre-temps :
  pas de rechargement ; textes des 22 leçons mis à jour en place par `app:academie:import --textes` (leçons en ligne
  vérifiées identiques à la version chargée le matin, une inscription conservée). Tests :
  `tests/Academie/AcademyVisualTest.php`, `AcademyImportTest` (brouillon retouché jamais remplacé).
- **Images de la présentation** : non reprises d'office. Plusieurs portent la marque d'un générateur d'images, et
  celle des saisons (diapo 28) le filigrane d'une banque d'images payante : à ne pas publier. Le fondateur les envoie
  lui-même dans le studio après avoir vérifié qu'il a le droit de les publier.
- **Reste ouvert** : styles des encadrés et schémas dans l'application mobile (le HTML arrive sans les styles du site).

## 24/11/2026 — Académie : parcours « De la productivité à la fécondité » (brouillon)

- **Demande du fondateur** : structurer un exemple de cours à partir de sa présentation « Maximiser sa productivité »
  (49 diapositives, formation de deux jours) en s'appuyant sur ses notes. Plan proposé puis validé (« Oui, rédige-le »).
- **Fait** : `content/academie/de-la-productivite-a-la-fecondite.yaml` (5 modules, 22 leçons de 6 à 9 minutes,
  17 questions, exercices vers le Journal, le Plan d'Hygiène de vie, les Rituels, le Plan de Vie et le Plan de
  Croissance), commande `app:academie:import` (chargement en brouillon, voir `docs/modules/academie.md`), test
  `tests/Academie/AcademyImportTest.php`. Styles des leçons : tableaux, puces des listes, boutons « leçon
  précédente / suivante » qui passent à la ligne sur téléphone (`templates/academie/_styles.html.twig`).
- **Choix de rédaction** : textes du fondateur réécrits pour être lus (vouvoiement, sans emoji) ; les cinq principes,
  présentés deux fois dans les diapositives, regroupés en un module ; « 4 piliers » de l'agenda → 5 principes ;
  **« Marc » retiré** (cité dans les notes sans jamais être présenté) : le fondateur peut redonner son histoire ;
  « il y a deux semaines » (diapo 23) corrigé. Fécondité, Kairos, élagage ne viennent pas du livre : le cours ne les
  lui attribue pas ; liens vers les chapitres 4, 7, 8, 9, 11, 15, 17 et 22, citations du livre vérifiées mot pour mot.
- **Reste ouvert** : relecture et publication par le fondateur dans Admin › Académie (le parcours est en brouillon).

## 24/11/2026 — Messages « Saviez-vous que… » pour les fonctions pas encore utilisées

- **Demande du fondateur** : envoyer de temps en temps un e-mail « Saviez-vous que vous pouvez demander un feedback /
  faire ce test… » pour les fonctions non utilisées. Proposition validée (« On y va ») : un seul sujet par e-mail,
  seulement ce que le membre n'a jamais utilisé, au plus toutes les deux semaines après l'accueil, ordre de la méthode,
  désactivable, arrêt après deux mois sans connexion, au plus un message PRO sur trois pour un membre gratuit.
- **Fait** (détail : `docs/modules/notification.md`, section « Saviez-vous que… ») : `TipCatalog` (8 messages, textes
  `astuce.*` dans Admin › Textes du site), `TipSender` (règles d'envoi), type `TIP`, préférence `notify_tips` (profil,
  API mobile `notifyTips`, désabonnement en un clic), cases par message dans Admin › Configuration
  (`app_config.disabled_tips`), branché en dernier dans `app:reminders:send`. Migration `Version20261124145228`.
  Tests : `tests/Notification/TipSenderTest.php`.
- **Pièges** : les notifications sont datées de l'instant réel (`createdAt`), pas de la date simulée de la commande :
  les tests recalent les dates en base. Pas de message « couple » (on ne sait pas si la personne est mariée) ni
  « application mobile » (pas encore dans les magasins) : à ajouter quand ce sera pertinent, dans `TipCatalog::TIPS`
  et `TipSender::hasUsed()`.
- **Reste ouvert** : l'écran des préférences de l'application mobile n'a pas encore l'interrupteur `notifyTips`
  (l'API l'accepte déjà).

## 24/11/2026 — Feedback nourricier : page du membre refaite, schéma des trois témoins, questions « en un mot »

- **Demande du fondateur** (accord donné pour commiter et mettre en ligne) : revoir le design de `/mes-tests/feedback`
  (le cadre du schéma n'avait pas la même largeur que le reste), expliquer le schéma du livre « les trois témoins » de
  façon interactive, enrichir le texte. En cours de chantier : ajouter au formulaire des proches « Si vous deviez le
  décrire en un mot » et « en un mot, ce qu'il n'est pas », permettre d'ajouter des qualités absentes de la liste,
  présenter un peu KIINI SAWA et le schéma des trois témoins aux proches en y situant leur regard.
- **Source** : livre, chapitre 12 « Confirmations » (tableau des trois témoins, Barnabas, « Choisis des personnes qui
  t'aiment assez… ») et chapitre 23 (« Le regard : le feedback nourricier » : recevoir, filtrer, demander ; Proverbes 27:6 ;
  banque de découvertes). Citations du livre laissées en « tu », textes de l'application en « vous ».
- **Fait** (détail : `docs/modules/feedback.md`) :
  - `feedback/_temoins.html.twig` : les trois cercles de la figure du livre (SVG, couleurs en variables), « Certitude »
    au centre, touchables au doigt ou à la souris, plus trois onglets (`role="tab"`, flèches gauche/droite) ; pour
    chaque témoin : définition et exemple **du livre mot pour mot** (`BookFigures::FIGURES['fig_temoins']`, contrôlé par
    `BookFiguresTest`), puis « Dans KIINI SAWA » et « Avec le feedback nourricier » (textes `feedback.temoins.*`) ;
    « quand ils concordent / se contredisent » ; image d'origine du livre toujours consultable (repliée).
  - `feedback/index.html.twig` : tous les blocs à la largeur de la page ; nouvelles sections « Pourquoi demander le regard
    des autres ? », « Bien choisir les personnes », « Ce que vos proches verront », « Ce que vous recevrez », « Relire avec
    bienveillance », « Pour aller plus loin » (encart du chapitre 8 conservé + chapitres 12 et 23). Première demande :
    explications puis « Comment ça marche » + bouton ; ensuite : lien et résultats d'abord. Rien de l'ancienne page retiré
    (étapes, formulaire, partage, prolonger, fermer, demandes précédentes). Textes en `t()` (Admin › Textes du site).
  - Formulaire des proches (`form.html.twig`) : qualités ajoutées avec ses propres mots (3 au plus, comptées dans les 5,
    une qualité de la liste tapée à la main coche celle de la liste) ; deux questions facultatives « en un mot » (rangées en
    JSON dans la colonne **existante et inutilisée** `community_feedback.answers` : **pas de migration**) ; schéma des trois
    témoins replié en haut (« votre regard ») ; présentation repliée « KIINI SAWA, qu'est-ce que c'est ? » en bas
    (réponse au fondateur : oui, mais brièvement et après le formulaire, pour ne pas détourner la personne de sa réponse).
  - Synthèse : « En un mot, vous êtes… » et « En un mot, vous n'êtes pas… », mots regroupés sans tenir compte des
    majuscules ni des accents ; API mobile : `summary.words` et `summary.notWords` (ajout, `docs/api-mobile.md` §16) —
    **l'écran mobile ne les affiche pas encore**.
- **Tests** : `FeedbackTest::testMemberPageExplainsTheThreeWitnesses` (onglets, cercles, texte du livre, sections, une
  seule action principale, plus de cadre à 680 px) et `testOwnQualitiesAndOneWordAnswers` (qualités ajoutées, doublons,
  plafond de 3, regroupement des mots, affichage). Suite complète **565 / 565**.
- **Vérifié en local** (ordinateur 1200 px et téléphone 375 px) : largeurs identiques (780 px / 335 px), pas de
  défilement horizontal, cercles et onglets, clavier, ajout d'une qualité, envoi complet (réponse enregistrée avec la
  qualité ajoutée et les deux mots), aucune erreur dans la console. Données de test locales supprimées ensuite.
- **Reste** : afficher les mots dans l'écran mobile `app/feedback` ; vrai téléphone non essayé (émulation seulement).

## 24/11/2026 — Date de naissance : âge minimum et message d'anniversaire

- **Demande du fondateur** (validée pendant le chantier du feedback nourricier) : date de naissance pour l'âge minimum
  des CGU et un message d'anniversaire qui ramène au Plan de Vie ; **pas de question sur le sexe**. Plan présenté avant
  de coder, accord « oui ». Texte d'aide choisi par le fondateur : **« Pour vérifier l'âge requis. »** seulement (il a
  refusé « Elle reste privée », qui inquiète ; l'anniversaire et la confidentialité sont expliqués dans la politique).
- **Fait côté site** (détail : `docs/modules/compte.md` § Date de naissance, `docs/modules/notification.md`) :
  - inscription : champ date obligatoire ; moins de 15 ans → refus doux, aucun compte ; 15-17 ans → case « mes parents
    sont d'accord » (apparaît après le premier envoi, non conservée) ; règles dans `Compte/Service/BirthDate` ;
  - comptes existants : encadré sur l'accueil, une seule fois (« Plus tard » → `UserProfile.birthDatePromptDismissedAt`) ;
  - « Mon profil » : date modifiable ou effaçable (`/profil/date-de-naissance`), interrupteur « Mon anniversaire » ;
  - anniversaire : `Notification/Service/BirthdayGreeter` appelé par `app:reminders:send`, type `BIRTHDAY` (e-mail
    toujours envoyé sauf interrupteur coupé, notification, téléphone), clé `anniversaire AAAA`, gabarit
    `notification/email/birthday.html.twig`, 29 février fêté le 28 ; lien de désabonnement qui coupe `notifyBirthday` ;
  - textes PHP modifiables : `Compte/Service/BirthdayTexts` ; textes Twig via `t()` ;
  - confidentialité : nouvelle ligne du tableau + section « Votre date de naissance » dans
    `content/textes/legal/confidentialite.md` (jamais montrée aux membres, au conjoint, aux Partenaires de Redevabilité,
    à l'organisation) ; garde-fou `BirthDateTest::testTheDateIsReadOnlyWhereItBelongs` ;
  - migration `Version20261124073448` (`notification_preference.notify_birthday`, `user_profile.birth_date_prompt_dismissed_at`).
- **Fait côté mobile** (`mobile-v1`, commit séparé) : `PATCH /moi` accepte `dateOfBirth` et `birthDatePromptDismissed`
  (`docs/api-mobile.md`), champ « Date de naissance » (JJ/MM/AAAA, sans nouvelle dépendance) dans « Mes informations »,
  invitation sur l'accueil (`src/components/compte/BirthDatePrompt.tsx`), interrupteur dans Notifications.
- **Tests** : `tests/Compte/BirthDateTest.php` (règles, inscription, accord des parents, accueil, profil, anniversaire
  sans doublon et désactivable, confidentialité), `tests/Mobile/MobileBirthDateTest.php` ; 11 tests d'inscription
  existants reçoivent une date. Suite complète **563 / 563**. Mobile : `tsc` OK, Vitest 43/43 (`__tests__/birthDate.test.ts`).
- **Piège** : la base de test avait accumulé ~3 000 comptes laissés par des tests interrompus (toutes sessions) ;
  `DosProtectionTest` (rappels à tous les comptes) manquait alors de mémoire. Comptes `@exemple.org` de plus d'une heure
  supprimés de la base **de test** seulement. Si ce test refait « Allowed memory size », c'est la même cause.
- **Vérifié en local** : « Mon profil » au format téléphone (375 px), champ date et aide affichés. **Non vérifié** :
  page d'inscription et encadré de l'accueil dans un navigateur (le navigateur était connecté ; couverts par les tests),
  écrans mobiles dans un simulateur ; vrai e-mail
  d'anniversaire en production. **Reste** : rien n'est poussé ni déployé (la migration partira avec le prochain déploiement).

## 24/11/2026 — Feedback nourricier soigné : une porte d'entrée vers KIINI SAWA

- **Demande du fondateur** : soigner le feedback nourricier, car celles et ceux qui reçoivent le lien découvrent KIINI SAWA
  à cette occasion ; textes « il ou elle » alors que l'application ne connaît pas le sexe ; lien qui expire (1 semaine) ;
  texte prêt à coller dans WhatsApp ; avis sur un visuel. Constat présenté avant de coder ; accord « Oui » (sans changement
  au final). Question annexe du fondateur (demander sexe et date de naissance) : réponse donnée, **pas de question sur le
  sexe** (tournures neutres), **date de naissance = chantier séparé à venir** (âge minimum des CGU + message d'anniversaire).
- **Bug grave corrigé** : après « Envoyer mon regard », la page ne changeait pas (Turbo refuse une réponse 200 à un POST :
  « Form responses must redirect »). La réponse était enregistrée, mais la personne ne voyait ni le merci ni l'invitation à
  découvrir KIINI SAWA. Désormais redirection vers `/avis/{jeton}/merci`. **Même bug dans la confirmation de
  personnalité par les proches** (`/confirmer/{jeton}`), corrigé à la demande du fondateur : redirection vers
  `/confirmer/{jeton}/merci`, merci refait avec la même invitation (`_discover.html.twig`, provenance `confirmation`).
  Repéré aussi : le bouton « Copier » ne faisait rien quand le navigateur refuse l'accès au presse-papiers (méthode de
  secours ajoutée).
- **Fait** (détail : `docs/modules/feedback.md`) :
  - lien valable 7 jours (`FeedbackRequest::expiresAt`, migration `Version20261124061530` : les liens ouverts reçoivent
    7 jours à partir de la mise à jour), prolongation d'une semaine (plafond 21 jours devant soi), lien terminé rouvrable,
    résultats gardés après la fin ou la fermeture, demandes précédentes consultables ;
  - message prêt à envoyer en « tu » / « vous », modifiable, boutons WhatsApp, Copier, Partager, e-mail, Copier le lien
    (textes dans `FeedbackTexts`, modifiables dans Admin › Textes du site) ; prénom demandé avant de créer le lien ;
  - pages publiques refaites (bandeau réduit, repères 3 minutes / anonymat / date limite, qualités choisies bien visibles,
    bouton pleine largeur sur téléphone), merci + invitation discrète, page « lien terminé » (410) et lien inconnu (404) ;
  - qualités en noms (Générosité, Courage…) et liens neutres (« Vous connaissez Marie par… La famille, L'amitié… ») ;
    anciennes réponses converties à l'affichage ; plus aucun « il ou elle » ni « (e) » dans ces pages ;
  - aperçu WhatsApp : balises Open Graph + image 1200 × 630 (`assets/images/partage/feedback-nourricier.jpg`) ;
  - notifications quotidiennes (dans `app:reminders:send`) : lien arrivé à son terme, rappel s'il manque des réponses ;
  - « il ou elle » retirés aussi de la **redevabilité** (5 gabarits, 1 message, écran mobile) ;
  - **mobile** : écran natif `app/feedback` (l'entrée du menu ouvrait « Mes tests ») + API `/api/mobile/v1/feedback`
    (`docs/api-mobile.md` §16), WhatsApp et feuille de partage du téléphone (pas de nouvelle dépendance), notifications
    routées vers l'écran.
- **Choix** : image d'aperçu commune à tous (le titre de l'aperçu porte déjà le prénom) ; pas d'image à télécharger.
  WhatsApp garde en cache l'aperçu d'un lien : chaque lien étant unique, pas de souci.
- **Tests** : `tests/Feedback/FeedbackTest.php` (7 scénarios : parcours complet avec redirection, doublons, lien fermé /
  inconnu, expiration / prolongation / historique, prénom obligatoire, messages, anciennes qualités, tâche quotidienne),
  `tests/Mobile/MobileFeedbackTest.php`, `AntiSpamTest` adapté (la limite passe avant tout traitement d'un envoi), page de remerciement ajoutée aux pages publiques de `SecurityGuardsTest`. Suite complète **553 / 553**.
  Mobile : `tsc` OK, Vitest 40/40 (`__tests__/feedbackShare.test.ts`, routage des notifications).
- **Vérifié en local** dans un navigateur au format téléphone (375 px) : page invitée, qualités cochées, envoi → merci,
  lien expiré, page du membre (message, WhatsApp). Captures : `../captures-feedback/` (avant) et `../captures-feedback/apres/`.
- **Reste** : rien n'est poussé ni déployé (la migration partira avec le prochain déploiement) ; écran mobile à regarder
  sur un vrai téléphone ; chantier « date de naissance » lancé dans une session séparée.

## 24/11/2026 — L'Académie, Lot 4 : application mobile

- **Demande du fondateur** : « Non, passer au Lot 4 » (le dernier rappel de redevabilité la veille n'est pas retenu).
- **Fait côté site** : `AcademyLearning` regroupe la logique d'une leçon (« Mettre en pratique », proposition d'un
  Partenaire de Redevabilité), partagée par le site et l'API ; `Mobile/Controller/MobileAcademyController` :
  7 adresses `/api/mobile/v1/academie/...` (catalogue, parcours, rythme, leçon, terminer, notes), clés en français,
  no-store, aucun prix ; contrat dans `docs/api-mobile.md` § 15.
- **Fait côté application** (`mobile-v1`, commit séparé) : écrans `app/academie/` (catalogue avec filtres et Sanctuaire
  du Couple à part, recommandation Boussole 360 ; parcours avec rythme ; leçon avec vidéo dans le navigateur, texte bloc
  par bloc, questions, « Mettre en pratique », notes, proposition d'un Partenaire de Redevabilité), entrée de menu dans
  « La Méthode », lecture hors connexion (stockage local `academie_…`). `tsc` sans erreur, Vitest 38/38.
- **Tests** : `tests/Mobile/MobileAcademyTest.php` (français et sans prix, PRO, exercice sans doublon, notes, point à
  travailler refusé si destination inconnue, rythme, isolement, Partenaire de Redevabilité) ; `mobile-v1/__tests__/academie.test.ts`.
  Suite complète **547 / 547**.
- **Non vérifié** : affichage dans un simulateur (il faut un compte connecté ; aucun mot de passe n'est saisi par l'IA).
  `npx expo lint` n'est pas configuré dans `mobile-v1` (il tente d'installer ESLint : annulé, `package.json` inchangé).
- **Reste** : essai d'un vrai e-mail en production après déploiement. Rien n'est poussé ni déployé.

## 24/11/2026 — L'Académie : lien vers le Partenaire de Redevabilité

- **Demande du fondateur** : après une leçon, proposer qu'un Partenaire de Redevabilité veille sur la décision prise
  (prévu par le cahier des charges, oublié au Lot 2). Consigne : toujours écrire « Partenaire de Redevabilité » en entier.
- **Fait** : après un exercice qui a créé un rituel ou un objectif du Plan de Vie, la leçon propose « Choisir mon
  Partenaire de Redevabilité » ; le formulaire de redevabilité accepte `?cible=HABIT:{id}` / `GOAL:{id}` (présélection
  vérifiée) ; `AccountabilityService::isFollowed` évite de proposer un élément déjà suivi. Détail :
  `docs/modules/academie.md` (Lien avec la redevabilité).
- **Fichiers hors du module touchés** : `Social/Controller/AccountabilityController.php` (`new`),
  `Social/Service/AccountabilityService.php` (`isFollowed`).
- **Question ouverte au fondateur** : aujourd'hui, la redevabilité ne prévient pas la personne *avant* d'alerter son
  Partenaire de Redevabilité (elle reçoit une copie au même moment). Proposition faite : un e-mail de dernier rappel la
  veille. Pas codé tant qu'il n'a pas décidé.
- **Tests** : `AcademyMemberTest::testARitualFromALessonCanBeFollowedByAPartenaireDeRedevabilite`. Suite complète **544 / 544**.

## 24/11/2026 — L'Académie, Lot 3 : rythme par e-mail

- **Demande du fondateur** : « Oui, Lot 3 ». Détail : `docs/modules/academie.md` (section Rythme par e-mail).
- **Fait** :
  - carte « Mon rythme » sur la page d'un parcours : à mon rythme (sans e-mail), une leçon par jour, trois par semaine
    (lundi, mercredi, vendredi) ; bouton « Reprendre mon rythme » quand il est en pause ;
  - `AcademyPaceMailer`, appelé chaque matin par `app:reminders:send` : e-mail de la prochaine leçon, jamais deux fois
    le même jour ; après 3 e-mails sans leçon terminée, message de pause bienveillant puis plus rien jusqu'à la reprise ;
  - nouveau type de notification `ACADEMY_LESSON` (e-mail seulement) ; le lien « Mettre en pause les e-mails de
    l'Académie » (désinscription signée) met les rythmes du membre en pause ;
  - migration `Version20261124052107` (4 colonnes sur `academy_enrollment`) ; gabarits `templates/academie/email/`.
- **Fichiers hors du module touchés** : `Notification/Enum/NotificationType.php`, `Notification/Service/Notifier.php`
  (e-mail sans entrée dans le centre de notifications), `Notification/Command/SendRemindersCommand.php`,
  `Notification/Controller/NotificationController.php` (désinscription).
- **Tests** : `tests/Academie/AcademyPaceTest.php` (envoi quotidien, pas de doublon le même jour, pause après 3 e-mails,
  remise à zéro en terminant une leçon, 3 par semaine, rythme libre, parcours PRO, envoi du matin, choix du rythme,
  pause depuis l'e-mail, reprise en un clic, rythme inconnu refusé). Suite complète **543 / 543**.
- **Vérifié en local** : choix du rythme dans le navigateur ; rendu des deux e-mails (leçon du jour, pause).
- **Reste** : le cahier des charges demande un essai avec un vrai e-mail en production : à faire après le déploiement,
  avec l'accord du fondateur. Lot 4 (mobile). Rien n'est poussé ni déployé.

## 24/11/2026 — L'Académie, Lot 2 : pages des membres

- **Demande du fondateur** : « Oui, Lot 2 » (après validation du Lot 1). Détail : `docs/modules/academie.md`.
- **Fait** :
  - `/academie` (menu « La Méthode », qui devient une rubrique à deux pages : Le livre, L'Académie) : catalogue,
    « Mes parcours en cours », filtres par plan avec le **Sanctuaire du Couple séparé**, parcours recommandé d'après la
    dernière Boussole 360 ; page d'un parcours (Commencer / Reprendre / PRO / terminé, et « Refaire ma Boussole 360 » à
    la fin si elle date de plus de 30 jours) ; lecture d'une leçon avec progression, vidéo, texte, questions, « Mettre en
    pratique » et panneau **Mes notes** ;
  - entités `CourseEnrollment`, `LessonCompletion`, `LessonNote` (migration `Version20261124050346`) ; services
    `AcademyCatalog` (catalogue, accès, recommandation), `AcademyJournal` (notes dans le Journal, carnet « Académie »),
    `AcademyPlanBridge` (le pont vers les plans : accord explicite, sans doublon, appartenance vérifiée, droits PRO et
    limite de rituels, Sanctuaire du Couple ouvert) ;
  - tous les textes des pages des membres passent par `t('academie.…')` (Admin › Textes du site).
- **Choix** : le « Point à développer » libre est fondu dans « Mettre en pratique » (leçon sans exercice : le membre note
  un point et choisit son plan). Les réponses aux questions ne sont pas enregistrées (pas de note, rien à garder).
- **Piège découvert** : sur le site, le Plan de Développement personnel range compétences et connaissances dans le Plan
  de Croissance (`GrowthGoal`, axe Compétence) ; `SkillGoal` et `LearningResource` ne s'affichent nulle part sur le web.
  Les exercices `add_skill_goal` et `add_learning_resource` écrivent donc dans `GrowthGoal` (le libellé du second devient
  « Ajouter une connaissance à acquérir »). Les éléments créés portent `sourceType = ACADEMIE`.
- **Tests** : `tests/Academie/AcademyMemberTest.php` (leçon de bout en bout : note dans le Journal, valeur dans le Plan de
  Vie, mise à jour sans doublon, parcours terminé ; point à travailler ; parcours PRO ; droits du Plan d'Intendance ;
  parcours retiré gardé par les inscrits ; recommandation Boussole 360 ; sécurité) et `AcademyPlanBridgeTest.php` (chaque
  exercice crée puis met à jour le même élément ; élément d'un autre membre jamais touché ; limite de rituels ; règles du
  couple et du Journal). Suite complète **538 / 538**. `doctrine:schema:validate` OK.
- **Vérifié en local** dans un vrai navigateur (ordinateur et téléphone 375 px, sans débordement) : catalogue, parcours,
  note ajoutée au Journal, valeur enregistrée dans le Plan de Vie puis passage à la leçon suivante. Le parcours d'exemple
  est publié dans la base **locale** seulement, avec une 2e leçon sans exercice.
- **Reste** : Lot 3 (rythme par e-mail), Lot 4 (mobile). Rien n'est poussé ni déployé.

## 24/11/2026 — L'Académie, Lot 1 : studio auteur

- **Demande du fondateur** : réaliser tout le cahier des charges de l'Académie (`docs/roadmap/CDC-academie-pratique.md`,
  4 lots) avant le lancement, lot par lot, chacun validé. Avis critique présenté avant de coder ; le fondateur a accepté
  toutes les recommandations (« D'accord, recommandations ») : accès gratuit/PRO seulement (pas de niveau Duo), nom
  « L'Académie », contenu repris de zéro, cours retiré gardé par ceux qui l'ont commencé, illustration par plan (pas
  d'image envoyée), notes de leçon dans le Journal (Lot 2), vidéos YouTube/Vimeo avec CSP et politique de
  confidentialité mises à jour, l'Académie ajoute sans jamais remplacer (ni raison d'être ni Vision). Détail :
  `docs/modules/academie.md`.
- **Fait** :
  - nouveau module `src/Academie/` : entités `Course`, `CourseModule`, `Lesson`, `LessonQuestion` (migration
    `Version20261124001621`, tables `academy_*`) ; services `AcademyPlaces` (6 plans + Sanctuaire du Couple à part),
    `PracticeCatalog` (exercices possibles, liste fermée), `VideoEmbed`, `LessonMarkdown`, `AcademyStudio` (ordre,
    publication, suppression) ; extension Twig `AcademyExtension` ;
  - studio `/admin/academie` sur le gabarit d'administration : parcours, modules, leçons (texte avec « Prévisualiser le
    texte », vidéo, exercice relié aux plans, visible/masquée), questions de discernement, publier / repasser en
    brouillon, aperçu comme un apprenant. Entrée « L'Académie » dans « Les contenus » (`AdminNavigationExtension`) ;
  - vidéos : YouTube (youtube-nocookie.com) et Vimeo (dnt=1) seulement, chargées au clic ; CSP `frame-src` limitée à ces
    deux lecteurs ; paragraphe ajouté à `content/textes/legal/confidentialite.md` (section Cookies).
- **Choix** : le pont vers les plans (`AcademyPlanBridge`) passe au Lot 2, avec le côté apprenant, pour être testé de bout
  en bout ; le Lot 1 en prépare la liste des actions. Après une première publication, on ne supprime plus ni parcours ni
  leçon (on masque, on repasse en brouillon) : les progressions du Lot 2 ne pourront pas disparaître.
- **Tests** : `tests/Academie/AcademyStudioTest.php` (parcours complet créé, prévisualisé, publié, retiré ; accès
  administrateur ; CSRF ; texte sans HTML ni script ; liens vidéo étrangers refusés ; CSP) et `AcademyRulesTest.php`.
  Suite complète **526 / 526**. `doctrine:schema:validate` OK.
- **Vérifié en local** dans un vrai navigateur (ordinateur et téléphone 375 px, sans débordement) : création d'un parcours
  et d'une leçon par les écrans, aperçu du texte, vidéo Vimeo lancée au clic sans blocage CSP, question validée avec
  explication. Un parcours « [Exemple] Découvrir sa raison d'être » (brouillon) existe dans la base **locale** seulement.
- **À vérifier à la mise en ligne** : si la politique de confidentialité a été modifiée dans Admin › Textes du site, la
  version en base prime sur le fichier : y reporter le paragraphe « Vidéos des leçons de l'Académie ». Rien n'est déployé.
- **Reste** : Lots 2 (pages des membres, pont vers les plans, notes dans le Journal), 3 (rythme par e-mail), 4 (mobile).

## 24/11/2026 — Onboarding : code Alpine brut à la place du formulaire

- **Symptôme** : sur `/onboarding`, le formulaire était remplacé par du code (`step: 1, firstName: …`) ; console :
  « Unexpected token '}' » puis « step is not defined », « firstName is not defined »… Repéré pendant la refonte de
  l'administration, sans lien avec elle. Touchait tout compte qui arrive sur l'onboarding (en production aussi).
- **Cause** : `|json_safe` échappe les guillemets *à l'intérieur* d'un texte, mais les guillemets qui encadrent chaque
  texte JSON (`"Esther"`, `""`) restent des guillemets doubles. Le gabarit écrivait `x-data="{ … firstName: "Esther" … }"` :
  le premier `"` fermait l'attribut, Alpine recevait un objet coupé. Même défaut sur les boutons de suggestions de
  valeurs (`@click="addValue("Foi")"`).
- **Correctif** : `templates/compte/onboarding.html.twig`, `x-data` et `@click` des suggestions entre **apostrophes**
  (aucun champ ni texte retiré). Le commentaire de `src/Shared/Twig/JsonSafeExtension.php` disait à tort que les
  guillemets doubles convenaient : corrigé.
- **Test** : `tests/Compte/OnboardingAlpineTest.php` (prénom avec guillemets et apostrophe ; l'attribut `x-data` contient
  tout l'objet ; les boutons de suggestions gardent leur appel). Vérifié dans le navigateur à 800×600 et au format
  téléphone (formulaire affiché, suggestions qui remplissent les valeurs). `php bin/phpunit` : 510 tests OK.
- **Piège** : le lecteur HTML de DomCrawler ignore les attributs `@click` : les contrôler dans le HTML brut.
- **Reste à faire** : `templates/rituels/index.html.twig` (vers la ligne 529) a le même défaut :
  `<button @click="selectHabit({{ {…}|json_safe }})">` ; le clic sur une habitude dans Rituels est donc probablement
  cassé. À corriger de la même façon (attribut entre apostrophes) dans un chantier séparé.

## 23/11/2026 — Refonte de l'interface d'administration

- **Demande du fondateur** : l'administration était « complètement pas OK ». Constat présenté avec captures et maquette,
  validé (« Oui, vas-y ») avant la réécriture.
- **Avant** : thème sombre violet sans lien avec l'application, couleurs en dur dans chaque page, menu rangé au hasard
  (« Défis » sous « Croissance »…), deux pages hors menu (documentation sans retour, ancienne page « Mon Plan de Vie »),
  libellés anglais ou techniques (User, Admin, PDP, Logs d'habitudes, DevPortal, Toggle sidebar), tableaux qui
  débordaient sur téléphone, messages de confirmation affichés sur certaines pages seulement.
- **Fait** :
  - gabarit commun `templates/admin/layout.html.twig` (menu latéral, tiroir « Menu » sur téléphone, fil d'Ariane, titre,
    une action principale, messages de confirmation pour toutes les pages) ; palette de l'application extraite dans
    `templates/shared/_design_tokens.html.twig` (incluse par `base.html.twig` et par l'administration) ;
  - menu regroupé par usage, défini une seule fois : `src/Admin/Twig/AdminNavigationExtension.php` (Accueil, Les membres,
    Les contenus, Les chiffres, Réglages), avec pastilles « à traiter » ;
  - tableau de bord : bloc « À traiter » (paiements, commandes de places, avis, brouillons de textes), chiffres des membres
    (nouveaux, actifs, PRO, essais), usage, graphiques aux couleurs des plans (`assets/controllers/chart_controller.js`),
    derniers inscrits. Tous les anciens compteurs sont conservés (libellés en français) ;
  - les 23 gabarits d'administration réécrits avec les composants `ks-…` (nouveaux composants dans
    `assets/styles/app.css`, section Administration ; tableaux en fiches sur téléphone) ; la documentation technique
    (`templates/admin/doc.html.twig`) utilise le gabarit commun ; `_content_styles.html.twig` remplacé par les composants
    communs, `personnalite/admin/_editor_styles.html.twig` pour Questions et Profils ;
  - libellés : Membres, Avis reçus, D'où viennent les inscrits (ex Provenance), Du visiteur au membre (ex Entonnoir),
    Qui revient (ex Rétention), Qualité des tests, Réglages de l'application (ex Configuration Système).
- **Inchangé** : routes, noms de routes, droits d'accès, connexion en deux étapes, formulaires et jetons CSRF, toutes les
  fonctionnalités. L'ancienne page `/admin/plan-de-vie` reste hors menu (fil d'Ariane : « ancienne page »).
- **Correction au passage** : `/admin/plan-de-vie` plantait (erreur 500) à la première visite d'un administrateur sans
  Plan de Vie (côté inverse de la relation non renseigné, `PlanDeVie\Controller\Admin\PlanDeVieController`).
- **Tests** : `tests/Admin/AdminNavigationTest.php` (chaque page du menu s'ouvre avec le cadre commun et une seule
  entrée active, aucune route `/admin` oubliée, bloc « À traiter », documentation, pas de couleur en dur ni de libellé
  anglais, ancienne page Plan de Vie à la première visite) ; tests du tableau de bord et des réglages mis à jour.
  Le test a trouvé un défaut corrigé avant livraison (« Textes du site » non allumé dans le menu).
- **Vérifié en local** sur ordinateur (1366 px) et téléphone (390 px), aucune page ne déborde ; captures avant/après
  dans `../captures-admin/` (hors dépôt).
- **Local uniquement** : compte administrateur de développement `admin-local@…` créé (accès dans
  `var/compte-de-test.local`, non versionné) ; l'ancien compte de ce fichier n'était pas administrateur.
- **Déployé le 24/11/2026** (accord du fondateur), depuis une copie propre du commit 20cf082 (`git archive`) pour ne pas
  embarquer le travail en cours d'une autre session. Contrôle : accueil 200, `/admin` redirige vers la connexion, styles
  de l'administration présents dans `public/assets/styles/app-*.css`, aucun journal d'erreur du jour. Non vérifié
  connecté en production (pas d'identifiants d'administrateur côté IA, voulu).
- **Reste / pistes** : la page d'onboarding affiche du code Alpine brut dans certains cas (erreurs JavaScript
  « step is not defined » vues en se connectant) : à examiner, hors de ce chantier.

## 23/11/2026 — Relecture externe, point 7 : adresses de l'API mobile du couple en français

- **Fait** (le fondateur l'avait d'abord reporté, puis relancé pour que ce soit corrigé avant la publication sur
  Google Play). `src/Mobile/Controller/MobileCoupleController.php`, préfixe `/api/mobile/v1/couple` inchangé :
  `/home` → `/accueil`, `/projects` → `/projets`, `/challenges/catalog|start|check-day` → `/defis`,
  `/defis/commencer`, `/defis/valider-jour`, `/meditations/catalog|start|complete-step` → `/meditations`,
  `/meditations/commencer`, `/meditations/valider-etape`, `/ping` → `/signal`, `/retreat[/propose|confirm|stop]` →
  `/retraite[/proposer|confirmer|arreter]`, `/review` → `/revue`, `/report` → `/rapport`. `/intentions` inchangé.
- **Pas de double route** : l'appli n'était pas publiée. Test `testOldEnglishAddressesAreGone`
  (`tests/Mobile/MobileCoupleSanctuaryTest.php`) vérifie que les anciennes adresses répondent 404.
- **Inchangés, volontairement** : noms internes des routes (`api_mobile_v1_couple_*`, en anglais comme le reste du
  code), clés JSON, et adresses des **écrans** de l'appli (`app/couple/challenges.tsx`, `/couple/challenges` dans la
  carte de l'accueil) : ce ne sont pas des adresses d'API.
- **Appli** : seul `mobile-v1/src/api/client.ts` appelait ces adresses. Docs : `docs/api-mobile.md` (section 13),
  `docs/roadmap/RFC-001-sanctuaire-couple-360.md`.
- **Déploiement** : serveur et appli doivent partir ensemble (l'appli en développement qui pointe vers la production
  ne parle plus aux anciennes adresses).

## 23/11/2026 — Boussole 360 : jeton CSRF et limites sur l'envoi des réponses

- **Signalé par le fondateur** : `POST /boussole/resultat` (`Boussole\Controller\BoussoleController::submit`) n'avait
  ni jeton CSRF ni limite de fréquence.
  - Risque réel : un compte connecté pouvait créer des passations à volonté et remplir la base. Un visiteur ne remplit
    pas la base (réponses gardées en session), mais il pouvait faire grossir sa session.
  - Risque déjà couvert : l'injection d'un faux résultat dans le compte d'une autre personne était déjà bloquée par
    `SameOriginRequestSubscriber` (requêtes d'un autre site refusées ; requête avec cookie de session mais sans
    en-tête de navigateur refusée en mode strict).
- **Fait** :
  - jeton CSRF `boussole`, envoyé par la page dans l'en-tête `X-CSRF-Token` (`templates/shared/boussole.html.twig`) ;
    sans jeton valide, réponse 403 ;
  - limiteurs `boussole_submit` (10 passations par heure et par compte, site et application :
    `MobileBoussoleController::submit` répond 429 `rate_limited`) et `boussole_submit_ip` (30 envois par heure et par
    adresse IP, relevé à 1 000 en environnement de test) ;
  - rappel : deux envois identiques coup sur coup ne créent qu'une passation (`BoussoleRecorder::DUPLICATE_WINDOW_SECONDS`).
- **Tests** : `BoussoleWebTest` (jeton absent ou faux : 403, rien d'enregistré ; 11e passation de l'heure : 429 ; la
  page donne le jeton au script) et `MobileBoussoleTest` (limite par compte). Suite complète **502 / 502**. Vérifié
  dans un vrai navigateur : visiteur (« gardé de côté », 200) et compte connecté (« enregistré dans votre compte »,
  200).

## 23/11/2026 — Relecture externe, point 1 : accueil de l'application mobile allégé, Ma Pause supprimé

- **Accueil mobile** (`mobile-v1/app/(tabs)/index.tsx`) : les trois bandeaux (Ma Pause, Ma Boussole 360, Sanctuaire
  du Couple) sont remplacés par **une seule carte de contexte**, affichée seulement s'il y a quelque chose à faire.
  Ordre : « Ma prochaine étape », carte de contexte, « Mes rituels », bilan du jour, note rapide.
- **Carte de contexte** (`mobile-v1/src/home/contextCard.ts`, fonction pure testée). Priorité :
  1. retraite du couple à confirmer (`retreat.status = pending` et `canConfirm`), vers `/couple` ;
  2. défi du Sanctuaire du Couple du jour non fait de mon côté et jour ouvert, vers `/couple/challenges` ;
  3. étape de méditation du Sanctuaire du Couple non validée de mon côté et ouverte, vers `/couple/meditation` ;
  4. Boussole 360 jamais faite (seulement une fois le cache ou l'API lus) ;
  5. Boussole 360 de plus de 30 jours (`BOUSSOLE_REFAIRE_APRES_JOURS`), avec le nom du dernier plan prioritaire.
  Sinon, aucune carte. Le Sanctuaire du Couple est maintenant rechargé à chaque retour sur l'accueil
  (`useFocusEffect`) : la carte disparaît une fois le défi ou l'étape faits.
- **Redevabilité** : pas de carte (aucune action à faire tout de suite sur le téléphone, la création se fait sur le
  site) ; reste dans le menu « Ma redevabilité ».
- **Ma Pause supprimé** (`mobile-v1/app/pause/`) : elle répétait le bilan du jour et les rituels et n'existait pas
  sur le site. La phrase d'ancrage du jour qu'elle affichait disparaît avec elle.
- **Menu mobile** : ajout de « Ma Boussole 360 » dans « Me connaître » (elle n'était accessible que par le bandeau
  de l'accueil). Le menu du site n'a pas d'entrée Boussole (on y arrive par « Mon profil KIINI SAWA ») : à aligner si
  le fondateur le souhaite.
- **Tests mobile** : `tsc` 0 erreur, Vitest 35/35 (nouveau `__tests__/homeContextCard.test.ts` ; le garde-fou
  « nom du plan venu de l'API » de `boussole.test.ts` vise maintenant `src/home/contextCard.ts`),
  `npx expo export --platform ios` réussi.
- **Piège** : `npx expo lint` n'est pas configuré dans `mobile-v1/` ; il tente d'installer ESLint et modifie
  `package.json` (annulé). Ne pas le lancer sans décider d'ajouter ESLint.
- **Non vérifié dans le simulateur** : il faut un compte connecté, et aucun mot de passe de compte d'exemple n'est
  dans le projet. Rien n'est poussé ni publié.

## 23/11/2026 — Relecture externe, point 2 : une seule Boussole 360, enregistrée dans le compte

- **Une seule Boussole** : celle du site (24 affirmations, 6 plans, matrice des dynamiques) est maintenant aussi celle de
  l'application mobile. L'ancienne version mobile à 6 curseurs sur 10 (calcul sur le téléphone) est supprimée.
- **Nouveau module `Boussole`** (`docs/modules/boussole.md`) :
  - calcul serveur `BoussoleEngine`, identique au moteur JS au caractère près (textes dans `BoussoleContent`, copiés
    du JS ; noms des plans issus de `PlanCatalog::PLANS`) ;
  - entité `BoussoleResult` (migration `Version20261123163736`, table `boussole_result`) : une ligne par passation,
    24 réponses brutes, scores, score de cohérence, plans fort et prioritaire, source web ou mobile ;
  - `/boussole` reste public. Le résultat s'affiche tout de suite (JS), puis les réponses partent vers
    `POST /boussole/resultat`, où le serveur refait le calcul :
    - connecté : passation enregistrée ;
    - visiteur : réponses gardées dans la session, enregistrées dès la première page vue une fois connecté avec un
      email vérifié (inscription ou connexion), avec le message « Votre résultat de la Boussole 360 est enregistré
      dans votre compte. » ;
  - pages `/boussole/historique` (dernière passation complète, écart avec la précédente, historique) et
    `/boussole/passation/{id}` ; encart « Ma Boussole 360 » dans « Mon profil KIINI SAWA ».
- **API mobile** `/api/mobile/v1/boussole` : `questions`, `reponses` (POST), `dernier`, `historique`,
  `passations/{id}`. Clés JSON en français, `no-store`, une passation d'un autre compte répond 404.
- **Mobile** (`mobile-v1/`) :
  - écran `app/boussole/index.tsx` réécrit : 24 affirmations venues de l'API, calcul par le serveur, lecture complète,
    historique ;
  - radar sur 0 à 100 %, « cohérence » au lieu d'« alignement » ;
  - la dernière passation est gardée en cache (`boussole_resultat_v2`) pour l'affichage sans connexion ; une nouvelle
    passation demande la connexion.
- **Bug corrigé** : l'accueil mobile affichait « Priorité : Plan hygiene ». Il affiche maintenant le nom renvoyé par
  l'API (« Plan d'Hygiène de vie »). Il n'y a pas d'autre changement sur l'accueil (son allègement est le point 1).
- **Filtre Twig `nom_plan`** (`LexiconExtension`) pour afficher une clé de plan avec son vrai nom.
- **Parité** : `node tests/boussole-parite.mjs` (735 cas, fichier `tests/fixtures/boussole-parite.json`) et
  `tests/Boussole/BoussoleParityTest.php`. Pour modifier un texte de la Boussole, il faut le changer dans le JS
  **et** dans le PHP, puis relancer `--ecrire`. Ces textes ne sont pas encore modifiables dans l'administration.
- **Pièges** :
  - MySQL réordonne les clés JSON : `BoussoleResult::getScores()` remet les plans dans l'ordre.
  - `XssHardeningTest` refuse `|json_encode|raw` dans un gabarit : utiliser `|json_safe`.
- **Tests** : 13 nouveaux (parité, enregistrement, visiteur puis inscription, visiteur puis connexion, isolement,
  API). Suite web **499 / 499**, `doctrine:schema:validate` OK. Mobile : `tsc` 0 erreur, Vitest 27/27 (nouveau
  `__tests__/boussole.test.ts`).
- **Vérifié dans le navigateur** (compte d'exemple local) : passation enregistrée, historique, encart du profil, vue
  visiteur (« Créer mon compte gratuit » / « J'ai déjà un compte »), format téléphone sans débordement, console sans
  erreur. L'écran mobile n'a pas été affiché dans un simulateur.
- **Déployé** le 23/11/2026 (migration appliquée ; accueil et /boussole 200, API 401 sans jeton, envoi invalide 422, aucun journal d'erreur, schéma de production valide). Ensuite : point 1 (accueil mobile allégé, Ma Pause en doublon), puis point 7.

## 23/11/2026 — Relecture externe, points 3 et 4 : vitrine honnête sur le mobile, « Sanctuaire » toujours précisé

- **Point 3, vitrine** (aucune modification n'existait en production pour ces codes) :
  - `vitrine.app.01` passe de « Web & Application Mobile » à « Sur ordinateur et sur téléphone » ;
  - `vitrine.app.02` passe de « Entrez dans votre sanctuaire » à « Une interface calme, au service de votre chemin » ;
  - `vitrine.app.03` : « directement dans votre navigateur. L'application mobile arrive bientôt sur l'App Store et
    Google Play. » (« même hors connexion » est retiré) ;
  - `vitrine.app.note` : « Captures réelles du site KIINI SAWA ouvert sur un téléphone… » (ce sont des captures du
    site, pas de l'appli native) ;
  - `vitrine.s7.02` : « Le Sanctuaire du Couple, votre maison à deux sur le site (et bientôt dans l'application
    mobile)… ».
- **Point 4, « Sanctuaire »** :
  - site : « Notre Sanctuaire du Couple » (bloc de `/couple`), notifications « dans votre Sanctuaire du Couple »,
    signal « Invitation à méditer ensemble » ; « Le sanctuaire de votre croissance » (accueil) devient « L'espace de
    votre croissance » ;
  - méditation « Bâtir sur le roc », étape 3 : « notre sanctuaire » devient « notre foyer » (texte d'origine,
    modifiable dans l'administration) ;
  - mobile : « SANCTUAIRE DU COUPLE » sur l'accueil, et messages corrigés dans la méditation, le couple et Ma Pause.
- **Garde-fous** : `LexiconTest::testSanctuaireIsNeverUsedInAGeneralSense` (templates et src) et un test Vitest dans
  `mobile-v1/__tests__/lexicon.test.ts` (app et src). Ils refusent « votre / notre / un… sanctuaire » non suivi de
  « du Couple ». On a vérifié qu'ils échouent sur un vrai cas.
- **Tests** : suite web **486 / 486** ; mobile : Vitest 25/25, `tsc` 0 erreur.
- **Reste de la relecture** : point 2 (une seule Boussole, enregistrée dans le compte), puis 1 (accueil mobile
  allégé), puis 7 (API du couple en français, avant les stores).

## 23/11/2026 — Relecture externe : redevabilité sécurisée (point 6) et texte en double sur la vitrine (point 5)

- **Contexte** : le fondateur a fait relire le travail récent, avec 7 remarques. Ordre convenu : 6, 5, puis 3 et 4
  (formulations de la vitrine, « Sanctuaire »), 2 (une seule Boussole enregistrée), 1 (accueil mobile allégé), 7 (API
  du couple en français, avant la publication sur les stores).
- **6a, fausse alerte** : si le rituel ou l'objectif lié est supprimé, `AccountabilityService::pauseIfTargetMissing()`
  (appelé avant toute alerte dans `runDailyChecks`) met l'engagement en pause. L'engagement devient **libre**
  (`AccountabilityCommitment::detachTarget()`) : même libellé, alertes rituel et objectif retirées, alerte « plus de
  connexion » gardée. La personne est prévenue. Une fois repris, il n'est plus remis en pause.
- **6b, abus d'envoi** : limiteur `accountability_invite`, **3 invitations par jour et par compte**, en gratuit comme
  en PRO. Sans lui, créer, arrêter et recommencer permettait d'envoyer des e-mails en série, même en gratuit.
- **6c, mobile** : avant d'ouvrir le site, le bouton « Nouvel engagement (sur le site) » prévient qu'il faudra se
  connecter avec le même compte, puis actualise la liste au retour. Après la connexion, le site renvoie directement au
  formulaire (vérifié par un test).
- **5, vitrine** : la phrase de paiement de la carte PRO a son propre identifiant (`vitrine.s8.paiement`), au lieu de
  `vitrine.s8.22` partagé. « Les six tests » devient « Tous les tests » : il y a 7 questionnaires et 2
  auto-évaluations. Aucune modification n'existait en production pour ces codes. Garde-fou :
  `SiteTextsTest::testNoTextCodeIsUsedWithTwoDifferentOriginals` (on a vérifié qu'il échoue sur un vrai doublon).
- **Tests** : 3 de plus dans `AccountabilityTest` (rituel supprimé, limite d'invitations, retour au formulaire après
  connexion) et 1 dans `SiteTextsTest`. Suite complète **485 / 485** ; mobile : `tsc` 0 erreur, Vitest 24/24.

## 23/11/2026 — Vitrine : vraies captures de l'application (dernier point de l'audit, F1 et F2)

- Les trois écrans de téléphone dessinés à la main de `dashboard/landing.html.twig` (section `#apercu`) sont remplacés
  par de **vraies captures** de l'application web au format téléphone (390 × 844, ×2) :
  `assets/images/vitrine/apercu-boussole.jpg` (résultat de `/boussole`), `apercu-aujourdhui.jpg` (`/dashboard`),
  `apercu-couple.jpg` (`/couple`, bloc « Notre Sanctuaire »).
- **Compte d'exemple local** : `essai-pro` (prénom Modeste) et `essai-conjoint` (Linda), couple actif, 3 rituels.
  Mention sous les captures : « Captures réelles… compte d'exemple (Modeste et Linda sont des prénoms d'exemple) ».
- Légendes et textes alternatifs passés dans `t()` (`vitrine.app.shot1..3.titre|texte|alt`, `vitrine.app.note`).
  Les styles des dessins (`.ph-*`, `.phone-screen`) sont retirés.
- **Corrections au passage** : « Ma Boussole 360 en 3 minutes » (comme la page), « défis synchronisés » au lieu de
  « challenges ».
- **Méthode de capture** : Chrome sans interface, piloté par `puppeteer-core` (aucun navigateur téléchargé), script
  `capture.mjs` (connexion au compte d'exemple, questionnaire de la Boussole rempli, captures). Il n'est **pas encore
  dans le dépôt** (dossier temporaire de session) : à ajouter si l'on veut refaire les captures après un changement
  d'écran.
- **Vérifié** : section `#apercu` sur ordinateur et sur téléphone, en visiteur non connecté, sans débordement ni
  erreur. Suite complète **481 / 481**.
- **À déployer.**

## 23/11/2026 — Textes du Sanctuaire du Couple modifiables dans l'administration (point F7)

- **Fait** : le système « Textes du site » accepte maintenant des textes écrits en PHP :
  - interface `Contenu\Service\EditableTextProvider`, étiquetée `app.editable_text_provider` et lue par
    `SiteTextCatalog` ;
  - `CoupleSanctuaryCatalog` en est le premier fournisseur (`defaults()`, 143 textes : versets, défis jour par jour,
    étapes de méditation, signaux) ;
  - nouveau service `CoupleSanctuaryTexts`, qui lit les textes affichés (publié, sinon origine ; brouillons en aperçu
    administrateur) ;
  - tous les usages passent maintenant par ce service : `CoupleSanctuaryService`, `CoupleSanctuaryController`,
    `MobileCoupleController` ;
  - dans les signaux, `%s` devient `{prenom}`, plus lisible pour le fondateur ;
  - nouvelle partie « Sanctuaire du Couple » dans `/admin/textes`.
- **Tests** : `tests/Couple/CoupleSanctuaryTextsTest.php` (liste dans l'administration, brouillon invisible puis
  publication visible sur `/couple/defis`, variable `{prenom}` dans un signal, titre modifié dans l'API mobile).
  Suite complète **481 / 481**.
- **Piège** : un fournisseur de textes ne doit dépendre d'aucun service. Sinon, dépendance circulaire : le catalogue
  lit le fournisseur, et SiteTexts dépend du catalogue.
- **Reste au fondateur** : relire ces textes (écrits par une IA). Notamment 1 Corinthiens 13:4-7, condensé ; les
  signaux, au tutoiement ; la relecture théologique.

## 23/11/2026 — Mobile : calendrier natif pour les dates de retraite

- `mobile-v1/` : `@react-native-community/datetimepicker` 9.2.1, la version recommandée par Expo. Il remplace la
  saisie JJ/MM/AAAA dans `src/components/couple/RetreatCard.tsx` (composant `DateField`) :
  - sur iPhone, un sélecteur compact intégré ; sur Android, la fenêtre de calendrier ; sur le web (aperçu de
    développement), la saisie au clavier reste ;
  - dates passées impossibles, et la fin ne peut pas précéder le début.
- **Piège** : `npx expo install` échoue (ERESOLVE) à cause d'un écart déjà présent entre react-dom 19.3.1 et react
  19.3.0.
  - `--legacy-peer-deps` **retire** du lockfile react-native-reanimated, react-native-worklets, react-dom et
    @react-native/babel-preset : à ne pas utiliser.
  - `npm install <paquet> --force` n'ajoute que le paquet voulu : c'est cette commande qui a été retenue.
- Vérifié : `tsc` 0 erreur, Vitest 24/24, exports iOS et Android réussis, `expo-doctor` 20/20. Le sélecteur n'a pas
  été affiché dans un simulateur.

## 23/11/2026 — Redevabilité : revue de la semaine et application mobile (lots 2 et 4 terminés)

- **Revue de la semaine** : encart « Ma redevabilité cette semaine » :
  - il donne les messages (alertes et coups de main), les réponses, les reprises dans les 72 heures et les mots du
    partenaire, avec la question « Qu'est-ce que vos partenaires ont changé pour vous cette semaine… » ;
  - il n'apparaît que s'il y a un engagement ouvert ou un message dans la semaine ;
  - source : `AccountabilityService::weeklySummary()`, sur le web et dans `GET /api/mobile/v1/revues/hebdo`.
- **Mobile** :
  - API : `MobileAccountabilityController` (liste avec chiffres, règles d'alerte et historique ; coup de main ;
    pause, reprise, arrêt) ;
  - écran `app/redevabilite/index.tsx` ; entrée de menu « Ma redevabilité » ; routage des notifications ; encart dans
    `app/revues/hebdo.tsx`.
  La création reste sur le site (aperçu exact des e-mails et consentement) : bouton « Nouvel engagement (sur le
  site) ».
- **Tests** : `AccountabilityTest` compte 10 tests (encart de la revue ; API : liste, coup de main avec copie, délai
  de 7 jours, pause, isolement entre comptes). Routage mobile testé. Suite web **477 / 477** ; mobile : `tsc`
  0 erreur, Vitest 24/24, export iOS réussi.
- **Non vérifié** : l'écran mobile n'a pas été affiché dans un simulateur (seulement compilé). L'encart web, lui, a
  été vérifié dans le navigateur.
- **État de la redevabilité** : lots 1 à 4 faits. Reste l'essai réel des e-mails en production.

## 23/11/2026 — Redevabilité : alertes automatiques au partenaire (le cœur de la fonction)

- **Remarque du fondateur** : « demander à être interpellé » ne suffit pas. Celui qui décroche n'a souvent plus la
  force de demander. L'automatique devient donc le cœur de la fonction, la demande manuelle un complément.
- **Fait** :
  - seuils sur `AccountabilityCommitment` (`alertHabitDays`, `alertGoalDays`, `alertInactiveDays`) ;
  - motifs, constat et reprise sur `AccountabilityNudge` ;
  - `LifeGoal::updatedAt` (rempli au `PrePersist` et au `PreUpdate`) ; migration `Version20261123110000` ;
  - `AccountabilityService::runDailyChecks()` / `dueSignal()` / `recordResumptions()`, branchés dans
    `SendRemindersCommand` (ligne « redevabilité (alertes) ») ;
  - formulaire : étape 4 « Quand prévenir votre partenaire, sans que vous ayez à le demander ? » ;
  - aperçu : liste des alertes choisies et exemple réel d'alerte ; consentement mis à jour ;
  - page : règles actives, bouton « J'ai besoin d'un coup de main », statistique « reprises dans les 72 h », motif et
    badge « reprise » dans l'historique ;
  - invitation et page du partenaire : les alertes y sont mentionnées.
- **Vérifié** :
  - la tâche quotidienne tourne bien en production : `var/log/rappels.log`, chaque jour à 7 h depuis le 17/11 ;
  - `User::lastActiveAt` est bien mis à jour (`LastActivitySubscriber`, au plus une fois par heure, sur le web et le
    mobile) ;
  - `targetsFor()` lit maintenant les objectifs et rituels en base (les collections de l'utilisateur peuvent être
    incomplètes en mémoire).
- **Tests** : 4 de plus dans `AccountabilityTest` :
  - alerte « rituel manqué », une seule par décrochage ;
  - rien avant le seuil, en pause ou si l'alerte est désactivée ;
  - alerte « inactivité » et reprise à 72 h ;
  - choix enregistrés depuis le formulaire et visibles dans l'aperçu.
  Suite complète **475 / 475**.
- **Reste** : revue de la semaine (chiffres), application mobile, essai réel des e-mails en production.

## 23/11/2026 — Engagements de redevabilité, lot 1 (interpeller par un partenaire, avec copie)

- **Demande du fondateur** : l'application envoie un e-mail à un partenaire de redevabilité pour qu'il interpelle la
  personne, avec une copie à celle-ci. Le partenaire indique son action, la personne sait ce qui va se passer, et
  l'ensemble se mesure.
- **Choix par défaut** (non tranchés par le fondateur, recommandations appliquées) :
  - partenaire **avec ou sans compte** ;
  - offre gratuite limitée à 1 engagement ouvert, illimité en PRO ;
  - nom « Engagement de redevabilité » et page « Ma redevabilité ».
  Tous ces choix sont modifiables.
- **Fait** :
  - entités `AccountabilityCommitment` et `AccountabilityNudge`, `AccountabilityService`, `AccountabilityController` ;
  - pages et e-mails décrits dans `docs/modules/social.md` ;
  - entrée « Ma redevabilité » dans la rubrique Ensemble, et carte d'accès sur `/social` ;
  - notification `ACCOUNTABILITY`, migration `Version20261123100000`.
- **Garde-fous** :
  - aperçu exact des e-mails et case « J'ai compris » obligatoire ;
  - accord du partenaire avant toute interpellation ;
  - lien « Ne plus recevoir » dans chaque e-mail ;
  - au plus 1 interpellation tous les 7 jours ;
  - un simple clic sur un bouton de l'e-mail ne vaut pas réponse : le partenaire confirme sur la page (pas
    d'écriture sur une requête GET) ;
  - limite `public_form_ip` sur les pages publiques ; jetons de 48 caractères.
- **Tests** : `tests/Social/AccountabilityTest.php` (4 scénarios : aperçu et consentement, parcours complet sans
  compte, refus et isolement, limite gratuite et partenaire inscrit). Suite complète **471 / 471**.
- **Vérifié dans le navigateur** (local) : création avec aperçu, acceptation par le partenaire, interpellation,
  réponse « J'ai prié pour lui/elle », chiffres affichés (100 % de réponses). Aucune erreur dans la console.
- **À savoir** : en local, les e-mails ne partent pas ; en production, ils passent par Brevo. Dans les mails, le
  partenaire est tutoyé dans la question proposée (« Où en es-tu… »), qui s'adresse à la personne ; le reste du texte
  vouvoie.
- **Reste** : lots 2, 3 et 4 (voir `docs/modules/social.md`).

## 23/11/2026 — Sanctuaire du Couple : rythme quotidien, méditation à deux, temps de retraite (point F6)

- **Décisions du fondateur** :
  - un jour de défi par date du calendrier, et un message discret qui met en avant la régularité plutôt que la vitesse ;
  - méditation validée par les deux conjoints, une étape par jour ;
  - « Temps de retraite » possible si les deux disent oui : **dates choisies par le couple, sans limite de durée ni de
    fréquence** (refus explicite du fondateur). La seule garde technique est une date de fin obligatoire, pour qu'une
    retraite ne reste pas ouverte par oubli.
- **Modèle** :
  - nouvelle entité `Couple\Entity\CoupleRetreat` (proposée par, confirmée par, dates, intention, confirmée le, arrêtée
    le) ;
  - trois colonnes sur `CoupleMeditation` (`stepValidatedByPartnerA/B`, `lastStepCompletedAt`, méthode
    `validateStepFor()`) ;
  - migration `Version20261123090000`.
- **Règles** (`CoupleSanctuaryService`, communes au web et au mobile) :
  - `isChallengeDayLocked` : le jour N s'ouvre le lendemain du jour où le jour N-1 a été validé par les deux, sauf
    pendant une retraite ;
  - `isMeditationStepLocked` : même règle pour les étapes de méditation ;
  - `proposeRetreat`, `confirmRetreat` (impossible de confirmer sa propre proposition), `stopRetreat` (l'un ou l'autre) ;
  - `challengeDaysDuring` alimente l'historique. Chaque étape notifie l'autre conjoint.
- **Web** :
  - carte « Temps de retraite » (`templates/couple/sanctuary/_retreat.html.twig`) sur `/couple/defis` et `/couple/autel` ;
  - routes `/couple/retraite/proposer|confirmer|arreter` ;
  - états « Vous » et le conjoint pour la méditation ; message de rythme ; bandeau « propose une retraite » sur
    `/couple`.
- **API mobile** :
  - `locked`, `rhythmMessage`, `stepDoneByMe` et `stepDoneByPartner` dans les réponses ;
  - `retreat` dans `/couple/home` ;
  - nouvelles routes `GET /couple/retreat` et `POST /couple/retreat/propose|confirm|stop` (documentées dans
    `docs/api-mobile.md` § 13, ajouté avec tout le contrat du Sanctuaire).
- **Application mobile** (`mobile-v1/`) : composant `src/components/couple/RetreatCard.tsx` (dates au format JJ/MM/AAAA),
  défis et méditation avec message de rythme, double validation, messages d'erreur du serveur affichés, bandeau de
  retraite sur l'accueil du couple. `tsc` 0 erreur, Vitest 24/24, export iOS réussi.
- **Tests** : `MobileCoupleSanctuaryTest` (rythme, double validation, retraite proposée, refusée à soi-même,
  confirmée, arrêtée) et `CoupleSanctuaryWebTest` (7 tests). Suite complète **467 / 467**, schéma synchronisé. Vérifié
  dans le navigateur en local : validation par un seul conjoint, proposition de retraite, aucune erreur.
- **Reste** : point F7 (textes du Sanctuaire relus par l'auteur et modifiables dans l'administration) et vraies
  captures pour la vitrine.

## 23/11/2026 — Le Sanctuaire du Couple sur le web

- **Pourquoi** : la vitrine promet le Sanctuaire « sur le web et le mobile » et le fondateur veut des aperçus de
  l'application **à condition que tout existe partout**. Jusqu'ici, les méditations, les défis, les intentions et les
  signaux n'existaient que sur le mobile.
- **Fait** : `Couple\Controller\CoupleSanctuaryController`, qui réutilise `CoupleSanctuaryService` (même logique que
  l'API mobile, aucune duplication) :
  - bloc « Notre Sanctuaire » en tête de `/couple` (`templates/couple/sanctuary/_home.html.twig`) : parole du jour,
    flamme commune, les 4 pièces (L'Autel, Le Jardin des défis, L'Atelier → `#vision`, Le Salon → `#revue`), et
    formulaire de signal au conjoint ;
  - `/couple/autel` : parcours de méditation (commencer, valider une étape) et intentions de prière (ajout et retrait,
    contrôle du couple propriétaire) ;
  - `/couple/defis` : défis (commencer, valider le jour avec un mot pour le conjoint, statut des deux conjoints) ;
  - `POST /couple/signal`.
  Toutes les actions demandent un couple utilisable (les deux PRO ou Duo) et le jeton CSRF `couple`. Les composants
  utilisés sont les composants `ks-…`, et il n'y a aucun émoji.
- **Tests** : `tests/Couple/CoupleSanctuaryWebTest.php` (6 tests : les 4 pièces, accès fermé, parcours complet,
  intentions isolées entre couples, jour de défi ouvert après les deux validations, signal reçu). Suite complète
  **466 / 466**, schéma synchronisé.
- **Vérifié dans le navigateur** (local, compte `essai-pro` et conjoint `essai-conjoint@kiinisawa.test`, accès dans
  `var/compte-de-test.local`) : défi lancé puis validé avec un mot, méditation lancée, intention ajoutée, signal
  envoyé, affichage sur téléphone (375 px, sans défilement horizontal), aucune erreur dans la console ni dans le
  journal du serveur.
- **Documentation** : `docs/modules/couple.md` et RFC-001, désormais au statut « Livré ».
- **Reste** :
  - point F6 de l'audit, qui touche le service commun au web et au mobile : ouvrir un jour de défi par date du
    calendrier, et faire valider la méditation par les deux conjoints ;
  - point F7 : textes du Sanctuaire relus par l'auteur et modifiables dans l'administration ;
  - remplacer les dessins de la vitrine par de vraies captures.

## 23/11/2026 — Décisions du fondateur sur l'audit (prix, Sanctuaire, vitrine, offres)

- **Prix FCFA** : parité avec l'euro conservée (6 500 / 52 500 / 78 500 / 20 000 FCFA). Le point F5 de l'audit est clos.
- **« Sanctuaire »** : le mot garde ses deux sens, l'exercice du livre et le Sanctuaire du Couple. C'est inscrit dans
  `docs/lexique.md` : toujours écrire « Sanctuaire du Couple » pour l'espace couple.
- **Feuille de route** : les offres Famille, PRO+ et Mentor IA sont retirées de `ROADMAP.md` (jamais décidées).
  L'objectif d'1 M€ est recalculé avec les seules offres existantes (Duo : environ 2 500 foyers ; PRO : environ
  2 500 membres). Le Livre de Famille reste une idée, sans offre dédiée.
- **Vitrine** : le fondateur veut montrer à quoi ressemble l'application. Les aperçus restent, à condition que ce qu'ils
  montrent **existe partout** : il faut donc porter sur le web les méditations à deux, les défis et les signaux du
  Sanctuaire du Couple (aujourd'hui sur le mobile seulement), puis remplacer les dessins par de vraies captures.
- **Reste de l'audit** : le Sanctuaire du Couple sur le web (ci-dessus), une seule Boussole avec le résultat
  enregistré dans le compte (F4), défis au rythme du calendrier et méditation vraiment à deux (F6), textes du couple
  relus et modifiables (F7), mise à jour de la RFC-001, lien entre la RFC-002 et le parcours de 90 jours, routes en
  français (T3).

## 23/11/2026 — Audit de cohérence du travail du 19 au 23/11 et corrections urgentes (points 1 à 4)

- **Audit** : `docs/audit-coherence-ia-2026-11-23.md` (technique, cybersécurité, fonctionnel, RFC). Les décisions du
  fondateur restent ouvertes : prix FCFA (F5), faux écrans et prénoms de la vitrine (F2), promesses couple de la vitrine
  (F1), nom de l'espace couple qui détourne « Le Sanctuaire » du livre (F3), une seule Boussole (F4), offres inventées
  dans `ROADMAP.md`.
- **S1, tests PRO** : `POST /api/mobile/v1/tests/{slug}/reponses` vérifie maintenant `Entitlements::requireTest()`
  (`MobileTestController::submit`). Avant, un compte gratuit pouvait passer un test PRO en envoyant directement ses
  réponses. Test : `MobileTestTest::testFreeUserCannotSubmitProTestAnswers`.
- **S2, sessions mobiles** : réinitialiser ou changer son mot de passe, ou changer d'adresse e-mail, révoque toutes
  les sessions mobiles (`MobileTokenService::revokeAll`, dans `PasswordResetController::reset`,
  `ProfileController::changePassword` et `confirmEmailChange`). Tests ajoutés dans `PasswordResetTest` et `ProfileTest`.
- **T1, test en échec** : l'assertion FCFA de `OrganisationTest::testPackPricesWithVolumeDiscount` (oubliée lors du
  passage à 20 000 FCFA le 19/11) est corrigée. La suite était rouge depuis le 19/11 à 17 h 43.
- **T2, schéma** : migration de rattrapage `Version20261123080000` (valeurs par défaut des prix FCFA, noms des index
  du couple). `doctrine:schema:validate` repasse au vert. Elle ne modifie pas les prix enregistrés.
- **S3 et T4, partenaires sur le mobile** : l'invitation répond `200` dans tous les cas (avant : `201` quand le compte
  existait, ce qui révélait les comptes). Un refus supprime la demande comme sur le site (avant : statut `REJECTED`
  conservé, qui empêchait toute nouvelle invitation). Test :
  `MobileLot5Test::testPartnerInvitationDoesNotRevealAccountsAndRejectAllowsReinvite`. `docs/api-mobile.md` est mis à
  jour. L'application mobile ne dépendait d'aucun des deux comportements.
- **Résultat** : suite complète **460 / 460**, schéma synchronisé. **À déployer** (migration à exécuter sur Hostinger).
- **Règle pour la suite** : chaque entrée de ce journal indique le résultat de la suite **complète** (`php bin/phpunit`),
  pas d'un sous-ensemble.
- **Reste** : les points 5 à 10 de l'audit.

## 22–23/11/2026 — Correctif `/login`, Plan « Standout », Ma Boussole 360 & `RFC-002` Académie Pratique
- **Correctif redirection `/login` (`web/`, commit `69a4e33`)** : `LoginAuthenticator` nettoie désormais tout `target_path` pointant sur `/api/...` et ne redirige plus jamais un utilisateur vers `/api/rapide/aujourdhui` après connexion (test de non-régression dans `tests/Rapide/QuickDayTest.php`).
- **Plan « Standout » (Mobile & Vitrine)** :
  - `mobile-v1/` (commits `19c29e7`, `434668b`) : **Ma Boussole 360** (`BoussoleRadar.tsx` + `app/boussole/index.tsx` + cache SQLite + partage) et **Ma Pause de 5 minutes** (`app/pause/index.tsx`, libre d'horaire, hors-ligne via `useSync()`). `tsc --noEmit` (0 erreur), Vitest **24/24**.
  - `web/` (commits `c1f85b0`, `01d4785`, `7063f86`) : section aperçus mobiles (*Ma Boussole 360*, *Modeste*, *Modeste & Linda*) sur `landing.html.twig` (sans émojis, icônes Lucide : `DesignRulesTest` 3/3) et diagnostic public **`/boussole`** (`templates/shared/boussole.html.twig` + `assets/js/boussole-engine.js` : 24 affirmations symétriques 2+2 par plan, 18 textes de tranche, matrice complète 30 dynamiques croisées, gestion profils plats & égalités, 12 jeux d'actions calibrées). Validé par `tests/boussole-engine.test.mjs` (**15/15 profils limites**) et `SecurityGuardsTest` (**7/7**). Déployé et vérifié en production sur `https://kiinisawa.com/boussole`.
- **Spécification `RFC-002` (`web/`, commits `eab6935`, `2dd94cc`)** : `docs/roadmap/RFC-002-academie-pratique.md` — Académie Pratique sans certificats où chaque leçon alimente directement un des 6 plans via `AcademyPlanBridge`, avec Studio Auteur `/admin/academie` (brouillon / publié / retiré pour édition), stratégie vidéo Bunny Stream / Vimeo et import depuis `formation/courses_dump.json`.
- **Reste à faire (prochains chantiers)** :
  1. **Publication Google Play Store (`mobile-v1/`)** : passer `EXPO_PUBLIC_API_URL=https://kiinisawa.com`, ajouter `versionCode: 1` dans `app.json`, configurer `eas.json` et générer le `.aab`.
  2. **Implémentation Jalon 1 de `RFC-002` (Académie Pratique)** : entités, migration, `AcademyPlanBridge` et back-office `/admin/academie`.

## 21/11/2026 — Sanctuaire du Couple 360 (`RFC-001`) : Backend, API Mobile & Écrans natifs
- **Roadmap & Spécifications** : création de `docs/roadmap/ROADMAP.md` (trajectoire 1M € ARR) et `docs/roadmap/RFC-001-sanctuaire-couple-360.md`, indexés dans `docs/index.md`.
- **Backend Symfony (`web/`, commits `6c3325b`, `9ae348d`, `00e6077`)** :
  - Nouvelles entités `CoupleChallenge`, `CoupleChallengeDay`, `CoupleMeditation` + `streakDays` / `lastActivityDate` sur `Couple` + `INTENTION` sur `CoupleItem`. Migration `Version20261121103000` exécutée sur Hostinger.
  - `CoupleSanctuaryCatalog` (versets quotidiens, 4 défis de couple jour par jour, 3 parcours de méditation guidée, 5 signaux *Ping*) et `CoupleSanctuaryService` (validation croisée, streak, notifications push `NotificationType::COUPLE_SANCTUARY`).
  - `MobileCoupleController` : 17 routes sous `/api/mobile/v1/couple/...` (Vue 360 `/home`, projets, intentions, défis, méditations, ping, revue mensuelle `/review` et rapport croisé `/report`).
  - Tests : `tests/Mobile/MobileCoupleSanctuaryTest.php` (**42/42 tests Mobile + Couple passés**).
  - Vitrine `landing.html.twig` : section `#couple` enrichie avec les 4 pièces (*L'Autel*, *Le Jardin des Défis*, *L'Atelier*, *Le Salon*).
- **Mobile Expo (`mobile-v1/`, commits `c7a9324`, `3ec9d9c`)** :
  - 4 écrans natifs dans `app/couple/` (`index.tsx`, `meditation.tsx`, `challenges.tsx`, `projets.tsx`, `salon.tsx`).
  - Porte d'entrée progressive sur l'Accueil (`app/(tabs)/index.tsx`, visible uniquement si couple actif) + cache SQLite hors-ligne (`loadCoupleSanctuaryCache` / `saveCoupleSanctuaryCache`).

## 19/11/2026 — Sécurité mobile, parité tarifaire Euro/FCFA et synchronisation `kiini-mobile`
- **Audit sécurité mobile (`mobile-v1/`, commit `c0fd149`)** :
  - Protection anti-Open Redirect dans `src/notifications/routing.ts` et garde-fou défensif dans `app/_layout.tsx` (tests ajoutés dans `__tests__/notifications.test.ts`).
  - Forçage HTTPS strict en production (`!__DEV__`) dans `src/api/client.ts`.
  - Purge complète de `kv_store` (hors `account` et `push_token`) sur expiration 401 (`clearReadableCacheOnSessionExpiry()` dans `src/storage/localDb.ts`).
- **Parité stricte des tarifs FCFA / Euro (`web/`, commit `c6c3c4d`, migration `Version20261119183000`)** :
  - Décision du fondateur : même prix équivalent en Europe et en Afrique (taux fixe `1 € = 655,957 XAF`).
  - `AppConfig` & base de production Hostinger mis à jour : PRO mensuel **6 500 FCFA** (9,99 €), PRO annuel **52 500 FCFA** (79,99 €), Duo couple **78 500 FCFA** (119,99 €), Organisation **20 000 FCFA** / place / an (30,00 €).
- **Dépôt Git Mobile** : ancienne version (`mobile/`) archivée sur la branche `v0-legacy` de `github.com/ArlaisNTCHANA/kiini-mobile` ; `mobile-v1/` relié et poussé sur `origin/main`.

## 19/11/2026 — Application mobile native V1 : Lot 5 (Revues, Agenda, Partenaires, Défis, Couple & La Méthode)
- **Objectif** : Achever le périmètre complet de l'application mobile native KIINI SAWA.
- **Backend Symfony (`src/Mobile/`)** :
  - `MobilePlannerController` : `/api/mobile/v1/agenda` (GET liste bornée par date ou intervalle, POST création, PATCH mise à jour/complétion, DELETE suppression, isolation stricte par utilisateur).
  - `MobileReviewController` : `/api/mobile/v1/revues/rythmes` (les 5 respirations temporelles de KIINI SAWA via `Rhythms::forUser`), `/api/mobile/v1/revues/hebdo` (GET état et items des 4 plans, POST enregistrement appliquant scores/progrès aux plans et au journal via `WeeklyReviewService::save`), `/api/mobile/v1/revues/mensuelle` (GET/POST réservé Pro sans mention de prix).
  - `MobileCommunityController` : `/api/mobile/v1/partenaires` (liste des partenaires actifs et invitations reçues/envoyées), `/api/mobile/v1/partenaires/invitation` (invitation par email avec contrôle du quota gratuit), `/api/mobile/v1/partenaires/{id}/repondre` (acceptation ou refus), `/api/mobile/v1/defis` (défis collectifs et avancement), `/api/mobile/v1/couple` (vision commune, verset d'ancrage, code d'invitation conjoint).
  - `MobileMethodeSerializer` & `MobileMethodeController` : `/api/mobile/v1/methode/chapitres` (sommaire des 28 chapitres du livre KIINI SAWA, temps de lecture, statuts libre/pro), `/api/mobile/v1/methode/chapitres/{slug}` (texte intégral pour les membres Pro et chapitres publics, ou extrait pratique « L'essentiel » et exercice « Le Sanctuaire » pour les comptes gratuits avec zéro prix ni lien de paiement Apple 3.1.1).
  - Tests unitaires & intégration : `tests/Mobile/MobileLot5Test.php` (5 nouveaux scénarios complets). Suite mobile Symfony : **34 tests, 343 assertions (100 % passants)**. Suite Symfony globale : **455 tests, 8479 assertions (0 régression, 0 échec)**.
- **Mobile Expo (`mobile-v1/`)** :
  - `types/api.ts`, `storage/localDb.ts`, `api/client.ts` : typages stricts, cache SQLite complet pour l'agenda, les revues, les partenaires et les chapitres du livre hors connexion.
  - `i18n/fr.ts` : dictionnaires `planner`, `reviews`, `community`, `methode` conformes au lexique (vouvoiement, zéro terme banni, zéro émoji, zéro mention de tarif).
  - Écrans natifs créés :
    - `app/agenda/index.tsx` (agenda interactif au jour le jour, cases à cocher, création rapide avec modal, suppression).
    - `app/revues/hebdo.tsx` (assistant de revue hebdomadaire : victoires, difficultés, leçons, 3 priorités, évaluation des 4 plans).
    - `app/revues/rythmes.tsx` (tableau de bord des 5 rythmes de vie avec statuts colorés et boutons d'action).
    - `app/partenaires/index.tsx` (partenaires de redevabilité avec invitations et gestion des demandes, onglets défis collectifs et couple).
    - `app/methode/index.tsx` (sommaire visuel des 28 chapitres du livre).
    - `app/methode/[slug].tsx` (lecteur natif du livre, typographie soignée, bascule de taille de texte A-/A/A+, encart « Le Sanctuaire », navigation précédent/suivant, ProGate d'extrait gratuit).
  - Routage et menu : `app/(tabs)/menu.tsx` et `src/notifications/routing.ts` connectent directement toutes les routes vers les écrans natifs.
  - Tests & bundle : **23 tests Vitest passants**, **0 erreur TypeScript**, bundle iOS Expo exporté avec succès (3 552 modules, 5.8 MB HBC).

## 2026-11-19 · Application Mobile KIINI SAWA (Expo SDK 58 / React Native) : Lot 4

- **Lot 4 (« Me connaître » : Mes tests & Mon profil KIINI SAWA)** :
  - **Backend Symfony (`web/src/Mobile/`)** :
    - `MobileTestSerializer` : catalogue structuré des tests par groupes (`personnalite`, `motivations_et_dons`, `auto_evaluations`), questions adaptées pour les blocs de choix forcé DISC (24 blocs de 4 mots) et les échelles de Likert 1-5 / 1-10, rapports détaillés avec points forts, vigilances, figures bibliques et synthèse croisée `ProfileSynthesis`.
    - `MobileTestController` : endpoints `/api/mobile/v1/tests` (GET), `/tests/{slug}/questions` (GET avec `requireTest`), `/tests/{slug}/reponses` (POST pour passation et enregistrement via `AssessmentService`), `/tests/{slug}/rapport` (GET), `/tests/synthese` (GET avec aperçu neutral gate si gratuit ou complet si PRO).
    - `MobileTestTest` : 6 tests unitaires couvrant le catalogue, les questions DISC, l'obligation PRO sans prix, la soumission et consultation de rapport, l'isolation et la synthèse.
    - Suite complète Symfony : **450 tests passants (8 405 assertions), 0 erreur**.
  - **Mobile (`mobile-v1/`)** :
    - Écran `app/tests/index.tsx` : catalogue complet par groupes, carte d'accès à la synthèse « Mon profil KIINI SAWA », statuts d'avancement, temps estimés et consultation des rapports.
    - Écran `app/tests/[slug]/passer.tsx` : passation interactive fluide, support des blocs DISC (choix du plus (+) et du moins (-)) et des échelles 1-5 / 1-10, jauge d'avancement, validation complète et enregistrement.
    - Écran `app/tests/[slug]/rapport.tsx` : rapport complet adapté au test (profil naturel vs adapté pour DISC, axes de Jung, centre et intégration de l'Ennéagramme, top 3 des dons spirituels, jauges Big Five).
    - Écran `app/tests/synthese.tsx` : synthèse croisée « Mon profil KIINI SAWA » (zone de vocation, convergences des tests, ressources, fragilités et priorités de cheminement).
    - Navigation et routage : synchronisés depuis le menu et les notifications.
    - Tests Vitest : 22 tests passants, compilation iOS bundle 100 % OK.
- **Reste à livrer pour le prochain lot** :
  - **Lot 5** : Revues & bilans (hebdo, mensuel), Agenda (`planner`), Partenaires (`social`), Ensemble & La Méthode.

## 2026-11-19 · Application Mobile KIINI SAWA (Expo SDK 58 / React Native) : Lots 2 & 3

- **Lot 2 (Notifications push distantes Expo & rappels quotidiens)** :
  - **Backend symfony (`web/src/Mobile/`)** :
    - Entité `MobilePushDevice` (table `mobile_push_device` avec user_id cascade, hash SHA-256 du token Expo, horodatage, nom d'appareil, plateforme).
    - `ExpoPushSender` : validation regex stricte `Expo(nent)?PushToken[...]`, limitation à 10 appareils par compte, envoi groupé HTTP vers `https://exp.host/--/api/v2/push/send`, élagage automatique des appareils révoqués (`DeviceNotRegistered`), mockable en test via closure statique.
    - `MobilePushSenderDecorator` : décore `PushSender` (`#[AsDecorator(decorates: PushSender::class)]`) pour injecter sans toucher au code existant l'envoi Expo Push dans `ReminderService` et `Notifier`.
    - `MobileNotificationController` : endpoints `/api/mobile/v1/notifications/appareil` (POST/DELETE), `/preferences` (GET/PATCH), `/essai` (POST, rate limit 3/h), `/` (GET), `/{id}/lu` (POST), `/tout-lire` (POST).
    - Tests `MobileNotificationTest` : 6 méthodes testant l'enregistrement d'appareil, la limitation du test, l'isolation des notifications et le décorateur push.
  - **Mobile (`mobile-v1/`)** :
    - `expo-notifications` & `expo-device` installés et configurés.
    - Écran `app/notifications.tsx` : activation appareil, notification d'essai immédiate, réglages fins (heure matinale, jour hebdomadaire, 8 types d'alertes), liste in-app et marquer tout comme lu.
    - Service `src/notifications/service.ts` & `src/notifications/routing.ts` : synchronisation token, listeners de notification au tap pour router vers l'écran natif adéquat.
    - Accès direct via l'icône cloche dans `app/(tabs)/index.tsx` et carte dédiée dans `app/(tabs)/menu.tsx`.
- **Lot 3 (Mes 6 Plans & Progression)** :
  - **Backend symfony (`web/src/Mobile/`)** :
    - `MobilePlanSerializer` : sérialise les 6 plans (`VIE`, `CROISSANCE`, `DEVELOPPEMENT`, `HYGIENE`, `INTENDANCE`, `TRANSMISSION`) avec progression `PlanProgress`, 100 % libellés français, zéro terme banni, et contenu riche.
    - `MobilePlanController` : `GET /api/mobile/v1/plans` (vue d'ensemble des 6 plans, pourcentage global, compteurs) et `GET /api/mobile/v1/plans/{key}` (fiche détaillée d'un plan avec contrôle `Entitlements::require()` renvoyant 403 `pro_required` sans url de paiement).
    - Tests `MobilePlanTest` : 5 méthodes testant la progression, les libellés, le verrouillage PRO et l'isolation des données.
  - **Mobile (`mobile-v1/`)** :
    - Composant `src/components/plans/PlansCircle.tsx` : Cercle SVG interactif reproduisant fidèlement la figure du livre KIINI SAWA (Plan de Vie au centre doré, 5 satellites reliés par rayons et anneaux de progression, cibles tactiles accessibles).
    - `app/(tabs)/plans.tsx` : affichage hors-ligne instantané via cache SQLite, barre de progression globale, cercle SVG tactile, liste des cartes avec pourcentages, prochaines étapes et liens d'action.
    - `app/plan/[key].tsx` : écran de lecture native riche complet pour chacun des 6 plans, checklist des étapes franchies, sections détaillées adaptées à chaque plan, cache SQLite et modal `<ProGate />` si verrouillé.
    - Tests Vitest : 21 tests unitaires passants (`notifications.test.ts`, `apiClient.test.ts`, `syncEngine.test.ts`, `lexicon.test.ts`).
    - Validation Expo iOS Bundle : `npx expo export --platform ios` compilé à 100 % avec zéro erreur.
- **Reste à livrer pour les prochains lots** :
  - **Lot 4** : Mes tests & Mon profil KIINI SAWA (passation des tests, lecture des rapports et synthèse).
  - **Lot 5** : Revues & bilans (hebdo, mensuel), Agenda (`planner`), Partenaires (`social`), Ensemble & La Méthode.

## 19/11/2026 — Application mobile native V1 : Lot 1 (API `/api/mobile/v1` + socle Expo `mobile-v1/`)
- **Choix validés avec le fondateur** : nouveau projet indépendant `../mobile-v1/` (sans toucher à `mobile/`) ; approche **consultation seulement** pour l'offre PRO (zéro prix, zéro lien de paiement dans l'app/API, conformité Apple 3.1.1 / EU DSA) + architecture prête pour IAP (`Subscription::$billingSource`, hook `useEntitlements` et composant `<ProGate>` côté mobile) ; français uniquement et thème clair du livre au lancement.
- **Module `src/Mobile/`** : entité `MobileToken` (table `mobile_token`, empreintes SHA-256 uniquement, `rotated` pour distinguer réutilisation suspecte et simple déconnexion, `ON DELETE CASCADE` vers `user`, migration `Version20261119120000`), colonne `billing_source` sur `subscription`, pare-feu `mobile_api` sans session (`MobileBearerAuthenticator`), rotation à usage unique des jetons (`MobileTokenService`), limitation de débit (`mobile_login_ip`, `mobile_login_account`, `mobile_refresh`), purge dans `app:reminders:send`, `ProRequiredSubscriber` adapté sans `upgradeUrl` sur `/api/mobile/*`.
- **Points d'accès `/api/mobile/v1`** : `connexion`, `jeton`, `deconnexion`, `moi` (GET/PATCH), `compte` (DELETE avec `SUPPRIMER` + mot de passe), `aujourdhui` & `sync` (contrat `QuickDay`), `rituels` (CRUD + plafond gratuit), `journal` & `journal/carnets` (pagination SQL bornée, filtres). Documentation complète : `docs/api-mobile.md`, `docs/modules/mobile.md`.
- **Tests Symfony** : `tests/Mobile/MobileApiTest.php` (12 scénarios dont mode strict `APP_SAME_ORIGIN_STRICT=1`, réutilisation de jeton, isolation utilisateurs, suppression cascade). **Piège noté** : dans les tests fonctionnels avec `AbstractBrowser`, appeler `restart()` avant toute requête devant être dépourvue d'en-tête `Referer` automatique.
- **Reste pour les lots suivants** : Lot 2 (notifications Expo Push + préférences), Lot 3 (lecture des 6 plans), Lot 4 (Mes tests & rapports), Lot 5 (revues, agenda, partenaires, couple/organisation, La Méthode).

## 19/11/2026 — Audit de sécurité : contre-vérification, 4 derniers détails
- Invitations d'organisation sans licence : plafond de 5/jour **par compte** (et non par organisation), et 2 créations d'organisations par compte et par jour (`org_create`). Avec licence : par organisation.
- `json_safe` : les séparateurs U+2028/U+2029 sont maintenant remplacés par ` `/` ` littéraux (le remplacement précédent ne faisait rien) ; `JSON_PARTIAL_OUTPUT_ON_ERROR` retiré (en conflit avec `JSON_THROW_ON_ERROR`), `JSON_INVALID_UTF8_SUBSTITUTE` ajouté pour qu'un texte mal encodé ne fasse pas échouer la page.
- Écran de vérification « leurre » : jetons CSRF contrôlés et délai de 60 s sur le renvoi, mêmes messages qu'une vraie inscription (test comparatif).
- `.env.prod` : `TRUSTED_HOSTS='^(www\.)?kiinisawa\.com$'` (ni localhost ni IP en production ; le développement garde `.env`). Tests : `tests/Shared/FinalChecksTest.php`.

## 19/11/2026 — Audit de sécurité : 4 lots de corrections (commits par lot)
- **Lot 1 (XSS)** : filtre Twig `|json_safe` (JSON_HEX_*) à la place de tout `|json_encode|raw` ; Mermaid `securityLevel: 'strict'` + `htmlLabels: false` + filtre `|mermaid_label` ; directive Alpine du rituel via `data-title` ; `ksEscape()` avant `insertAdjacentHTML` dans l'assistant. Test : `tests/Shared/Twig/XssHardeningTest.php`.
- **Lot 2** : Web Push : liste blanche d'hôtes officiels + contrôle DNS (adresses privées refusées, à l'inscription et à chaque envoi), 10 appareils max, essai limité à 3/h (`PushEndpointValidator`, `RateLimits`). Mode rapide : identifiant opaque de compte (HMAC) lié aux données et aux saisies en attente ; effacement local à la déconnexion (+ désabonnement push) et au changement de compte. **Écart assumé** : sur une session expirée (401) la copie des données du jour est effacée tout de suite, mais les saisies en attente sont gardées (liées à leur compte) pour ne pas perdre un journal écrit hors ligne. Anti-spam : invitations d'organisation (5/jour sans licence, 100 avec), couple, plan par e-mail, mot de passe actuel (profil), formulaires publics. Tests : `PushSecurityTest`, `QuickDayTest`, `AntiSpamTest`.
- **Lot 3** : agenda borné à 366 jours (400 sinon) ; `UserRepository::findAdmins()` ; journal paginé en SQL (50 max, décalage plafonné, COUNT) ; rappels par lots de 200 avec `em->clear()`. Test : `DosProtectionTest`.
- **Lot 4** : contrôle d'origine « fail-closed » dès qu'un cookie de session est présent (variable `APP_SAME_ORIGIN_STRICT`, 1 par défaut, 0 dans phpunit sauf `SameOriginStrictTest`) ; `trusted_hosts` (variable `TRUSTED_HOSTS`, défaut `localhost`, `127.0.0.1`, `kiinisawa.com`, `www.kiinisawa.com` : **ajouter tout autre nom utilisé, ex. une IP pour tester sur téléphone, dans `.env.local`**) ; jetons CSRF sur intendance, axes, principes, assistant, auto-évaluations ; droits PRO sur axes, principes, PDF des auto-évaluations ; rituels : off-by-one corrigé (le nouveau rituel n'est pas dans la collection) ; `DocController` ADMIN + Parsedown sûr ; parrainage : alias d'e-mail et récompense par IP (migration `Version20261119054400`) ; inscription et changement d'e-mail sans énumération ; déconnexion en formulaire POST + jeton (`logout_form`) ; plus aucune route « toutes méthodes » ; `nelmio/api-doc-bundle` retiré ; scripts `bin/ops` en 600/700. Tests : `CsrfTokensTest`, `AccessControlTest`, `ReferralSecurityTest`, `EnumerationTest`, `SameOriginStrictTest`, `OpsScriptsTest`.
- Tests : `FixedCsrfTokenManager` (environnement de test seulement) remplace le gestionnaire de jetons ; les compteurs de limitation sont vidés au début de chaque exécution (`tests/bootstrap.php`). Vérifié aussi dans le navigateur local : déconnexion par formulaire, enregistrement automatique de l'assistant avec vrai jeton (200), jeton absent ou falsifié (400).
- **À vérifier après déploiement** : `chmod 600 .env.local.php` doit rester lisible par PHP-FPM (même utilisateur sur Hostinger) ; le site doit répondre depuis kiinisawa.com ; l'application mobile native (jetons, sans cookie) n'est pas touchée par le mode strict.

## 19/11/2026 — Offre gratuite resserrée : 2 tests gratuits (option A)
- Décision du fondateur : l'offre gratuite contenait trop (les 6 tests, leurs rapports et leurs PDF). Désormais **DISC et Dons spirituels** gratuits (liste réglable dans Admin › Configuration, `AppConfig::freeTests`, migration `Version20261119045553`) ; les 4 autres tests, les PDF des rapports et les lectures croisées sont PRO. L'ancien interrupteur « Tests » (`enableDiscoveryFree`) n'était lu par aucun écran : retiré du formulaire.
- Les résultats déjà obtenus restent consultables (seuls passer/repasser un test PRO est bloqué). Tableau gratuit/PRO, vitrine (`vitrine.s8.09`, `s8.22`), tests, page publique de résultat partagé, liste « premiers pas » et e-mail du jour 3 (renvoient vers un test gratuit) mis à jour. Détail dans `docs/modules/abonnement.md`.
- Mesurer l'effet : `/admin/entonnoir` (comptes, passages à PRO) avant et après ; revoir la liste (ou passer à un rapport allégé, option B) si les gens s'arrêtent trop tôt. Les anciens utilisateurs de production gardent leurs résultats ; à la mise en ligne la liste vaut la valeur par défaut (colonne vide).

## 18/11/2026 — Passation de la version mobile native (Expo)
- Le fondateur confie l'application mobile native à une autre IA. Instructions complètes : **`docs/passation-mobile-expo.md`** (mission, état des lieux, règles permanentes, contrainte des stores et du paiement manuel, API à construire dont l'authentification par jeton, contrat du mode rapide à réutiliser, design, étapes et critères, publication, questions à poser au fondateur).
- Points d'attention transmis : l'ancienne app `mobile/` est gelée (branchée sur l'ancien site) ; `docs/api.md` est périmé ; l'application ne doit ni vendre ni afficher de prix tant que le fondateur n'a pas tranché (règles Apple/Google sur les achats intégrés) ; la soumission aux stores attend les pages légales complétées.

## 18/11/2026 — PWA : « Aujourd'hui en un geste » hors connexion (étape 1)
- Demande : améliorer l'application installable avant de lancer l'application native (qui réutilisera l'API). Détail et règles dans `docs/modules/rapide.md`.
- Page `/rapide` + `GET /api/rapide/aujourdhui` + `POST /api/rapide/sync` : rituels, bilan du jour, journal, prochaine étape ; saisies faites hors ligne gardées dans IndexedDB puis envoyées sans doublon (`sync_operation`, migration `Version20261118203319`). Service worker v3 : garde la coquille, renvoie les écrans du quotidien vers `/rapide` hors connexion. Lien dans le menu mobile, raccourci du manifeste, page « hors ligne » qui y mène.
- Vérifié dans le navigateur : saisie hors ligne simulée → rechargement → envoi automatique. **Reste à vérifier sur un vrai téléphone** (iPhone : installer sur l'écran d'accueil ; couper le réseau ; cocher un rituel ; rétablir).
- Piège de test : `createUser` laisse la collection `habits` vide en mémoire ; vider l'EM (`clear()`) avant la requête. Et `DailyLog` est dans `App\PlanDHygiene\Entity` (l'import erroné a été commis deux fois).
- Reste (étapes suivantes de la PWA) : lecture hors ligne des plans et du journal complet, revues de la semaine et du mois hors ligne, notifications iPhone à vérifier sur appareil.

## 18/11/2026 — Textes du site modifiables dans l'administration (phase 1)
- Demande du fondateur : ne plus mettre de texte dans le code, tout pouvoir modifier ; **brouillon puis publication** ; périmètre voulu : vitrine et pages légales, contenu de la méthode, emails et notifications, livre. Phase 1 faite : le moteur (module `Contenu`, voir `docs/modules/contenu.md`), la vitrine (121 textes), les 4 pages légales (documents Markdown `content/textes/legal/`).
- `Admin › Textes du site` (`/admin/textes`) : recherche, filtres, brouillon, mode aperçu, publication, historique, retour à l'origine. `app:launch:check` compte les `[À COMPLÉTER]` du texte **en ligne** (le juriste peut donc compléter les pages légales sans développeur).
- La conversion de la vitrine a été faite par script puis comparée au rendu d'origine (HTML identique) ; les codes sont `vitrine.sN.NN` (N = section, ordre), stables tant qu'on n'en réutilise pas.
- Migration `Version20261118194935` (tables `site_text`, `site_text_version`) : à jouer en production (le déploiement le fait).
- Reste (phases 2 à 4) : textes écrits en PHP, emails/notifications et reçus, livre, et brouillon/publication pour les textes des tests.

## 18/11/2026 — Schémas du Plan de Vie interactifs
- `Methode\Service\BookFigures` : le contenu de 7 schémas du livre (convictions, cinq réseaux, héritage, trois horizons, corps-âme-esprit, Équation du But avec ses trois exemples, cascade de l'alignement), tiré mot pour mot des tableaux et listes de `content/livre/`. Fonction Twig `book_figure_data(name)` ; `methode/_figure.html.twig` affiche alors le composant `shared/_cycle_figure.html.twig` et replie l'image du livre en dessous. Un schéma sans entrée reste une image (racines, trois témoins, revues, intendance).
- Tests : `BookFiguresTest` (chaque phrase figure dans le chapitre source : si le livre est resynchronisé et change, le test le dit) et `BookFiguresPagesTest` (étapes 1, 2, 10, 11, 12, 13 de l'assistant).
- Piège : l'assistant Plan de Vie n'est accessible qu'après l'onboarding, et les étapes Croissance/Hygiène exigent PRO (compte local de test : onboarding « Plus tard », puis étape 1 gratuite).

## 18/11/2026 — Barre mobile, « Mes rythmes », schéma des saisons interactif
- **Barre du bas (téléphone)** : les libellés sont toujours visibles sous les icônes (10 px, sans majuscules ni espacement, pour tenir à cinq entrées sur 375 px).
- **« Mes rythmes »** (`/bilan/rythmes`, `Bilan\Service\Rhythms`, `templates/bilan/rhythms.html.twig`) : jour, semaine, mois, saison, année, chacun « fait / à faire / en retard / pas encore l'heure ». « En retard » n'apparaît que pour qui a déjà l'habitude du rythme (jamais pour un débutant). Lien depuis Bilan et la navigation « Mon quotidien » ; revue du mois verrouillée PRO comme ailleurs.
- **Schéma des saisons interactif** : composant réutilisable `shared/_cycle_figure.html.twig` (rangée d'étapes à toucher + détail, Alpine) utilisé sur « Ma saison » avec `Seasons::KINDS`, « Vous êtes ici » sur la saison en cours ; l'image du livre reste en dessous, repliée. Autres schémas : le cycle de l'intendant a déjà son étapes vivantes (`stw-steps`) ; les schémas du Plan de Vie (équation, convictions, réseaux, héritage, hygiène, horizons) restent des images du livre, à rendre interactifs avec le même composant si souhaité.
- **Bug corrigé** : `NextStep` (déjà en production) importait `App\Bilan\Entity\DailyLog` au lieu de `App\PlanDHygiene\Entity\DailyLog` : toute personne ayant un Plan d'Hygiène aurait eu une erreur 500 sur l'accueil dès 18 h. Les tests passaient parce que leurs comptes n'avaient pas de plan d'hygiène ; test de régression ajouté (`RhythmsTest::testDayRhythmWithAHygienePlan`). Piège : tester aussi avec un compte complet.

## 18/11/2026 — Bibliothèque de personnages rattachée au type (phase 3)
- 16 types × 2 figures : lectures `TYPE:<CODE>` (`content/lectures/types.json`, 32 lectures sur 29 fiches). `TypeProfiles` : slots remplacés (Boaz, Esther, Daniel, Marie mère de Jésus, Noé, Jonathan, Samson, Élie, Salomon, Élisabeth, etc. ; plus de « Paul à Athènes » ni « Moïse et Jéthro »). Rapport « Type » : fiches complètes (3 épisodes en PDF), 13 pages pour les 16 types, aucune page orpheline.
- Tests : couverture des slots (ennéagramme, dons, type) et clés des fichiers `content/lectures/*.json` (une clé inconnue était ignorée en silence).
- Les rapprochements « type » sont les plus fragiles (les récits ne décrivent pas de types) : le texte le dit explicitement dans « Ce que le texte ne permet pas de dire ».
- Les trois tests (ennéagramme, dons, type) sont maintenant rattachés à la bibliothèque. Reste : relecture par le fondateur (champ `relecture`).

## 18/11/2026 — Bibliothèque de personnages rattachée aux dons (phase 2)
- 15 dons × 2 figures : chaque figure a une fiche avec une lecture `GIFT:<CODE>` (`content/lectures/dons.json`, 29 lectures sur 21 fiches existantes) ; nouvelle fiche Philippe (`content/personnages/10-philippe.json`). `GiftProfiles` : slots remplacés par des personnages individuels (plus de groupes ni de paraboles : Les sept serviteurs, Églises de Macédoine, Bon Samaritain…).
- Rapport des dons : section « Des figures bibliques qui ont ces dons » après les 3 dons principaux (fiches complètes à l'écran ; en PDF 2 épisodes par fiche, 21 pages, aucune page orpheline sur 8 combinaisons mesurées).
- Citations des lectures vérifiées contre la LSG avec un script temporaire (extrait des « … » dans les traits) : à refaire pour toute nouvelle lecture. Piège : un macro Twig ne voit pas le contexte (paramètre `maxEpisodes` à passer explicitement).
- Reste : phase type (16 types × 2 slots, lecture `TYPE:<CODE>`).

## 18/11/2026 — Bibliothèque de personnages rattachée à l'ennéagramme (phase 1)
- Fiches pilotes migrées en JSON ; 7 nouvelles fiches (Jonas, Marthe, Jacob, Saül, Jérémie, Samson, Isaac) dans `content/personnages/09-*.json` ; lectures par test (`lenses`, clé `ENN:<type>`) dans `content/lectures/enneagramme.json` pour 11 fiches existantes.
- `EnneagramProfiles` : Tabitha→Barnabé, David le psalmiste→David, L'Ecclésiaste→Thomas, Jacques et Jean→Moïse. Chaque personnage du rapport ennéagramme a une fiche « Son profil » (test de couverture).
- Reste : mesurer la pagination PDF des 9 rapports ennéagramme ; phases dons (`GIFT:`) et type (`TYPE:`) ; fiches toutes « en cours de relecture ».
- Pagination PDF ennéagramme mesurée (9 types, 15 pages chacun, aucune page < 35 %) : en PDF, la citation finale et la « question à méditer » passent en tête de la page « Pour grandir », et les fiches à lecture ne montrent que 5 épisodes.

## 18/11/2026 — Six fiches fragiles remplacées

Demande du fondateur : remplacer les personnages à matière mince par des personnages « évidents ». Remplacements (même code DISC) : Béréens → Nicodème (C), Lydie → Jonathan (IS),
Tabitha → Élisabeth (SI), Jean le disciple bien-aimé → Marie de Béthanie (SI), Luc → Aquilas et Priscille (CI), Betsaleel → Boaz (CS). `DiscCombos` mis à jour (nom, référence,
phrase courte), fichiers JSON nettoyés, nouveau `08-…json`. Pagination PDF contrôlée (profils C, CI, CS, IS, SI). Citations vérifiées par le test.

## 18/11/2026 — Accueil « Ma prochaine étape » et cercle des plans sur téléphone

**Accueil :** `Dashboard/Service/NextStep` (règles ordonnées : fondations, bilan du jour à partir de 18 h, revue de la semaine samedi soir et dimanche, parcours de
90 jours, plan accessible le moins avancé, sinon relire le Plan de Vie) renvoie UNE action + deux « ensuite » ; carte en tête de l'accueil (au-dessus du bandeau sur
téléphone), les anciens encarts du parcours disparaissent (l'action est dans la carte). Tests : `tests/Dashboard/NextStepTest.php` (heure injectable), `JourneyTest` adapté.
**Cercle des plans :** vérifié en vue téléphone (375 px) : libellés trop petits ; disques 62 → 72, police 14 → 16 px (15 px sous 420 px), cadrage du `viewBox` resserré,
« LE SYSTÈME » masqué sous 560 px. **Reste :** libellés sous les icônes de la barre du bas sur téléphone ; page « Mes rythmes ».

## 18/11/2026 — Fiches de personnages modifiables dans l'administration

Demande du fondateur. Les fiches deviennent une source de `Content` (`figures.library`) : édition par la page « Textes des tests » existante, sans nouveau code d'écran.
Champ `relecture` (« en cours » / « faite ») remplace `reviewed`. Citations LSG et noms de rattachement verrouillés. Libellés lisibles pour les indices du profil.
Piège : `Content::defaults()` est appelé souvent ; `BiblicalFigures::raw()` met les fichiers JSON en cache.

## 18/11/2026 — Bibliothèque de personnages bibliques (32 fiches)

« Lance le tout » : 29 fiches ajoutées (JSON dans `content/personnages/`) sur le modèle validé (profil et indices d'abord, puis récit, fragilité,
grâce, Christ au centre ; cadre doctrinal du fondateur ; LSG). Citations vérifiées par le test (texte biblique local, non versionné). Cas
honnêtes signalés dans les fiches : indices indirects (Timothée, Béréens, Luc), fiches minces (Lydie, Tabitha, Betsaleel), contre-indices (Moïse « fort
patient » ; Jean « fils du tonnerre »), livre d'Esther qui ne nomme pas Dieu. **Non relues par le fondateur** (`reviewed: false`). Reste : relecture doctrinale,
extension aux autres tests (ennéagramme, dons, type) avec la même bibliothèque.

## 18/11/2026 — Fiches bibliques : le profil d'abord

Retour du fondateur : pour qu'un rapprochement soit crédible, il faut montrer d'abord les traits du profil chez le personnage, ensuite
commenter. Refonte de `_figure_sheet.html.twig` : en tête « Son profil : SC » avec, pour chaque dimension DISC, la définition de l'application
(essence), la solidité des indices (nombreux / réels / indirects) et un tableau trait · ce que dit le texte · référence ; puis « Ce que le texte ne
montre pas » (contre-indices) et les limites ; ensuite seulement le lien avec le lecteur, le récit (épisodes étiquetés par dimension), la
fragilité, la grâce et le Christ au centre. Le bloc « Notre lecture » disparaît (remplacé par le profil). Données : `BiblicalFigures[...]['profile']`.
Test : chaque dimension a au moins deux indices référencés (verset cité).

## 18/11/2026 — Fiches de personnages bibliques (pilote)

À la demande du fondateur (les deux phrases par figure « n'apportaient rien ») : 3 fiches complètes (Élie, Joseph, Timothée), structure
« Dans le texte / Notre lecture / Fragilité / Grâce / Le Christ au centre », citations LSG vérifiées par `bin/outils/bible.py` et
`BiblicalFiguresTest`. Texte biblique téléchargé avec l'accord du fondateur dans `var/bible/` (non versionné). Intégrées au rapport DISC (profils D
et SC) ; les mentions courtes « même famille » sont masquées quand des fiches existent. Pagination PDF contrôlée (aucune page orpheline).
**En attente :** relecture doctrinale par le fondateur (`reviewed => false`), puis extension.

## 18/11/2026 — Le regard des proches entre dans le moteur

`InsightEngine` reçoit le regard des proches (DISC, dons) via `ProfileSynthesis::closeOnes()` ; 6 lectures nouvelles + renfort de la lecture
« adaptation excessive » ; invitation à demander ce regard dans la synthèse (`closeInvites`). Anonymat : seules les synthèses ≥ 3 réponses.
Tests : `InsightEngineTest` (15, dont un parcours réel avec trois réponses de proches). **Reste :** recalibrage avec de vrais résultats ;
ajouter d'autres tests au regard des proches (Big Five, ennéagramme) si le fondateur le décide.

## 18/11/2026 — Lectures internes et vocation nuancée

Suite de l'InsightEngine : 7 rapprochements de facettes du Big Five et 7 paires de dons (lectures « internes », drapeau `internal`),
`insightsFor()` renvoie jusqu'à 2 lectures croisées + 1 interne par rapport ; panneau titré « Une lecture au sein de ce test » quand il n'y a
que de l'interne. Zone de vocation : bloc « Comment l'exercer, selon votre tempérament » (`vocationNuances`, Big Five). Tests :
`InsightEngineTest` (10). Pagination PDF contrôlée. **Non vu à l'écran :** aucun profil de test local ne déclenche encore ces règles internes ;
elles sont couvertes par des tests unitaires.

## 18/11/2026 — « Mon profil KIINI SAWA » : lectures croisées (InsightEngine)

Demande du fondateur : une vraie intelligence derrière la synthèse, et pas seulement un agrégat. Ajouté : `Service/InsightEngine.php`
(13 règles explicites, preuves citées, confiance selon le nombre de tests, question + premier pas relié à un plan), page « Lectures croisées »
dans la synthèse, encart « Ce que vos autres tests ajoutent » dans chaque rapport (écran et PDF, PRO ; teaser pour le gratuit),
partial `report/_insight_card.html.twig`. Pagination PDF mesurée (synthèse 10 p., ennéagramme 12 p., DISC 14 p., aucune page orpheline).
**Honnêteté :** règles et seuils écrits à la main, non validés statistiquement ; `ENNEAGRAM_EXPECTS` est une lecture usuelle, pas une
preuve. **Reste :** recalibrer avec de vrais résultats ; lire aussi le regard des proches (ConfirmationService) dans le moteur ; lectures
internes à chaque test (facettes Big Five qui se contredisent, combinaisons de dons) ; moteur de vocation qui pèse aussi ennéagramme et Big Five.

## 18/11/2026 — DISC : « Regard croisé » avec le Big Five

Le test « Style comportemental » n'est plus proposé depuis l'arrivée du DISC (absent de `Instruments::GROUPS`, voir `DiscTest`) ; il ne
sert qu'à relire d'anciens rapports. Son calcul (`Scorer::style`) existe déjà dans tout résultat Big Five / Profil complet.
Ajout : `ReportBuilder::crossView()` confronte le DISC au style déduit du Big Five le plus récent (confirmé / voisin / nuancé) sans
mélanger les scores ; bloc dans `disc/_report.html.twig` (page « Votre profil en situation », écran et PDF) ; sans Big Five, invitation
à le passer (écran seulement). Branché dans `AssessmentController::report` et `reportPdf`. Tests : `tests/Personnalite/CrossViewTest.php`.
Pagination PDF mesurée : toujours 13 pages, aucune page orpheline.

## 18/11/2026 — Rapports de tests : PDF plus propre (DISC mesuré)

Constat sur le PDF DISC du fondateur (16 pages) : 3 pages presque vides (5, 7, 12 : quelques lignes débordées), page de garde bleu
nuit hors palette du livre, pastille « Modérée » mal alignée, question réflexe coupée (« ? » seul en bout de ligne).
Corrigé (rendu local mesuré : 13 pages, aucune page orpheline) : compaction du PDF (interligne, marges, tuiles) dans
`report/_styles.html.twig`, boussole plus petite, hauteur minimale des tuiles « vu par les autres », espaces insécables avant « ? »,
intensité en étiquette lisible, page de garde en vert du livre (`report/_cover.html.twig`, commune à tous les rapports).
Outil de mesure : générer le PDF via un test temporaire (`tests/Personnalite/DiscTest.php` montre comment créer un `Assessment`), puis
le rendre avec PDFKit (swift) ; poppler/ImageMagick absents sur le Mac. **Pas encore revu :** écran (page web du rapport), Big Five,
ennéagramme, dons, synthèse : mêmes styles communs, à contrôler de la même façon.

## 18/11/2026 — Icônes affichées en texte et disparues (suite du lot A)

Deux défauts hérités du remplacement des émojis : (1) des balises `<i data-lucide=…>` rangées dans des tableaux Twig étaient
imprimées échappées (« <i data-lucide… » visible sur Organisation, Couple, humeurs du journal et de l'accueil, états de la
carte du Plan de Vie) → `|raw` ajouté ; (2) Turbo remplaçait le `<body>` sans redessiner les icônes (menu sans pictogrammes
après un clic) → `turbo:load/render/frame-load` appellent `lucide.createIcons()`. Étiquettes des diagrammes Mermaid : plus de balise
d'icône (elle y était invisible). Gardes : `NavigationTest::testNoIconMarkupIsDisplayedAsText`, `DesignRulesTest::testIconsAreRecreatedAfterTurboNavigation`.
Leçon : après tout remplacement en masse, rendre les pages et chercher `&lt;i data-lucide` dans le HTML.

## 18/11/2026 — Vitrine : figure des six plans en SVG

L'image du livre (`fig_6plans.png`) affichait « Plan de Développement » sans « personnel » ; `figs.py` ne se régénère pas sur ce Mac
(`rsvg-convert` et polices Carlito/Caladea absents, sortie vers `/home/claude/...`). La vitrine utilise donc un SVG intégré :
`templates/dashboard/_six_plans_figure.html.twig` (noms complets, couleurs du livre). Le cercle de « Mes plans » dit aussi
« Développement personnel ». **Reste (auteur) :** corriger la ligne 102 de `figs.py` (`"Plan de\nDéveloppement\npersonnel"`) pour le livre.

## 18/11/2026 — Bascule vers kiinisawa.com (code prêt, pas encore déployé)

Décision du fondateur : l'application passe de `app.kiinisawa.com` à `kiinisawa.com` (le site Hostinger Website Builder
est abandonné ; personne n'a encore reçu de lien `app.`, donc pas de redirection). Fait : références remplacées
(README, AGENTS, `env.prod.local.exemple`, page d'installation, rapport de test, brief média, `app:launch:check`,
`docs/mise-en-ligne.md`), test `tests/Shared/CanonicalDomainTest.php` (aucune mention de `app.` dans templates/src/config).
**Reste, côté serveur (à faire par le fondateur puis par moi) :** désactiver le Builder, ajouter `kiinisawa.com` à
l'hébergement vers `~/kiini/public`, SSL ; puis changer `DEFAULT_URI` dans `~/kiini/.env.prod.local`, mettre à jour
`HOSTINGER_DIR` dans `bin/ops/hostinger.local` si le dossier change, vider le cache, vérifier connexion, email, installation.
Connexions, notifications poussées et installation sur téléphone sont liées à l'adresse : tout le monde se reconnecte une fois.

## 2026-11-17 · Lot C : le cercle des plans vivant sur « Mes plans »

- **« Mes plans »** : la figure fixe des 6 plans est remplacée par un cercle SVG interactif
  (`plan_de_vie/_plans_circle.html.twig`) : chaque plan est un lien, entouré d'un **anneau de progression** ; survol, focus
  clavier ou premier toucher (mobile) affichent ses étapes et un bouton « Prochaine étape ». Plans PRO verrouillés : lien
  vers l'abonnement. Couleurs `--plan-*`.
- **`PlanDeVie\Service\PlanProgress`** : 3 ou 4 étapes simples par plan, tirées du livre (écrire, relier à un objectif,
  évaluer, rendre compte). Ce n'est pas un score de qualité : « 100 % » = étapes de départ franchies. Pour changer les étapes
  d'un plan, modifier ce seul fichier ; `tests/PlanDeVie/PlanProgressTest.php` vérifie les routes.
- Données ajoutées par `AbstractPlanController::renderStrategies` (`planProgress`).
- **Photo** : le fondateur ne veut pas de photo de lui sur la vitrine (mémoire `kiini-no-personal-photo`).
- **Reste (lot C)** : accueil « Ma prochaine étape » (réutiliser `PlanProgress` + parcours + bilan du jour), page « Mes
  rythmes », une action principale par écran ; lot B (composants uniques).

## 2026-11-17 · Lot A de l'audit design : zéro émoji, couleurs, casse

- **Zéro émoji dans l'interface** : 208 pictogrammes remplacés par des icônes Lucide (`<i data-lucide="…" class="ks-ico">`,
  style `.ks-ico` dans `app.css`) dans les textes, retirés dans les attributs, scripts, pages imprimables et libellés de
  carte. Messages PHP nettoyés. Restent permis : ✓ ✗ → ← (signes typographiques) et les sorties console.
- **Garde-fou** : `tests/Shared/DesignRulesTest.php` refuse tout émoji dans `templates/` et `src/` (hors `Command/` et emails)
  et l'ancien turquoise. Pour une icône : `<i data-lucide="nom" class="ks-ico" aria-hidden="true"></i>`.
- **Couleurs** : bandeau d'accueil en vert forêt avec halos sauge et or (plus de bleu ni d'indigo) ; teintes vives restantes
  (bleu, indigo, violet, rose, ambre) ramenées à la palette du livre dans les écrans de l'application. Les **rapports de
  tests** (DISC, ennéagramme…) et les pages « visualiser » gardent leurs couleurs propres, voulues.
- **Casse française** : « Balance interne », « Objectifs spécifiques », « Réseau de croissance »… (le livre garde les titres
  « X & Y » en majuscules : conservés). « Défis & Challenges Collectifs » → « Défis collectifs ».
- **Bug corrigé** : la page d'administration « Entonnoir » (déployée le 17/11) utilisait un filtre Twig `|min` inexistant et
  aurait donné une erreur 500 ; corrigé (`min()`), test de rendu ajouté. **À déployer.**
- **Reste de l'audit** : lot B (un seul modèle de bouton, d'en-tête, de carte ; styles en ligne), lot C (accueil « Ma
  prochaine étape », « Mes rythmes », une action principale par écran), visuels interactifs.

## 2026-11-17 · Audit design n° 2 : noms, vitrine, entonnoir

Audit : `docs/audit-design-2-strategique-2026-11-17.md` (vitrine, premier usage, interactivité, noms).
- **Noms** : « Mes plans » partout. `/mes-plans` (route `app_plans`, `PlansOverviewController`, gabarit `plans.html.twig`) ;
  `/mes-strategies` redirige en 301 (anciens courriels). Le menu choisit la rubrique par le **préfixe le plus long**
  (`/mes-plans/rituels` reste dans « Mon quotidien »). « Stratégie » est réservé au sens du livre.
- **Vitrine** (`dashboard/landing.html.twig`) : titre « Bâtissez la vie pour laquelle Dieu vous a créé », couverture du livre
  en tête et dans une section « Le livre », Équation du But (figure du livre), cercle des 6 plans, icônes Lucide à la place
  des émojis, lien vers l'introduction du livre. Promesse corrigée : le gratuit a « l'essentiel de chaque chapitre », PRO « le
  livre en entier » (aussi dans `abonnement/index`).
- **Couverture** : `assets/images/livre/couverture.png` = la couverture HD **recadrée au-dessus du nom de l'auteur**
  (règle : son nom n'est pas publié tant que les mentions légales ne sont pas prêtes). Quand elles le seront, on pourra
  mettre la couverture complète (`livre-et-ressources/livre/KIINI_couverture_HD.png`).
  Piège : `sips -c` recadre toujours au centre (ignore `--cropOffset`) ; le recadrage a été fait en Python (PNG).
- **Entonnoir** : `Media\Service\FunnelReport`, compteur `daily_visit` (visites de la vitrine par jour, robots écartés, aucune
  donnée personnelle), page `/admin/entonnoir` (visites, comptes, email vérifié, onboarding, parcours, PRO). Les visites ne
  sont comptées que depuis le déploiement. Test : `tests/Media/FunnelTest.php`.
- **Reste (audit n° 2)** : visuels interactifs (cercle des plans cliquable avec progression, carte cliquable, rythmes),
  accueil « Ma prochaine étape », puis lots A, B, C de l'audit n° 1 (zéro émoji dans l'application, composants uniques).
- Pas de capture d'écran de l'application sur la vitrine (pas de photo ni de témoignage non plus : ne rien inventer).

## 2026-11-17 · Identité visuelle du livre dans l'application

- Demande du fondateur : cohérence visuelle avec le livre (couleurs, schémas) ; **les polices restent** (Playfair, Inter).
- Palette du livre dans `base.html.twig` (`:root`) : vert `#2E6B53` / forêt `#1F4D3A`, or `#C8962E`, sauge, neutres
  légèrement verts ; anciennes valeurs turquoise remplacées partout (60 fichiers) ; `teal-*` de Tailwind redéfini.
- Couleurs des plans (`--plan-*`) selon la figure Être/Faire/Avoir/Donner ; appliquées à la vue d'ensemble (5 cartes
  sur une ligne), à la carte stratégique et sa légende, aux pages « visualiser » des plans, à la revue de la semaine.
  Badges PRO en or ; avertissements de l'analyse de cohérence en or.
- Encart « Comprendre cette étape » et citations du livre : vert pâle et filet d'or, icônes au lieu d'émojis.
- Schémas du livre placés (`methode/_figure.html.twig`) : 6 plans (vue d'ensemble), cascade (carte), saisons (Ma saison),
  cycle de l'intendant (Intendance), revues (Bilan), Équation du But, convictions, réseaux, héritage, hygiène, horizons
  (assistant, repliés), racines (rituels), trois témoins (feedback) ; ouvertures de parties en tête des chapitres.
- **Signalé à l'auteur** : la figure Être/Faire/Avoir/Donner dit « AVOIR : De quoi ai-je besoin ? » et BE/DO/HAVE/GIVE
  (non utilisée dans l'application) ; les ouvertures de parties posent les formules en questions (« Qui suis-je… »).
- Rappel : le prénom de l'auteur reste dans l'histoire du chapitre 10 (accord du 17/11) ; la signature reste retirée.

## 2026-11-17 · Phase 2 : le parcours de 90 jours (livre, annexe A)

- `/parcours` (`Methode\Controller\JourneyController`, contenu `Methode\Service\Journey::PLAN`) : les 13 semaines de
  l'annexe A, mot pour mot (chapitres, « ce que tu produis »), avec pour chaque semaine les chapitres à lire et des
  boutons vers les écrans où écrire (étapes de l'assistant, Ma saison, bilan du jour, Plan d'Intendance, rituels…).
- Avancement : `Methode\Entity\JourneyProgress` (date de départ, semaines terminées) ; semaine en cours calculée depuis
  la date de départ (`Journey::currentWeek`). Migration `journey_progress`.
- Entrées : carte en tête de la Méthode (comptes connectés), rappel de la semaine en cours sur l'accueil (`/dashboard`),
  invitation tant que le parcours n'est pas commencé.
- `tests/Methode/JourneyTest.php` vérifie que chaque semaine pointe vers des chapitres et des écrans qui existent :
  à garder vert si l'on renomme un chapitre ou une route. 214 tests verts.
- Les titres des semaines gardent le « tu » du livre (extraits du livre), le reste de la page vouvoie.

## 2026-11-17 · Phase 1 bis : les pratiques du livre dans l'application

- **Vérification visuelle** en local avec un compte de test PRO (`var/compte-de-test.local`, non versionné) : page
  d'Intendance, vue d'ensemble, Équation du But. Corrigé : retour sur l'élément après enregistrement (formulaires sans
  Turbo + défilement vers l'ancre), « Hygiène de vie » dans les titres.
- **Intendance dans la revue du mois** (compte rendu, chapitre 18) : état et action faite des priorités, date du dernier
  point (`MonthlyReviewController::saveStewardship`).
- **Intendance sur la carte stratégique** : lien facultatif d'un élément vers un objectif (`StewardshipItem::lifeGoal`) ;
  nœuds « ⚖️ » sur la carte ; alerte du chapitre 21 « Absent de la carte : … » pour tout plan qui ne soutient aucun objectif.
- **Ma saison** (`/bilan/saison`, `SeasonController`, `Bilan\Service\Seasons`, chapitre 11) : saison de 3 mois, thème,
  nature (semis, croissance, récolte, hiver : travail et piège du livre), revue de saison, historique. Entité `Season`
  existante, jusque-là inutilisée.
- **Bilan du jour** (`/bilan/du-jour`, `DailyReviewController`, chapitre 17) : intention tenue, énergie, humeur, stress,
  gratitude, tendances sur 14 jours. Stocké dans `DailyLog` (déjà utilisé par l'Agenda pour l'intention du jour).
- **Phrase d'éternité** et « déplacement de trésor » (chapitre 19) : étape 11 de l'assistant, affichés en tête du Plan de
  Transmission (`PlanDeTransmission::eternityPhrase`, `treasureShift`).
- **Le Sanctuaire** : chaque encart « Comprendre cette étape » propose l'exercice du chapitre (`BookLibrary::sanctuary`).
- **Ne manque jamais deux fois** (chapitre 22) : rappel sur la page des rituels pour les rituels quotidiens manqués la veille.
- **Axe « Ressources » du test Hygiène** : test inchangé (comparaison des passations) ; à l'étape 12, cet axe n'est plus
  proposé comme domaine d'hygiène mais renvoyé au domaine « Temps » du Plan d'Intendance.
- 3 migrations (lien objectif, saisons et bilan du jour, phrase d'éternité). 212 tests verts.
- **Pièges** : dans un gabarit enfant, ne pas nommer une variable `active` (écrasée par le menu de `base.html.twig`) ;
  `Habit` réécrit `createdAt` au `PrePersist` (dans un test, antidater en SQL puis `clear()`).
- **Choix retenus** : l'application garde le « vous », le livre le « tu » ; le mot reste « Agenda ».

## 2026-11-17 · Le livre : trois niveaux d'accès

Décision du fondateur : le livre est un produit en soi (vente, KDP), l'application fait pratiquer.
- Visiteur : 3 premiers chapitres en entier (`BookLibrary::PUBLIC_CHAPTERS`), extrait des autres.
- Compte gratuit : **l'essentiel** de chaque chapitre (`BookLibrary::essentials` : partie, sous-titre, verset, premier
  paragraphe, Le Sanctuaire, Ce que j'écris, À retenir ; ni les histoires ni « Pour les groupes »), extrait du texte de
  l'auteur sans réécriture.
- PRO (essai compris) : texte intégral. Interrupteur « Le livre en entier (La Méthode) » dans Configuration
  (`AppConfig::enableMethodFree`, désormais faux par défaut ; migration `Version20261117151426` le met à faux).
- Déployé le 17/11/2026 à 15 h 15 (UTC). **Piège du déploiement** : pendant les ~10 s entre l'envoi des fichiers et la
  reconstruction du cache, une nouvelle route (ici `app_plan_d_intendance`, appelée par le menu) donne des erreurs 500
  (6 dans le journal, toutes avant 15:15:46). Sans gravité ; à corriger un jour en vidant le cache avant d'ouvrir le menu.
- Pas de code imprimé dans le livre pour l'instant : KDP imprime le même code dans chaque exemplaire. Idée retenue
  pour la sortie du livre : un code de bienvenue (prolongation de l'essai, une fois par compte), sans risque s'il circule.

## 2026-11-17 · Phase 1 : l'application alignée sur le nouveau livre (6 plans, Plan d'Intendance)

Contexte : l'auteur a ajouté au livre le **Plan d'Intendance : ce que je gère** (manuscrit
`../livre-et-ressources/sources/livre/manuscrit.md`, partie VI, chapitre 18 ; fiche `../livre-et-ressources/CONTEXTE_POUR_IA.md`).
Décision et suite : `docs/DECISION-plan-d-intendance.md`. Le livre et l'application doivent sortir ensemble sans se contredire.

- **6 plans, noms et formules du livre** : `PlanCatalog::PLANS` (clé `INTENDANCE` entre `HYGIENE` et `TRANSMISSION` ;
  la clé `question` porte la formule du livre : « Qui je suis, où je vais », « Ce que je développe », « Ce que je gère »…).
  « Plan de Développement personnel », « Plan d'Hygiène de vie » partout ; plus de « quatre plans » / « 5 plans »
  visibles (navigation, accueil, abonnement, courriels, revue de la semaine). Lexique : `docs/lexique.md`.
- **Module `PlanDIntendance`** (doc `docs/modules/plan_d_intendance.md`) : page guidée (pas d'étape dans l'assistant,
  trop monolithique : `wizard.html.twig` fait 2 000 lignes), inventaire prérempli depuis le Plan de Vie et les tests,
  état, décision, action, 5 priorités au plus, compte rendu ; vue sur une page. PRO, interrupteur gratuit dans
  l'administration (`enableStewardshipFree`). Migration `Version20261117145446`. Carte dans la vue d'ensemble.
- **La Méthode lit le nouveau livre** : `app:livre:sync` découpe le manuscrit en 28 fichiers `content/livre/`
  (`BookLibrary::CHAPTERS`) ; retire dédicace, page auteur, signature et marqueurs « [HISTOIRE PERSONNELLE] »,
  « [À COMPLÉTER] », « [… À CONFIRMER] ». Anciennes adresses redirigées (`BookLibrary::LEGACY_SLUGS`, 301). Encarts
  « Comprendre cette étape » remappés (`STEPS`, dont `intendance` → chapitre 18).
- **Équation du But** dans l'étape 1 de l'assistant (« Je suis créé pour … afin d'apporter … chez … ») : trois champs
  qui écrivent le But ; le champ enregistré reste `purpose_statement`.
- Tests : `tests/PlanDIntendance/`, `MethodeControllerTest::testNewBookWithStewardshipChapter`,
  `WizardTestResultsTest::testPurposeEquationInStepOne` ; 204 tests verts.
- **Pièges** : `docs/livre/` est l'ancienne version (gardée, `README-OBSOLETE.md`) ; sur macOS, `grep -Z` ne sépare
  pas par NUL (utiliser `grep -l | xargs`).
- **Reste (phase 1 bis)** : bilan du jour, saisons (thème de 3 mois, revue de saison), phrase d'éternité dans la
  Transmission, nom « Le Sanctuaire » pour les exercices, « ne manque jamais deux fois », Organisateur ou Agenda (un
  seul mot à choisir) ; Intendance dans la revue du mois et la carte stratégique ; axe « Ressources » du test Hygiène.

## 2026-11-17 · Cohérence des plans, lot 1 : l'assistant reprend les résultats des tests

- `PlanDeVie\Service\TestResultsForPlans` : derniers résultats sous forme utile aux plans (DISC 16 profils, type,
  ennéagramme, Big Five dominant, dons + dons confirmés ou vus par les proches, 3 axes prioritaires du test Hygiène).
  Lit les **scores** (`Assessment::getScores`), pas les rapports illustrés (plus lents) ; noms via `Content::get`.
- Assistant (`WizardController` passe `testResults` et `discOptions`) :
  - étape 5 : préremplie depuis les tests quand rien n'est saisi, mention « Issu de votre test du … » ou « Votre dernier
    test indique … » (partiel `templates/plan_de_vie/wizard/_test_hint.html.twig`), liens « Voir mon profil KIINI SAWA »
    et « Passer les tests » ; « Style comportemental » → **Profil DISC** avec les 16 profils ;
  - étape 4 : puces « + don » (`_gift_suggestions`, JS `addSuggestedTalent`) ; étape 12 : puces des axes prioritaires
    avec la note (`_hygiene_suggestions`, JS `addSuggestedHygieneDomain`) ; étape 11 : rappel « Vos dons » (`_gifts_reminder`) ;
  - étape 2 avec `plan=CROISSANCE` : phrase sur la Balance interne.
- Plan de Transmission ouvert (`strategies.html.twig`) : rappel « Vos dons » (`giftResults`, ajouté par
  `AbstractPlanController::renderStrategies`). Les 4 phrases d'ouverture des plans réécrites selon la grille (doublon « (Être) » retiré).
- **Piège corrigé** : les tests écrivent aussi leurs scores bruts (JSON) dans `ProfileTest` (DISC, BIG5) ; l'assistant
  les prenait pour une saisie et rien n'était sélectionné. `PlanDataProvider::getWizardData` ne garde plus que des
  valeurs de la liste, la plus récente par date.
- Tests : `tests/PlanDeVie/WizardTestResultsTest.php`. Non vérifié à l'œil dans un navigateur (couvert par les tests fonctionnels).
- Reste : lots 2 et 3 de `docs/A-FAIRE-coherence-des-plans.md` (décisions du fondateur).

## 2026-11-17 · Audit de cohérence des 5 plans

- Audit détaillé : **`docs/A-FAIRE-coherence-des-plans.md`** (lot 1 fait ; lots 2 et 3 à décider).

## 2026-11-17 · Les 5 plans : questions, ordre et icônes de la méthode

- Référence fournie par le fondateur (diapositive « Les 5 plans de la méthode KIINI ») : une question par plan, ordre
  Vie → Croissance → Développement → **Hygiène → Transmission**, puis « le Système » (carte, habitudes, revues).
- `PlanCatalog::PLANS` porte désormais `question` et `desc` dans cet ordre (source unique) ; menu, vue d'ensemble
  (cartes réordonnées, question en italique, icônes sprout / wrench / heart-pulse / hand-heart), en-tête de chaque plan
  ouvert et du Plan de Vie. Hygiène : sous-titre « Le soutien » (et non plus « Le Système »).
- « Mon quotidien » présenté comme le Système (description dans le panneau et le menu du téléphone).
- Grille ajoutée à `docs/lexique.md` ; `NavigationTest` vérifie questions, contenus et ordre.

## 2026-11-17 · Correction : contenu du Plan de Croissance

- **Erreur commise** : le menu décrivait la Croissance avec « compétences » (ancienne version à 3 axes du livre).
  Décision du 15/11/2026 (`docs/plan-v1.md` §6.1) : **Compétence & Connaissance → Plan de Développement** ; la Croissance
  garde Caractère & Conviction, Relation & Réseau, valeurs d'alignement.
- **Source unique** des descriptions des plans : `PlanDeVie\Service\PlanCatalog::PLANS[...]['desc']`, utilisée par le menu
  (`NavigationExtension`) et la vue d'ensemble (`strategies.html.twig`). `NavigationTest` le vérifie.
- Corrigé aussi : zone de vocation « L'enseignant » → Plan de Développement ; Équilibre « Développement personnel » →
  Croissance (caractère) et Développement (apprentissages) ; fiche `docs/modules/plan_de_croissance.md`.
- **Attention** : le livre (`docs/livre/CHAP_09_LES_3_AXES.md`, `SUMMARY_PLANS.md`) décrit encore l'ancienne version ;
  ne pas s'en servir pour décrire les plans dans l'interface, et ne pas le réécrire sans l'auteur.

## 2026-11-17 · « Mes stratégies » retiré (décision du fondateur)

- Selon le livre (chapitre 10), une **stratégie** est un moyen d'atteindre un objectif, *dans* un plan : les 4 plans
  ne sont donc pas des « stratégies ». La rubrique « Mes plans » liste désormais directement le Plan de Vie et les
  4 plans (badge PRO pour les comptes gratuits), puis la **« Vue d'ensemble de mes plans »** (ancien hub `/mes-strategies`,
  adresse et route `app_strategies` inchangées).
- Libellés mis à jour (pages, emails, abonnement, bilan) ; `docs/lexique.md` et la charte modifiés ;
  `LexiconTest` interdit « Mes stratégies » et « plans stratégiques » dans le texte visible.
- Le mot « stratégie » reste employé dans son sens du livre (stratégies d'un plan, carte stratégique).

## 2026-11-17 · Navigation par rubriques

- Constat (audit de navigation) : fonctionnalités majeures cachées dans le menu du compte (Mes tests, Agenda,
  Partenaires, Couple…), menu « Plus » du téléphone en liste plate de 15 entrées, ordinateur et téléphone différents.
- Refonte : `Shared/Twig/NavigationExtension` = **une seule définition** ; six rubriques (Aujourd'hui, Me connaître,
  Mes plans, Mon quotidien, Ensemble, La Méthode) avec panneaux sur ordinateur et menu groupé sur téléphone ; menu du
  compte réduit au compte. Adresses des pages inchangées. Détail : `docs/design.md` (Navigation).
- **Piège Alpine** : un `@click.outside` sur chaque panneau (même masqué) referme le menu juste après l'avoir ouvert ;
  un seul `@click.outside` sur la barre.
- Vérifié : le message « Plan de Croissance envoyé… » vu dans le texte de « Mes stratégies » est une notification
  masquée hors écran (pas visible).
- Tests : `tests/Shared/NavigationTest.php`.

## 2026-11-17 · Historique et évolution des tests

- Les passations étaient déjà toutes conservées (`assessment`, `profile_test`), sans interface. Ajouté :
  - `Service/TestHistory` : séries `disc`, `bigfive` (profil complet + Big Five essentiel), `type`, `enneagramme`,
    `dons-spirituels`, `equilibre`, `hygiene` ; libellé du résultat principal par passation ; évolution (courbes
    `ReportCharts::lines`, lecture « ce qui a changé », tableau avant/aujourd'hui, frise des changements).
  - « Vos passations » sous chaque rapport (`templates/personnalite/_history.html.twig`), lien vers chaque ancien rapport.
  - `/mes-tests/evolution` (tests repassés) et `/mes-tests/evolution/{série}` (`SynthesisController::evolution`).
  - Auto-évaluations : consultation d'une passation précise `/mes-tests/{type}/resultats/{id}` et PDF `?id=`.
  - Liens depuis le catalogue (« Mon évolution et l'historique de mes tests ») et la synthèse (« Votre évolution »).
- **À savoir** : les scores d'une passation sont figés, mais les textes suivent le contenu actuel (`Content::get`) ;
  les réponses IPIP se cumulent entre questionnaires (voulu).
- Ce journal (`docs/SUIVI-IA.md`) a été créé à ce moment, à la demande du fondateur : **le tenir à jour à chaque chantier**.

## 2026-11-17 · Confirmation par les proches (DISC, dons)

- `ConfirmationService`, `ConfirmationController`, tables `confirmation_request` / `confirmation_answer`.
- Lien public `/confirmer/{jeton}` (déclaré public dans `security.yaml` et `SecurityGuardsTest`), sans compte, anonyme,
  champ piège, une réponse par session, 50 au plus. Résultat visible **à partir de 3 réponses** (anonymat).
- DISC : 4 descriptions sans lettre (`DiscProfiles::OBSERVED`), ordre propre à chaque lien. Dons : jusqu'à 5 cochés.
- Section `_confirmation.html.twig` dans les rapports DISC et dons (et le PDF si ≥ 3 réponses).

## 2026-11-17 · Nuances, contextes communautaires

- Intensité : `ReportBuilder::discIntensity`, `giftStrength`, netteté de l'ennéagramme, traits Big Five extrêmes.
- DISC naturel ≠ adapté : `DiscProfiles::ADAPTATION` (12 textes).
- « Dans la famille élargie et la communauté » : constantes `COMMUNITY` (DISC, ennéagramme, types).
- **Piège rencontré** : un script Python a vidé un fichier (`open(p,'w').write(open(p).read())`) : ne jamais lire et
  écrire le même fichier dans la même expression. Restauré par `git checkout`.

## 2026-11-17 · Synthèse « Mon profil KIINI SAWA », actions reliées aux plans

- `/mes-tests/synthese` : `ProfileSynthesis` croise les derniers résultats dès 2 tests (convergence sur 3 axes, zone de
  vocation DISC × famille de dons, ressources, fragilités, 3 priorités). Gratuit : carte d'identité + convergences ;
  PRO : le reste et le PDF.
- Boutons « Ajouter à mes rituels / à mon Plan de Croissance » (`TestActionService`, table `test_action`) ; rappel
  unique à 30 jours (`ReminderService::testFollowUps`, type `GOAL_DEADLINE`).

## 2026-11-17 · Refonte visuelle des rapports

- PDF : polices Inter et Playfair Display statiques (`resources/fonts/pdf`, OFL, téléchargées depuis Google Fonts avec
  l'accord du fondateur) enregistrées par `PdfFactory` (chroot sur le dossier des polices).
- Icônes SVG maison et logo : `Twig/ReportVisualsExtension` (`report_icon()`, `brand_logo()`).
- « L'essentiel en une page » + sommaire (`_essentials.html.twig`) après chaque page de garde.
- **Pièges Dompdf** : SVG simple uniquement (pas de `text-anchor`, pas de marqueurs ; largeur/hauteur du SVG égales au
  `viewBox`, sinon le dessin est réduit) ; pas de flex/grid (tableaux) ; police sans glyphe = caractère vide (d'où les
  icônes SVG au lieu de ✓ ▲ ☐).

## 2026-11-17 · Textes des tests modifiables (admin)

- Admin › Textes des tests (`/admin/tests/textes`) ; table `content_override` ; **toujours lire les textes via
  `Psychometrie\Content::get('source')`**, jamais directement les constantes (sinon les modifications ne s'affichent
  pas). Structure, calcul, couleurs et questions IPIP verrouillés.

## 2026-11-16 → 17 · Rapports illustrés (7 tests) et DISC complet

- DISC à choix forcé (`DiscBank`, 24 blocs), profil naturel (« le moins » inversé) et adapté (« le plus »), 16 profils
  (`DiscCombos`), contenus tirés de la formation DISC du fondateur (avec son accord, son nom n'apparaît pas dans l'UI).
- Rapports illustrés : cadre commun `templates/personnalite/assessment/report/` (`_cover`, `_styles`, `_warnings`,
  `pdf`), un gabarit par test (`ReportBuilder::TEMPLATES`), schémas `DiscCharts` / `ReportCharts`.
- Page « Bon usage de ce rapport » (protection juridique) et accord obligatoire avant les résultats du DISC.
- Rendu PDF de contrôle en local : scripts dans le dossier temporaire de session (`render_*.php` + `pdf2png.swift`) ;
  à recréer si besoin (amorcer le noyau en `APP_ENV=test`, rendre `report/pdf.html.twig`, convertir avec PDFKit).

## Avant le 16/11/2026

Voir `git log` : mise en ligne Hostinger, emails Brevo, audit en 6 lots, PWA, provenance, parrainage, défis,
feedback nourricier, notifications push, tableau de rétention.

## Ouvert / à faire (liste du 17/11/2026, voir aussi le « Reste à faire » des entrées récentes)

- **Prochain chantier : décisions du fondateur sur les lots 2 et 3 de `docs/A-FAIRE-coherence-des-plans.md`.**

- Carte DISC d'équipe ou de couple pour les organisations (offre Églises).
- Suivi de la fidélité de tous les tests (Admin › Fidélité des tests couvre l'IPIP) ; normes dès 200 profils.
- Relectures humaines : théologien (figures bibliques), psychologue (textes), juriste (mentions) — côté fondateur.
- Structure juridique (15 « [À COMPLÉTER] »), coordonnées de paiement, site vitrine — côté fondateur.

## 28/11/2026 — Avant l'ouverture officielle (« tout faire maintenant »)

- `app:launch:check` en production : 2 points bloquants, qui dépendent tous les deux du fondateur.
- Fait : libellés d'aide à jour dans `LaunchChecker` (Admin › Réglages › Réglages de l'application › Paiements manuels ; la liste des passages légaux ne cite plus l'hébergeur, déjà renseigné). Ancien chemin « Admin › Configuration » corrigé dans les commentaires.
- Non fait, volontairement : les 14 « [À COMPLÉTER] » (raison sociale, capital, SIREN, siège, TVA, directeur de la publication, médiateur, mentions des reçus). Ils dépendent de la structure juridique : ne pas les inventer.
- Reste au fondateur : coordonnées de paiement, structure juridique puis pages légales (Admin › Textes du site) et reçus (`templates/{abonnement,organisation}/receipt.html.twig`), quota Brevo, copie des sauvegardes hors serveur, liste des administrateurs, publication de « Sous pression », `git push`.

## 28/11/2026 — « Sous pression » : 3 illustrations de plus ; `--textes` gère les illustrations

- Générées (outil d'images connecté, offre gratuite, 3 par jour) : séance 3 « cadeaux empilés »
  (`cadeaux-empiles.jpg`), séance 4 « prière à l'aube » (`priere-aube.jpg`, rendu un peu plus détaillé que les autres),
  séance 5 « Élie sous le genêt » (`elie-genet.jpg`). **Restent 3** : séances 6 à 8 (muraille achevée, carrefour, table
  de Daniel), mêmes consignes de dessin (voir l'entrée du 27/11/2026).
- Correction : `app:academie:import --textes` laissait le chemin du fichier dans le texte (image cassée). Il enregistre
  maintenant les illustrations nouvelles, reprend celles déjà en ligne (même description, sans doublon), et écrit sans
  changer la date de modification des leçons : un deuxième passage n'est plus pris pour une retouche dans le studio.
  Test : `SousPressionCourseTest`.
- En production, après déploiement : `php bin/console app:academie:import content/academie/sous-pression.yaml --textes`
  (à lancer par le fondateur).

## 28/11/2026 — Les e-mails : couper, réécrire, régler, créer (Admin › Réglages › Les e-mails)

Demande du fondateur : « avoir le contrôle sur tous les e-mails : conditions d'envoi, texte ; créer de nouveaux,
modifier les existants ». Recommandations acceptées (« toutes les étapes ») :

1. Tableau des envois : chaque e-mail, quand il part (délais en vigueur), état, envois sur 7 et 30 jours (comptés à
   partir de la mise en ligne). Interrupteur, sauf pour les e-mails indispensables (codes, mot de passe, paiements,
   e-mails demandés par le membre, annonces).
2. Objet et texte réécrits dans l'éditeur sans symboles, avec champs ({prénom}, {lien}, {code}…), champs indispensables
   vérifiés, brouillon, essai, publication, retour au texte d'origine. Texte d'origine proposé automatiquement (gabarit
   traduit en texte simple).
3. Délais réglables (accueil J1/J3/J7/J9, rituels, échéances, proche inactif, fin d'essai et d'abonnement, intervalle des
   « Saviez-vous que… ») et limite d'e-mails automatiques par jour et par membre. L'heure d'envoi n'est pas réglable ici :
   c'est la tâche planifiée de hPanel (7 h UTC).
4. E-mails automatiques créés par l'administrateur : déclencheur dans une liste fermée, public, texte, aperçu du nombre
   de personnes concernées, essai, activation. Jamais rétroactif, une fois par personne.

Ajouts au catalogue (ils partaient sans figurer dans l'aperçu) : revue du mois, proche à encourager, suivi d'une action
de test, paiement à vérifier (administrateurs), parrainage, demandes entre membres, nouvelles du Partenaire de
Redevabilité, Sanctuaire du Couple, retours des proches, plan envoyé par e-mail. Menu : « Aperçu des e-mails » devient
« Les e-mails ». Détails techniques : `docs/modules/notification.md`. Migration `Version20261128093227` (tables
`email_setting`, `email_send`, `email_automation`). Tests : `EmailControlTest`, `EmailPreviewTest`.

Pièges : un nouvel e-mail doit être ajouté à `EmailCatalog` **et** `EmailRules` ; l'éditeur échappe les accolades
(`\{prénom\}`), compris à l'envoi ; un e-mail rejeté garde sa notification dans l'application (et sa clé anti-doublon).
Reste : la revue de couple utilise le type « revue du mois » (la couper coupe aussi ce message, déjà noté).
