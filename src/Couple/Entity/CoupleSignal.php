<?php

namespace App\Couple\Entity;

use App\Compte\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Signal envoyé au conjoint (« Je pense à toi », « Je prie pour toi »…), gardé pour le fil « Entre nous »
 * de l'accueil du couple (08/12/2026, refonte de l'espace couple, choix C2 du fondateur).
 * Le texte affiché est relu dans le catalogue (code du signal) ; seul le mot libre est gardé tel quel.
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_couple_signal_couple', columns: ['couple_id', 'created_at'])]
class CoupleSignal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Couple $couple;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $sender;

    #[ORM\Column(length: 40)]
    private string $preset;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $message;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Couple $couple, User $sender, string $preset, ?string $message = null)
    {
        $this->couple = $couple;
        $this->sender = $sender;
        $this->preset = mb_substr($preset, 0, 40);
        $clean = null !== $message ? trim($message) : '';
        $this->message = '' !== $clean ? mb_substr($clean, 0, 240) : null;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getCouple(): Couple { return $this->couple; }
    public function getSender(): ?User { return $this->sender; }
    public function getPreset(): string { return $this->preset; }
    public function getMessage(): ?string { return $this->message; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
