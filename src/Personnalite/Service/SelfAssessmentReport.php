<?php

namespace App\Personnalite\Service;

use App\Personnalite\Psychometrie\Content;
use App\Personnalite\Entity\ProfileTest;
use App\Personnalite\Psychometrie\ReportCharts;

/**
 * Prépare les rapports illustrés des auto-évaluations « Équilibre de Vie » et « Hygiène de Vie ».
 */
final class SelfAssessmentReport
{
    public const TEMPLATES = [
        'EQUILIBRE' => 'personnalite/assessment/report/self.html.twig',
        'HYGIENE' => 'personnalite/assessment/report/self.html.twig',
    ];
    /** Équilibre de Vie, version 2 (profil de roue et un seul cercle prioritaire). */
    public const TEMPLATE_V2 = 'personnalite/assessment/report/equilibre_v2.html.twig';

    public function build(ProfileTest $test): ?array
    {
        $type = strtoupper($test->getType());
        $data = json_decode($test->getResult(), true);
        if (!isset(self::TEMPLATES[$type]) || !\is_array($data)) {
            return null;
        }
        $base = ['template' => self::TEMPLATES[$type], 'type' => $type, 'test' => $test, 'assessment' => ['takenAt' => $test->getDate()], 'quality' => []];
        if ('EQUILIBRE' === $type && EquilibreV2::isV2($data)) {
            return ['template' => self::TEMPLATE_V2] + $base + $this->equilibreV2($data);
        }

        return $base + ('EQUILIBRE' === $type ? $this->equilibre($data) : $this->hygiene($data));
    }

    private function areas(array $scores, array $profiles): array
    {
        $areas = [];
        foreach ($profiles as $key => $p) {
            $v = (float) ($scores[$key] ?? 5);
            $level = SelfAssessmentProfiles::level($v);
            $areas[$key] = $p + ['key' => $key, 'value' => $v, 'level' => $level, 'levelLabel' => SelfAssessmentProfiles::levelLabel($level)];
        }

        return $areas;
    }

    private function summary(array $areas): array
    {
        $sorted = $areas;
        uasort($sorted, fn ($a, $b) => $a['value'] <=> $b['value']);
        $avg = array_sum(array_column($areas, 'value')) / max(1, \count($areas));

        return [
            'avg' => round($avg, 1),
            'priorities' => \array_slice($sorted, 0, 3, true),
            'supports' => \array_slice(array_reverse($sorted, true), 0, 2, true),
            'bars' => ReportCharts::uri(ReportCharts::hbars(array_map(fn ($a) => ['label' => $a['label'], 'value' => $a['value'] * 10, 'color' => $a['color'], 'strong' => 'low' === $a['level']], array_values($sorted)), 200)),
            'gauge' => ReportCharts::uri(ReportCharts::levelGauge($avg * 10, $avg < 5 ? '#DC2626' : ($avg < 7.5 ? '#D97706' : '#16A34A'))),
            'globalLevel' => SelfAssessmentProfiles::level($avg),
        ];
    }

    private function equilibre(array $scores): array
    {
        $areas = $this->areas($scores, Content::get(SelfAssessmentProfiles::equilibreKeysOf($scores)));
        foreach ($areas as $k => $a) {
            [$areas[$k]['text'], $areas[$k]['actions']] = $a[$a['level']];
        }

        return ['areas' => $areas, 'summary' => $this->summary($areas),
            'wheel' => ReportCharts::uri(ReportCharts::wheel(array_map(fn ($a) => ['label' => $a['label'], 'value' => $a['value'], 'color' => $a['color']], array_values($areas))))];
    }

    /**
     * Version 2 : satisfaction (0 à 10) et place voulue par cercle, profil de la roue, un seul cercle prioritaire.
     * « summary.priorities » ne contient que ce cercle et « summary.supports » les deux cercles les mieux notés :
     * Mon profil KIINI SAWA (ProfileSynthesis) les lit pour toutes les versions.
     */
    private function equilibreV2(array $data): array
    {
        $r = EquilibreV2::analyse($data);
        $c = EquilibreV2::content();
        $places = $c['place']['choices'];
        $areas = $this->areas($r['s'], Content::get('self.equilibre'));
        foreach ($areas as $k => $a) {
            [$areas[$k]['text'], $areas[$k]['actions']] = $a[$a['level']];
            $placeIndex = (int) ($data['a'][$k] ?? 2);
            $areas[$k]['what'] = $c['circles'][$k]['help'] ?? $a['what']; // même définition que dans le questionnaire
            $areas[$k] += ['want' => $r['want'][$k], 'wantLabel' => $places[$placeIndex] ?? '', 'gap' => $r['gap'][$k], 'observation' => $r['observations'][$k],
                'factLabel' => $c['circles'][$k]['choices'][(int) ($data['b'][$k] ?? 0)] ?? ''];
        }
        $sorted = $areas;
        uasort($sorted, fn ($x, $y) => $y['value'] <=> $x['value']);
        $avg = $r['size'];

        return ['areas' => $areas, 'analysis' => $r, 'content' => $c,
            'profile' => $c['profiles'][$r['profile']],
            'summary' => [
                'avg' => $avg,
                'priorities' => $r['focus'] ? [$r['focus'] => $areas[$r['focus']]] : [],
                'supports' => \array_slice($sorted, 0, 2, true),
                'gauge' => ReportCharts::uri(ReportCharts::levelGauge($avg * 10, $avg < 5 ? '#DC2626' : ($avg < 7.5 ? '#D97706' : '#16A34A'))),
                'globalLevel' => SelfAssessmentProfiles::level($avg),
            ],
            'wheel' => ReportCharts::uri(ReportCharts::wheel(array_map(fn ($a) => ['label' => $a['label'], 'value' => $a['value'], 'color' => $a['color'], 'target' => $a['want']], array_values($areas))))];
    }

    private function hygiene(array $data): array
    {
        $areas = $this->areas($data['axes'] ?? [], Content::get('self.hygiene'));
        foreach ($areas as $k => $a) {
            $areas[$k]['text'] = $a[$a['level']];
            $subs = $data['details'][$k] ?? [];
            $areas[$k]['subs'] = $subs;
            $areas[$k]['subChart'] = $subs ? ReportCharts::uri(ReportCharts::hbars(array_map(fn ($label, $v) => ['label' => $label, 'value' => $v * 10, 'color' => $a['color'], 'strong' => $v < 5], array_keys($subs), array_values($subs)), 200)) : null;
        }

        return ['areas' => $areas, 'summary' => $this->summary($areas),
            'wheel' => ReportCharts::uri(ReportCharts::wheel(array_map(fn ($a) => ['label' => $a['label'], 'value' => $a['value'], 'color' => $a['color']], array_values($areas))))];
    }
}
