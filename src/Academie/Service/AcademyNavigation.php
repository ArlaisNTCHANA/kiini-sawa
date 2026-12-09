<?php

namespace App\Academie\Service;

use App\Academie\Entity\Course;
use App\Academie\Entity\CourseEnrollment;
use App\Academie\Entity\Lesson;
use App\Compte\Entity\User;

/**
 * Le cadre de l'Académie (09/12/2026, « A à E OK ») : les pièces et ce qui y attend (« Reprendre : séance 3 »,
 * « Séance du jour disponible »…), et, dans un parcours, son sommaire (étapes, séances faites, celle du moment) avec
 * l'état du rythme choisi. Textes : codes `academie.cadre.*` (passés à t() dans les gabarits).
 */
final class AcademyNavigation
{
    public function __construct(private readonly AcademyCatalog $catalog)
    {
    }

    /** @return array{inProgress: list<CourseEnrollment>, completed: list<CourseEnrollment>, lessonsDone: int} */
    public function overview(User $user): array
    {
        $enrollments = array_values($this->catalog->visibleFor($user)['enrollments']);
        usort($enrollments, fn (CourseEnrollment $a, CourseEnrollment $b) => $b->getLastActivityAt() <=> $a->getLastActivityAt());

        return [
            'inProgress' => array_values(array_filter($enrollments, fn (CourseEnrollment $e) => !$e->isCompleted())),
            'completed' => array_values(array_filter($enrollments, fn (CourseEnrollment $e) => $e->isCompleted())),
            'lessonsDone' => array_sum(array_map(fn (CourseEnrollment $e) => $e->progress()['done'], $enrollments)),
        ];
    }

    /**
     * Les pièces de l'Académie, avec ce qui y attend.
     *
     * @return list<array{key: string, label: string, short: string, route: string, icon: string, hint: ?array}>
     */
    public function rooms(User $user, ?\DateTimeImmutable $today = null): array
    {
        $today ??= new \DateTimeImmutable('today');
        $overview = $this->overview($user);
        $mine = null;
        foreach ($overview['inProgress'] as $e) {
            if ($this->paceState($e, $today)['due']) {
                $mine = self::hint('seance_du_jour', 'Séance du jour disponible', 'action');
                break;
            }
        }
        if (null === $mine && [] !== $overview['inProgress']) {
            $e = $overview['inProgress'][0];
            $next = $e->nextLesson();
            $mine = null !== $next
                ? self::hint($e->getCourse()->isPlanJourney() ? 'reprendre_seance' : 'reprendre_lecon', $e->getCourse()->isPlanJourney() ? 'Reprendre : séance {n}' : 'Reprendre : leçon {n}', 'calm', ['n' => $e->progress()['done'] + 1])
                : null;
        }
        if (null === $mine && [] !== $overview['completed']) {
            $n = \count($overview['completed']);
            $mine = 1 === $n ? self::hint('termine', '1 parcours terminé', 'calm') : self::hint('termines', '{n} parcours terminés', 'calm', ['n' => $n]);
        }
        $count = \count(array_filter($this->catalog->visibleFor($user)['courses'], fn (Course $c) => $c->isPublished()));

        return [
            ['key' => 'mes_parcours', 'label' => 'Mes parcours', 'short' => 'Les miens', 'route' => 'app_academie_mine', 'icon' => 'bookmark', 'hint' => $mine],
            ['key' => 'parcours', 'label' => 'Tous les parcours', 'short' => 'Parcours', 'route' => 'app_academie', 'icon' => 'graduation-cap',
                'hint' => $count > 0 ? self::hint('nombre', '{n} parcours', 'calm', ['n' => $count]) : null],
            ['key' => 'commencer', 'label' => 'Par où commencer', 'short' => 'Débuter', 'route' => 'app_academie_start', 'icon' => 'compass',
                'hint' => [] === $overview['inProgress'] && [] === $overview['completed'] ? self::hint('conseil', 'Le bon premier pas', 'calm') : null],
        ];
    }

    /**
     * Le sommaire d'un parcours : étapes, séances et leur état (faite, ici, à faire maintenant, à venir, réservée à PRO).
     *
     * @return list<array{title: string, lessons: list<array{lesson: Lesson, state: string, open: bool}>}>
     */
    public function outline(User $user, Course $course, ?CourseEnrollment $enrollment, ?Lesson $current): array
    {
        $locked = $this->catalog->isLocked($user, $course);
        $upcoming = $enrollment?->nextLesson() ?? ($course->getLessons(true)[0] ?? null);
        $modules = [];
        foreach ($course->getModules() as $module) {
            $lessons = [];
            foreach ($module->getLessons() as $lesson) {
                if (!$lesson->isVisible()) {
                    continue;
                }
                $state = match (true) {
                    $locked => 'locked',
                    null !== $current && $lesson->getId() === $current->getId() => 'here',
                    true === $enrollment?->hasCompleted($lesson) => 'done',
                    null !== $upcoming && $lesson->getId() === $upcoming->getId() => 'next',
                    default => 'later',
                };
                // Comme la ligne de métro : on ouvre ce qui est fait, la séance du moment et la suivante à faire
                $lessons[] = ['lesson' => $lesson, 'state' => $state, 'open' => \in_array($state, ['here', 'done', 'next'], true)
                    || (!$course->isPlanJourney() && 'later' === $state)];
            }
            if ([] !== $lessons) {
                $modules[] = ['title' => $module->getTitle(), 'lessons' => $lessons];
            }
        }

        return $modules;
    }

    /**
     * Où en est le rythme choisi (e-mails) : séance du jour à faire, déjà faite, ou prochain jour prévu.
     *
     * @return array{due: bool, hint: ?array}
     */
    public function paceState(?CourseEnrollment $e, ?\DateTimeImmutable $today = null): array
    {
        $today ??= new \DateTimeImmutable('today');
        if (null === $e) {
            return ['due' => false, 'hint' => null];
        }
        if ($e->isCompleted()) {
            return ['due' => false, 'hint' => self::hint('parcours_termine', 'Parcours terminé', 'calm')];
        }
        if (!$e->isPaced()) {
            return ['due' => false, 'hint' => null];
        }
        $doneToday = [] !== array_filter($e->getCompletions()->toArray(), fn ($c) => $c->getCompletedAt() >= $today);
        if (!$doneToday && $e->isPaceDay($today)) {
            return ['due' => true, 'hint' => self::hint('seance_du_jour', 'Séance du jour disponible', 'action')];
        }
        for ($i = 1; $i <= 7; ++$i) {
            $day = $today->modify("+$i day");
            if ($e->isPaceDay($day)) {
                return ['due' => false, 'hint' => 1 === $i
                    ? self::hint('prochaine_demain', 'Prochaine séance demain', 'calm')
                    : self::hint('prochaine_jour', 'Prochaine séance {jour}', 'calm', ['jour' => self::DAYS[(int) $day->format('N')]])];
            }
        }

        return ['due' => false, 'hint' => null];
    }

    private const DAYS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

    private static function hint(string $code, string $text, string $tone, array $vars = []): array
    {
        return ['code' => 'academie.cadre.indice.'.$code, 'text' => $text, 'vars' => $vars, 'tone' => $tone];
    }
}
