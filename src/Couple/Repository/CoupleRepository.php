<?php

namespace App\Couple\Repository;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Couple>
 */
class CoupleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Couple::class);
    }

    /** Espace couple de l'utilisateur (actif ou en attente qu'il a créé). */
    public function findFor(User $user): ?Couple
    {
        return $this->createQueryBuilder('c')
            ->where('c.partnerA = :u OR c.partnerB = :u')->setParameter('u', $user)
            ->orderBy('c.id', 'DESC')->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }

    /**
     * Invitation en attente adressée à l'adresse e-mail de ce membre (08/12/2026) : la plus récente, d'un autre membre,
     * pas encore rejointe. Permet de la montrer sur sa page Couple, sans dépendre du lien de l'e-mail.
     */
    public function findPendingInvitationFor(User $user): ?Couple
    {
        $email = mb_strtolower(trim((string) $user->getEmail()));
        if ('' === $email) {
            return null;
        }

        return $this->createQueryBuilder('c')
            ->where('c.partnerB IS NULL')->andWhere('c.invitedEmail = :email')->andWhere('c.partnerA <> :u')
            ->setParameter('email', $email)->setParameter('u', $user)
            ->orderBy('c.id', 'DESC')->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }
}
