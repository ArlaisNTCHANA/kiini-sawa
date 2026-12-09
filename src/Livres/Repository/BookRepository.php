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

    /** Tris proposés (09/12/2026) : clé de l'adresse => libellé. */
    public const SORTS = [
        'recent' => 'Activité récente',
        'note' => 'Mieux notés',
        'auteur' => 'Auteur (A à Z)',
        'titre' => 'Titre (A à Z)',
        'fin' => 'Date de fin de lecture',
    ];

    /**
     * Bibliothèque d'une personne : en cours d'abord, puis à lire (les « prochains » en tête), lus, mis de côté.
     * Filtres cumulables (statut, étiquette, plan nourri par les actions), recherche dans les titres, auteurs, notes et
     * citations, et tri.
     *
     * @return list<Book>
     */
    public function library(User $user, ?string $status = null, ?int $tagId = null, ?string $plan = null, ?string $search = null, string $sort = 'recent'): array
    {
        $qb = $this->createQueryBuilder('b')
            ->leftJoin('b.tags', 't')->addSelect('t')
            ->where('b.user = :user')->setParameter('user', $user)
            ->addSelect('CASE WHEN b.nextUpAt IS NULL THEN 1 ELSE 0 END AS HIDDEN nxt');
        // Ordre par défaut : par statut ; un tri choisi vaut pour toute la liste (les étagères regroupent ensuite par statut)
        if ('recent' === $sort || !isset(self::SORTS[$sort])) {
            $qb->addSelect("CASE b.status WHEN 'READING' THEN 0 WHEN 'TO_READ' THEN 1 WHEN 'READ' THEN 2 ELSE 3 END AS HIDDEN ord")->orderBy('ord', 'ASC');
        }
        $qb->addOrderBy('nxt', 'ASC')->addOrderBy('b.nextUpAt', 'ASC');
        match ($sort) {
            'note' => $qb->addSelect('CASE WHEN b.rating IS NULL THEN 1 ELSE 0 END AS HIDDEN unrated')->addOrderBy('unrated', 'ASC')->addOrderBy('b.rating', 'DESC'),
            'auteur' => $qb->addSelect('CASE WHEN b.author IS NULL THEN 1 ELSE 0 END AS HIDDEN noauthor')->addOrderBy('noauthor', 'ASC')->addOrderBy('b.author', 'ASC'),
            'titre' => $qb->addOrderBy('b.title', 'ASC'),
            'fin' => $qb->addSelect('CASE WHEN b.finishedAt IS NULL THEN 1 ELSE 0 END AS HIDDEN unfinished')->addOrderBy('unfinished', 'ASC')->addOrderBy('b.finishedAt', 'DESC'),
            default => null,
        };
        $qb->addOrderBy('b.updatedAt', 'DESC');
        if (null !== $status && isset(Book::STATUSES[$status])) {
            $qb->andWhere('b.status = :status')->setParameter('status', $status);
        }
        if (null !== $tagId) {
            $qb->andWhere(':tag MEMBER OF b.tags')->setParameter('tag', $tagId);
        }
        if (null !== $plan) {
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Livres\Entity\BookAction a WHERE a.book = b AND a.plan = :plan)')->setParameter('plan', $plan);
        }
        $search = null !== $search ? trim($search) : '';
        if ('' !== $search) {
            $like = '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
            $qb->andWhere('b.title LIKE :q OR b.author LIKE :q OR EXISTS (SELECT 1 FROM App\Livres\Entity\BookNote n WHERE n.book = b AND (n.content LIKE :q OR n.comment LIKE :q))')
                ->setParameter('q', $like);
        }

        return $qb->getQuery()->getResult();
    }

    /** Nombre de livres « prochains à lire ». */
    public function countNextUp(User $user): int
    {
        return (int) $this->createQueryBuilder('b')->select('COUNT(b.id)')
            ->where('b.user = :user AND b.nextUpAt IS NOT NULL')->setParameter('user', $user)->getQuery()->getSingleScalarResult();
    }

    /** @return array<int, int> id de l'étiquette => nombre de livres */
    public function countByTag(User $user): array
    {
        $counts = [];
        foreach ($this->createQueryBuilder('b')->select('t.id AS id, COUNT(b.id) AS n')->join('b.tags', 't')
            ->where('b.user = :user')->setParameter('user', $user)->groupBy('t.id')->getQuery()->getArrayResult() as $row) {
            $counts[(int) $row['id']] = (int) $row['n'];
        }

        return $counts;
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
