<?php

namespace App\Notification\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Trace d'un e-mail parti (28/11/2026) : sert aux compteurs d'Admin › Réglages › Les e-mails et à la limite d'e-mails
 * automatiques par jour et par membre. Ni objet ni contenu ; effacée au bout de 90 jours (app:reminders:send).
 */
#[ORM\Entity]
#[ORM\Table(name: 'email_send')]
#[ORM\Index(name: 'idx_email_send_key_date', columns: ['email_key', 'sent_at'])]
#[ORM\Index(name: 'idx_email_send_recipient_date', columns: ['recipient', 'sent_at'])]
class EmailSend
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'email_key', length: 60)]
    private string $key = '';

    #[ORM\Column(length: 180)]
    private string $recipient = '';

    #[ORM\Column(options: ['default' => false])]
    private bool $automatic = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $sentAt;

    public function __construct()
    {
        $this->sentAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getKey(): string { return $this->key; }
    public function getRecipient(): string { return $this->recipient; }
    public function isAutomatic(): bool { return $this->automatic; }
    public function getSentAt(): \DateTimeImmutable { return $this->sentAt; }
}
