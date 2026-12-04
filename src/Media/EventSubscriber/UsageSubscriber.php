<?php

namespace App\Media\EventSubscriber;

use App\Compte\Entity\User;
use App\Media\Service\UsageReport;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Admin › Utilisation : ajoute 1 au total du jour de la rubrique ouverte par un membre (jamais qui), après l'envoi de
 * la page. Les administrateurs ne sont pas comptés. Une erreur de comptage ne gêne jamais le membre.
 */
final class UsageSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly Security $security, private readonly UsageReport $usage, private readonly LoggerInterface $logger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'onTerminate'];
    }

    public function onTerminate(TerminateEvent $event): void
    {
        $user = $this->security->getUser();
        if (!$event->isMainRequest() || !$user instanceof User || \in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            return;
        }
        try {
            $this->usage->countPage($event->getRequest(), $event->getResponse());
        } catch (\Throwable $e) {
            $this->logger->warning('Utilisation non comptée', ['exception' => $e]);
        }
    }
}
