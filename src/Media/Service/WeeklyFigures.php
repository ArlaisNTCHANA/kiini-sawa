<?php

namespace App\Media\Service;

use App\Compte\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les chiffres du lundi (10/12/2026) : chaque lundi matin, un e-mail aux administrateurs avec quatre chiffres de la
 * semaine écoulée (7 jours jusqu'à hier), comparés à la semaine d'avant, et les paiements en attente.
 * Seulement des totaux : ni nom, ni contenu. Les retours et les ouvertures depuis le rappel du matin viennent des
 * compteurs anonymes de UsageReport (« signal:… »).
 */
final class WeeklyFigures
{
    public const SENT_MARK = 'envoi:chiffres-lundi';

    public function __construct(
        private readonly Connection $db,
        private readonly EntityManagerInterface $em,
        private readonly MailerInterface $mailer,
        #[Autowire('%app.mailer_from%')] private readonly string $from,
    ) {
    }

    /** @return array<string, mixed> */
    public function figures(\DateTimeImmutable $today): array
    {
        $end = $today->setTime(0, 0);
        $start = $end->modify('-7 days');
        $before = $start->modify('-7 days');
        $f = fn (\DateTimeImmutable $d) => $d->format('Y-m-d H:i:s');
        $one = fn (string $sql, array $p = []) => (int) $this->db->fetchOne($sql, $p);
        $noAdmin = "roles NOT LIKE '%ROLE_ADMIN%'";

        $signups = fn ($a, $b) => $one("SELECT COUNT(*) FROM `user` WHERE created_at >= ? AND created_at < ? AND $noAdmin", [$f($a), $f($b)]);
        $pro = fn ($a, $b) => $one("SELECT COUNT(*) FROM `transaction` WHERE status = 'VALIDATED' AND method <> 'GIFT' AND processed_at >= ? AND processed_at < ?", [$f($a), $f($b)]);
        $signal = fn (string $key, $a, $b) => $one('SELECT COALESCE(SUM(hits), 0) FROM usage_count WHERE section = ? AND day >= ? AND day < ?', ['signal:'.$key, $a->format('Y-m-d'), $b->format('Y-m-d')]);

        $sources = $this->db->fetchAllKeyValue("SELECT o.source, COUNT(*) AS n FROM signup_origin o JOIN `user` u ON u.id = o.user_id
            WHERE u.created_at >= ? AND u.created_at < ? GROUP BY o.source ORDER BY n DESC, o.source LIMIT 3", [$f($start), $f($end)]);
        $oldest = $this->db->fetchOne("SELECT MIN(created_at) FROM `transaction` WHERE status = 'PENDING'");

        return [
            'from' => $start, 'to' => $end->modify('-1 day'),
            'signups' => [$signups($start, $end), $signups($before, $start)],
            'sources' => array_map('intval', $sources),
            'active' => $one("SELECT COUNT(*) FROM `user` WHERE last_active_at >= ? AND $noAdmin", [$f($start)]),
            'pro' => [$pro($start, $end), $pro($before, $start)],
            'trialsEnded' => $one('SELECT COUNT(*) FROM subscription WHERE trial_end_at >= ? AND trial_end_at < ?', [$f($start), $f($end)]),
            'returns' => [$signal('retour', $start, $end), $signal('retour', $before, $start)],
            'fromReminder' => [$signal('rappel', $start, $end), $signal('rappel', $before, $start)],
            'pending' => $one("SELECT COUNT(*) FROM `transaction` WHERE status = 'PENDING'"),
            'pendingDays' => $oldest ? (int) (new \DateTimeImmutable((string) $oldest))->setTime(0, 0)->diff($end)->days : null,
            'rejected' => $one("SELECT COUNT(*) FROM `transaction` WHERE status = 'REJECTED' AND processed_at >= ? AND processed_at < ?", [$f($start), $f($end)]),
        ];
    }

    /** Le lundi seulement, une fois par jour (relancer la tâche n'envoie pas de doublon). @return int e-mails envoyés */
    public function sendIfMonday(\DateTimeImmutable $today): int
    {
        if ('1' !== $today->format('N')) {
            return 0;
        }
        if ((int) $this->db->fetchOne('SELECT hits FROM usage_count WHERE section = ? AND day = ?', [self::SENT_MARK, $today->format('Y-m-d')]) > 0) {
            return 0;
        }
        $admins = array_filter($this->em->getRepository(User::class)->findBy(['isVerified' => true]),
            fn (User $u) => \in_array('ROLE_ADMIN', $u->getRoles(), true));
        if ([] === $admins) {
            return 0;
        }
        $figures = $this->figures($today);
        foreach ($admins as $admin) {
            $this->mailer->send((new TemplatedEmail())
                ->from(Address::create($this->from))
                ->to((string) $admin->getEmail())
                ->subject('Les chiffres de la semaine : inscrits '.$figures['signups'][0].', paiements validés '.$figures['pro'][0])
                ->htmlTemplate('admin/email/chiffres_lundi.html.twig')
                ->context(['name' => $admin->getDisplayName(), 'f' => $figures]));
        }
        $this->db->executeStatement('INSERT INTO usage_count (day, section, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$today->format('Y-m-d'), self::SENT_MARK]);

        return \count($admins);
    }
}
