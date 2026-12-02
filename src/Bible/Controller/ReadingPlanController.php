<?php

namespace App\Bible\Controller;

use App\Bible\Service\BibleBooks;
use App\Bible\Service\ReadingPlans;
use App\Compte\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Les plans de lecture de la Bible (02/12/2026) : la liste est publique (/bible/plans, dans BibleController), le suivi
 * est réservé à la personne connectée.
 */
#[Route('/mes-passages/plans', name: 'app_bible_plan_')]
final class ReadingPlanController extends AbstractController
{
    public function __construct(private readonly ReadingPlans $plans)
    {
    }

    #[Route('/{key}', name: 'show', requirements: ['key' => '[a-z0-9-]+'], methods: ['GET'])]
    public function show(string $key): Response
    {
        $user = $this->user();
        if (!ReadingPlans::exists($key)) {
            throw $this->createNotFoundException();
        }
        $progress = $this->plans->progress($user, $key);
        $calendar = $this->plans->calendar($key);

        return $this->render('bible/plan.html.twig', [
            'key' => $key,
            'plan' => ReadingPlans::PLANS[$key],
            'progress' => $progress,
            'status' => $progress ? $this->plans->status($progress) : null,
            'days' => array_map(fn (array $chapters) => ['label' => ReadingPlans::label($chapters), 'chapters' => array_map(fn ($c) => ['slug' => BibleBooks::slug($c[0]), 'chapter' => $c[1], 'label' => BibleBooks::chapterLabel($c[0], $c[1])], $chapters)], $calendar),
        ]);
    }

    #[Route('/{key}/commencer', name: 'start', requirements: ['key' => '[a-z0-9-]+'], methods: ['POST'])]
    public function start(string $key, Request $request): RedirectResponse
    {
        $user = $this->user();
        if (!ReadingPlans::exists($key) || !$this->isCsrfTokenValid('bible_plan', $request->getPayload()->getString('_token'))) {
            return $this->redirectToRoute('app_bible_plans');
        }
        [, $habit] = $this->plans->start($user, $key);
        $this->addFlash('success', $habit
            ? 'C\'est parti ! Le rituel « Lecture biblique » est dans Mon quotidien : cochez-le chaque jour en lisant.'
            : 'C\'est parti ! (Votre offre gratuite a déjà son nombre maximal de rituels : le plan se suit ici, sans rituel.)');

        return $this->redirectToRoute('app_bible_plan_show', ['key' => $key]);
    }

    #[Route('/{key}/jour', name: 'day', requirements: ['key' => '[a-z0-9-]+'], methods: ['POST'])]
    public function day(string $key, Request $request): RedirectResponse
    {
        $user = $this->user();
        $p = $request->getPayload();
        $progress = ReadingPlans::exists($key) ? $this->plans->progress($user, $key) : null;
        if (!$progress || !$this->isCsrfTokenValid('bible_plan', $p->getString('_token'))) {
            return $this->redirectToRoute('app_bible_plans');
        }
        try {
            $this->plans->markDay($progress, $p->getInt('jour'), $p->getBoolean('fait'));
        } catch (\InvalidArgumentException) {
            return $this->redirectToRoute('app_bible_plan_show', ['key' => $key]);
        }
        if (null !== $progress->getFinishedAt()) {
            $this->addFlash('success', 'Bravo, vous avez terminé « '.ReadingPlans::PLANS[$key][0].' » !');
        }
        $back = $p->getString('retour');

        return $back && preg_match('#^/(?![/\\\\])[^\s]*$#', $back) ? $this->redirect($back) : $this->redirectToRoute('app_bible_plan_show', ['key' => $key]);
    }

    #[Route('/{key}/arreter', name: 'stop', requirements: ['key' => '[a-z0-9-]+'], methods: ['POST'])]
    public function stop(string $key, Request $request): RedirectResponse
    {
        $user = $this->user();
        $progress = ReadingPlans::exists($key) ? $this->plans->progress($user, $key) : null;
        if ($progress && $this->isCsrfTokenValid('bible_plan', $request->getPayload()->getString('_token'))) {
            $this->plans->stop($progress);
            $this->addFlash('success', 'Le plan est arrêté. Le rituel reste dans Mon quotidien : vous pouvez le garder ou le supprimer.');
        }

        return $this->redirectToRoute('app_bible_plans');
    }

    private function user(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
