<?php

namespace App\Tests\Organisation;

use App\Admin\Entity\AppConfig;
use App\Compte\Entity\User;
use App\Livres\Entity\Book;
use App\Livres\Entity\BookNote;
use App\Organisation\Entity\Membership;
use App\Organisation\Entity\Organisation;
use App\Organisation\Service\OrganisationService;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Mes lectures » pour l'accompagnateur de l'organisation (lot E1, 10/12/2026) : éteint au départ, réglé par le
 * membre dans « Ma place », visible par son accompagnateur seulement ; titres et avancement, jamais les notes.
 */
class MemberReadingsTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function orgs(): OrganisationService
    {
        return static::getContainer()->get(OrganisationService::class);
    }

    /** @return array{Organisation, User, Membership, Membership, User} */
    private function setUpOrg(): array
    {
        $owner = $this->createUser();
        $org = $this->orgs()->create($owner, 'Église Test '.uniqid(), 'EGLISE');
        $org->setSeats(10)->setSeatsValidUntil(new \DateTimeImmutable('+6 months'));
        $this->em()->flush();
        $mentorUser = $this->createUser();
        $memberUser = $this->createUser();
        $mentor = $this->orgs()->join($mentorUser, $org, false)->setRole('MENTOR');
        $member = $this->orgs()->join($memberUser, $org, false)->setMentor($mentor);
        $this->em()->flush();

        $book = (new Book())->setUser($memberUser)->setTitle('Le leader serviteur')->setPageCount(200);
        $book->setStatus('READING');
        $book->setCurrentPage(50);
        $note = (new BookNote())->setBook($book)->setContent('Une pensée très personnelle');
        $this->em()->persist($book);
        $this->em()->persist($note);
        $this->em()->flush();

        return [$org, $owner, $mentor, $member, $memberUser];
    }

    public function testOffAtStartThenOnlyTheMentorSeesTitlesNeverNotes(): void
    {
        [$org, $owner, $mentor, $member, $memberUser] = $this->setUpOrg();
        $url = sprintf('/organisation/%d/membre/%d/lectures', $org->getId(), $member->getId());

        // Éteint au départ
        $this->client->loginUser($mentor->getUser());
        $this->client->request('GET', $url);
        $this->assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/organisation/'.$org->getId().'/membres');
        $this->assertSelectorTextNotContains('main', 'Ses lectures');

        // Le membre l'allume dans « Ma place »
        $this->client->loginUser($memberUser);
        $this->client->request('GET', '/organisation/'.$org->getId().'/moi');
        $this->assertSelectorExists('input[name=shareReadings]:not([checked])');
        $this->client->request('POST', '/organisation/'.$org->getId().'/moi', ['_csrf_token' => FixedCsrfTokenManager::VALUE, 'shareReadings' => '1']);
        $this->assertResponseRedirects();

        $this->client->loginUser($mentor->getUser());
        $this->client->request('GET', '/organisation/'.$org->getId().'/membres');
        $this->assertSelectorTextContains('main', 'Ses lectures');
        $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#lectures', 'Le leader serviteur');
        $this->assertSelectorTextContains('#lectures', 'page 50 sur 200');
        $this->assertSelectorTextNotContains('main', 'Une pensée très personnelle');

        // Le responsable (qui n'est pas son accompagnateur) ne les voit pas
        $this->client->loginUser($owner);
        $this->client->request('GET', $url);
        $this->assertResponseStatusCodeSame(403);

        // Le membre l'éteint
        $this->client->loginUser($memberUser);
        $this->client->request('POST', '/organisation/'.$org->getId().'/moi', ['_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->client->loginUser($mentor->getUser());
        $this->client->request('GET', $url);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testNoSwitchWithoutMentor(): void
    {
        [$org, , , $member, $memberUser] = $this->setUpOrg();
        $member->setMentor(null);
        $this->em()->flush();
        $this->client->loginUser($memberUser);
        $this->client->request('GET', '/organisation/'.$org->getId().'/moi');
        $this->assertSelectorNotExists('input[name=shareReadings]');
        $this->client->request('POST', '/organisation/'.$org->getId().'/moi', ['_csrf_token' => FixedCsrfTokenManager::VALUE, 'shareReadings' => '1']);
        $this->em()->clear();
        $this->assertFalse($this->em()->find(Membership::class, $member->getId())->isShareReadings());
    }
}
