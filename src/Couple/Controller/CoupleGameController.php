<?php

namespace App\Couple\Controller;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Entity\CoupleGame;
use App\Couple\Service\CoupleGameService;
use App\Couple\Service\CoupleService;
use App\Couple\Service\CoupleTopicService;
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
        private readonly CoupleGameService $games,
        private readonly CoupleTopicService $topics,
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
            'me' => $this->user(),
            'partner' => $couple->partnerOf($this->user()),
            'categories' => \App\Couple\Service\CoupleGameCatalog::CATEGORIES,
            'decks' => $this->games->decks(),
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
            $deckCode = $request->request->getString('deck');
            $subject = $request->request->getString('subject') ?: null;
            if (null !== $this->games->activeGameFor($couple, $deckCode, $subject)) {
                $this->addFlash('info', 'Une partie de ce paquet est déjà en cours : la voici.');
            }
            $game = $this->games->start($couple, $this->user(), $deckCode, $subject);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_couple_games');
        }

        return $this->redirectToRoute('app_couple_game_play', ['id' => $game->getId()]);
    }

    #[Route('/{id}', name: '_play', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function play(int $id, Request $request): Response
    {
        $couple = $this->usableCouple();
        if (null === $couple) {
            return $this->redirectToRoute('app_couple');
        }
        $game = $this->ownGame($couple, $id);
        $deck = $this->games->deck($game->getDeckCode()) ?? throw $this->createNotFoundException();
        $me = $this->user();
        $partner = $couple->partnerOf($me);
        $qids = CoupleGameService::questionIds($deck);
        $mode = 'compare' === \App\Couple\Service\CoupleGameCatalog::modeOf($deck)
            ? 'compare'
            : ($game->isSpotlight() ? 'spotlight' : 'legacy');

        if ('compare' === $mode) {
            $phase = match (true) {
                CoupleGame::STATUS_FINISHED === $game->getStatus() => 'finished',
                CoupleGame::STATUS_REVEALING === $game->getStatus() && $game->hasReactedToAll($me, $qids) => 'finished',
                CoupleGame::STATUS_REVEALING === $game->getStatus() => 'reveal',
                !$game->hasAnswered($me) => 'self',
                default => 'waiting',
            };
        } elseif ('spotlight' === $mode) {
            $isSubj = $game->isSubject($me);
            $phase = match (true) {
                CoupleGame::STATUS_FINISHED === $game->getStatus() => 'finished',
                CoupleGame::STATUS_REVEALING === $game->getStatus() => 'reveal',
                $isSubj && !$game->hasAnswered($me) => 'self',
                !$isSubj && !$game->hasGuessed($me) => 'guess',
                default => 'waiting',
            };
        } else {
            $phase = match (true) {
                CoupleGame::STATUS_FINISHED === $game->getStatus() => 'finished',
                CoupleGame::STATUS_REVEALING === $game->getStatus() && $game->hasReactedToAll($me, $qids) => 'finished',
                CoupleGame::STATUS_REVEALING === $game->getStatus() => 'reveal',
                !$game->hasAnswered($me) => 'self',
                !$game->hasGuessed($me) => 'guess',
                default => 'waiting',
            };
        }

        // La carte affichée vient de l'adresse (?carte=2) : par défaut, la première sans réaction du juge.
        $judge = 'spotlight' === $mode ? ($game->subjectUser() ?? $me) : $me;
        $idx = $request->query->getInt('carte', 0) - 1;
        if ($idx < 0 || $idx >= \count($qids)) {
            $idx = 0;
            foreach ($qids as $i => $qid) {
                if (null === $game->reactionOf($judge, $qid)) {
                    $idx = $i;
                    break;
                }
            }
        }
        if ($request->query->has('revoir') && 'finished' === $phase && CoupleGame::STATUS_REVEALING === $game->getStatus()) {
            $phase = 'reveal';
        }

        return $this->render('couple/games/play.html.twig', [
            'couple' => $couple,
            'me' => $me,
            'partner' => $partner,
            'game' => $game,
            'deck' => $deck,
            'mode' => $mode,
            'phase' => $phase,
            'currentIndex' => $idx,
            'currentQuestion' => $deck['questions'][$idx] ?? null,
            'verdicts' => 'compare' === $mode ? CoupleGame::VERDICTS_COMPARE : CoupleGame::VERDICTS,
            'partnerDone' => null !== $partner && $game->hasReactedToAll($partner, $qids),
            'openTopics' => array_map(static fn ($t) => mb_strtolower($t->getText()), $this->topics->list($couple)['open']),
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
        $card = $request->request->getInt('carte', 1);
        $move = $request->request->getString('move', 'next');
        $verdict = $request->request->getString('verdict');
        if ('' !== $verdict || 'prev' !== $move) {
            try {
                $this->games->react($game, $this->user(), $request->request->getString('qid'), $verdict);
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('app_couple_game_play', ['id' => $game->getId(), 'carte' => $card, 'revoir' => 1, '_fragment' => 'revelation']);
            }
        }
        if ('finish' === $move) {
            return $this->redirectToRoute('app_couple_game_play', ['id' => $game->getId(), '_fragment' => 'bilan']);
        }

        return $this->redirectToRoute('app_couple_game_play', ['id' => $game->getId(), 'carte' => max(1, 'prev' === $move ? $card - 1 : $card + 1), 'revoir' => 1, '_fragment' => 'revelation']);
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
