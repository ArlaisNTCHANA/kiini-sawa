<?php

namespace App\Bible\Entity;

use App\Compte\Entity\User;
use App\Rituels\Entity\Habit;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un plan de lecture suivi par une personne (02/12/2026) : date de départ, jours lus, rituel associé. Les calendriers
 * eux-mêmes sont calculés (App\Bible\Service\ReadingPlans), rien n'est recopié ici.
 */
#[ORM\Entity]
#[ORM\Table(name: 'bible_reading_plan')]
#[ORM\Index(name: 'idx_bible_reading_plan_user', columns: ['user_id', 'plan'])]
class ReadingPlanProgress
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 40)]
    private string $plan;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $startedOn;

    /** @var list<int> numéros des jours lus */
    #[ORM\Column(type: Types::JSON)]
    private array $doneDays = [];

    /** Le rituel « Lecture biblique » créé avec le plan (s'il a pu l'être). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Habit $habit = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $stoppedAt = null;

    public function __construct(User $user, string $plan, \DateTimeImmutable $startedOn)
    {
        $this->user = $user;
        $this->plan = $plan;
        $this->startedOn = $startedOn;
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getPlan(): string { return $this->plan; }
    public function getStartedOn(): \DateTimeImmutable { return $this->startedOn; }

    /** @return list<int> */
    public function getDoneDays(): array { return $this->doneDays; }

    public function isDone(int $day): bool { return \in_array($day, $this->doneDays, true); }

    public function markDay(int $day, bool $done): static
    {
        $days = array_values(array_filter($this->doneDays, fn (int $d) => $d !== $day));
        if ($done) {
            $days[] = $day;
            sort($days);
        }
        $this->doneDays = $days;

        return $this;
    }

    public function getHabit(): ?Habit { return $this->habit; }
    public function setHabit(?Habit $habit): static { $this->habit = $habit; return $this; }
    public function getFinishedAt(): ?\DateTimeImmutable { return $this->finishedAt; }
    public function setFinishedAt(?\DateTimeImmutable $d): static { $this->finishedAt = $d; return $this; }
    public function getStoppedAt(): ?\DateTimeImmutable { return $this->stoppedAt; }
    public function setStoppedAt(?\DateTimeImmutable $d): static { $this->stoppedAt = $d; return $this; }
    public function isActive(): bool { return null === $this->stoppedAt && null === $this->finishedAt; }
}
