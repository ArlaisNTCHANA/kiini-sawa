<?php

namespace App\Compte\Security;

use App\Compte\Entity\User;
use App\Media\Service\UsageReport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Enregistre la dernière activité de l'utilisateur (au plus une écriture par heure),
 * après l'envoi de la réponse. Sert aux rappels « partenaire inactif ».
 * À la première visite du jour d'un membre (hors administrateurs), ajoute 1 au total « membres venus » du jour
 * (Admin › Utilisation, 04/12/2026), sans garder qui.
 */
final class LastActivitySubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly Security $security, private readonly EntityManagerInterface $em, private readonly UsageReport $usage)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'onTerminate'];
    }

    public function onTerminate(TerminateEvent $event): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || !$event->isMainRequest() || $event->getResponse()->isServerError()) {
            return;
        }
        $last = $user->getLastActiveAt();
        $firstToday = null === $last || $last < new \DateTimeImmutable('today');
        if (!$firstToday && $last > new \DateTimeImmutable('-1 hour')) {
            return;
        }
        $this->em->getConnection()->update('`user`', ['last_active_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')], ['id' => $user->getId()]);
        if ($firstToday && !\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            try {
                $this->usage->countActiveMember();
            } catch (\Throwable) {
                // Le total du jour ne doit jamais gêner le membre
            }
        }
    }
}
