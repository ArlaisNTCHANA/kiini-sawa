<?php

namespace App\Bible\Entity;

use App\Compte\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un verset surligné par une personne (La Bible, lot 1 du design, 02/12/2026). Une ligne par verset : un groupe de
 * versets surligné donne plusieurs lignes. Repéré par livre, chapitre et verset (numérotation de la Segond) : le même
 * surlignage se voit dans toutes les traductions. Privé.
 */
#[ORM\Entity]
#[ORM\Table(name: 'bible_highlight')]
#[ORM\UniqueConstraint(name: 'uniq_bible_highlight_verse', columns: ['user_id', 'book', 'chapter', 'verse'])]
#[ORM\Index(name: 'idx_bible_highlight_chapter', columns: ['user_id', 'book', 'chapter'])]
class BibleHighlight
{
    /** Couleurs proposées : clé => [libellé, couleur de fond]. */
    public const COLORS = [
        'jaune' => ['Jaune', '#FBE7A1'],
        'vert' => ['Vert', '#CDE8C8'],
        'bleu' => ['Bleu', '#C9DFF2'],
        'rose' => ['Rose', '#F4CFDB'],
        'orange' => ['Orange', '#F8D3B0'],
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 3)]
    private string $book;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $chapter;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $verse;

    #[ORM\Column(length: 10)]
    private string $color;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $user, string $book, int $chapter, int $verse, string $color)
    {
        $this->user = $user;
        $this->book = $book;
        $this->chapter = $chapter;
        $this->verse = $verse;
        $this->setColor($color);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getBook(): string
    {
        return $this->book;
    }

    public function getChapter(): int
    {
        return $this->chapter;
    }

    public function getVerse(): int
    {
        return $this->verse;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    public function setColor(string $color): static
    {
        $this->color = isset(self::COLORS[$color]) ? $color : 'jaune';
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
