<?php

namespace App\Abonnement\Controller;

use App\Abonnement\Entity\Transaction;
use App\Abonnement\Service\SasPay\SasPayClient;
use App\Abonnement\Service\SasPay\SasPayException;
use App\Abonnement\Service\SasPay\SasPayPayments;
use App\Abonnement\Service\SubscriptionManager;
use App\Compte\Entity\User;
use App\Couple\Repository\CoupleRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Paiement de PRO en ligne par Mobile Money avec SasPay (10/12/2026) : départ vers la page de paiement, retour du
 * client, avis de paiement envoyés par SasPay. Voir SasPayPayments et docs/modules/abonnement.md.
 */
final class SasPayController extends AbstractController
{
    public function __construct(private readonly SasPayPayments $payments, private readonly SubscriptionManager $manager)
    {
    }

    #[Route('/abonnement/payer-en-ligne', name: 'app_subscription_online', methods: ['POST'])]
    public function start(Request $request, CoupleRepository $couples): Response
    {
        $user = $this->getUser();
        \assert($user instanceof User);
        $payload = $request->getPayload();
        if (!$this->isCsrfTokenValid('subscription_online', $payload->getString('_csrf_token'))) {
            $this->addFlash('error', 'La page a expiré. Merci de réessayer.');

            return $this->redirectToRoute('app_subscription');
        }
        if (!$this->payments->isAvailableFor($user)) {
            $this->addFlash('error', 'Le paiement en ligne n\'est pas ouvert pour l\'instant. Vous pouvez déclarer un paiement ci-dessous.');

            return $this->redirectToRoute('app_subscription', ['_fragment' => 'payer']);
        }
        if ($this->manager->pendingFor($user)) {
            $this->addFlash('error', 'Un paiement est déjà en cours de vérification. Nous revenons vers vous très vite.');

            return $this->redirectToRoute('app_subscription');
        }
        $period = $payload->getString('period');
        if ('DUO' === $period && null === $couples->duoPartnerOf($user)) {
            $this->addFlash('error', 'L\'abonnement Duo nécessite un espace couple : invitez d\'abord votre conjoint par e-mail depuis « Notre couple » (il doit avoir créé son compte).');

            return $this->redirectToRoute('app_subscription');
        }

        try {
            $url = $this->payments->start($user, $period, fn (Transaction $t): string => $this->generateUrl('app_subscription_online_return', ['id' => $t->getId()], UrlGeneratorInterface::ABSOLUTE_URL));
        } catch (\InvalidArgumentException) {
            $this->addFlash('error', 'Formule invalide.');

            return $this->redirectToRoute('app_subscription');
        } catch (SasPayException) {
            $this->addFlash('error', 'Le paiement en ligne ne répond pas pour l\'instant. Réessayez dans quelques minutes, ou déclarez un paiement ci-dessous.');

            return $this->redirectToRoute('app_subscription', ['_fragment' => 'payer']);
        }

        return $this->redirect($url);
    }

    /** SasPay renvoie ici le client après le paiement : on demande à SasPay ce qu'il en est, sans rien croire de l'adresse. */
    #[Route('/abonnement/retour/{id}', name: 'app_subscription_online_return', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function back(Transaction $transaction, LoggerInterface $logger): Response
    {
        if ($transaction->getSubscription()?->getUser() !== $this->getUser() || 'SASPAY' !== $transaction->getMethod()) {
            throw $this->createNotFoundException();
        }
        try {
            $result = $this->payments->sync($transaction);
        } catch (SasPayException $e) {
            $logger->warning('Retour SasPay non vérifié', ['transaction' => $transaction->getId(), 'exception' => $e]);
            $result = 'pending';
        }

        match ($result) {
            'paid' => $this->addFlash('success', sprintf('Merci ! Votre paiement de %s est reçu : PRO est actif. Votre reçu est dans l\'historique ci-dessous.',
                SubscriptionManager::formatAmount((float) $transaction->getAmount(), $transaction->getCurrency()))),
            'pending' => $this->addFlash('info', 'Votre paiement est en cours de confirmation par l\'opérateur. PRO s\'activera tout seul dans quelques minutes, et vous serez prévenu.'),
            default => $this->addFlash('error', 'Le paiement n\'a pas abouti, et rien n\'a été prélevé par KIINI SAWA. Vous pouvez réessayer.'),
        };

        return $this->redirectToRoute('app_subscription');
    }

    /**
     * Avis de paiement envoyé par SasPay (adresse à enregistrer dans le tableau de bord de SasPay, événements
     * transaction.*). Signature vérifiée sur le corps brut ; l'avis déclenche seulement une vérification auprès de SasPay.
     */
    #[Route('/paiement/saspay/avis', name: 'app_saspay_webhook', methods: ['GET', 'HEAD', 'POST'])]
    public function webhook(Request $request, SasPayClient $client, LoggerInterface $logger): Response
    {
        // Toujours « ok » (10/12/2026) : à la création du webhook, SasPay essaie l'adresse avec un avis signé d'un secret
        // que le site ne connaît pas encore, et prend tout refus pour une panne. Un avis non signé ou mal signé ne
        // déclenche rien ; et même un avis valide ne sert qu'à aller demander à SasPay l'état des paiements ouverts.
        if (!$request->isMethod('POST')) {
            return new Response('ok');
        }
        if (!$client->isValidWebhook($request->getContent(), $request->headers->get('X-Webhook-Timestamp'), $request->headers->get('X-Webhook-Signature'))) {
            $logger->notice('Avis SasPay ignoré : signature absente ou invalide', ['event' => $request->headers->get('X-Webhook-Event')]);

            return new Response('ok');
        }
        $event = (string) $request->headers->get('X-Webhook-Event', '');
        if ('' === $event) {
            $body = json_decode($request->getContent(), true);
            $event = \is_array($body) && \is_string($body['event'] ?? null) ? $body['event'] : '';
        }
        if (str_starts_with($event, 'transaction.')) {
            $this->payments->syncOpen();
        }

        return new Response('ok');
    }
}
