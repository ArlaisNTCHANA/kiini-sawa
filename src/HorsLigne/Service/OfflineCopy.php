<?php

namespace App\HorsLigne\Service;

use App\Abonnement\Service\Entitlements;
use App\Compte\Entity\User;
use App\Methode\Service\BookLibrary;
use App\Personnalite\Psychometrie\Instruments;
use App\Personnalite\Psychometrie\ReportBuilder;
use App\Personnalite\Repository\AssessmentRepository;
use App\PlanDeVie\Service\PlanCatalog;
use App\PlanDeVie\Service\PlanDataProvider;
use App\PlanDIntendance\Repository\StewardshipRhythmRepository;
use App\PlanDIntendance\Service\StewardshipInventory;
use App\Planner\Entity\PlannerTask;
use App\Rapide\Service\QuickDay;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Twig\Environment;

/**
 * Copie de lecture hors ligne (lot 1, 29/11/2026, docs/ETUDE-hors-ligne.md) : ce que la personne peut relire sans réseau
 * sur un appareil où elle l'a accepté.
 *
 * - le livre KIINI : texte intégral des chapitres publics, et de tous les chapitres pour un compte PRO (comme en ligne) ;
 * - ses plans ouverts : la vue imprimable de chaque plan (page autonome, sans script ni fichier externe) ;
 * - le dernier rapport de chacun de ses tests : la version imprimable du rapport ;
 * - son agenda des 30 prochains jours.
 *
 * Rien qui concerne une autre personne (Partenaires de Redevabilité, couple, organisation). Chaque bloc est construit à
 * part : si l'un échoue, les autres partent quand même.
 */
final class OfflineCopy
{
    public const VERSION = 1;
    public const AGENDA_DAYS = 30;
    /** Au-delà, l'appareil efface la copie (aucune connexion depuis). */
    public const MAX_AGE_DAYS = 30;

    public function __construct(
        private readonly BookLibrary $library,
        private readonly Entitlements $entitlements,
        private readonly PlanDataProvider $plans,
        private readonly AssessmentRepository $assessments,
        private readonly ReportBuilder $reports,
        private readonly EntityManagerInterface $em,
        private readonly Environment $twig,
        private readonly QuickDay $quick,
        private readonly LoggerInterface $logger,
        private readonly StewardshipInventory $stewardship,
        private readonly StewardshipRhythmRepository $rhythms,
    ) {
    }

    public function build(User $user): array
    {
        return [
            'v' => self::VERSION,
            'account' => $this->quick->accountKey($user),
            'name' => $user->getDisplayName(),
            'pro' => $this->entitlements->isPro($user),
            'generatedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'maxAgeDays' => self::MAX_AGE_DAYS,
            'book' => $this->safely('livre', fn () => $this->book($user)),
            'plans' => $this->safely('plans', fn () => $this->plans($user)),
            'tests' => $this->safely('tests', fn () => $this->tests($user)),
            'agenda' => $this->safely('agenda', fn () => $this->agenda($user)),
        ];
    }

    /** @return list<array{slug: string, title: string, minutes: int, html: ?string, locked: bool}> */
    private function book(User $user): array
    {
        $full = $this->entitlements->can($user, 'method');
        $out = [];
        foreach ($this->library->all() as $ch) {
            $open = $full || $this->library->isPublic($ch['slug']);
            $data = $open ? $this->library->get($ch['slug']) : null;
            $out[] = ['slug' => $ch['slug'], 'title' => $ch['title'], 'minutes' => (int) ($ch['minutes'] ?? 0),
                'html' => $data['html'] ?? null, 'locked' => !$open];
        }

        return $out;
    }

    /** @return list<array{key: string, label: string, question: string, html: string}> */
    private function plans(User $user): array
    {
        $locked = $this->entitlements->lockedPlans($user);
        $life = $strategies = null;
        $out = [];
        foreach (PlanCatalog::PLANS as $key => $plan) {
            if (\in_array($key, $locked, true)) {
                continue;
            }
            try {
                // Comme les vues imprimables du site (le Plan d'Intendance a ses propres données, voir PlanDIntendanceController)
                $data = match ($key) {
                    'VIE' => $life ??= $this->plans->getLifePlanData($user),
                    'INTENDANCE' => $this->stewardship->overview($user) + ['rhythm' => $this->rhythms->findOneBy(['user' => $user]), 'name' => $user->getDisplayName()],
                    default => $strategies ??= $this->plans->getStrategiesData($user),
                };
                $out[] = ['key' => $key, 'label' => $plan['label'], 'question' => $plan['question'],
                    'html' => $this->twig->render($plan['template'], $data + ['variant' => 'EMAIL'])];
            } catch (\Throwable $e) {
                $this->logger->warning('Copie hors ligne : plan non préparé', ['plan' => $key, 'exception' => $e]);
            }
        }

        return $out;
    }

    /** @return list<array{instrument: string, name: string, date: string, html: string}> */
    private function tests(User $user): array
    {
        $seen = [];
        $out = [];
        foreach ($this->assessments->findForUser($user) as $a) {
            $slug = $a->getInstrument();
            if (isset($seen[$slug]) || !isset(Instruments::CATALOG[$slug])) {
                continue;
            }
            $seen[$slug] = true;
            try {
                $data = $this->reports->build($a) + ['name' => $user->getDisplayName(), 'confirmation' => null, 'cross' => null, 'crossInsights' => []];
                $template = $data['template'] ? 'personnalite/assessment/report/pdf.html.twig' : 'personnalite/assessment/report_pdf.html.twig';
                $out[] = ['instrument' => $slug, 'name' => Instruments::CATALOG[$slug]['name'], 'date' => $a->getTakenAt()->format('Y-m-d'),
                    'html' => $this->twig->render($template, $data + ['body' => $data['template']])];
            } catch (\Throwable $e) {
                $this->logger->warning('Copie hors ligne : rapport non préparé', ['instrument' => $slug, 'exception' => $e]);
            }
        }

        return $out;
    }

    /** @return list<array{date: string, title: string, start: ?string, end: ?string, allDay: bool, done: bool}> */
    private function agenda(User $user): array
    {
        $start = new \DateTimeImmutable('today');
        $tasks = $this->em->getRepository(PlannerTask::class)->createQueryBuilder('t')
            ->where('t.user = :user')->andWhere('t.date >= :start')->andWhere('t.date < :end')
            ->setParameter('user', $user)->setParameter('start', $start)->setParameter('end', $start->modify('+'.self::AGENDA_DAYS.' days'))
            ->orderBy('t.date', 'ASC')->addOrderBy('t.startTime', 'ASC')
            ->setMaxResults(300)->getQuery()->getResult();

        return array_map(fn (PlannerTask $t) => [
            'date' => $t->getDate()->format('Y-m-d'), 'title' => (string) $t->getTitle(),
            'start' => $t->getStartTime()?->format('H:i'), 'end' => $t->getEndTime()?->format('H:i'),
            'allDay' => $t->isAllDay(), 'done' => $t->isCompleted(),
        ], $tasks);
    }

    private function safely(string $part, callable $build): array
    {
        try {
            return $build();
        } catch (\Throwable $e) {
            $this->logger->error('Copie hors ligne : partie non préparée', ['partie' => $part, 'exception' => $e]);

            return [];
        }
    }
}
