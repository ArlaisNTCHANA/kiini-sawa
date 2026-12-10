<?php

namespace App\Couple\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Parcours de méditation / prière partagé par le couple.
 */
#[ORM\Entity]
class CoupleMeditation
{
    public const STATUS_IN_PROGRESS = 'IN_PROGRESS';
    public const STATUS_FINISHED = 'FINISHED';
    public const STATUS_ABANDONED = 'ABANDONED';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Couple $couple;

    #[ORM\Column(length: 60)]
    private string $planCode;

    #[ORM\Column(length: 20)]
    private string $status = self::STATUS_IN_PROGRESS;

    #[ORM\Column]
    private int $currentStep = 1;

    #[ORM\Column]
    private int $totalSteps;

    #[ORM\Column]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastSessionAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    /** Étape en cours validée par chacun des conjoints : elle n'avance que quand les deux l'ont vécue. */
    #[ORM\Column(options: ['default' => false])]
    private bool $stepValidatedByPartnerA = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $stepValidatedByPartnerB = false;

    /** Moment où la dernière étape a été validée par les deux (une étape par jour, hors retraite). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastStepCompletedAt = null;

    /**
     * Réponses / partages facultatifs des deux conjoints par étape : [step => ['a' => '...', 'b' => '...']].
     *
     * @var array<int|string, array{a?: string, b?: string}>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $stepNotes = null;

    public function __construct(Couple $couple, string $planCode, int $totalSteps)
    {
        $this->couple = $couple;
        $this->planCode = $planCode;
        $this->totalSteps = max(1, $totalSteps);
        $this->startedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getCouple(): Couple { return $this->couple; }
    public function getPlanCode(): string { return $this->planCode; }
    public function getStatus(): string { return $this->status; }
    public function isInProgress(): bool { return self::STATUS_IN_PROGRESS === $this->status; }
    public function getCurrentStep(): int { return $this->currentStep; }
    public function getTotalSteps(): int { return $this->totalSteps; }
    public function getStartedAt(): \DateTimeImmutable { return $this->startedAt; }
    public function getLastSessionAt(): ?\DateTimeImmutable { return $this->lastSessionAt; }
    public function getCompletedAt(): ?\DateTimeImmutable { return $this->completedAt; }

    public function getLastStepCompletedAt(): ?\DateTimeImmutable { return $this->lastStepCompletedAt; }

    public function setStepNoteFor(\App\Compte\Entity\User $user, int $step, ?string $note): void
    {
        $clean = null !== $note ? trim(mb_substr($note, 0, 1000)) : '';
        $slot = $user === $this->couple->getPartnerA() ? 'a' : ($user === $this->couple->getPartnerB() ? 'b' : null);
        if (null === $slot) {
            return;
        }
        $all = $this->stepNotes ?? [];
        if ('' === $clean) {
            unset($all[$step][$slot]);
            if (isset($all[$step]) && [] === $all[$step]) {
                unset($all[$step]);
            }
        } else {
            $all[$step][$slot] = $clean;
        }
        $this->stepNotes = [] === $all ? null : $all;
    }

    public function getStepNoteFor(\App\Compte\Entity\User $user, int $step): ?string
    {
        $slot = $user === $this->couple->getPartnerA() ? 'a' : ($user === $this->couple->getPartnerB() ? 'b' : null);
        if (null === $slot) {
            return null;
        }

        return $this->stepNotes[$step][$slot] ?? null;
    }

    public function getPartnerStepNoteFor(\App\Compte\Entity\User $user, int $step): ?string
    {
        $slot = $user === $this->couple->getPartnerA() ? 'b' : ($user === $this->couple->getPartnerB() ? 'a' : null);
        if (null === $slot) {
            return null;
        }

        return $this->stepNotes[$step][$slot] ?? null;
    }

    /** @return array<int, array{a: ?string, b: ?string}> */
    public function getAllStepNotes(): array
    {
        if (null === $this->stepNotes || [] === $this->stepNotes) {
            return [];
        }
        $out = [];
        foreach ($this->stepNotes as $step => $pair) {
            $a = isset($pair['a']) && '' !== $pair['a'] ? $pair['a'] : null;
            $b = isset($pair['b']) && '' !== $pair['b'] ? $pair['b'] : null;
            if (null !== $a || null !== $b) {
                $out[(int) $step] = ['a' => $a, 'b' => $b];
            }
        }
        ksort($out);

        return $out;
    }

    public function isStepValidatedBy(\App\Compte\Entity\User $user): bool
    {
        return $user === $this->couple->getPartnerA() ? $this->stepValidatedByPartnerA : $this->stepValidatedByPartnerB;
    }

    public function isStepValidatedByPartnerOf(\App\Compte\Entity\User $user): bool
    {
        return $user === $this->couple->getPartnerA() ? $this->stepValidatedByPartnerB : $this->stepValidatedByPartnerA;
    }

    /**
     * Le conjoint valide l'étape en cours. Quand les deux l'ont validée, le parcours avance.
     *
     * @return bool vrai si l'étape vient d'être validée par les deux
     */
    public function validateStepFor(\App\Compte\Entity\User $user): bool
    {
        if ($user === $this->couple->getPartnerA()) {
            $this->stepValidatedByPartnerA = true;
        } elseif ($user === $this->couple->getPartnerB()) {
            $this->stepValidatedByPartnerB = true;
        }
        $this->lastSessionAt = new \DateTimeImmutable();
        if (!$this->stepValidatedByPartnerA || !$this->stepValidatedByPartnerB) {
            return false;
        }
        $this->stepValidatedByPartnerA = false;
        $this->stepValidatedByPartnerB = false;
        $this->lastStepCompletedAt = new \DateTimeImmutable();
        $this->completeCurrentStep();

        return true;
    }

    public function completeCurrentStep(): void
    {
        $now = new \DateTimeImmutable();
        $this->lastSessionAt = $now;
        if ($this->currentStep >= $this->totalSteps) {
            $this->status = self::STATUS_FINISHED;
            $this->completedAt = $now;
        } else {
            ++$this->currentStep;
        }
    }

    public function abandon(): void
    {
        $this->status = self::STATUS_ABANDONED;
    }
}
