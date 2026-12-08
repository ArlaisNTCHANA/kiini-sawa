<?php

namespace App\Couple\Service;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Entity\CoupleChallenge;
use App\Couple\Entity\CoupleItem;
use App\Couple\Entity\CoupleMeditation;
use App\Couple\Entity\CoupleRetreat;
use App\Couple\Entity\CoupleReview;
use App\Couple\Entity\CoupleSignal;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Accueil de l'espace couple (refonte du 08/12/2026, validée par le fondateur : « A à F OK, avec C2 ») :
 * - « Aujourd'hui, à deux » : la seule action principale de la page, choisie selon ce qui attend le couple ;
 * - « Entre nous » : le fil des derniers moments partagés (mots laissés, signaux, intentions, rêves, revues…).
 *
 * Le service ne renvoie que des types et des données : les phrases sont dans les gabarits, par t().
 */
final class CoupleHomeService
{
    public const MOMENTS_LIMIT = 6;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CoupleSanctuaryTexts $texts,
    ) {
    }

    /**
     * Ce qui attend le couple aujourd'hui, dans l'ordre : confirmer une retraite, valider le jour du défi, l'étape de
     * méditation, la revue du mois (à partir du 20), commencer un défi ; sinon, attendre le conjoint ou se reposer.
     *
     * @param array<string, mixed> $sanctuary CoupleSanctuaryService::homeData()
     *
     * @return array{type: string, challenge: ?array, meditation: ?array, retreat: ?array}
     */
    public function today(array $sanctuary, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $ch = $sanctuary['activeChallenge'] ?? null;
        $med = $sanctuary['activeMeditation'] ?? null;
        $rt = $sanctuary['retreat'] ?? null;
        $base = ['challenge' => $ch, 'meditation' => $med, 'retreat' => $rt];

        $type = match (true) {
            null !== $rt && ($rt['canConfirm'] ?? false) => 'retreat',
            null !== $ch && !$ch['locked'] && !$ch['todayDoneByMe'] => 'challenge',
            null !== $med && !$med['locked'] && !($med['stepDoneByMe'] ?? false) => 'meditation',
            !($sanctuary['reviewDoneThisMonth'] ?? true) && (int) $now->format('j') >= 20 => 'review',
            null === $ch => 'start',
            !$ch['locked'] && !$ch['todayDoneByPartner'] => 'waiting',
            default => 'rest',
        };

        return ['type' => $type] + $base;
    }

    /**
     * Derniers moments partagés, du plus récent au plus ancien.
     *
     * Chaque moment : type, at (date), by (User|null), title (titre de l'élément), quote (mot laissé), url.
     *
     * @return list<array{type: string, at: \DateTimeImmutable, by: ?User, title: ?string, quote: ?string, anchor: ?string}>
     */
    public function moments(Couple $couple, int $limit = self::MOMENTS_LIMIT): array
    {
        $moments = [];
        $add = static function (string $type, ?\DateTimeImmutable $at, ?User $by, ?string $title = null, ?string $quote = null, ?string $anchor = null) use (&$moments): void {
            if (null !== $at) {
                $moments[] = ['type' => $type, 'at' => $at, 'by' => $by, 'title' => $title, 'quote' => $quote, 'anchor' => $anchor];
            }
        };

        foreach ($this->em->getRepository(CoupleSignal::class)->findBy(['couple' => $couple], ['createdAt' => 'DESC'], $limit) as $signal) {
            $add('signal', $signal->getCreatedAt(), $signal->getSender(), $this->texts->pings()[$signal->getPreset()]['label'] ?? null, $signal->getMessage());
        }

        $challenges = $this->texts->challenges();
        foreach ($this->em->getRepository(CoupleChallenge::class)->findBy(['couple' => $couple], ['startedAt' => 'DESC'], 5) as $challenge) {
            $title = $challenges[$challenge->getChallengeCode()]['title'] ?? null;
            $add('challenge_started', $challenge->getStartedAt(), null, $title, null, 'challenges');
            $add('challenge_done', $challenge->getCompletedAt(), null, $title, null, 'challenges');
            foreach ($challenge->getDays() as $day) {
                // Pas d'heure par conjoint : le jour validé à deux, sinon le jour prévu par le calendrier du défi.
                $at = $day->getValidatedAt() ?? min(new \DateTimeImmutable(), $challenge->getStartedAt()->modify('+'.($day->getDayNumber() - 1).' days'));
                foreach ([[$day->getNoteA(), $couple->getPartnerA()], [$day->getNoteB(), $couple->getPartnerB()]] as [$note, $who]) {
                    if (null !== $note && '' !== trim($note)) {
                        $add('challenge_note', $at, $who, $title, $note, 'challenges');
                    }
                }
            }
        }

        $meditations = $this->texts->meditations();
        foreach ($this->em->getRepository(CoupleMeditation::class)->findBy(['couple' => $couple], ['startedAt' => 'DESC'], 3) as $meditation) {
            $add('meditation_done', $meditation->getCompletedAt(), null, $meditations[$meditation->getPlanCode()]['title'] ?? null, null, 'altar');
        }

        foreach ($couple->getItems() as $item) {
            match ($item->getKind()) {
                'INTENTION' => $add('intention', $item->getCreatedAt(), $item->getCreatedBy(), $item->getTitle(), null, 'altar'),
                'TRIP', 'EXPERIENCE' => $add('LIVED' === $item->getCategory() ? 'dream_lived' : 'dream', 'LIVED' === $item->getCategory() ? $item->getLivedAt() : $item->getCreatedAt(), $item->getCreatedBy(), $item->getTitle(), $item->getMemory(), 'reve-'.$item->getId()),
                'PROJECT' => $add('project', $item->getCreatedAt(), $item->getCreatedBy(), $item->getTitle(), null, 'project'),
                'VALUE' => $add('value', $item->getCreatedAt(), $item->getCreatedBy(), $item->getTitle(), null, 'value'),
                default => null,
            };
        }

        foreach ($this->em->getRepository(CoupleReview::class)->findBy(['couple' => $couple], ['month' => 'DESC'], 3) as $review) {
            $add('review', $review->getUpdatedAt(), null, null, ($review->getAnswers()['decision'] ?? '') ?: null, 'revue');
        }

        foreach ($this->em->getRepository(CoupleRetreat::class)->findBy(['couple' => $couple], ['createdAt' => 'DESC'], 3) as $retreat) {
            $add('retreat', $retreat->getCreatedAt(), $retreat->getProposedBy(), $retreat->getNote(), null, 'challenges');
        }

        $add('joined', $couple->getJoinedAt(), null);

        usort($moments, static fn (array $a, array $b) => $b['at'] <=> $a['at']);

        return \array_slice($moments, 0, $limit);
    }

    /** Les derniers souvenirs écrits (rêves vécus), pour « Notre livre de bord » sur l'accueil. @return CoupleItem[] */
    public function memories(Couple $couple, int $limit = 3): array
    {
        $lived = array_filter($couple->getItems()->toArray(), static fn (CoupleItem $i) => $i->isDream() && $i->isLived());
        usort($lived, static fn (CoupleItem $a, CoupleItem $b) => ($b->getLivedAt() ?? $b->getCreatedAt()) <=> ($a->getLivedAt() ?? $a->getCreatedAt()));

        return \array_slice(array_values($lived), 0, $limit);
    }
}
