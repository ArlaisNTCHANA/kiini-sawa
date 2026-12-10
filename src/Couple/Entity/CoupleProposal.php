<?php

namespace App\Couple\Entity;

use App\Compte\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Proposition faite au conjoint (10/12/2026) : un parcours de L'Autel, un défi du Jardin ou un livre « à lire
 * ensemble » ne démarre plus d'un seul clic. L'un propose, l'autre accepte ou décline ; celui qui propose peut retirer
 * sa proposition tant qu'elle attend. Une seule proposition en attente par parcours et par défi, une par livre.
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_couple_proposal_status', columns: ['couple_id', 'status'])]
class CoupleProposal
{
    public const MEDITATION = 'MEDITATION';
    public const CHALLENGE = 'CHALLENGE';
    public const BOOK = 'BOOK';
    public const KINDS = [self::MEDITATION, self::CHALLENGE, self::BOOK];

    public const PENDING = 'PENDING';
    public const ACCEPTED = 'ACCEPTED';
    public const DECLINED = 'DECLINED';
    public const WITHDRAWN = 'WITHDRAWN';
    /** Remplacée par une autre proposition du même genre (parcours ou défi). */
    public const REPLACED = 'REPLACED';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Couple $couple;

    #[ORM\Column(length: 12)]
    private string $kind;

    /** Code du parcours ou du défi ; pour un livre, son identifiant. */
    #[ORM\Column(length: 64)]
    private string $code;

    /** Titre au moment de la proposition, pour l'afficher même si le catalogue change. */
    #[ORM\Column(length: 255)]
    private string $title;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $proposedBy;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note;

    #[ORM\Column(length: 10)]
    private string $status = self::PENDING;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $answerNote = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $answeredAt = null;

    public function __construct(Couple $couple, User $proposedBy, string $kind, string $code, string $title, ?string $note = null)
    {
        if (!\in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException('Genre de proposition inconnu.');
        }
        $this->couple = $couple;
        $this->proposedBy = $proposedBy;
        $this->kind = $kind;
        $this->code = mb_substr($code, 0, 64);
        $this->title = mb_substr($title, 0, 255);
        $this->note = self::clean($note);
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getCouple(): Couple { return $this->couple; }
    public function getKind(): string { return $this->kind; }
    public function getCode(): string { return $this->code; }
    public function getTitle(): string { return $this->title; }
    public function getProposedBy(): ?User { return $this->proposedBy; }
    public function getNote(): ?string { return $this->note; }
    public function getStatus(): string { return $this->status; }
    public function getAnswerNote(): ?string { return $this->answerNote; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getAnsweredAt(): ?\DateTimeImmutable { return $this->answeredAt; }

    public function isPending(): bool { return self::PENDING === $this->status; }

    public function close(string $status, ?string $answerNote = null): void
    {
        if (!$this->isPending()) {
            throw new \DomainException('Cette proposition a déjà reçu une réponse.');
        }
        $this->status = $status;
        $this->answerNote = self::clean($answerNote);
        $this->answeredAt = new \DateTimeImmutable();
    }

    private static function clean(?string $text): ?string
    {
        $text = null !== $text ? trim($text) : '';

        return '' !== $text ? mb_substr($text, 0, 255) : null;
    }
}
