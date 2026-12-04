<?php

namespace App\Media\Controller\Admin;

use App\Media\Service\UsageReport;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Admin › Utilisation (04/12/2026) : ce qui est utilisé dans l'application, jamais par qui. */
#[Route('/admin/utilisation', name: 'admin_usage')]
#[IsGranted('ROLE_ADMIN')]
class UsageAdminController extends AbstractController
{
    #[Route('', name: '', methods: ['GET'])]
    public function index(UsageReport $report): Response
    {
        $now = new \DateTimeImmutable('now');
        $days = $report->dailyActive($now);
        $sections = $report->sections($now);

        return $this->render('media/admin/usage.html.twig', [
            'headline' => $report->headline($now),
            'chart' => [
                'labels' => array_map(fn (array $d) => (new \DateTimeImmutable($d['day']))->format('d/m'), $days),
                'data' => array_column($days, 'members'),
            ],
            'sections' => $sections,
            'rare' => array_values(array_filter($sections, fn (array $s) => $s['hits'] < 10)),
            'chapters' => $report->chapters($now),
            'since' => $report->since(),
            'lastVisits' => $report->lastVisits(20),
        ]);
    }
}
