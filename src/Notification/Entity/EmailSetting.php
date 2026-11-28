<?php

namespace App\Notification\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Réglage d'un e-mail par l'administrateur (Admin › Réglages › Les e-mails, 28/11/2026) : activé ou non, objet et texte
 * réécrits (brouillon puis publication), délais. Sans ligne, l'e-mail garde son texte et ses délais d'origine.
 *
 * La clé « _reglages » porte les réglages communs (limite d'e-mails automatiques par jour et par membre).
 */
#[ORM\Entity]
#[ORM\Table(name: 'email_setting')]
#[ORM\HasLifecycleCallbacks]
class EmailSetting
{
    public const GLOBAL = '_reglages';

    #[ORM\Id]
    #[ORM\Column(name: 'email_key', length: 60)]
    private string $key;

    #[ORM\Column(options: ['default' => true])]
    private bool $enabled = true;

    /** Version en ligne (null : texte d'origine) */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $subject = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $body = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $button = null;

    /** Brouillon (null : pas de brouillon en cours) */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $draftSubject = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $draftBody = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $draftButton = null;

    /** @var array<string, int>|null délais réglés */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $params = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $updatedBy = null;

    public function __construct(string $key)
    {
        $this->key = $key;
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getKey(): string { return $this->key; }
    public function isEnabled(): bool { return $this->enabled; }
    public function setEnabled(bool $enabled): static { $this->enabled = $enabled; return $this; }
    public function getSubject(): ?string { return $this->subject; }
    public function getBody(): ?string { return $this->body; }
    public function getButton(): ?string { return $this->button; }
    public function getDraftSubject(): ?string { return $this->draftSubject; }
    public function getDraftBody(): ?string { return $this->draftBody; }
    public function getDraftButton(): ?string { return $this->draftButton; }
    public function hasDraft(): bool { return null !== $this->draftBody || null !== $this->draftSubject; }
    public function isRewritten(): bool { return null !== $this->body || null !== $this->subject; }

    public function setDraft(?string $subject, ?string $body, ?string $button): static
    {
        $this->draftSubject = $subject;
        $this->draftBody = $body;
        $this->draftButton = $button;

        return $this;
    }

    /** Le brouillon passe en ligne. */
    public function publish(): static
    {
        $this->subject = $this->draftSubject;
        $this->body = $this->draftBody;
        $this->button = $this->draftButton;
        $this->draftSubject = $this->draftBody = $this->draftButton = null;

        return $this;
    }

    /** Retour au texte d'origine (en ligne et brouillon). */
    public function revert(): static
    {
        $this->subject = $this->body = $this->button = null;
        $this->draftSubject = $this->draftBody = $this->draftButton = null;

        return $this;
    }

    /** @return array<string, int> */
    public function getParams(): array { return $this->params ?? []; }
    /** @param array<string, int> $params */
    public function setParams(array $params): static { $this->params = [] === $params ? null : $params; return $this; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function getUpdatedBy(): ?string { return $this->updatedBy; }
    public function setUpdatedBy(?string $by): static { $this->updatedBy = $by; return $this; }
}
