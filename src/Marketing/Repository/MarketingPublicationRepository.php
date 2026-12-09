<?php

namespace App\Marketing\Repository;

use App\Marketing\Entity\MarketingPublication;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<MarketingPublication> */
class MarketingPublicationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MarketingPublication::class);
    }

    /** @return array<string, array<string, MarketingPublication>> idée => réseau => suivi */
    public function byIdea(): array
    {
        $out = [];
        foreach ($this->findAll() as $p) {
            $out[$p->getIdea()][$p->getNetwork()] = $p;
        }

        return $out;
    }
}
