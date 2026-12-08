<?php

namespace App\Social\Entity;

use App\Compte\Entity\User;
use Doctrine\ORM\Mapping as ORM;

/**
 * Demande de partage (Partenaire de Redevabilité) faite à une adresse qui n'a pas encore de compte (08/12/2026).
 * Gardée jusqu'à l'inscription de la personne : elle devient alors une demande ordinaire (Connection en attente),
 * puis cette ligne est effacée. Effacée aussi avec le compte de la personne qui l'a faite.
 */
#[ORM\Entity]
#[ORM\Table(name: 'connection_invitation')]
#[ORM\UniqueConstraint(name: 'uniq_connection_invitation', columns: ['requester_id', 'email'])]
#[ORM\Index(name: 'idx_connection_invitation_email', columns: ['email'])]
class ConnectionInvitation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $requester;

    #[ORM\Column(length: 180)]
    private string $email;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $requester, string $email)
    {
        $this->requester = $requester;
        $this->email = mb_strtolower(trim($email));
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getRequester(): User { return $this->requester; }
    public function getEmail(): string { return $this->email; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
