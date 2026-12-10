<?php

namespace App\Couple\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Catalogue des paquets de cartes « Nos jeux à deux » (lu depuis content/couple/jeux.yaml).
 * Permet d'ajouter de nouveaux paquets au fil des saisons sans modifier le code PHP.
 */
final class CoupleGameCatalog
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $decks = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/content/couple/jeux.yaml')] private readonly string $path,
    ) {
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        if (null !== $this->decks) {
            return $this->decks;
        }
        $raw = is_file($this->path) ? Yaml::parseFile($this->path) : [];
        $out = [];
        foreach ($raw['decks'] ?? [] as $deck) {
            if (!\is_array($deck) || empty($deck['code']) || empty($deck['questions'])) {
                continue;
            }
            $out[(string) $deck['code']] = $deck;
        }

        return $this->decks = $out;
    }

    /** @return array<string, mixed>|null */
    public function find(string $code): ?array
    {
        return $this->all()[$code] ?? null;
    }
}
