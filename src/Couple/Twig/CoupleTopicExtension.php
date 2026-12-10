<?php

namespace App\Couple\Twig;

use App\Couple\Entity\Couple;
use App\Couple\Service\CoupleTopicService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** `couple_topics(couple)` : la liste « À aborder » du Salon (RFC-003, lot R2), ouverte puis déjà abordée. */
final class CoupleTopicExtension extends AbstractExtension
{
    public function __construct(private readonly CoupleTopicService $topics)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('couple_topics', fn (Couple $couple) => $this->topics->list($couple))];
    }
}
