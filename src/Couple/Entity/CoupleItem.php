<?php

namespace App\Couple\Entity;

use App\Compte\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Élément commun du couple : valeur, projet, thème de croissance ou rituel.
 * Les deux conjoints peuvent le créer, le modifier et le supprimer.
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_couple_item_couple_kind', columns: ['couple_id', 'kind'])]
class CoupleItem
{
    public const KINDS = [
        'VALUE' => 'Valeur',
        'PROJECT' => 'Projet',
        'THEME' => 'Thème de croissance',
        'RITUAL' => 'Rituel',
        'INTENTION' => 'Intention de prière',
        'TRIP' => 'Voyage',
        'EXPERIENCE' => 'À vivre ensemble',
    ];

    /** « Nos rêves à deux » (28/11/2026) : voyages et expériences avancent de rêve à vécu (colonne category). */
    public const DREAM_KINDS = ['TRIP', 'EXPERIENCE'];
    public const DREAM_STATUSES = ['DREAM' => 'On en rêve', 'PLANNED' => 'C\'est prévu', 'LIVED' => 'Vécu'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Couple $couple;

    #[ORM\Column(length: 10)]
    private string $kind;

    #[ORM\Column(length: 255)]
    private string $title;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $details = null;

    /** Projet : BE/DO/HAVE/GIVE ; thème : clé du catalogue ; rituel : fréquence ; voyage, expérience : DREAM/PLANNED/LIVED. */
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $category = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deadline = null;

    #[ORM\Column]
    private int $progress = 0;

    #[ORM\Column]
    private int $sortOrder = 0;

    /** Voyage : destination ; expérience : lieu (facultatif). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $place = null;

    /** Période envisagée en clair (« été 2027 », « pour nos 10 ans »). PERIOD est un mot réservé de MariaDB. */
    #[ORM\Column(name: 'dream_period', length: 80, nullable: true)]
    private ?string $period = null;

    /** Budget estimé en clair (« 1 500 € », « 900 000 FCFA »). */
    #[ORM\Column(length: 80, nullable: true)]
    private ?string $budget = null;

    /** Ce que le couple garde d'un rêve vécu. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $memory = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $livedAt = null;

    /** Intention exaucée : jour où le couple l'a notée exaucée (Mur des grâces, 10/12/2026). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $answeredAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Couple $couple, string $kind, string $title, ?User $createdBy)
    {
        $this->couple = $couple;
        $this->kind = $kind;
        $this->title = $title;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
        $couple->getItems()->add($this);
    }

    public function getId(): ?int { return $this->id; }
    public function getCouple(): Couple { return $this->couple; }
    public function getKind(): string { return $this->kind; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): static { $this->title = $title; return $this; }
    public function getDetails(): ?string { return $this->details; }
    public function setDetails(?string $details): static { $this->details = $details; return $this; }
    public function getCategory(): ?string { return $this->category; }
    public function setCategory(?string $category): static { $this->category = $category; return $this; }
    public function getDeadline(): ?\DateTimeImmutable { return $this->deadline; }
    public function setDeadline(?\DateTimeImmutable $deadline): static { $this->deadline = $deadline; return $this; }
    public function getProgress(): int { return $this->progress; }
    public function setProgress(int $progress): static { $this->progress = max(0, min(100, $progress)); return $this; }
    public function getCreatedBy(): ?User { return $this->createdBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getPlace(): ?string { return $this->place; }
    public function setPlace(?string $place): static { $this->place = $place; return $this; }
    public function getPeriod(): ?string { return $this->period; }
    public function setPeriod(?string $period): static { $this->period = $period; return $this; }
    public function getBudget(): ?string { return $this->budget; }
    public function setBudget(?string $budget): static { $this->budget = $budget; return $this; }
    public function getMemory(): ?string { return $this->memory; }
    public function setMemory(?string $memory): static { $this->memory = $memory; return $this; }
    public function getLivedAt(): ?\DateTimeImmutable { return $this->livedAt; }
    public function setLivedAt(?\DateTimeImmutable $livedAt): static { $this->livedAt = $livedAt; return $this; }
    public function getAnsweredAt(): ?\DateTimeImmutable { return $this->answeredAt; }
    public function setAnsweredAt(?\DateTimeImmutable $answeredAt): static { $this->answeredAt = $answeredAt; return $this; }
    public function isDream(): bool { return \in_array($this->kind, self::DREAM_KINDS, true); }
    public function isLived(): bool { return $this->isDream() && 'LIVED' === $this->category; }
}
