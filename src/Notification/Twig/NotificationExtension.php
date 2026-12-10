<?php

namespace App\Notification\Twig;

use App\Compte\Entity\User;
use App\Notification\Repository\NotificationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Service\ResetInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** {{ unread_notifications() }} : nombre de notifications non lues (pastille de la cloche). */
final class NotificationExtension extends AbstractExtension implements ResetInterface
{
    /** @var array<int, int> */
    private array $unreadByUser = [];

    public function __construct(private readonly NotificationRepository $notifications, private readonly Security $security, private readonly \App\Notification\Service\PushSender $push)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('unread_notifications', function (): int {
                $user = $this->security->getUser();
                if (!$user instanceof User || null === $user->getId()) {
                    return 0;
                }

                return $this->unreadByUser[$user->getId()] ??= $this->notifications->countUnread($user);
            }),
            // Clé publique des notifications sur le téléphone (null si non configurées)
            new TwigFunction('push_public_key', fn (): ?string => $this->push->publicKey()),
        ];
    }

    public function reset(): void
    {
        $this->unreadByUser = [];
    }
}
