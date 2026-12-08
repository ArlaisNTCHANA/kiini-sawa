<?php

namespace App\Livres\Entity;

use App\Livres\Repository\BookActionRepository;
use App\PlanDeVie\Service\PlanCatalog;
use App\Planner\Entity\PlannerTask;
use App\Rituels\Entity\Habit;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une action tirée d'une lecture, reliée à l'un des six plans (et, si on veut, à l'un de ses objectifs).
 * Elle peut devenir un rituel (Rituels) ou une tâche de l'Agenda ; sinon elle reste « à faire » ici.
 * L'objectif est noté sous la forme « PRÉFIXE:id » (voir App\Livres\Service\PlanGoals) avec son libellé du moment,
 * pour rester lisible même si l'objectif est supprimé plus tard.
 */
#[ORM\Entity(repositoryClass: BookActionRepository::class)]
#[ORM\Table(name: 'book_action')]
#[ORM\Index(columns: ['plan'], name: 'idx_book_action_plan')]
class BookAction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'actions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Book $book = null;

    /** Note ou citation d'où vient l'action (facultatif). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?BookNote $source = null;

    #[ORM\Column(length: 255)]
    private string $title = '';

    /** Clé du plan : VIE, CROISSANCE, DEVELOPPEMENT, HYGIENE, INTENDANCE, TRANSMISSION. */
    #[ORM\Column(length: 15)]
    private string $plan = 'VIE';

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $goalLink = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $goalLabel = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Habit $habit = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?PlannerTask $plannerTask = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $doneAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBook(): ?Book
    {
        return $this->book;
    }

    public function setBook(Book $book): static
    {
        $this->book = $book;

        return $this;
    }

    public function getSource(): ?BookNote
    {
        return $this->source;
    }

    public function setSource(?BookNote $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = mb_substr(trim($title), 0, 255);

        return $this;
    }

    public function getPlan(): string
    {
        return $this->plan;
    }

    public function getPlanLabel(): string
    {
        return PlanCatalog::PLANS[$this->plan]['label'] ?? $this->plan;
    }

    public function setPlan(string $plan): static
    {
        if (isset(PlanCatalog::PLANS[$plan])) {
            $this->plan = $plan;
        }

        return $this;
    }

    public function getGoalLink(): ?string
    {
        return $this->goalLink;
    }

    public function getGoalLabel(): ?string
    {
        return $this->goalLabel;
    }

    public function setGoal(?string $link, ?string $label): static
    {
        $this->goalLink = $link ?: null;
        $this->goalLabel = $link ? Book::clean($label, 255) : null;

        return $this;
    }

    public function getHabit(): ?Habit
    {
        return $this->habit;
    }

    public function setHabit(?Habit $habit): static
    {
        $this->habit = $habit;

        return $this;
    }

    public function getPlannerTask(): ?PlannerTask
    {
        return $this->plannerTask;
    }

    public function setPlannerTask(?PlannerTask $plannerTask): static
    {
        $this->plannerTask = $plannerTask;

        return $this;
    }

    public function isDone(): bool
    {
        return null !== $this->doneAt;
    }

    public function getDoneAt(): ?\DateTimeImmutable
    {
        return $this->doneAt;
    }

    public function setDone(bool $done): static
    {
        $this->doneAt = $done ? ($this->doneAt ?? new \DateTimeImmutable()) : null;

        return $this;
    }

    /** Ce que l'action est devenue : RITUEL, AGENDA ou A_FAIRE. */
    public function getForm(): string
    {
        return match (true) {
            null !== $this->habit => 'RITUEL',
            null !== $this->plannerTask => 'AGENDA',
            default => 'A_FAIRE',
        };
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
