<?php

namespace App\Livres\Service;

use App\Livres\Entity\Book;
use App\Livres\Entity\BookAction;
use App\Livres\Entity\BookNote;
use App\Livres\Entity\BookTag;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** « Mes livres » pour l'application mobile (API /api/mobile/v1/livres). Dates en ISO 8601. */
final class BookSerializer
{
    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    /** @return array<string, mixed> */
    public function summary(Book $book): array
    {
        return [
            'id' => $book->getId(),
            'title' => $book->getTitle(),
            'author' => $book->getAuthor(),
            'status' => $book->getStatus(),
            'statusLabel' => $book->getStatusLabel(),
            'rating' => $book->getRating(),
            // Suivi de lecture (09/12/2026) : champs ajoutés, les anciens restent inchangés
            'pageCount' => $book->getPageCount(),
            'currentPage' => $book->getCurrentPage(),
            'progressPercent' => $book->getProgressPercent(),
            'cover' => $this->cover($book->getCover()),
            'tags' => array_map(fn (BookTag $t) => ['id' => $t->getId(), 'name' => $t->getName()], $book->getTags()->toArray()),
            'notesCount' => \count($book->getPlainNotes()),
            'quotesCount' => \count($book->getQuotes()),
            'actionsCount' => $book->getActions()->count(),
            'updatedAt' => $book->getUpdatedAt()->format(\DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Book $book): array
    {
        return $this->summary($book) + [
            'isbn' => $book->getIsbn(),
            'publisher' => $book->getPublisher(),
            'year' => $book->getYear(),
            'summary' => $book->getSummary(),
            'startedAt' => $book->getStartedAt()?->format(\DATE_ATOM),
            'finishedAt' => $book->getFinishedAt()?->format(\DATE_ATOM),
            'learned' => $book->getLearned(),
            'willDo' => $book->getWillDo(),
            'passOn' => $book->getPassOn(),
            'notes' => array_map($this->note(...), $book->getPlainNotes()),
            'quotes' => array_map($this->note(...), $book->getQuotes()),
            'actions' => array_map($this->action(...), $book->getActions()->toArray()),
            'webPath' => $this->urls->generate('app_livres_show', ['id' => $book->getId()]),
        ];
    }

    /** @return array<string, mixed> */
    public function note(BookNote $note): array
    {
        return [
            'id' => $note->getId(),
            'kind' => $note->getKind(),
            'content' => $note->getContent(),
            'page' => $note->getPage(),
            'comment' => $note->getComment(),
            'bibleRef' => $note->getBibleRef(),
            'createdAt' => $note->getCreatedAt()->format(\DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> */
    public function action(BookAction $action): array
    {
        return [
            'id' => $action->getId(),
            'title' => $action->getTitle(),
            'plan' => $action->getPlan(),
            'planLabel' => $action->getPlanLabel(),
            'goal' => $action->getGoalLink(),
            'goalLabel' => $action->getGoalLabel(),
            'form' => $action->getForm(),
            'date' => $action->getPlannerTask()?->getDate()?->format('Y-m-d'),
            'sourceId' => $action->getSource()?->getId(),
            'inspiredBy' => Library::inspiredBy($action),
            'done' => $action->isDone(),
            'createdAt' => $action->getCreatedAt()->format(\DATE_ATOM),
        ];
    }

    /** Adresse de la couverture (à demander avec le jeton de connexion), ou null. */
    public function cover(?string $name): ?string
    {
        return null === $name ? null : $this->urls->generate('api_mobile_livres_cover', ['name' => $name]);
    }
}
