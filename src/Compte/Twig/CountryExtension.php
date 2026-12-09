<?php

namespace App\Compte\Twig;

use App\Compte\Service\CountryList;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** `country_choices()` : pays fréquents puis tous les pays (voir `CountryList`). */
final class CountryExtension extends AbstractExtension
{
    public function __construct(private readonly CountryList $countries)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('country_choices', fn () => ['frequent' => $this->countries->frequent(), 'all' => $this->countries->all()])];
    }
}
