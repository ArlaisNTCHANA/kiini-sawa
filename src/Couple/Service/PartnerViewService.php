<?php

namespace App\Couple\Service;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Entity\PartnerView;
use App\Notification\Enum\NotificationType;
use App\Notification\Service\Notifier;
use App\Personnalite\Psychometrie\DiscBank;
use App\Personnalite\Psychometrie\ObserverItemBank;
use App\Personnalite\Psychometrie\Scorer;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Le regard de mon conjoint » (RFC-003).
 *
 * Deux sortes de réponses (PartnerView::kind) :
 * - VIEW (lot R1) : mon regard sur l'autre, 29 phrases et 8 blocs DISC ;
 * - GUESS (lot R3) : « comment je pense que tu me vois », les mêmes 29 phrases sur moi, sans DISC. Visible de moi seul.
 *
 * Règles :
 * - réciprocité : je vois le regard de l'autre sur moi seulement quand j'ai terminé le mien sur lui ;
 * - chacun peut retirer ce qu'il a répondu (tout est effacé, supposition comprise) ;
 * - une réponse terminée se refait au bout de PartnerView::REDO_DAYS (l'ancienne est gardée pour l'évolution) ;
 * - personne d'autre que le couple n'y a accès ; tout part avec l'espace couple.
 *
 * mirror() (lot R2) prépare le rapport croisé : autoportrait et regard de l'autre, dimension par dimension.
 */
final class PartnerViewService
{
    /**
     * Repère lisible d'un score de 0 à 100 : « plutôt marqué » (high), « entre les deux » (mid), « plutôt discret » (low).
     * Un seul seuil pour « Le regard » et le Rapport croisé : le même mot veut dire la même chose partout (10/12/2026).
     */
    public static function level(float $score): string
    {
        return $score >= 60 ? 'high' : ($score <= 40 ? 'low' : 'mid');
    }

    /** Écart en dessous duquel les deux regards se rejoignent (points sur 100). */
    public const AGREE = 15;
    /** Écart à partir duquel la différence est marquante. */
    public const GAP = 20;
    /** Dimensions où un score haut est une force reconnue (N : c'est le calme, score bas). */
    private const STRENGTH_HIGH = ['E', 'A', 'C', 'O'];
    private const DOMAIN_ORDER = ['E', 'A', 'C', 'N', 'O'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Notifier $notifier,
    ) {
    }

    /** Dernière réponse (terminée ou en cours) de $rater sur $subject. */
    public function latest(Couple $couple, User $rater, User $subject, string $kind = PartnerView::KIND_VIEW): ?PartnerView
    {
        return $this->em->getRepository(PartnerView::class)->findOneBy(
            ['couple' => $couple, 'rater' => $rater, 'subject' => $subject, 'kind' => $kind],
            ['createdAt' => 'DESC', 'id' => 'DESC'],
        );
    }

    /** Dernière réponse terminée de $rater sur $subject. */
    public function latestCompleted(Couple $couple, User $rater, User $subject, string $kind = PartnerView::KIND_VIEW): ?PartnerView
    {
        return $this->em->createQueryBuilder()->select('v')->from(PartnerView::class, 'v')
            ->where('v.couple = :c AND v.rater = :r AND v.subject = :s AND v.kind = :k AND v.completedAt IS NOT NULL')
            ->setParameter('c', $couple)->setParameter('r', $rater)->setParameter('s', $subject)->setParameter('k', $kind)
            ->orderBy('v.completedAt', 'DESC')->addOrderBy('v.id', 'DESC')->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    /**
     * La réponse à remplir : celle en cours, ou une nouvelle si rien n'est commencé ou si la dernière peut être refaite.
     * null si la dernière est terminée et trop récente pour être refaite.
     */
    public function draft(Couple $couple, User $rater, string $kind = PartnerView::KIND_VIEW): ?PartnerView
    {
        $partner = $couple->partnerOf($rater);
        if (null === $partner) {
            return null;
        }
        $subject = PartnerView::KIND_GUESS === $kind ? $rater : $partner;
        $last = $this->latest($couple, $rater, $subject, $kind);
        if ($last && !$last->isCompleted()) {
            return $last;
        }
        if ($last && $last->redoFrom() > new \DateTimeImmutable()) {
            return null;
        }
        $view = new PartnerView($couple, $rater, $subject, $kind);
        $this->em->persist($view);

        return $view;
    }

    /** Nombre de pages : phrases, puis le DISC pour le regard sur l'autre. */
    public static function pages(string $kind): int
    {
        return PartnerView::KIND_GUESS === $kind ? ObserverItemBank::pages() - 1 : ObserverItemBank::pages();
    }

    /**
     * Enregistre une page de réponses. Les valeurs inattendues sont ignorées.
     *
     * @param array<string, mixed> $likert facette => 1-5
     * @param array<int, array{most?: string, least?: string}> $disc bloc => le plus / le moins
     *
     * @throws \InvalidArgumentException si une réponse attendue manque ou si « le plus » et « le moins » sont le même mot
     */
    public function savePage(PartnerView $view, int $page, array $likert, array $disc): void
    {
        $answers = [];
        if ($page < ObserverItemBank::pages()) {
            foreach (ObserverItemBank::facetsOfPage($page) as $facet) {
                $v = (int) ($likert[$facet] ?? 0);
                if ($v < 1 || $v > 5) {
                    throw new \InvalidArgumentException('Répondez à chaque phrase avant de continuer.');
                }
                $answers['ipip:'.ObserverItemBank::ITEM_OF_FACET[$facet]] = $v;
            }
        } elseif (PartnerView::KIND_VIEW === $view->getKind()) {
            foreach (ObserverItemBank::DISC_BLOCKS as $block) {
                $most = (string) ($disc[$block]['most'] ?? '');
                $least = (string) ($disc[$block]['least'] ?? '');
                if (!\in_array($most, DiscBank::LETTERS, true) || !\in_array($least, DiscBank::LETTERS, true)) {
                    throw new \InvalidArgumentException('Choisissez, pour chaque groupe, le mot qui lui ressemble le plus et celui qui lui ressemble le moins.');
                }
                if ($most === $least) {
                    throw new \InvalidArgumentException('Dans un même groupe, choisissez deux mots différents.');
                }
                $answers['disc:'.$block] = $most.$least;
            }
        }
        $view->mergeAnswers($answers);
        if ($this->isFull($view) && !$view->isCompleted()) {
            $view->complete($this->score($view->getAnswers()));
            $this->em->flush();
            if (PartnerView::KIND_VIEW === $view->getKind()) {
                $this->notifyPartner($view);
            }

            return;
        }
        $this->em->flush();
    }

    /** Première page encore incomplète (pour reprendre là où on s'était arrêté). */
    public function nextPage(PartnerView $view): int
    {
        $answers = $view->getAnswers();
        for ($p = 1; $p < ObserverItemBank::pages(); ++$p) {
            foreach (ObserverItemBank::facetsOfPage($p) as $facet) {
                if (!isset($answers['ipip:'.ObserverItemBank::ITEM_OF_FACET[$facet]])) {
                    return $p;
                }
            }
        }

        return self::pages($view->getKind());
    }

    public function isFull(PartnerView $view): bool
    {
        $answers = $view->getAnswers();
        foreach (ObserverItemBank::ITEM_OF_FACET as $id) {
            if (!isset($answers['ipip:'.$id])) {
                return false;
            }
        }
        if (PartnerView::KIND_GUESS === $view->getKind()) {
            return true;
        }
        foreach (ObserverItemBank::DISC_BLOCKS as $block) {
            if (!isset($answers['disc:'.$block])) {
                return false;
            }
        }

        return true;
    }

    /** Dimensions (0-100, même calcul que l'autoportrait), type de fonctionnement et style DISC (s'il a été rempli). */
    public function score(array $answers): array
    {
        $ipip = (new Scorer())->ipip(array_filter($answers, static fn ($k) => str_starts_with((string) $k, 'ipip:'), \ARRAY_FILTER_USE_KEY));
        $discAnswers = array_filter($answers, static fn ($k) => str_starts_with((string) $k, 'disc:'), \ARRAY_FILTER_USE_KEY);
        $disc = $discAnswers ? DiscBank::score($discAnswers) : null;

        return [
            'domains' => array_map(static fn (array $d) => $d['score'], $ipip['domains']),
            'type' => $ipip['type'] ? ['code' => $ipip['type']['code']] : null,
            'disc' => $disc ? ['primary' => $disc['primary'], 'secondary' => $disc['secondary']] : null,
            'v' => 1,
        ];
    }

    /**
     * Ce que la personne peut voir dans l'espace « regard ».
     *
     * @return array{partner: User, mine: ?PartnerView, mineDone: ?PartnerView, theirsDone: bool, ofMe: ?PartnerView, canRedoFrom: ?\DateTimeImmutable, guess: ?PartnerView, guessDone: ?PartnerView, guessRedoFrom: ?\DateTimeImmutable}
     */
    public function state(Couple $couple, User $me): array
    {
        $partner = $couple->partnerOf($me);
        $mine = $this->latest($couple, $me, $partner);
        $mineDone = $this->latestCompleted($couple, $me, $partner);
        $theirs = $this->latestCompleted($couple, $partner, $me);
        $guess = $this->latest($couple, $me, $me, PartnerView::KIND_GUESS);

        return [
            'partner' => $partner,
            'mine' => $mine,
            'mineDone' => $mineDone,
            'theirsDone' => null !== $theirs,
            // Réciprocité : le regard de l'autre sur moi ne s'ouvre qu'une fois le mien terminé
            'ofMe' => $mineDone ? $theirs : null,
            'canRedoFrom' => $mine && $mine->isCompleted() ? $mine->redoFrom() : null,
            'guess' => $guess,
            'guessDone' => $this->latestCompleted($couple, $me, $me, PartnerView::KIND_GUESS),
            'guessRedoFrom' => $guess && $guess->isCompleted() ? $guess->redoFrom() : null,
        ];
    }

    /**
     * Le rapport croisé (lot R2), vu par $me.
     *
     * - Ma carte : mon autoportrait, le regard de l'autre sur moi (s'il est ouvert, réciprocité), ma supposition.
     * - Sa carte : son autoportrait (s'il partage ses tests), mon regard sur lui. Jamais sa supposition (elle est à lui).
     * - Pour chaque dimension : « nous voyons pareil » (écart < AGREE), « l'autre voit plus / moins » (écart ≥ GAP).
     * - Forces : dimensions où autoportrait et regard se rejoignent du bon côté.
     * - Sujets : les dimensions marquées, pour en parler ensemble.
     *
     * @param array<string, float>|null $mySelf      mes dimensions (autoportrait), null si pas de test
     * @param array<string, float>|null $partnerSelf ses dimensions, null s'il ne partage pas ou n'a pas de test
     */
    public function mirror(Couple $couple, User $me, ?array $mySelf, ?array $partnerSelf): array
    {
        $state = $this->state($couple, $me);
        $partner = $state['partner'];
        $viewOfMe = $state['ofMe']?->getScores()['domains'] ?? null;
        $myViewOfPartner = $state['mineDone']?->getScores()['domains'] ?? null;
        $guess = $state['guessDone']?->getScores()['domains'] ?? null;

        $cards = [
            $this->card($me, true, $mySelf, $viewOfMe, $guess),
            $this->card($partner, false, $partnerSelf, $myViewOfPartner, null),
        ];
        $strengths = [];
        $topics = [];
        foreach ($cards as $c) {
            foreach ($c['agree'] as $d) {
                $self = (float) $c['self'][$d];
                $view = (float) $c['view'][$d];
                if ((\in_array($d, self::STRENGTH_HIGH, true) && $self >= 60 && $view >= 60) || ('N' === $d && $self <= 40 && $view <= 40)) {
                    $strengths[] = ['user' => $c['user'], 'isMe' => $c['isMe'], 'domain' => $d];
                }
            }
            foreach (array_merge($c['more'], $c['less']) as $d) {
                $topics[$d] = $d;
            }
            foreach ($c['guess'] as $g) {
                $topics[$g['domain']] = $g['domain'];
            }
        }

        return [
            'partner' => $partner,
            'cards' => $cards,
            'strengths' => \array_slice($strengths, 0, 4),
            'topics' => array_values(array_intersect(self::DOMAIN_ORDER, $topics)),
            'state' => $state,
            'hasAny' => null !== $viewOfMe || null !== $myViewOfPartner,
        ];
    }

    /** Une carte : dimensions communes, plus vues / moins vues par l'autre, écarts de la supposition. */
    private function card(User $user, bool $isMe, ?array $self, ?array $view, ?array $guess): array
    {
        $card = ['user' => $user, 'isMe' => $isMe, 'self' => $self, 'view' => $view, 'agree' => [], 'more' => [], 'less' => [], 'guess' => [], 'complete' => null !== $self && null !== $view];
        foreach (self::DOMAIN_ORDER as $d) {
            if (null !== $self && null !== $view && isset($self[$d], $view[$d])) {
                $gap = (float) $view[$d] - (float) $self[$d];
                if (abs($gap) < self::AGREE) {
                    $card['agree'][] = $d;
                } elseif ($gap >= self::GAP) {
                    $card['more'][] = $d; // l'autre voit plus que moi
                } elseif ($gap <= -self::GAP) {
                    $card['less'][] = $d; // je vis plus que ce que l'autre voit
                }
            }
            // Supposition : ce que je croyais qu'il voyait, comparé à ce qu'il voit vraiment
            if (null !== $guess && null !== $view && isset($guess[$d], $view[$d])) {
                $diff = (float) $view[$d] - (float) $guess[$d];
                if (abs($diff) >= self::GAP) {
                    $card['guess'][] = ['domain' => $d, 'more' => $diff > 0];
                }
            }
        }
        $card['guessClose'] = null !== $guess && null !== $view && [] === $card['guess'];

        return $card;
    }

    /** Retire tout ce que $rater a répondu (regards sur l'autre et supposition, terminés ou en cours). */
    public function withdraw(Couple $couple, User $rater): int
    {
        $views = $this->em->getRepository(PartnerView::class)->findBy(['couple' => $couple, 'rater' => $rater]);
        foreach ($views as $v) {
            $this->em->remove($v);
        }
        $this->em->flush();

        return \count($views);
    }

    private function notifyPartner(PartnerView $view): void
    {
        $name = $view->getRater()->getDisplayName();
        $both = null !== $this->latestCompleted($view->getCouple(), $view->getSubject(), $view->getRater());
        $this->notifier->notify(
            $view->getSubject(),
            NotificationType::COUPLE_SANCTUARY,
            $both ? 'Vos deux regards sont prêts' : $name.' a rempli son regard sur vous',
            $both ? 'Découvrez comment '.$name.' vous voit.' : 'Remplissez à votre tour votre regard sur '.$name.' pour découvrir les deux.',
            '/couple/regard',
            'partner-view '.$view->getId(),
        );
    }
}
