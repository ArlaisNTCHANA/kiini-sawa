<?php

namespace App\Dashboard\Controller;

use App\Admin\Entity\AppConfig;
use App\Rituels\Entity\Habit;
use App\Compte\Entity\User;
use App\Dashboard\Service\DashboardData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    /** Page d'accueil publique (présentation et prix) ; un utilisateur connecté va à son tableau de bord. */
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(\App\Abonnement\Service\SubscriptionManager $prices, \App\Abonnement\Service\Entitlements $entitlements, \App\Abonnement\Service\CurrencyResolver $currencies, \Symfony\Component\HttpFoundation\Request $request, \App\Media\Service\FunnelReport $funnel, \App\Organisation\Service\OrganisationService $orgs): Response
    {
        // Un administrateur peut voir la vitrine (?vitrine=1) pour relire ses textes sans se déconnecter
        $adminViewing = $this->isGranted('ROLE_ADMIN') && $request->query->has('vitrine');
        if ($this->getUser() && !$adminViewing) {
            return $this->redirectToRoute('app_dashboard');
        }
        if (!$adminViewing) {
            $funnel->countVisit($request);
        }

        return $this->render('dashboard/landing.html.twig', [
            'defaultCurrency' => $currencies->resolve($request),
            'cfaTimezones' => \App\Abonnement\Service\CurrencyResolver::CFA_TIMEZONES,
            'prices' => [
                'EUR' => ['MONTHLY' => $prices->price('MONTHLY', 'EUR'), 'YEARLY' => $prices->price('YEARLY', 'EUR'), 'DUO' => $prices->price('DUO', 'EUR')],
                'XAF' => ['MONTHLY' => $prices->price('MONTHLY', 'XAF'), 'YEARLY' => $prices->price('YEARLY', 'XAF'), 'DUO' => $prices->price('DUO', 'XAF')],
            ],
            'trialDays' => $entitlements->config()->getTrialDurationDays(),
            'freeHabits' => $entitlements->config()->getMaxHabitsFree(),
            // Prix d'une place au plus grand pack (remise maximale), calculé comme dans l'offre Organisation
            'orgSeatEur' => round($orgs->packPrice(250, 'EUR') / 250, 2),
            'orgSeatXaf' => AppConfig::roundXaf($orgs->packPrice(250, 'XAF') / 250),
            'orgMaxDiscount' => (int) round(100 * max($entitlements->config()->orgPackDiscounts())),
        ]);
    }

    #[Route('/dashboard', name: 'app_dashboard', methods: ['GET'])]
    public function index(EntityManagerInterface $entityManager, DashboardData $dashboard, \App\Defis\Service\ChallengeService $challenges, \App\Dashboard\Service\NextStep $nextStep, \App\Bible\Service\VerseOfDay $verseOfDay, \App\Bible\Service\ReadingPlans $readingPlans, \Symfony\Component\HttpFoundation\Request $request, \App\Media\Service\ReferralService $referrals, \App\Planner\Service\OverdueTasks $overdueTasks): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }

        if (!$user->isOnboardingCompleted()) {
            return $this->redirectToRoute('app_onboarding');
        }

        $habits = $entityManager->getRepository(Habit::class)->findByWithAllRelations($user);

        // Parcours de 90 jours (livre, annexe A) : rappel de la semaine en cours
        $journey = $entityManager->getRepository(\App\Methode\Entity\JourneyProgress::class)->findOneBy(['user' => $user]);

        // « Repartir en paix » : retour après une absence, montré une seule fois (Compte\Security\WelcomeBackSubscriber)
        $backAfterDays = $request->hasSession() ? $request->getSession()->remove(\App\Compte\Security\WelcomeBackSubscriber::SESSION_KEY) : null;

        return $this->render('dashboard/index.html.twig', [
            'backAfterDays' => $backAfterDays,
            // Et ses tâches de l'Agenda restées en retard, à remettre à aujourd'hui d'un clic (10/12/2026)
            'overdueTasks' => $backAfterDays ? $overdueTasks->count($user, new \DateTimeImmutable('today')) : 0,
            'nextStep' => $nextStep->forUser($user),
            'journey' => $journey,
            'journeyWeek' => $journey && !$journey->isFinished() ? \App\Methode\Service\Journey::PLAN[$journey->currentWeek()] + ['n' => $journey->currentWeek()] : null,
            'user' => $user,
            'quote' => $dashboard->quote(),
            // La Bible (02/12/2026) : verset du jour et lecture du jour des plans en cours
            'verseOfDay' => $verseOfDay->forUser($user),
            // Partager le verset sur WhatsApp avec son lien de parrainage (10/12/2026)
            'verseShareLink' => $this->generateUrl('app_referral_link', ['code' => $referrals->codeFor($user), 'via' => 'verset'], \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL),
            'readings' => array_map(fn ($p) => $readingPlans->status($p), $readingPlans->active($user)),
            'stats' => $dashboard->stats($habits),
            'deadlines' => $dashboard->upcomingDeadlines($user),
            'habits' => $habits,
            'nextSteps' => $dashboard->nextSteps($user, $habits),
            'challenges' => array_map(fn ($p) => [
                'p' => $p, 'c' => $p->getChallenge(), 'phase' => $challenges->phase($p->getChallenge(), new \DateTimeImmutable('today')),
                'day' => $challenges->dayNumber($p->getChallenge(), new \DateTimeImmutable('today')),
                'checked' => $challenges->hasCheckedIn($p, new \DateTimeImmutable('today')),
            ], $challenges->activeParticipations($user, new \DateTimeImmutable('today'))),
            'growthGoal' => $user->getPlanDeCroissance(),
            'planDeVie' => $user->getPlanDeVie(),
            'askBirthDate' => null === $user->getUserProfile() || $user->getUserProfile()->shouldAskBirthDate(),
            'askGender' => null === $user->getUserProfile() || $user->getUserProfile()->shouldAskGender(),
        ]);
    }
}
