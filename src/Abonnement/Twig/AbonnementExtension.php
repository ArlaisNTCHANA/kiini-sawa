<?php

namespace App\Abonnement\Twig;

use App\Abonnement\Service\Entitlements;
use App\Abonnement\Service\SubscriptionManager;
use App\Compte\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Dans les gabarits :
 * - {{ is_pro() }}, {{ can('map') }}, {{ pro_until() }} : droits de l'utilisateur connecté ;
 * - {{ montant|money('XAF') }} : « 25 000 FCFA » ou « 79,99 € ».
 */
final class AbonnementExtension extends AbstractExtension implements ResetInterface
{
    /** @var array<int, bool> */
    private array $isProMemo = [];
    /** @var array<int, bool> */
    private array $isTrialingMemo = [];
    /** @var array<int, \DateTimeInterface|false> */
    private array $proUntilMemo = [];

    public function __construct(private readonly Entitlements $entitlements, private readonly Security $security)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('is_pro', function (): bool {
                $u = $this->user();
                if (null === $u || null === $u->getId()) {
                    return false;
                }

                return $this->isProMemo[$u->getId()] ??= $this->entitlements->isPro($u);
            }),
            new TwigFunction('can', fn (string $feature): bool => $this->entitlements->can($this->user(), $feature)),
            new TwigFunction('can_take_test', fn (string $slug): bool => $this->entitlements->canTakeTest($this->user(), $slug)),
            new TwigFunction('free_tests', fn (): array => $this->entitlements->freeTests()),
            new TwigFunction('is_trialing', function (): bool {
                $u = $this->user();
                if (null === $u || null === $u->getId()) {
                    return false;
                }

                return $this->isTrialingMemo[$u->getId()] ??= $this->entitlements->isTrialing($u);
            }),
            new TwigFunction('pro_until', function (): ?\DateTimeInterface {
                $u = $this->user();
                if (null === $u || null === $u->getId()) {
                    return null;
                }
                if (!\array_key_exists($u->getId(), $this->proUntilMemo)) {
                    $this->proUntilMemo[$u->getId()] = $this->entitlements->proUntil($u) ?? false;
                }

                return $this->proUntilMemo[$u->getId()] ?: null;
            }),
        ];
    }

    public function getFilters(): array
    {
        return [new TwigFilter('money', fn (float|int|null $amount, string $currency): string => SubscriptionManager::formatAmount((float) $amount, $currency))];
    }

    public function reset(): void
    {
        $this->isProMemo = [];
        $this->isTrialingMemo = [];
        $this->proUntilMemo = [];
    }

    private function user(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }
}
