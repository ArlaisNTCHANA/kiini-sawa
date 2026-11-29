<?php

namespace App\Personnalite\Psychometrie;

/**
 * Questionnaire DISC KIINI SAWA (modèle de W. M. Marston, 1928) : 24 blocs de 4 mots, un par dimension.
 * Pour chaque bloc, on choisit le mot qui nous ressemble le PLUS et celui qui nous ressemble le MOINS.
 *
 * - « Le plus » → profil adapté (ce que l'on montre en contexte) ;
 * - « Le moins », inversé → profil naturel (spontané, qui ressort sous pression) ;
 * - l'écart entre les deux → l'effort d'adaptation.
 *
 * Mots rédigés pour KIINI SAWA (aucun questionnaire commercial n'est repris). Clé de réponse : « disc:{bloc} ».
 */
final class DiscBank
{
    public const LETTERS = ['D', 'I', 'S', 'C'];

    /** Écart minimal (en nombre de choix sur 24) pour qu'un ordre entre deux dimensions compte. */
    public const TOLERANCE = 1;

    /** En dessous, les réponses sont trop dispersées pour lire un écart (au hasard : 0,13 environ ; profil net : 0,35 et plus). */
    public const MIN_CLARITY = 0.2;

    /**
     * Scores à jour d'une passation : les passations antérieures au calcul du 29/11/2026 (sans « v ») sont recalculées à
     * partir des réponses enregistrées. Rien n'est réécrit en base.
     */
    public static function current(array $scores, array $answers): array
    {
        return ($scores['v'] ?? 1) >= 2 || [] === $answers ? $scores : self::score($answers);
    }

    /** Bloc => [D, I, S, C] */
    public const BLOCKS = [
        1 => ['Décidé', 'Enthousiaste', 'Patient', 'Précis'],
        2 => ['Direct', 'Sociable', 'Fidèle', 'Méthodique'],
        3 => ['Audacieux', 'Expressif', 'Calme', 'Prudent'],
        4 => ['Exigeant', 'Optimiste', 'Conciliant', 'Rigoureux'],
        5 => ['Compétitif', 'Spontané', 'Loyal', 'Analytique'],
        6 => ['Volontaire', 'Chaleureux', 'Serviable', 'Organisé'],
        7 => ['Combatif', 'Persuasif', 'Accommodant', 'Perfectionniste'],
        8 => ['Affirmé', 'Joyeux', 'Posé', 'Consciencieux'],
        9 => ['Ambitieux', 'Communicatif', 'Constant', 'Logique'],
        10 => ['Indépendant', 'Inspirant', 'À l\'écoute', 'Factuel'],
        11 => ['Pressé d\'agir', 'Charmeur', 'Bienveillant', 'Minutieux'],
        12 => ['Entreprenant', 'Convaincant', 'Tolérant', 'Exact'],
        13 => ['Tenace', 'Animé', 'Paisible', 'Réfléchi'],
        14 => ['Franc', 'Démonstratif', 'Coopératif', 'Discipliné'],
        15 => ['Autoritaire', 'Populaire', 'Modeste', 'Sceptique'],
        16 => ['Rapide à trancher', 'Créatif', 'Régulier', 'Prévoyant'],
        17 => ['Conquérant', 'Divertissant', 'Doux', 'Vigilant'],
        18 => ['Résolu', 'Ouvert aux autres', 'Stable', 'Structuré'],
        19 => ['Intrépide', 'Ludique', 'Dévoué', 'Objectif'],
        20 => ['Fonceur', 'Rayonnant', 'Arrangeant', 'Soigneux'],
        21 => ['Énergique', 'Bavard', 'Prévisible', 'Cartésien'],
        22 => ['Meneur', 'Fédérateur', 'Solidaire', 'Expert'],
        23 => ['Impatient', 'Impulsif', 'Hésitant', 'Critique'],
        24 => ['Dominant', 'Influent', 'Rassurant', 'Respectueux des règles'],
    ];

    /**
     * Mots d'un bloc dans un ordre qui varie d'un bloc à l'autre (pour ne pas toujours voir D en premier).
     *
     * @return list<array{letter: string, word: string}>
     */
    public static function shuffled(int $block): array
    {
        $words = array_map(fn ($l, $w) => ['letter' => $l, 'word' => $w], self::LETTERS, Content::get('disc.words')[$block]);
        $offset = ($block * 3) % 4;

        return array_merge(\array_slice($words, $offset), \array_slice($words, 0, $offset));
    }

    /**
     * Scores : « adapté » (le plus) et « naturel » (le moins, inversé), en parts de 100.
     *
     * @param array<string, string> $answers « disc:{bloc} » => deux lettres : le plus puis le moins (ex. « DS »)
     *
     * @return array{adapted: array<string, int>, natural: array<string, int>, most: array<string, int>, least: array<string, int>, primary: string, secondary: ?string, adaptedPrimary: string, gap: int, shifts: array<string, int>}
     */
    public static function score(array $answers): array
    {
        $most = $least = array_fill_keys(self::LETTERS, 0);
        foreach ($answers as $pair) {
            ++$most[$pair[0]];
            ++$least[$pair[1]];
        }
        $n = \count($answers) ?: 1;
        $adapted = self::shares($most);
        $naturalCounts = array_map(fn ($l) => $n - $l, $least);
        $natural = self::shares($naturalCounts);
        [$gap, $shifts, $clear] = self::adaptation($most, $least, $n);
        // Ordre du profil naturel ; à égalité, la dimension la plus souvent choisie en « le plus » l'emporte
        $keys = self::LETTERS;
        usort($keys, fn ($x, $y) => [$naturalCounts[$y], $most[$y]] <=> [$naturalCounts[$x], $most[$x]]);
        $order = array_combine($keys, array_map(fn ($l) => $natural[$l], $keys));
        $adaptedOrder = $adapted;
        arsort($adaptedOrder);

        return [
            'adapted' => $adapted, 'natural' => $natural, 'most' => $most, 'least' => $least,
            'primary' => $keys[0],
            // Deuxième dimension retenue si elle est nettement présente
            'secondary' => $order[$keys[1]] >= 25 ? $keys[1] : null,
            'adaptedPrimary' => array_key_first($adaptedOrder),
            'gap' => $gap,
            'shifts' => $shifts,
            'clear' => $clear,
            'v' => 2,
        ];
    }

    /**
     * Écart entre profil naturel et profil adapté (calcul du 29/11/2026).
     *
     * Les deux profils ne sont pas sur la même échelle : l'adapté (« le plus ») va de 0 à 100 %, le naturel (« le moins »
     * inversé) de 0 à 33 %. Les comparer point par point gonflait l'écart chez toute personne au profil net (une personne
     * qui répond de façon parfaitement cohérente obtenait « écart marqué »). On compare donc l'ORDRE des dimensions :
     * pour chacune des 6 paires (D-I, D-S…), on regarde si le profil adapté et le profil naturel les classent en sens
     * inverse, chacun avec un écart d'au moins TOLERANCE choix. Égalités et petites différences ne comptent pas.
     *
     * - gap : part des paires inversées, de 0 à 100 (0, 17, 33, 50…) ;
     * - shifts : pour chaque dimension, paires où elle passe devant (+1) ou derrière (-1) dans le profil adapté ;
     * - clear : les réponses dessinent-elles des préférences nettes ? Sinon l'écart n'est pas lisible (réponses très
     *   dispersées, ou passées trop vite).
     *
     * @param array<string, int> $most  nombre de « le plus » par dimension
     * @param array<string, int> $least nombre de « le moins » par dimension
     *
     * @return array{0: int, 1: array<string, int>, 2: bool}
     */
    public static function adaptation(array $most, array $least, int $n): array
    {
        $shifts = array_fill_keys(self::LETTERS, 0);
        $pairs = $inverted = 0;
        foreach (self::LETTERS as $i => $x) {
            foreach (\array_slice(self::LETTERS, $i + 1) as $y) {
                ++$pairs;
                $adapted = $most[$x] - $most[$y];      // > 0 : x devant y dans le profil adapté
                $natural = $least[$y] - $least[$x];    // > 0 : x devant y dans le profil naturel
                if ($adapted >= self::TOLERANCE && $natural <= -self::TOLERANCE) {
                    ++$inverted;
                    ++$shifts[$x];
                    --$shifts[$y];
                } elseif ($adapted <= -self::TOLERANCE && $natural >= self::TOLERANCE) {
                    ++$inverted;
                    ++$shifts[$y];
                    --$shifts[$x];
                }
            }
        }
        // Netteté : distance de chaque profil à des réponses données au hasard (0 : aucune préférence)
        $spread = fn (array $deviations) => sqrt(array_sum(array_map(fn ($d) => $d * $d, $deviations))) / max(1, $n);
        $clarity = min(
            $spread(array_map(fn ($c) => $c - $n / 4, $most)),
            $spread(array_map(fn ($c) => $n / 4 - $c, $least)),
        );

        return [(int) round(100 * $inverted / $pairs), $shifts, $clarity >= self::MIN_CLARITY];
    }

    /** @param array<string, int> $counts @return array<string, int> parts entières dont la somme fait 100 */
    private static function shares(array $counts): array
    {
        $total = array_sum($counts) ?: 1;
        $shares = array_map(fn ($c) => (int) round(100 * $c / $total), $counts);
        // Ajustement d'arrondi sur la plus grande part
        $shares[array_search(max($shares), $shares, true)] += 100 - array_sum($shares);

        return $shares;
    }
}
