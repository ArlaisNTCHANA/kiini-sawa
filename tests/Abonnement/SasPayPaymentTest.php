<?php

namespace App\Tests\Abonnement;

use App\Abonnement\Entity\Transaction;
use App\Abonnement\Service\Entitlements;
use App\Abonnement\Service\SasPay\SasPayClient;
use App\Abonnement\Service\SasPay\SasPayPayments;
use App\Abonnement\Service\SubscriptionManager;
use App\Compte\Entity\User;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\SasPayApiMock;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Paiement de PRO en ligne par Mobile Money avec SasPay (10/12/2026), contre un faux SasPay (tests/Support/SasPayApiMock).
 */
class SasPayPaymentTest extends WebTestCase
{
    use AccountTestTrait;

    private const WEBHOOK_SECRET = 'whsec_kiini_tests';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        SasPayApiMock::clear();
    }

    public function testOnlinePaymentActivatesProOnceAndShowsReceipt(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/abonnement?devise=XAF');
        $this->assertSelectorExists('#payer-en-ligne form[action="/abonnement/payer-en-ligne"]');
        $this->assertSelectorTextContains('#payer-en-ligne', 'Mode essai de SasPay');

        $transaction = $this->start($user, 'MONTHLY');
        $price = static::getContainer()->get(SubscriptionManager::class)->price('MONTHLY', 'XAF');
        $session = SasPayApiMock::$created[$transaction->getProviderReference()];
        $this->assertSame(number_format($price, 2, '.', ''), $session['amount'], 'le prix affiché, en francs CFA');
        $this->assertSame('XAF', $session['currency']);
        $this->assertSame('DEDUCTED', $session['fee_charge_mode'], 'le client paie le prix affiché');
        $this->assertStringStartsWith('https://sandbox-api.saspay.me/', $session['url'], 'clé d\'essai -> bac à sable');
        $this->assertStringEndsWith('/abonnement/retour/'.$transaction->getId(), $session['return_url']);

        // Pas encore payé : invisible dans l'historique et dans la liste « à vérifier » de l'administrateur
        $this->assertSame(Transaction::STATUS_ONLINE, $transaction->getStatus());
        $this->assertNull(static::getContainer()->get(SubscriptionManager::class)->pendingFor($user));
        $page = $this->client->request('GET', '/abonnement');
        $this->assertSelectorNotExists('.ab-table td:contains("Mobile Money en ligne")');
        $this->assertStringNotContainsString('En vérification', $page->filter('main')->text());

        // Le client revient avant la confirmation de l'opérateur
        $this->client->request('GET', '/abonnement/retour/'.$transaction->getId());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'en cours de confirmation');
        $this->assertFalse($this->entitlements()->isPro($this->reload($user)));

        // SasPay confirme : PRO, reçu, paiement visible
        SasPayApiMock::$status[$transaction->getProviderReference()] = 'PAID';
        $this->client->request('GET', '/abonnement/retour/'.$transaction->getId());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'PRO est actif');
        $user = $this->reload($user);
        $this->assertTrue($this->entitlements()->isPro($user));
        $until = $this->entitlements()->proUntil($user);
        $transaction = $this->em()->getRepository(Transaction::class)->find($transaction->getId());
        $this->assertSame(Transaction::STATUS_VALIDATED, $transaction->getStatus());
        $this->assertNotNull($transaction->getReceiptNumber());
        $this->assertSame('txn_'.$transaction->getProviderReference(), $transaction->getReference());
        $this->assertSelectorTextContains('main', 'Mobile Money en ligne (SasPay)');
        $this->assertSelectorTextContains('main', 'Reçu '.$transaction->getReceiptNumber());

        // L'administrateur voit le paiement parmi les paiements traités, sans rien à vérifier, et l'état de SasPay
        $admin = static::getContainer()->get(\App\Compte\Repository\UserRepository::class)->findOneByEmail('admin@kiinisawa.com');
        $this->assertNotNull($this->em()->getRepository(\App\Notification\Entity\Notification::class)->findOneBy(['user' => $admin, 'metadata' => 'paiement '.$transaction->getId(), 'title' => 'Paiement en ligne reçu']));
        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/paiements');
        $this->assertSelectorTextContains('#saspay-etat', 'mode essai');
        $this->assertSelectorTextContains('main', $transaction->getReceiptNumber());
        $this->client->loginUser($user);

        // Retour rejoué et avis de SasPay : PRO n'est prolongé qu'une fois
        $this->client->request('GET', '/abonnement/retour/'.$transaction->getId());
        $this->webhook('transaction.success');
        $this->assertResponseIsSuccessful();
        $this->assertEquals($until, $this->entitlements()->proUntil($this->reload($user)));
    }

    public function testSignedWebhookConfirmsAPaymentAndForgedOnesAreRefused(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $transaction = $this->start($user, 'YEARLY');
        SasPayApiMock::$status[$transaction->getProviderReference()] = 'PAID';
        $this->client->getCookieJar()->clear(); // SasPay n'a pas de session

        // Avis mal signé ou trop ancien : répondu « ok » (SasPay prend tout refus pour une panne) mais sans effet
        $calls = SasPayApiMock::$requests;
        $this->webhook('transaction.success', 'mauvais-secret');
        $this->assertResponseIsSuccessful();
        $this->webhook('transaction.success', self::WEBHOOK_SECRET, time() - 900);
        $this->assertResponseIsSuccessful('avis trop ancien : rejoué');
        $this->assertSame($calls, SasPayApiMock::$requests, 'aucune question posée à SasPay');
        $this->client->request('GET', '/paiement/saspay/avis');
        $this->assertResponseIsSuccessful('SasPay vérifie que l\'adresse répond');
        $this->assertSame(Transaction::STATUS_ONLINE, $this->em()->getRepository(Transaction::class)->find($transaction->getId())->getStatus());

        $this->webhook('transaction.success');
        $this->assertResponseIsSuccessful();
        $this->em()->clear();
        $this->assertSame(Transaction::STATUS_VALIDATED, $this->em()->getRepository(Transaction::class)->find($transaction->getId())->getStatus());
        $this->assertTrue($this->entitlements()->isPro($this->reload($user)));
    }

    public function testExpiredOrUnreachablePaymentsAreAbandoned(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        // Session expirée : non abouti, rien d'activé
        $transaction = $this->start($user, 'MONTHLY');
        SasPayApiMock::$status[$transaction->getProviderReference()] = 'EXPIRED';
        $this->client->request('GET', '/abonnement/retour/'.$transaction->getId());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Le paiement n\'a pas abouti');
        $this->assertSame(Transaction::STATUS_ABANDONED, $this->em()->getRepository(Transaction::class)->find($transaction->getId())->getStatus());
        $this->assertFalse($this->entitlements()->isPro($this->reload($user)));

        // SasPay en panne : message clair, retour au paiement déclaré à la main
        SasPayApiMock::$down = true;
        $this->client->request('POST', '/abonnement/payer-en-ligne', ['period' => 'MONTHLY', '_csrf_token' => $this->csrf()]);
        $this->assertResponseRedirects('/abonnement#payer');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Le paiement en ligne ne répond pas');

        // Le retour d'un autre membre n'est pas accessible
        $this->client->loginUser($this->createUser());
        $this->client->request('GET', '/abonnement/retour/'.$transaction->getId());
        $this->assertResponseStatusCodeSame(404);
    }

    public function testSandboxKeyIsHiddenFromMembersInProduction(): void
    {
        $c = static::getContainer();
        $member = $this->createUser();
        $admin = $this->createUser()->setRoles(['ROLE_ADMIN']);
        $prod = new SasPayPayments($c->get(SasPayClient::class), $c->get(SubscriptionManager::class), $this->em(), new NullLogger(), 'prod');
        $this->assertFalse($prod->isAvailableFor($member), 'faux paiements impossibles pour les membres');
        $this->assertTrue($prod->isAvailableFor($admin));

        $live = new SasPayClient(new SasPayApiMock(), 'sk_live_abc', 'whsec');
        $this->assertTrue((new SasPayPayments($live, $c->get(SubscriptionManager::class), $this->em(), new NullLogger(), 'prod'))->isAvailableFor($member));
        $this->assertFalse((new SasPayClient(new SasPayApiMock(), 'sk_live_abc', ''))->isConfigured(), 'sans secret de signature : fermé');
        $this->assertFalse((new SasPayClient(new SasPayApiMock(), 'cle-inconnue', 'whsec'))->isConfigured());
    }

    public function testKeyCanBeCheckedBeforeTheWebhookSecretExists(): void
    {
        $c = static::getContainer();
        $run = static function (SasPayClient $client): array {
            $payments = new SasPayPayments($client, static::getContainer()->get(SubscriptionManager::class), static::getContainer()->get('doctrine')->getManager(), new NullLogger(), 'prod');
            $tester = new \Symfony\Component\Console\Tester\CommandTester(new \App\Abonnement\Command\SasPayCheckCommand($client, $payments));
            $code = $tester->execute(['--connexion' => true]);

            return [$code, $tester->getDisplay()];
        };

        // Clé seule : vérifiée, mais le paiement en ligne reste fermé
        [$code, $out] = $run(new SasPayClient(new SasPayApiMock(), 'sk_test_x', null));
        $this->assertSame(0, $code);
        $this->assertStringContainsString('la clé est acceptée', $out);
        $this->assertStringContainsString('reste fermé', $out);

        [$code, $out] = $run(new SasPayClient(new SasPayApiMock(), 'sk_test_x', 'whsec'));
        $this->assertStringContainsString('ouvert aux administrateurs seulement', $out);

        SasPayApiMock::$down = true;
        [$code, $out] = $run(new SasPayClient(new SasPayApiMock(), 'sk_live_x', null));
        $this->assertSame(1, $code);
        $this->assertStringContainsString('ne répond pas', $out);

        [$code] = $run(new SasPayClient(new SasPayApiMock(), null, null));
        $this->assertSame(1, $code, 'aucune clé');
    }

    public function testWebhookSignatureAndCheckoutAddress(): void
    {
        $client = new SasPayClient(new SasPayApiMock(), 'sk_test_x', 'secret');
        $body = '{"event":"transaction.success","data":{"id":"t1"}}';
        $now = 1_800_000_000;
        $sig = hash_hmac('sha256', $now.'.'.$body, 'secret');
        $this->assertTrue($client->isValidWebhook($body, (string) $now, $sig, $now));
        $this->assertTrue($client->isValidWebhook($body, (string) $now, strtoupper($sig), $now + 299));
        $this->assertFalse($client->isValidWebhook($body, (string) $now, $sig, $now + 301));
        $this->assertFalse($client->isValidWebhook($body.' ', (string) $now, $sig, $now), 'corps modifié');
        $this->assertFalse($client->isValidWebhook($body, null, $sig, $now));

        $this->assertTrue(SasPayClient::isCheckoutUrl('https://pay.saspay.me/checkout/abc'));
        $this->assertFalse(SasPayClient::isCheckoutUrl('http://pay.saspay.me/checkout/abc'));
        $this->assertFalse(SasPayClient::isCheckoutUrl('https://saspay.me.exemple.com/'));
    }

    private function start(User $user, string $period): Transaction
    {
        $this->client->request('POST', '/abonnement/payer-en-ligne', ['period' => $period, '_csrf_token' => $this->csrf()]);
        $this->assertTrue($this->client->getResponse()->isRedirect());
        $this->assertStringStartsWith('https://sandbox-checkout.saspay.me/checkout/', (string) $this->client->getResponse()->headers->get('Location'));
        $this->em()->clear();
        $list = $this->em()->getRepository(Transaction::class)->findBy(['subscription' => $this->reload($user)->getSubscription(), 'method' => 'SASPAY'], ['id' => 'DESC'], 1);
        $this->assertCount(1, $list);

        return $list[0];
    }

    private function webhook(string $event, string $secret = self::WEBHOOK_SECRET, ?int $time = null): void
    {
        $body = json_encode(['event' => $event, 'data' => ['id' => 'txn_x', 'status' => 'SUCCESS']], \JSON_THROW_ON_ERROR);
        $ts = (string) ($time ?? time());
        $this->client->request('POST', '/paiement/saspay/avis', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            'HTTP_X_WEBHOOK_SIGNATURE' => hash_hmac('sha256', $ts.'.'.$body, $secret),
            'HTTP_X_WEBHOOK_EVENT' => $event,
        ], content: $body);
    }

    private function csrf(): string
    {
        return static::getContainer()->get('security.csrf.token_manager')->getToken('subscription_online')->getValue();
    }

    private function entitlements(): Entitlements
    {
        return static::getContainer()->get(Entitlements::class);
    }

    private function reload(User $user): User
    {
        $this->em()->clear();

        return $this->em()->getRepository(User::class)->find($user->getId());
    }
}
