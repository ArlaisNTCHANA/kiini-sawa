<?php

namespace App\Personnalite\Psychometrie;

/**
 * « Le regard de mon conjoint » (RFC-003, 10/12/2026) : questionnaire court rempli sur l'autre.
 *
 * - Une phrase par facette (29), prise dans la banque IPIP (IpipItemBank) et réécrite à la troisième personne avec le
 *   prénom ({prenom}). Le sens (direct ou inversé) reste celui de l'item d'origine : le calcul est celui de
 *   l'autoportrait (Scorer::ipip), donc les deux sont comparables par dimension. Une phrase par facette ne suffit pas
 *   pour juger une facette seule : on ne montre que les 5 dimensions, le type et le style.
 * - « Comment je pense que tu me vois » (lot R3) : les mêmes 29 phrases au « vous », sans le DISC.
 * - 8 blocs DISC (mêmes mots que le test, Content::get('disc.words')) : le mot qui lui ressemble le plus / le moins.
 *
 * Textes modifiables dans Admin › Textes des tests (source « couple.regard ») ; numéros d'items et blocs dans le code.
 */
final class ObserverItemBank
{
    /** Facette => numéro de l'item IPIP d'origine (sens et calcul repris de IpipItemBank::ITEMS). */
    public const ITEM_OF_FACET = [
        'N1' => 1, 'N2' => 5, 'N3' => 11, 'N4' => 13, 'N5' => 17, 'N6' => 24,
        'E1' => 25, 'E2' => 30, 'E3' => 33, 'E4' => 38, 'E5' => 42, 'E6' => 46,
        'O1' => 49, 'O2' => 54, 'O3' => 58, 'O4' => 63, 'O5' => 68,
        'A1' => 76, 'A2' => 77, 'A3' => 82, 'A4' => 86, 'A5' => 92, 'A6' => 94,
        'C1' => 97, 'C2' => 104, 'C3' => 105, 'C4' => 110, 'C5' => 116, 'C6' => 119,
    ];

    /** Blocs DISC retenus (comportements qui se voient de dehors). */
    public const DISC_BLOCKS = [1, 2, 3, 6, 8, 9, 13, 14];

    /** Phrases par page du questionnaire. */
    public const PER_PAGE = 6;

    /** Textes de référence (modifiables). */
    public const TEXTS = [
        'items' => [
            'N1' => '{prenom} se fait du souci pour beaucoup de choses.',
            'N2' => '{prenom} se met facilement en colère.',
            'N3' => '{prenom} a souvent le moral à zéro.',
            'N4' => '{prenom} a du mal à aller vers les autres.',
            'N5' => 'Il arrive à {prenom} de faire des excès.',
            'N6' => '{prenom} reste calme sous la pression.',
            'E1' => '{prenom} se fait facilement des amis.',
            'E2' => 'En soirée, {prenom} parle avec beaucoup de gens différents.',
            'E3' => '{prenom} prend les choses en main.',
            'E4' => '{prenom} est toujours en mouvement.',
            'E5' => '{prenom} recherche l\'aventure.',
            'E6' => '{prenom} s\'amuse beaucoup.',
            'O1' => '{prenom} a une imagination débordante.',
            'O2' => '{prenom} voit de la beauté là où d\'autres ne la remarquent pas.',
            'O3' => '{prenom} ressent les émotions des autres.',
            'O4' => '{prenom} n\'aime pas le changement.',
            'O5' => 'Les discussions d\'idées n\'intéressent pas {prenom}.',
            'A1' => '{prenom} se méfie des gens.',
            'A2' => '{prenom} se sert des autres pour arriver à ses fins.',
            'A3' => '{prenom} adore aider les autres.',
            'A4' => 'Il arrive à {prenom} de crier sur les gens.',
            'A5' => '{prenom} se vante de ses qualités.',
            'A6' => '{prenom} a de la compassion pour ceux qui ont moins de chance.',
            'C1' => '{prenom} mène ses tâches à bien.',
            'C2' => '{prenom} laisse traîner ses affaires.',
            'C3' => '{prenom} tient ses promesses.',
            'C4' => '{prenom} travaille dur.',
            'C5' => '{prenom} a du mal à se mettre au travail.',
            'C6' => '{prenom} se précipite.',
        ],
        // « Comment je pense que tu me vois » (lot R3) : les mêmes phrases, sur soi, comme l'autre y répondrait
        'guess' => [
            'N1' => 'Vous vous faites du souci pour beaucoup de choses.',
            'N2' => 'Vous vous mettez facilement en colère.',
            'N3' => 'Vous avez souvent le moral à zéro.',
            'N4' => 'Vous avez du mal à aller vers les autres.',
            'N5' => 'Il vous arrive de faire des excès.',
            'N6' => 'Vous restez calme sous la pression.',
            'E1' => 'Vous vous faites facilement des amis.',
            'E2' => 'En soirée, vous parlez avec beaucoup de gens différents.',
            'E3' => 'Vous prenez les choses en main.',
            'E4' => 'Vous êtes toujours en mouvement.',
            'E5' => 'Vous recherchez l\'aventure.',
            'E6' => 'Vous vous amusez beaucoup.',
            'O1' => 'Vous avez une imagination débordante.',
            'O2' => 'Vous voyez de la beauté là où d\'autres ne la remarquent pas.',
            'O3' => 'Vous ressentez les émotions des autres.',
            'O4' => 'Vous n\'aimez pas le changement.',
            'O5' => 'Les discussions d\'idées ne vous intéressent pas.',
            'A1' => 'Vous vous méfiez des gens.',
            'A2' => 'Vous vous servez des autres pour arriver à vos fins.',
            'A3' => 'Vous adorez aider les autres.',
            'A4' => 'Il vous arrive de crier sur les gens.',
            'A5' => 'Vous vous vantez de vos qualités.',
            'A6' => 'Vous avez de la compassion pour ceux qui ont moins de chance.',
            'C1' => 'Vous menez vos tâches à bien.',
            'C2' => 'Vous laissez traîner vos affaires.',
            'C3' => 'Vous tenez vos promesses.',
            'C4' => 'Vous travaillez dur.',
            'C5' => 'Vous avez du mal à vous mettre au travail.',
            'C6' => 'Vous vous précipitez.',
        ],
        'scale' => [
            1 => 'Pas du tout vrai',
            2 => 'Plutôt pas vrai',
            3 => 'Ni l\'un ni l\'autre',
            4 => 'Plutôt vrai',
            5 => 'Tout à fait vrai',
        ],
    ];

    /** Facettes dans l'ordre du questionnaire (dimensions mêlées, pour ne pas enchaîner six phrases sur le même thème). */
    public static function order(): array
    {
        $byDomain = [];
        foreach (array_keys(self::ITEM_OF_FACET) as $facet) {
            $byDomain[$facet[0]][] = $facet;
        }
        $out = [];
        for ($i = 0; $i < 6; ++$i) {
            foreach (['E', 'A', 'C', 'N', 'O'] as $d) {
                if (isset($byDomain[$d][$i])) {
                    $out[] = $byDomain[$d][$i];
                }
            }
        }

        return $out;
    }

    public static function pages(): int
    {
        return (int) ceil(\count(self::ITEM_OF_FACET) / self::PER_PAGE) + 1; // + la page DISC
    }

    /** Facettes d'une page (1 à pages() - 1). */
    public static function facetsOfPage(int $page): array
    {
        return \array_slice(self::order(), ($page - 1) * self::PER_PAGE, self::PER_PAGE);
    }

    public static function text(string $facet, string $name): string
    {
        return str_replace('{prenom}', $name, Content::get('couple.regard')['items'][$facet]);
    }

    /** Phrase de la supposition (« vous ») : même item, même sens. */
    public static function guessText(string $facet): string
    {
        return Content::get('couple.regard')['guess'][$facet];
    }
}
