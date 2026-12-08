<?php

namespace App\Social\Controller;

use App\Compte\Entity\User;
use App\Social\Entity\Connection;
use App\Coaching\Entity\GoalSuggestion;
use App\Notification\Service\Notifier;
use App\Abonnement\Service\Entitlements;
use App\Social\Entity\Comment;
use App\PlanDeCroissance\Entity\GrowthGoal;
use App\PlanDeCroissance\Entity\PlanDeCroissance;
use App\Notification\Enum\NotificationType;
use App\PlanDeCroissance\Enum\GrowthAxis;
use App\Social\Enum\ShareScope;
use App\Social\Form\AddConnectionType;
use App\Social\Service\AccountabilityService;
use App\Social\Service\PartnerDirectory;
use App\Abonnement\Exception\ProRequiredException;
use App\Social\Entity\AccountabilityNudge;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
class SocialController extends AbstractController
{
    #[Route('/social', name: 'app_social', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $em, AccountabilityService $accountability, PartnerDirectory $directory): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        // Demandes faites à son adresse avant son inscription (08/12/2026)
        $directory->claimInvitations($user);

        // Standard Symfony form rendering support
        $form = $this->createForm(AddConnectionType::class);

        // Load connections
        $connectionsRepo = $em->getRepository(Connection::class);
        
        // Requester connections (sent by me)
        $sentConnections = $connectionsRepo->findBy(['requester' => $user]);
        // Receiver connections (received by me)
        $receivedConnections = $connectionsRepo->findBy(['receiver' => $user]);

        $pendingReceived = [];
        $pendingSent = [];
        $activePartners = [];

        foreach ($receivedConnections as $c) {
            if ($c->getStatus() === 'PENDING') {
                $pendingReceived[] = [
                    'id' => $c->getId(),
                    'partnerId' => $c->getRequester()->getId(),
                    'partnerEmail' => $c->getRequester()->getEmail(),
                    'partnerName' => $c->getRequester()->getDisplayName(),
                    'createdAt' => $c->getCreatedAt()->format('Y-m-d H:i'),
                ];
            } elseif ($c->getStatus() === 'ACCEPTED') {
                $activePartners[] = $this->formatActivePartner($c, $user, false);
            }
        }

        foreach ($sentConnections as $c) {
            if ($c->getStatus() === 'PENDING') {
                $pendingSent[] = [
                    'id' => $c->getId(),
                    'partnerId' => $c->getReceiver()->getId(),
                    'partnerEmail' => $c->getReceiver()->getEmail(),
                    'partnerName' => $c->getReceiver()->getDisplayName(),
                    'createdAt' => $c->getCreatedAt()->format('Y-m-d H:i'),
                ];
            } elseif ($c->getStatus() === 'ACCEPTED') {
                $activePartners[] = $this->formatActivePartner($c, $user, true);
            }
        }

        // Load goal suggestions
        $suggestions = $em->getRepository(GoalSuggestion::class)->findBy(
            ['toUser' => $user, 'status' => 'PENDING'],
            ['createdAt' => 'DESC']
        );
        $suggestionsJson = [];
        foreach ($suggestions as $s) {
            $suggestionsJson[] = [
                'id' => $s->getId(),
                'fromEmail' => $s->getFromUser()->getEmail(),
                'title' => $s->getTitle(),
                'description' => $s->getDescription(),
                'category' => $s->getCategory(),
                'createdAt' => $s->getCreatedAt()->format('Y-m-d'),
            ];
        }

        // Load comments (activity feed)
        $comments = $em->getRepository(Comment::class)->findBy(
            ['targetUser' => $user],
            ['createdAt' => 'DESC'],
            15
        );
        $commentsJson = [];
        foreach ($comments as $comment) {
            $commentsJson[] = [
                'id' => $comment->getId(),
                'authorEmail' => $comment->getAuthor()->getEmail(),
                'content' => $comment->getContent(),
                'section' => $comment->getSection(),
                'createdAt' => $comment->getCreatedAt()->format('d/m H:i'),
            ];
        }

        $commitments = $accountability->commitmentsOf($user);
        $stats = $nextAllowed = [];
        foreach ($commitments as $c) {
            $stats[$c->getId()] = $accountability->stats($c);
            $nextAllowed[$c->getId()] = $accountability->nextNudgeAllowedAt($c);
        }

        return $this->render('social/index.html.twig', [
            'form' => $form->createView(),
            'people' => $directory->people($activePartners, $commitments),
            'stats' => $stats,
            'nextAllowed' => $nextAllowed,
            'asPartner' => $accountability->commitmentsAsPartner($user),
            'asPartnerPending' => $accountability->pendingAsPartner($user),
            'canCreate' => $accountability->canCreate($user),
            'pendingReceived' => $pendingReceived,
            'pendingSent' => $pendingSent,
            'activePartners' => $activePartners,
            'suggestions' => $suggestionsJson,
            'comments' => $commentsJson,
        ]);
    }

    #[Route('/api/social/connection/add', name: 'api_social_connection_add', methods: ['POST'])]
    public function addConnection(Request $request, PartnerDirectory $directory): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = json_decode($request->getContent(), true);
        $error = $directory->requestConnection($user, (string) ($data['email'] ?? ''));

        return null === $error ? new JsonResponse(['success' => true]) : new JsonResponse(['success' => false, 'error' => $error], Response::HTTP_BAD_REQUEST);
    }

    /**
     * Point 6 : une seule invitation. Prénom et e-mail, puis ce que la personne fera : vous interpeller sur un objectif
     * ou un rituel (par e-mail, même sans compte) et/ou voir vos plans dans KIINI SAWA (si elle a un compte).
     */
    #[Route('/social/inviter', name: 'app_partner_invite', methods: ['GET', 'POST'])]
    public function invite(Request $request, PartnerDirectory $directory): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = ['name' => '', 'email' => '', 'engagement' => true, 'share' => true];
        $errors = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('partner_invite', $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException('La page a expiré. Merci de réessayer.');
            }
            $data = [
                'name' => mb_substr(trim($request->request->getString('name')), 0, 120),
                'email' => mb_strtolower(trim($request->request->getString('email'))),
                'engagement' => $request->request->getBoolean('engagement'),
                'share' => $request->request->getBoolean('share'),
            ];
            if ('' === $data['name']) {
                $errors[] = 'Indiquez son prénom.';
            }
            if (!filter_var($data['email'], \FILTER_VALIDATE_EMAIL) || mb_strlen($data['email']) > 180) {
                $errors[] = 'Indiquez une adresse e-mail valide.';
            } elseif ($data['email'] === mb_strtolower((string) $user->getEmail())) {
                $errors[] = 'Choisissez une autre personne que vous-même.';
            }
            if (!$data['engagement'] && !$data['share']) {
                $errors[] = 'Choisissez au moins une des deux façons de vous accompagner.';
            }
            if ([] === $errors) {
                if ($data['share']) {
                    try {
                        $error = $directory->requestConnection($user, $data['email'], !$data['engagement']);
                    } catch (ProRequiredException $e) {
                        // Limite de l'offre gratuite : l'engagement reste possible, le partage non
                        $error = $e->getMessage();
                        if ($data['engagement']) {
                            $this->addFlash('info', $error);
                        }
                    }
                    if (null !== $error && !$data['engagement']) {
                        $errors[] = $error;
                    }
                }
                if ([] === $errors) {
                    if ($data['engagement']) {
                        // L'adresse passe par la session, jamais par l'adresse de la page
                        $request->getSession()->set('partner_invite', ['partnerName' => $data['name'], 'partnerEmail' => $data['email']]);
                        if ($data['share']) {
                            $this->addFlash('success', 'Demande de partage envoyée à '.$data['email'].' (si cette personne n\'a pas encore de compte, elle la trouvera en s\'inscrivant). Choisissez maintenant sur quoi '.$data['name'].' vous interpellera.');
                        }

                        return $this->redirectToRoute('app_accountability_new');
                    }
                    $this->addFlash('success', 'Demande de partage envoyée à '.$data['email'].'. Si cette personne n\'a pas encore de compte, elle la trouvera en s\'inscrivant. Elle apparaîtra ici dès qu\'elle sera acceptée.');

                    return $this->redirectToRoute('app_social');
                }
            }
        }

        return $this->render('social/invite.html.twig', ['data' => $data, 'errors' => $errors], new Response('', [] === $errors ? 200 : 422));
    }

    #[Route('/api/social/connection/{id}/respond', name: 'api_social_connection_respond', methods: ['POST'])]
    public function respondConnection(int $id, Request $request, EntityManagerInterface $em, Notifier $notifier): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        
        $connection = $em->getRepository(Connection::class)->find($id);
        if (!$connection || $connection->getReceiver() !== $user) {
            return new JsonResponse(['success' => false, 'error' => 'Invitation introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        $action = $data['action'] ?? null;

        if ($action === 'ACCEPT') {
            $connection->setStatus('ACCEPTED');

            $em->flush();

            $notifier->notify($connection->getRequester(), NotificationType::CONNECTION_ACCEPTED, 'Partenariat accepté',
                sprintf('%s a accepté votre demande : vous êtes maintenant Partenaires de Redevabilité.', $user->getDisplayName()), '/social');
            return new JsonResponse(['success' => true]);
        } elseif ($action === 'REJECT') {
            $em->remove($connection);
            $em->flush();
            return new JsonResponse(['success' => true]);
        }

        return new JsonResponse(['success' => false, 'error' => 'Action invalide.'], Response::HTTP_BAD_REQUEST);
    }

    #[Route('/api/social/connection/{id}/permissions', name: 'api_social_connection_permissions', methods: ['POST'])]
    public function updatePermissions(int $id, Request $request, EntityManagerInterface $em): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        
        $connection = $em->getRepository(Connection::class)->find($id);
        if (!$connection || ($connection->getRequester() !== $user && $connection->getReceiver() !== $user)) {
            return new JsonResponse(['success' => false, 'error' => 'Connexion introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        
        if ($connection->getRequester() === $user) {
            $connection->setRequesterShareLifePlan((bool)($data['lifePlan'] ?? false));
            $connection->setRequesterShareGrowthPlan((bool)($data['growthPlan'] ?? false));
            $connection->setRequesterShareHabits((bool)($data['habits'] ?? false));
            $connection->setRequesterShareReviews((bool)($data['reviews'] ?? false));
            $connection->setRequesterShareDiscovery((bool)($data['discovery'] ?? false));
            $connection->setRequesterShareCroissance((bool)($data['croissance'] ?? false));
            $connection->setRequesterShareDeveloppement((bool)($data['developpement'] ?? false));
            $connection->setRequesterShareHygiene((bool)($data['hygiene'] ?? false));
            $connection->setRequesterShareTransmission((bool)($data['transmission'] ?? false));
            $connection->setRequesterShareBilan((bool)($data['bilan'] ?? false));
        } else {
            $connection->setReceiverShareLifePlan((bool)($data['lifePlan'] ?? false));
            $connection->setReceiverShareGrowthPlan((bool)($data['growthPlan'] ?? false));
            $connection->setReceiverShareHabits((bool)($data['habits'] ?? false));
            $connection->setReceiverShareReviews((bool)($data['reviews'] ?? false));
            $connection->setReceiverShareDiscovery((bool)($data['discovery'] ?? false));
            $connection->setReceiverShareCroissance((bool)($data['croissance'] ?? false));
            $connection->setReceiverShareDeveloppement((bool)($data['developpement'] ?? false));
            $connection->setReceiverShareHygiene((bool)($data['hygiene'] ?? false));
            $connection->setReceiverShareTransmission((bool)($data['transmission'] ?? false));
            $connection->setReceiverShareBilan((bool)($data['bilan'] ?? false));
        }

        $em->flush();
        return new JsonResponse(['success' => true]);
    }

    #[Route('/api/social/suggestion/{id}/respond', name: 'api_social_suggestion_respond', methods: ['POST'])]
    public function respondSuggestion(int $id, Request $request, EntityManagerInterface $em): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        $suggestion = $em->getRepository(GoalSuggestion::class)->find($id);
        if (!$suggestion || $suggestion->getToUser() !== $user) {
            return new JsonResponse(['success' => false, 'error' => 'Suggestion introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        $action = $data['action'] ?? null;

        if ($action === 'ACCEPT') {
            $suggestion->setStatus('ACCEPTED');

            // Create GrowthGoal
            $plan = $user->getPlanDeCroissance();
            if (!$plan) {
                $plan = new PlanDeCroissance();
                $plan->setUser($user);
                $em->persist($plan);
            }

            $axis = GrowthAxis::tryFrom($suggestion->getCategory()) ?? GrowthAxis::COMPETENCE;

            $goal = new GrowthGoal();
            $goal->setPlanDeCroissance($plan);
            $goal->setTitle($suggestion->getTitle());
            $goal->setAxis($axis);
            $goal->setStrategy($suggestion->getDescription() ?? '');
            $goal->setSourceType('SUGGESTION');
            $goal->setSourceId($suggestion->getId());
            $goal->setProgress(0);

            $em->persist($goal);
            $em->flush();

            return new JsonResponse(['success' => true]);
        } elseif ($action === 'REJECT') {
            $suggestion->setStatus('REJECTED');
            $em->flush();
            return new JsonResponse(['success' => true]);
        }

        return new JsonResponse(['success' => false, 'error' => 'Action invalide.'], Response::HTTP_BAD_REQUEST);
    }

    #[Route('/api/social/partner/{id}/shared-data', name: 'api_social_partner_shared_data', methods: ['GET'])]
    public function getPartnerSharedData(int $id, EntityManagerInterface $em): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        $partner = $em->getRepository(User::class)->find($id);
        if (!$partner) {
            return new JsonResponse(['success' => false, 'error' => 'Partenaire de Redevabilité introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $connRepo = $em->getRepository(Connection::class);
        $connection = $connRepo->findOneBy(['requester' => $user, 'receiver' => $partner, 'status' => 'ACCEPTED']);
        $isRequester = true;
        if (!$connection) {
            $connection = $connRepo->findOneBy(['requester' => $partner, 'receiver' => $user, 'status' => 'ACCEPTED']);
            $isRequester = false;
        }

        if (!$connection) {
            return new JsonResponse(['success' => false, 'error' => 'Vous n\'êtes pas connecté avec cet utilisateur.'], Response::HTTP_FORBIDDEN);
        }

        // Determine what partner shares with current user
        $sharesLife = $isRequester ? $connection->isReceiverShareLifePlan() : $connection->isRequesterShareLifePlan();
        $sharesGrowth = $isRequester ? $connection->isReceiverShareGrowthPlan() : $connection->isRequesterShareGrowthPlan();

        $sharedData = [
            'partnerEmail' => $partner->getEmail(),
            'lifePlan' => null,
            'growthPlan' => null,
        ];

        if ($sharesLife && $partner->getPlanDeVie()) {
            $pv = $partner->getPlanDeVie();
            $goals = [];
            foreach ($pv->getLifeGoals() as $g) {
                $goals[] = [
                    'id' => $g->getId(),
                    'title' => $g->getTitle(),
                    'category' => $g->getCategory(),
                    'status' => $g->getStatus(),
                ];
            }
            $sharedData['lifePlan'] = [
                'purpose' => $pv->getPurpose() ? $pv->getPurpose()->getStatement() : null,
                'vision' => $pv->getVision() ? $pv->getVision()->getContent() : null,
                'goals' => $goals,
            ];
        }

        if ($sharesGrowth && $partner->getPlanDeCroissance()) {
            $pc = $partner->getPlanDeCroissance();
            $goals = [];
            foreach ($pc->getGrowthGoals() as $g) {
                $goals[] = [
                    'id' => $g->getId(),
                    'title' => $g->getTitle(),
                    'axis' => $g->getAxis()->value,
                    'progress' => $g->getProgress(),
                    'strategy' => $g->getStrategy(),
                ];
            }
            $sharedData['growthPlan'] = [
                'goals' => $goals,
            ];
        }

        return new JsonResponse(['success' => true, 'sharedData' => $sharedData]);
    }

    private function formatActivePartner(Connection $c, User $currentUser, bool $isCurrentUserRequester): array
    {
        $partner = $isCurrentUserRequester ? $c->getReceiver() : $c->getRequester();
        
        // What do I share with them?
        $myShare = [
            'lifePlan' => $isCurrentUserRequester ? $c->isRequesterShareLifePlan() : $c->isReceiverShareLifePlan(),
            'growthPlan' => $isCurrentUserRequester ? $c->isRequesterShareGrowthPlan() : $c->isReceiverShareGrowthPlan(),
            'habits' => $isCurrentUserRequester ? $c->isRequesterShareHabits() : $c->isReceiverShareHabits(),
            'reviews' => $isCurrentUserRequester ? $c->isRequesterShareReviews() : $c->isReceiverShareReviews(),
            'discovery' => $isCurrentUserRequester ? $c->isRequesterShareDiscovery() : $c->isReceiverShareDiscovery(),
            'croissance' => $isCurrentUserRequester ? $c->isRequesterShareCroissance() : $c->isReceiverShareCroissance(),
            'developpement' => $isCurrentUserRequester ? $c->isRequesterShareDeveloppement() : $c->isReceiverShareDeveloppement(),
            'hygiene' => $isCurrentUserRequester ? $c->isRequesterShareHygiene() : $c->isReceiverShareHygiene(),
            'transmission' => $isCurrentUserRequester ? $c->isRequesterShareTransmission() : $c->isReceiverShareTransmission(),
            'bilan' => $isCurrentUserRequester ? $c->isRequesterShareBilan() : $c->isReceiverShareBilan(),
        ];

        // What do they share with me?
        $partnerShare = [
            'lifePlan' => $isCurrentUserRequester ? $c->isReceiverShareLifePlan() : $c->isRequesterShareLifePlan(),
            'growthPlan' => $isCurrentUserRequester ? $c->isReceiverShareGrowthPlan() : $c->isRequesterShareGrowthPlan(),
        ];

        return [
            'connectionId' => $c->getId(),
            'partnerId' => $partner->getId(),
            'partnerEmail' => $partner->getEmail(),
            'partnerName' => $partner->getDisplayName(),
            'myShare' => $myShare,
            'partnerShare' => $partnerShare,
        ];
    }
}
