# Guide pour les IA (et les développeurs) — KIINI SAWA web

À lire en entier avant toute modification. Le produit est en production : **https://kiinisawa.com**.

## 1. Le produit en bref

KIINI SAWA est une application de planification de vie **chrétienne assumée**, en français, pour l'Europe et l'Afrique
francophone. La méthode vient d'un livre (`docs/livre/`) : on part de l'Être (raison d'être, valeurs, dons) pour aller
vers le Faire (6 plans, rituels, revues).

- **6 plans** (ordre du livre) : Plan de Vie, Plan de Croissance, Plan de Développement personnel, Plan d'Hygiène de vie,
  Plan d'Intendance (ajouté le 17/11/2026), Plan de Transmission. Référence : `docs/lexique.md`.
- **Autour** : rituels, journal, agenda, bilan (revues de la semaine et du mois), partenaires de redevabilité, tests
  de personnalité, espace couple, organisations (églises, associations), la méthode (chapitres du livre).
- **Monétisation** : offre gratuite + PRO (mensuel, annuel, Duo couple, places d'organisation), en **EUR et FCFA**.
  Paiements **manuels** (virement, Mobile Money) validés par l'administrateur ; paiement **en ligne par Mobile Money
  avec SasPay** (FCFA) construit le 10/12/2026 ; il s'ouvre dès que les deux secrets sont posés sur le serveur. Selon le
  journal, une clé **réelle** y est posée depuis le 10/12/2026, et le serveur l'a confirmé le 11/12/2026
  (`app:saspay:verifier --connexion` : mode réel, ouvert à tous ; `docs/modules/abonnement.md`).

## 2. Règles à respecter absolument

1. **Charte** : `docs/charte-projet.md` (termes intouchables, non-régression fonctionnelle, fidélité au texte de
   l'utilisateur). Ne jamais supprimer une fonctionnalité ni reformuler un texte de l'utilisateur sans accord.
2. **Lexique** : `docs/lexique.md`. Un seul mot par chose (Rituels, Agenda, Partenaires, Mes tests, Mes stratégies,
   score de cohérence, Être/Faire/Avoir/Donner…). `tests/Shared/LexiconTest.php` refuse les termes abandonnés.
3. **Système visuel** : `docs/design.md`. Palette en variables CSS (`templates/base.html.twig`), composants `ks-…`
   (`assets/styles/app.css`), en-tête de page `templates/shared/_page_header.html.twig`. Pas de couleur en dur dans
   une page de l'application ; une seule action principale par écran.
4. **Interface 100 % en français**, ton chaleureux, sans jargon ni anglais. Les codes techniques (BE, DO, enums…)
   ne s'affichent jamais bruts (filtre Twig `categorie_objectif` pour les objectifs).
5. **Tests** : tout changement passe `php bin/phpunit` (≈ 180 tests). Ajouter un test pour chaque correction.
   Puis **compléter `docs/SUIVI-IA.md`** (ce qui a été fait, où, pièges, reste à faire).
6. **Secrets** : jamais dans le dépôt. Ils vivent sur le serveur dans `.env.prod.local` (voir §6).
8. **Textes modifiables** : tout texte visible (vitrine, pages légales, et progressivement le reste) passe par `t('code', 'texte d'origine')` ou
   `doc('code')` pour que le fondateur puisse le modifier dans Admin › Textes du site (brouillon puis publication). Voir `docs/modules/contenu.md`.
7. **Marques** : les tests s'inspirent du Big Five, de Jung, de DISC, de l'ennéagramme, mais n'emploient pas les
   marques déposées (MBTI®…) autrement qu'en référence nominative. Noms de types propres à KIINI SAWA.

## 3. Stack

Symfony 8.1, PHP 8.4+ (8.5 en local et en production), Doctrine ORM 3, MySQL en local / **MariaDB 11.8 en production**,
AssetMapper + importmap (pas de Node), Tailwind (symfonycasts/tailwind-bundle), Stimulus, Turbo, Alpine.js, Lucide,
Mermaid, Chart.js, Dompdf (PDF), Parsedown (livre). Polices et bibliothèques auto-hébergées (CSP sans hôte externe).

## 4. Organisation du code

Un **module par dossier** : `src/<Module>/{Controller,Entity,Repository,Service,Command,Twig,...}`, gabarits dans
`templates/<module>/`, tests dans `tests/<Module>/`, documentation dans `docs/modules/<module>.md`.

- Créer un module : `php bin/console app:module:create NomDuModule` ; une entité : `app:module:entity`.
- Modules principaux : `Compte`, `Dashboard`, `PlanDeVie` (+ `PlanDeCroissance`, `PlanDeDeveloppement`,
  `PlanDeTransmission`, `PlanDHygiene`, `PlanDIntendance`), `Rituels`, `Journal`, `Planner` (agenda), `Bilan`, `Social` (partenaires),
  `Personnalite` (tests, dont `Psychometrie/` : banque IPIP-NEO, scores, normes), `Couple`, `Organisation`,
  `Boussole` (Boussole 360 : calcul serveur, passations enregistrées), `Abonnement`, `Notification`, `Methode` (livre), `Bible` (lecture publique, fichiers `content/bible/`), `Media` (provenance des inscrits, liens suivis), `Marketing` (Admin › Marketing : publications pour les réseaux sociaux), `Admin`, `Shared`.
- Navigation : une seule définition, `App\Shared\Twig\NavigationExtension` (6 rubriques ; voir `docs/design.md`).
- Droits PRO : `App\Abonnement\Service\Entitlements` (`can`, `require`, `requireBelowLimit`) ; une exception
  `ProRequiredException` redirige vers `/abonnement`.
- Textes des tests : toujours via `App\Personnalite\Psychometrie\Content::get()` (l'administrateur peut les modifier
  dans Admin › Textes des tests ; voir `docs/modules/personnalite.md`).
- Notifications et emails : `App\Notification\Service\Notifier` (préférences, anti-doublon, désabonnement signé).
- Sécurité : contrôle d'accès dans `config/packages/security.yaml` (liste des pages publiques), vérification de
  l'email obligatoire, **connexion en deux étapes des administrateurs** (`Compte/Security/AdminSecondFactorSubscriber`),
  protection CSRF par l'origine, en-têtes de sécurité (`Shared/EventSubscriber/SecurityHeadersSubscriber`).

Modules **dormants** (entités et tables, sans page ni route) : `Coaching` (sauf les suggestions d'objectifs, utilisées par Partenaires), `Listes`. Ne pas les exposer
sans décision du fondateur. `Defis` (défis collectifs) et `Feedback` (feedback nourricier, avis sur l'application) sont actifs : voir `docs/modules/`.
Certaines colonnes de `AppConfig` ne sont lues nulle part (limites et interrupteurs historiques) : seuls les champs du
formulaire d'administration comptent.

Documentation détaillée : `docs/index.md`, `docs/architecture.md`, `docs/database.md`, `docs/modules/*.md`.
Historique des décisions et chantiers : **`docs/SUIVI-IA.md` (journal de passation, à tenir à jour à chaque chantier)**,
`docs/plan-v1.md`, `docs/audit-2026-11-16.md`.

## 5. Travailler en local

```bash
composer install
php bin/console doctrine:migrations:migrate -n
php bin/console app:install --admin-email=vous@exemple.com   # données de départ + administrateur
php bin/console tailwind:build --watch                        # styles
php -S 127.0.0.1:8010 -t public                               # ou la configuration « web-v1 » de .claude/launch.json
```

`.env.local` (non versionné) porte `DATABASE_URL` (MySQL local). En développement les emails ne partent pas : le code
de vérification s'affiche dans un bandeau « [dev] ».

**Tests** : base dédiée (suffixe `_test`) avec un compte `admin@kiinisawa.com` dont dépendent de nombreux tests :

```bash
php bin/console doctrine:database:create --env=test
php bin/console doctrine:migrations:migrate -n --env=test
php bin/console app:create-user admin@kiinisawa.com "mot-de-passe-de-test" --admin --env=test
php bin/console app:seed-data admin@kiinisawa.com --env=test -n   # données d'exemple attendues par plusieurs tests
php bin/phpunit
```

La base de test grossit à chaque passage (comptes créés par les tests) : si la suite s'arrête par manque de mémoire,
la recréer avec les commandes ci-dessus (27/11/2026).

Migrations : une migration de départ (`Version20261116060104`) puis des migrations incrémentales. Toujours vérifier
`php bin/console doctrine:schema:validate` après une modification d'entité.

## 6. Production (Hostinger, hébergement mutualisé)

Guide complet : `docs/mise-en-ligne.md` (section 3). En résumé :

- Déployer depuis `web/` : `bin/ops/envoyer-hostinger.sh` (rsync puis `bin/ops/mise-a-jour.sh` sur le serveur :
  dépendances, assets, migrations, cache). Les accès SSH sont dans `bin/ops/hostinger.local` (non versionné) : sans
  eux, on ne peut pas déployer, c'est voulu.
- Secrets du serveur : `.env.prod.local`, écrits par `bin/ops/configurer-base.sh` et `bin/ops/configurer-emails.sh`
  (saisie masquée). Ne jamais demander ni afficher un mot de passe.
- Emails : Brevo (SMTP), envoyés immédiatement (`MESSENGER_TRANSPORT_DSN=sync://`, pas de processus permanent possible).
- Tâches planifiées (hPanel, pas de crontab en SSH) : `bin/ops/cron-rappels.sh`, `bin/ops/cron-sauvegarde.sh`.
- Journal d'erreurs : `var/log/prod-AAAA-MM-JJ.log` sur le serveur.
- Contrôle avant ouverture : `php bin/console app:launch:check`.

**Pièges connus du serveur** :
- **MariaDB** : certains mots sont réservés (`value` → table `life_value`). `tests/Shared/LaunchReadinessTest.php`
  vérifie le schéma. Tester toute requête SQL écrite à la main.
- PHP en ligne de commande vaut 8.3 par défaut : utiliser `/opt/alt/php85/usr/bin/php`.
- `proc_open`, `exec`… désactivés : les commandes d'installation tournent avec `-d disable_functions=` ; `/tmp` n'est
  pas exécutable (Tailwind utilise `TMPDIR=~/tmp`). Le site lui-même garde ces restrictions.

## 7. Le livre

Manuscrit source : **`../livre-et-ressources/sources/livre/manuscrit.md`** (hors du dépôt ; texte de l'auteur, à ne pas
réécrire sans accord ; fiche `../livre-et-ressources/CONTEXTE_POUR_IA.md`). `php bin/console app:livre:sync` le découpe
en chapitres dans `content/livre/` (versionné, c'est ce qui part en production) et retire dédicace, page auteur,
signature et marqueurs de travail (« [HISTOIRE PERSONNELLE] »…). Les 3 premiers chapitres sont publics
(`BookLibrary::PUBLIC_CHAPTERS`). `docs/livre/` est l'ancienne version (5 plans), conservée mais plus utilisée.

**Le livre, source unique (04/12/2026)** : l'application ne recopie plus les passages du livre, elle les cite.
- Dans le manuscrit, un passage cité est entouré de deux lignes invisibles `<!-- extrait: cle -->` … `<!-- /extrait -->`
  (39 aujourd'hui). `app:livre:sync` les relève dans `content/livre/extraits.json` et **s'arrête sans rien écrire** si
  un passage cité manque, est mal balisé ou si l'Équation du But perd [ACTION] / [CHANGEMENT].
- Les leçons de l'Académie le citent par une ligne seule `[[livre:cle]]` (`BookExcerpts::expand`, dans `LessonRenderer`
  et `CourseExporter`) ; les gabarits par `livre_extrait('cle')` / `livre_equation()`.
- **Toute relecture du manuscrit (humaine ou par une autre IA) doit garder ces lignes `<!-- … -->` intactes**, au même
  endroit, et garder [ACTION] / [CHANGEMENT] dans l'Équation du But. Consigne prête à donner :
  `../livre-et-ressources/CONSIGNE-RELECTURE-IA.md`.
- Phrases du livre encore recopiées (trop courtes pour être citées) : surveillées par `tests/Methode/BookFiguresTest.php`.
- Supports de formation (présentations, livrets, manuels, guides de chaque parcours) : mode opératoire dans
  `../livre-et-ressources/CONSIGNE-FORMATIONS-IA.md`.
- Le livre dit « tu », l'application « vous » : les textes de l'application réécrits au vouvoiement restent à part.

## 8. Ce qui reste ouvert

État au 11/12/2026 (audit, `docs/SUIVI-IA.md`) : tout ce qui est fait est en production (dernier déploiement noté : deploy63)
et décrit dans `docs/SUIVI-IA.md`. Suite de tests : 942 tests verts.

- **Structure juridique** : il n'y en a pas pour l'instant. Le site se présente comme « un projet indépendant, en cours
  de création » (mentions légales), sans raison sociale ni numéro inventés ; les reçus sont des « reçus de paiement »
  au nom de KIINI SAWA. Ne rien inventer. Le jour venu : mentions légales, reçus, puis paiement en ligne.
- **Paiements** : manuels. Mobile Money (Orange Money, en francs CFA, preuve obligatoire) actif ; paiement en
  euros en pause (décision du fondateur). Paiement en ligne SasPay (Mobile Money, FCFA) : construit le 10/12/2026 (deploy58 à 61,
  CGV v3 et confidentialité v9 publiées). **Ne plus le croire fermé** : le journal indique que le fondateur a posé une clé
  réelle (`sk_live_…`) avec un texte comme secret de signature, donc ouvert à tous, **sans essai de bout en bout** ni webhook
  vérifié ; la décision de le refermer le temps d'un essai (`bash bin/ops/configurer-saspay.sh --retirer`) n'est pas
  consignée. Confirmé sur le serveur le 11/12/2026 ; reste un premier paiement réel d'un montant faible.
- **Livre imprimé** : mise en page et espaces insécables, à faire.
- **Modifier le livre en ligne** : non prévu ; une option « notes de correction depuis les chapitres » a été proposée
  au fondateur, sans décision.
- **Application mobile** (`../mobile-v1`, dépôt `kiini-mobile`, API `/api/mobile/v1`) : publication sur les magasins
  d'applications à faire.
- Contrôle des pages légales en ligne : `app:launch:check` compte les « [À COMPLÉTER] » restants (les textes publiés
  sont dans la base, modifiables dans Admin › Textes du site).
