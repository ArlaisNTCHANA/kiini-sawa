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
    ) {
    }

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
                $user = $this->em->find(User::class, $userId);
                if (null !== $user && $this->send($automation, $user, 'auto-'.$automation->getId().'-'.$suffix)) {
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
        if (!$this->matches($automation, $user)) {
            return false;
        }
        $context = $this->context($automation, $user);

        return $this->notifier->notify($user, NotificationType::AUTOMATED, EmailText::subject($automation->getKey(), $automation->getSubject(), $context),
            $automation->getName(), $automation->getButtonPath(), $key, ['template' => EmailText::TEMPLATE, 'context' => $this->templateContext($automation, $context)]);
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
            default => [],
        };

        $out = [];
        foreach ($rows as [$id, $suffix]) {
            $out[] = [(int) $id, (string) $suffix];
        }

        return $out;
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
            'footerText' => 'Vous recevez ce message parce que vous avez un compte KIINI SAWA et que les messages de l\'équipe sont activés dans votre profil.',
        ];
    }
}
