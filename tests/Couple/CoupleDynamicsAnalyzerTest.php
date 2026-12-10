<?php

namespace App\Tests\Couple;

use App\Couple\Service\CoupleDynamicsAnalyzer;
use PHPUnit\Framework\TestCase;

final class CoupleDynamicsAnalyzerTest extends TestCase
{
    public function testDetectsHiddenFacetVarianceUnderCloseDomainScores(): void
    {
        $analyzer = new CoupleDynamicsAnalyzer();
        $profileA = ['domains' => ['C' => ['score' => 62, 'facets' => [
            'C2' => ['score' => 88, 'label' => 'Sens de l\'ordre'],
            'C5' => ['score' => 38, 'label' => 'Autodiscipline'],
        ]]]];
        $profileB = ['domains' => ['C' => ['score' => 60, 'facets' => [
            'C2' => ['score' => 32, 'label' => 'Sens de l\'ordre'],
            'C5' => ['score' => 84, 'label' => 'Autodiscipline'],
        ]]]];

        $d = $analyzer->analyzeDomain('C', 'Conscience', 62, 60, 'Paul', 'Sarah', $profileA, $profileB);

        $this->assertSame('balanced', $d['mode']);
        $this->assertNotNull($d['hiddenNote']);
        $this->assertStringContainsString('Nuance cachée', $d['hiddenNote']);
        $this->assertStringContainsString('Sens de l\'ordre', $d['hiddenNote']);
        $this->assertStringContainsString('Paul', $d['hiddenNote']);
        $this->assertStringContainsString('Sarah', $d['hiddenNote']);
        // Formulation neutre (10/12/2026) : on « se reconnaît » dans une facette, on ne lui « accorde » pas de place
        $this->assertStringContainsString('se reconnaît nettement plus', $d['hiddenNote']);
        $this->assertStringNotContainsString('accorde', $d['hiddenNote']);
        // Repères identiques à « Le regard » : 60 et plus = marqué, 40 et moins = discret
        $this->assertSame('high', $d['aLevel']);
        $this->assertSame('high', $d['bLevel']);
        $this->assertSame('mid', \App\Couple\Service\PartnerViewService::level(59));
        $this->assertSame('low', \App\Couple\Service\PartnerViewService::level(40));
    }

    public function testDetectsDoubleHighAmplificationAndPursueWithdrawCycle(): void
    {
        $analyzer = new CoupleDynamicsAnalyzer();
        $domains = [
            'N' => $analyzer->analyzeDomain('N', 'Sensibilité émotionnelle', 74, 34, 'Sarah', 'Paul', [], []),
            'E' => $analyzer->analyzeDomain('E', 'Extraversion', 62, 40, 'Sarah', 'Paul', [], []),
            'O' => $analyzer->analyzeDomain('O', 'Ouverture', 55, 52, 'Sarah', 'Paul', [], []),
            'A' => $analyzer->analyzeDomain('A', 'Agréabilité', 76, 72, 'Sarah', 'Paul', [], []),
            'C' => $analyzer->analyzeDomain('C', 'Conscience', 72, 42, 'Sarah', 'Paul', [], []),
        ];

        $this->assertSame('complementarity', $domains['N']['mode']);
        $this->assertSame('both_high', $domains['A']['mode']);
        $this->assertStringContainsString('Sarah', $domains['N']['headline']);
        $this->assertStringContainsString('Paul', $domains['N']['headline']);
        $this->assertNotNull($domains['N']['topic']);

        $summary = $analyzer->synthesize($domains, ['a' => ['code' => 'I'], 'b' => ['code' => 'S']], null, 'Sarah', 'Paul');
        $this->assertNotNull($summary);
        $this->assertNotEmpty($summary['patterns']);
        $titles = array_column($summary['patterns'], 'title');
        $this->assertTrue(
            (bool) array_filter($titles, fn (string $t) => str_contains($t, 'parler tout de suite / se replier')),
            'Le cycle poursuite/retrait doit être détecté quand N est contrasté face à un conjoint calme/discret.'
        );
    }

    public function testAxesAndTensionGuideNameBothPartners(): void
    {
        $analyzer = new CoupleDynamicsAnalyzer();
        $axes = $analyzer->analyzeAxes(
            ['EI' => ['letter' => 'E'], 'SN' => ['letter' => 'S'], 'TF' => ['letter' => 'T'], 'JP' => ['letter' => 'J']],
            ['EI' => ['letter' => 'I'], 'SN' => ['letter' => 'S'], 'TF' => ['letter' => 'F'], 'JP' => ['letter' => 'P']],
            'Paul',
            'Sarah',
        );

        $this->assertCount(4, $axes);
        $this->assertFalse($axes[0]['same']);
        $this->assertStringContainsString('Paul', $axes[0]['reading']);
        $this->assertStringContainsString('Sarah', $axes[0]['reading']);
        $this->assertTrue($axes[1]['same']);
        $this->assertNotNull($axes[1]['reading']);

        $tension = $analyzer->tensionGuide('D', 'S', 'Paul', 'Sarah');
        $this->assertStringContainsString('Paul', $tension);
        $this->assertStringContainsString('Sarah', $tension);
    }

    /**
     * Relecture du 10/12/2026 : le site ne connaît pas le sexe des conjoints, donc aucun accord au masculin sur un
     * prénom ; et « Awa et Paul » ne se conjugue pas à la 2e personne (« Awa et Paul, vous… »).
     */
    public function testEveryTextIsCorrectForAWifeAndAHusband(): void
    {
        $analyzer = new CoupleDynamicsAnalyzer();
        $texts = [];
        $collect = function (mixed $v) use (&$collect, &$texts): void {
            if (\is_string($v)) {
                $texts[] = $v;
            } elseif (\is_array($v)) {
                array_walk($v, $collect);
            }
        };
        // Toutes les configurations : grand écart, nuance, deux hauts, deux bas, équilibre ; dans les deux sens
        $pairs = [[85, 40], [40, 85], [70, 55], [55, 70], [75, 70], [30, 28], [50, 47]];
        foreach (['N', 'E', 'O', 'A', 'C'] as $code) {
            foreach ($pairs as [$sa, $sb]) {
                $collect($analyzer->analyzeDomain($code, $code, $sa, $sb, 'Awa', 'Paul', [], []));
            }
        }
        foreach ([[[72, 40], [30, 28], [80, 45], [85, 50], [70, 68]], [[40, 72], [75, 70], [45, 80], [50, 85], [30, 28]], [[70, 68], [30, 28], [75, 70], [75, 70], [75, 70]]] as $scores) {
            $domains = [];
            foreach (['N', 'E', 'C', 'A', 'O'] as $k => $code) {
                $domains[$code] = $analyzer->analyzeDomain($code, $code, $scores[$k][0], $scores[$k][1], 'Awa', 'Paul', [], []);
            }
            $collect($analyzer->synthesize($domains, ['a' => ['code' => 'I'], 'b' => ['code' => 'S']], null, 'Awa', 'Paul'));
        }
        foreach (['D', 'I', 'S', 'C'] as $x) {
            foreach (['D', 'I', 'S', 'C'] as $y) {
                $texts[] = $analyzer->tensionGuide($x, $y, 'Awa', 'Paul');
            }
        }
        $collect($analyzer->analyzeAxes(['EI' => ['letter' => 'E'], 'SN' => ['letter' => 'S'], 'TF' => ['letter' => 'T'], 'JP' => ['letter' => 'J']], ['EI' => ['letter' => 'I'], 'SN' => ['letter' => 'N'], 'TF' => ['letter' => 'F'], 'JP' => ['letter' => 'J']], 'Awa', 'Paul'));

        $this->assertGreaterThan(100, \count($texts));
        foreach ($texts as $text) {
            $this->assertDoesNotMatchRegularExpression('/(Awa|Paul) et (Awa|Paul) (?!,)\S+ez\b/u', $text, 'Accord avec les prénoms');
            $this->assertDoesNotMatchRegularExpression('/(Awa|Paul)\b[^.;:?]{0,60}\b(seul|écouté|rassuré|freiné|vidé|jugé|surveillé|indifférent|excessif|prudent|attiré|structuré|enfermé|qu\'il)\b/u', $text, 'Accord au masculin sur un prénom : '.$text);
        }
    }
}
