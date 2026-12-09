<?php

namespace App\Notification\Service;

use App\Notification\Enum\NotificationType;

/**
 * Règles de chaque e-mail de l'application, pour Admin › Réglages › Les e-mails (28/11/2026) : ce que l'administrateur
 * peut couper, réécrire ou régler. Les clés sont celles de l'aperçu (EmailCatalog).
 *
 * - `locked` : toujours envoyé (raison affichée). Indispensable pour se connecter, payer, ou envoyé à la demande du membre.
 * - `editable` : l'objet et le texte peuvent être réécrits. Pas pour les e-mails construits à la volée (séance du jour,
 *   défi, demande d'encouragement…), dont le contenu change à chaque envoi.
 * - `fields` : champs à insérer dans l'objet et le texte, {libellé} => variable du gabarit.
 * - `required` : champs sans lesquels l'e-mail ne sert plus à rien (le code, le lien de réinitialisation).
 * - `button` : variable qui porte l'adresse du bouton.
 * - `params` : délais réglables (nom => [libellé, valeur d'origine, minimum, maximum]) ; `when` les cite entre accolades.
 * - `automatic` : e-mail que personne n'a demandé ce jour-là (accueil, rappels) : compté dans la limite par jour.
 */
final class EmailRules
{
    public const LOCK_ACCOUNT = 'Indispensable pour se connecter ou gérer son compte : toujours envoyé.';
    public const LOCK_PAYMENT = 'Il confirme un paiement ou une commande : toujours envoyé.';
    public const LOCK_REQUESTED = 'Envoyé parce qu\'un membre vient de le demander : toujours envoyé.';
    public const LOCK_YOU = 'C\'est vous qui décidez de chaque envoi (Admin › Écrire aux membres).';

    private const NAME = ['prénom' => 'name'];
    private const LINK = ['lien' => 'actionUrl'];
    private const NOTICE = ['prénom' => 'name', 'titre' => 'title', 'message' => 'message', 'lien' => 'actionUrl'];

    /** @return array<string, array{locked?: string, editable?: bool, fields?: array<string, string>, required?: list<string>, button?: string, params?: array<string, array{0: string, 1: int, 2: int, 3: int}>, when?: string, automatic?: bool, sameAs?: string}> */
    public static function all(): array
    {
        return [
            // Le compte
            'code' => ['locked' => self::LOCK_ACCOUNT, 'editable' => true, 'fields' => self::NAME + ['code' => 'code'], 'required' => ['code']],
            'reset' => ['locked' => self::LOCK_ACCOUNT, 'editable' => true, 'fields' => self::NAME + ['lien' => 'url'], 'required' => ['lien'], 'button' => 'url'],
            'already' => ['locked' => self::LOCK_ACCOUNT, 'editable' => true, 'fields' => self::NAME + ['lien de connexion' => 'loginUrl', 'lien mot de passe oublié' => 'resetUrl'], 'button' => 'loginUrl'],
            'deleted' => ['locked' => self::LOCK_ACCOUNT, 'editable' => true, 'fields' => self::NAME],
            'admin_code' => ['locked' => self::LOCK_ACCOUNT, 'editable' => true, 'fields' => self::NAME + ['code' => 'code'], 'required' => ['code']],

            // Les deux premières semaines
            'j0' => ['editable' => true, 'fields' => self::NAME + self::LINK, 'button' => 'actionUrl', 'automatic' => true],
            'j1' => ['editable' => true, 'fields' => self::NAME + self::LINK, 'button' => 'actionUrl', 'automatic' => true,
                'params' => ['jour' => ['Jour d\'envoi après l\'inscription', 1, 1, 30]], 'when' => 'Le jour {jour} après l\'inscription, si la vision n\'est pas encore écrite.'],
            'j3r' => ['editable' => true, 'fields' => self::NAME + self::LINK, 'button' => 'actionUrl', 'automatic' => true,
                'params' => ['jour' => ['Jour d\'envoi après l\'inscription', 3, 1, 30]], 'when' => 'Le jour {jour} après l\'inscription, si aucun rituel.'],
            'j3t' => ['editable' => true, 'fields' => self::NAME + self::LINK, 'button' => 'actionUrl', 'automatic' => true, 'sameAs' => 'j3r',
                'when' => 'Le jour {jour} après l\'inscription, s\'il a déjà un rituel mais aucun test (même jour que « Un premier rituel »).'],
            'j7' => ['editable' => true, 'fields' => self::NAME + self::LINK, 'button' => 'actionUrl', 'automatic' => true,
                'params' => ['jour' => ['Jour d\'envoi après l\'inscription', 7, 1, 30]], 'when' => 'Le jour {jour} après l\'inscription.'],
            'j9' => ['editable' => true, 'fields' => self::NAME + self::LINK, 'button' => 'actionUrl', 'automatic' => true,
                'params' => ['jour' => ['Jour d\'envoi après l\'inscription', 9, 1, 13]], 'when' => 'Le jour {jour} après l\'inscription, pendant l\'essai PRO.'],

            // Rappels
            'weekly' => ['editable' => true, 'fields' => self::NOTICE, 'button' => 'actionUrl', 'automatic' => true],
            'monthly' => ['editable' => true, 'fields' => self::NOTICE, 'button' => 'actionUrl', 'automatic' => true],
            'habits' => ['editable' => true, 'fields' => self::NOTICE, 'button' => 'actionUrl', 'automatic' => true,
                'params' => ['jours' => ['Jours sans rituel coché', 3, 2, 30]], 'when' => 'Après {jours} jours sans rituel coché (au plus une fois par semaine).'],
            'deadline' => ['editable' => true, 'fields' => self::NOTICE, 'required' => ['titre'], 'button' => 'actionUrl', 'automatic' => true,
                'params' => ['jours' => ['Jours avant l\'échéance', 7, 1, 60]], 'when' => '{jours} jours avant la date d\'un objectif.'],
            'partner_inactive' => ['editable' => true, 'fields' => self::NOTICE, 'button' => 'actionUrl', 'automatic' => true,
                'params' => ['jours' => ['Jours sans visite du proche', 7, 3, 60]], 'when' => 'Quand un Partenaire de Redevabilité n\'est pas venu depuis {jours} jours (au plus une fois par semaine).'],
            'test_followup' => ['editable' => true, 'fields' => self::NOTICE, 'button' => 'actionUrl', 'automatic' => true],
            'tip' => ['automatic' => true, 'params' => ['intervalle' => ['Jours entre deux messages, au moins', 14, 7, 90]],
                'when' => 'Au plus tous les {intervalle} jours : une fonction pas encore utilisée.'],

            // L'Académie (rythme choisi par le membre)
            'seance' => [],
            'lecon' => [],
            'pause' => ['editable' => true, 'fields' => self::NAME + ['parcours' => 'course.title', 'lien' => 'actionUrl'], 'button' => 'actionUrl'],

            // Abonnement et paiements
            'trial' => ['editable' => true, 'fields' => self::NOTICE, 'button' => 'actionUrl', 'automatic' => true,
                'params' => ['jours' => ['Jours avant la fin de l\'essai', 3, 1, 13]], 'when' => '{jours} jours avant la fin de l\'essai PRO.'],
            'trial_ended' => ['editable' => true, 'fields' => self::NOTICE, 'button' => 'actionUrl', 'automatic' => true,
                'params' => ['jours' => ['Jours après la fin de l\'essai', 1, 0, 30]], 'when' => '{jours} jour(s) après la fin de l\'essai PRO, s\'il n\'a pas pris d\'abonnement.'],
            'ending' => ['editable' => true, 'fields' => self::NOTICE, 'button' => 'actionUrl', 'automatic' => true,
                'params' => ['jours' => ['Jours avant la fin de l\'abonnement', 7, 1, 30]], 'when' => '{jours} jours avant la fin d\'un abonnement PRO.'],
            'paid' => ['locked' => self::LOCK_PAYMENT, 'editable' => true, 'fields' => self::NOTICE, 'required' => ['message'], 'button' => 'actionUrl'],
            'rejected' => ['locked' => self::LOCK_PAYMENT, 'editable' => true, 'fields' => self::NOTICE, 'required' => ['message'], 'button' => 'actionUrl'],
            'refunded' => ['locked' => self::LOCK_PAYMENT, 'editable' => true, 'fields' => self::NOTICE, 'required' => ['message'], 'button' => 'actionUrl'],
            'admin_payment' => ['locked' => self::LOCK_PAYMENT],
            'referral' => ['editable' => true, 'fields' => self::NOTICE, 'button' => 'actionUrl'],

            // Proches
            'partner_invite' => ['locked' => self::LOCK_REQUESTED],
            'partner_nudge' => ['locked' => self::LOCK_REQUESTED],
            'partner_copy' => ['locked' => self::LOCK_REQUESTED],
            'partner_book' => ['locked' => self::LOCK_REQUESTED],
            'partner_share_invite' => ['locked' => self::LOCK_REQUESTED],
            'couple' => ['locked' => self::LOCK_REQUESTED],
            'organisation' => ['locked' => self::LOCK_REQUESTED],
            'social' => ['editable' => true, 'fields' => self::NOTICE, 'required' => ['message'], 'button' => 'actionUrl'],
            'accountability' => ['editable' => true, 'fields' => self::NOTICE, 'required' => ['message'], 'button' => 'actionUrl'],
            'couple_activity' => ['editable' => true, 'fields' => self::NOTICE, 'required' => ['message'], 'button' => 'actionUrl'],
            'feedback' => ['editable' => true, 'fields' => self::NOTICE, 'required' => ['message'], 'button' => 'actionUrl'],

            // Défis, anniversaire, annonces
            'challenge_welcome' => ['locked' => self::LOCK_REQUESTED],
            'challenge_day' => [],
            'birthday' => ['editable' => true, 'fields' => self::NAME + ['lien' => 'actionUrl'], 'button' => 'actionUrl', 'automatic' => true],
            'announcement' => ['locked' => self::LOCK_YOU],
            'plan_copy' => ['locked' => self::LOCK_REQUESTED],
        ];
    }

    /** @return array{locked?: string, editable?: bool, fields?: array<string, string>, required?: list<string>, button?: string, params?: array<string, array{0: string, 1: int, 2: int, 3: int}>, when?: string, automatic?: bool, sameAs?: string} */
    public static function get(string $key): array
    {
        if (str_starts_with($key, 'auto_')) {
            return ['automatic' => true];
        }

        return self::all()[$key] ?? ['locked' => self::LOCK_REQUESTED];
    }

    public static function isLocked(string $key): bool
    {
        return isset(self::get($key)['locked']);
    }

    /** Gabarit propre à un seul e-mail => clé. */
    private const TEMPLATES = [
        'compte/email/code.html.twig' => 'code',
        'compte/email/reset_password.html.twig' => 'reset',
        'compte/email/already_registered.html.twig' => 'already',
        'compte/email/account_deleted.html.twig' => 'deleted',
        'compte/email/admin_login_code.html.twig' => 'admin_code',
        'notification/email/onboarding/j0_bienvenue.html.twig' => 'j0',
        'notification/email/onboarding/j1_vision.html.twig' => 'j1',
        'notification/email/onboarding/j3_rituel.html.twig' => 'j3r',
        'notification/email/onboarding/j3_test.html.twig' => 'j3t',
        'notification/email/onboarding/j7_revue.html.twig' => 'j7',
        'notification/email/onboarding/j9_pro.html.twig' => 'j9',
        'notification/email/tip.html.twig' => 'tip',
        'academie/email/seance.html.twig' => 'seance',
        'academie/email/lecon.html.twig' => 'lecon',
        'academie/email/pause.html.twig' => 'pause',
        'social/accountability/email/invitation.html.twig' => 'partner_invite',
        'social/accountability/email/nudge.html.twig' => 'partner_nudge',
        'social/accountability/email/nudge_copy.html.twig' => 'partner_copy',
        'livres/email/news.html.twig' => 'partner_book',
        'social/email/connection_invitation.html.twig' => 'partner_share_invite',
        'couple/email/invitation.html.twig' => 'couple',
        'organisation/email/invitation.html.twig' => 'organisation',
        'defis/email/welcome.html.twig' => 'challenge_welcome',
        'defis/email/day.html.twig' => 'challenge_day',
        'notification/email/birthday.html.twig' => 'birthday',
        'notification/email/announcement.html.twig' => 'announcement',
    ];

    /** Clé d'un e-mail d'après son gabarit (null : gabarit commun des notifications, ou inconnu). */
    public static function keyForTemplate(?string $template): ?string
    {
        return null === $template ? null : (self::TEMPLATES[$template] ?? null);
    }

    /** Clé d'un e-mail envoyé avec une notification. */
    public static function keyForNotification(NotificationType $type, ?string $template, ?string $notificationKey): ?string
    {
        if (null !== ($k = self::keyForTemplate($template))) {
            return $k;
        }
        if (null !== $notificationKey && str_starts_with($notificationKey, 'auto-')) {
            return 'auto_'.(int) substr($notificationKey, 5);
        }
        // Lettre d'Arlais (clé « lettre-<id>-… ») : même e-mail automatique, compté et visible dans les envois (04/12/2026)
        if (null !== $notificationKey && str_starts_with($notificationKey, 'lettre-')) {
            return 'auto_'.(int) substr($notificationKey, 7);
        }

        // Essai terminé (08/12/2026) : même type que « fin de l'essai dans 3 jours », e-mail distinct
        if (NotificationType::TRIAL_ENDING === $type && null !== $notificationKey && str_starts_with($notificationKey, 'essai-termine')) {
            return 'trial_ended';
        }

        return match ($type) {
            NotificationType::WEEKLY_REVIEW_REMINDER => 'weekly',
            NotificationType::MONTHLY_REVIEW_REMINDER => 'monthly',
            NotificationType::HABIT_REMINDER => 'habits',
            NotificationType::GOAL_DEADLINE => null !== $notificationKey && str_starts_with($notificationKey, 'test-action-') ? 'test_followup' : 'deadline',
            NotificationType::PARTNER_INACTIVE => 'partner_inactive',
            NotificationType::TRIAL_ENDING => 'trial',
            NotificationType::SUBSCRIPTION_ENDING => 'ending',
            NotificationType::PAYMENT_VALIDATED => 'paid',
            NotificationType::PAYMENT_REJECTED => 'rejected',
            NotificationType::PAYMENT_REFUNDED => 'refunded',
            NotificationType::PAYMENT_DECLARED => 'admin_payment',
            NotificationType::REFERRAL_REWARD => 'referral',
            NotificationType::CONNECTION_REQUEST, NotificationType::CONNECTION_ACCEPTED, NotificationType::CHALLENGE_INVITE, NotificationType::CHALLENGE_ACCEPTED => 'social',
            NotificationType::ACCOUNTABILITY => 'accountability',
            NotificationType::COUPLE_SANCTUARY => 'couple_activity',
            NotificationType::FEEDBACK_RECEIVED, NotificationType::SUGGESTION_RECEIVED, NotificationType::COMMENT_RECEIVED => 'feedback',
            NotificationType::BIRTHDAY => 'birthday',
            NotificationType::ANNOUNCEMENT => 'announcement',
            NotificationType::TIP => 'tip',
            NotificationType::CHALLENGE_DAY => 'challenge_day',
            default => null,
        };
    }

    /** « Quand » avec les délais en vigueur. @param array<string, int> $values */
    public static function when(string $key, array $values, string $fallback): string
    {
        $when = self::get($key)['when'] ?? null;
        if (null === $when) {
            return $fallback;
        }

        return preg_replace_callback('/\{(\w+)\}/u', fn ($m) => (string) ($values[$m[1]] ?? $m[0]), $when) ?? $fallback;
    }
}
