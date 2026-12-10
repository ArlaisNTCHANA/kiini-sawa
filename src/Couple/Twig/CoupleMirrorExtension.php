<?php

namespace App\Couple\Twig;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Service\PartnerViewService;
use App\Personnalite\Psychometrie\AssessmentService;
use App\Personnalite\Psychometrie\IpipItemBank;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `couple_mirror(couple)` : le rapport croisé du regard (RFC-003, lot R2) pour le membre connecté.
 * Mon autoportrait est toujours le mien ; celui de l'autre seulement s'il partage ses tests (Couple::sharesTests).
 */
final class CoupleMirrorExtension extends AbstractExtension
{
    public function __construct(
        private readonly PartnerViewService $views,
        private readonly AssessmentService $assessments,
        private readonly Security $security,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('couple_mirror', $this->mirror(...))];
    }

    public function mirror(Couple $couple): ?array
    {
        $me = $this->security->getUser();
        $partner = $me instanceof User ? $couple->partnerOf($me) : null;
        if (null === $partner) {
            return null;
        }
        $domains = static fn (?array $profile) => $profile && \count($profile['domains']) === 5
            ? array_map(static fn (array $d) => $d['score'], $profile['domains']) : null;

        return $this->views->mirror(
            $couple,
            $me,
            $domains($this->assessments->currentProfile($me)),
            $couple->sharesTests($partner) ? $domains($this->assessments->currentProfile($partner)) : null,
        ) + ['labels' => IpipItemBank::DOMAINS];
    }
}
