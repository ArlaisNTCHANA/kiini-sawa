<?php

namespace App\Notification\Service;

use App\Abonnement\Service\Entitlements;
use App\Compte\Entity\User;
use App\Notification\Entity\EmailAutomation;
use App\Notification\Enum\NotificationType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * E-mails automatiques créés par l'administrateur (Admin › Réglages › Les e-mails, 28/11/2026), envoyés par la tournée
 * quotidienne (app:reminders:send).
 *
 * Qui le reçoit : les membres dont le déclencheur (inscription, dernière visite, passage en PRO, fin d'essai, parcours
 * terminé) + le nombre de jours tombe entre l'activation et aujourd'hui. Jamais rétroactif : activer un e-mail
 * « 3 jours après l'inscription » ne l'envoie pas aux anciens inscrits. Une seule fois par personne (une fois par période
 * d'absence pour « sans visite »), grâce à la clé « auto-<id>-… » du Notifier. Jamais aux administrateurs, aux adresses
 * non vérifiées, ni à qui a coupé « Les annonces de l'équipe ».
 */
final class AutomationSender
{
    /** Au plus autant d'e-mails par e-mail automatique et par tournée (quota du fournisseur d'e-mails). */
    public const PER_RUN = 300;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
        private readonly Notifier $notifier,
        private readonly Entitlements $entitlements,
        private readonly UrlGeneratorInterface $urls,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%app.founder_from%')] private readonly string $founderFrom = 'Arlais NTCHANA <contact@kiinisawa.com>',
    ) {
    }

    /** Lettres du fondateur : au plus une par personne sur cette durée (les autres attendent leur tour). */
    public const FOUNDER_GAP_DAYS = 7;

    /**
     * Lettres du fondateur : après ce nombre de jours sans visite, plus aucune (la lettre « 45 jours sans visite »
     * promet « Je ne vous écrirai plus »), sauf les lettres d'absence elles-mêmes. Elles reprennent si la personne revient.
     */
    public const FOUNDER_SILENCE_DAYS = 45;

    /** « Parcours de 90 jours terminé » : pas avant ce nombre de jours depuis le début du parcours. */
    public const JOURNEY_DAYS = 90;

    /** @return array<int, int> envois par e-mail automatique */
    public function sendAll(\DateTimeImmutable $today): array
    {
        $sent = [];
        foreach ($this->em->getRepository(EmailAutomation::class)->findBy(['enabled' => true], ['id' => 'ASC']) as $automation) {
            $n = 0;
            foreach ($this->due($automation, $today) as [$userId, $suffix]) {
                if ($n >= self::PER_RUN) {
                    break;
                }
                $key = $this->key($automation, $suffix);
                // Une lettre d'Arlais par semaine au plus : celle-ci attend (elle reste due les jours suivants)
                if ($automation->isFounderLetter() && $this->recentFounderLetter($userId, $key, $today)) {
                    continue;
                }
                $user = $this->em->find(User::class, $userId);
                if (null !== $user && $this->send($automation, $user, $key)) {
                    ++$n;
                }
            }
            $sent[(int) $automation->getId()] = $n;
        }

        return $sent;
    }

    /** Envoie à un membre (false : déjà reçu, préférences, public). */
    public function send(EmailAutomation $automation, User $user, string $key): bool
    {
        if (!$this->matches($automation, $user) || self::isDraft($automation)) {
            return false;
        }
        $context = $this->context($automation, $user);

        return $this->notifier->notify($user, NotificationType::AUTOMATED, EmailText::subject($automation->getKey(), $automation->getSubject(), $context),
            $automation->getName(), $automation->getButtonPath(), $key, ['template' => EmailText::TEMPLATE, 'context' => $this->templateContext($automation, $context)]
            + ($automation->isFounderLetter() ? ['from' => $this->founderFrom] : []));
    }

    /** Un passage « [À ÉCRIRE… » reste dans l'objet ou le texte : la lettre ne part jamais, même activée (04/12/2026). */
    public static function isDraft(EmailAutomation $automation): bool
    {
        return str_contains($automation->getSubject().' '.$automation->getBody(), '[À ÉCRIRE');
    }

    /** Clé anti-doublon : « auto-<id>-… » ; « lettre-<id>-… » pour une lettre du fondateur (repérée par la règle d'une par semaine). */
    public function key(EmailAutomation $automation, string $suffix): string
    {
        return ($automation->isFounderLetter() ? 'lettre-' : 'auto-').$automation->getId().'-'.$suffix;
    }

    private function recentFounderLetter(int $userId, string $key, \DateTimeImmutable $today): bool
    {
        return (bool) $this->db->fetchOne(
            "SELECT 1 FROM notification WHERE user_id = :u AND metadata LIKE 'lettre-%' AND metadata <> :k AND created_at >= :since LIMIT 1",
            ['u' => $userId, 'k' => $key, 'since' => $today->setTime(0, 0)->modify('-'.(self::FOUNDER_GAP_DAYS - 1).' days')->format('Y-m-d H:i:s')],
        );
    }

    /**
     * Membres concernés : déclencheur + N jours entre `$from` (par défaut : l'activation) et aujourd'hui.
     *
     * @return list<array{0: int, 1: string}> [identifiant, suffixe de la clé anti-doublon]
     */
    public function due(EmailAutomation $automation, \DateTimeImmutable $today, ?\DateTimeImmutable $from = null): array
    {
        $from ??= $automation->getActivatedAt();
        if (null === $from) {
            return [];
        }
        $days = max(0, $automation->getDays());
        // Le déclencheur doit être survenu entre (début - N jours) et (aujourd'hui - N jours)
        $low = $from->setTime(0, 0)->modify('-'.$days.' days')->format('Y-m-d H:i:s');
        $high = $today->setTime(0, 0)->modify('+1 day -'.$days.' days')->format('Y-m-d H:i:s');
        $p = ['low' => $low, 'high' => $high];
        $base = 'u.is_verified = 1 AND u.roles NOT LIKE \'%ROLE_ADMIN%\'';

        $rows = match ($automation->getTrigger()) {
            'SIGNUP' => $this->db->fetchAllNumeric("SELECT u.id, 'x' FROM `user` u WHERE $base AND u.created_at >= :low AND u.created_at < :high", $p),
            'INACTIVE' => $this->db->fetchAllNumeric("SELECT u.id, DATE_FORMAT(COALESCE(u.last_active_at, u.created_at), '%Y%m%d') FROM `user` u WHERE $base AND COALESCE(u.last_active_at, u.created_at) >= :low AND COALESCE(u.last_active_at, u.created_at) < :high", $p),
            'PRO_START' => $this->db->fetchAllNumeric("SELECT u.id, DATE_FORMAT(s.current_period_start, '%Y%m%d') FROM `user` u JOIN subscription s ON s.user_id = u.id WHERE $base AND s.tier <> 'FREE' AND s.status <> 'TRIAL' AND s.current_period_start >= :low AND s.current_period_start < :high", $p),
            'TRIAL_END' => $this->db->fetchAllNumeric("SELECT u.id, 'x' FROM `user` u JOIN subscription s ON s.user_id = u.id WHERE $base AND s.trial_end_at >= :low AND s.trial_end_at < :high", $p),
            'COURSE_DONE' => $this->db->fetchAllNumeric("SELECT u.id, e.id FROM `user` u JOIN academy_enrollment e ON e.user_id = u.id WHERE $base AND e.completed_at >= :low AND e.completed_at < :high", $p),
            // Lettres du fondateur (02/12/2026)
            'FOUNDATIONS' => $this->db->fetchAllNumeric("SELECT u.id, 'x' FROM `user` u WHERE $base AND u.foundations_at >= :low AND u.foundations_at < :high", $p),
            // 13 semaines cochées ET 90 jours réels depuis le début : cocher tout le premier jour ne vaut pas un « bravo »
            'JOURNEY_DONE' => $this->db->fetchAllNumeric("SELECT u.id, 'x' FROM `user` u JOIN journey_progress j ON j.user_id = u.id WHERE $base AND j.finished_at IS NOT NULL AND GREATEST(j.finished_at, DATE_ADD(j.started_at, INTERVAL ".self::JOURNEY_DAYS." DAY)) >= :low AND GREATEST(j.finished_at, DATE_ADD(j.started_at, INTERVAL ".self::JOURNEY_DAYS." DAY)) < :high", $p),
            'READING_PLAN_DONE' => $this->db->fetchAllNumeric("SELECT u.id, r.id FROM `user` u JOIN bible_reading_plan r ON r.user_id = u.id WHERE $base AND r.finished_at >= :low AND r.finished_at < :high", $p),
            // 30e jour (distinct) avec au moins un rituel coché
            'RITUALS_30' => $this->db->fetchAllNumeric("SELECT u.id, 'x' FROM `user` u JOIN (SELECT d.user_id, d.day FROM (SELECT x.user_id, x.day, ROW_NUMBER() OVER (PARTITION BY x.user_id ORDER BY x.day) AS rn FROM (SELECT DISTINCT h.user_id, l.date AS day FROM habit_log l JOIN habit h ON h.id = l.habit_id WHERE l.status = 1) x) d WHERE d.rn = 30) t ON t.user_id = u.id WHERE $base AND t.day >= :low AND t.day < :high", $p),
            // 3e réponse reçue sur une demande de feedback
            'FEEDBACK_3' => $this->db->fetchAllNumeric("SELECT u.id, t.rid FROM `user` u JOIN (SELECT f.user_id, c.feedback_request_id AS rid, c.created_at, ROW_NUMBER() OVER (PARTITION BY c.feedback_request_id ORDER BY c.created_at, c.id) AS rn FROM community_feedback c JOIN feedback_request f ON f.id = c.feedback_request_id) t ON t.user_id = u.id WHERE $base AND t.rn = 3 AND t.created_at >= :low AND t.created_at < :high", $p),
            // Anniversaire de cette année (et de l'an passé, pour un envoi juste après le 1er janvier)
            'BIRTHDAY' => $this->birthdays($base, $p),
            default => [],
        };

        $out = [];
        foreach ($rows as [$id, $suffix]) {
            $out[] = [(int) $id, (string) $suffix];
        }

        return $out;
    }

    /** @param array<string, string> $p @return list<array{0: int|string, 1: string}> */
    private function birthdays(string $base, array $p): array
    {
        $rows = [];
        $year = (int) substr($p['high'], 0, 4);
        foreach ([$year - 1, $year] as $y) {
            foreach ($this->db->fetchAllNumeric("SELECT u.id, :y FROM `user` u JOIN user_profile pr ON pr.user_id = u.id WHERE $base AND pr.date_of_birth IS NOT NULL
                AND STR_TO_DATE(CONCAT(:y, '-', DATE_FORMAT(pr.date_of_birth, '%m-%d')), '%Y-%m-%d') >= :low
                AND STR_TO_DATE(CONCAT(:y, '-', DATE_FORMAT(pr.date_of_birth, '%m-%d')), '%Y-%m-%d') < :high", $p + ['y' => (string) $y]) as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** Nombre de membres qui le recevraient (aperçu) : aujourd'hui, et sur les 30 derniers jours. @return array{today: int, month: int} */
    public function preview(EmailAutomation $automation, \DateTimeImmutable $today): array
    {
        $count = function (\DateTimeImmutable $from) use ($automation, $today): int {
            $n = 0;
            foreach ($this->due($automation, $today, $from) as [$id]) {
                $user = $this->em->find(User::class, $id);
                $n += (int) (null !== $user && $this->matches($automation, $user));
            }

            return $n;
        };

        return ['today' => $count($today), 'month' => $count($today->modify('-29 days'))];
    }

    public function matches(EmailAutomation $automation, User $user): bool
    {
        if (!$user->isVerified() || \in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            return false;
        }
        if (false === $user->getNotificationPreference()?->isNotifyAnnouncements()) {
            return false;
        }
        if ($automation->isFounderLetter() && 'INACTIVE' !== $automation->getTrigger()) {
            $last = $user->getLastActiveAt() ?? $user->getCreatedAt();
            if (null !== $last && $last < new \DateTimeImmutable('-'.self::FOUNDER_SILENCE_DAYS.' days')) {
                return false; // « Je ne vous écrirai plus » : promesse tenue tant que la personne ne revient pas
            }
        }
        if ('TRIAL_END' === $automation->getTrigger() && $this->entitlements->isPro($user)) {
            return false; // a pris un abonnement entre-temps
        }

        return match ($automation->getAudience()) {
            'FREE' => !$this->entitlements->isPro($user),
            'TRIAL' => $this->entitlements->isTrialing($user),
            'PRO' => $this->entitlements->isPro($user) && !$this->entitlements->isTrialing($user),
            default => true,
        };
    }

    /** Valeurs des champs ({prénom}, {lien}) pour un membre. @return array<string, mixed> */
    public function context(EmailAutomation $automation, User $user): array
    {
        $site = rtrim($this->urls->generate('app_home', [], UrlGeneratorInterface::ABSOLUTE_URL), '/');
        $path = $automation->getButtonPath();

        return ['name' => $user->getDisplayName(), 'actionUrl' => null !== $path && '' !== $path ? $site.$path : $site.'/dashboard'];
    }

    /** Contexte du gabarit commun (custom.html.twig). @param array<string, mixed> $context @return array<string, mixed> */
    public function templateContext(EmailAutomation $automation, array $context): array
    {
        return [
            'customHtml' => EmailText::html($automation->getKey(), $automation->getBody(), $context),
            'buttonLabel' => $automation->getButton(),
            'buttonUrl' => null !== $automation->getButton() && '' !== trim((string) $automation->getButton()) ? $context['actionUrl'] : null,
            'footerText' => $automation->isFounderLetter()
                ? 'Vous recevez cette lettre parce que vous avez un compte KIINI SAWA et que les messages de l\'équipe sont activés dans votre profil. Vous pouvez y répondre directement.'
                : 'Vous recevez ce message parce que vous avez un compte KIINI SAWA et que les messages de l\'équipe sont activés dans votre profil.',
            'founderSignature' => $automation->isFounderLetter(),
        ];
    }
}
