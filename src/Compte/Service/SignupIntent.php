<?php

namespace App\Compte\Service;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Ce que la personne voulait faire en s'inscrivant (02/12/2026) : un proche qui vient de donner un feedback choisit
 * « Recevoir moi aussi le regard de mes proches » ou « Découvrir mon profil DISC ». Après la vérification de l'e-mail,
 * il arrive directement là, au lieu de l'accueil complet (raison d'être, valeurs, objectif), qui viendra ensuite.
 */
final class SignupIntent
{
    public const SESSION_KEY = 'signup_intent';

    /** intention => adresse d'arrivée */
    public const TARGETS = [
        'feedback' => '/mes-tests/feedback',
        'disc' => '/mes-tests/questionnaire/disc',
    ];

    public static function remember(SessionInterface $session, ?string $intent): void
    {
        if (null !== $intent && isset(self::TARGETS[$intent])) {
            $session->set(self::SESSION_KEY, $intent);
        }
    }

    /** L'adresse d'arrivée, une seule fois (l'intention est oubliée ensuite). */
    public static function consume(SessionInterface $session): ?string
    {
        $intent = $session->get(self::SESSION_KEY);
        $session->remove(self::SESSION_KEY);

        return \is_string($intent) ? (self::TARGETS[$intent] ?? null) : null;
    }
}
