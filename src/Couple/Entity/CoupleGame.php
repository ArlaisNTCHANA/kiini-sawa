<?php

namespace App\Couple\Entity;

use App\Compte\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Partie de « Nos jeux à deux » dans le Salon du Sanctuaire du Couple (10/12/2026).
 * Phase 1 : chaque conjoint écrit ses vraies réponses (secrètes) puis devine celles de l'autre.
 * Phase 2 : révélation carte par carte avec réactions bienveillantes (Dans le mille / Presque / Belle surprise).
 * Chacun réagit seulement à la devinette faite sur lui, à son rythme ; la partie se termine quand les deux ont réagi
 * à toutes les cartes (10/12/2026). `currentIndex` n'est plus utilisé (la carte affichée vient de l'adresse).
 */
#[ORM\Entity]
#[ORM\Table(name: 'couple_game')]
#[ORM\Index(columns: ['couple_id', 'status'], name: 'idx_couple_game_status')]
class CoupleGame
{
    public const STATUS_ANSWERING = 'ANSWERING';
    public const STATUS_REVEALING = 'REVEALING';
    public const STATUS_FINISHED = 'FINISHED';

    public const VERDICTS = [
        'hit' => 'Dans le mille',
        'close' => 'Presque !',
        'surprise' => 'Belle surprise',
    ];

    public const VERDICTS_COMPARE = [
        'hit' => 'Même souvenir !',
        'close' => 'Complémentaires !',
        'surprise' => 'Belle surprise',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Couple $couple;

    #[ORM\Column(length: 60)]
    private string $deckCode;

    #[ORM\Column(length: 20)]
    private string $status = self::STATUS_ANSWERING;

    /**
     * Mode « 1 rôle par partie » (11/12/2026) : 'a' ou 'b' désigne le conjoint qui répond aux cartes
     * (et dont l'autre devine les réponses). null = comparaison directe (Souvenirs communs) ou ancienne partie.
     */
    #[ORM\Column(length: 1, nullable: true)]
    private ?string $subjectSide = null;

    /** @var array<string, string>|null Vraies réponses du partenaire A */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $answersA = null;

    /** @var array<string, string>|null Vraies réponses du partenaire B */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $answersB = null;

    /** @var array<string, string>|null Devinettes de A sur les réponses de B */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $guessesA = null;

    /** @var array<string, string>|null Devinettes de B sur les réponses de A */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $guessesB = null;

    /** @var array<string, array{a?: string, b?: string}> Réactions par carte */
    #[ORM\Column(type: Types::JSON)]
    private array $verdicts = [];

    #[ORM\Column]
    private int $currentIndex = 0;

    #[ORM\Column]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    public function __construct(Couple $couple, string $deckCode, ?string $subjectSide = null)
    {
        $this->couple = $couple;
        $this->deckCode = $deckCode;
        $this->subjectSide = \in_array($subjectSide, ['a', 'b'], true) ? $subjectSide : null;
        $this->startedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getCouple(): Couple { return $this->couple; }
    public function getDeckCode(): string { return $this->deckCode; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): static { $this->status = $status; return $this; }
    public function getSubjectSide(): ?string { return $this->subjectSide; }
    public function isSpotlight(): bool { return null !== $this->subjectSide; }
    public function isSubject(User $user): bool
    {
        return null !== $this->subjectSide && (($this->isA($user) && 'a' === $this->subjectSide) || (!$this->isA($user) && 'b' === $this->subjectSide));
    }
    public function subjectUser(): ?User
    {
        return 'a' === $this->subjectSide ? $this->couple->getPartnerA() : ('b' === $this->subjectSide ? $this->couple->getPartnerB() : null);
    }
    public function guesserUser(): ?User
    {
        return 'a' === $this->subjectSide ? $this->couple->getPartnerB() : ('b' === $this->subjectSide ? $this->couple->getPartnerA() : null);
    }
    public function oppositeSubjectSide(): ?string
    {
        return 'a' === $this->subjectSide ? 'b' : ('b' === $this->subjectSide ? 'a' : null);
    }
    public function getCurrentIndex(): int { return $this->currentIndex; }
    public function setCurrentIndex(int $index): static { $this->currentIndex = max(0, $index); return $this; }
    public function getStartedAt(): \DateTimeImmutable { return $this->startedAt; }
    public function getFinishedAt(): ?\DateTimeImmutable { return $this->finishedAt; }
    public function finish(): static { $this->status = self::STATUS_FINISHED; $this->finishedAt = new \DateTimeImmutable(); return $this; }

    public function isA(User $user): bool
    {
        return $this->couple->getPartnerA()->getId() === $user->getId();
    }

    /** @return array<string, string>|null */
    public function answersOf(User $user): ?array
    {
        return $this->isA($user) ? $this->answersA : $this->answersB;
    }

    /** @return array<string, string>|null */
    public function guessesOf(User $user): ?array
    {
        return $this->isA($user) ? $this->guessesA : $this->guessesB;
    }

    /** @param array<string, string> $answers */
    public function setAnswersFor(User $user, array $answers): static
    {
        if ($this->isA($user)) {
            $this->answersA = $answers;
        } else {
            $this->answersB = $answers;
        }

        return $this;
    }

    /** @param array<string, string> $guesses */
    public function setGuessesFor(User $user, array $guesses): static
    {
        if ($this->isA($user)) {
            $this->guessesA = $guesses;
        } else {
            $this->guessesB = $guesses;
        }

        return $this;
    }

    public function hasAnswered(User $user): bool
    {
        return null !== $this->answersOf($user);
    }

    public function hasGuessed(User $user): bool
    {
        return null !== $this->guessesOf($user);
    }

    public function isReadyToReveal(string $mode = 'legacy'): bool
    {
        if ('compare' === $mode) {
            return null !== $this->answersA && null !== $this->answersB;
        }
        if ('a' === $this->subjectSide) {
            return null !== $this->answersA && null !== $this->guessesB;
        }
        if ('b' === $this->subjectSide) {
            return null !== $this->answersB && null !== $this->guessesA;
        }

        return null !== $this->answersA && null !== $this->answersB && null !== $this->guessesA && null !== $this->guessesB;
    }

    /**
     * Côté des réactions que donne cette personne : chacun réagit à la devinette faite sur lui
     * (« a » = la devinette de A sur B, donc jugée par B).
     */
    public function sideJudgedBy(User $user): string
    {
        return $this->isA($user) ? 'b' : 'a';
    }

    public function reactionOf(User $user, string $qid): ?string
    {
        return $this->verdicts[$qid][$this->sideJudgedBy($user)] ?? null;
    }

    /** @param list<string> $qids */
    public function hasReactedToAll(User $user, array $qids): bool
    {
        foreach ($qids as $qid) {
            if (null === $this->reactionOf($user, $qid)) {
                return false;
            }
        }

        return [] !== $qids;
    }

    /** @return array<string, array{a?: string, b?: string}> */
    public function getVerdicts(): array
    {
        return $this->verdicts;
    }

    public function setVerdict(string $qid, string $side, string $verdict): static
    {
        if (!\in_array($side, ['a', 'b'], true) || !isset(self::VERDICTS[$verdict])) {
            return $this;
        }
        $this->verdicts[$qid][$side] = $verdict;

        return $this;
    }

    /** @return array{hit: int, close: int, surprise: int} */
    public function summary(): array
    {
        $counts = ['hit' => 0, 'close' => 0, 'surprise' => 0];
        foreach ($this->verdicts as $pair) {
            foreach (['a', 'b'] as $side) {
                $v = $pair[$side] ?? null;
                if (null !== $v && isset($counts[$v])) {
                    ++$counts[$v];
                }
            }
        }

        return $counts;
    }
}
