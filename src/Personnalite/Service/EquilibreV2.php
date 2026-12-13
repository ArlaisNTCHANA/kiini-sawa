<?php

namespace App\Personnalite\Service;

use App\Personnalite\Psychometrie\Content;

/**
 * Équilibre de Vie, version 2 (spécification validée le 13/12/2026) : pour chaque cercle, la satisfaction (0 à 10)
 * et un fait (non noté), puis la place voulue pour la saison, puis 4 questions sur le cercle prioritaire.
 *
 * Le résultat enregistré porte « version: 2 » ; les résultats plus anciens (sept cercles notés de 1 à 10, ou les
 * 8 domaines d'avant le 08/12/2026) restent lus tels quels par SelfAssessmentReport. L'appli mobile envoie encore
 * l'ancien questionnaire (7 notes) : PersonalityScoreService::calcEquilibre() le garde.
 *
 * Les textes sont modifiables dans Admin › Textes des tests (source « self.equilibre_v2 ») ; le calcul reste ici.
 */
final class EquilibreV2
{
    public const VERSION = 2;

    /** Taille haute : moyenne des satisfactions au moins égale à ce seuil (à ajuster plus tard). */
    public const SIZE_HIGH = 6.5;
    /** Forme régulière : écart entre la satisfaction la plus haute et la plus basse au plus égal à ce seuil. */
    public const SHAPE_REGULAR = 3;
    /** Un cercle n'est prioritaire que si l'écart (place voulue − satisfaction) dépasse ce seuil. */
    public const MIN_GAP = 1;
    /** Place voulue, sur 10 : Très petite 2, Petite 4, Moyenne 6, Grande 8, Très grande 10. */
    public const PLACE_VALUES = [2, 4, 6, 8, 10];
    /** Réponses à « Depuis combien de temps… » qui, avec un creux voulu, font un « creux choisi ». */
    public const SHORT_SINCE = [0, 1];
    /** Réponse « Oui, c'est voulu pour un temps ». */
    public const CHOSEN_YES = 0;

    private const J = ['Jamais', 'Une fois', '2 ou 3 fois', 'Chaque semaine', 'Plusieurs fois par semaine'];

    /** Textes de référence (mot pour mot, spécification du 13/12/2026). {cercle}, {n} et {n1} sont remplacés à l'affichage. */
    public const CONTENT = [
        'intro' => [
            'title' => 'Équilibre de Vie : les sept cercles de votre vie',
            'text' => 'Environ 5 minutes. Répondez selon ce que vous avez vécu ces quatre dernières semaines, pas selon ce que vous aimeriez vivre. Il n\'y a pas de bonne réponse : ce test sert à repérer le cercle qui a besoin de vous maintenant.',
        ],
        'scale' => ['min' => 'Pas du tout satisfait', 'mid' => 'Moyennement', 'max' => 'Pleinement satisfait'],
        'circles' => [
            'dieu' => [
                'question' => 'Ces quatre dernières semaines, à quel point êtes-vous satisfait de votre relation avec Dieu ?',
                'help' => 'La prière, la lecture de la Bible, le culte avec votre Église.',
                'fact' => 'Combien de jours avez-vous pris un moment de prière ou de lecture de la Bible ?',
                'choices' => ['Aucun', '1 à 4 jours', '5 à 12 jours', '13 à 20 jours', 'Presque tous les jours'],
            ],
            'moi' => [
                'question' => 'À quel point êtes-vous satisfait de la façon dont vous prenez soin de vous ?',
                'help' => 'Votre corps, votre sommeil, vos émotions, votre repos.',
                'fact' => 'Combien de nuits avez-vous dormi assez pour vous sentir reposé au réveil ?',
                'choices' => ['Aucune', '1 à 4 nuits', '5 à 12 nuits', '13 à 20 nuits', 'Presque toutes'],
            ],
            'famille' => [
                'question' => 'À quel point êtes-vous satisfait de vos relations avec votre famille ?',
                'help' => 'Conjoint, enfants, parents, frères et sœurs.',
                'fact' => 'Combien de fois avez-vous passé un vrai moment avec un membre de votre famille, sans écran ni urgence ?',
                'choices' => self::J,
            ],
            'amis' => [
                'question' => 'À quel point êtes-vous satisfait de vos amitiés ?',
                'help' => 'Les personnes que vous choisissez et qui vous choisissent.',
                'fact' => 'Combien de fois avez-vous eu une vraie conversation avec un ami, en personne ou au téléphone ?',
                'choices' => self::J,
            ],
            'societe' => [
                'question' => 'À quel point êtes-vous satisfait de votre engagement dans la société ?',
                'help' => 'Votre place et votre engagement dans le monde, près de chez vous ou au loin.',
                'fact' => 'Combien de fois avez-vous donné de votre temps à une cause ou une association, ici ou ailleurs ?',
                'choices' => self::J,
            ],
            'travail' => [
                'question' => 'À quel point êtes-vous satisfait de votre vie professionnelle ?',
                'help' => 'Votre métier, vos études ou votre entreprise.',
                'fact' => 'Combien de vos journées de travail ou d\'études vous ont laissé le sentiment d\'avancer sur ce qui compte ?',
                'choices' => ['Aucune', 'Quelques-unes', 'Environ la moitié', 'La plupart', 'Presque toutes'],
            ],
            'ministere' => [
                'question' => 'À quel point êtes-vous satisfait du service que vous rendez aux autres ?',
                'help' => 'Dans votre Église ou ailleurs, en dehors de votre travail.',
                'fact' => 'Combien de fois avez-vous rendu un service concret à une personne, dans votre Église ou autour de vous, en dehors de votre travail ?',
                'choices' => self::J,
            ],
        ],
        'place' => [
            'question' => 'Pour la saison que vous vivez, quelle place voulez-vous donner à chaque cercle ?',
            'choices' => ['Très petite', 'Petite', 'Moyenne', 'Grande', 'Très grande'],
        ],
        'followup' => [
            'since' => 'Depuis combien de temps le cercle {cercle} est-il à ce niveau ?',
            'since_choices' => ['Moins d\'un mois', 'Quelques mois', 'Environ un an', 'Plusieurs années'],
            'chosen' => 'Est-ce un choix pour cette saison ?',
            'chosen_choices' => ['Oui, c\'est voulu pour un temps', 'Non, je le subis'],
            'different' => 'Vous avez noté {cercle} à {n}. Qu\'est-ce qui serait différent dans votre semaine si vous étiez à {n1} ?',
            'action' => 'Qu\'allez-vous faire concrètement dans les 7 prochains jours, et quand ?',
            'action_help' => 'Une seule chose suffit.',
        ],
        'profiles' => [
            'pleine_ronde' => ['title' => 'Une roue pleine et ronde', 'text' => 'Votre vie est remplie et bien répartie. Votre enjeu est de l\'entretenir. Regardez quand même le cercle où vous voulez aller plus loin.'],
            'pleine_cahote' => ['title' => 'Une roue pleine qui cahote', 'text' => 'Plusieurs cercles vont bien, un ou deux sont nettement en retrait. C\'est souvent le prix d\'une réussite dans un domaine. Le cercle en retrait ne demande pas tout : il demande un pas.'],
            'ronde_petite' => ['title' => 'Une roue ronde mais petite', 'text' => 'Aucun cercle n\'est oublié, mais aucun ne vous nourrit vraiment. Votre question n\'est pas l\'équilibre, c\'est l\'énergie. Commencez par le cercle qui, en remontant, aiderait les autres, et parlez-en à une personne de confiance.'],
            'a_reprendre' => ['title' => 'Une roue à reprendre', 'text' => 'Plusieurs cercles sont bas. Ne cherchez pas à tout relever en même temps : un cercle, une action, un mois.'],
        ],
        'report' => [
            'observation' => 'Votre note et vos habitudes ne racontent pas la même histoire. Qu\'en pensez-vous ?',
            'next_partner' => 'En parler à votre Partenaire de Redevabilité',
            'next_review' => 'Faire le point sur ce cercle dans 30 jours ; refaire le test complet dans 3 mois',
            // Textes ajoutés pour les cas que la spécification nomme sans les rédiger : à valider
            'maintain' => 'Aucun cercle ne réclame un effort particulier : votre enjeu est d\'entretenir ce qui va bien.',
            'chosen_dip' => 'Vous avez choisi de donner moins de place au cercle {cercle} pendant un temps : c\'est un choix, pas un oubli.',
            'chosen_dip_next' => 'Nous vous proposons donc de travailler plutôt le cercle {suivant} : c\'est là que l\'écart entre la place voulue et votre satisfaction est le plus grand après celui-ci.',
        ],
    ];

    /** @return list<string> les sept cercles, Dieu en premier */
    public static function keys(): array
    {
        return array_keys(SelfAssessmentProfiles::EQUILIBRE);
    }

    /** Textes affichés : référence + modifications de l'administrateur. */
    public static function content(): array
    {
        return Content::get('self.equilibre_v2');
    }

    public static function isV2(array $data): bool
    {
        return self::VERSION === ($data['version'] ?? null);
    }

    /**
     * Réponses des parties 1 et 2 (formulaire du site), contrôlées. Null s'il en manque une ou si une valeur sort de l'échelle.
     *
     * @return array{version: int, s: array<string, int>, b: array<string, int>, a: array<string, int>}|null
     */
    public static function fromAnswers(array $s, array $b, array $a): ?array
    {
        $out = ['version' => self::VERSION, 's' => [], 'b' => [], 'a' => []];
        foreach (self::keys() as $k) {
            foreach (['s' => [$s, 10], 'b' => [$b, 4], 'a' => [$a, 4]] as $part => [$values, $max]) {
                $v = $values[$k] ?? null;
                if (!\is_scalar($v) || !ctype_digit((string) $v) || (int) $v > $max) {
                    return null;
                }
                $out[$part][$k] = (int) $v;
            }
        }

        return $out;
    }

    /** Phrase enregistrée avec le résultat (mêmes seuils que les niveaux : 5 et 7,5). */
    public static function insights(float $avg): string
    {
        return sprintf('Score global d\'équilibre : %.1f/10. %s', $avg,
            $avg < 5 ? 'Des déséquilibres importants à corriger.' : ($avg < 7.5 ? 'Équilibre fragile à renforcer.' : 'Bonne harmonie globale.'));
    }

    /**
     * Lecture d'un résultat version 2 : taille, forme, profil, écarts, cercle prioritaire, creux choisi, alerte, observations.
     *
     * @return array<string, mixed>
     */
    public static function analyse(array $data): array
    {
        $keys = self::keys();
        $s = [];
        $want = [];
        $gap = [];
        foreach ($keys as $k) {
            $s[$k] = (int) ($data['s'][$k] ?? 0);
            $want[$k] = self::PLACE_VALUES[(int) ($data['a'][$k] ?? 2)] ?? 6;
            $gap[$k] = max(0, $want[$k] - $s[$k]);
        }
        $size = round(array_sum($s) / \count($s), 1);
        $shape = max($s) - min($s);
        $high = $size >= self::SIZE_HIGH;
        $regular = $shape <= self::SHAPE_REGULAR;
        $profile = $high ? ($regular ? 'pleine_ronde' : 'pleine_cahote') : ($regular ? 'ronde_petite' : 'a_reprendre');

        // Plus grand écart ; à égalité, la satisfaction la plus basse ; puis l'ordre des cercles
        $candidates = array_values(array_filter($keys, fn ($k) => $gap[$k] > self::MIN_GAP));
        usort($candidates, fn ($x, $y) => [$gap[$y], $s[$x], array_search($x, $keys, true)] <=> [$gap[$x], $s[$y], array_search($y, $keys, true)]);
        $tie = $candidates ? array_values(array_filter($candidates, fn ($k) => $gap[$k] === $gap[$candidates[0]] && $s[$k] === $s[$candidates[0]])) : [];
        $choice = $data['choice'] ?? null;
        $priority = \count($tie) > 1 ? (\in_array($choice, $tie, true) ? $choice : null) : ($candidates[0] ?? null);
        $order = $priority ? array_values(array_merge([$priority], array_diff($candidates, [$priority]))) : $candidates;

        $f = \is_array($data['followUp'] ?? null) ? $data['followUp'] : [];
        $chosenDip = null !== $priority && ($f['circle'] ?? null) === $priority && isset($f['since'], $f['chosen'])
            && self::CHOSEN_YES === (int) $f['chosen'] && \in_array((int) $f['since'], self::SHORT_SINCE, true);
        $focus = $chosenDip ? ($order[1] ?? null) : $priority;

        $observations = [];
        foreach ($keys as $k) {
            $b = (int) ($data['b'][$k] ?? 2);
            $observations[$k] = ($s[$k] >= 7 && $b <= 1) || ($s[$k] <= 4 && $b >= 3);
        }

        return [
            's' => $s, 'want' => $want, 'gap' => $gap, 'size' => $size, 'shape' => $shape, 'profile' => $profile,
            'candidates' => $candidates, 'tie' => \count($tie) > 1 ? $tie : [], 'needsChoice' => \count($tie) > 1 && null === $priority,
            'priority' => $priority, 'chosenDip' => $chosenDip, 'focus' => $focus,
            'alert' => $s['moi'] <= 3 || \count(array_filter($s, fn ($v) => $v <= 3)) >= 3,
            'observations' => $observations, 'followUp' => $f,
        ];
    }

    /**
     * Étape suivante après l'envoi des parties 1 et 2 : « choix » (égalité à départager), « contexte » (questions 1 et 2),
     * « action » (questions 3 et 4) ou null (rien à demander : rapport).
     */
    public static function nextStep(array $data): ?string
    {
        $r = self::analyse($data);
        if ($r['needsChoice']) {
            return 'choix';
        }
        if (null === $r['priority']) {
            return null;
        }
        if (!isset($r['followUp']['since'], $r['followUp']['chosen']) || ($r['followUp']['circle'] ?? null) !== $r['priority']) {
            return 'contexte';
        }
        if (null !== $r['focus'] && !isset($r['followUp']['action'])) {
            return 'action';
        }

        return null;
    }

    /** Les deux pas concrets du cercle, au niveau de sa satisfaction (SelfAssessmentProfiles). */
    public static function steps(string $circle, int $satisfaction): array
    {
        $p = Content::get('self.equilibre')[$circle] ?? null;

        return $p ? $p[SelfAssessmentProfiles::level($satisfaction)][1] : [];
    }
}
