<?php

namespace App\Organisation\Twig;

use App\Organisation\Entity\Membership;
use App\Organisation\Service\OrganisationNavigation;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** `organisation_rooms(me)` : les pièces de l'espace organisation et ce qui y attend (voir `OrganisationNavigation`). */
final class OrganisationNavigationExtension extends AbstractExtension
{
    public function __construct(private readonly OrganisationNavigation $navigation)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('organisation_rooms', fn (Membership $me) => $this->navigation->rooms($me))];
    }
}
