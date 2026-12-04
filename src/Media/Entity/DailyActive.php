<?php

namespace App\Media\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Nombre de membres venus dans l'application, par jour (Admin › Utilisation, 04/12/2026).
 * Un simple total : à la première visite du jour d'un membre, on ajoute 1, sans garder qui.
 */
#[ORM\Entity]
#[ORM\Table(name: 'daily_active')]
class DailyActive
{
    #[ORM\Id]
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $day;

    #[ORM\Column(options: ['default' => 0])]
    private int $members = 0;

    public function getDay(): \DateTimeImmutable { return $this->day; }

    public function getMembers(): int { return $this->members; }
}
