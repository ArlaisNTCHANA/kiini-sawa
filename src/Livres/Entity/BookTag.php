<?php

namespace App\Livres\Entity;

use App\Compte\Entity\User;
use App\Livres\Repository\BookTagRepository;
use Doctrine\ORM\Mapping as ORM;

/** Étiquette libre d'une personne pour classer ses livres (« leadership », « à offrir »…). */
#[ORM\Entity(repositoryClass: BookTagRepository::class)]
#[ORM\Table(name: 'book_tag')]
#[ORM\UniqueConstraint(name: 'uniq_book_tag_user_name', columns: ['user_id', 'name'])]
class BookTag
{
    /** Suggestions de départ : les six plans, puis quelques thèmes simples. */
    public const SUGGESTIONS = [
        'Plan de Vie', 'Plan de Croissance', 'Plan de Développement personnel', 'Plan d\'Hygiène de vie',
        'Plan d\'Intendance', 'Plan de Transmission', 'Foi', 'Famille', 'Finances', 'Santé', 'Travail',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(length: 60)]
    private string $name = '';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = self::normalize($name);

        return $this;
    }

    /** Espaces resserrés, 60 caractères au plus. */
    public static function normalize(string $name): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $name)), 0, 60);
    }
}
