<?php

namespace App\Dashboard\Twig;

use App\Compte\Entity\User;
use App\Dashboard\Service\DashboardData;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * « Commencer ici » (09/12/2026) : tant que « Vos premiers pas » ne sont pas finis, le premier pas non fait, pour le
 * montrer en tête de l'accueil et dans le menu. Un nouveau membre se disait perdu jusqu'à la lettre du fondateur, qui
 * lui indiquait par quoi commencer. null quand les premiers pas sont faits (le lien disparaît alors).
 */
final class StartHereExtension extends AbstractExtension implements ResetInterface
{
    /** @var array<int, array{label: string, url: string, position: int, total: int}|false> */
    private array $memoByUser = [];

    public function __construct(private readonly Security $security, private readonly DashboardData $dashboard)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('start_here', $this->startHere(...))];
    }

    /** @return array{label: string, url: string, position: int, total: int}|null */
    public function startHere(): ?array
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || !$user->isVerified() || null === $user->getId()) {
            return null;
        }
        $uid = $user->getId();
        if (!\array_key_exists($uid, $this->memoByUser)) {
            $this->memoByUser[$uid] = false;
            $steps = $this->dashboard->nextSteps($user, $user->getHabits()->toArray());
            foreach ($steps as $i => $s) {
                if (!$s['done']) {
                    $this->memoByUser[$uid] = ['label' => $s['label'], 'url' => $s['url'], 'position' => $i + 1, 'total' => \count($steps)];
                    break;
                }
            }
        }

        return $this->memoByUser[$uid] ?: null;
    }

    public function reset(): void
    {
        $this->memoByUser = [];
    }
}
