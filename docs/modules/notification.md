# Module Notification

**Interface utilisateur** : Oui (cloche dans la barre du haut, page `/notifications`, préférences dans `/profil#notifications`)

## Rôle

Prévenir l'utilisateur au bon moment, dans l'application et par email, sans le harceler.

## Utilisation dans le code

```php
$notifier->notify($user, NotificationType::CONNECTION_ACCEPTED, 'Titre', 'Message', '/social', 'clé-anti-doublon');
```

`Notifier` applique les préférences de l'utilisateur (type activé, notifications dans l'application,
emails de rappel, emails immédiats) et n'envoie jamais deux fois un rappel portant la même clé.
Chaque email contient un lien signé de désabonnement en un clic (sans connexion) et l'en-tête `List-Unsubscribe`.

## Rappels (`app:reminders:send`)

| Rappel | Quand | Désactivable |
|---|---|---|
| Revue hebdomadaire | Le jour choisi (dimanche par défaut), si la revue de la semaine n'est pas faite | Oui |
| Revue mensuelle | Du 1er au 3 du mois, si la revue du mois précédent n'est pas faite | Oui |
| Rituels oubliés | Aucun rituel quotidien coché depuis 3 jours (au plus une fois par semaine) | Oui |
| Essai terminé (`trialEnded`, 08/12/2026) | Le lendemain de la fin de l'essai PRO (réglable), si pas d'abonnement ; e-mail `trial_ended` (type `TRIAL_ENDING`, clé « essai-termine AAAA-MM-JJ ») | Oui (Admin › Les e-mails) |
| Échéances | 7 jours avant l'échéance d'un objectif, axe ou projet | Oui |
| Partenaire inactif | Partenaire sans activité depuis 7 jours (une fois par semaine et par partenaire) | Oui |
| Anniversaire (`BIRTHDAY`, `BirthdayGreeter`) | Le jour de l'anniversaire (29 février fêté le 28 les années non bissextiles) : e-mail + notification + téléphone « Une nouvelle année de vie commence… », lien vers le Plan de Vie ; clé `anniversaire AAAA` | Oui (`notifyBirthday`, lien de désabonnement) |

## Mise en production

```
# crontab : rappels chaque jour à 8 h
0 8 * * * cd /chemin/vers/web && php bin/console app:reminders:send
# worker d'envoi des emails (Messenger, transport async)
php bin/console messenger:consume async --time-limit=3600
```

`--date=AAAA-MM-JJ` simule une date (tests). Relancer la commande le même jour n'envoie rien de plus.

## Emplacements

| Élément | Chemin |
|---|---|
| Code | `src/Notification/` (`Service/Notifier`, `Service/ReminderService`, `Service/NotificationMailer`) |
| Templates | `templates/notification/` |
| Tests | `tests/Notification/` |

## Emails d'accueil (16/11/2026)

`Service/OnboardingSequence` : une étape par jour clé après l'inscription, adaptée à ce que l'utilisateur a déjà fait.

| Jour | Email | Envoyé si |
|---|---|---|
| J0 | Bienvenue (fondations, méthode, essai PRO) | dès la vérification de l'email (rattrapage à J1) |
| J1 | Écrire sa vision | la vision est vide |
| J3 | Premier rituel, ou profil complet si un rituel existe | ni rituel, ou pas encore de test |
| J7 | Première revue de la semaine (+ conseil partenaire) | toujours |
| J9 | Les 4 plans stratégiques | essai PRO en cours (le rappel de fin d'essai part à J11) |

Type `NotificationType::ONBOARDING` : email seulement (pas dans le centre de notifications), préférence
« conseils de démarrage » (`notify_onboarding`), lien de désabonnement en un clic. Clé anti-doublon « accueil J<n> ».
Gabarits : `templates/notification/email/onboarding/`. Envoi quotidien via `app:reminders:send` (tâche planifiée).


## Messages « Saviez-vous que… » (24/11/2026)

`Service/TipSender` (envoi) et `Service/TipCatalog` (liste, textes modifiables dans Admin › Textes du site, codes
`astuce.*`). Une fonction que le membre **n'a jamais utilisée**, dans un e-mail court avec un seul bouton. Ordre :
revue de la semaine, tests, Boussole 360, la Bible (plans de lecture), feedback nourricier, Partenaire de Redevabilité,
journal, Académie (s'il y a un parcours publié), défis (s'il y a un défi publié et pas terminé), puis (ajoutés le
08/12/2026) Plan d'Intendance, Agenda, Mes livres, espace couple, installer l'application. « Déjà utilisé » se lit dans
les données : surlignage ou plan de lecture, élément d'intendance, tâche d'agenda, livre, espace couple, téléphone
autorisé ou appli mobile connectée. Un nouveau message est actif par défaut (la configuration garde les codes décochés).

- À partir du 15e jour après l'inscription (après les e-mails d'accueil), puis au plus un message tous les 14 jours ;
  jamais deux fois le même (clé « astuce <code> »).
- Jamais du 1er au 3 du mois, ni dans les 7 jours d'un anniversaire ou d'un rappel de revue mensuelle, ni dans les
  2 jours d'un e-mail d'accueil, d'un rappel de revue de la semaine ou d'une fin d'essai ou d'abonnement. Envoyé en
  dernier par `app:reminders:send` pour voir les e-mails du jour.
- Plus rien après 60 jours sans connexion (`lastActiveAt`, sinon date d'inscription). Pas pour les administrateurs.
- Membre gratuit : au plus un message sur trois pour une fonction PRO, qui le dit (« Cette fonction fait partie de la
  formule PRO. ») ; s'il ne reste rien de gratuit à présenter, un message PRO reste possible, jamais deux de suite.
- Type `NotificationType::TIP` : e-mail seulement ; préférence « Saviez-vous que… » (`notify_tips`, profil et API
  mobile `notifyTips`) ; lien de désabonnement en un clic.
- Admin › Configuration : une case par message (`app_config.disabled_tips`, codes décochés séparés par des virgules).
- Gabarit : `templates/notification/email/tip.html.twig`. Tests : `tests/Notification/TipSenderTest.php`.

## Notifications sur le téléphone (17/11/2026)

Web Push (`minishlink/web-push`), clés VAPID dans `.env.prod.local` (`VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT`).
Sans clés, rien n'est envoyé et le bouton n'apparaît pas.

- Activation par appareil : profil › Notifications (« Activer sur ce téléphone ») et bannière sur l'accueil dans l'application
  installée. Une notification de test part à l'activation. Sur iPhone : seulement dans l'application installée (iOS 16.4+).
- `PushSubscription` (un enregistrement par appareil), `PushSender` (envoi, suppression des abonnements expirés).
- `Notifier` envoie aussi sur le téléphone les types `isPushable()` : revues, rituels, échéances, défis, partenaires,
  parrainage, feedback, fin d'essai et d'abonnement, paiement validé.
- `DAILY_RITUALS` : rappel du matin « Vos rituels du jour » (tâche planifiée), téléphone uniquement, préférence « rituels ».
- Service worker : événements `push` et `notificationclick` (`public/sw.js`).

## Les e-mails : réglages de l'administrateur (28/11/2026)

Admin › Réglages › Les e-mails (`/admin/emails`, `EmailPreviewAdminController`) : tous les e-mails, quand ils partent,
combien sont partis (7 et 30 jours), et pour chacun :

- **le couper** (`EmailSetting::enabled`), sauf les e-mails « toujours envoyés » (`EmailRules` : `locked`) : codes,
  mot de passe, paiements, e-mails demandés par le membre, annonces ;
- **réécrire l'objet et le texte** (`editable`), dans l'éditeur « comme dans Word » (`ks-rich-text.js`, Markdown simple)
  avec des champs `{prénom}`, `{lien}`, `{code}`… (`EmailRules` : `fields`, `required`). Brouillon, essai, publication,
  retour au texte d'origine. Le texte réécrit passe dans `notification/email/custom.html.twig` (même en-tête, bouton,
  lien de désabonnement). Pas pour les e-mails construits à la volée (séance, défi, demande d'un proche…) ;
- **régler ses délais** (`params`) : jours de l'accueil (J1, J3, J7, J9), rituels oubliés, échéances, proche inactif,
  fin d'essai et d'abonnement, intervalle des « Saviez-vous que… ». Lus par `EmailSettings::param()` dans
  `OnboardingSequence`, `ReminderService`, `TipSender`.

Réglage commun : au plus N e-mails automatiques par jour et par membre (`EmailSetting` `_reglages`, `automatic` dans
`EmailRules`). L'heure d'envoi reste celle de la tâche planifiée (hPanel).

**Comment c'est branché** : `EmailControlSubscriber` (évènement `MessageEvent` du mailer, avant la mise en page) reconnaît
l'e-mail par l'en-tête `X-KS-Email` (posé par `NotificationMailer` via `EmailRules::keyForNotification`, et par
`PlanMailer`) ou par son gabarit (`EmailRules::keyForTemplate`), puis : coupé → rejeté ; limite atteinte → rejeté ;
texte réécrit → appliqué ; trace dans `email_send` (gardée 90 jours). Les essais de l'administration portent `X-KS-Essai`
et passent sans contrôle. **Un nouvel e-mail** : l'ajouter à `EmailCatalog` *et* à `EmailRules` (le test
`EmailControlTest` vérifie que les deux listes sont identiques).

**E-mails automatiques** (`EmailAutomation`, `AutomationSender`, lancé par `app:reminders:send`) : un déclencheur
(inscription, jours sans visite, passage en PRO, fin d'essai sans abonnement, parcours terminé) + N jours, un public
(tous, gratuit, essai, PRO), un texte. Jamais rétroactif (seulement les déclencheurs survenus depuis l'activation), une
fois par personne (clé `auto-<id>-…`), 300 au plus par tournée, jamais aux administrateurs ni à qui a coupé « Les
annonces de l'équipe » (type `AUTOMATED`, même préférence et même lien de désabonnement que les annonces).

## Lettres du fondateur (02/12/2026)

E-mails automatiques (Admin › Réglages › Les e-mails › e-mails automatiques) avec **« Qui signe : Lettre d'Arlais
NTCHANA »** (`EmailAutomation::sender = 'fondateur'`) : expéditeur « Arlais NTCHANA <contact@kiinisawa.com> »
(paramètre `app.founder_from`, variable `FOUNDER_FROM`), signature en bas (textes `email.signature_fondateur_nom` et
`email.signature_fondateur_titre`, Admin › Textes du site), pied de page « Vous pouvez y répondre directement ». Les
réponses vont à contact@ comme pour tous les e-mails (`mailer.yaml`, en-tête Reply-To). Les autres e-mails restent en
noreply@ « L'équipe KIINI SAWA ».

- **Au plus une lettre par semaine** à une même personne (`AutomationSender::FOUNDER_GAP_DAYS`, clé « lettre-<id>-… ») :
  une lettre due attend les jours suivants.
- **Nouveaux moments** (`EmailAutomation::TRIGGERS`) : fondations posées (`user.foundations_at`, rempli par l'accueil,
  pas par « plus tard »), 30e jour de rituels cochés, parcours de 90 jours terminé (`journey_progress.finished_at`),
  3e réponse au feedback nourricier, plan de lecture terminé, anniversaire (chaque année, clé avec l'année). Existants
  aussi utilisés : X jours après l'inscription (bienvenue J+1, un an J+365), X jours sans visite (14 et 45).
- **Dix brouillons en pause** (migration `Version20261202170000`) à relire, réécrire avec la voix du fondateur
  (passages « [À ÉCRIRE PAR ARLAIS : …] »), essayer puis activer un par un. Tournures neutres.
- La date de naissance est lue par `AutomationSender` (lettre d'anniversaire) : ajouté à la liste de
  `BirthDateTest::testTheDateIsReadOnlyWhereItBelongs`.
- Tests : `tests/Notification/FounderLettersTest.php`.

### Lettres d'Arlais : garde-fous (02/12/2026)

- Une lettre par semaine au plus (`FOUNDER_GAP_DAYS`).
- Plus aucune après 45 jours sans visite, sauf les lettres d'absence (`FOUNDER_SILENCE_DAYS`) ; elles reprennent au retour.
- « Parcours terminé » pas avant 90 jours réels depuis le début (`JOURNEY_DAYS`).

