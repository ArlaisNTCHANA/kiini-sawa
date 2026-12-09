# Module Compte

**Interface utilisateur** : Complète (inscription, vérification de l'email, connexion, mot de passe oublié, profil, RGPD, onboarding, pages légales)

## Rôle

Identité et accès : création de compte, vérification de l'email, connexion, récupération du compte,
profil, droits RGPD (export, suppression), consentement, onboarding court et pages légales.

## Emplacements

| Élément | Chemin |
|---|---|
| Code | `src/Compte/` |
| Templates | `templates/compte/` (emails dans `templates/compte/email/`), `templates/legal/` |
| Tests | `tests/Compte/` |

## Parcours

1. **Inscription** (`/inscription`) : prénom, email, mot de passe (10 caractères min.), **date de naissance** (un seul champ, aide « Pour vérifier l'âge requis. », voir ci-dessous), acceptation des CGU et de la politique de confidentialité (horodatée dans `User.termsAcceptedAt`). Champ piège anti-robots et limite de 5 inscriptions par heure et par IP. Si l'adresse a déjà un compte, rien n'est révélé : son propriétaire reçoit un email.
2. **Vérification de l'email** (`/verification-email`) : code à 6 chiffres, valable 15 minutes, 5 essais, renvoi au plus une fois par minute. Tant que `User.isVerified` est faux, `VerifiedUserSubscriber` bloque tout le reste de l'application (redirection, ou 403 JSON pour l'API).
3. **Onboarding** (`/onboarding`) : prénom, raison d'être, 3 valeurs, un premier objectif. Crée un Plan de Vie minimal puis ouvre l'analyse de cohérence (`/life-plan?onglet=analysis`). « Plus tard » est possible.
4. **Mot de passe oublié** (`/mot-de-passe/oublie`) : même réponse que l'adresse existe ou non ; lien valable 1 heure, à usage unique, retiré de l'URL dès la première visite. Limite de 5 demandes par heure et par IP.
5. **Profil** (`/profil`) : informations, changement de mot de passe (mot de passe actuel exigé), changement d'email (code envoyé à la nouvelle adresse), export JSON de toutes les données, suppression définitive du compte (taper SUPPRIMER + mot de passe).

## Date de naissance (24/11/2026)

- **Pourquoi** : âge minimum des CGU (majeur, ou 15 ans et plus avec l'accord des parents) et message d'anniversaire.
  Décision du fondateur : **pas de question sur le sexe** ; l'aide affichée dit seulement « Pour vérifier l'âge requis. »
  (le fondateur trouvait qu'écrire « reste privée » inquiétait : le détail est dans la politique de confidentialité).
- **Règles** (`Compte/Service/BirthDate`) : moins de 15 ans → inscription refusée avec un message doux, aucun compte créé ;
  15-17 ans → une case « mes parents sont d'accord » apparaît après le premier envoi (non conservée en base) ; date
  future ou plus de 120 ans refusée. Mêmes règles dans le profil et dans `PATCH /api/mobile/v1/moi` (pas de blocage
  des comptes existants : une date de moins de 15 ans est seulement refusée à l'enregistrement).
- **Comptes existants** : encadré sur l'accueil (`data-birth-date-prompt`) tant que la date est vide et que la personne
  n'a pas cliqué « Plus tard » (`UserProfile.birthDatePromptDismissedAt`). Modifiable ou effaçable dans « Mon profil »
  (`/profil/date-de-naissance`) et sur mobile.
- **Textes** : `BirthdayTexts` (messages d'erreur, message d'anniversaire), modifiables dans Admin › Textes du site.
- **Confidentialité** : la date n'est lue que par le profil, l'inscription, l'API mobile « moi » et `BirthdayGreeter`.
  `BirthDateTest::testTheDateIsReadOnlyWhereItBelongs` échoue si un autre fichier y touche (couple, organisation,
  partenaires…) : ne l'élargir qu'avec une bonne raison.
- **Anniversaire** : voir `docs/modules/notification.md`.

## Femme ou homme (09/12/2026)

Demande du fondateur (revient sur « pas de question sur le sexe » du 24/11/2026) : « Vous êtes : une femme / un homme ».
- `UserProfile.gender` (`FEMME`, `HOMME`, sinon null ; `UserProfile::GENDERS`, `isWoman()`), choix commun
  `templates/compte/_gender_choice.html.twig`.
- Inscription : obligatoire. Profil (`#vous-etes`, route `app_profile_gender`) : modifiable.
- Comptes existants : encadré de l'accueil `[data-gender-prompt]`, une seule fois (« Plus tard » →
  `genderPromptDismissedAt`), jamais en même temps que celui de la date de naissance.
- Application mobile : `profile.gender` et `profile.askGender` dans `/moi` ; PATCH `gender` et `genderPromptDismissed`.
- Usage : prénom de la femme en premier dans l'espace couple (`Couple::shownInOrder()`). Jamais montré à quelqu'un
  d'autre. Politique de confidentialité v7.

## Pays de résidence (09/12/2026)

Demande du fondateur : liste de pays à l'inscription (obligatoire) et dans le profil (facultatif). La nationalité n'est
pas demandée (jugée inutile).
- `App\Compte\Service\CountryList` (Symfony Intl, en français) : pays fréquents en tête (`FREQUENT`), noms plus
  parlants pour la RDC, le Congo (Brazzaville) et la Côte d'Ivoire ; `codeOf()` reconnaît aussi les anciens textes libres.
- On enregistre le **nom** du pays dans `UserProfile.country` (comme avant) : `CurrencyResolver` en déduit la monnaie
  (francs CFA ou euros). Un ancien texte libre hors liste reste affiché et gardé dans le profil.
- Choix commun : `templates/compte/_country_select.html.twig` (fonction Twig `country_choices`).
- Mobile : PATCH `country` reste du texte, ramené au nom de la liste quand il est reconnu.
- Comptes existants : pas d'encadré sur l'accueil (choix : pas un troisième encadré) ; le pays se règle dans le profil.

## Règles à respecter

- **Suppression** : `AccountDeleter` supprime la ligne `user` et s'appuie sur les clés étrangères `ON DELETE CASCADE`. Toute nouvelle relation vers `User`, ou vers une entité qui appartient à un utilisateur, doit déclarer `onDelete: 'CASCADE'` sur sa `JoinColumn`. Le test `ProfileTest::testDeleteRemovesEveryTraceOfTheUser` échoue sinon.
- **Export** : `UserDataExporter` parcourt automatiquement les relations Doctrine depuis l'utilisateur : un nouveau module est inclus sans rien modifier. Les champs secrets (`password`, `secretHash`) sont exclus.
- **Jetons** (`AccountToken`) : seule l'empreinte HMAC du code ou du lien est stockée.
- **Emails** : partent via Messenger. En local, ils sont envoyés immédiatement (visibles dans le profiler) et le code s'affiche dans un message `[dev]`. Expéditeur : variable `MAILER_FROM`.
- **Pages publiques** : à déclarer dans `access_control` (`config/packages/security.yaml`) et dans `SecurityGuardsTest::PUBLIC_ROUTES`.

## Command

`CreateUserCommand` (`app:create-user email motdepasse [--admin]`, compte vérifié d'office)

## Controller

`RegistrationController`, `PasswordResetController`, `ProfileController`, `OnboardingController`, `SecurityController`, `LegalController`

## Entity

`User`, `UserProfile`, `UserSession`, `AccountToken`

## Repository

`UserProfileRepository`, `UserRepository`, `UserSessionRepository`, `AccountTokenRepository`

## Security

`LoginAuthenticator`, `VerifiedUserSubscriber`

## Service

`AccountTokenService`, `AccountMailer`, `PasswordPolicy`, `UserDataExporter`, `AccountDeleter`

## Routes

| Nom | Méthode | URL |
|---|---|---|
| `app_login` | ANY | `/login` |
| `app_logout` | ANY | `/logout` |
| `app_register` | GET, POST | `/inscription` |
| `app_verify_email` | GET, POST | `/verification-email` |
| `app_verify_email_resend` | POST | `/verification-email/renvoyer` |
| `app_forgot_password` | GET, POST | `/mot-de-passe/oublie` |
| `app_reset_password` | GET, POST | `/mot-de-passe/reinitialiser/{selector}/{secret}` |
| `app_reset_password_form` | GET, POST | `/mot-de-passe/reinitialiser` |
| `app_onboarding` | GET, POST | `/onboarding` |
| `app_profile` | GET | `/profil` |
| `app_profile_info` | POST | `/profil/informations` |
| `app_profile_password` | POST | `/profil/mot-de-passe` |
| `app_profile_email` | POST | `/profil/email` |
| `app_profile_email_confirm` | POST | `/profil/email/confirmer` |
| `app_profile_email_cancel` | POST | `/profil/email/annuler` |
| `app_profile_export` | GET | `/profil/export` |
| `app_profile_delete` | POST | `/profil/supprimer` |
| `app_legal` | GET | `/mentions-legales`, `/confidentialite`, `/cgu`, `/cgv` |

## Templates

`compte/_auth_layout.html.twig` (gabarit commun des pages hors connexion), `login`, `register`, `verify_email`, `forgot_password`, `reset_password`, `onboarding`, `profile` ; `legal/*.html.twig` (versions de travail, passages `[À COMPLÉTER]`).
