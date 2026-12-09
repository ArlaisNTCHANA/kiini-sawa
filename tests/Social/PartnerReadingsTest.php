<?php

namespace App\Tests\Social;

use App\Compte\Entity\User;
use App\Livres\Entity\Book;
use App\Livres\Entity\BookNote;
use App\Notification\Entity\Notification;
use App\Social\Entity\AccountabilityCommitment;
use App\Social\Service\PartnerFollowPages;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Mes lectures » montrées à un Partenaire de Redevabilité (lot D, 10/12/2026) : un interrupteur par partenaire,
 * éteint au départ ; titres et avancement, jamais les notes.
 */
class PartnerReadingsTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function commitment(User $owner, string $email, ?User $partner = null): AccountabilityCommitment
    {
        $c = new AccountabilityCommitment($owner, 'Paul', $email, AccountabilityCommitment::TARGET_FREE, null, 'Prier chaque matin', null);
        $c->setPartnerUser($partner);
        $c->accept();
        $this->em()->persist($c);
        $this->em()->flush();

        return $c;
    }

    private function books(User $owner): void
    {
        $reading = (new Book())->setUser($owner)->setTitle('Le leader serviteur')->setAuthor('Jean Exemple')->setPageCount(200);
        $reading->setStatus('READING');
        $reading->setCurrentPage(50);
        $read = (new Book())->setUser($owner)->setTitle('Le Pèlerin')->setStatus('READ');
        $toRead = (new Book())->setUser($owner)->setTitle('Livre pas encore commencé');
        $note = (new BookNote())->setBook($reading)->setContent('Une pensée très personnelle');
        foreach ([$reading, $read, $toRead, $note] as $e) {
            $this->em()->persist($e);
        }
        $this->em()->flush();
    }

    public function testSwitchIsOffAtStartAndShowsTitlesAndProgressButNeverNotes(): void
    {
        $owner = $this->createUser(pro: true);
        $this->books($owner);
        $c = $this->commitment($owner, 'paul-'.uniqid().'@exemple.org');
        $follow = parse_url(static::getContainer()->get(PartnerFollowPages::class)->url($c), \PHP_URL_PATH);

        // Éteint au départ
        $this->client->request('GET', $follow);
        $this->assertSelectorNotExists('#lectures');

        $this->client->loginUser($owner);
        $this->client->request('GET', '/social');
        $this->assertSelectorTextContains('#lectures-partenaire-'.$c->getId(), 'Montrer mes lectures');
        $this->client->request('POST', '/social/redevabilite/'.$c->getId().'/lectures', ['_csrf_token' => FixedCsrfTokenManager::VALUE, 'montrer' => '1']);
        $this->assertResponseRedirects('/social#lectures-partenaire-'.$c->getId());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('#lectures-partenaire-'.$c->getId(), 'Ne plus montrer mes lectures');

        $this->client->restart();
        $this->client->request('GET', $follow);
        $this->assertSelectorTextContains('#lectures', 'Le leader serviteur');
        $this->assertSelectorTextContains('#lectures', 'page 50 sur 200');
        $this->assertSelectorTextContains('#lectures', 'Le Pèlerin');
        $this->assertSelectorTextNotContains('#lectures', 'pas encore commencé');
        $this->assertSelectorTextNotContains('main', 'Une pensée très personnelle');

        // Éteint à nouveau
        $this->client->loginUser($owner);
        $this->client->request('POST', '/social/redevabilite/'.$c->getId().'/lectures', ['_csrf_token' => FixedCsrfTokenManager::VALUE, 'montrer' => '0']);
        $this->client->restart();
        $this->client->request('GET', $follow);
        $this->assertSelectorNotExists('#lectures');
    }

    public function testPartnerWithAccountSeesReadingsAndIsToldOnce(): void
    {
        $owner = $this->createUser(pro: true);
        $this->books($owner);
        $partner = $this->createUser();
        $c = $this->commitment($owner, (string) $partner->getEmail(), $partner);

        $this->client->loginUser($partner);
        $this->client->request('GET', '/social');
        $this->assertSelectorNotExists('#lectures-'.$owner->getId());

        $this->client->loginUser($owner);
        foreach (['1', '0', '1'] as $on) {
            $this->client->request('POST', '/social/redevabilite/'.$c->getId().'/lectures', ['_csrf_token' => FixedCsrfTokenManager::VALUE, 'montrer' => $on]);
        }
        $notes = array_filter($this->em()->getRepository(Notification::class)->findBy(['user' => $partner->getId()]),
            fn (Notification $n) => str_contains((string) $n->getTitle(), 'vous montre ses lectures'));
        $this->assertCount(1, $notes, 'Prévenu une seule fois');

        $this->client->loginUser($partner);
        $this->client->request('GET', '/social');
        $this->assertSelectorTextContains('#lectures-'.$owner->getId(), 'Le leader serviteur');
        $this->assertSelectorTextNotContains('main', 'Une pensée très personnelle');
    }

    public function testOnlyTheOwnerWithMesLivresCanSwitch(): void
    {
        $owner = $this->createUser(pro: true);
        $c = $this->commitment($owner, 'paul-'.uniqid().'@exemple.org');
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('POST', '/social/redevabilite/'.$c->getId().'/lectures', ['_csrf_token' => FixedCsrfTokenManager::VALUE, 'montrer' => '1']);
        $this->assertResponseStatusCodeSame(404);

        // Offre gratuite : pas de « Mes livres », pas d'interrupteur
        $free = $this->createUser();
        $c2 = $this->commitment($free, 'paul-'.uniqid().'@exemple.org');
        $this->client->loginUser($free);
        $this->client->request('GET', '/social');
        $this->assertSelectorNotExists('#lectures-partenaire-'.$c2->getId());
        $this->client->request('POST', '/social/redevabilite/'.$c2->getId().'/lectures', ['_csrf_token' => FixedCsrfTokenManager::VALUE, 'montrer' => '1']);
        $this->assertResponseStatusCodeSame(404);
    }
}
