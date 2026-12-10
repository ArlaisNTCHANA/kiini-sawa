<?php

namespace App\Planner\Controller;

use App\Compte\Entity\User;
use App\Contenu\Service\SiteTexts;
use App\Planner\Service\OverdueTasks;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** « Repartir en paix » (10/12/2026) : remettre à aujourd'hui les tâches de l'Agenda restées en retard. */
#[IsGranted('ROLE_USER')]
final class OverdueTasksController extends AbstractController
{
    #[Route('/planner/retard/aujourdhui', name: 'app_planner_overdue_today', methods: ['POST'])]
    public function moveToToday(Request $request, OverdueTasks $overdue, SiteTexts $texts): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('agenda_retard', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        /** @var User $user */
        $user = $this->getUser();
        $moved = $overdue->moveToToday($user, new \DateTimeImmutable('today'));
        if ($moved > 0) {
            $this->addFlash('success', strtr(1 === $moved
                ? $texts->get('accueil.retour.taches_faites_une', 'Votre tâche en retard est remise à aujourd\'hui. Faites ce que vous pouvez, le reste attendra.')
                : $texts->get('accueil.retour.taches_faites', 'Vos {n} tâches en retard sont remises à aujourd\'hui. Faites ce que vous pouvez, le reste attendra.'), ['{n}' => (string) $moved]));
        }

        return $this->redirectToRoute('app_planner');
    }
}
