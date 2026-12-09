<?php

namespace App\Livres\Entity;

use App\Livres\Repository\BookNoteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une note de lecture ou une citation.
 * - Note : texte libre, page et verset facultatifs.
 * - Citation : passage court du livre (QUOTE_MAX caractères au plus, droit d'auteur), page, commentaire personnel.
 * Aucune photo n'est gardée : sur le téléphone, la photo de la page sert seulement à lire le texte, puis elle est effacée.
 */
#[ORM\Entity(repositoryClass: BookNoteRepository::class)]
#[ORM\Table(name: 'book_note')]
class BookNote
{
    public const QUOTE_MAX = 1000;
    public const NOTE_MAX = 8000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'notes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Book $book = null;

    /** NOTE ou QUOTE. */
    #[ORM\Column(length: 8)]
    private string $kind = 'NOTE';

    /** Texte de la note, ou passage cité. */
    #[ORM\Column(type: Types::TEXT)]
    private string $content = '';

    /** Page (texte libre : « 42 », « 42-43 », « xii »). */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $page = null;

    /** Citation : « pourquoi ce passage me parle ». */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $comment = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $bibleRef = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBook(): ?Book
    {
        return $this->book;
    }

    public function setBook(Book $book): static
    {
        $this->book = $book;

        return $this;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function isQuote(): bool
    {
        return 'QUOTE' === $this->kind;
    }

    public function setKind(string $kind): static
    {
        $this->kind = 'QUOTE' === $kind ? 'QUOTE' : 'NOTE';

        return $this;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): static
    {
        $this->content = mb_substr(trim($content), 0, $this->isQuote() ? self::QUOTE_MAX : self::NOTE_MAX);

        return $this;
    }

    public function getPage(): ?string
    {
        return $this->page;
    }

    /** Le numéro de page en chiffres (« 68 », « p. 68 », « 68-70 » → 68), pour lire les notes dans l'ordre du livre. */
    public function getPageNumber(): ?int
    {
        return null !== $this->page && preg_match('/(\d{1,5})/', $this->page, $m) ? (int) $m[1] : null;
    }

    public function setPage(?string $page): static
    {
        $this->page = Book::clean($page, 20);

        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = Book::clean($comment, 4000);

        return $this;
    }

    public function getBibleRef(): ?string
    {
        return $this->bibleRef;
    }

    public function setBibleRef(?string $bibleRef): static
    {
        $this->bibleRef = Book::clean($bibleRef, 40);

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** Extrait court pour les listes. */
    public function getExcerpt(int $length = 90): string
    {
        $text = (string) preg_replace('/\s+/u', ' ', $this->content);

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1).'…' : $text;
    }
}
