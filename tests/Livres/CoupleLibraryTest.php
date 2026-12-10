<?php

namespace App\Tests\Livres;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Livres\Entity\Book;
use App\Notification\Entity\Notification;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Notre bibliothèque » (lot C, 10/12/2026) : chaque conjoint montre toute sa bibliothèque ou non (éteint au départ),
 * un même livre n'apparaît qu'une fois avec ses exemplaires, « À lire ensemble », jamais les notes.
 */
class CoupleLibraryTest extends WebTestCase
{
    use AccountTestTrait;

    private const TOKEN = FixedCsrfTokenManager::VALUE;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** @return array{User, User} */
    private function couple(bool $spousePro = true): array
    {
        $me = $this->createUser(pro: true);
        $spouse = $this->createUser(pro: $spousePro);
        $couple = new Couple($me, null);
        $couple->join($spouse, false);
        $this->em()->persist($couple);
        $this->em()->flush();

        return [$me, $spouse];
    }

    private function book(User $user, string $title, string $author = 'Jean Exemple', array $extra = []): Book
    {
        $this->client->loginUser($user);
        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => $title, 'author' => $author] + $extra);
        $this->assertResponseRedirects();
        $this->em()->clear();

        return $this->em()->getRepository(Book::class)->findBy(['user' => $user->getId()], ['id' => 'DESC'])[0];
    }

    public function testTheWholeLibraryIsShownOnlyOnceChosenAndNeverTheNotes(): void
    {
        [$me, $spouse] = $this->couple();
        $mine = $this->book($me, 'Le leader serviteur');
        $this->client->request('POST', '/mes-livres/'.$mine->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => 'NOTE', 'content' => 'Une pensée très personnelle.']);
        $this->client->request('POST', '/mes-livres/'.$mine->getId(), ['_csrf_token' => self::TOKEN, 'lentTo' => 'Paul']);
        $this->book($me, 'Un livre partagé seul');
        $shared = $this->em()->getRepository(Book::class)->findOneBy(['user' => $me->getId(), 'title' => 'Un livre partagé seul']);
        $this->client->request('POST', '/mes-livres/'.$shared->getId().'/partage-couple', ['_csrf_token' => self::TOKEN, 'share' => '1']);

        // Éteint au départ : le conjoint ne voit que le livre partagé un par un
        $this->client->loginUser($spouse);
        $this->client->request('GET', '/couple/bibliotheque');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#livres', 'Un livre partagé seul');
        $this->assertSelectorTextNotContains('#livres', 'Le leader serviteur');
        $this->assertSelectorTextContains('#partage', 'ne vous montre que les livres partagés un par un');

        // Je montre toute ma bibliothèque : le conjoint est prévenu dans l'application, une fois
        $this->client->loginUser($me);
        $this->client->request('GET', '/couple/bibliotheque');
        $this->assertSelectorTextContains('#partage', 'Montrer toute ma bibliothèque');
        $this->client->request('POST', '/couple/bibliotheque/partage', ['_csrf_token' => self::TOKEN, 'share' => '1']);
        $this->assertResponseRedirects('/couple/bibliotheque');
        $this->client->request('POST', '/couple/bibliotheque/partage', ['_csrf_token' => self::TOKEN, 'share' => '0']);
        $this->client->request('POST', '/couple/bibliotheque/partage', ['_csrf_token' => self::TOKEN, 'share' => '1']);
        $this->assertCount(1, $this->em()->getRepository(Notification::class)->findBy(['user' => $spouse->getId(), 'actionUrl' => '/couple/bibliotheque']));

        $this->client->loginUser($spouse);
        $this->client->request('GET', '/couple/bibliotheque');
        $this->assertSelectorTextContains('#livres', 'Le leader serviteur');
        $this->assertSelectorTextContains('#livres', 'prêté à Paul');
        $this->assertSelectorTextContains('#partage', 'vous montre toute sa bibliothèque');
        $this->assertStringNotContainsString('Une pensée très personnelle.', (string) $this->client->getResponse()->getContent());
        // Le conjoint voit le livre, mais n'ouvre pas sa fiche
        $this->client->request('GET', '/mes-livres/'.$mine->getId());
        $this->assertResponseStatusCodeSame(404);

        // Je ne la montre plus : seul le livre partagé un par un reste
        $this->client->loginUser($me);
        $this->client->request('POST', '/couple/bibliotheque/partage', ['_csrf_token' => self::TOKEN, 'share' => '0']);
        $this->client->loginUser($spouse);
        $this->client->request('GET', '/couple/bibliotheque');
        $this->assertSelectorTextNotContains('#livres', 'Le leader serviteur');
        $this->assertSelectorTextContains('#livres', 'Un livre partagé seul');
    }

    public function testTheSameBookAtHomeTwiceIsShownOnceAndCanBeReadTogether(): void
    {
        [$me, $spouse] = $this->couple();
        // Le mien trouvé par son ISBN, le sien saisi à la main : c'est le même livre
        $mine = $this->book($me, 'Le Pèlerin', 'John Bunyan', ['isbn' => '9782070360024']);
        $theirs = $this->book($spouse, 'le pelerin', 'John BUNYAN');
        $this->assertNotNull($mine->getIsbn());
        $this->assertNull($theirs->getIsbn());
        $other = $this->book($spouse, 'Un livre caché');
        // Même titre, autre auteur : un autre livre
        $this->book($spouse, 'Le Pèlerin', 'Paulo Coelho');
        $this->client->loginUser($spouse);
        $this->client->request('POST', '/couple/bibliotheque/partage', ['_csrf_token' => self::TOKEN, 'share' => '1']);

        $this->client->loginUser($me);
        $crawler = $this->client->request('GET', '/couple/bibliotheque');
        $this->assertCount(3, $crawler->filter('#livres .nb-book'), 'Le Pèlerin de Bunyan une seule fois, celui de Coelho, l\'autre livre');
        $this->assertSelectorTextContains('#livres', 'Chez nous deux');
        $crawler = $this->client->request('GET', '/couple/bibliotheque?voir=deux');
        $this->assertCount(1, $crawler->filter('#livres .nb-book'));

        // À lire ensemble : proposé d'abord (10/12/2026), puis accepté ; marqué sur les deux exemplaires, retiré de même
        $this->client->request('POST', '/couple/bibliotheque/ensemble/'.$theirs->getId(), ['_csrf_token' => self::TOKEN]);
        $this->assertResponseRedirects('/couple/bibliotheque');
        $this->em()->clear();
        $this->assertFalse($this->em()->find(Book::class, $mine->getId())->isTogether(), 'Rien n\'est marqué avant l\'accord du conjoint');
        $proposal = $this->em()->getRepository(\App\Couple\Entity\CoupleProposal::class)->findOneBy(['code' => (string) $theirs->getId()]);
        $this->client->loginUser($spouse);
        $this->client->request('POST', '/couple/propositions/'.$proposal->getId().'/accepter', ['_csrf_token' => self::TOKEN]);
        $this->assertResponseRedirects('/couple/bibliotheque#ensemble');
        $this->client->loginUser($me);
        $this->em()->clear();
        $this->assertTrue($this->em()->find(Book::class, $mine->getId())->isTogether());
        $this->assertTrue($this->em()->find(Book::class, $theirs->getId())->isTogether());
        $this->client->request('GET', '/couple/bibliotheque');
        $this->assertSelectorTextContains('#ensemble', 'Le Pèlerin');
        $this->client->request('POST', '/couple/bibliotheque/ensemble/'.$mine->getId(), ['_csrf_token' => self::TOKEN, 'retirer' => '1']);
        $this->em()->clear();
        $this->assertFalse($this->em()->find(Book::class, $theirs->getId())->isTogether());

        // Un livre que je ne vois pas (le conjoint ne montre plus sa bibliothèque) : introuvable
        $this->client->loginUser($spouse);
        $this->client->request('POST', '/couple/bibliotheque/partage', ['_csrf_token' => self::TOKEN, 'share' => '0']);
        $this->client->loginUser($me);
        $this->client->request('POST', '/couple/bibliotheque/ensemble/'.$other->getId(), ['_csrf_token' => self::TOKEN]);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testOnlyACoupleOfTwoProMembersHasTheLibrary(): void
    {
        [$me] = $this->couple(spousePro: false);
        $this->client->loginUser($me);
        $this->client->request('GET', '/couple/bibliotheque');
        $this->assertResponseRedirects('/couple');

        // Sans couple non plus
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('GET', '/couple/bibliotheque');
        $this->assertResponseRedirects('/couple');
        $this->client->request('GET', '/mes-livres');
        $this->assertSelectorNotExists('a[href="/couple/bibliotheque"]');
    }

    public function testMyLibraryAndTheSalonLeadToOurLibrary(): void
    {
        [$me] = $this->couple();
        $this->client->loginUser($me);
        $this->client->request('GET', '/mes-livres');
        $this->assertSelectorExists('a[href="/couple/bibliotheque"]');
        $this->client->request('GET', '/couple/salon');
        $this->assertSelectorExists('#nous-lisons a[href="/couple/bibliotheque"]');
    }
}
