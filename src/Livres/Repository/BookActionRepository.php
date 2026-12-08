<?php

namespace App\Livres\Repository;

use App\Compte\Entity\User;
use App\Livres\Entity\BookAction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<BookAction> */
class BookActionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BookAction::class);
    }

    /**
     * Actions de lecture rattachées à un plan (encadré « Tirées de mes lectures » de la page du plan) : à faire d'abord.
     *
     * @return list<BookAction>
     */
    public function forPlan(User $user, string $plan, int $limit = 20): array
    {
        return $this->createQueryBuilder('a')
            ->join('a.book', 'b')->addSelect('b')
            ->where('b.user = :user')->andWhere('a.plan = :plan')
            ->setParameter('user', $user)->setParameter('plan', $plan)
            ->addSelect('CASE WHEN a.doneAt IS NULL THEN 0 ELSE 1 END AS HIDDEN ord')
            ->orderBy('ord', 'ASC')->addOrderBy('a.createdAt', 'DESC')
            ->setMaxResults($limit)->getQuery()->getResult();
    }

    public function own(User $user, int $id): ?BookAction
    {
        return $this->createQueryBuilder('a')->join('a.book', 'b')
            ->where('a.id = :id')->andWhere('b.user = :user')
            ->setParameter('id', $id)->setParameter('user', $user)
            ->getQuery()->getOneOrNullResult();
    }
}
