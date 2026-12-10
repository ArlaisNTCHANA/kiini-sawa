<?php

namespace App\Couple\Controller;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Service\CoupleService;
use App\Couple\Service\CoupleTopicService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** « À aborder » au Salon (RFC-003, lot R2) : ajouter un sujet (depuis le rapport croisé ou à la main), le cocher, le retirer. */
class CoupleTopicController extends AbstractController
{
    public function __construct(private readonly CoupleService $couples, private readonly CoupleTopicService $topics)
    {
    }

    #[Route('/couple/salon/sujets', name: 'app_couple_topic_add', methods: ['POST'])]
    public function add(Request $request): Response
    {
        $couple = $this->postedCouple($request);
        $fromReport = 'rapport' === $request->request->getString('source');
        try {
            $added = $this->topics->add($couple, $this->user(), $request->request->getString('text'), $fromReport ? 'rapport' : null);
            $this->addFlash('success', $added ? 'Sujet ajouté à la liste « À aborder » du Salon.' : 'Ce sujet est déjà dans votre liste « À aborder ».');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $fromReport
            ? $this->redirectToRoute('app_couple_report', ['_fragment' => 'en-parler'])
            : $this->redirectToRoute('app_couple_salon', ['_fragment' => 'a-aborder']);
    }

    #[Route('/couple/salon/sujets/{id}', name: 'app_couple_topic_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(int $id, Request $request): Response
    {
        $couple = $this->postedCouple($request);
        $topic = $this->topics->find($couple, $id);
        if (null === $topic) {
            throw $this->createNotFoundException();
        }
        'retirer' === $request->request->getString('action') ? $this->topics->remove($topic) : $this->topics->toggle($topic);

        return $this->redirectToRoute('app_couple_salon', ['_fragment' => 'a-aborder']);
    }

    private function postedCouple(Request $request): Couple
    {
        $couple = $this->couples->coupleOf($this->user());
        if (null === $couple || !$couple->isActive() || !$this->couples->canUse($couple) || !$this->isCsrfTokenValid('couple', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        return $couple;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
