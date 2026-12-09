<?php

namespace App\Livres\Twig;

use App\Abonnement\Service\Entitlements;
use App\Compte\Entity\User;
use App\Livres\Entity\BookAction;
use App\Livres\Repository\BookActionRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Encadré « Tirées de mes lectures » des pages des plans : les actions de « Mes livres » reliées à ce plan.
 * Rien n'est affiché sans accès à « Mes livres » (PRO) ni sans action.
 */
final class LivresExtension extends AbstractExtension
{
    public function __construct(
        private readonly Security $security,
        private readonly Entitlements $entitlements,
        private readonly BookActionRepository $actions,
        private readonly \App\Social\Service\AccountabilityService $accountability,
        private readonly \App\Livres\Service\BookCopier $copier,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('livres_plan_actions', $this->planActions(...)),
            // Livre suivi par un engagement de redevabilité (09/12/2026) : titre et avancement, jamais les notes
            new TwigFunction('commitment_book', fn (\App\Social\Entity\AccountabilityCommitment $c) => $this->accountability->book($c)),
            // « Ajouter à ma bibliothèque » (10/12/2026) : 'copy' (on peut l'ajouter), 'has' (déjà chez soi) ou null (rien à montrer)
            new TwigFunction('book_copy_state', function (\App\Livres\Entity\Book $book): ?string {
                $user = $this->security->getUser();
                if (!$user instanceof User || !$this->copier->canCopy($user, $book)) {
                    return null;
                }

                return null !== $this->copier->alreadyHas($user, $book) ? 'has' : 'copy';
            }),
            new TwigFunction('livres_inspired_by', static fn (BookAction $a) => \App\Livres\Service\Library::inspiredBy($a)),
        ];
    }

    /** @return list<BookAction> */
    public function planActions(string $plan): array
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || !$this->entitlements->can($user, 'livres')) {
            return [];
        }

        return $this->actions->forPlan($user, $plan);
    }
}
