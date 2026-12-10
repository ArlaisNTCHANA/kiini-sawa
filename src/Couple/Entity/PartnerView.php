<?php

namespace App\Couple\Entity;

use App\Compte\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * « Le regard de mon conjoint » (RFC-003) : ce qu'un conjoint (rater) répond sur l'autre (subject).
 * Réponses brutes gardées (« ipip:{n} » => 1-5, « disc:{bloc} » => deux lettres), scores calculés à la fin.
 * Supprimé avec l'espace couple (cascade) ; un regard terminé peut être refait au bout de REDO_DAYS.
 */
#[ORM\Entity]
#[ORM\Table(name: 'couple_partner_view')]
#[ORM\Index(name: 'idx_partner_view_rater', columns: ['couple_id', 'rater_id', 'created_at'])]
class PartnerView
{
    public const KIND_VIEW = 'VIEW';
    /** « Comment je pense que tu me vois » (lot R3, pas encore proposé). */
    public const KIND_GUESS = 'GUESS';
    public const REDO_DAYS = 90;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Couple $couple;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $rater;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $subject;

    #[ORM\Column(length: 10)]
    private string $kind;

    #[ORM\Column(type: Types::JSON)]
    private array $answers = [];

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $scores = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    public function __construct(Couple $couple, User $rater, User $subject, string $kind = self::KIND_VIEW)
    {
        $this->couple = $couple;
        $this->rater = $rater;
        $this->subject = $subject;
        $this->kind = $kind;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getCouple(): Couple { return $this->couple; }
    public function getRater(): User { return $this->rater; }
    public function getSubject(): User { return $this->subject; }
    public function getKind(): string { return $this->kind; }
    public function getAnswers(): array { return $this->answers; }
    public function getScores(): ?array { return $this->scores; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getCompletedAt(): ?\DateTimeImmutable { return $this->completedAt; }
    public function isCompleted(): bool { return null !== $this->completedAt; }

    public function mergeAnswers(array $answers): void
    {
        foreach ($answers as $k => $v) {
            $this->answers[$k] = $v;
        }
    }

    public function complete(array $scores): void
    {
        $this->scores = $scores;
        $this->completedAt = new \DateTimeImmutable();
    }

    /** Date à partir de laquelle on peut refaire ce regard. */
    public function redoFrom(): ?\DateTimeImmutable
    {
        return $this->completedAt?->modify('+'.self::REDO_DAYS.' days');
    }
}
