<?php

namespace App\Tests\Abonnement;

use App\Abonnement\Entity\Transaction;
use App\Abonnement\Service\Entitlements;
use App\Abonnement\Service\SubscriptionManager;
use App\Admin\Entity\AppConfig;
use App\Compte\Entity\User;
use App\Compte\Repository\UserRepository;
use App\Notification\Entity\Notification;
use App\Notification\Service\ReminderService;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Offres gratuite et PRO, essai, paiement manuel validé par l'administration, reçus, rappels.
 */
class SubscriptionTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Moyens de paiement configurés, comme le fera l'administrateur
        $config = $this->em()->getRepository(AppConfig::class)->find('default') ?? (new AppConfig());
        $config->setBankTransferInstructions("Banque Exemple\nIBAN FR76 0000 0000 0000")->setMobileMoneyInstructions('Orange Money : 600 00 00 00');
        $this->em()->persist($config);
        $this->em()->flush();
    }

    private function entitlements(): Entitlements
    {
        return static::getContainer()->get(Entitlements::class);
    }

    public function testFreeUserIsSentToUpgradePageForProFeatures(): void
    {
        $this->client->loginUser($this->createUser());

        foreach (['/plan-de-croissance' => 'croissance', '/plan-de-transmission' => 'transmission', '/plan-de-vie/pdf' => 'pdf', '/bilan/revue-mensuelle' => 'monthly_review', '/plan-de-vie/historique' => 'plan_history', '/plan-de-vie/assistant?plan=HYGIENE' => 'hygiene', '/plan-de-vie/assistant?step=9&single=1' => 'croissance'] as $url => $feature) {
            $this->client->request('GET', $url);
            $this->assertResponseRedirects('/abonnement?fonction='.$feature, null, "$url doit être réservé à PRO");
        }

        // Le cœur reste gratuit
        foreach (['/plan-de-vie', '/plan-de-vie/assistant', '/mes-plans/rituels', '/journal', '/bilan/revue-hebdomadaire', '/methode', '/mes-plans'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseIsSuccessful("$url doit rester gratuit");
        }

        $crawler = $this->client->request('GET', '/abonnement?fonction=croissance');
        $this->assertSelectorTextContains('main', '« Plan de Croissance » fait partie de KIINI SAWA PRO');
        $this->assertSelectorTextContains('main', 'FCFA');
    }

    public function testFreeLimitsOnPartners(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/social/connection/add', ['email' => $this->createUser()->getEmail()]);
        $this->assertResponseIsSuccessful();
        $this->client->jsonRequest('POST', '/api/social/connection/add', ['email' => $this->createUser()->getEmail()]);
        $this->assertResponseStatusCodeSame(402, 'Deuxième partenaire refusé en gratuit');
        $this->assertStringContainsString('/abonnement?limite=connections', $this->client->getResponse()->getContent());
    }

    public function testSignupStartsTrial(): void
    {
        $crawler = $this->client->request('GET', '/inscription');
        $email = $this->uniqueEmail('essai');
        $form = $crawler->selectButton('Créer mon compte')->form();
        $form['acceptTerms']->tick();
        $this->client->submit($form, ['firstName' => 'Ruth', 'email' => $email, 'password' => 'une phrase assez longue', 'dateOfBirth' => '1990-05-12', 'gender' => 'FEMME', 'country' => 'Cameroun']);

        $user = $this->findUser($email);
        $this->assertTrue($this->entitlements()->isTrialing($user));
        $days = $this->entitlements()->config()->getTrialDurationDays();
        $this->assertEqualsWithDelta((new \DateTime("+$days days"))->getTimestamp(), $this->entitlements()->proUntil($user)->getTimestamp(), 120);
        $this->assertTrue($this->entitlements()->can($user, 'croissance'));
    }

    private function upload(string $name, string $content): \Symfony\Component\HttpFoundation\File\UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'preuve');
        file_put_contents($path, $content);

        return new \Symfony\Component\HttpFoundation\File\UploadedFile($path, $name, null, null, true);
    }

    /** Droit à l'effacement : les preuves de paiement (fichiers) partent avec le compte. */
    public function testProofsAreDeletedWithTheAccount(): void
    {
        $user = $this->createUser();
        $proofs = static::getContainer()->get(\App\Abonnement\Service\PaymentProofs::class);
        $name = $proofs->store((int) $user->getId(), $this->upload('recu.pdf', "%PDF-1.4\n%%EOF"));
        $this->assertStringEndsWith('.pdf', $name);
        $this->assertNotNull($proofs->path((int) $user->getId(), $name));
        $this->assertNull($proofs->path((int) $user->getId(), '../../.env'), 'Nom de fichier contrôlé');

        $id = (int) $user->getId();
        static::getContainer()->get(\App\Compte\Service\AccountDeleter::class)->delete($user);
        $this->assertNull($proofs->path($id, $name));
    }

    public function testManualPaymentValidatedByAdmin(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        // 1. Le client déclare un virement annuel en FCFA
        $ref = 'MP'.uniqid();
        $crawler = $this->client->request('GET', '/abonnement?devise=XAF');
        $this->assertSelectorTextContains('#payer', 'IBAN FR76');
        $token = $crawler->filter('form[action="/abonnement/declarer"] input[name=_csrf_token]')->attr('value');
        $fields = ['period' => 'YEARLY', 'currency' => 'XAF', 'method' => 'MOBILE_MONEY', 'reference' => $ref, 'paidAt' => date('Y-m-d'), '_csrf_token' => $token];

        // Mobile Money en euros : refusé, retour à la page en francs CFA (04/12/2026)
        $this->client->request('POST', '/abonnement/declarer', ['currency' => 'EUR'] + $fields);
        $this->assertResponseRedirects('/abonnement?devise=XAF');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Le paiement par Mobile Money se fait en francs CFA');
        $this->assertNull($this->em()->getRepository(Transaction::class)->findOneBy(['reference' => $ref]));
        $page = $this->client->request('GET', '/abonnement?devise=EUR');
        $this->assertStringContainsString('Voir les prix en francs CFA', $page->html(), 'qui voit les euros est guidé vers les francs CFA');

        // Mobile Money sans preuve : refusé (04/12/2026)
        $this->client->request('POST', '/abonnement/declarer', $fields);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Joignez la preuve de votre paiement');
        $this->assertNull($this->em()->getRepository(Transaction::class)->findOneBy(['reference' => $ref]));

        // Un fichier qui n'est ni une image ni un PDF : refusé
        $this->client->request('POST', '/abonnement/declarer', $fields, ['proof' => $this->upload('faux.png', 'pas une image')]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'image (JPEG, PNG, WebP) ou un PDF');

        // Avec une capture : enregistré, image réenregistrée en WebP
        $png = imagecreatetruecolor(40, 20);
        ob_start();
        imagepng($png);
        $this->client->request('POST', '/abonnement/declarer', $fields, ['proof' => $this->upload('capture.png', (string) ob_get_clean())]);
        $this->assertResponseRedirects('/abonnement');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'Paiement en cours de vérification');

        $t = $this->em()->getRepository(Transaction::class)->findOneBy(['reference' => $ref]);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{16}\.webp$/', (string) $t->getProofFile());
        $proofs = static::getContainer()->get(\App\Abonnement\Service\PaymentProofs::class);
        $this->assertNotNull($proofs->path((int) $user->getId(), $t->getProofFile()), 'Fichier rangé hors du dossier public');

        // Le membre ne peut pas ouvrir la page de la preuve (administrateurs seulement)
        $this->client->request('GET', '/admin/paiements/'.$t->getId().'/preuve');
        $this->assertNotSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertSame(52500.0, $t->getAmount());
        $this->assertSame('XAF', $t->getCurrency());
        $this->assertFalse($this->entitlements()->isPro($this->findUser($user->getEmail())), 'Pas de PRO avant validation');

        // Les administrateurs sont prévenus
        $admin = static::getContainer()->get(UserRepository::class)->findOneByEmail('admin@kiinisawa.com');
        $this->assertNotNull($this->em()->getRepository(Notification::class)->findOneBy(['user' => $admin, 'metadata' => 'paiement '.$t->getId()]));

        // 2. L'administrateur valide
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/paiements');
        $this->assertSelectorTextContains('body', $ref);
        $this->assertSelectorExists('a[href="/admin/paiements/'.$t->getId().'/preuve"]');
        $this->client->request('GET', '/admin/paiements/'.$t->getId().'/preuve');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'image/webp');
        $crawler = $this->client->request('GET', '/admin/paiements');
        $this->client->submit($crawler->filter('form[action="/admin/paiements/'.$t->getId().'/valider"]')->form());
        $this->assertResponseRedirects('/admin/paiements');

        $this->em()->clear();
        $u = $this->findUser($user->getEmail());
        $t = $this->em()->find(Transaction::class, $t->getId());
        $this->assertSame('VALIDATED', $t->getStatus());
        $this->assertMatchesRegularExpression('/^KS-\d{4}-\d{5}$/', $t->getReceiptNumber());
        $this->assertTrue($this->entitlements()->isPro($u));
        $this->assertEqualsWithDelta((new \DateTime('+1 year'))->getTimestamp(), $this->entitlements()->proUntil($u)->getTimestamp(), 120);
        $this->assertNotNull($this->em()->getRepository(Notification::class)->findOneBy(['user' => $u, 'title' => 'Paiement reçu : bienvenue en PRO !']));

        // 3. Le client télécharge son reçu ; personne d'autre ne le peut
        $this->client->loginUser($u);
        $this->client->request('GET', '/abonnement/recu/'.$t->getId());
        $this->assertResponseHeaderSame('content-type', 'application/pdf');
        $this->client->request('GET', '/plan-de-croissance');
        $this->assertResponseIsSuccessful('PRO débloqué');

        $this->client->loginUser($this->createUser());
        $this->client->request('GET', '/abonnement/recu/'.$t->getId());
        $this->assertResponseStatusCodeSame(404);
    }

    public function testPaymentDuringTrialStartsAfterTrial(): void
    {
        $user = $this->createUser();
        $this->entitlements()->startTrial($user);
        $this->em()->flush();
        $manager = static::getContainer()->get(SubscriptionManager::class);
        $t = $manager->declare($user, 'MONTHLY', 'EUR', 'BANK_TRANSFER', 'VIR-1', null, null);
        $manager->validate($t);

        $days = $this->entitlements()->config()->getTrialDurationDays();
        $this->assertEqualsWithDelta((new \DateTime("+$days days"))->modify("+1 month")->getTimestamp(), $this->entitlements()->proUntil($user)->getTimestamp(), 120, 'Aucun jour d\'essai perdu');
    }

    public function testRejectedPaymentNotifiesCustomer(): void
    {
        $user = $this->createUser();
        $manager = static::getContainer()->get(SubscriptionManager::class);
        $t = $manager->declare($user, 'MONTHLY', 'EUR', 'BANK_TRANSFER', 'VIR-INCONNU', null, null);
        $manager->reject($t, 'Aucun virement reçu avec cette référence.');

        $this->assertSame('REJECTED', $t->getStatus());
        $this->assertFalse($this->entitlements()->isPro($user));
        $n = $this->em()->getRepository(Notification::class)->findOneBy(['user' => $user, 'metadata' => 'paiement '.$t->getId()]);
        $this->assertStringContainsString('Aucun virement reçu', $n->getMessage());
    }

    /** Remboursement (CGV article 4) : enregistré par l'administrateur, PRO retiré, client prévenu, hors chiffre d'affaires. */
    public function testAdminRecordsARefund(): void
    {
        $user = $this->createUser();
        $manager = static::getContainer()->get(SubscriptionManager::class);
        $t = $manager->declare($user, 'YEARLY', 'XAF', 'MOBILE_MONEY', 'MM-REMB-'.uniqid(), null, null);
        $manager->validate($t);
        $this->assertTrue($this->entitlements()->isPro($user));
        $this->assertTrue($t->isRefundable());

        $admin = static::getContainer()->get(UserRepository::class)->findOneByEmail('admin@kiinisawa.com');
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/paiements');
        $form = $crawler->filter('form[action="/admin/paiements/'.$t->getId().'/rembourser"]');
        $this->assertCount(1, $form);
        $this->assertSame('52500', $form->filter('input[name=amount]')->attr('value'));
        // Un montant plus grand que le paiement est refusé
        $this->client->submit($form->form(['amount' => '60000']));
        $this->assertResponseRedirects('/admin/paiements');
        $this->assertNull($this->em()->find(Transaction::class, $t->getId())->getRefundedAt());
        // Remboursement partiel (au prorata), PRO retiré
        $crawler = $this->client->request('GET', '/admin/paiements');
        $this->client->submit($crawler->filter('form[action="/admin/paiements/'.$t->getId().'/rembourser"]')->form(['amount' => '48 000', 'note' => 'Rétractation']));
        $this->assertResponseRedirects('/admin/paiements');

        $this->em()->clear();
        $t = $this->em()->find(Transaction::class, $t->getId());
        $u = $this->findUser($user->getEmail());
        $this->assertSame(48000.0, $t->getRefundedAmount());
        $this->assertSame('VALIDATED', $t->getStatus(), 'Le reçu du paiement reste valable');
        $this->assertStringContainsString('Remboursement : Rétractation', $t->getAdminNote());
        $this->assertFalse($t->isRefundable(), 'Un seul remboursement par paiement');
        $this->assertFalse($this->entitlements()->isPro($u));
        $n = $this->em()->getRepository(Notification::class)->findOneBy(['user' => $u, 'metadata' => 'remboursement '.$t->getId()]);
        $this->assertStringContainsString('48 000 FCFA', $n->getMessage());

        // Affiché à l'administrateur et au client ; sorti du chiffre d'affaires de l'export
        $this->client->request('GET', '/admin/paiements');
        $this->assertSelectorTextContains('[data-refunded]', 'Remboursé : 48 000 FCFA');
        $rows = static::getContainer()->get(\App\Abonnement\Service\AccountingExport::class)->payments(new \DateTimeImmutable('-1 day'), new \DateTimeImmutable('+1 day'));
        $row = array_values(array_filter($rows, fn ($r) => $r[3] === $u->getEmail()))[0];
        $this->assertSame('48000', preg_replace('/\D/', '', $row[12]));
        $this->assertSame((new \DateTime())->format('d/m/Y'), $row[13]);
        $this->client->loginUser($u);
        $this->client->request('GET', '/abonnement');
        $this->assertSelectorTextContains('[data-refunded]', 'Remboursé : 48 000 FCFA');
    }

    public function testARefundCanKeepProAndAGiftCannotBeRefunded(): void
    {
        $user = $this->createUser();
        $manager = static::getContainer()->get(SubscriptionManager::class);
        $t = $manager->declare($user, 'MONTHLY', 'EUR', 'BANK_TRANSFER', 'VIR-GESTE', null, null);
        $manager->validate($t);
        $manager->refund($t, 5, false, 'Geste commercial');
        $this->assertTrue($this->entitlements()->isPro($user), 'PRO gardé si l\'administrateur le choisit');
        $this->assertSame(5.0, $t->getRefundedAmount());

        $gift = $manager->gift($this->createUser(), 1, null, false);
        $this->assertFalse($gift->isRefundable());
        $this->expectException(\InvalidArgumentException::class);
        $manager->refund($gift, 1, true);
    }

    public function testAdminGiftAndEndingReminder(): void
    {
        $user = $this->createUser();
        static::getContainer()->get(SubscriptionManager::class)->gift($user, 1, 'Église pilote');
        $this->assertTrue($this->entitlements()->isPro($user));

        $end = \DateTimeImmutable::createFromInterface($this->entitlements()->proUntil($user));
        $reminders = static::getContainer()->get(ReminderService::class);
        $this->assertFalse($reminders->subscriptionEnding($user, $end->modify('-10 days')));
        $this->assertTrue($reminders->subscriptionEnding($user, $end->modify('-7 days')), 'Rappel 7 jours avant la fin (pas de renouvellement automatique)');
    }

    /** Le lendemain de la fin de l'essai, sans abonnement : un seul e-mail « Votre essai PRO est terminé » (08/12/2026). */
    public function testTrialEndedEmailTheDayAfterWithoutSubscription(): void
    {
        $user = $this->createUser();
        $this->entitlements()->startTrial($user);
        $end = new \DateTimeImmutable('-1 day');
        $user->getSubscription()->setTrialEndAt(\DateTime::createFromImmutable($end));
        $this->em()->flush();
        $this->assertFalse($this->entitlements()->isPro($user), 'Essai fini, pas d\'abonnement');

        $reminders = static::getContainer()->get(ReminderService::class);
        $today = new \DateTimeImmutable('today');
        $this->assertFalse($reminders->trialEnded($user, $today->modify('-1 day')), 'Pas le jour même');
        $this->assertTrue($reminders->trialEnded($user, $today));
        $email = $this->lastEmail();
        $this->assertSame('Votre essai PRO est terminé', $email->getSubject());
        $this->assertStringContainsString('est gardé', (string) $email->getHtmlBody());
        $this->assertSame('trial_ended', \App\Notification\Service\EmailRules::keyForNotification(\App\Notification\Enum\NotificationType::TRIAL_ENDING, null, 'essai-termine '.$end->format('Y-m-d')));
        $this->assertFalse($reminders->trialEnded($user, $today), 'Une seule fois');

        $pro = $this->createUser(pro: true);
        $pro->getSubscription()->setTrialEndAt(\DateTime::createFromImmutable($end));
        $this->em()->flush();
        $this->assertFalse($reminders->trialEnded($pro, $today), 'Rien pour qui a pris un abonnement');
    }

    public function testPublicLandingShowsBothCurrencies(): void
    {
        $this->client->request('GET', '/');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Bâtissez la vie pour laquelle Dieu vous a créé');
        $this->assertStringContainsString('52 500 FCFA', $this->client->getResponse()->getContent());
        $this->assertStringContainsString('80,04 €', $this->client->getResponse()->getContent(), '52 500 FCFA à la parité fixe');
        // Vitrine : couverture du livre sans le nom de l'auteur, schémas, plus d'émojis, promesse exacte sur le livre
        $html = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('images/livre/couverture', $html);
        $this->assertStringContainsString('Développement personnel', $html);
        $this->assertStringContainsString('role="img" aria-label="Les six plans', $html);
        $this->assertStringContainsString('l\'essentiel de chaque chapitre du livre', html_entity_decode($html, \ENT_QUOTES), 'texte de la vitrine (les apostrophes sont écrites en entités HTML)');
        $this->assertDoesNotMatchRegularExpression('/[\x{1F300}-\x{1FAFF}]/u', $html);
    }
}
