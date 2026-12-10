<?php

namespace App\Couple\Controller;

use App\Compte\Entity\User;
use App\Contenu\Service\SiteTexts;
use App\Couple\Entity\CoupleProposal;
use App\Couple\Service\CoupleProposals;
use App\Couple\Service\CoupleService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Répondre aux propositions entre conjoints (10/12/2026) : accepter, décliner, retirer. Les propositions se font
 * depuis L'Autel, Le Jardin des défis et Notre bibliothèque ; elles s'affichent sur l'accueil couple (#propositions).
 */
class CoupleProposalController extends AbstractController
{
    public function __construct(
        private readonly CoupleService $couples,
        private readonly CoupleProposals $proposals,
        private readonly EntityManagerInterface $em,
        private readonly SiteTexts $texts,
    ) {
    }

    #[Route('/couple/propositions/{id}/accepter', name: 'app_couple_proposal_accept', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function accept(int $id, Request $request): Response
    {
        $proposal = $this->posted($id, $request);
        try {
            $this->proposals->accept($proposal, $this->user());
            $this->addFlash('success', $this->texts->get('couple.propositions.flash_acceptee', 'C\'est accepté : vous commencez ensemble.'));

            return $this->redirectToRoute(...match ($proposal->getKind()) {
                CoupleProposal::MEDITATION => ['app_couple_altar', ['_fragment' => 'meditation']],
                CoupleProposal::CHALLENGE => ['app_couple_challenges'],
                default => ['app_couple_library', ['_fragment' => 'ensemble']],
            });
        } catch (\DomainException|\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->back($request);
    }

    #[Route('/couple/propositions/{id}/decliner', name: 'app_couple_proposal_decline', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function decline(int $id, Request $request): Response
    {
        $proposal = $this->posted($id, $request);
        try {
            $this->proposals->decline($proposal, $this->user(), mb_substr($request->request->getString('note'), 0, 255));
            $this->addFlash('success', $this->texts->get('couple.propositions.flash_declinee', 'Votre réponse est envoyée.'));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->back($request);
    }

    #[Route('/couple/propositions/{id}/retirer', name: 'app_couple_proposal_withdraw', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function withdraw(int $id, Request $request): Response
    {
        $proposal = $this->posted($id, $request);
        try {
            $this->proposals->withdraw($proposal, $this->user());
            $this->addFlash('success', $this->texts->get('couple.propositions.flash_retiree', 'Proposition retirée.'));
        } catch (\DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->back($request);
    }

    /** Proposition de ce couple, couple utilisable et jeton CSRF valide, sinon accès refusé. */
    private function posted(int $id, Request $request): CoupleProposal
    {
        $couple = $this->couples->coupleOf($this->user());
        if (null === $couple || !$this->couples->canUse($couple) || !$this->isCsrfTokenValid('couple', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $proposal = $this->em->find(CoupleProposal::class, $id);
        if (null === $proposal || $proposal->getCouple() !== $couple) {
            throw $this->createNotFoundException();
        }

        return $proposal;
    }

    /** Retour vers la page d'où vient le formulaire. */
    private function back(Request $request): Response
    {
        return match ($request->request->getString('retour')) {
            'autel' => $this->redirectToRoute('app_couple_altar', ['_fragment' => 'meditation']),
            'defis' => $this->redirectToRoute('app_couple_challenges'),
            'bibliotheque' => $this->redirectToRoute('app_couple_library', ['_fragment' => 'ensemble']),
            default => $this->redirectToRoute('app_couple', ['_fragment' => 'propositions']),
        };
    }

    private function user(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
