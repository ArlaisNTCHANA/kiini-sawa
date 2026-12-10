<?php

namespace App\Couple\Service;

use App\Personnalite\Psychometrie\IpipItemBank;

/**
 * Analyse psychologique nuancée d'un duo à partir des profils Big Five (5 dimensions + 29 facettes),
 * des 4 axes de fonctionnement et des styles de communication DISC.
 *
 * Inspiré de la psychologie conjugale clinique (cycles poursuite/retrait, amplification mutuelle sur pôles
 * proches, différences perpétuelles à apprivoiser, variance cachée au niveau des facettes).
 * Aucun verdict : des clés concrètes de compréhension et de dialogue, nommées par les prénoms.
 */
final class CoupleDynamicsAnalyzer
{
    /** Pôles visuels de chaque dimension (gauche = score bas, droite = score élevé). */
    public const DOMAIN_POLES = [
        'N' => ['Calme / recul', 'Sensibilité vive'],
        'E' => ['Ressourcement au calme', 'Élan social'],
        'O' => ['Repères & concret', 'Curiosité & nouveauté'],
        'A' => ['Franchise directe', 'Recherche d\'harmonie'],
        'C' => ['Souplesse & spontanéité', 'Cadre & méthode'],
    ];

    /** Noms lisibles des 4 axes de fonctionnement et de chaque lettre. */
    public const AXIS_META = [
        'EI' => [
            'label' => 'Source d\'énergie',
            'poles' => ['E' => 'Extraversion (contact)', 'I' => 'Introversion (calme)'],
            'same' => [
                'E' => 'Vous vous nourrissez tous les deux de la vie sociale et des échanges : veillez à préserver des moments de silence à deux pour ne pas vivre seulement en mouvement.',
                'I' => 'Vous partagez le goût du calme et de la profondeur : votre foyer est un refuge, pensez juste à ouvrir régulièrement une fenêtre vers des amitiés choisies.',
            ],
            'diff' => '{high} recharge son énergie au contact des autres, tandis que {low} a besoin de calme pour se retrouver. Convenez ensemble d\'un rythme qui honore ces deux besoins sans culpabilité.',
            'highLetter' => 'E',
        ],
        'SN' => [
            'label' => 'Manière de percevoir',
            'poles' => ['S' => 'Concret & faits', 'N' => 'Vision & possibles'],
            'same' => [
                'S' => 'Vous êtes tous les deux ancrés dans le réel et le pratique : un vrai socle de stabilité ; osez parfois rêver un peu plus large ensemble.',
                'N' => 'Vous aimez tous les deux imaginer l\'avenir et chercher le sens : une belle créativité commune ; donnez-vous des étapes très concrètes pour atterrir.',
            ],
            'diff' => '{high} part des faits et de ce qui est tangible, tandis que {low} regarde d\'abord la vision d\'ensemble et les possibilités. Vos deux regards se complètent pour décider avec sagesse.',
            'highLetter' => 'S',
        ],
        'TF' => [
            'label' => 'Manière de décider',
            'poles' => ['T' => 'Analyse & logique', 'F' => 'Valeurs & impact humain'],
            'same' => [
                'T' => 'Vous décidez tous les deux avec clarté et objectivité : n\'oubliez pas de vérifier comment chacun se sent intérieurement derrière la logique.',
                'F' => 'Vous placez tous les deux le cœur et les valeurs au premier plan : veillez à poser aussi les critères pratiques et les chiffres dans les choix importants.',
            ],
            'diff' => '{high} cherche d\'abord ce qui est cohérent et logique, tandis que {low} mesure d\'abord l\'impact sur les personnes et les valeurs. Écouter les deux évite les décisions froides comme les décisions floues.',
            'highLetter' => 'T',
        ],
        'JP' => [
            'label' => 'Rapport au cadre',
            'poles' => ['J' => 'Décider & structurer', 'P' => 'Garder des options'],
            'same' => [
                'J' => 'Vous aimez tous les deux que les choses soient claires et planifiées : gardez volontairement des plages libres pour l\'imprévu et le jeu.',
                'P' => 'Vous appréciez tous les deux la souplesse et la liberté : fixez quelques décisions non négociables (finances, dates clés) pour éviter le stress de dernière minute.',
            ],
            'diff' => '{high} se sent en paix quand les choix sont tranchés et planifiés, tandis que {low} respire mieux en gardant de la souplesse. Distinguez ensemble ce qui demande un cadre ferme et ce qui peut rester libre.',
            'highLetter' => 'J',
        ],
    ];

    /**
     * Analyse complète d'une dimension Big Five entre les deux conjoints.
     *
     * @param array<string, mixed> $profileA
     * @param array<string, mixed> $profileB
     *
     * @return array<string, mixed>
     */
    public function analyzeDomain(string $code, string $label, int $sa, int $sb, string $nameA, string $nameB, array $profileA, array $profileB): array
    {
        $gap = abs($sa - $sb);
        $avg = ($sa + $sb) / 2;
        $aHigher = $sa >= $sb;
        $highName = $aHigher ? $nameA : $nameB;
        $lowName = $aHigher ? $nameB : $nameA;

        if ($gap >= 25) {
            $mode = 'complementarity';
            $badge = 'Grande complémentarité';
        } elseif ($gap >= 12) {
            $mode = 'nuance';
            $badge = 'Nuance à connaître';
        } elseif ($avg >= 65) {
            $mode = 'both_high';
            $badge = 'Double pôle élevé';
        } elseif ($avg <= 38) {
            $mode = 'both_low';
            $badge = 'Double pôle discret';
        } else {
            $mode = 'balanced';
            $badge = 'Terrain d\'entente';
        }

        $copy = $this->domainCopy($code, $mode, $highName, $lowName, $nameA, $nameB);
        $facets = $this->compareFacets($code, $nameA, $nameB, $profileA, $profileB);

        // Sous-couche clinique : facettes les plus contrastées (révélateur même quand la moyenne semble proche)
        $hiddenNote = null;
        if ([] !== $facets) {
            $top = $facets[0];
            if ($gap < 20 && $top['gap'] >= 22) {
                // « se reconnaît plus dans » : neutre, même pour Anxiété ou Colère (on ne choisit pas une facette) (10/12/2026)
                $hiddenNote = sprintf(
                    'Nuance cachée : sur « %s », vos scores d\'ensemble sont proches (%d %% et %d %%), mais %s se reconnaît nettement plus que %s dans « %s » (%d %% et %d %%).',
                    $label,
                    $sa,
                    $sb,
                    $top['highName'],
                    $top['lowName'],
                    $top['label'],
                    $top['highScore'],
                    $top['lowScore'],
                );
            } elseif ($gap >= 20 && $top['gap'] >= 20) {
                $drivers = array_map(fn (array $f) => '« '.$f['label'].' »', \array_slice($facets, 0, 2));
                $hiddenNote = sprintf(
                    'Ce qui crée surtout cet écart entre vous : %s.',
                    implode(' et ', $drivers),
                );
            }
        }

        return [
            'code' => $code,
            'label' => $label,
            'poles' => self::DOMAIN_POLES[$code] ?? ['', ''],
            'a' => $sa,
            'b' => $sb,
            // Même repère que « Le regard » (PartnerViewService::level), affiché avec les mêmes textes modifiables
            'aLevel' => PartnerViewService::level($sa),
            'bLevel' => PartnerViewService::level($sb),
            'gap' => $gap,
            'mode' => $mode,
            'badge' => $badge,
            'headline' => $copy['headline'],
            'strength' => $copy['strength'],
            'friction' => $copy['friction'],
            'ritual' => $copy['ritual'],
            'topic' => $copy['topic'],
            'tip' => $gap >= 25 ? CoupleService::DOMAIN_TIPS[$code] : null,
            'facets' => \array_slice($facets, 0, 2),
            'hiddenNote' => $hiddenNote,
        ];
    }

    /**
     * Synthèse globale du duo : grandes complémentarités, terrains d'entente, nuances cachées et dynamiques croisées.
     *
     * @param array<string, array<string, mixed>> $domains
     * @param array<string, mixed>|null           $styles
     * @param array<string, mixed>|null           $types
     *
     * @return array<string, mixed>|null
     */
    public function synthesize(array $domains, ?array $styles, ?array $types, string $nameA, string $nameB): ?array
    {
        if ([] === $domains) {
            return null;
        }

        $byGapDesc = $domains;
        uasort($byGapDesc, fn (array $x, array $y) => $y['gap'] <=> $x['gap']);
        $byGapAsc = $domains;
        uasort($byGapAsc, fn (array $x, array $y) => $x['gap'] <=> $y['gap']);

        $complementarities = array_values(array_filter($byGapDesc, fn (array $d) => $d['gap'] >= 18));
        $commonGround = array_values(array_filter($byGapAsc, fn (array $d) => $d['gap'] <= 15));
        $amplifications = array_values(array_filter($domains, fn (array $d) => \in_array($d['mode'], ['both_high', 'both_low'], true)));
        $hiddenFacets = [];
        foreach ($domains as $d) {
            if ($d['gap'] < 20 && !empty($d['facets']) && $d['facets'][0]['gap'] >= 22) {
                $hiddenFacets[] = [
                    'domain' => $d['label'],
                    'facet' => $d['facets'][0]['label'],
                    'highName' => $d['facets'][0]['highName'],
                    'highScore' => $d['facets'][0]['highScore'],
                    'lowName' => $d['facets'][0]['lowName'],
                    'lowScore' => $d['facets'][0]['lowScore'],
                    'gap' => $d['facets'][0]['gap'],
                ];
            }
        }
        usort($hiddenFacets, fn (array $x, array $y) => $y['gap'] <=> $x['gap']);

        return [
            'complementarities' => \array_slice($complementarities, 0, 2),
            'commonGround' => \array_slice($commonGround, 0, 2),
            'amplifications' => \array_slice($amplifications, 0, 2),
            'hiddenFacets' => \array_slice($hiddenFacets, 0, 2),
            'patterns' => $this->crossPatterns($domains, $styles, $types, $nameA, $nameB),
        ];
    }

    /**
     * Enrichit les 4 axes de fonctionnement (y compris les préférences partagées).
     *
     * @param array<string, array{letter: string}> $axesA
     * @param array<string, array{letter: string}> $axesB
     *
     * @return list<array<string, mixed>>
     */
    public function analyzeAxes(array $axesA, array $axesB, string $nameA, string $nameB): array
    {
        $out = [];
        foreach (array_keys($axesA) as $k) {
            $la = $axesA[$k]['letter'] ?? '';
            $lb = $axesB[$k]['letter'] ?? '';
            $meta = self::AXIS_META[$k] ?? null;
            $same = $la === $lb;
            $reading = null;
            if ($meta) {
                if ($same) {
                    $reading = $meta['same'][$la] ?? null;
                } else {
                    $aIsHigh = $la === $meta['highLetter'];
                    $reading = strtr($meta['diff'], [
                        '{high}' => $aIsHigh ? $nameA : $nameB,
                        '{low}' => $aIsHigh ? $nameB : $nameA,
                    ]);
                }
            }
            $out[] = [
                'axis' => $k,
                'label' => $meta['label'] ?? $k,
                'a' => $la,
                'b' => $lb,
                'aPole' => $meta['poles'][$la] ?? $la,
                'bPole' => $meta['poles'][$lb] ?? $lb,
                'same' => $same,
                'reading' => $reading,
                'tip' => !$same ? (CoupleService::AXIS_TIPS[$k] ?? null) : null,
            ];
        }

        return $out;
    }

    /**
     * Conseil concret « Quand une tension monte entre vous deux » selon la combinaison exacte des deux styles DISC.
     */
    public function tensionGuide(string $codeA, string $codeB, string $nameA, string $nameB): string
    {
        if ($codeA === $codeB) {
            return match ($codeA) {
                'D' => sprintf('Vous montez vite en intensité tous les deux (%s et %s) : convenez d\'un mot d\'arrêt de 15 minutes dès que le ton grimpe, pour régler le problème plutôt que de vouloir gagner.', $nameA, $nameB),
                'I' => sprintf('Sous tension, vous pouvez parler beaucoup tous les deux (%s et %s) en passant vite d\'un sujet à l\'autre : choisissez un seul sujet concret à la fois et terminez par un petit accord écrit.', $nameA, $nameB),
                'S' => sprintf('Vous tenez tellement à la paix tous les deux (%s et %s) que le risque est de taire ce qui pèse : osez nommer les petits désaccords tôt, avec douceur, avant qu\'ils ne s\'accumulent.', $nameA, $nameB),
                default => sprintf('Vous analysez beaucoup tous les deux (%s et %s) : attention à ne pas rester bloqués dans le débat sur « qui a raison ». Revenez vite à ce que chacun ressent et attend.', $nameA, $nameB),
            };
        }

        $pair = [$codeA, $codeB];
        sort($pair);
        $key = implode('', $pair);
        $byCode = static fn (string $c): string => $codeA === $c ? $nameA : $nameB;

        return match ($key) {
            'DI' => sprintf('Sous pression, %s tranche vite et peut sembler brusque, tandis que %s a besoin d\'écoute et de réassurance sur le lien. Commencez par réaffirmer votre unité, puis décidez ensemble.', $byCode('D'), $byCode('I')),
            'DS' => sprintf('En désaccord, %s veut régler vite et frontalement, tandis que %s se protège par le silence ou cède à contre-cœur. %s gagne à ralentir le rythme ; %s gagne à dire clairement son désaccord sans attendre.', $byCode('D'), $byCode('S'), $byCode('D'), $byCode('S')),
            'CD' => sprintf('En tension, %s pousse à agir vite pendant que %s vérifie les détails et les risques. Convenez ensemble d\'un temps court pour regarder les faits essentiels, puis passez à une décision commune.', $byCode('D'), $byCode('C')),
            'IS' => sprintf('Sous stress, %s exprime vite ses émotions à voix haute alors que %s absorbe en silence. Donnez à %s quelques minutes pour formuler sa pensée sans précipitation, et offrez à %s une écoute chaleureuse.', $byCode('I'), $byCode('S'), $byCode('S'), $byCode('I')),
            'CI' => sprintf('En désaccord, %s parle avec le cœur et l\'enthousiasme, tandis que %s répond avec des faits et de la prudence. %s peut résumer l\'essentiel sans s\'éparpiller ; %s peut valider l\'intention avant de pointer les limites.', $byCode('I'), $byCode('C'), $byCode('I'), $byCode('C')),
            'CS' => sprintf('Vous cherchez tous les deux le calme, mais différemment : %s veut préserver le lien, %s veut comprendre logiquement. Ne laissez pas le silence durer : posez un moment calme pour parler vrai.', $byCode('S'), $byCode('C')),
            default => 'Quand la tension monte, ralentissez le rythme : chacun reformule en une phrase ce que l\'autre vient de dire avant de répondre.',
        };
    }

    /**
     * Dynamiques conjugales croisées détectées à partir de la combinaison réelle des scores.
     *
     * @param array<string, array<string, mixed>> $domains
     * @param array<string, mixed>|null           $styles
     * @param array<string, mixed>|null           $types
     *
     * @return list<array{title: string, badge: string, body: string, key: string, topic: string}>
     */
    private function crossPatterns(array $domains, ?array $styles, ?array $types, string $nameA, string $nameB): array
    {
        $patterns = [];
        $n = $domains['N'] ?? null;
        $e = $domains['E'] ?? null;
        $o = $domains['O'] ?? null;
        $a = $domains['A'] ?? null;
        $c = $domains['C'] ?? null;

        // 1. Cycle Poursuite / Retrait (EFT) : sensibilité vive face au retrait calme
        if ($n && $n['gap'] >= 18) {
            $aIsN = $n['a'] > $n['b'];
            $nHighScore = $aIsN ? $n['a'] : $n['b'];
            $nLowScore = $aIsN ? $n['b'] : $n['a'];
            $otherE = $e ? ($aIsN ? $e['b'] : $e['a']) : 50;
            $otherStyle = $styles ? ($aIsN ? ($styles['b']['code'] ?? '') : ($styles['a']['code'] ?? '')) : '';
            if ($nHighScore >= 58 && $nLowScore <= 48 && ($otherE <= 52 || \in_array($otherStyle, ['S', 'C'], true))) {
                $pursuer = $aIsN ? $nameA : $nameB;
                $withdrawer = $aIsN ? $nameB : $nameA;
                $patterns[] = [
                    'badge' => 'Dynamique émotionnelle',
                    'title' => 'Attention au cycle « parler tout de suite / se replier »',
                    'body' => sprintf(
                        'Quand une inquiétude surgit, %s a naturellement besoin d\'en parler vite pour retrouver la paix, tandis que %s a plutôt le réflexe de prendre du recul en silence. Le piège classique : plus %s insiste, plus %s se ferme — et ce silence augmente encore l\'inquiétude de %s.',
                        $pursuer,
                        $withdrawer,
                        $pursuer,
                        $withdrawer,
                        $pursuer,
                    ),
                    'key' => sprintf('Clé de sortie : %s peut dire « J\'ai besoin de 20 minutes pour réfléchir, mais je tiens à toi et je reviens te parler à telle heure » — un retrait annoncé rassure au lieu d\'inquiéter.', $withdrawer),
                    'topic' => sprintf('Comment rassurer %s quand %s a besoin d\'un temps de calme pendant une tension ?', $pursuer, $withdrawer),
                ];
            }
        }

        // 2. Danse Cadre / Spontanéité (Conscience + Ouverture ou J/P)
        if ($c && $c['gap'] >= 20) {
            $aIsC = $c['a'] > $c['b'];
            $planner = $aIsC ? $nameA : $nameB;
            $spontaneous = $aIsC ? $nameB : $nameA;
            $patterns[] = [
                'badge' => 'Organisation & liberté',
                'title' => 'L\'équilibre entre sécurité du cadre et souffle de l\'imprévu',
                'body' => sprintf(
                    'Pour %s, anticiper et tenir un cadre clair est une marque de respect et de sérénité. Pour %s, trop de règles étouffe la joie et la créativité. Sans accord clair, %s peut avoir l\'impression de porter toute la charge mentale, et %s de vivre sous surveillance.',
                    $planner,
                    $spontaneous,
                    $planner,
                    $spontaneous,
                ),
                'key' => sprintf('Clé de sortie : confiez à %s les domaines qui exigent de la rigueur (échéances, logistique) et à %s les espaces de surprise et de respiration (sorties, détente).', $planner, $spontaneous),
                'topic' => sprintf('Quelles responsabilités confier à %s (cadre) et quels espaces laisser libres à %s ?', $planner, $spontaneous),
            ];
        }

        // 3. Décalage Franchise / Harmonie
        if ($a && $a['gap'] >= 20) {
            $aIsA = $a['a'] > $a['b'];
            $harmony = $aIsA ? $nameA : $nameB;
            $direct = $aIsA ? $nameB : $nameA;
            $patterns[] = [
                'badge' => 'Communication',
                'title' => 'Concilier la franchise directe et la douceur du lien',
                'body' => sprintf(
                    '%s va droit au but pour résoudre les choses honnêtement ; %s est très sensible au ton et à la chaleur de la relation. Une remarque que %s juge simplement factuelle peut être ressentie par %s comme une blessure affective.',
                    $direct,
                    $harmony,
                    $direct,
                    $harmony,
                ),
                'key' => sprintf('Clé de sortie : %s commence par dire ce qui va bien avant le point d\'amélioration ; %s demande « Est-ce un reproche ou juste une remarque pratique ? » avant de conclure.', $direct, $harmony),
                'topic' => sprintf('Comment %s peut dire les choses franchement tout en préservant le cœur de %s ?', $direct, $harmony),
            ];
        }

        // 4. Double accélérateur (les deux très hauts en Conscience, ou N haut + N haut)
        if ($n && 'both_high' === $n['mode']) {
            $patterns[] = [
                'badge' => 'Vigilance commune',
                'title' => 'Protéger la paix quand l\'inquiétude monte des deux côtés',
                'body' => sprintf(
                    '%s et %s, vous ressentez tous les deux les événements avec une grande intensité. C\'est une belle profondeur de cœur, mais en période difficile vos inquiétudes peuvent s\'alimenter mutuellement très vite.',
                    $nameA,
                    $nameB,
                ),
                'key' => 'Clé de sortie : décidez à froid d\'un rituel d\'apaisement (une marche, une prière courte, remettre la discussion au lendemain matin) dès que vous sentez la pression monter ensemble.',
                'topic' => 'Quel rituel d\'apaisement adopter quand la pression monte en même temps pour nous deux ?',
            ];
        } elseif ($a && 'both_high' === $a['mode']) {
            $patterns[] = [
                'badge' => 'Vigilance commune',
                'title' => 'Une belle douceur… à protéger des non-dits',
                'body' => sprintf(
                    '%s et %s, vous cherchez tous les deux à préserver l\'harmonie et à ne pas froisser l\'autre. Le risque discret : dire « oui » pour faire plaisir alors qu\'au fond quelque chose pèse, puis s\'épuiser en silence.',
                    $nameA,
                    $nameB,
                ),
                'key' => 'Clé de sortie : autorisez-vous mutuellement à dire un « non » doux et clair, en rappelant qu\'une vraie paix vaut mieux qu\'un accord de façade.',
                'topic' => 'Y a-t-il un petit sujet sur lequel nous avons évité d\'être tout à fait francs pour préserver la paix ?',
            ];
        } elseif ($c && 'both_high' === $c['mode']) {
            $patterns[] = [
                'badge' => 'Vigilance commune',
                'title' => 'Deux piliers solides… à protéger de la sur-exigence',
                'body' => sprintf(
                    '%s et %s, vous avez tous les deux un grand sens des responsabilités et de l\'ordre. Vous êtes capables de bâtir beaucoup, mais vous pouvez vite vous agacer si chacun impose sa propre méthode.',
                    $nameA,
                    $nameB,
                ),
                'key' => 'Clé de sortie : sur chaque tâche de la maison, celui qui la prend en charge choisit sa méthode — l\'autre lâche prise sur le « comment ».',
                'topic' => 'Sur quelles tâches du quotidien pouvons-nous laisser chacun faire à sa manière sans corriger l\'autre ?',
            ];
        } elseif ($e && 'both_low' === $e['mode']) {
            $patterns[] = [
                'badge' => 'Vigilance commune',
                'title' => 'Un cocon paisible… à garder ouvert sur la vie',
                'body' => sprintf(
                    '%s et %s, vous vous ressourcez tous les deux dans le calme et l\'intimité. C\'est une force précieuse, mais avec la fatigue du quotidien, votre foyer peut peu à peu s\'isoler.',
                    $nameA,
                    $nameB,
                ),
                'key' => 'Clé de sortie : gardez un rendez-vous mensuel simple avec un autre couple ou des amis de confiance qui nourrissent votre foi et votre joie.',
                'topic' => 'Quelles amitiés choisies voulons-nous nourrir ensemble dans les prochains mois ?',
            ];
        }

        // 5. Bonus si grande proximité sur l'ensemble des 5 dimensions
        if ([] === $patterns && $o && 'both_high' === $o['mode']) {
            $patterns[] = [
                'badge' => 'Élan commun',
                'title' => 'Une belle créativité à deux… qui a besoin d\'un atterrissage',
                'body' => sprintf('%s et %s, vous aimez tous les deux explorer et inventer : veillez à choisir ensemble les 1 ou 2 projets que vous menez jusqu\'au bout avant d\'en lancer un nouveau.', $nameA, $nameB),
                'key' => 'Clé de sortie : lors de votre revue du mois, choisissez ensemble une seule idée prioritaire à concrétiser.',
                'topic' => 'Parmi toutes nos idées actuelles, laquelle mérite vraiment d\'être menée jusqu\'au bout ce trimestre ?',
            ];
        }

        return \array_slice($patterns, 0, 3);
    }

    /**
     * Compare les facettes d'une dimension entre A et B, triées par écart décroissant.
     *
     * @param array<string, mixed> $profileA
     * @param array<string, mixed> $profileB
     *
     * @return list<array{code: string, label: string, a: int, b: int, gap: int, highName: string, lowName: string, highScore: int, lowScore: int}>
     */
    private function compareFacets(string $domainCode, string $nameA, string $nameB, array $profileA, array $profileB): array
    {
        $fa = $profileA['domains'][$domainCode]['facets'] ?? [];
        $fb = $profileB['domains'][$domainCode]['facets'] ?? [];
        if (!\is_array($fa) || !\is_array($fb) || [] === $fa || [] === $fb) {
            return [];
        }

        $out = [];
        foreach ($fa as $fCode => $va) {
            if (!isset($fb[$fCode])) {
                continue;
            }
            $sa = \is_array($va) ? (int) ($va['score'] ?? 0) : (int) $va;
            $sb = \is_array($fb[$fCode]) ? (int) ($fb[$fCode]['score'] ?? 0) : (int) $fb[$fCode];
            $gap = abs($sa - $sb);
            $aHigh = $sa >= $sb;
            $out[] = [
                'code' => (string) $fCode,
                'label' => IpipItemBank::FACETS[$fCode] ?? (\is_array($va) ? (string) ($va['label'] ?? $fCode) : (string) $fCode),
                'a' => $sa,
                'b' => $sb,
                'gap' => $gap,
                'highName' => $aHigh ? $nameA : $nameB,
                'lowName' => $aHigh ? $nameB : $nameA,
                'highScore' => $aHigh ? $sa : $sb,
                'lowScore' => $aHigh ? $sb : $sa,
            ];
        }

        usort($out, fn (array $x, array $y) => $y['gap'] <=> $x['gap']);

        return $out;
    }

    /** @return array{headline: string, strength: string, friction: string, ritual: string, topic: ?string} */
    private function domainCopy(string $code, string $mode, string $high, string $low, string $nameA, string $nameB): array
    {
        $t = static fn (string $s): string => strtr($s, ['{high}' => $high, '{low}' => $low, '{a}' => $nameA, '{b}' => $nameB]);

        return match ($code) {
            'N' => match ($mode) {
                'complementarity' => [
                    'headline' => $t('{high} ressent les tensions et les inquiétudes plus intensément, tandis que {low} garde plus facilement du recul.'),
                    'strength' => $t('{high} capte vite les signaux d\'alerte et ce qui compte vraiment ; {low} apporte un ancrage apaisant dans les tempêtes.'),
                    'friction' => $t('Le calme de {low} peut passer pour de l\'indifférence, alors que c\'est sa manière de tenir bon ; les inquiétudes de {high} peuvent sembler exagérées, alors qu\'elles disent un vrai besoin de réassurance.'),
                    'ritual' => $t('{low} écoute et valide l\'émotion avant de proposer une solution ; {high} nomme son inquiétude tôt, sans attendre que la pression déborde.'),
                    'topic' => $t('Quand une inquiétude monte, comment {low} peut rassurer {high} sans minimiser ce qui est ressenti ?'),
                ],
                'nuance' => [
                    'headline' => $t('{high} est un peu plus sensible aux imprévus et au stress que {low}.'),
                    'strength' => $t('Au quotidien, vous vous comprenez bien ; dans les périodes chargées, le calme de {low} aide {high} à souffler.'),
                    'friction' => $t('Dans la fatigue, une petite remarque peut peser plus lourd pour {high} que {low} ne l\'imagine.'),
                    'ritual' => $t('Prenez 2 minutes en fin de semaine pour demander simplement : « Qu\'est-ce qui t\'a pesé cette semaine ? »'),
                    'topic' => null,
                ],
                'both_high' => [
                    'headline' => $t('{a} et {b}, vous vivez tous les deux les émotions avec une forte intensité.'),
                    'strength' => 'Vous avez une grande profondeur de cœur et une vraie empathie mutuelle.',
                    'friction' => 'Quand un souci arrive, vos deux inquiétudes peuvent s\'amplifier mutuellement très vite.',
                    'ritual' => 'Convenez à froid d\'un signal d\'apaisement (pause de 15 minutes, courte prière, marche) dès que la pression grimpe ensemble.',
                    'topic' => 'Quel geste simple d\'apaisement voulons-nous adopter quand nous sentons le stress monter ensemble ?',
                ],
                'both_low' => [
                    'headline' => $t('{a} et {b}, vous gardez tous les deux un grand calme face aux imprévus.'),
                    'strength' => 'Votre foyer bénéficie d\'une stabilité émotionnelle rare dans les épreuves.',
                    'friction' => 'Le risque discret : passer trop vite à autre chose sans prendre le temps d\'écouter les blessures ou fatigues silencieuses.',
                    'ritual' => 'Osez partager aussi vos vulnérabilités, pas seulement les solutions.',
                    'topic' => null,
                ],
                default => [
                    'headline' => $t('{a} et {b}, vous avez un équilibre émotionnel proche et souple.'),
                    'strength' => 'Vous savez accueillir les émotions sans vous laisser facilement submerger.',
                    'friction' => 'Restez attentifs aux facettes précises (anxiété, stress, agacement) où vos réactions peuvent tout de même différer.',
                    'ritual' => 'Continuez à nommer vos états d\'âme simplement, sans attendre les grandes crises.',
                    'topic' => null,
                ],
            },
            'E' => match ($mode) {
                'complementarity' => [
                    'headline' => $t('{high} puise son énergie dans les échanges et la vie sociale, tandis que {low} se recharge dans le calme et l\'intimité.'),
                    'strength' => $t('{high} ouvre le foyer vers l\'extérieur et crée du lien ; {low} apporte de la profondeur et protège votre cocon.'),
                    'friction' => $t('{high} peut se sentir à l\'étroit face au besoin de calme de {low} ; {low} peut s\'épuiser quand les sorties s\'enchaînent sans pause.'),
                    'ritual' => $t('Alternez consciemment un temps social qui réjouit {high} et une vraie soirée calme à deux qui ressource {low}.'),
                    'topic' => $t('Quel équilibre entre sorties (besoin de {high}) et soirées calmes (besoin de {low}) nous ferait du bien ce mois-ci ?'),
                ],
                'nuance' => [
                    'headline' => $t('{high} a un peu plus d\'élan vers les autres que {low}.'),
                    'strength' => $t('Vous trouvez assez facilement un terrain d\'entente entre vie sociale et temps calme.'),
                    'friction' => $t('Après une semaine intense, {high} peut avoir envie de voir du monde alors que {low} rêve juste de silence.'),
                    'ritual' => $t('Vérifiez ensemble le niveau d\'énergie de chacun avant d\'accepter une invitation le week-end.'),
                    'topic' => null,
                ],
                'both_high' => [
                    'headline' => $t('{a} et {b}, vous aimez tous les deux le mouvement, les rencontres et une maison vivante.'),
                    'strength' => 'Votre couple rayonne naturellement et crée facilement de la chaleur autour de vous.',
                    'friction' => 'Votre agenda peut se remplir au point de laisser trop peu de temps de vrai cœur à cœur à deux.',
                    'ritual' => 'Bloquez chaque semaine un créneau protégé rien que pour vous deux, sans invités ni écran.',
                    'topic' => 'Comment protéger chaque semaine un vrai temps à deux au milieu de notre agenda bien rempli ?',
                ],
                'both_low' => [
                    'headline' => $t('{a} et {b}, vous appréciez tous les deux le calme, la sobriété et les petits comités.'),
                    'strength' => 'Vous vous comprenez sans avoir besoin de remplir chaque silence : votre maison est un havre de paix.',
                    'friction' => 'Avec la fatigue, il est facile de reporter les invitations et de s\'isoler peu à peu.',
                    'ritual' => 'Invitez une fois par mois une personne ou un couple de confiance autour d\'un repas tout simple.',
                    'topic' => null,
                ],
                default => [
                    'headline' => $t('{a} et {b}, vous partagez un rythme social équilibré entre échanges et repos.'),
                    'strength' => 'Vous savez autant accueillir vos proches que savourer la tranquillité à deux.',
                    'friction' => 'Chacun peut tout de même avoir un besoin de silence ou de parole différent selon les semaines.',
                    'ritual' => 'Dites-vous simplement le vendredi soir : « Ce week-end, j\'ai plutôt besoin de calme ou de voir du monde ? »',
                    'topic' => null,
                ],
            },
            'O' => match ($mode) {
                'complementarity' => [
                    'headline' => $t('{high} aime explorer, questionner et changer d\'horizon, tandis que {low} s\'appuie volontiers sur des repères fiables et éprouvés.'),
                    'strength' => $t('{high} empêche le couple de s\'endormir dans la routine ; {low} ancre les idées dans le réel et protège vos traditions.'),
                    'friction' => $t('{high} peut trouver que {low} hésite trop ; {low} peut sentir que {high} remet en cause ce qui fonctionne déjà bien.'),
                    'ritual' => $t('Quand {high} propose une nouveauté, expliquez-en le sens et gardez un repère rassurant cher à {low}.'),
                    'topic' => $t('Quelle nouveauté réjouirait {high} cette saison tout en respectant les repères chers à {low} ?'),
                ],
                'nuance' => [
                    'headline' => $t('{high} se tourne un peu plus volontiers vers la nouveauté et les idées neuves que {low}.'),
                    'strength' => 'Vous combinez bien curiosité et bon sens concret.',
                    'friction' => $t('{high} peut vouloir changer vite de façon de faire là où {low} préfère tester progressivement.'),
                    'ritual' => 'Alternez vos sorties et projets entre valeurs sûres et petites découvertes.',
                    'topic' => null,
                ],
                'both_high' => [
                    'headline' => $t('{a} et {b}, vous avez tous les deux une grande curiosité et beaucoup d\'imagination.'),
                    'strength' => 'Vos conversations sont riches et vous ne manquez jamais d\'idées ni de projets.',
                    'friction' => 'Le risque est de lancer plusieurs chantiers passionnants sans toujours en terminer un seul.',
                    'ritual' => 'Avant d\'ouvrir un nouveau projet, choisissez ensemble celui que vous terminez d\'abord.',
                    'topic' => null,
                ],
                'both_low' => [
                    'headline' => $t('{a} et {b}, vous aimez tous les deux le concret, la clarté et les repères familiers.'),
                    'strength' => 'Vous bâtissez sur du solide, sans vous disperser dans des chimères.',
                    'friction' => 'La routine peut s\'installer doucement si personne ne vient parfois surprendre l\'autre.',
                    'ritual' => 'Offrez-vous une petite découverte par trimestre (un lieu, un livre, une activité nouvelle à deux).',
                    'topic' => null,
                ],
                default => [
                    'headline' => $t('{a} et {b}, vous trouvez facilement l\'équilibre entre repères rassurants et découvertes.'),
                    'strength' => 'Vous savez honorer vos traditions tout en restant ouverts au changement.',
                    'friction' => 'Veillez à écouter les envies particulières de l\'autre quand une nouvelle saison de vie s\'ouvre.',
                    'ritual' => 'Demandez-vous une fois par saison : « Qu\'est-ce qu\'on garde, et qu\'est-ce qu\'on essaie de neuf ? »',
                    'topic' => null,
                ],
            },
            'A' => match ($mode) {
                'complementarity' => [
                    'headline' => $t('{high} privilégie l\'harmonie, l\'écoute et la bienveillance, tandis que {low} mise davantage sur la franchise directe et la clarté.'),
                    'strength' => $t('{high} adoucit le climat du foyer et protège le lien ; {low} aide le couple à poser des limites claires et à dire les choses vraies.'),
                    'friction' => $t('{low} peut blesser {high} sans le vouloir par un ton trop sec ; {high} peut agacer {low} en contournant le sujet pour éviter le conflit.'),
                    'ritual' => $t('Adoptez la règle « vrai sur le fond, doux sur la forme » : {low} adoucit l\'entrée en matière, {high} ose nommer son vrai besoin.'),
                    'topic' => $t('Comment {low} peut exprimer sa franchise avec douceur, et comment {high} peut oser dire son désaccord ?'),
                ],
                'nuance' => [
                    'headline' => $t('{high} recherche un peu plus le consensus que {low}, qui va plus droit au but.'),
                    'strength' => 'Vous équilibrez naturellement chaleur relationnelle et capacité à trancher.',
                    'friction' => $t('En cas de fatigue, la franchise de {low} peut sembler plus dure que prévu pour {high}.'),
                    'ritual' => 'Précisez toujours votre intention (« je te dis ça pour qu\'on avance ensemble ») avant une remarque délicate.',
                    'topic' => null,
                ],
                'both_high' => [
                    'headline' => $t('{a} et {b}, vous avez tous les deux un grand cœur tourné vers la paix et l\'attention à l\'autre.'),
                    'strength' => 'Votre maison est chaleureuse, accueillante et profondément bienveillante.',
                    'friction' => 'Chacun peut céder trop vite pour ne pas contrarier l\'autre, au risque d\'accumuler des non-dits.',
                    'ritual' => 'Encouragez-vous à dire la vérité avec amour : un « non » honnête protège mieux votre couple qu\'un « oui » résigné.',
                    'topic' => 'Y a-t-il une petite attente que l\'un de nous n\'ose pas formuler par peur de déranger l\'autre ?',
                ],
                'both_low' => [
                    'headline' => $t('{a} et {b}, vous aimez tous les deux la franchise, l\'indépendance d\'esprit et le parler-vrai.'),
                    'strength' => 'Peu de non-dits entre vous : vous savez où vous en êtes et vous n\'avez pas peur des vraies discussions.',
                    'friction' => 'Quand la tension monte, les échanges peuvent vite devenir tranchants si personne ne choisit la tendresse.',
                    'ritual' => 'Commencez les discussions sensibles par une reconnaissance sincère de ce que vous appréciez chez l\'autre.',
                    'topic' => null,
                ],
                default => [
                    'headline' => $t('{a} et {b}, vous partagez un bon équilibre entre douceur relationnelle et franchise.'),
                    'strength' => 'Vous savez autant écouter avec cœur que poser des limites saines.',
                    'friction' => 'Restez attentifs au ton utilisé dans les moments de stress ou d\'urgence.',
                    'ritual' => 'Gardez l\'habitude de vérifier que l\'autre s\'est senti respecté après une discussion importante.',
                    'topic' => null,
                ],
            },
            default => match ($mode) { // 'C' — Conscience / Organisation
                'complementarity' => [
                    'headline' => $t('{high} aime planifier, anticiper et aller au bout des choses, tandis que {low} fonctionne davantage dans la souplesse et l\'improvisation.'),
                    'strength' => $t('{high} sécurise les projets et la tenue du foyer ; {low} apporte de la légèreté et sait s\'adapter quand les plans changent.'),
                    'friction' => $t('{high} peut avoir l\'impression de porter toute l\'organisation ; {low} peut se sentir sous contrôle et à l\'étroit face à trop de rappels.'),
                    'ritual' => $t('Répartissez les responsabilités par domaines complets plutôt que de gérer les mêmes tâches à deux méthodes différentes.'),
                    'topic' => $t('Comment répartir l\'organisation de la maison pour que {high} respire et que {low} garde de la liberté ?'),
                ],
                'nuance' => [
                    'headline' => $t('{high} a un peu plus besoin de structure et de méthode que {low}.'),
                    'strength' => 'Vous arrivez généralement à vous organiser sans tension majeure.',
                    'friction' => $t('Sur certains détails précis (rangement, ponctualité, délais), l\'exigence de {high} peut dépasser celle de {low}.'),
                    'ritual' => 'Choisissez ensemble les 2 ou 3 points d\'organisation qui comptent vraiment, et lâchez prise sur le reste.',
                    'topic' => null,
                ],
                'both_high' => [
                    'headline' => $t('{a} et {b}, vous avez tous les deux un fort sens du devoir, de l\'ordre et de la fiabilité.'),
                    'strength' => 'Vous formez une équipe très solide, capable de tenir des engagements ambitieux.',
                    'friction' => 'Deux personnes très organisées peuvent s\'agacer si chacune veut imposer sa propre manière de faire — et oublier de simplement jouer ensemble.',
                    'ritual' => 'Laissez à celui qui prend une tâche la liberté totale de sa méthode, et prévoyez de vrais moments sans objectif.',
                    'topic' => 'Comment garder de la légèreté et du repos malgré notre grand sens des responsabilités à tous les deux ?',
                ],
                'both_low' => [
                    'headline' => $t('{a} et {b}, vous privilégiez tous les deux la souplesse, la spontanéité et le moment présent.'),
                    'strength' => 'Votre quotidien est léger, adaptable et rarement étouffé par des règles rigides.',
                    'friction' => 'Les tâches administratives, le budget ou les échéances lointaines risquent d\'être repoussés jusqu\'à l\'urgence.',
                    'ritual' => 'Choisissez un seul créneau court chaque mois (30 minutes) pour régler ensemble les papiers et les échéances.',
                    'topic' => 'Quels 2 ou 3 repères d\'organisation simples voulons-nous poser pour ne plus être pris de court ?',
                ],
                default => [
                    'headline' => $t('{a} et {b}, vous partagez une organisation souple et réaliste.'),
                    'strength' => 'Vous savez planifier l\'essentiel sans devenir rigides.',
                    'friction' => 'Vérifiez si une facette précise (sens de l\'ordre, ponctualité ou prudence) demande un petit ajustement.',
                    'ritual' => 'Faites un point rapide le dimanche soir sur la semaine qui arrive.',
                    'topic' => null,
                ],
            },
        };
    }
}
