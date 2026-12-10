<?php

namespace App\Livres\Controller;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Service\CoupleService;
use App\Livres\Entity\Book;
use App\Livres\Service\CoupleLibrary;
use App\Notification\Enum\NotificationType;
use App\Notification\Service\Notifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Notre bibliothèque » (lot C, 10/12/2026), dans l'espace couple : les livres des deux conjoints réunis
 * (CoupleLibrary). Chacun choisit de montrer toute sa bibliothèque à l'autre (éteint au départ) ; l'un ou l'autre peut
 * marquer un livre « À lire ensemble ». Réservé aux couples dont les deux sont PRO (CoupleService::canUse).
 */
#[Route('/couple/bibliotheque', name: 'app_couple_library')]
#[IsGranted('ROLE_USER')]
final class CoupleLibraryController extends AbstractController
{
    public function __construct(
        private readonly CoupleService $couples,
        private readonly CoupleLibrary $library,
        private readonly EntityManagerInterface $em,
        private readonly Notifier $notifier,
        private readonly \App\Couple\Service\CoupleProposals $proposals,
        private readonly \App\Contenu\Service\SiteTexts $siteTexts,
    ) {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $couple = $this->couple();
        if (null === $couple) {
            return $this->redirectToRoute('app_couple');
        }
        $me = $this->me();
        $spouse = $couple->partnerOf($me);
        $shelves = $this->library->shelves($couple, $me);
        $view = \in_array($request->query->getString('voir'), ['deux', 'lus', 'en-cours'], true) ? $request->query->getString('voir') : 'tous';
        $shown = array_values(array_filter($shelves, static fn (array $g) => match ($view) {
            'deux' => $g['mine'] && $g['theirs'],
            'lus' => [] !== array_filter($g['copies'], static fn (Book $b) => 'READ' === $b->getStatus()),
            'en-cours' => [] !== array_filter($g['copies'], static fn (Book $b) => 'READING' === $b->getStatus()),
            default => true,
        }));

        return $this->render('couple/library.html.twig', [
            'couple' => $couple,
            'partner' => $spouse,
            'shelves' => $shown,
            'together' => array_values(array_filter($shelves, static fn (array $g) => $g['together'])),
            'proposals' => $this->proposals->pendingByCode($couple, \App\Couple\Entity\CoupleProposal::BOOK),
            'counts' => [
                'tous' => \count($shelves),
                'deux' => \count(array_filter($shelves, static fn (array $g) => $g['mine'] && $g['theirs'])),
            ],
            'view' => $view,
            'iShare' => $couple->sharesLibrary($me),
            'theyShare' => null !== $spouse && $couple->sharesLibrary($spouse),
        ]);
    }

    /** Montrer toute sa bibliothèque à son conjoint, ou ne plus la montrer. */
    #[Route('/partage', name: '_share', methods: ['POST'])]
    public function share(Request $request): RedirectResponse
    {
        $couple = $this->couple();
        if (null === $couple || !$this->isCsrfTokenValid('couple', $request->request->getString('_csrf_token'))) {
            return $this->redirectToRoute('app_couple_library');
        }
        $me = $this->me();
        $spouse = $couple->partnerOf($me);
        $share = $request->request->getBoolean('share');
        $was = $couple->sharesLibrary($me);
        $couple->setSharesLibrary($me, $share);
        $this->em->flush();
        if ($share && !$was && null !== $spouse) {
            $this->notifier->notify($spouse, NotificationType::COUPLE_SANCTUARY, $me->getDisplayName().' vous montre sa bibliothèque',
                'Tous ses livres sont maintenant dans « Notre bibliothèque » (sans ses notes).', '/couple/bibliotheque',
                'bibliotheque-'.$couple->getId().'-'.$me->getId(), ['send' => false]);
        }
        $this->addFlash('success', $share
            ? $spouse?->getDisplayName().' voit maintenant tous vos livres : titre, statut et « Prêté à ». Vos notes restent privées.'
            : 'Votre bibliothèque n\'est plus montrée. Les livres partagés un par un (« Nous lisons ») restent visibles.');

        return $this->redirectToRoute('app_couple_library');
    }

    /** « À lire ensemble » : l'un propose un livre qu'il voit, l'autre accepte (CoupleProposals) ; retirer la marque est immédiat. */
    #[Route('/ensemble/{id}', name: '_together', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function together(int $id, Request $request): RedirectResponse
    {
        $couple = $this->couple();
        if (null === $couple || !$this->isCsrfTokenValid('couple', $request->request->getString('_csrf_token'))) {
            return $this->redirectToRoute('app_couple_library');
        }
        $book = $this->em->find(Book::class, $id);
        if (null === $book || !$this->library->canSee($couple, $this->me(), $book)) {
            throw $this->createNotFoundException();
        }
        $back = array_filter(['voir' => $request->request->getString('voir') ?: null]);
        if (!$request->request->has('retirer')) {
            // Ajouter se propose au conjoint, qui accepte ou décline (10/12/2026)
            try {
                $proposal = $this->proposals->propose($couple, $this->me(), \App\Couple\Entity\CoupleProposal::BOOK, (string) $book->getId());
                $this->addFlash('success', strtr(\App\Couple\Entity\CoupleProposal::ACCEPTED === $proposal->getStatus()
                    ? $this->siteTexts->get('couple.bibliotheque.ensemble_accord', '« {titre} » est à lire ensemble : vous l\'aviez proposé tous les deux.')
                    : $this->siteTexts->get('couple.bibliotheque.ensemble_propose', 'Proposition envoyée : « {titre} » sera à lire ensemble quand {prenom} l\'aura acceptée.'),
                    ['{titre}' => $book->getTitle(), '{prenom}' => $couple->partnerOf($this->me())?->getDisplayName() ?? '']));
            } catch (\InvalidArgumentException|\DomainException $e) {
                $this->addFlash('error', $e->getMessage());
            }

            return $this->redirectToRoute('app_couple_library', $back);
        }
        // Retirer reste un seul clic : ne plus lire ensemble ne demande pas d'accord.
        // Le même livre peut être chez les deux : la marque suit le livre, pas l'exemplaire
        foreach ($this->library->copiesOf($couple, $this->me(), $book) as $copy) {
            $copy->setTogether(false);
        }
        $this->em->flush();
        $this->addFlash('success', strtr($this->siteTexts->get('couple.bibliotheque.ensemble_retire', '« {titre} » n\'est plus à lire ensemble.'), ['{titre}' => $book->getTitle()]));

        return $this->redirectToRoute('app_couple_library', $back);
    }

    private function couple(): ?Couple
    {
        $couple = $this->couples->coupleOf($this->me());

        return null !== $couple && $this->couples->canUse($couple) ? $couple : null;
    }

    private function me(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
