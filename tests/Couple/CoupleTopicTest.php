<?php

namespace App\Tests\Couple;

use App\Couple\Entity\CoupleTopic;
use App\Couple\Service\CoupleService;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** « À aborder » au Salon (RFC-003, lot R2). */
class CoupleTopicTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function activeCouple(): array
    {
        $couples = static::getContainer()->get(CoupleService::class);
        $a = $this->createUser(pro: true);
        $b = $this->createUser(pro: true);
        $couple = $couples->create($a, null);
        $couples->join($b, $couple, true);

        return [$couple, $a, $b];
    }

    private function add(string $text, ?string $source = null): void
    {
        $this->client->request('POST', '/couple/salon/sujets', ['text' => $text, 'source' => $source ?? '', '_csrf_token' => FixedCsrfTokenManager::VALUE]);
    }

    public function testAddCheckReopenAndRemove(): void
    {
        [, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->add('Nos vacances de l\'été');
        $this->assertResponseRedirects('/couple/salon#a-aborder');
        $this->add('nos vacances   de l\'été'); // doublon ignoré
        $this->add('Sur quoi peux-tu compter chez moi ?', 'rapport');
        $this->assertResponseRedirects('/couple/rapport#en-parler');

        // Les deux voient la liste
        $this->client->loginUser($b);
        $crawler = $this->client->request('GET', '/couple/salon');
        $this->assertResponseIsSuccessful();
        $this->assertCount(2, $crawler->filter('#a-aborder ul li'));
        $this->assertSelectorTextContains('#a-aborder', 'du rapport croisé');

        $topic = $this->em()->getRepository(CoupleTopic::class)->findOneBy(['text' => 'Nos vacances de l\'été']);
        $this->client->request('POST', '/couple/salon/sujets/'.$topic->getId(), ['_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->em()->clear();
        $this->assertNotNull($this->em()->find(CoupleTopic::class, $topic->getId())->getDoneAt());
        $crawler = $this->client->request('GET', '/couple/salon');
        $this->assertSelectorTextContains('#a-aborder details', 'Nos vacances');

        $this->client->request('POST', '/couple/salon/sujets/'.$topic->getId(), ['action' => 'retirer', '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->em()->clear();
        $this->assertNull($this->em()->find(CoupleTopic::class, $topic->getId()));
    }

    public function testAnotherCoupleCannotTouchTheList(): void
    {
        [, $a] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->add('Le budget de la rentrée');
        $topic = $this->em()->getRepository(CoupleTopic::class)->findOneBy(['text' => 'Le budget de la rentrée']);

        [, $c] = $this->activeCouple();
        $this->client->loginUser($c);
        $this->client->request('POST', '/couple/salon/sujets/'.$topic->getId(), ['action' => 'retirer', '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseStatusCodeSame(404);

        $alone = $this->createUser(pro: true);
        $this->client->loginUser($alone);
        $this->add('Un sujet');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testTheListIsLimited(): void
    {
        [, $a] = $this->activeCouple();
        $this->client->loginUser($a);
        for ($i = 1; $i <= CoupleTopic::MAX_OPEN + 1; ++$i) {
            $this->add('Sujet '.$i);
        }
        $this->assertSame(CoupleTopic::MAX_OPEN, $this->em()->getRepository(CoupleTopic::class)->count(['addedBy' => $a]));
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'parlez de quelques-uns');
    }
}
