<?php

namespace App\Notification\Service;

use App\Bilan\Entity\MonthlyReview;
use App\Bilan\Repository\WeeklyReviewRepository;
use App\Compte\Entity\User;
use App\Notification\Enum\NotificationType;
use App\Rituels\Enum\HabitFrequency;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Rappels de rétention, calculés une fois par jour (commande app:reminders:send) :
 *
 * - revue hebdomadaire : le jour choisi par l'utilisateur, si la revue de la semaine n'est pas faite ;
 * - revue mensuelle : du 1er au 3 du mois, si la revue du mois précédent n'est pas faite ;
 * - rituels oubliés : aucun rituel quotidien coché depuis 3 jours (au plus une fois par semaine) ;
 * - échéances : objectif ou projet qui arrive à échéance dans 7 jours ;
 * - partenaire inactif : un partenaire sans activité depuis 7 jours (au plus une fois par semaine et par partenaire).
 *
 * Chaque rappel porte une clé : relancer la commande le même jour n'envoie rien de plus.
 */
final class ReminderService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Notifier $notifier,
        private readonly WeeklyReviewRepository $weeklyReviews,
        private readonly OnboardingSequence $onboarding,
        private readonly \App\Defis\Service\ChallengeService $challenges,
        private readonly ?EmailSettings $emailSettings = null,
        private readonly ?\App\Abonnement\Service\Entitlements $entitlements = null,
        private readonly ?\App\Abonnement\Service\TrialFootprint $footprint = null,
        private readonly ?\App\Bible\Service\VerseOfDay $verseOfDay = null,
    ) {
    }

    /** Utilisateurs traités à la fois (mémoire bornée). */
    public const BATCH_SIZE = 200;

    /** @return array<string, int> nombre de rappels envoyés par type */
    public function sendAll(\DateTimeImmutable $today, int $batchSize = self::BATCH_SIZE): array
    {
        $batchSize = max(1, $batchSize);
        $sent = array_fill_keys(['suivi des tests', 'rituels du matin', 'défis', 'accueil', 'revue hebdomadaire', 'revue mensuelle', 'rituels', 'échéances', 'partenaires', 'fin d\'essai ou d\'abonnement'], 0);
        // Par lots d'identifiants (BATCH_SIZE à la fois) : la mémoire reste constante, quel que soit le nombre d'utilisateurs ;
        // le gestionnaire d'entités est vidé entre deux lots.
        $lastId = 0;
        do {
            $ids = $this->em->createQueryBuilder()->select('u.id')->from(User::class, 'u')
                ->where('u.isVerified = true')->andWhere('u.id > :last')->setParameter('last', $lastId)
                ->orderBy('u.id', 'ASC')->setMaxResults($batchSize)->getQuery()->getSingleColumnResult();
            if ([] === $ids) {
                break;
            }
            foreach ($this->em->getRepository(User::class)->findBy(['id' => $ids], ['id' => 'ASC']) as $user) {
                $sent['accueil'] += (int) $this->onboarding->sendFor($user, $today);
                $sent['suivi des tests'] += $this->testFollowUps($user, $today);
                $sent['défis'] += $this->challengeDay($user, $today);
                $sent['rituels du matin'] += (int) $this->dailyRituals($user, $today);
                $sent['revue hebdomadaire'] += (int) $this->weeklyReview($user, $today);
                $sent['revue mensuelle'] += (int) $this->monthlyReview($user, $today);
                $sent['rituels'] += (int) $this->habits($user, $today);
                $sent['échéances'] += $this->deadlines($user, $today);
                $sent['partenaires'] += $this->partners($user, $today);
                $sent['fin d\'essai ou d\'abonnement'] += (int) $this->subscriptionEnding($user, $today);
                $sent['fin d\'essai ou d\'abonnement'] += (int) $this->trialEnded($user, $today);
            }
            $lastId = (int) max($ids);
            $this->em->clear();
        } while ($batchSize === \count($ids));

        return $sent;
    }

    /** 30 jours après avoir ajouté une action d'un rapport de test : « Où en êtes-vous ? » (une seule fois par action). */
    public function testFollowUps(User $user, \DateTimeImmutable $today): int
    {
        $sent = 0;
        foreach ($this->em->getRepository(\App\Personnalite\Entity\TestAction::class)->dueForFollowUp($user, $today) as $action) {
            $ok = $this->notifier->notify($user, NotificationType::GOAL_DEADLINE,
                'Il y a un mois, vous avez choisi une action',
                sprintf('« %s » (test %s). Où en êtes-vous ? Prenez cinq minutes pour faire le point, puis repassez le test pour mesurer le chemin parcouru.', $action->getText(), $action->getSource()),
                '/mes-tests/', 'test-action-'.$action->getId());
            $action->markReminded();
            $sent += (int) $ok;
        }
        $this->em->flush();

        return $sent;
    }

    public function weeklyReview(User $user, \DateTimeImmutable $today): bool
    {
        $prefs = $this->notifier->preferences($user);
        if ((int) $today->format('w') !== $prefs->getWeeklyReviewDay()) {
            return false;
        }
        $monday = $today->modify('monday this week')->setTime(0, 0);
        if ($this->weeklyReviews->findForWeek($user, $monday)) {
            return false;
        }

        return $this->notifier->notify($user, NotificationType::WEEKLY_REVIEW_REMINDER,
            'C\'est le moment de votre revue de la semaine',
            'Quinze minutes pour regarder vos victoires, évaluer vos plans et choisir vos 3 priorités de la semaine prochaine.',
            '/bilan/revue-hebdomadaire', 'semaine '.$monday->format('o-\WW'));
    }

    public function monthlyReview(User $user, \DateTimeImmutable $today): bool
    {
        if ((int) $today->format('j') > 3) {
            return false;
        }
        $previousMonth = $today->modify('first day of last month')->setTime(0, 0);
        $done = $this->em->getRepository(MonthlyReview::class)->findOneBy(['user' => $user, 'month' => \DateTime::createFromImmutable($previousMonth)]);
        if ($done) {
            return false;
        }

        return $this->notifier->notify($user, NotificationType::MONTHLY_REVIEW_REMINDER,
            'Votre revue du mois est prête',
            'Faites le point sur '.$this->monthName($previousMonth).' : ce qui a progressé, ce qui bloque, et la décision qui fera la différence le mois prochain.',
            '/bilan/revue-mensuelle', 'mois '.$previousMonth->format('Y-m'));
    }

    public function habits(User $user, \DateTimeImmutable $today): bool
    {
        $daily = array_filter($user->getHabits()->toArray(), fn ($h) => HabitFrequency::DAILY === $h->getFrequency());
        if ([] === $daily) {
            return false;
        }
        $days = $this->delay('habits', 'jours', 3);
        $since = $today->modify('-'.$days.' days')->setTime(0, 0);
        foreach ($daily as $habit) {
            if ($habit->getCreatedAt() > $since) {
                return false; // rituel tout récent : pas encore de relance
            }
            foreach ($habit->getLogs() as $log) {
                if ($log->isStatus() && $log->getDate() >= $since) {
                    return false;
                }
            }
        }

        return $this->notifier->notify($user, NotificationType::HABIT_REMINDER,
            'Vos rituels vous attendent',
            'Aucun rituel coché depuis '.$days.' jours. Pas de culpabilité : reprenez simplement par le plus petit pas aujourd\'hui.',
            '/mes-plans/rituels', 'semaine '.$today->format('o-\WW'));
    }

    public function deadlines(User $user, \DateTimeImmutable $today): int
    {
        $days = $this->delay('deadline', 'jours', 7);
        $target = $today->modify('+'.$days.' days')->format('Y-m-d');
        $items = [];
        foreach ($user->getPlanDeVie()?->getLifeGoals() ?? [] as $g) {
            if ($g->getDeadline()?->format('Y-m-d') === $target && $g->getProgress() < 100) {
                $items[] = ['LIFE_'.$g->getId(), $g->getTitle(), '/plan-de-vie'];
            }
        }
        foreach ($user->getPlanDeCroissance()?->getGrowthGoals() ?? [] as $g) {
            if ($g->getDeadline()?->format('Y-m-d') === $target && $g->getProgress() < 100) {
                $items[] = ['GROWTH_'.$g->getId(), $g->getTitle(), 'COMPETENCE' === $g->getAxis()->value ? '/plan-de-developpement' : '/plan-de-croissance'];
            }
        }
        foreach ($user->getPlanDeTransmission()?->getLegacyGoals() ?? [] as $g) {
            if ($g->getDeadline()?->format('Y-m-d') === $target && $g->getProgress() < 100) {
                $items[] = ['LEGACY_'.$g->getId(), $g->getTitle(), '/plan-de-transmission'];
            }
        }

        $sent = 0;
        foreach ($items as [$key, $title, $url]) {
            $sent += (int) $this->notifier->notify($user, NotificationType::GOAL_DEADLINE,
                'Échéance dans '.$days.' jour'.($days > 1 ? 's' : '').' : '.$title,
                'Votre objectif « '.$title.' » arrive à échéance le '.$today->modify('+'.$days.' days')->format('d/m/Y').'. Où en êtes-vous ? Ajustez la date ou planifiez le dernier pas.',
                $url, $key.' '.$target);
        }

        return $sent;
    }

    public function partners(User $user, \DateTimeImmutable $today): int
    {
        $sent = 0;
        $connections = array_merge($user->getConnections()->toArray(), $user->getConnectedTo()->toArray());
        foreach ($connections as $c) {
            if ('ACCEPTED' !== $c->getStatus()) {
                continue;
            }
            $partner = $c->getRequester() === $user ? $c->getReceiver() : $c->getRequester();
            $last = $partner?->getLastActiveAt();
            $days = $this->delay('partner_inactive', 'jours', 7);
            if (!$partner || null === $last || $last > $today->modify('-'.$days.' days')) {
                continue;
            }
            $sent += (int) $this->notifier->notify($user, NotificationType::PARTNER_INACTIVE,
                $partner->getDisplayName().' a besoin d\'un encouragement',
                $partner->getDisplayName().' ne s\'est pas connecté(e) depuis '.(7 === $days ? 'une semaine' : $days.' jours').'. Un petit message peut tout changer : c\'est le rôle d\'un Partenaire de Redevabilité.',
                '/social', 'partenaire '.$partner->getId().' '.$today->format('o-\WW'));
        }

        return $sent;
    }

    /**
     * Fin d'essai (3 jours avant) ou de période payée (7 jours avant) : les paiements manuels
     * ne se renouvellent pas, ce rappel est donc essentiel pour garder les abonnés.
     */
    public function subscriptionEnding(User $user, \DateTimeImmutable $today): bool
    {
        $sub = $user->getSubscription();
        if (null === $sub || \in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            return false;
        }
        $isTrial = \App\Abonnement\Enum\SubscriptionStatus::TRIAL === $sub->getStatus();
        $end = $isTrial ? $sub->getTrialEndAt() : $sub->getCurrentPeriodEnd();
        if (null === $end || \App\Abonnement\Enum\SubscriptionTier::FREE === $sub->getTier()) {
            return false;
        }
        $daysLeft = (int) $today->setTime(0, 0)->diff(\DateTimeImmutable::createFromInterface($end)->setTime(0, 0))->format('%r%a');
        $before = $isTrial ? $this->delay('trial', 'jours', 3) : $this->delay('ending', 'jours', 7);
        if ($daysLeft !== $before) {
            return false;
        }

        return $isTrial
            ? $this->notifier->notify($user, NotificationType::TRIAL_ENDING, 'Votre essai PRO se termine dans '.$before.' jour'.($before > 1 ? 's' : ''),
                $this->builtSoFar($user).'Le '.$end->format('d/m/Y').', vos plans de Croissance, Développement personnel, Hygiène de vie, Intendance et Transmission passeront en lecture limitée. Gardez tout en choisissant une formule PRO, à partir de quelques centimes par jour. Rien ne vous sera prélevé automatiquement : sans choix de votre part, vous gardez simplement l\'accès gratuit.',
                '/abonnement', 'essai '.$end->format('Y-m-d'))
            : $this->notifier->notify($user, NotificationType::SUBSCRIPTION_ENDING, 'Votre abonnement PRO se termine dans '.$before.' jour'.($before > 1 ? 's' : ''),
                'Votre accès PRO se termine le '.$end->format('d/m/Y').'. Pour continuer sans interruption, renouvelez dès maintenant depuis votre espace abonnement (virement, Mobile Money ou espèces) : les jours restants sont conservés.',
                '/abonnement', 'fin '.$end->format('Y-m-d'));
    }

    /**
     * Le lendemain de la fin de l'essai PRO (délai réglable), si le membre n'a pas pris d'abonnement : ce qu'il garde,
     * ce qui passe en lecture limitée, comment continuer (08/12/2026). Une seule fois par essai (clé « essai-termine … »).
     */
    public function trialEnded(User $user, \DateTimeImmutable $today): bool
    {
        $sub = $user->getSubscription();
        $end = $sub?->getTrialEndAt();
        if (null === $end || \in_array('ROLE_ADMIN', $user->getRoles(), true) || $this->entitlements?->isPro($user)) {
            return false;
        }
        $daysSince = (int) \DateTimeImmutable::createFromInterface($end)->setTime(0, 0)->diff($today->setTime(0, 0))->format('%r%a');
        if ($daysSince !== $this->delay('trial_ended', 'jours', 1)) {
            return false;
        }

        return $this->notifier->notify($user, NotificationType::TRIAL_ENDING, 'Votre essai PRO est terminé',
            $this->builtSoFar($user).'Tout ce que vous avez écrit pendant l\'essai est gardé. Votre Plan de Vie et vos revues de la semaine restent gratuits. Vos plans de Croissance, Développement personnel, Hygiène de vie, Intendance et Transmission sont maintenant en lecture limitée : vous les retrouvez en entier avec une formule PRO, à partir de quelques centimes par jour (virement, Mobile Money ou espèces).',
            '/abonnement', 'essai-termine '.$end->format('Y-m-d'));
    }

    /** « Ce que vous avez déjà bâti » en tête des e-mails de fin d'essai (10/12/2026), ou rien s'il n'y a encore rien. */
    private function builtSoFar(User $user): string
    {
        $sentence = $this->footprint?->sentence($user);

        return null === $sentence ? '' : $sentence.' ';
    }

    /** Rappel du matin sur le téléphone : les rituels du jour (seulement si l'utilisateur a autorisé les notifications). */
    public function dailyRituals(User $user, \DateTimeImmutable $today): bool
    {
        $count = $this->em->getRepository(\App\Rituels\Entity\Habit::class)->count(['user' => $user]);
        if (0 === $count) {
            return false;
        }
        $title = 'Vos rituels du jour';
        $message = 1 === $count ? 'Un petit rituel vous attend aujourd\'hui. Un pas après l\'autre.' : $count.' rituels vous attendent aujourd\'hui. Commencez par le plus simple.';
        // Rendez-vous du matin (10/12/2026) : le verset du jour, puis trois minutes sur /rapide (rituels, intention, journal)
        try {
            $verse = $this->verseOfDay?->forUser($user, $today);
        } catch (\Throwable) {
            $verse = null;
        }
        if ($verse) {
            $message = '« '.mb_strimwidth($verse['text'], 0, 160, '…').' » ('.$verse['ref']->label().') '.$message;
        }

        return $this->notifier->notify($user, NotificationType::DAILY_RITUALS, $title, $message, '/rapide?depuis=rappel', 'rituels '.$today->format('Y-m-d'));
    }

    /** Action du jour des défis en cours, chaque matin (une fois par jour et par défi). */
    public function challengeDay(User $user, \DateTimeImmutable $today): int
    {
        $sent = 0;
        foreach ($this->challenges->activeParticipations($user, $today) as $p) {
            $c = $p->getChallenge();
            if ('running' !== $this->challenges->phase($c, $today)) {
                continue;
            }
            $day = $this->challenges->dayNumber($c, $today);
            $sent += (int) $this->notifier->notify($user, NotificationType::CHALLENGE_DAY, $c->getTitle().' · jour '.$day.' : '.mb_strimwidth($c->actionForDay($day), 0, 70, '…'),
                $c->actionForDay($day), '/defi/'.$c->getSlug(), 'defi '.$c->getId().' J'.$day,
                ['template' => 'defis/email/day.html.twig', 'context' => ['challenge' => $c, 'day' => $day, 'action' => $c->actionForDay($day), 'progress' => $p->getProgress()]]);
        }

        return $sent;
    }

    /** Délai réglé dans Admin › Réglages › Les e-mails (28/11/2026), ou valeur d'origine. */
    private function delay(string $key, string $name, int $default): int
    {
        return $this->emailSettings?->param($key, $name) ?? $default;
    }

    private function monthName(\DateTimeImmutable $date): string
    {
        return (new \IntlDateFormatter('fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, null, null, 'MMMM y'))->format($date);
    }
}
