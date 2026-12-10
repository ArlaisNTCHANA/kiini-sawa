<?php

namespace App\Tests\Livres;

use App\Compte\Entity\User;
use App\Livres\Entity\Book;
use App\Livres\Entity\BookAction;
use App\Livres\Entity\BookNote;
use App\Livres\Entity\BookReference;
use App\PlanDeVie\Entity\LifeGoal;
use App\PlanDeVie\Entity\PlanDeVie;
use App\Planner\Entity\PlannerTask;
use App\Rituels\Entity\Habit;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\BookApiMock;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Mes livres » sur le site (décision du fondateur, 08/12/2026) : réservé à PRO, accès par le menu du compte,
 * ajout par ISBN ou titre, notes, citations courtes, actions reliées aux six plans, fiche de fin de lecture.
 */
class LivresControllerTest extends WebTestCase
{
    use AccountTestTrait;

    private const TOKEN = FixedCsrfTokenManager::VALUE;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** @return list<Book> */
    private function books(User $user): array
    {
        $this->em()->clear();

        return $this->em()->getRepository(Book::class)->findBy(['user' => $user->getId()], ['id' => 'ASC']);
    }

    private function addBook(User $user, string $title = 'Le leader serviteur'): Book
    {
        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => $title, 'author' => 'Jean Exemple']);
        $this->assertResponseRedirects();
        $books = $this->books($user);

        return end($books);
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/mes-livres');
        $this->assertResponseRedirects('/login');
    }

    public function testFreeUserIsSentToSubscription(): void
    {
        $this->client->loginUser($this->createUser());
        $this->client->request('GET', '/mes-livres');
        $this->assertResponseRedirects();
        $this->assertStringContainsString('/abonnement', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAccountMenuLinksToMyBooks(): void
    {
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('GET', '/mes-livres');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Ma bibliothèque');
        $this->assertSelectorTextContains('main', 'Votre bibliothèque est vide');
        // Menu du compte (ordinateur) et menu du téléphone
        $this->assertGreaterThanOrEqual(2, $this->client->getCrawler()->filter('a[href="/mes-livres"]')->count());
    }

    public function testAddByIsbnUsesOpenLibraryOnceThenTheKeptCard(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $this->em()->createQuery('DELETE FROM '.BookReference::class.' r WHERE r.isbn IN (:i)')->setParameter('i', ['9782070612758', '9780000000002', '9791000000008'])->execute();

        BookApiMock::$requests = 0;
        $this->client->request('GET', '/mes-livres/ajouter', ['q' => '978-2-07-061275-8']);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Livre trouvé');
        $this->assertSelectorTextContains('main', 'Le Petit Prince');
        $this->assertSelectorTextContains('main', 'Antoine de Saint-Exupéry');
        $this->assertSame(2, BookApiMock::$requests, 'Une demande pour la fiche, une pour la couverture');

        // Le même numéro une seconde fois : la fiche gardée suffit
        $this->client->request('GET', '/mes-livres/ajouter', ['q' => '9782070612758']);
        $this->assertSame(2, BookApiMock::$requests);

        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => 'Le Petit Prince', 'author' => 'Antoine de Saint-Exupéry', 'isbn' => '9782070612758', 'publisher' => 'Gallimard', 'year' => '2007']);
        $book = $this->books($user)[0];
        $this->assertSame('Le Petit Prince', $book->getTitle());
        $this->assertSame('9782070612758', $book->getIsbn());
        $this->assertSame(2007, $book->getYear());
        $this->assertNotNull($book->getCover(), 'La couverture vient de la fiche gardée');
        $this->assertSame('TO_READ', $book->getStatus());

        $this->client->request('GET', '/mes-livres/couverture/'.$book->getCover());
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'image/png');
    }

    public function testIsbnFallsBackToGoogleBooksThenToManualEntry(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $this->em()->createQuery('DELETE FROM '.BookReference::class.' r WHERE r.isbn IN (:i)')->setParameter('i', ['9780000000002', '9791000000008'])->execute();

        $this->client->request('GET', '/mes-livres/ajouter', ['q' => '9780000000002']);
        $this->assertSelectorTextContains('main', 'Le leader serviteur : Diriger en servant');
        $this->assertSelectorTextContains('main', 'Jean Exemple');

        $this->client->request('GET', '/mes-livres/ajouter', ['q' => '9791000000008']);
        $this->assertSelectorTextContains('main', 'n\'est connu d\'aucune base ouverte');
        $this->assertSame('9791000000008', $this->client->getCrawler()->filter('#lv-isbn')->attr('value'));
    }

    public function testSearchByTitleProposesResults(): void
    {
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('GET', '/mes-livres/ajouter', ['q' => 'petit prince']);
        $this->assertResponseIsSuccessful();
        $this->assertSame(2, $this->client->getCrawler()->filter('.lv-result')->count());
        $this->assertSelectorTextContains('main', 'Le Petit Prince (édition illustrée)');
    }

    /** 09/12/2026 : un livre choisi dans les résultats prend l'éditeur de la fiche de son ISBN ; une saisie à la main garde le sien. */
    public function testChosenResultTakesThePublisherOfItsIsbn(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $books = $em->getRepository(\App\Livres\Entity\Book::class);

        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => 'Le Petit Prince', 'isbn' => '9782070612758', 'publisher' => 'ΔΙΟΠΤΡΑ', 'choisi' => '1']);
        $this->assertSame('Gallimard', $books->findOneBy(['user' => $user, 'title' => 'Le Petit Prince'])->getPublisher());

        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => 'Mon édition', 'isbn' => '9782070408504', 'publisher' => 'Folio']);
        $this->assertSame('Folio', $books->findOneBy(['user' => $user, 'title' => 'Mon édition'])->getPublisher());
    }

    /** 09/12/2026 : « The Let Them Theory » introuvable en ligne ; Open Library est demandé en premier. */
    public function testSearchAsksOpenLibraryFirst(): void
    {
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('GET', '/mes-livres/ajouter', ['q' => 'The Let Them Theory']);
        $this->assertResponseIsSuccessful();
        $this->assertSame(1, $this->client->getCrawler()->filter('.lv-result')->count());
        $this->assertSelectorTextContains('.lv-result', 'Mel Robbins');
        $this->assertSelectorTextContains('.lv-result', 'Hay House LLC', 'Éditeur en lettres latines de préférence');
    }

    public function testInvalidIsbnAndEmptyTitleAreRefused(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => '', 'author' => 'X']);
        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => 'Un livre', 'isbn' => '12345']);
        $this->assertSame([], $this->books($user));
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'n\'est pas valide');
    }

    public function testNotesQuotesAndTheQuoteLengthLimit(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->addBook($user);

        $this->client->request('POST', '/mes-livres/'.$book->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => 'NOTE', 'content' => 'Servir avant de diriger.', 'page' => '12', 'bibleRef' => 'Marc 10:45']);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => 'QUOTE', 'content' => 'Le plus grand parmi vous sera votre serviteur.', 'page' => '42', 'comment' => 'Cela me rappelle mon équipe.']);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => 'QUOTE', 'content' => str_repeat('Une page entière recopiée. ', 60)]);

        $book = $this->books($user)[0];
        $this->assertCount(1, $book->getPlainNotes());
        $this->assertCount(1, $book->getQuotes(), 'La citation trop longue est refusée (droit d\'auteur)');
        $this->assertSame('READING', $book->getStatus(), 'Prendre des notes, c\'est être en train de lire');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'Une citation, c\'est un passage court');

        $this->client->request('GET', '/mes-livres/'.$book->getId().'?onglet=citations');
        $this->assertSelectorTextContains('main', 'Le plus grand parmi vous sera votre serviteur.');
        $this->assertSelectorTextContains('main', 'p. 42');
    }

    public function testActionsBecomeRitualOrAgendaTaskAndShowOnThePlanPage(): void
    {
        $user = $this->createUser(pro: true);
        $plan = (new PlanDeVie())->setUser($user);
        $goal = (new LifeGoal())->setTitle('Diriger mon équipe avec humilité');
        $plan->addLifeGoal($goal);
        $this->em()->persist($plan);
        $this->em()->flush();
        $this->client->loginUser($user);
        $book = $this->addBook($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => 'QUOTE', 'content' => 'Servir d\'abord.', 'page' => '42']);
        $quoteId = $this->books($user)[0]->getQuotes()[0]->getId();

        // 1. Un rituel relié à un objectif du Plan de Vie, à partir de la citation
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/actions', [
            '_csrf_token' => self::TOKEN, 'title' => 'Demander chaque lundi à mon équipe comment l\'aider', 'plan' => 'VIE',
            'goal_VIE' => 'GOAL:'.$goal->getId(), 'form' => 'RITUEL', 'frequency' => 'WEEKLY', 'sourceId' => (string) $quoteId,
        ]);
        // 2. Une tâche de l'Agenda (Plan de Transmission)
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/actions', [
            '_csrf_token' => self::TOKEN, 'title' => 'Offrir ce livre à Paul', 'plan' => 'TRANSMISSION', 'form' => 'AGENDA', 'date' => '2026-12-20',
        ]);
        // 3. Une simple action à faire (Plan d'Intendance) ; un objectif d'un autre compte est ignoré
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/actions', [
            '_csrf_token' => self::TOKEN, 'title' => 'Ranger mon bureau', 'plan' => 'INTENDANCE', 'goal_INTENDANCE' => 'STEWARD:999999', 'form' => 'A_FAIRE',
        ]);
        // Refusées : sans plan, sans titre
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/actions', ['_csrf_token' => self::TOKEN, 'title' => 'Sans plan', 'plan' => '']);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/actions', ['_csrf_token' => self::TOKEN, 'title' => '', 'plan' => 'VIE']);

        $actions = $this->em()->getRepository(BookAction::class)->findBy(['book' => $book->getId()], ['id' => 'ASC']);
        $this->assertCount(3, $actions);
        [$ritual, $task, $todo] = $actions;

        $this->assertSame('RITUEL', $ritual->getForm());
        $this->assertSame('Diriger mon équipe avec humilité', $ritual->getGoalLabel());
        $this->assertSame($quoteId, $ritual->getSource()?->getId());
        $habit = $this->em()->find(Habit::class, $ritual->getHabit()->getId());
        $this->assertSame($goal->getId(), $habit->getLifeGoal()?->getId(), 'Le rituel est relié au même objectif');
        $this->assertSame('WEEKLY', $habit->getFrequency()->value);

        $this->assertSame('AGENDA', $task->getForm());
        $plannerTask = $this->em()->find(PlannerTask::class, $task->getPlannerTask()->getId());
        $this->assertSame('2026-12-20', $plannerTask->getDate()->format('Y-m-d'));
        $this->assertSame('Inspiré par : Le leader serviteur', $plannerTask->getDescription());

        $this->assertSame('A_FAIRE', $todo->getForm());
        $this->assertNull($todo->getGoalLink());

        // « Tirées de mes lectures » sur la page du Plan de Vie et du Plan d'Intendance
        $this->client->request('GET', '/plan-de-vie');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('[data-livres-plan="VIE"]', 'Demander chaque lundi à mon équipe comment l\'aider');
        $this->assertSelectorTextContains('[data-livres-plan="VIE"]', 'Inspiré par : Le leader serviteur, p. 42');
        $this->client->request('GET', '/plan-d-intendance');
        $this->assertSelectorTextContains('[data-livres-plan="INTENDANCE"]', 'Ranger mon bureau');

        // Cocher depuis la page du plan ramène à la page du plan
        $this->client->request('POST', '/mes-livres/actions/'.$todo->getId().'/fait', ['_csrf_token' => self::TOKEN, 'retour_plan' => 'INTENDANCE']);
        $this->assertResponseRedirects('/plan-d-intendance#mes-lectures');
        $this->em()->clear();
        $this->assertTrue($this->em()->find(BookAction::class, $todo->getId())->isDone());

        // Supprimer le livre garde le rituel et la tâche
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/supprimer', ['_csrf_token' => self::TOKEN]);
        $this->assertSame([], $this->books($user));
        $this->assertNotNull($this->em()->find(Habit::class, $habit->getId()));
        $this->assertNotNull($this->em()->find(PlannerTask::class, $plannerTask->getId()));
    }

    public function testFinishingABookOpensTheEndOfReadingCardWithItsThreeQuestions(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->addBook($user);

        $this->client->request('POST', '/mes-livres/'.$book->getId(), ['_csrf_token' => self::TOKEN, 'status' => 'READ']);
        $this->assertResponseRedirects('/mes-livres/'.$book->getId().'?onglet=fiche#fin-de-lecture');
        $this->client->followRedirect();
        foreach (['Qu\'est-ce que ce livre m\'a appris ?', 'Qu\'est-ce que je vais faire ?', 'À qui vais-je le transmettre ?'] as $question) {
            $this->assertSelectorTextContains('#fin-de-lecture', $question);
        }

        $this->client->request('POST', '/mes-livres/'.$book->getId(), [
            '_csrf_token' => self::TOKEN, 'onglet' => 'fiche', 'title' => 'Le leader serviteur', 'learned' => 'Servir avant de diriger.',
            'willDo' => 'Écouter avant de décider.', 'passOn' => 'À Paul, mon fils.', 'rating' => '5', 'tags' => 'Leadership, Famille, leadership',
        ]);
        $book = $this->books($user)[0];
        $this->assertSame('READ', $book->getStatus());
        $this->assertNotNull($book->getFinishedAt());
        $this->assertSame('Servir avant de diriger.', $book->getLearned());
        $this->assertSame('À Paul, mon fils.', $book->getPassOn());
        $this->assertSame(5, $book->getRating());
        $this->assertSame(['Famille', 'Leadership'], array_map(fn ($t) => $t->getName(), $book->getTags()->toArray()), 'Étiquettes sans doublon');

        // Filtre par étiquette
        $tagId = $book->getTags()->first()->getId();
        $this->client->request('GET', '/mes-livres', ['etiquette' => $tagId]);
        $this->assertSame(1, $this->client->getCrawler()->filter('.lv-book')->count());
    }

    public function testBooksArePrivate(): void
    {
        $owner = $this->createUser(pro: true);
        $this->client->loginUser($owner);
        $book = $this->addBook($owner);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => 'NOTE', 'content' => 'Secret']);
        $noteId = $this->books($owner)[0]->getNotes()->first()->getId();

        $other = $this->createUser(pro: true);
        $this->client->loginUser($other);
        $this->client->request('GET', '/mes-livres/'.$book->getId());
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/mes-livres/notes/'.$noteId.'/supprimer', ['_csrf_token' => self::TOKEN]);
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/supprimer', ['_csrf_token' => self::TOKEN]);
        $this->assertResponseStatusCodeSame(404);
        $this->assertCount(1, $this->books($owner));
        $this->assertNotNull($this->em()->find(BookNote::class, $noteId));
    }

    public function testExpiredFormChangesNothing(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => 'faux', 'title' => 'Un livre']);
        $this->assertSame([], $this->books($user));
    }

    public function testDeletingTheAccountDeletesTheLibrary(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->addBook($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId(), ['_csrf_token' => self::TOKEN, 'tags' => 'Foi']);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/actions', ['_csrf_token' => self::TOKEN, 'title' => 'Prier', 'plan' => 'CROISSANCE', 'form' => 'RITUEL']);
        $id = $user->getId();

        static::getContainer()->get(\App\Compte\Service\AccountDeleter::class)->delete($this->em()->find(User::class, $id));
        $conn = $this->em()->getConnection();
        foreach (['book' => 'user_id', 'book_tag' => 'user_id'] as $table => $column) {
            $this->assertSame(0, (int) $conn->fetchOne("SELECT COUNT(*) FROM $table WHERE $column = ?", [$id]));
        }
        $this->assertSame(0, (int) $conn->fetchOne('SELECT COUNT(*) FROM book_action WHERE book_id = ?', [$book->getId()]));
    }

    /** BnF (10/12/2026) + aperçu ISBN en direct (/mes-livres/apercu-isbn/{isbn}) + détection de doublon. */
    public function testBnfFallbackAndLiveIsbnPreview(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $this->em()->createQuery('DELETE FROM '.BookReference::class.' r WHERE r.isbn = :i')->setParameter('i', '9782863145005')->execute();

        // Aperçu JSON en direct via BnF
        $this->client->request('GET', '/mes-livres/apercu-isbn/9782863145005');
        $this->assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $this->assertTrue($data['found']);
        $this->assertFalse($data['duplicate']);
        $this->assertSame('Bâtir sur le roc', $data['title']);
        $this->assertSame('Marc Exemple', $data['author']);
        $this->assertSame(240, $data['pages']);

        // Ajout du livre puis nouvel aperçu : détecté comme doublon + badge « Déjà là » dans la recherche
        $this->client->request('POST', '/mes-livres/ajouter', [
            '_csrf_token' => self::TOKEN, 'title' => 'Bâtir sur le roc', 'author' => 'Marc Exemple', 'isbn' => '9782863145005', 'status' => 'READING',
        ]);
        $this->client->request('GET', '/mes-livres/apercu-isbn/9782863145005');
        $dup = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $this->assertTrue($dup['found']);
        $this->assertTrue($dup['duplicate']);
        $this->assertNotNull($dup['bookId']);

        $this->client->request('GET', '/mes-livres/ajouter', ['q' => '9782863145005']);
        $this->assertSelectorTextContains('main', 'Déjà là');
    }
}
