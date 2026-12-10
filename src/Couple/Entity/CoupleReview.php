<?php

namespace App\Couple\Entity;

use App\Compte\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Revue de couple mensuelle, faite ensemble : gratitude, ce qui va bien, à améliorer, décision commune.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_couple_review_month', columns: ['couple_id', 'month'])]
class CoupleReview
{
    public const QUESTIONS = [
        'gratitude' => ['Ce dont nous sommes reconnaissants', 'Un moment, une attention, une grâce reçue ce mois-ci.'],
        'good' => ['Ce qui va bien entre nous', 'Ce que nous voulons garder et cultiver.'],
        'improve' => ['Ce que nous voulons améliorer', 'Avec bienveillance : une chose à la fois.'],
        'decision' => ['Notre décision pour le mois prochain', 'Une action concrète, ensemble.'],
        'prayer' => ['Nos sujets de prière', 'Ce que nous remettons à Dieu ensemble.'],
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Couple $couple;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $month;

    #[ORM\Column(type: Types::JSON)]
    private array $answers = [];

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** Qui a enregistré en dernier (le nom affiché suit le compte). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $updatedBy = null;

    /** « Notre prochain moment au Salon ». */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $nextDate = null;

    public function __construct(Couple $couple, \DateTimeImmutable $month)
    {
        $this->couple = $couple;
        $this->month = $month;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getCouple(): Couple { return $this->couple; }
    public function getMonth(): \DateTimeImmutable { return $this->month; }
    public function getAnswers(): array { return $this->answers; }
    public function setAnswers(array $answers): static { $this->answers = $answers; $this->updatedAt = new \DateTimeImmutable(); return $this; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function getUpdatedBy(): ?User { return $this->updatedBy; }
    public function setUpdatedBy(?User $user): static { $this->updatedBy = $user; return $this; }
    public function getNextDate(): ?\DateTimeImmutable { return $this->nextDate; }
    public function setNextDate(?\DateTimeImmutable $date): static { $this->nextDate = $date; return $this; }
}
