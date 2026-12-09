<?php

namespace App\Tests\Livres;

use App\Couple\Entity\Couple;
use App\Livres\Entity\Book;
use App\Livres\Service\BookLookup;
use App\Social\Entity\AccountabilityCommitment;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Fiche du livre (10/12/2026) : présentation de l'éditeur, « Compléter depuis les bases de livres » (cases vides
 * seulement), fiche à lire avant le formulaire, et « Ajouter à ma bibliothèque » depuis le conjoint ou la personne
 * accompagnée.
 */
class BookDetailsTest extends WebTestCase
{
    use AccountTestTrait;

    private const TOKEN = FixedCsrfTokenManager::VALUE;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::getContainer()->get('cache.app')->clear();
    }

    private function book(\App\Compte\Entity\User $user, string $title, ?string $author = null, ?string $isbn = null): Book
    {
        $book = (new Book())->setUser($user)->setTitle($title)->setAuthor($author)->setIsbn($isbn);
        $this->em()->persist($book);
        $this->em()->flush();

        return $book;
    }

    public function testOpenLibraryTextLosesLinksAndTrailingNotes(): void
    {
        $text = BookLookup::olText(['type' => '/type/text', 'value' => "Une histoire de désert et d'amitié, racontée simplement ([source][1]).\n\n----------\nAlso contained in:\n[X](https://x)\n\n[1]: https://y"]);
        $this->assertSame('Une histoire de désert et d\'amitié, racontée simplement .', $text);
        $this->assertNull(BookLookup::olText('Trop court'));
        $this->assertNull(BookLookup::olText(['type' => 'x']));
    }

    public function testCompleteFillsOnlyEmptyFieldsAndNeverReplacesWhatWasWritten(): void
    {
        $user = $this->createUser(pro: true);
        $book = $this->book($user, 'The Let Them Theory');
        $book->setPublisher('Mon édition à moi')->setSummary('Mon propre résumé');
        $this->em()->flush();
        $this->client->loginUser($user);

        $this->client->request('POST', '/mes-livres/'.$book->getId().'/completer', ['_csrf_token' => self::TOKEN]);
        $this->assertResponseRedirects('/mes-livres/'.$book->getId().'?onglet=fiche');
        $this->em()->clear();
        $book = $this->em()->find(Book::class, $book->getId());
        $this->assertSame('Mel Robbins', $book->getAuthor());
        $this->assertSame('Mon édition à moi', $book->getPublisher(), 'Ce que la personne a écrit reste');
        $this->assertSame('Mon propre résumé', $book->getSummary());
        $this->assertSame(320, $book->getPageCount());
        $this->assertSame('9781401971373', $book->getIsbn());
        $this->assertStringContainsString('cesser de vouloir tout contrôler', (string) $book->getDescription());

        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'Ajouté :');
        $this->assertSelectorTextContains('#le-livre', 'Présentation de l\'éditeur');
        $this->assertSelectorTextContains('#le-livre', 'cesser de vouloir tout contrôler');
        $this->assertSelectorTextContains('#le-livre', 'Mon résumé');

        // Une seconde fois : rien de nouveau
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/completer', ['_csrf_token' => self::TOKEN]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'Rien de nouveau');
    }

    public function testUnrelatedSearchResultIsNotUsed(): void
    {
        $user = $this->createUser(pro: true);
        $book = $this->book($user, 'Un livre que personne ne connaît');
        $this->client->loginUser($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/completer', ['_csrf_token' => self::TOKEN]);
        $this->em()->clear();
        $book = $this->em()->find(Book::class, $book->getId());
        $this->assertNull($book->getAuthor());
        $this->assertNull($book->getDescription());

        // Le livre d'un autre : introuvable
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/completer', ['_csrf_token' => self::TOKEN]);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testAddingByIsbnBringsThePublisherPresentation(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => 'Le Petit Prince', 'author' => 'Antoine de Saint-Exupéry', 'isbn' => '9782070612758']);
        $book = $this->em()->getRepository(Book::class)->findOneBy(['user' => $user->getId()]);
        $this->assertSame('Un aviateur tombé dans le désert rencontre un petit prince venu d\'une autre planète .', $book->getDescription());
    }

    public function testFicheShowsTheBookBeforeTheForm(): void
    {
        $user = $this->createUser(pro: true);
        $book = $this->book($user, 'Atomic Habits', 'James Clear');
        $book->setLearned('Les petites habitudes comptent.');
        $this->em()->flush();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/mes-livres/'.$book->getId().'?onglet=fiche');
        $this->assertSelectorTextContains('#le-livre dl', 'James Clear');
        $this->assertSelectorTextContains('main', 'Les petites habitudes comptent.');
        $this->assertSelectorTextContains('main', 'Modifier la fiche de fin de lecture');
        $form = $crawler->filter('form[action="/mes-livres/'.$book->getId().'"].lv-form');
        $this->assertSame('edit', $form->attr('x-show'), 'Le formulaire est caché jusqu\'au clic');
        $this->assertCount(1, $crawler->filter('textarea[name="description"]'));
    }

    public function testSpouseOrAccompaniedPersonsBookCanBeAddedToMyLibrary(): void
    {
        $me = $this->createUser(pro: true);
        $spouse = $this->createUser(pro: true);
        $couple = new Couple($spouse, null);
        $couple->join($me, false);
        $this->em()->persist($couple);
        $theirs = $this->book($spouse, 'Le leader serviteur', 'Jean Exemple', '9780000000002');
        $theirs->setPageCount(210)->setDescription('Diriger en servant les autres, d\'après l\'Évangile.')->setCurrentPage(50);
        $theirs->setLearned('Note privée');
        $this->em()->flush();

        // Pas encore partagé : ni bouton, ni copie possible
        $this->client->loginUser($me);
        $this->client->request('POST', '/mes-livres/copier/'.$theirs->getId(), ['_csrf_token' => self::TOKEN]);
        $this->assertResponseStatusCodeSame(404);

        $theirs->setSharedWithCouple(true);
        $this->em()->flush();
        $this->client->request('GET', '/couple/bibliotheque');
        $this->assertSelectorTextContains('main', 'Ajouter à ma bibliothèque');
        $this->client->request('POST', '/mes-livres/copier/'.$theirs->getId(), ['_csrf_token' => self::TOKEN, 'retour' => '/couple/bibliotheque']);
        $this->assertResponseRedirects('/couple/bibliotheque');
        $mine = $this->em()->getRepository(Book::class)->findOneBy(['user' => $me->getId()]);
        $this->assertSame('Le leader serviteur', $mine->getTitle());
        $this->assertSame(210, $mine->getPageCount());
        $this->assertSame('TO_READ', $mine->getStatus());
        $this->assertNull($mine->getCurrentPage());
        $this->assertNull($mine->getLearned(), 'Rien de personnel n\'est copié');
        $this->assertStringContainsString('Évangile', (string) $mine->getDescription());

        // Une seconde fois : pas de doublon
        $this->client->request('POST', '/mes-livres/copier/'.$theirs->getId(), ['_csrf_token' => self::TOKEN]);
        $this->assertCount(1, $this->em()->getRepository(Book::class)->findBy(['user' => $me->getId()]));
        $this->client->request('GET', '/couple/bibliotheque');
        $this->assertSelectorTextContains('main', 'Chez nous deux');
        $this->assertSelectorTextNotContains('main', 'Ajouter à ma bibliothèque');

        // Partenaire de Redevabilité avec un compte, pour ce livre
        $partner = $this->createUser(pro: true);
        $spouse = $this->em()->find(\App\Compte\Entity\User::class, $spouse->getId());
        $partner = $this->em()->find(\App\Compte\Entity\User::class, $partner->getId());
        $c = new AccountabilityCommitment($spouse, 'Paul', (string) $partner->getEmail(), AccountabilityCommitment::TARGET_BOOK, $theirs->getId(), $theirs->getTitle(), null);
        $c->setPartnerUser($partner);
        $c->accept();
        $this->em()->persist($c);
        $this->em()->flush();
        $this->client->loginUser($partner);
        $this->client->request('GET', '/social');
        $this->assertSelectorTextContains('main', 'Ajouter à ma bibliothèque');
        $this->client->request('POST', '/mes-livres/copier/'.$theirs->getId(), ['_csrf_token' => self::TOKEN]);
        $this->assertResponseRedirects();
        $this->assertCount(1, $this->em()->getRepository(Book::class)->findBy(['user' => $partner->getId()]));

        // Quelqu'un d'autre : introuvable
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('POST', '/mes-livres/copier/'.$theirs->getId(), ['_csrf_token' => self::TOKEN]);
        $this->assertResponseStatusCodeSame(404);
    }
}
