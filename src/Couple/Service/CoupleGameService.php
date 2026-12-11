<?php

namespace App\Couple\Service;

use App\Compte\Entity\User;
use App\Contenu\Service\SiteTexts;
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
        private readonly SiteTexts $texts,
    ) {
    }

    /**
     * Les paquets, avec les textes modifiés dans Admin › Textes du site.
     *
     * @return array<string, array<string, mixed>>
     */
    public function decks(): array
    {
        $out = [];
        foreach ($this->catalog->all() as $code => $deck) {
            foreach (CoupleGameCatalog::DECK_FIELDS as $key => $field) {
                $deck[$key] = $this->texts->get(CoupleGameCatalog::code($code, $field), (string) ($deck[$key] ?? ''));
            }
            foreach ($deck['questions'] as $i => $q) {
                foreach (CoupleGameCatalog::CARD_FIELDS as $key => $field) {
                    $deck['questions'][$i][$key] = $this->texts->get(CoupleGameCatalog::code($code, $field, (string) $q['id']), (string) ($q[$key] ?? ''));
                }
            }
            $out[$code] = $deck;
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public function deck(string $code): ?array
    {
        return $this->decks()[$code] ?? null;
    }

    /** @return list<string> */
    public static function questionIds(array $deck): array
    {
        return array_map(static fn (array $q) => (string) $q['id'], $deck['questions']);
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

    /** Une seule partie en cours par paquet (et par rôle en mode 1 rôle). */
    public function activeGameFor(Couple $couple, string $deckCode, ?string $subjectSide = null): ?CoupleGame
    {
        foreach ($this->activeGames($couple) as $game) {
            if ($game->getDeckCode() === $deckCode && (null === $subjectSide || $game->getSubjectSide() === $subjectSide)) {
                return $game;
            }
        }

        return null;
    }

    public function start(Couple $couple, User $by, string $deckCode, ?string $subjectSide = null): CoupleGame
    {
        $deck = $this->deck($deckCode);
        if (null === $deck || !empty($deck['retired'])) { // paquet retiré : gardé seulement pour les parties passées
            throw new \InvalidArgumentException('Paquet de cartes introuvable.');
        }
        $mode = CoupleGameCatalog::modeOf($deck);
        $resolvedSide = 'compare' === $mode
            ? null
            : (\in_array($subjectSide, ['a', 'b'], true) ? $subjectSide : ($couple->getPartnerA()->getId() === $by->getId() ? 'a' : 'b'));

        if ($existing = $this->activeGameFor($couple, $deckCode, $resolvedSide)) {
            return $existing;
        }
        $game = new CoupleGame($couple, $deckCode, $resolvedSide);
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
        $deck = $this->requireDeck($game);
        if (CoupleGame::STATUS_ANSWERING !== $game->getStatus()) {
            return;
        }
        if ($game->isSpotlight() && !$game->isSubject($by)) {
            throw new \InvalidArgumentException('Dans cette partie, c\'est à votre conjoint de répondre aux cartes.');
        }
        $game->setAnswersFor($by, $this->sanitize($deck, $raw));
        $this->checkReady($game, $by, $deck);
        $this->em->flush();
    }

    /** @param array<string, mixed> $raw */
    public function saveGuesses(CoupleGame $game, User $by, array $raw): void
    {
        $deck = $this->requireDeck($game);
        if (CoupleGame::STATUS_ANSWERING !== $game->getStatus()) {
            return;
        }
        if ('compare' === CoupleGameCatalog::modeOf($deck) || ($game->isSpotlight() && $game->isSubject($by))) {
            return;
        }
        $game->setGuessesFor($by, $this->sanitize($deck, $raw));
        $this->checkReady($game, $by, $deck);
        $this->em->flush();
    }

    /**
     * Réaction pour une carte.
     * - En mode 1 rôle (spotlight) : seul le sujet réagit ; dès qu'il a réagi partout, la partie est terminée.
     * - En mode comparaison (memories) ou legacy : les deux réagissent ; la partie se termine quand les deux ont fini.
     */
    public function react(CoupleGame $game, User $by, string $qid, string $verdict): void
    {
        $deck = $this->requireDeck($game);
        $qids = self::questionIds($deck);
        if (CoupleGame::STATUS_REVEALING !== $game->getStatus() || !\in_array($qid, $qids, true) || !isset(CoupleGame::VERDICTS[$verdict])) {
            throw new \InvalidArgumentException('Choisissez votre réaction pour cette carte.');
        }
        if ($game->isSpotlight() && !$game->isSubject($by)) {
            throw new \InvalidArgumentException('C\'est au conjoint qui a répondu de réagir sur cette carte.');
        }
        $game->setVerdict($qid, $game->sideJudgedBy($by), $verdict);
        $partner = $game->getCouple()->partnerOf($by);
        $done = $game->isSpotlight()
            ? $game->hasReactedToAll($by, $qids)
            : ($game->hasReactedToAll($by, $qids) && null !== $partner && $game->hasReactedToAll($partner, $qids));
        if ($done) {
            $game->finish();
            $game->getCouple()->recordActivity();
        }
        $this->em->flush();
    }

    /** @return array<string, mixed> */
    private function requireDeck(CoupleGame $game): array
    {
        return $this->deck($game->getDeckCode()) ?? throw new \InvalidArgumentException('Paquet de cartes introuvable.');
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

    /** @param array<string, mixed> $deck */
    private function checkReady(CoupleGame $game, User $by, array $deck): void
    {
        $mode = CoupleGameCatalog::modeOf($deck);
        if (CoupleGame::STATUS_ANSWERING !== $game->getStatus() || !$game->isReadyToReveal($mode)) {
            return;
        }
        $game->setStatus(CoupleGame::STATUS_REVEALING);
        if ($partner = $game->getCouple()->partnerOf($by)) {
            $this->notifier->notify(
                $partner,
                NotificationType::COUPLE_SANCTUARY,
                'Les cartes sont prêtes à être retournées',
                $by->getDisplayName().' a terminé le paquet « '.$deck['title'].' ». Ouvrez votre Salon pour découvrir vos réponses.',
                '/couple/salon/jeux/'.$game->getId(),
                'couple-game-reveal-'.$game->getId()
            );
        }
    }
}
