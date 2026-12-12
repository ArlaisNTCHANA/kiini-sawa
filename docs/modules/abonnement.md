# Module Abonnement

**Interface utilisateur** : Oui (`/abonnement`, administration `/admin/paiements` et `/admin/utilisateurs`)

## Rôle

Offres Gratuit / PRO, essai, paiements manuels (virement, Mobile Money, espèces) validés par l'administration, reçus, revenus.

## Offres (réglables dans Administration › Configuration)

| | Gratuit | PRO |
|---|---|---|
| Plan de Vie complet et analyse de cohérence, journal, planner, revue de la semaine, méthode | ✓ | ✓ |
| Rituels / partenaires | 3 / 1 (réglable) | Illimités |
| Tests de personnalité | **2 tests complets** : DISC et Dons spirituels (réglable : `AppConfig::freeTests`, Admin › Configuration) | Les 6 tests |
| Rapports PDF des tests, lectures croisées, « Mon profil KIINI SAWA » | — | ✓ |
| Plans de Croissance, Développement, Transmission, Hygiène ; carte ; PDF ; revue du mois ; historique | — (chaque fonction peut être rendue gratuite) | ✓ |

Prix (depuis le 10/12/2026) : un seul prix saisi dans Admin › Réglages, le mensuel PRO en FCFA (6 500 FCFA par défaut).
L'annuel, le Duo, la place d'organisation et les packs de places se calculent avec des remises en pour cent réglées au
même endroit ; l'euro se déduit de la parité fixe 1 € = 655,957 FCFA (`AppConfig::XAF_PER_EUR`). FCFA arrondis à la
centaine, euros au centime. Par défaut : 6 500 FCFA (9,91 €) par mois, 52 500 FCFA (80,04 €) par an. Essai PRO de
14 jours à l'inscription.

## Dans le code

- `Entitlements` : `isPro()`, `can($user, 'map')`, `require()` (redirige vers `/abonnement?fonction=…`), `requireBelowLimit()`, `startTrial()`.
- Tests : `canTakeTest($user, $slug)`, `requireTest()`, `freeTests()`, `firstFreeTest()` ; gabarits `can_take_test('disc')`, `free_tests()`. **Les résultats déjà obtenus restent consultables** (seul le passage ou le repassage d'un test PRO est bloqué), conformément à la promesse « vos données sont conservées ». Les auto-évaluations (Équilibre de Vie, Hygiène de Vie) restent gratuites.
- Gabarits : `is_pro()`, `can('map')`, `is_trialing()`, `pro_until()`, filtre `|money('XAF')`.
- `SubscriptionManager` : `declare()`, `validate()`, `reject()`, `gift()`. La validation attribue un numéro de reçu `KS-AAAA-00001` et prolonge PRO à partir de la fin actuelle (essai compris : aucun jour perdu).
- Rappels : fin d'essai à J-3 et fin d'abonnement à J-7 (`app:reminders:send`), car les paiements manuels ne se renouvellent pas.

## Parcours d'un paiement manuel

1. Le client choisit sa formule et sa devise dans `/abonnement`, paie selon les consignes (configurées par l'administrateur) puis déclare sa référence.
2. Les administrateurs reçoivent une notification (et un email à l'adresse d'alerte si elle est renseignée).
3. Dans `/admin/paiements`, l'administrateur vérifie son compte et valide (ou refuse avec un motif).
4. Le client est prévenu, PRO est actif, le reçu PDF est téléchargeable.

## Paiement en ligne par Mobile Money : SasPay (10/12/2026)

Construit ; **s'ouvre dès que la clé d'API et le secret de signature sont posés sur le serveur** (`SasPayClient::isConfigured()`).
Francs CFA seulement (SasPay ne fait pas l'euro). **État constaté (audit du 11/12/2026)** : d'après `docs/SUIVI-IA.md`
(deploy60), une clé réelle est posée depuis le 10/12/2026, donc le paiement est ouvert à tous ; le secret de signature
saisi n'a pas été validé par un avis réel, et aucun paiement de bout en bout n'est consigné. Le serveur n'a pas pu être
consulté depuis l'audit : vérifier avec `bash bin/ops/configurer-saspay.sh` (réponses vides = garder les valeurs).
**Vérifié sur le serveur le 11/12/2026** (`app:saspay:verifier --connexion`) : « SasPay (mode réel) : la clé est acceptée.
Paiement en ligne ouvert à tous. » Le secret de signature reste à confirmer par un premier paiement réel.
Documentation de SasPay : https://docs.saspay.me (lue le 10/12/2026).

Parcours :
1. `/abonnement` montre « Payer en ligne » (action principale) ; le paiement déclaré à la main passe dans un volet
   « Payer autrement ». `POST /abonnement/payer-en-ligne` enregistre une transaction `SASPAY` au statut **`ONLINE`**
   (invisible du client et de l'administrateur), ouvre une session de paiement SasPay (`POST /checkout-sessions/`,
   frais retenus sur la somme reçue : `fee_charge_mode = DEDUCTED`, le client paie le prix affiché) et y envoie le client.
2. SasPay renvoie le client sur `/abonnement/retour/{id}` ; SasPay envoie aussi un avis signé à
   **`POST /paiement/saspay/avis`** (page publique). Dans les deux cas on **demande à SasPay** l'état de la session
   (`GET /checkout-sessions/{id}/`) : rien n'est cru sur parole.
3. Session payée (montant et devise vérifiés) -> `SubscriptionManager::confirmOnline()` : même suite qu'une validation à
   la main (reçu, PRO, Duo, notification), sous verrou de ligne pour ne prolonger PRO qu'une fois ; les administrateurs
   reçoivent « Paiement en ligne reçu ». Session expirée ou annulée, ou ouverte depuis plus de 7 jours -> **`ABANDONED`**.
4. `app:saspay:verifier` (dans `bin/ops/cron-rappels.sh`) revérifie chaque jour les sessions restées ouvertes.

Code : `Service/SasPay/SasPayClient` (appels, signature des avis : HMAC-SHA256 de « horodatage.corps brut », en-têtes
`X-Webhook-Signature` et `X-Webhook-Timestamp`, 5 minutes de tolérance), `Service/SasPay/SasPayPayments`,
`Controller/SasPayController`. Tests : `tests/Abonnement/SasPayPaymentTest.php` contre un faux SasPay
(`tests/Support/SasPayApiMock.php`). La politique de sécurité autorise `form-action https://*.saspay.me`.

Mise en route (le fondateur, sur le serveur) :
1. Créer le compte marchand SasPay (vérification d'identité de SasPay pour le mode réel ; le mode essai n'en demande pas).
2. Dans le tableau de bord SasPay, créer une clé d'API et un webhook vers `https://kiinisawa.com/paiement/saspay/avis`
   (événements `transaction.success`, `transaction.failed`, `transaction.cancelled`) ; noter son secret de signature.
3. `bash bin/ops/configurer-saspay.sh` : saisie masquée des deux secrets (`SASPAY_SECRET_KEY`,
   `SASPAY_WEBHOOK_SECRET` dans `.env.prod.local`), puis test de la clé. `--retirer` referme le paiement en ligne.
4. Le mode se lit sur la clé : `sk_test_…` = bac à sable (en production, **seuls les administrateurs** voient alors le
   bouton : un membre ne peut pas obtenir PRO avec un faux paiement) ; `sk_live_…` = réel, ouvert à tous.

Admin › Paiements affiche l'état de SasPay (`#saspay-etat`). Les statuts `ONLINE` et `ABANDONED` sont exclus de
l'historique du client, de la liste des paiements traités et des exports comptables.

Fait le 10/12/2026 : mention de SasPay dans les CGV v3 et la confidentialité v9 (deploy61).
Reste à faire : premier paiement réel de bout en bout et contrôle du webhook (signature) ; paiement en ligne dans
l'application mobile ; places d'organisation en ligne ; raison sociale et pays de SasPay dans la confidentialité (non trouvés).

**Audit du 11/12/2026 (code relu, rien modifié)** : rien de bloquant trouvé. Points vérifiés : signature HMAC avec
tolérance de 5 minutes et `hash_equals` ; l'avis ne valide rien, seule la réponse de SasPay compte ; montant et devise
contrôlés ; verrou de ligne contre la double prolongation ; adresse de paiement limitée à `https://*.saspay.me` ;
retour client réservé au propriétaire du paiement ; clé d'essai réservée aux administrateurs en production ; secrets
absents du dépôt. Points d'attention : l'avis répond « ok » même s'il est mal signé (choix voulu, noté dans les journaux
au niveau `notice`) ; tant que le secret de signature n'est pas confirmé, seuls le retour du client et la tâche
quotidienne `app:saspay:verifier` activent PRO (un client dont le retour échoue peut attendre jusqu'à un jour).

## Autres fournisseurs possibles

| Besoin | Fournisseur possible | Condition |
|---|---|---|
| Carte bancaire en euros | Stripe Checkout | Société immatriculée dans un pays couvert (France / UE…) |
| Mobile Money et carte en FCFA | CinetPay, Flutterwave, PayDunya, Notch Pay… | Compte marchand, souvent société locale |

À prévoir alors : enregistrement du paiement en `PENDING` avec l'identifiant du fournisseur, webhook signé qui valide, page de retour, et, pour Stripe, renouvellement automatique (`cancelAtPeriodEnd = false`).

## Avant la mise en ligne

- Renseigner les coordonnées de virement et/ou de Mobile Money dans la configuration (sinon le paiement est masqué).
- Compléter l'en-tête et la mention de TVA du reçu (`templates/abonnement/receipt.html.twig`).
