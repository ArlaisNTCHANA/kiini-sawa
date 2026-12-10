<?php

namespace App\Couple\Controller;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Entity\CoupleGame;
use App\Couple\Service\CoupleService;
use App\Couple\Service\CoupleTopicService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** « À aborder » au Salon (RFC-003, lot R2) : ajouter un sujet (depuis le rapport croisé, un jeu à deux ou à la main), le cocher, le retirer. */
class CoupleTopicController extends AbstractController
{
    public function __construct(
        private readonly CoupleService $couples,
        private readonly CoupleTopicService $topics,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/couple/salon/sujets', name: 'app_couple_topic_add', methods: ['POST'])]
    public function add(Request $request): Response
    {
        $couple = $this->postedCouple($request);
        $source = $request->request->getString('source');
        $fromReport = 'rapport' === $source;
        // Depuis une partie de « Nos jeux à deux » : retour au bilan de cette partie (si elle est bien à ce couple)
        $game = 'jeu' === $source ? $this->em->getRepository(CoupleGame::class)->find($request->request->getInt('jeu')) : null;
        if (null !== $game && $game->getCouple()->getId() !== $couple->getId()) {
            $game = null;
        }
        try {
            $added = $this->topics->add($couple, $this->user(), $request->request->getString('text'), $fromReport ? 'rapport' : (null !== $game ? 'jeu' : null));
            $this->addFlash('success', $added ? 'Sujet ajouté à la liste « À aborder » du Salon.' : 'Ce sujet est déjà dans votre liste « À aborder ».');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        if (null !== $game) {
            return $this->redirectToRoute('app_couple_game_play', ['id' => $game->getId(), '_fragment' => 'cartes']);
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
