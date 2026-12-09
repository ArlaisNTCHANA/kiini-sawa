<?php

namespace App\Livres\Entity;

use App\Livres\Repository\BookReferenceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Fiche publique d'un livre, trouvée par son ISBN dans une base ouverte (Open Library, Google Books) et gardée en
 * mémoire : le membre suivant qui scanne le même livre l'obtient sans nouvelle demande. Aucune donnée personnelle.
 * found = false : le numéro a été cherché sans résultat (on ne redemande pas avant MISS_TTL).
 */
#[ORM\Entity(repositoryClass: BookReferenceRepository::class)]
#[ORM\Table(name: 'book_reference')]
class BookReference
{
    #[ORM\Id]
    #[ORM\Column(length: 13)]
    private string $isbn;

    #[ORM\Column]
    private bool $found = false;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $title = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $author = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $publisher = null;

    #[ORM\Column(name: 'pub_year', nullable: true)]
    private ?int $year = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $cover = null;

    /** Nombre de pages, quand la base le connaît (09/12/2026). */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $pageCount = null;

    /** OPEN_LIBRARY ou GOOGLE_BOOKS. */
    #[ORM\Column(length: 15, nullable: true)]
    private ?string $source = null;

    #[ORM\Column]
    private \DateTimeImmutable $fetchedAt;

    public function __construct(string $isbn)
    {
        $this->isbn = $isbn;
        $this->fetchedAt = new \DateTimeImmutable();
    }

    public function getIsbn(): string
    {
        return $this->isbn;
    }

    public function isFound(): bool
    {
        return $this->found;
    }

    /** @param array{title: string, author: ?string, publisher: ?string, year: ?int, source: string} $data */
    public function fill(array $data): static
    {
        $this->found = true;
        $this->title = Book::clean($data['title'], 255);
        $this->author = Book::clean($data['author'], 255);
        $this->publisher = Book::clean($data['publisher'], 255);
        $this->year = $data['year'];
        $pages = $data['pages'] ?? null;
        $this->pageCount = \is_int($pages) && $pages > 0 && $pages <= Book::MAX_PAGES ? $pages : null;
        $this->source = $data['source'];
        $this->fetchedAt = new \DateTimeImmutable();

        return $this;
    }

    public function markMissing(): static
    {
        $this->found = false;
        $this->fetchedAt = new \DateTimeImmutable();

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getAuthor(): ?string
    {
        return $this->author;
    }

    public function getPublisher(): ?string
    {
        return $this->publisher;
    }

    public function getYear(): ?int
    {
        return $this->year;
    }

    public function getCover(): ?string
    {
        return $this->cover;
    }

    public function setCover(?string $cover): static
    {
        $this->cover = $cover;

        return $this;
    }

    public function getPageCount(): ?int
    {
        return $this->pageCount;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function getFetchedAt(): \DateTimeImmutable
    {
        return $this->fetchedAt;
    }
}
