<?php

namespace App\Abonnement\Service\SasPay;

use App\Abonnement\Entity\Transaction;
use App\Abonnement\Service\SubscriptionManager;
use App\Compte\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Paiement de PRO en ligne par Mobile Money, avec SasPay (10/12/2026). En francs CFA seulement.
 *
 * 1. start() : le paiement est enregistré (statut ONLINE, invisible), SasPay ouvre une page de paiement, le client y va.
 * 2. Au retour du client, à chaque avis de SasPay et une fois par jour (app:saspay:verifier), sync() demande à SasPay
 *    où en est la session : payée -> SubscriptionManager::confirmOnline() (reçu, PRO, notification, comme une
 *    validation à la main) ; expirée ou annulée -> ABANDONED.
 * Le paiement déclaré à la main (virement, Mobile Money avec preuve) reste possible à côté.
 */
final class SasPayPayments
{
    /** Au-delà, une session jamais payée n'est plus interrogée et passe en ABANDONED. */
    private const FORGET_AFTER = '-7 days';

    public function __construct(
        private readonly SasPayClient $client,
        private readonly SubscriptionManager $manager,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
        #[Autowire('%kernel.environment%')] private readonly string $environment,
    ) {
    }

    /**
     * Le paiement en ligne est proposé à ce membre. En production, une clé d'essai ne le montre qu'aux administrateurs :
     * sinon n'importe qui obtiendrait PRO avec un faux paiement.
     */
    public function isAvailableFor(User $user): bool
    {
        if (!$this->client->isConfigured()) {
            return false;
        }

        return !$this->client->isSandbox() || 'prod' !== $this->environment || \in_array('ROLE_ADMIN', $user->getRoles(), true);
    }

    public function isSandbox(): bool
    {
        return $this->client->isSandbox();
    }

    /**
     * @param callable(Transaction): string $returnUrl adresse de retour du client pour ce paiement
     *
     * @return string adresse de la page de paiement de SasPay
     *
     * @throws SasPayException            SasPay ne répond pas ou refuse : le paiement est marqué ABANDONED
     * @throws \InvalidArgumentException formule inconnue
     */
    public function start(User $user, string $period, callable $returnUrl): string
    {
        $transaction = $this->manager->startOnline($user, $period, 'XAF');
        try {
            $session = $this->client->createCheckout(
                (float) $transaction->getAmount(), 'XAF', (string) $user->getEmail(), $user->getDisplayName(),
                'KIINI SAWA '.$transaction->getDescription(), $returnUrl($transaction),
                ['transaction' => (string) $transaction->getId(), 'membre' => (string) $user->getId()],
            );
        } catch (SasPayException $e) {
            $transaction->setStatus(Transaction::STATUS_ABANDONED)->setAdminNote('SasPay : '.$e->getMessage());
            $this->em->flush();
            $this->logger->error('Paiement SasPay non ouvert', ['transaction' => $transaction->getId(), 'exception' => $e]);

            throw $e;
        }
        $transaction->setProviderReference($session['id']);
        $this->em->flush();

        return $session['checkout_url'];
    }

    /**
     * Demande à SasPay où en est ce paiement et l'applique.
     *
     * @return string « paid », « pending » ou « failed »
     */
    public function sync(Transaction $transaction): string
    {
        if (Transaction::STATUS_VALIDATED === $transaction->getStatus()) {
            return 'paid';
        }
        if (!$transaction->isOnline() || null === $transaction->getProviderReference()) {
            return 'failed';
        }
        $session = $this->client->checkoutSession($transaction->getProviderReference());
        $status = strtoupper((string) $session['status']);

        if ('PAID' === $status) {
            // Garde-fou : la somme et la devise payées sont celles du paiement enregistré
            if ((isset($session['amount']) && abs((float) $session['amount'] - (float) $transaction->getAmount()) > 0.5)
                || (isset($session['currency']) && strtoupper((string) $session['currency']) !== $transaction->getCurrency())) {
                $this->logger->critical('Paiement SasPay : montant ou devise différents', ['transaction' => $transaction->getId(), 'session' => $transaction->getProviderReference()]);

                return 'pending';
            }
            $this->manager->confirmOnline($transaction, \is_scalar($session['transaction'] ?? null) ? (string) $session['transaction'] : null);

            return Transaction::STATUS_VALIDATED === $transaction->getStatus() ? 'paid' : 'pending';
        }
        if (\in_array($status, ['EXPIRED', 'CANCELLED'], true)
            || $transaction->getCreatedAt() < new \DateTime(self::FORGET_AFTER)) {
            $transaction->setStatus(Transaction::STATUS_ABANDONED)->setProcessedAt(new \DateTimeImmutable())
                ->setAdminNote('SasPay : session '.mb_strtolower($status));
            $this->em->flush();

            return 'failed';
        }

        return 'pending';
    }

    /**
     * Vérifie les paiements en ligne encore ouverts (avis de SasPay, tâche quotidienne). Les avis de SasPay ne disent pas
     * quelle session ils concernent : on interroge donc les sessions ouvertes, peu nombreuses.
     *
     * @return array{paid: int, failed: int, pending: int, errors: int}
     */
    public function syncOpen(int $limit = 30): array
    {
        $count = ['paid' => 0, 'failed' => 0, 'pending' => 0, 'errors' => 0];
        if (!$this->client->isConfigured()) {
            return $count;
        }
        $open = $this->em->getRepository(Transaction::class)->findBy(['status' => Transaction::STATUS_ONLINE, 'method' => 'SASPAY'], ['createdAt' => 'DESC'], $limit);
        foreach ($open as $transaction) {
            try {
                ++$count[$this->sync($transaction)];
            } catch (SasPayException $e) {
                ++$count['errors'];
                $this->logger->warning('Paiement SasPay non vérifié', ['transaction' => $transaction->getId(), 'exception' => $e]);
            }
        }

        return $count;
    }
}
