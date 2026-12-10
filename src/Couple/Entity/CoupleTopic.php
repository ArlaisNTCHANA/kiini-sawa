<?php

namespace App\Couple\Entity;

use App\Compte\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Sujet « À aborder » au prochain Salon (RFC-003, lot R2, 10/12/2026) : une question venue du rapport croisé, ou un
 * sujet écrit par l'un des deux. Coché quand on en a parlé ; supprimé avec l'espace couple.
 */
#[ORM\Entity]
#[ORM\Table(name: 'couple_topic')]
#[ORM\Index(name: 'idx_couple_topic_couple', columns: ['couple_id', 'done_at'])]
class CoupleTopic
{
    public const MAX_OPEN = 20;
    public const MAX_LENGTH = 300;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Couple $couple;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $addedBy;

    #[ORM\Column(type: Types::STRING, length: self::MAX_LENGTH)]
    private string $text;

    /** D'où vient le sujet : « rapport » (question du rapport croisé) ou null (écrit à la main). */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $source;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $doneAt = null;

    public function __construct(Couple $couple, User $addedBy, string $text, ?string $source = null)
    {
        $this->couple = $couple;
        $this->addedBy = $addedBy;
        $this->text = mb_substr(trim($text), 0, self::MAX_LENGTH);
        $this->source = $source;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getCouple(): Couple { return $this->couple; }
    public function getAddedBy(): ?User { return $this->addedBy; }
    public function getText(): string { return $this->text; }
    public function getSource(): ?string { return $this->source; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getDoneAt(): ?\DateTimeImmutable { return $this->doneAt; }
    public function isDone(): bool { return null !== $this->doneAt; }

    public function toggleDone(): void
    {
        $this->doneAt = $this->doneAt ? null : new \DateTimeImmutable();
    }
}
