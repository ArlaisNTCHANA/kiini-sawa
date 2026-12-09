<?php

namespace App\Social\Twig;

use App\Social\Entity\AccountabilityCommitment;
use App\Social\Service\PartnerFollowPages;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** `partner_follow_url(c)` : l'adresse de la page de suivi du Partenaire de Redevabilité (lot D0), pour les e-mails et pages. */
final class PartnerFollowExtension extends AbstractExtension
{
    public function __construct(private readonly PartnerFollowPages $pages)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('partner_follow_url', fn (AccountabilityCommitment $c): string => $this->pages->url($c)),
            // « Mes lectures » (lot D) : l'interrupteur de ce partenaire, et ce qu'il voit
            new TwigFunction('partner_shows_readings', fn (AccountabilityCommitment $c): bool => (bool) $this->pages->existing($c)?->showsReadings()),
            new TwigFunction('partner_readings', fn (AccountabilityCommitment $c): ?array => $this->pages->readings($this->pages->existing($c))),
        ];
    }
}
