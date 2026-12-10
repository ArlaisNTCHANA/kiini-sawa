<?php

namespace App\Compte\Security;

use App\Compte\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * « Repartir en paix » (10/12/2026) : quand un membre revient après au moins ABSENCE_DAYS jours, on le note dans la
 * session ; l'accueil affiche alors une fois un mot de bienvenue sans reproche (DashboardController, clé SESSION_KEY).
 * Il faut le relever avant LastActivitySubscriber, qui met à jour la dernière visite à la fin de la première requête :
 * à la connexion (LoginSuccessEvent), ou à la première page si la session est restée ouverte.
 */
final class WelcomeBackSubscriber implements EventSubscriberInterface
{
    public const ABSENCE_DAYS = 7;
    public const SESSION_KEY = 'ks_retour';

    public function __construct(private readonly Security $security, private readonly ?\App\Media\Service\UsageReport $usage = null)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'onLogin',
            KernelEvents::REQUEST => ['onKernelRequest', 2], // après le pare-feu (8) et la vérification de l'email (4)
        ];
    }

    public function onLogin(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof User) {
            $this->remember($user, $event->getRequest());
        }
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $user = $this->security->getUser();
        if ($event->isMainRequest() && $user instanceof User) {
            $this->remember($user, $event->getRequest());
        }
    }

    private function remember(User $user, Request $request): void
    {
        $last = $user->getLastActiveAt();
        if (null === $last || !$request->hasSession() || $last > new \DateTimeImmutable('-'.self::ABSENCE_DAYS.' days')) {
            return;
        }
        $session = $request->getSession();
        $since = $last->format('Y-m-d H:i:s');
        // Une seule fois par absence (la connexion et la première page peuvent toutes deux la voir)
        if ($session->get(self::SESSION_KEY.'_depuis') === $since) {
            return;
        }
        $session->set(self::SESSION_KEY.'_depuis', $since);
        $session->set(self::SESSION_KEY, (int) $last->diff(new \DateTimeImmutable())->days);
        $this->usage?->countSignal('retour'); // chiffres du lundi : un total, sans savoir qui
    }
}
