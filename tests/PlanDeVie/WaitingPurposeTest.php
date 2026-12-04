<?php

namespace App\Tests\PlanDeVie;

use App\PlanDeVie\Service\WaitingPurpose;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * But d'attente (04/12/2026) : la phrase est proposée au choix, jamais écrite à la place du membre ; un but d'attente
 * est rappelé avec douceur (Plan de Vie, revue du mois).
 */
class WaitingPurposeTest extends WebTestCase
{
    use AccountTestTrait;

    private function purpose(KernelBrowser $client, string $text): void
    {
        $client->request('POST', '/plan-de-vie/assistant?step=1&single=1', ['_csrf_token' => FixedCsrfTokenManager::VALUE, 'purpose_statement' => $text]);
    }

    public function testAWaitingPurposeIsRecognised(): void
    {
        static::bootKernel();
        $waiting = static::getContainer()->get(WaitingPurpose::class);
        $this->assertTrue($waiting->isWaiting($waiting->phrase()));
        $this->assertTrue($waiting->isWaiting('En attendant de discerner, je sers fidèlement là où je suis.'), 'phrase retouchée');
        $this->assertFalse($waiting->isWaiting('À ce jour, je discerne que Dieu m\'a fait pour restaurer.'));
        $this->assertFalse($waiting->isWaiting(''));
        $this->assertFalse($waiting->isWaiting(null));
        $this->assertStringStartsWith('En attendant de discerner plus clairement le But de Dieu', WaitingPurpose::DEFAULT);
    }

    public function testThePhraseIsOfferedNeverWrittenForTheMember(): void
    {
        $client = static::createClient();
        $phrase = static::getContainer()->get(WaitingPurpose::class)->phrase();
        $user = $this->createUser();
        $user->setIsOnboardingCompleted(true);
        $this->em()->flush();
        $client->loginUser($user);

        $crawler = $client->request('GET', '/plan-de-vie/assistant?step=1&single=1');
        $this->assertResponseIsSuccessful();
        $this->assertSame('', trim($crawler->filter('textarea[name="purpose_statement"]')->text()), 'rien n\'est écrit à sa place');
        $this->assertSame($phrase, $crawler->filter('button[data-phrase]')->attr('data-phrase'));

        // Plan de Vie sans But : une invitation, pas la phrase
        $crawler = $client->request('GET', '/plan-de-vie');
        $this->assertResponseIsSuccessful();
        $this->assertStringNotContainsString($phrase, $crawler->filter('body')->text());
    }

    public function testAWaitingPurposeIsGentlyRecalled(): void
    {
        $client = static::createClient();
        $phrase = static::getContainer()->get(WaitingPurpose::class)->phrase();
        $user = $this->createUser(pro: true);
        $user->setIsOnboardingCompleted(true);
        $this->em()->flush();
        $client->loginUser($user);

        $this->purpose($client, $phrase);
        $crawler = $client->request('GET', '/plan-de-vie');
        $this->assertStringContainsString('but d\'attente', $crawler->filter('body')->text());
        $client->request('GET', '/bilan/revue-mensuelle');
        $this->assertSelectorExists('[data-but-attente]');

        // Un But discerné : plus de rappel
        $this->purpose($client, 'À ce jour, je discerne que Dieu m\'a fait pour restaurer ce qui est effondré.');
        $crawler = $client->request('GET', '/plan-de-vie');
        $this->assertStringNotContainsString('but d\'attente', $crawler->filter('body')->text());
        $client->request('GET', '/bilan/revue-mensuelle');
        $this->assertSelectorNotExists('[data-but-attente]');
    }
}
