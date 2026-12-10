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
}
