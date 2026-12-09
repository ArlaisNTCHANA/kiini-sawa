<?php

namespace App\Social\Entity;

use App\Compte\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Page de suivi d'un Partenaire de Redevabilité sans compte (lot D0, 10/12/2026) : un lien personnel et permanent par
 * personne suivie et par partenaire (adresse e-mail), le même dans tous les e-mails. Elle réunit tous les engagements
 * de la personne avec ce partenaire. Le lien ne marche que tant qu'un engagement est ouvert ; la personne peut le
 * renouveler (l'ancien ne marche plus).
 */
#[ORM\Entity]
#[ORM\Table(name: 'partner_follow_page')]
#[ORM\UniqueConstraint(name: 'uniq_partner_follow_owner_email', columns: ['owner_id', 'partner_email'])]
class PartnerFollowPage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    #[ORM\Column(length: 180)]
    private string $partnerEmail;

    #[ORM\Column(length: 48, unique: true)]
    private string $token;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $renewedAt = null;

    public function __construct(User $owner, string $partnerEmail)
    {
        $this->owner = $owner;
        $this->partnerEmail = mb_strtolower(trim($partnerEmail));
        $this->token = bin2hex(random_bytes(24));
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getOwner(): User { return $this->owner; }
    public function getPartnerEmail(): string { return $this->partnerEmail; }
    public function getToken(): string { return $this->token; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getRenewedAt(): ?\DateTimeImmutable { return $this->renewedAt; }

    /** Nouveau lien : l'ancien ne marche plus. */
    public function renew(): void
    {
        $this->token = bin2hex(random_bytes(24));
        $this->renewedAt = new \DateTimeImmutable();
    }
}
