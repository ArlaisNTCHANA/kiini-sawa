<?php

namespace App\Notification\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * E-mail automatique créé par l'administrateur (Admin › Réglages › Les e-mails, 28/11/2026) : un déclencheur choisi dans
 * une liste (X jours après l'inscription, X jours sans visite…), un public, un texte. Envoyé une seule fois par personne
 * (une fois par période d'absence pour « sans visite »), par la tournée quotidienne, seulement pour les déclencheurs
 * survenus depuis son activation (jamais d'envoi massif au passé).
 */
#[ORM\Entity]
#[ORM\Table(name: 'email_automation')]
#[ORM\HasLifecycleCallbacks]
class EmailAutomation
{
    public const TRIGGERS = [
        'SIGNUP' => ['label' => 'Jours après l\'inscription', 'when' => '{jours} jour(s) après l\'inscription'],
        'INACTIVE' => ['label' => 'Jours sans visite', 'when' => 'Après {jours} jour(s) sans visite (une fois par absence)'],
        'PRO_START' => ['label' => 'Jours après le passage en PRO', 'when' => '{jours} jour(s) après le début d\'un abonnement PRO payé'],
        'TRIAL_END' => ['label' => 'Jours après la fin de l\'essai, sans abonnement', 'when' => '{jours} jour(s) après la fin de l\'essai PRO, s\'il n\'a pas pris d\'abonnement'],
        'COURSE_DONE' => ['label' => 'Jours après la fin d\'un parcours de l\'Académie', 'when' => '{jours} jour(s) après avoir terminé un parcours de l\'Académie'],
        // Lettres du fondateur (02/12/2026) : jalons et anniversaires
        'FOUNDATIONS' => ['label' => 'Jours après avoir posé ses fondations', 'when' => '{jours} jour(s) après avoir posé ses fondations (raison d\'être, valeurs, objectif)'],
        'RITUALS_30' => ['label' => 'Jours après le 30e jour de rituels', 'when' => '{jours} jour(s) après son 30e jour de rituels cochés'],
        'JOURNEY_DONE' => ['label' => 'Jours après la fin du parcours de 90 jours', 'when' => '{jours} jour(s) après avoir terminé le parcours de 90 jours'],
        'FEEDBACK_3' => ['label' => 'Jours après le 3e regard reçu (feedback)', 'when' => '{jours} jour(s) après la 3e réponse à son feedback nourricier'],
        'READING_PLAN_DONE' => ['label' => 'Jours après un plan de lecture terminé', 'when' => '{jours} jour(s) après avoir terminé un plan de lecture de la Bible'],
        'BIRTHDAY' => ['label' => 'Jours après son anniversaire (0 = le jour même)', 'when' => '{jours} jour(s) après son anniversaire, chaque année'],
    ];

    /** Qui signe : l'équipe (noreply@) ou le fondateur (lettre personnelle, réponses possibles). */
    public const SENDERS = [
        'equipe' => 'L\'équipe KIINI SAWA (sans réponse possible)',
        'fondateur' => 'Lettre d\'Arlais NTCHANA (contact@kiinisawa.com, on peut lui répondre)',
    ];

    public const AUDIENCES = [
        'ALL' => 'Tous les membres',
        'FREE' => 'Offre gratuite (sans PRO)',
        'TRIAL' => 'En essai PRO',
        'PRO' => 'Abonnés PRO (hors essai)',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Nom interne, vu seulement par l'administrateur */
    #[ORM\Column(length: 120)]
    private string $name = '';

    #[ORM\Column(length: 20, options: ['default' => 'equipe'])]
    private string $sender = 'equipe';

    #[ORM\Column(name: 'trigger_type', length: 20)] // « trigger » est un mot réservé de MariaDB
    private string $trigger = 'SIGNUP';

    #[ORM\Column(options: ['default' => 1])]
    private int $days = 1;

    #[ORM\Column(length: 20)]
    private string $audience = 'ALL';

    #[ORM\Column(length: 255)]
    private string $subject = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $body = '';

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $button = null;

    /** Chemin dans l'application (ex. /academie) */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $buttonPath = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $enabled = false;

    /** Seuls les déclencheurs survenus depuis cette date sont pris en compte */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $activatedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getKey(): string { return 'auto_'.$this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = $name; return $this; }
    public function getSender(): string { return $this->sender; }
    public function setSender(string $sender): static { $this->sender = isset(self::SENDERS[$sender]) ? $sender : 'equipe'; return $this; }
    public function isFounderLetter(): bool { return 'fondateur' === $this->sender; }
    public function getTrigger(): string { return $this->trigger; }
    public function setTrigger(string $trigger): static { $this->trigger = $trigger; return $this; }
    public function getDays(): int { return $this->days; }
    public function setDays(int $days): static { $this->days = $days; return $this; }
    public function getAudience(): string { return $this->audience; }
    public function setAudience(string $audience): static { $this->audience = $audience; return $this; }
    public function getSubject(): string { return $this->subject; }
    public function setSubject(string $subject): static { $this->subject = $subject; return $this; }
    public function getBody(): string { return $this->body; }
    public function setBody(string $body): static { $this->body = $body; return $this; }
    public function getButton(): ?string { return $this->button; }
    public function setButton(?string $button): static { $this->button = $button; return $this; }
    public function getButtonPath(): ?string { return $this->buttonPath; }
    public function setButtonPath(?string $path): static { $this->buttonPath = $path; return $this; }
    public function isEnabled(): bool { return $this->enabled; }
    public function getActivatedAt(): ?\DateTimeImmutable { return $this->activatedAt; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    /** Activer repart d'aujourd'hui : rien n'est envoyé pour les déclencheurs plus anciens. */
    public function setEnabled(bool $enabled, ?\DateTimeImmutable $now = null): static
    {
        if ($enabled && !$this->enabled) {
            $this->activatedAt = $now ?? new \DateTimeImmutable();
        }
        $this->enabled = $enabled;

        return $this;
    }

    public function when(): string
    {
        return str_replace('{jours}', (string) $this->days, self::TRIGGERS[$this->trigger]['when'] ?? $this->trigger);
    }
}
