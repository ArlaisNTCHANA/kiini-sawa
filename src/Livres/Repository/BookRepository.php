<?php

namespace App\Livres\Repository;

use App\Compte\Entity\User;
use App\Livres\Entity\Book;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Book> */
class BookRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Book::class);
    }

    /**
     * Bibliothèque d'une personne : en cours d'abord, puis à lire, lus, mis de côté ; filtres facultatifs.
     *
     * @return list<Book>
     */
    public function library(User $user, ?string $status = null, ?int $tagId = null, ?string $plan = null): array
    {
        $qb = $this->createQueryBuilder('b')
            ->leftJoin('b.tags', 't')->addSelect('t')
            ->where('b.user = :user')->setParameter('user', $user)
            ->addSelect("CASE b.status WHEN 'READING' THEN 0 WHEN 'TO_READ' THEN 1 WHEN 'READ' THEN 2 ELSE 3 END AS HIDDEN ord")
            ->orderBy('ord', 'ASC')->addOrderBy('b.updatedAt', 'DESC');
        if (null !== $status && isset(Book::STATUSES[$status])) {
            $qb->andWhere('b.status = :status')->setParameter('status', $status);
        }
        if (null !== $tagId) {
            $qb->andWhere(':tag MEMBER OF b.tags')->setParameter('tag', $tagId);
        }
        if (null !== $plan) {
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Livres\Entity\BookAction a WHERE a.book = b AND a.plan = :plan)')->setParameter('plan', $plan);
        }

        return $qb->getQuery()->getResult();
    }

    public function own(User $user, int $id): ?Book
    {
        return $this->findOneBy(['id' => $id, 'user' => $user]);
    }

    /** @return array<string, int> statut => nombre de livres */
    public function countByStatus(User $user): array
    {
        $counts = array_fill_keys(array_keys(Book::STATUSES), 0);
        foreach ($this->createQueryBuilder('b')->select('b.status AS s, COUNT(b.id) AS n')
            ->where('b.user = :user')->setParameter('user', $user)->groupBy('b.status')->getQuery()->getArrayResult() as $row) {
            $counts[$row['s']] = (int) $row['n'];
        }

        return $counts;
    }
}
