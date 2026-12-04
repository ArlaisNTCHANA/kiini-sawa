<?php

namespace App\Notification\EventSubscriber;

use App\Notification\Service\EmailRules;
use App\Notification\Service\EmailSettings;
use App\Notification\Service\EmailText;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;

/**
 * Chaque e-mail qui part passe ici (Admin › Réglages › Les e-mails, 28/11/2026), avant la mise en page :
 *
 * 1. e-mail coupé par l'administrateur : il ne part pas (jamais un e-mail « toujours envoyé ») ;
 * 2. limite d'e-mails automatiques par jour et par membre atteinte : il ne part pas ;
 * 3. objet ou texte réécrits : appliqués ;
 * 4. trace de l'envoi (compteurs, limite par jour), une seule fois même si l'envoi passe par la file.
 *
 * L'e-mail est reconnu par l'en-tête X-KS-Email (posé par NotificationMailer) ou par son gabarit. Les essais envoyés
 * depuis l'administration (en-tête X-KS-Essai) ne sont ni bloqués, ni modifiés, ni comptés.
 */
final class EmailControlSubscriber
{
    public function __construct(
        private readonly EmailSettings $settings,
        private readonly Connection $db,
        private readonly LoggerInterface $logger,
    ) {
    }

    // Avant la mise en page du gabarit (MessageListener, priorité -255)
    #[AsEventListener(event: MessageEvent::class, priority: 10)]
    public function onMessage(MessageEvent $event): void
    {
        $email = $event->getMessage();
        if (!$email instanceof Email || $email->getHeaders()->has('X-KS-Essai')) {
            return;
        }
        $headers = $email->getHeaders();
        $key = $headers->has('X-KS-Email') ? $headers->get('X-KS-Email')?->getBodyAsString() : null;
        $key ??= $email instanceof TemplatedEmail ? EmailRules::keyForTemplate($email->getHtmlTemplate()) : null;
        if (null === $key || '' === $key) {
            return;
        }
        $rules = EmailRules::get($key);
        $recipient = mb_strtolower((string) ($email->getTo()[0] ?? null)?->getAddress());

        // Une seule fois par e-mail (l'évènement passe deux fois quand l'envoi est mis en file)
        if (!$headers->has('X-KS-Controle')) {
            $headers->addTextHeader('X-KS-Controle', '1');
            if (!$this->settings->isEnabled($key)) {
                $event->reject();

                return;
            }
            $cap = $this->settings->dailyCap();
            if ($cap > 0 && ($rules['automatic'] ?? false) && !$headers->has('X-KS-Lettre') && '' !== $recipient && $this->sentToday($recipient) >= $cap) {
                $this->logger->info('E-mail automatique retenu : limite du jour atteinte', ['email' => $key]);
                $event->reject();

                return;
            }
            $setting = $this->settings->get($key);
            if ($email instanceof TemplatedEmail && null !== $setting && $setting->isRewritten() && ($rules['editable'] ?? false)) {
                EmailText::apply($email, $key, $setting->getSubject(), $setting->getBody(), $setting->getButton());
            }
            // Trace (une fois, au premier passage : mise en file ou envoi direct)
            $this->record($key, $recipient, (bool) ($rules['automatic'] ?? false));
        }
    }

    private function record(string $key, string $recipient, bool $automatic): void
    {
        if ('' !== $recipient) {
            try {
                $this->db->insert('email_send', ['email_key' => mb_substr($key, 0, 60), 'recipient' => mb_substr($recipient, 0, 180),
                    'automatic' => (int) $automatic, 'sent_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')]);
            } catch (\Throwable $e) {
                $this->logger->warning('Trace d\'envoi non enregistrée', ['exception' => $e]);
            }
        }
    }

    private function sentToday(string $recipient): int
    {
        try {
            return (int) $this->db->fetchOne('SELECT COUNT(*) FROM email_send WHERE recipient = ? AND automatic = 1 AND sent_at >= ?',
                [$recipient, (new \DateTimeImmutable('today'))->format('Y-m-d H:i:s')]);
        } catch (\Throwable) {
            return 0;
        }
    }
}
