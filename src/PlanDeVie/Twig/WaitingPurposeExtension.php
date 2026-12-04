<?php

namespace App\PlanDeVie\Twig;

use App\PlanDeVie\Service\WaitingPurpose;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** `but_attente_phrase()` : la phrase proposée ; `but_attente(texte)` : ce But est-il un but d'attente ? */
final class WaitingPurposeExtension extends AbstractExtension
{
    public function __construct(private readonly WaitingPurpose $waiting)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('but_attente_phrase', $this->waiting->phrase(...)),
            new TwigFunction('but_attente', $this->waiting->isWaiting(...)),
        ];
    }
}
