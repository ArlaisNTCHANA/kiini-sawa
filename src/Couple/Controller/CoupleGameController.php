<?php

namespace App\Couple\Controller;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Entity\CoupleGame;
use App\Couple\Service\CoupleGameCatalog;
use App\Couple\Service\CoupleGameService;
use App\Couple\Service\CoupleService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Nos jeux à deux » dans Le Salon du Sanctuaire du Couple (10/12/2026).
 */
#[Route('/couple/salon/jeux', name: 'app_couple_game')]
#[IsGranted('ROLE_USER')]
class CoupleGameController extends AbstractController
{
    public function __construct(
        private readonly CoupleService $couples,
        private readonly CoupleGameCatalog $catalog,
        private readonly CoupleGameService $games,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 's', methods: ['GET'])]
    public function index(): Response
    {
        $couple = $this->usableCouple();
        if (null === $couple) {
            return $this->redirectToRoute('app_couple');
        }
        $finished = $this->games->finishedGames($couple);

        return $this->render('couple/games/index.html.twig', [
            'couple' => $couple,
            'partner' => $couple->partnerOf($this->user()),
            'decks' => $this->catalog->all(),
            'activeGames' => $this->games->activeGames($couple),
            'finishedGames' => $finished,
            'playedCodes' => array_values(array_unique(array_map(static fn (CoupleGame $g) => $g->getDeckCode(), $finished))),
        ]);
    }

    #[Route('/commencer', name: '_start', methods: ['POST'])]
    public function start(Request $request): Response
    {
        $couple = $this->postedCouple($request);
        try {
            $game = $this->games->start($couple, $this->user(), $request->request->getString('deck'));
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_couple_games');
        }

        return $this->redirectToRoute('app_couple_game_play', ['id' => $game->getId()]);
    }

    #[Route('/{id}', name: '_play', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function play(int $id): Response
    {
        $couple = $this->usableCouple();
        if (null === $couple) {
            return $this->redirectToRoute('app_couple');
        }
        $game = $this->ownGame($couple, $id);
        $deck = $this->catalog->find($game->getDeckCode());
        if (null === $deck) {
            throw $this->createNotFoundException();
        }
        $me = $this->user();
        $partner = $couple->partnerOf($me);
        $phase = match (true) {
            CoupleGame::STATUS_FINISHED === $game->getStatus() => 'finished',
            CoupleGame::STATUS_REVEALING === $game->getStatus() => 'reveal',
            !$game->hasAnswered($me) => 'self',
            !$game->hasGuessed($me) => 'guess',
            default => 'waiting',
        };

        $questions = $deck['questions'];
        $idx = min($game->getCurrentIndex(), max(0, \count($questions) - 1));

        return $this->render('couple/games/play.html.twig', [
            'couple' => $couple,
            'me' => $me,
            'partner' => $partner,
            'partnerA' => $couple->getPartnerA(),
            'partnerB' => $couple->getPartnerB(),
            'game' => $game,
            'deck' => $deck,
            'phase' => $phase,
            'currentIndex' => $idx,
            'currentQuestion' => $questions[$idx] ?? null,
            'verdicts' => CoupleGame::VERDICTS,
        ]);
    }

    #[Route('/{id}/reponses', name: '_answers', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function saveAnswers(int $id, Request $request): Response
    {
        $couple = $this->postedCouple($request);
        $game = $this->ownGame($couple, $id);
        try {
            $this->games->saveAnswers($game, $this->user(), $request->request->all('answers'));
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_couple_game_play', ['id' => $game->getId()]);
    }

    #[Route('/{id}/devinettes', name: '_guesses', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function saveGuesses(int $id, Request $request): Response
    {
        $couple = $this->postedCouple($request);
        $game = $this->ownGame($couple, $id);
        try {
            $this->games->saveGuesses($game, $this->user(), $request->request->all('guesses'));
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_couple_game_play', ['id' => $game->getId()]);
    }

    #[Route('/{id}/reveler', name: '_reveal', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function reveal(int $id, Request $request): Response
    {
        $couple = $this->postedCouple($request);
        $game = $this->ownGame($couple, $id);
        $qid = $request->request->getString('qid');
        $verdictA = $request->request->getString('verdictA') ?: null;
        $verdictB = $request->request->getString('verdictB') ?: null;
        $move = $request->request->getString('move', 'next');
        $this->games->revealStep($game, $qid, $verdictA, $verdictB, $move);

        return $this->redirectToRoute('app_couple_game_play', ['id' => $game->getId()]);
    }

    private function ownGame(Couple $couple, int $id): CoupleGame
    {
        $game = $this->em->getRepository(CoupleGame::class)->find($id);
        if (!$game instanceof CoupleGame || $game->getCouple()->getId() !== $couple->getId()) {
            throw $this->createNotFoundException();
        }

        return $game;
    }

    private function usableCouple(): ?Couple
    {
        $couple = $this->couples->coupleOf($this->user());

        return $couple && $this->couples->canUse($couple) ? $couple : null;
    }

    private function postedCouple(Request $request): Couple
    {
        $couple = $this->usableCouple();
        if (null === $couple || !$this->isCsrfTokenValid('couple', $request->request->getString('_csrf_token'))) {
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
