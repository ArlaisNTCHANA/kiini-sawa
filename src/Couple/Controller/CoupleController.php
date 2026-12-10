<?php

namespace App\Couple\Controller;

use App\Abonnement\Service\SubscriptionManager;
use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Entity\CoupleItem;
use App\Couple\Entity\CoupleReview;
use App\Couple\Service\CoupleService;
use App\Organisation\Service\PendingInvitation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Espace couple : invitation du conjoint, vision commune, valeurs, projets, thèmes de croissance,
 * rituels, revue de couple et rapport croisé des profils.
 */
class CoupleController extends AbstractController
{
    public function __construct(private readonly CoupleService $couples, private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/couple', name: 'app_couple', methods: ['GET'])]
    public function index(Request $request, SubscriptionManager $prices, \App\Couple\Service\CoupleSanctuaryService $sanctuary, \App\Couple\Service\CoupleHomeService $home, \App\Couple\Service\PartnerViewService $views, \App\Couple\Service\CoupleProposals $proposals): Response
    {
        $user = $this->user();
        $couple = $this->couples->coupleOf($user);
        $duo = ['EUR' => $prices->price('DUO', 'EUR'), 'XAF' => $prices->price('DUO', 'XAF'), 'twoProEur' => 2 * $prices->price('YEARLY', 'EUR'), 'twoProXaf' => 2 * $prices->price('YEARLY', 'XAF')];

        if (!$couple) {
            // Invitation adressée à son e-mail : on la montre ici, sans dépendre du lien de l'e-mail (08/12/2026)
            $invitation = $this->couples->pendingInvitationFor($user);
            if (null !== $invitation && !$request->query->getBoolean('creer')) {
                return $this->render('couple/join.html.twig', ['couple' => $invitation, 'fromSpace' => true]);
            }

            return $this->render('couple/start.html.twig', ['duo' => $duo, 'themes' => CoupleService::THEMES]);
        }
        if (!$couple->isActive()) {
            return $this->render('couple/pending.html.twig', ['couple' => $couple, 'inviteUrl' => $this->inviteUrl($couple)]);
        }
        if (!$this->couples->canUse($couple)) {
            return $this->render('couple/locked.html.twig', ['couple' => $couple, 'partner' => $couple->partnerOf($user), 'duo' => $duo]);
        }

        $sanctuaryData = $sanctuary->homeData($couple, $user);
        $currentReview = $this->couples->reviewFor($couple, new \DateTimeImmutable('first day of this month midnight'));
        $nextSalonDate = $currentReview?->getNextDate();
        if (null !== $nextSalonDate && $nextSalonDate < new \DateTimeImmutable('today')) {
            $nextSalonDate = null;
        }

        return $this->render('couple/dashboard.html.twig', [
            'couple' => $couple,
            'partner' => $couple->partnerOf($user),
            'sanctuary' => $sanctuaryData,
            'today' => $home->today($sanctuaryData),
            'moments' => $home->moments($couple),
            'memories' => $home->memories($couple),
            'sharesTests' => $couple->sharesTests($user),
            'closesOn' => $this->couples->closesOn($couple),
            'reviewDone' => null !== $currentReview,
            'reviewReminder' => null === $currentReview && (int) date('j') >= 20,
            'nextSalonDate' => $nextSalonDate,
            'regard' => $views->state($couple, $user),
            'proposals' => $proposals->pending($couple),
            'pendingRetreat' => (static fn (?array $r) => null !== $r && 'pending' === $r['status'] ? $r : null)($sanctuary->serializeRetreat($sanctuary->currentRetreat($couple), $user)),
            'counts' => [
                'values' => \count($couple->itemsOfKind('VALUE')),
                'projects' => \count($couple->itemsOfKind('PROJECT')),
                'dreams' => \count($this->couples->dreams($couple)['toLive']),
                'lived' => \count($this->couples->dreams($couple)['lived']),
                'themes' => \count($couple->itemsOfKind('THEME')),
                'rituals' => \count($couple->itemsOfKind('RITUAL')),
            ],
        ]);
    }

    /** Photo du couple (08/12/2026) : servie seulement aux deux conjoints, jamais depuis le dossier public. */
    #[Route('/couple/photo', name: 'app_couple_photo', methods: ['GET'])]
    public function photo(\App\Couple\Service\CouplePhotos $photos): Response
    {
        $couple = $this->couples->coupleOf($this->user());
        $path = $couple && $couple->isActive() ? $photos->path($couple) : null;
        if (null === $path) {
            throw $this->createNotFoundException();
        }
        $response = new \Symfony\Component\HttpFoundation\BinaryFileResponse($path, 200, ['Content-Type' => 'image/webp']);
        $response->setPrivate();
        $response->setMaxAge(86400);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    #[Route('/couple/photo', name: 'app_couple_photo_upload', methods: ['POST'])]
    public function uploadPhoto(Request $request, \App\Couple\Service\CouplePhotos $photos, \App\Shared\Security\RateLimits $limits): Response
    {
        $couple = $this->activeCouple($request);
        $file = $request->files->get('photo');
        if ('remove' === $request->request->getString('action')) {
            $photos->remove($couple);
            $this->addFlash('success', 'La photo de votre couple a été retirée.');
        } elseif (!$file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
            $this->addFlash('error', 'Choisissez une photo.');
        } elseif (!$limits->allow('couple_photo', (string) $this->user()->getId())) {
            $this->addFlash('error', 'Trop de photos envoyées. Réessayez dans une heure.');
        } else {
            try {
                $photos->replace($couple, $file);
                $this->addFlash('success', 'La photo de votre couple est en place.');
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->redirectToRoute('app_couple', ['_fragment' => 'accueil']);
    }

    /** L'Atelier : vision, verset, valeurs, projets communs, rêves à deux et souvenirs (08/12/2026). */
    #[Route('/couple/atelier', name: 'app_couple_workshop', methods: ['GET'])]
    public function workshop(): Response
    {
        $couple = $this->usableCouple();
        if (!$couple) {
            return $this->redirectToRoute('app_couple');
        }

        return $this->render('couple/workshop.html.twig', [
            'couple' => $couple,
            'partner' => $couple->partnerOf($this->user()),
            'categories' => CoupleService::PROJECT_CATEGORIES,
            'valueIdeas' => CoupleService::VALUE_IDEAS,
            'dreams' => $this->couples->dreams($couple),
            'dreamStatuses' => CoupleItem::DREAM_STATUSES,
        ]);
    }

    /** Le Salon : thèmes de croissance, rituels de couple, jeux à deux, revue du mois et décisions passées (08/12/2026). */
    #[Route('/couple/salon', name: 'app_couple_salon', methods: ['GET'])]
    public function salon(\App\Couple\Service\CoupleGameService $games): Response
    {
        $couple = $this->usableCouple();
        if (!$couple) {
            return $this->redirectToRoute('app_couple');
        }
        $month = new \DateTimeImmutable('first day of this month midnight');
        $review = $this->couples->reviewFor($couple, $month);
        $reviews = $this->couples->reviews($couple);
        $pastReviews = array_values(array_filter($reviews, static fn (CoupleReview $r) => null === $review || $r->getId() !== $review->getId()));
        $lastReview = $pastReviews[0] ?? null;

        return $this->render('couple/salon.html.twig', [
            'couple' => $couple,
            'partner' => $couple->partnerOf($this->user()),
            'themes' => CoupleService::THEMES,
            'frequencies' => CoupleService::RITUAL_FREQUENCIES,
            'ritualIdeas' => CoupleService::RITUAL_IDEAS,
            'salonQuestions' => CoupleService::SALON_QUESTIONS,
            'questionIndex' => ((int) date('z') + (int) $couple->getId()) % \count(CoupleService::SALON_QUESTIONS),
            'activeGames' => $games->activeGames($couple),
            'review' => $review,
            'reviews' => $reviews,
            'pastReviews' => $pastReviews,
            'lastReview' => $lastReview,
            'reviewFirst' => null === $review && (int) date('j') >= 20,
            'questions' => CoupleReview::QUESTIONS,
            'month' => $month,
            'readings' => $this->readings($couple),
        ]);
    }

    /**
     * « Nous lisons » (09/12/2026) : les livres que chacun a choisi de montrer à l'autre, en cours et à lire d'abord,
     * puis les lus des six derniers mois. Titre, auteur, avancement ; jamais les notes.
     *
     * @return list<\App\Livres\Entity\Book>
     */
    private function readings(Couple $couple): array
    {
        $users = array_values(array_filter([$couple->getPartnerA(), $couple->getPartnerB()]));
        $books = $this->em->getRepository(\App\Livres\Entity\Book::class)->findBy(['user' => $users, 'sharedWithCouple' => true], ['updatedAt' => 'DESC']);
        $since = new \DateTimeImmutable('-6 months');
        $books = array_values(array_filter($books, static fn ($b) => 'READ' !== $b->getStatus() || $b->getFinishedAt() >= $since));
        $rank = ['READING' => 0, 'TO_READ' => 1, 'PAUSED' => 2, 'READ' => 3];
        usort($books, static fn ($a, $b) => $rank[$a->getStatus()] <=> $rank[$b->getStatus()]);

        return \array_slice($books, 0, 24);
    }

    private function usableCouple(): ?Couple
    {
        $couple = $this->couples->coupleOf($this->user());

        return $couple && $this->couples->canUse($couple) ? $couple : null;
    }

    #[Route('/couple/creer', name: 'app_couple_create', methods: ['POST'])]
    public function create(Request $request, MailerInterface $mailer, ValidatorInterface $validator, #[Autowire('%app.mailer_from%')] string $from, \App\Shared\Security\RateLimits $limits): Response
    {
        if (!$this->isCsrfTokenValid('couple', $request->request->getString('_csrf_token'))) {
            return $this->redirectToRoute('app_couple');
        }
        if (!$limits->allow('couple_create', (string) $this->user()->getId())) {
            $this->addFlash('error', 'Trop de tentatives. Réessayez dans une heure.');

            return $this->redirectToRoute('app_couple');
        }
        $email = mb_strtolower(trim($request->request->getString('email')));
        if ('' !== $email && \count($validator->validate($email, new Email())) > 0) {
            $this->addFlash('error', 'Adresse email invalide.');

            return $this->redirectToRoute('app_couple');
        }
        if ($email === $this->user()->getEmail()) {
            $this->addFlash('error', 'Indiquez l\'adresse de votre conjoint, pas la vôtre.');

            return $this->redirectToRoute('app_couple');
        }
        try {
            $couple = $this->couples->create($this->user(), $email ?: null);
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_couple');
        }
        if ($email) {
            $mailer->send((new TemplatedEmail())->from(Address::create($from))->to($email)
                ->subject($this->user()->getDisplayName().' vous invite à bâtir votre couple sur KIINI SAWA')
                ->htmlTemplate('couple/email/invitation.html.twig')
                ->context(['inviter' => $this->user()->getDisplayName(), 'url' => $this->inviteUrl($couple)]));
            $this->addFlash('success', 'Invitation envoyée à '.$email.'.');
        }

        return $this->redirectToRoute('app_couple');
    }

    /** Lien d'invitation du conjoint : public, pour accueillir aussi un conjoint sans compte. */
    #[Route('/couple/rejoindre/{code}', name: 'app_couple_join', requirements: ['code' => '[a-f0-9]{16}'], methods: ['GET', 'POST'])]
    public function join(string $code, Request $request): Response
    {
        $couple = $this->em->getRepository(Couple::class)->findOneBy(['inviteCode' => $code]);
        if (!$couple || $couple->isActive()) {
            throw $this->createNotFoundException('Cette invitation n\'est plus valable.');
        }
        $user = $this->getUser();
        if (!$user instanceof User) {
            $request->getSession()->set(PendingInvitation::COUPLE_KEY, $code);

            return $this->render('couple/join_anonymous.html.twig', ['couple' => $couple]);
        }
        $request->getSession()->remove(PendingInvitation::COUPLE_KEY);

        if ($request->isMethod('POST') && $this->isCsrfTokenValid('couple_join', $request->request->getString('_csrf_token'))) {
            try {
                $this->couples->join($user, $couple, $request->request->getBoolean('shareTests'));
                $this->addFlash('success', 'Bienvenue dans votre espace couple avec '.$couple->getPartnerA()->getDisplayName().' !');

                return $this->redirectToRoute('app_couple');
            } catch (\DomainException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->render('couple/join.html.twig', ['couple' => $couple]);
    }

    #[Route('/couple/vision', name: 'app_couple_vision', methods: ['POST'])]
    public function vision(Request $request): Response
    {
        $couple = $this->activeCouple($request);
        $couple->setVision(mb_substr(trim($request->request->getString('vision')), 0, 5000) ?: null);
        $couple->setVerse(mb_substr(trim($request->request->getString('verse')), 0, 500) ?: null);
        $this->em->flush();
        $this->addFlash('success', 'Votre vision commune est enregistrée.');

        return $this->redirectToRoute('app_couple_workshop', ['_fragment' => 'vision']);
    }

    #[Route('/couple/elements', name: 'app_couple_item_add', methods: ['POST'])]
    public function addItem(Request $request): Response
    {
        $couple = $this->activeCouple($request);
        $kind = $request->request->getString('kind');
        try {
            $this->couples->addItem($couple, $this->user(), $kind, $request->request->all());
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute($this->pageOf($kind), ['_fragment' => $this->fragment($kind)]);
    }

    #[Route('/couple/elements/{id}', name: 'app_couple_item_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function updateItem(CoupleItem $item, Request $request): Response
    {
        $couple = $this->activeCouple($request);
        if ($item->getCouple() !== $couple) {
            throw $this->createNotFoundException();
        }
        $fragment = $item->isDream() ? 'reve-'.$item->getId() : $this->fragment($item->getKind());
        if ('delete' === $request->request->getString('action')) {
            $fragment = $this->fragment($item->getKind());
            $this->em->remove($item);
            $this->em->flush();
        } else {
            $this->couples->updateItem($item, $request->request->all(), $this->user());
            if ('RITUAL' === $item->getKind() && 'lived' === $request->request->getString('action')) {
                $this->addFlash('success', 'Rituel noté comme vécu ensemble.');
            }
        }

        return $this->redirectToRoute($this->pageOf($item->getKind()), ['_fragment' => $fragment]);
    }

    /** Page de l'espace couple où vit chaque sorte d'élément (refonte du 08/12/2026). */
    private function pageOf(string $kind): string
    {
        return match ($kind) {
            'THEME', 'RITUAL' => 'app_couple_salon',
            'INTENTION' => 'app_couple_altar',
            default => 'app_couple_workshop',
        };
    }

    private function fragment(string $kind): string
    {
        return \in_array($kind, CoupleItem::DREAM_KINDS, true) ? 'reves' : strtolower($kind);
    }

    #[Route('/couple/revue', name: 'app_couple_review', methods: ['POST'])]
    public function review(Request $request): Response
    {
        $couple = $this->activeCouple($request);
        $answers = $request->request->all('answers');
        $nextDate = $request->request->has('nextDate') ? $request->request->getString('nextDate') : null;
        $addToAltar = $request->request->getBoolean('addToAltar');
        $this->couples->saveReview($couple, $this->user(), $answers, $nextDate, $addToAltar);
        $hasPrayer = '' !== trim((string) ($answers['prayer'] ?? ''));
        $this->addFlash('success', $addToAltar && $hasPrayer
            ? 'Revue de couple enregistrée, et vos sujets de prière ont été déposés sur l\'Autel.'
            : 'Revue de couple enregistrée.');

        return $this->redirectToRoute('app_couple_salon', ['_fragment' => 'revue']);
    }

    #[Route('/couple/rapport', name: 'app_couple_report', methods: ['GET'])]
    public function report(): Response
    {
        $couple = $this->couples->coupleOf($this->user());
        if (!$couple || !$this->couples->canUse($couple)) {
            return $this->redirectToRoute('app_couple');
        }

        return $this->render('couple/report.html.twig', ['couple' => $couple, 'report' => $this->couples->crossReport($couple), 'me' => $this->user()]);
    }

    /** Partage des tests, annulation d'invitation ou départ de l'espace couple. */
    #[Route('/couple/reglages', name: 'app_couple_settings', methods: ['POST'])]
    public function settings(Request $request): Response
    {
        $couple = $this->couples->coupleOf($this->user());
        if (!$couple || !$this->isCsrfTokenValid('couple', $request->request->getString('_csrf_token'))) {
            return $this->redirectToRoute('app_couple');
        }
        $action = $request->request->getString('action');
        if ('share' === $action && $couple->isActive()) {
            $couple->setSharesTests($this->user(), $request->request->getBoolean('shareTests'));
            $this->em->flush();
            $this->addFlash('success', 'Préférence de partage enregistrée.');
        } elseif ('dissolve' === $action) {
            $partner = $couple->partnerOf($this->user());
            $this->couples->dissolve($couple);
            $this->addFlash('success', $partner ? 'L\'espace couple a été fermé. Vos espaces personnels restent intacts.' : 'Invitation annulée.');
        }

        return $this->redirectToRoute('app_couple');
    }

    private function activeCouple(Request $request): Couple
    {
        $couple = $this->couples->coupleOf($this->user());
        if (!$couple || !$this->couples->canUse($couple) || !$this->isCsrfTokenValid('couple', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }

        return $couple;
    }

    private function inviteUrl(Couple $couple): string
    {
        return $this->generateUrl('app_couple_join', ['code' => $couple->getInviteCode()], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
