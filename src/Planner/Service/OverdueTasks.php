<?php

namespace App\Planner\Service;

use App\Compte\Entity\User;
use App\Planner\Entity\PlannerTask;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Tâches de l'Agenda restées en retard (non faites, datées d'avant aujourd'hui). « Repartir en paix » (10/12/2026,
 * audit) : au retour après une absence, le membre peut les remettre à aujourd'hui d'un clic, sans rien supprimer.
 */
final class OverdueTasks
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function count(User $user, \DateTimeImmutable $today): int
    {
        return (int) $this->query($user, $today)->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();
    }

    /** Remet chaque tâche en retard à aujourd'hui, à la même heure si elle en avait une. Renvoie le nombre de tâches. */
    public function moveToToday(User $user, \DateTimeImmutable $today): int
    {
        $today = $today->setTime(0, 0);
        /** @var list<PlannerTask> $tasks */
        $tasks = $this->query($user, $today)->getQuery()->getResult();
        foreach ($tasks as $task) {
            $task->setDate(self::onDay($task->getDate(), $today));
            if (null !== $task->getStartTime()) {
                $task->setStartTime(self::onDay($task->getStartTime(), $today));
            }
            if (null !== $task->getEndTime()) {
                $task->setEndTime(self::onDay($task->getEndTime(), $today));
            }
        }
        $this->em->flush();

        return \count($tasks);
    }

    private function query(User $user, \DateTimeImmutable $today): \Doctrine\ORM\QueryBuilder
    {
        return $this->em->getRepository(PlannerTask::class)->createQueryBuilder('t')
            ->andWhere('t.user = :user')
            ->andWhere('t.isCompleted = false')
            ->andWhere('t.date < :today')
            ->setParameter('user', $user)
            ->setParameter('today', $today->setTime(0, 0));
    }

    /** Même heure, autre jour (le champ est un DateTime modifiable). */
    private static function onDay(\DateTimeInterface $moment, \DateTimeImmutable $day): \DateTime
    {
        return new \DateTime($day->format('Y-m-d').' '.$moment->format('H:i:s'));
    }
}
