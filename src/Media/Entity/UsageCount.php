<?php

namespace App\Media\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ouvertures d'une rubrique de l'application, par jour (Admin › Utilisation, 04/12/2026).
 * Un simple total : ni compte, ni adresse IP, ni cookie. On sait que le Journal a été ouvert 37 fois le 4 décembre,
 * jamais par qui. Rubrique : clé de UsageReport::SECTIONS, ou « livre:<chapitre> » pour un chapitre du livre KIINI.
 */
#[ORM\Entity]
#[ORM\Table(name: 'usage_count')]
class UsageCount
{
    #[ORM\Id]
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $day;

    #[ORM\Id]
    #[ORM\Column(length: 60)]
    private string $section;

    #[ORM\Column(options: ['default' => 0])]
    private int $hits = 0;

    public function getDay(): \DateTimeImmutable { return $this->day; }

    public function getSection(): string { return $this->section; }

    public function getHits(): int { return $this->hits; }
}
