<?php

namespace App\Bible\Service;

use App\Abonnement\Service\Entitlements;
use App\Bible\Entity\ReadingPlanProgress;
use App\Compte\Entity\User;
use App\Rituels\Entity\Habit;
use App\Rituels\Entity\HabitLog;
use App\Rituels\Enum\HabitFrequency;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les plans de lecture de la Bible (02/12/2026) : calendriers calculés à partir des chapitres (Segond), suivi des jours
 * lus, rituel « Lecture biblique » dans Mon quotidien, rattrapage doux (on reprend au premier jour non lu).
 */
final class ReadingPlans
{
    /** clé => [titre, description, nombre de jours, livres (codes) ; null = toute la Bible] */
    public const PLANS = [
        'bible-un-an' => ['La Bible en un an', 'Toute la Bible, de la Genèse à l\'Apocalypse, en 365 jours : trois à quatre chapitres par jour.', 365, null],
        'nouveau-testament-90-jours' => ['Le Nouveau Testament en 90 jours', 'Des Évangiles à l\'Apocalypse, environ trois chapitres par jour.', 90, 'NT'],
        'evangiles-30-jours' => ['Les Évangiles en 30 jours', 'Matthieu, Marc, Luc et Jean : la vie de Jésus, trois chapitres par jour.', 30, ['MAT', 'MAR', 'LUK', 'JOH']],
        'psaumes-30-jours' => ['Les Psaumes en un mois', 'Les 150 psaumes, cinq par jour, pour prier avec la Bible.', 30, ['PSA']],
        'proverbes-31-jours' => ['Les Proverbes en 31 jours', 'Un chapitre de sagesse par jour, un mois durant.', 31, ['PRO']],
    ];

    /** @var array<string, list<list<array{0: string, 1: int}>>> */
    private array $calendars = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BibleLibrary $bible,
        private readonly Entitlements $entitlements,
    ) {
    }

    public static function exists(string $key): bool
    {
        return isset(self::PLANS[$key]);
    }

    /**
     * Le calendrier : pour chaque jour (index 0 = jour 1), la liste des chapitres [livre, chapitre].
     *
     * @return list<list<array{0: string, 1: int}>>
     */
    public function calendar(string $key): array
    {
        if (isset($this->calendars[$key])) {
            return $this->calendars[$key];
        }
        [, , $days, $books] = self::PLANS[$key];
        $codes = array_keys(BibleBooks::BOOKS);
        if ('NT' === $books) {
            $codes = array_values(array_filter($codes, fn ($c) => 'NT' === BibleBooks::BOOKS[$c][2]));
        } elseif (\is_array($books)) {
            $codes = $books;
        }
        $chapters = [];
        foreach ($codes as $code) {
            foreach (array_keys($this->bible->book(BibleLibrary::DEFAULT, $code)) as $c) {
                $chapters[] = [$code, $c];
            }
        }
        // Répartition régulière : le jour d reçoit les chapitres floor((d-1)·n/D) .. floor(d·n/D)-1
        $n = \count($chapters);
        $calendar = [];
        for ($d = 1; $d <= $days; ++$d) {
            $from = intdiv(($d - 1) * $n, $days);
            $to = intdiv($d * $n, $days);
            $calendar[] = \array_slice($chapters, $from, max(1, $to - $from));
        }

        return $this->calendars[$key] = $calendar;
    }

    /** « Genèse 1-3 », « Genèse 50 · Exode 1-2 », « Psaumes 6-10 ». */
    public static function label(array $chapters): string
    {
        $parts = [];
        foreach ($chapters as [$book, $c]) {
            $last = array_key_last($parts);
            if (null !== $last && $parts[$last][0] === $book && $parts[$last][2] + 1 === $c) {
                $parts[$last][2] = $c;
            } else {
                $parts[] = [$book, $c, $c];
            }
        }

        return implode(' · ', array_map(fn ($p) => BibleBooks::name($p[0]).' '.$p[1].($p[2] > $p[1] ? '-'.$p[2] : ''), $parts));
    }

    /** @return list<ReadingPlanProgress> plans en cours de la personne */
    public function active(User $user): array
    {
        return array_values(array_filter(
            $this->em->getRepository(ReadingPlanProgress::class)->findBy(['user' => $user], ['startedOn' => 'DESC']),
            fn (ReadingPlanProgress $p) => $p->isActive(),
        ));
    }

    public function progress(User $user, string $key): ?ReadingPlanProgress
    {
        foreach ($this->active($user) as $p) {
            if ($p->getPlan() === $key) {
                return $p;
            }
        }

        return null;
    }

    /**
     * Commencer un plan (ou le retrouver s'il est déjà en cours). Un rituel quotidien « Lecture biblique » est créé dans
     * Mon quotidien, sauf si la limite de rituels de l'offre gratuite est atteinte (le plan marche quand même).
     *
     * @return array{0: ReadingPlanProgress, 1: bool} le plan, et si le rituel a été créé
     */
    public function start(User $user, string $key): array
    {
        if ($existing = $this->progress($user, $key)) {
            return [$existing, false];
        }
        $progress = new ReadingPlanProgress($user, $key, new \DateTimeImmutable('today'));
        $habitCreated = false;
        $limit = $this->entitlements->limit($user, 'habits');
        if (null === $limit || $user->getHabits()->count() < $limit) {
            $habit = (new Habit())->setTitle('Lecture biblique : '.self::PLANS[$key][0])->setFrequency(HabitFrequency::DAILY);
            $user->addHabit($habit);
            $this->em->persist($habit);
            $progress->setHabit($habit);
            $habitCreated = true;
        }
        $this->em->persist($progress);
        $this->em->flush();

        return [$progress, $habitCreated];
    }

    /** Cocher (ou décocher) un jour. Cocher coche aussi le rituel du jour. */
    public function markDay(ReadingPlanProgress $progress, int $day, bool $done): void
    {
        if ($day < 1 || $day > self::PLANS[$progress->getPlan()][2]) {
            throw new \InvalidArgumentException('Jour inconnu.');
        }
        $progress->markDay($day, $done);
        if ($done && ($habit = $progress->getHabit())) {
            $today = new \DateTime('today');
            $log = null;
            foreach ($habit->getLogs() as $l) {
                if ($l->getDate()->format('Y-m-d') === $today->format('Y-m-d')) {
                    $log = $l;
                }
            }
            if (!$log) {
                $log = (new HabitLog())->setDate($today);
                $habit->addLog($log);
                $this->em->persist($log);
            }
            $log->setStatus(true);
        }
        $total = self::PLANS[$progress->getPlan()][2];
        $progress->setFinishedAt(\count($progress->getDoneDays()) >= $total ? new \DateTimeImmutable() : null);
        $this->em->flush();
    }

    public function stop(ReadingPlanProgress $progress): void
    {
        $progress->setStoppedAt(new \DateTimeImmutable());
        $this->em->flush();
    }

    /**
     * Où en est la personne : jour à lire (le premier non lu), jour attendu à la date du jour, retard, avancement.
     *
     * @return array{key: string, title: string, total: int, done: int, next: ?int, expected: int, behind: int, percent: int, nextChapters: list<array{0: string, 1: int}>, nextLabel: ?string}
     */
    public function status(ReadingPlanProgress $p, ?\DateTimeImmutable $today = null): array
    {
        $today ??= new \DateTimeImmutable('today');
        [$title, , $total] = self::PLANS[$p->getPlan()];
        $next = null;
        for ($d = 1; $d <= $total; ++$d) {
            if (!$p->isDone($d)) {
                $next = $d;
                break;
            }
        }
        $expected = min($total, max(1, (int) $p->getStartedOn()->diff($today)->days + 1));
        $done = \count($p->getDoneDays());
        $chapters = $next ? $this->calendar($p->getPlan())[$next - 1] : [];

        return [
            'key' => $p->getPlan(), 'title' => $title, 'total' => $total, 'done' => $done, 'next' => $next,
            // Retard : jours prévus avant aujourd'hui et pas encore lus (le jour à lire est en retard s'il est avant le jour attendu)
            'expected' => $expected, 'behind' => $next ? max(0, $expected - $next) : 0,
            'percent' => (int) floor(100 * $done / $total), 'nextChapters' => $chapters, 'nextLabel' => $chapters ? self::label($chapters) : null,
        ];
    }
}
