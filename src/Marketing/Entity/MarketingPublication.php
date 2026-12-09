<?php

namespace App\Marketing\Entity;

use App\Marketing\Repository\MarketingPublicationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ce que l'administrateur a fait d'une idée de publication sur un réseau (09/12/2026) : date prévue, date de
 * publication, texte retouché. Les idées elles-mêmes vivent dans `content/marketing/publications.yaml` (versionné) :
 * la base ne garde que le suivi, comme les Textes du site ne gardent que les modifications.
 */
#[ORM\Entity(repositoryClass: MarketingPublicationRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_marketing_idea_network', columns: ['idea', 'network'])]
class MarketingPublication
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80)]
    private string $idea;

    #[ORM\Column(length: 12)]
    private string $network;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $plannedOn = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publishedOn = null;

    /** Texte retouché par l'administrateur (null : le texte d'origine du fichier). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $text = null;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $idea, string $network)
    {
        $this->idea = $idea;
        $this->network = $network;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getIdea(): string { return $this->idea; }
    public function getNetwork(): string { return $this->network; }
    public function getPlannedOn(): ?\DateTimeImmutable { return $this->plannedOn; }
    public function getPublishedOn(): ?\DateTimeImmutable { return $this->publishedOn; }
    public function getText(): ?string { return $this->text; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    public function setPlannedOn(?\DateTimeImmutable $date): static
    {
        $this->plannedOn = $date;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function setPublishedOn(?\DateTimeImmutable $date): static
    {
        $this->publishedOn = $date;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public function setText(?string $text): static
    {
        $text = null !== $text ? trim(str_replace("\r\n", "\n", $text)) : null;
        $this->text = '' === $text ? null : $text;
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }
}
