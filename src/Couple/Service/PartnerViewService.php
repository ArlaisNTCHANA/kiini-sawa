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
 * « Le regard de mon conjoint » (RFC-003, lot R1).
 *
 * Règles :
 * - réciprocité : je vois le regard de l'autre sur moi seulement quand j'ai terminé le mien sur lui ;
 * - chacun peut retirer ce qu'il a répondu (tout est effacé) ;
 * - un regard terminé se refait au bout de PartnerView::REDO_DAYS (l'ancien est gardé pour l'évolution) ;
 * - personne d'autre que le couple n'y a accès ; tout part avec l'espace couple.
 */
final class PartnerViewService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Notifier $notifier,
    ) {
    }

    /** Dernier regard (terminé ou en cours) de $rater sur $subject. */
    public function latest(Couple $couple, User $rater, User $subject): ?PartnerView
    {
        return $this->em->getRepository(PartnerView::class)->findOneBy(
            ['couple' => $couple, 'rater' => $rater, 'subject' => $subject, 'kind' => PartnerView::KIND_VIEW],
            ['createdAt' => 'DESC', 'id' => 'DESC'],
        );
    }

    /** Dernier regard terminé de $rater sur $subject. */
    public function latestCompleted(Couple $couple, User $rater, User $subject): ?PartnerView
    {
        return $this->em->createQueryBuilder()->select('v')->from(PartnerView::class, 'v')
            ->where('v.couple = :c AND v.rater = :r AND v.subject = :s AND v.kind = :k AND v.completedAt IS NOT NULL')
            ->setParameter('c', $couple)->setParameter('r', $rater)->setParameter('s', $subject)->setParameter('k', PartnerView::KIND_VIEW)
            ->orderBy('v.completedAt', 'DESC')->addOrderBy('v.id', 'DESC')->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
    }

    /**
     * Le regard à remplir : celui en cours, ou un nouveau si rien n'est commencé ou si le dernier peut être refait.
     * null si le dernier est terminé et trop récent pour être refait.
     */
    public function draft(Couple $couple, User $rater): ?PartnerView
    {
        $subject = $couple->partnerOf($rater);
        if (null === $subject) {
            return null;
        }
        $last = $this->latest($couple, $rater, $subject);
        if ($last && !$last->isCompleted()) {
            return $last;
        }
        if ($last && $last->redoFrom() > new \DateTimeImmutable()) {
            return null;
        }
        $view = new PartnerView($couple, $rater, $subject);
        $this->em->persist($view);

        return $view;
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
        } else {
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
            $this->notifyPartner($view);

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

        return ObserverItemBank::pages();
    }

    public function isFull(PartnerView $view): bool
    {
        $answers = $view->getAnswers();
        foreach (ObserverItemBank::ITEM_OF_FACET as $id) {
            if (!isset($answers['ipip:'.$id])) {
                return false;
            }
        }
        foreach (ObserverItemBank::DISC_BLOCKS as $block) {
            if (!isset($answers['disc:'.$block])) {
                return false;
            }
        }

        return true;
    }

    /** Dimensions (0-100, même calcul que l'autoportrait), type de fonctionnement et style DISC. */
    public function score(array $answers): array
    {
        $ipip = (new Scorer())->ipip(array_filter($answers, static fn ($k) => str_starts_with((string) $k, 'ipip:'), \ARRAY_FILTER_USE_KEY));
        $disc = DiscBank::score(array_filter($answers, static fn ($k) => str_starts_with((string) $k, 'disc:'), \ARRAY_FILTER_USE_KEY));

        return [
            'domains' => array_map(static fn (array $d) => $d['score'], $ipip['domains']),
            'type' => $ipip['type'] ? ['code' => $ipip['type']['code']] : null,
            'disc' => ['primary' => $disc['primary'], 'secondary' => $disc['secondary']],
            'v' => 1,
        ];
    }

    /**
     * Ce que la personne peut voir dans l'espace « regard ».
     *
     * @return array{partner: User, mine: ?PartnerView, mineDone: ?PartnerView, theirsDone: bool, ofMe: ?PartnerView, canRedoFrom: ?\DateTimeImmutable}
     */
    public function state(Couple $couple, User $me): array
    {
        $partner = $couple->partnerOf($me);
        $mine = $this->latest($couple, $me, $partner);
        $mineDone = $this->latestCompleted($couple, $me, $partner);
        $theirs = $this->latestCompleted($couple, $partner, $me);

        return [
            'partner' => $partner,
            'mine' => $mine,
            'mineDone' => $mineDone,
            'theirsDone' => null !== $theirs,
            // Réciprocité : le regard de l'autre sur moi ne s'ouvre qu'une fois le mien terminé
            'ofMe' => $mineDone ? $theirs : null,
            'canRedoFrom' => $mine && $mine->isCompleted() ? $mine->redoFrom() : null,
        ];
    }

    /** Retire tout ce que $rater a répondu sur son conjoint (regards terminés et en cours). */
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
