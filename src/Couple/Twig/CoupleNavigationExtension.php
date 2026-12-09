<?php

namespace App\Couple\Twig;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Service\CoupleNavigation;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** `couple_nav_hints(couple)` : indications du menu de l'espace couple pour le membre connecté (voir `CoupleNavigation`). */
final class CoupleNavigationExtension extends AbstractExtension
{
    public function __construct(private readonly CoupleNavigation $navigation, private readonly Security $security)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('couple_nav_hints', $this->hints(...))];
    }

    public function hints(Couple $couple): array
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->navigation->hints($couple, $user) : [];
    }
}
