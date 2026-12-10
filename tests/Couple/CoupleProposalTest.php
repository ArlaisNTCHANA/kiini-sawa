<?php

namespace App\Tests\Couple;

use App\Compte\Entity\User;
use App\Couple\Entity\CoupleChallenge;
use App\Couple\Entity\CoupleMeditation;
use App\Couple\Entity\CoupleProposal;
use App\Couple\Service\CoupleSanctuaryCatalog;
use App\Couple\Service\CoupleService;
use App\Livres\Entity\Book;
use App\Notification\Entity\Notification;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Propositions entre conjoints (10/12/2026) : un parcours, un défi ou un livre « à lire ensemble » ne démarre qu'une
 * fois accepté par l'autre ; ce qui est en cours continue tant que rien n'est accepté.
 */
class CoupleProposalTest extends WebTestCase
{
    use AccountTestTrait;

    private const TOKEN = FixedCsrfTokenManager::VALUE;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** @return array{\App\Couple\Entity\Couple, User, User} */
    private function activeCouple(): array
    {
        $couples = static::getContainer()->get(CoupleService::class);
        $a = $this->createUser(pro: true);
        $b = $this->createUser(pro: true);
        $couple = $couples->create($a, null);
        $couples->join($b, $couple, true);

        return [$couple, $a, $b];
    }

    private function pendingOf(int $coupleId): array
    {
        $this->em()->clear();

        return $this->em()->getRepository(CoupleProposal::class)->findBy(['couple' => $coupleId, 'status' => CoupleProposal::PENDING]);
    }

    private function lastNotificationOf(User $user): ?Notification
    {
        return $this->em()->getRepository(Notification::class)->findOneBy(['user' => $user->getId()], ['id' => 'DESC']);
    }

    public function testAMeditationStartsOnlyOnceTheSpouseAccepts(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $code = array_key_first(CoupleSanctuaryCatalog::MEDITATIONS);

        $this->client->loginUser($a);
        $this->client->request('POST', '/couple/autel/commencer', ['code' => $code, 'note' => 'Ce soir après le dîner ?', '_csrf_token' => self::TOKEN]);
        $this->assertResponseRedirects('/couple/autel#parcours');
        $this->assertNull($this->em()->getRepository(CoupleMeditation::class)->findOneBy(['couple' => $couple->getId()]), 'Rien ne démarre sans accord');
        [$proposal] = $this->pendingOf($couple->getId());
        $this->assertStringContainsString($a->getDisplayName().' vous propose le parcours', $this->lastNotificationOf($b)->getMessage());

        // Celui qui propose voit « en attente », ne peut pas accepter lui-même
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('#propositions', 'en attente de '.$b->getDisplayName());
        $this->assertSelectorNotExists('#propositions form[action$="/accepter"]');
        $this->client->request('POST', '/couple/propositions/'.$proposal->getId().'/accepter', ['_csrf_token' => self::TOKEN]);
        $this->assertCount(1, $this->pendingOf($couple->getId()));

        // Le conjoint voit la proposition, le mot, et l'accepte : le parcours commence
        $this->client->loginUser($b);
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('#propositions', $a->getDisplayName().' vous le propose');
        $this->assertSelectorTextContains('#propositions', 'Ce soir après le dîner ?');
        $this->client->request('GET', '/couple/autel');
        $this->assertSelectorExists('#parcours form[action="/couple/propositions/'.$proposal->getId().'/accepter"]');
        $this->client->request('POST', '/couple/propositions/'.$proposal->getId().'/accepter', ['_csrf_token' => self::TOKEN]);
        $this->assertResponseRedirects('/couple/autel#meditation');

        $this->em()->clear();
        $this->assertNotNull($this->em()->getRepository(CoupleMeditation::class)->findOneBy(['couple' => $couple->getId(), 'planCode' => $code]));
        $this->assertSame([], $this->pendingOf($couple->getId()));
        $this->assertStringContainsString($b->getDisplayName().' a accepté', $this->lastNotificationOf($a)->getMessage());
        $this->client->request('GET', '/couple');
        $this->assertSelectorNotExists('#propositions');
    }

    public function testTheCurrentChallengeGoesOnWhenAProposalIsDeclined(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        [$first, $second, $third] = array_keys(CoupleSanctuaryCatalog::CHALLENGES);
        // Un défi déjà en cours, accepté par les deux
        foreach ([$a, $b] as $who) {
            $this->client->loginUser($who);
            $this->client->request('POST', '/couple/defis/commencer', ['code' => $first, '_csrf_token' => self::TOKEN]);
        }
        $current = $this->em()->getRepository(CoupleChallenge::class)->findOneBy(['couple' => $couple->getId(), 'status' => CoupleChallenge::STATUS_ACTIVE]);
        $this->assertSame($first, $current->getChallengeCode());

        // B propose un autre défi, puis change d'avis : la nouvelle proposition remplace l'ancienne
        $this->client->request('POST', '/couple/defis/commencer', ['code' => $second, '_csrf_token' => self::TOKEN]);
        $this->client->request('POST', '/couple/defis/commencer', ['code' => $third, '_csrf_token' => self::TOKEN]);
        $pending = $this->pendingOf($couple->getId());
        $this->assertCount(1, $pending);
        $this->assertSame($third, $pending[0]->getCode());

        // A ne peut pas la retirer, B si ; puis B la refait et A la décline avec un mot
        $this->client->loginUser($a);
        $this->client->request('POST', '/couple/propositions/'.$pending[0]->getId().'/retirer', ['_csrf_token' => self::TOKEN]);
        $this->assertCount(1, $this->pendingOf($couple->getId()));
        $this->client->loginUser($b);
        $this->client->request('POST', '/couple/propositions/'.$pending[0]->getId().'/retirer', ['_csrf_token' => self::TOKEN]);
        $this->assertSame([], $this->pendingOf($couple->getId()));

        $this->client->request('POST', '/couple/defis/commencer', ['code' => $third, '_csrf_token' => self::TOKEN]);
        [$again] = $this->pendingOf($couple->getId());
        $this->client->loginUser($a);
        $this->client->request('GET', '/couple/defis');
        $this->assertSelectorExists('#liste form[action="/couple/propositions/'.$again->getId().'/decliner"]');
        $this->client->request('POST', '/couple/propositions/'.$again->getId().'/decliner', ['note' => 'Finissons d\'abord celui-ci.', 'retour' => 'defis', '_csrf_token' => self::TOKEN]);
        $this->assertResponseRedirects('/couple/defis');

        $this->em()->clear();
        $this->assertSame(CoupleProposal::DECLINED, $this->em()->find(CoupleProposal::class, $again->getId())->getStatus());
        $active = $this->em()->getRepository(CoupleChallenge::class)->findOneBy(['couple' => $couple->getId(), 'status' => CoupleChallenge::STATUS_ACTIVE]);
        $this->assertSame($first, $active->getChallengeCode(), 'Le défi en cours continue');
        $this->assertStringContainsString('Finissons d\'abord celui-ci.', $this->lastNotificationOf($b)->getMessage());
    }

    public function testAnotherCoupleCannotAnswer(): void
    {
        [$couple, $a] = $this->activeCouple();
        [, $c] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->client->request('POST', '/couple/defis/commencer', ['code' => array_key_first(CoupleSanctuaryCatalog::CHALLENGES), '_csrf_token' => self::TOKEN]);
        [$proposal] = $this->pendingOf($couple->getId());

        $this->client->loginUser($c);
        $this->client->request('POST', '/couple/propositions/'.$proposal->getId().'/accepter', ['_csrf_token' => self::TOKEN]);
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/couple/propositions/'.$proposal->getId().'/accepter', ['_csrf_token' => 'faux']);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testAcceptingABookShowsItToTheSpouseAndMarksItTogether(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => 'Le Pèlerin', 'author' => 'John Bunyan']);
        $this->em()->clear();
        $book = $this->em()->getRepository(Book::class)->findOneBy(['user' => $a->getId()]);
        $this->assertFalse($book->isSharedWithCouple());

        $this->client->request('POST', '/couple/bibliotheque/ensemble/'.$book->getId(), ['_csrf_token' => self::TOKEN]);
        $this->client->request('GET', '/couple/bibliotheque');
        $this->assertSelectorTextContains('#livres', 'en attente de '.$b->getDisplayName());
        [$proposal] = $this->pendingOf($couple->getId());
        $this->assertSame('Le Pèlerin', $proposal->getTitle());

        $this->client->loginUser($b);
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('#propositions', 'Le Pèlerin');
        $this->client->request('POST', '/couple/propositions/'.$proposal->getId().'/accepter', ['_csrf_token' => self::TOKEN]);
        $this->em()->clear();
        $book = $this->em()->find(Book::class, $book->getId());
        $this->assertTrue($book->isTogether());
        $this->assertTrue($book->isSharedWithCouple(), 'Proposer un de ses livres, c\'est le montrer');
        $this->client->request('GET', '/couple/bibliotheque');
        $this->assertSelectorTextContains('#ensemble', 'Le Pèlerin');
    }
}
