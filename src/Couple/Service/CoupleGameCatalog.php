<?php

namespace App\Couple\Service;

use App\Contenu\Service\EditableTextProvider;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Catalogue des paquets de cartes « Nos jeux à deux » (lu depuis content/couple/jeux.yaml).
 * Permet d'ajouter de nouveaux paquets au fil des saisons sans modifier le code PHP.
 * Titres et cartes sont modifiables dans Admin › Textes du site (codes couple.jeux.<paquet>.…) : le fichier garde
 * le texte d'origine, CoupleGameService::decks() applique les modifications.
 */
final class CoupleGameCatalog implements EditableTextProvider
{
    /** Champs d'un paquet et d'une carte qui sont modifiables, avec leur nom dans le code du texte. */
    public const DECK_FIELDS = ['title' => 'titre', 'subtitle' => 'sous_titre'];
    public const CARD_FIELDS = ['tone' => 'theme', 'self' => 'moi', 'guess' => 'devine'];

    /** Les 3 catégories de jeux de couple (11/12/2026). */
    public const CATEGORIES = [
        'memories' => [
            'title' => 'Souvenirs & espérances communes',
            'subtitle' => 'Le passé qui vous a construits et l\'avenir que vous rêvez ensemble : chacun écrit sa réponse, puis vous comparez côte à côte, sans devinette.',
            'icon' => 'book-heart',
            'mode' => 'compare',
        ],
        'knowledge' => [
            'title' => 'Connaissance de l\'autre',
            'subtitle' => 'Un seul rôle par partie (5 min) : l\'un répond sur lui-même, l\'autre devine, puis vous inversez les rôles.',
            'icon' => 'smile',
            'mode' => 'spotlight',
        ],
        'perspective' => [
            'title' => 'Ce que tu penses de moi',
            'subtitle' => 'Un seul sens par partie : devine ce que ton conjoint remarque et apprécie chez toi, puis découvre sa confidence.',
            'icon' => 'heart',
            'mode' => 'spotlight',
        ],
    ];

    public static function modeOf(array $deck): string
    {
        $cat = (string) ($deck['category'] ?? 'knowledge');

        return self::CATEGORIES[$cat]['mode'] ?? 'spotlight';
    }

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

    public static function code(string $deck, string $field, ?string $card = null): string
    {
        return 'couple.jeux.'.$deck.'.'.(null !== $card ? $card.'.' : '').$field;
    }

    public function editableTexts(): array
    {
        $texts = [];
        foreach ($this->all() as $code => $deck) {
            if (!empty($deck['retired'])) {
                continue; // anciens paquets : plus proposés, inutile de les montrer dans Admin › Textes du site
            }
            foreach (self::DECK_FIELDS as $key => $field) {
                $texts[self::code($code, $field)] = (string) ($deck[$key] ?? '');
            }
            foreach ($deck['questions'] as $q) {
                foreach (self::CARD_FIELDS as $key => $field) {
                    $texts[self::code($code, $field, (string) $q['id'])] = (string) ($q[$key] ?? '');
                }
            }
        }

        return $texts;
    }

    public function editableTextsSource(): string
    {
        return 'content/couple/jeux.yaml';
    }
}
