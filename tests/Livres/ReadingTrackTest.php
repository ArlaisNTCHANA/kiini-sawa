<?php

namespace App\Tests\Livres;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Livres\Entity\Book;
use App\Notification\Entity\Notification;
use App\Social\Entity\AccountabilityCommitment;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Mes livres », Lots 1 et 2 (09/12/2026) : suivi de lecture (page, pourcentage, étagères), rituel « Lire chaque
 * jour », partage avec le conjoint (« Nous lisons ») et avec un Partenaire de Redevabilité. Les notes seulement si
 * la personne le choisit, livre par livre.
 */
class ReadingTrackTest extends WebTestCase
{
    use AccountTestTrait;

    private const TOKEN = FixedCsrfTokenManager::VALUE;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function book(User $user, string $title = 'Le leader serviteur', ?int $pages = 300): Book
    {
        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => $title, 'author' => 'Jean Exemple', 'pageCount' => (string) $pages]);
        $this->assertResponseRedirects();
        $this->em()->clear();
        $books = $this->em()->getRepository(Book::class)->findBy(['user' => $user->getId()], ['id' => 'DESC']);

        return $books[0];
    }

    private function reload(Book $book): Book
    {
        $this->em()->clear();

        return $this->em()->find(Book::class, $book->getId());
    }

    public function testRecordingAPageStartsTheBookAndShowsTheProgress(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user);
        $this->assertSame(300, $book->getPageCount());
        $this->assertSame('TO_READ', $book->getStatus());

        $this->client->request('POST', '/mes-livres/'.$book->getId().'/page', ['_csrf_token' => self::TOKEN, 'currentPage' => '120']);
        $book = $this->reload($book);
        $this->assertSame(120, $book->getCurrentPage());
        $this->assertSame(40, $book->getProgressPercent());
        $this->assertSame('READING', $book->getStatus(), 'Noter sa page, c\'est être en train de lire');
        $this->assertNotNull($book->getProgressAt());

        $this->client->request('GET', '/mes-livres');
        $this->assertSelectorTextContains('#lv-shelf-reading', 'En cours');
        $this->assertSelectorTextContains('main', 'Page 120 sur 300 · 40 %');

        // Une page au-delà du livre est refusée, rien ne change
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/page', ['_csrf_token' => self::TOKEN, 'currentPage' => '450']);
        $this->assertSame(120, $this->reload($book)->getCurrentPage());

        // Le pied de page « Noter » reprend la page en cours
        $this->client->request('GET', '/mes-livres/'.$book->getId().'?onglet=notes');
        $this->assertSelectorExists('#lv-note-page[value="120"]');
        $this->assertSelectorExists('#lv-quick-page[value="120"]', 'Le bouton « Écrire une note » en haut reprend aussi la page');
        $this->assertSelectorTextContains('#noter', 'Écrire une note');
        $this->client->request('GET', '/mes-livres/'.$book->getId().'?onglet=fiche');
        $this->assertSelectorExists('#statut button.lv-status.is-active[value="READING"]');

        // Fini : 100 %
        $this->client->request('POST', '/mes-livres/'.$book->getId(), ['_csrf_token' => self::TOKEN, 'status' => 'READ']);
        $book = $this->reload($book);
        $this->assertSame(100, $book->getProgressPercent());
        $this->assertSame(300, $book->getCurrentPage());
    }

    public function testPageCountCanBeTypedWhenUnknown(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user, 'Sans nombre de pages', null);
        $this->assertNull($book->getPageCount());
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/page', ['_csrf_token' => self::TOKEN, 'currentPage' => '50', 'pageCount' => '200']);
        $book = $this->reload($book);
        $this->assertSame(200, $book->getPageCount());
        $this->assertSame(25, $book->getProgressPercent());
    }

    public function testReadEveryDayCreatesOneRitualLinkedToTheBook(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/rituel', ['_csrf_token' => self::TOKEN, 'minutes' => '15']);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/rituel', ['_csrf_token' => self::TOKEN, 'minutes' => '30']);
        $book = $this->reload($book);
        $this->assertNotNull($book->getReadingHabit());
        $this->assertSame('Lire « Le leader serviteur » (15 min)', $book->getReadingHabit()->getTitle());
        $this->assertCount(1, $this->em()->getRepository(\App\Rituels\Entity\Habit::class)->findBy(['user' => $user->getId()]), 'Un seul rituel, même en cliquant deux fois');
    }

    public function testSharedBookIsSeenByTheSpouseWithoutNotesAndTheSpouseIsToldOfTheStart(): void
    {
        $user = $this->createUser(pro: true);
        $spouse = $this->createUser(pro: true);
        $couple = new Couple($user, null);
        $couple->join($spouse, false);
        $this->em()->persist($couple);
        $this->em()->flush();

        $this->client->loginUser($user);
        $book = $this->book($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => 'NOTE', 'content' => 'Une pensée très personnelle.']);
        // Note prise avant le partage : le livre est passé « en cours » sans prévenir personne
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/partage-couple', ['_csrf_token' => self::TOKEN, 'share' => '1']);
        $this->assertTrue($this->reload($book)->isSharedWithCouple());
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/page', ['_csrf_token' => self::TOKEN, 'currentPage' => '60']);

        $this->client->loginUser($spouse);
        $this->client->request('GET', '/couple/salon');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#nous-lisons', 'Le leader serviteur');
        $this->assertSelectorTextContains('#nous-lisons', 'page 60 sur 300');
        $this->assertSelectorTextNotContains('#nous-lisons', 'Une pensée très personnelle.');

        // Fini : un mot au conjoint, une seule fois
        $this->client->loginUser($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId(), ['_csrf_token' => self::TOKEN, 'status' => 'READ']);
        $this->client->request('POST', '/mes-livres/'.$book->getId(), ['_csrf_token' => self::TOKEN, 'status' => 'READING']);
        $this->client->request('POST', '/mes-livres/'.$book->getId(), ['_csrf_token' => self::TOKEN, 'status' => 'READ']);
        $notes = $this->em()->getRepository(Notification::class)->findBy(['user' => $spouse->getId()]);
        $this->assertCount(1, array_filter($notes, fn (Notification $n) => str_contains((string) $n->getTitle(), 'a fini un livre')));

        // Plus partagé : le conjoint ne le voit plus
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/partage-couple', ['_csrf_token' => self::TOKEN, 'share' => '0']);
        $this->client->loginUser($spouse);
        $this->client->request('GET', '/couple/salon');
        $this->assertSelectorTextNotContains('#nous-lisons', 'Le leader serviteur');
    }

    public function testBookCanBeEntrustedToAnAccountabilityPartnerWhoSeesTheProgress(): void
    {
        $user = $this->createUser(pro: true);
        $partner = $this->createUser();
        $this->client->loginUser($user);
        $book = $this->book($user);

        $this->client->request('GET', '/social/redevabilite/nouveau?cible=BOOK:'.$book->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('option[value="BOOK:'.$book->getId().'"][selected]');

        $user = $this->em()->find(User::class, $user->getId());
        $partner = $this->em()->find(User::class, $partner->getId());
        $c = new AccountabilityCommitment($user, 'Paul', (string) $partner->getEmail(), AccountabilityCommitment::TARGET_BOOK, $book->getId(), (string) $book->getTitle(), null);
        $c->setAlerts(null, 10, 7);
        $c->setPartnerUser($partner);
        $c->accept();
        $this->em()->persist($c);
        $this->em()->flush();
        $this->assertSame(10, $c->getAlertGoalDays(), 'Alerte « le livre n\'avance pas » gardée pour un livre');

        $this->client->request('POST', '/mes-livres/'.$book->getId().'/page', ['_csrf_token' => self::TOKEN, 'currentPage' => '90']);
        $notes = $this->em()->getRepository(Notification::class)->findBy(['user' => $partner->getId()]);
        $this->assertCount(1, array_filter($notes, fn (Notification $n) => str_contains((string) $n->getTitle(), 'commence un livre')));

        $this->client->request('GET', '/redevabilite/'.$c->getPartnerToken());
        $this->assertSelectorTextContains('main', 'page 90 sur 300');

        $service = static::getContainer()->get(\App\Social\Service\AccountabilityService::class);
        $this->assertTrue($service->targetExists($this->em()->find(AccountabilityCommitment::class, $c->getId())));
    }

    public function testNotesAreShownToTheSpouseOnlyWhenChosen(): void
    {
        $user = $this->createUser(pro: true);
        $spouse = $this->createUser(pro: true);
        $couple = new Couple($user, null);
        $couple->join($spouse, false);
        $this->em()->persist($couple);
        $this->em()->flush();

        $this->client->loginUser($user);
        $book = $this->book($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => 'QUOTE', 'content' => 'Servir, c\'est régner.', 'page' => '12']);
        // Pas encore partagé : refusé
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/partage-notes', ['_csrf_token' => self::TOKEN, 'pour' => 'couple', 'share' => '1']);
        $this->assertFalse($this->reload($book)->isNotesForCouple());

        $this->client->request('POST', '/mes-livres/'.$book->getId().'/partage-couple', ['_csrf_token' => self::TOKEN, 'share' => '1']);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/partage-notes', ['_csrf_token' => self::TOKEN, 'pour' => 'couple', 'share' => '1']);
        $this->assertTrue($this->reload($book)->isNotesForCouple());

        $this->client->loginUser($spouse);
        $this->client->request('GET', '/couple/salon');
        $this->assertSelectorTextContains('#nous-lisons .lv-snotes', 'Servir, c\'est régner.');
        $this->assertSelectorTextContains('#nous-lisons .lv-snotes', 'p. 12');
        // Le conjoint lit, mais ne peut rien modifier
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => 'NOTE', 'content' => 'Intrusion']);
        $this->assertCount(1, $this->reload($book)->getNotes());

        // Ne plus partager le livre retire aussi les notes ; un nouveau partage repart sans elles
        $this->client->loginUser($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/partage-couple', ['_csrf_token' => self::TOKEN, 'share' => '0']);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/partage-couple', ['_csrf_token' => self::TOKEN, 'share' => '1']);
        $this->assertFalse($this->reload($book)->isNotesForCouple());
        $this->client->loginUser($spouse);
        $this->client->request('GET', '/couple/salon');
        $this->assertSelectorNotExists('#nous-lisons .lv-snotes');
    }

    public function testNotesAreShownToTheAccountabilityPartnerOnlyWhenChosen(): void
    {
        $user = $this->createUser(pro: true);
        $partner = $this->createUser();
        $this->client->loginUser($user);
        $book = $this->book($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => 'NOTE', 'content' => 'Je veux apprendre à écouter.']);

        $user = $this->em()->find(User::class, $user->getId());
        $partner = $this->em()->find(User::class, $partner->getId());
        $c = new AccountabilityCommitment($user, 'Paul', (string) $partner->getEmail(), AccountabilityCommitment::TARGET_BOOK, $book->getId(), (string) $book->getTitle(), null);
        $c->setPartnerUser($partner);
        $c->accept();
        $this->em()->persist($c);
        $this->em()->flush();

        $this->client->request('GET', '/redevabilite/'.$c->getPartnerToken());
        $this->assertSelectorTextNotContains('main', 'Je veux apprendre à écouter.');

        $this->client->request('POST', '/mes-livres/'.$book->getId().'/partage-notes', ['_csrf_token' => self::TOKEN, 'pour' => 'partenaire', 'share' => '1']);
        $this->assertTrue($this->reload($book)->isNotesForPartner());
        $this->client->request('GET', '/mes-livres/'.$book->getId());
        $this->assertSelectorTextContains('#partage', 'Garder mes notes pour moi');

        $this->client->request('GET', '/redevabilite/'.$c->getPartnerToken());
        $this->assertSelectorTextContains('main .lv-snotes', 'Je veux apprendre à écouter.');
        $this->client->loginUser($partner);
        $this->client->request('GET', '/social');
        $this->assertSelectorTextContains('main', 'Je veux apprendre à écouter.');

        $this->client->loginUser($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/partage-notes', ['_csrf_token' => self::TOKEN, 'pour' => 'partenaire', 'share' => '0']);
        $this->client->request('GET', '/redevabilite/'.$c->getPartnerToken());
        $this->assertSelectorNotExists('main .lv-snotes');
    }

    public function testSearchResultsShowPagesAndCover(): void
    {
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('GET', '/mes-livres/ajouter', ['q' => 'let them theory']);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.lv-result', '320 pages');
        $src = $this->client->getCrawler()->filter('img.lv-result__cover')->attr('src');
        $this->assertSame('/mes-livres/apercu/14820271', $src);
        $this->assertSelectorExists('input[name="pageCount"][value="320"]');

        // La vignette est copiée sur notre serveur et servie aux membres
        $this->client->request('GET', $src);
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'image/png');
    }
}
