<?php

namespace App\Couple\Service;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Entity\CoupleGame;
use App\Notification\Enum\NotificationType;
use App\Notification\Service\Notifier;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Logique métier de « Nos jeux à deux » (Le Salon · Sanctuaire du Couple, 10/12/2026).
 */
final class CoupleGameService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CoupleGameCatalog $catalog,
        private readonly Notifier $notifier,
    ) {
    }

    /** @return list<CoupleGame> */
    public function activeGames(Couple $couple): array
    {
        return $this->em->getRepository(CoupleGame::class)->findBy(
            ['couple' => $couple, 'status' => [CoupleGame::STATUS_ANSWERING, CoupleGame::STATUS_REVEALING]],
            ['startedAt' => 'DESC']
        );
    }

    /** @return list<CoupleGame> */
    public function finishedGames(Couple $couple, int $limit = 12): array
    {
        return $this->em->getRepository(CoupleGame::class)->findBy(
            ['couple' => $couple, 'status' => CoupleGame::STATUS_FINISHED],
            ['finishedAt' => 'DESC'],
            $limit
        );
    }

    public function start(Couple $couple, User $by, string $deckCode): CoupleGame
    {
        $deck = $this->catalog->find($deckCode);
        if (null === $deck) {
            throw new \InvalidArgumentException('Paquet de cartes introuvable.');
        }
        $game = new CoupleGame($couple, $deckCode);
        $this->em->persist($game);
        $this->em->flush();

        if ($partner = $couple->partnerOf($by)) {
            $this->notifier->notify(
                $partner,
                NotificationType::COUPLE_SANCTUARY,
                'Un jeu à deux vous attend',
                $by->getDisplayName().' a ouvert le paquet « '.$deck['title'].' » dans votre Salon.',
                '/couple/salon/jeux/'.$game->getId(),
                'couple-game-start-'.$game->getId()
            );
        }

        return $game;
    }

    /** @param array<string, mixed> $raw */
    public function saveAnswers(CoupleGame $game, User $by, array $raw): void
    {
        $deck = $this->catalog->find($game->getDeckCode());
        if (null === $deck) {
            throw new \InvalidArgumentException('Paquet de cartes introuvable.');
        }
        $clean = $this->sanitize($deck, $raw);
        $game->setAnswersFor($by, $clean);
        $this->checkReady($game, $by, $deck['title']);
        $this->em->flush();
    }

    /** @param array<string, mixed> $raw */
    public function saveGuesses(CoupleGame $game, User $by, array $raw): void
    {
        $deck = $this->catalog->find($game->getDeckCode());
        if (null === $deck) {
            throw new \InvalidArgumentException('Paquet de cartes introuvable.');
        }
        $clean = $this->sanitize($deck, $raw);
        $game->setGuessesFor($by, $clean);
        $this->checkReady($game, $by, $deck['title']);
        $this->em->flush();
    }

    public function revealStep(CoupleGame $game, string $qid, ?string $verdictA, ?string $verdictB, string $move = 'next'): void
    {
        $deck = $this->catalog->find($game->getDeckCode());
        if (null === $deck || CoupleGame::STATUS_REVEALING !== $game->getStatus()) {
            return;
        }
        if (null !== $verdictA) {
            $game->setVerdict($qid, 'a', $verdictA);
        }
        if (null !== $verdictB) {
            $game->setVerdict($qid, 'b', $verdictB);
        }
        $total = \count($deck['questions']);
        if ('prev' === $move) {
            $game->setCurrentIndex(max(0, $game->getCurrentIndex() - 1));
        } elseif ('finish' === $move || $game->getCurrentIndex() + 1 >= $total) {
            $game->finish();
            $game->getCouple()->recordActivity();
        } else {
            $game->setCurrentIndex($game->getCurrentIndex() + 1);
        }
        $this->em->flush();
    }

    /**
     * @param array<string, mixed> $deck
     * @param array<string, mixed> $raw
     * @return array<string, string>
     */
    private function sanitize(array $deck, array $raw): array
    {
        $clean = [];
        foreach ($deck['questions'] as $q) {
            $id = (string) $q['id'];
            $val = mb_substr(trim((string) ($raw[$id] ?? '')), 0, 500);
            if ('' === $val) {
                throw new \InvalidArgumentException('Répondez à toutes les cartes avant de continuer.');
            }
            $clean[$id] = $val;
        }

        return $clean;
    }

    private function checkReady(CoupleGame $game, User $by, string $title): void
    {
        if (CoupleGame::STATUS_ANSWERING !== $game->getStatus() || !$game->isReadyToReveal()) {
            return;
        }
        $game->setStatus(CoupleGame::STATUS_REVEALING);
        $game->setCurrentIndex(0);
        if ($partner = $game->getCouple()->partnerOf($by)) {
            $this->notifier->notify(
                $partner,
                NotificationType::COUPLE_SANCTUARY,
                'Les cartes sont prêtes à être révélées !',
                $by->getDisplayName().' a terminé le paquet « '.$title.' ». Ouvrez votre Salon pour découvrir vos réponses ensemble.',
                '/couple/salon/jeux/'.$game->getId(),
                'couple-game-reveal-'.$game->getId()
            );
        }
    }
}
