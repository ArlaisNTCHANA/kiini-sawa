<?php

namespace App\Abonnement\Controller;

use App\Abonnement\Entity\Transaction;
use App\Abonnement\Service\Entitlements;
use App\Abonnement\Service\PaymentProofs;
use App\Abonnement\Service\SubscriptionManager;
use App\Compte\Entity\User;
use App\Shared\Service\PdfFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Espace abonnement : offre actuelle, prix, paiement manuel, historique et reçus.
 * Sert aussi de page « Passer à PRO » quand une fonction est réservée (?fonction=map).
 */
#[Route('/abonnement', name: 'app_subscription')]
class AbonnementController extends AbstractController
{
    public function __construct(private readonly Entitlements $entitlements, private readonly SubscriptionManager $manager, private readonly \App\Couple\Repository\CoupleRepository $couples)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function index(Request $request, \App\Abonnement\Service\CurrencyResolver $currencies, \App\Abonnement\Service\TrialFootprint $footprint, \App\Abonnement\Service\SasPay\SasPayPayments $online): Response
    {
        $user = $this->user();
        $config = $this->entitlements->config();
        $feature = $request->query->getString('fonction');
        // Un paiement en ligne commencé ou abandonné n'apparaît pas (SasPay, 10/12/2026)
        $transactions = array_values(array_filter($user->getSubscription()?->getTransactions()->toArray() ?? [], fn (Transaction $t) => $t->isShown()));
        usort($transactions, fn ($a, $b) => $b->getCreatedAt() <=> $a->getCreatedAt());

        return $this->render('abonnement/index.html.twig', [
            'isPro' => $this->entitlements->isPro($user),
            'isTrialing' => $this->entitlements->isTrialing($user),
            // « Ce que vous avez déjà bâti » : pendant l'essai, ou après s'il n'a pas pris d'abonnement (10/12/2026)
            'built' => $this->entitlements->isTrialing($user) || (null !== $user->getSubscription()?->getTrialEndAt() && !$this->entitlements->isPro($user))
                ? $footprint->items($user) : [],
            'proUntil' => $this->entitlements->proUntil($user),
            'feature' => isset(Entitlements::FEATURES[$feature]) ? Entitlements::featureLabel($feature) : null,
            'limitReached' => match ($request->query->getString('limite')) {
                'habits' => sprintf('Vous avez atteint %d rituels, le maximum de l\'offre gratuite.', $config->getMaxHabitsFree()),
                'connections' => sprintf('Vous avez atteint %d Partenaire(s) de Redevabilité, le maximum de l\'offre gratuite.', $config->getMaxConnectionsFree()),
                default => null,
            },
            'prices' => [
                'EUR' => ['MONTHLY' => $this->manager->price('MONTHLY', 'EUR'), 'YEARLY' => $this->manager->price('YEARLY', 'EUR')],
                'XAF' => ['MONTHLY' => $this->manager->price('MONTHLY', 'XAF'), 'YEARLY' => $this->manager->price('YEARLY', 'XAF')],
            ],
            'duoPrices' => ['EUR' => $this->manager->price('DUO', 'EUR'), 'XAF' => $this->manager->price('DUO', 'XAF')],
            'hasCouple' => (bool) $this->couples->findFor($user)?->isActive(),
            'defaultCurrency' => $currencies->resolve($request, $user),
            'bankInstructions' => $config->getBankTransferInstructions(),
            'mobileMoneyInstructions' => $config->getMobileMoneyInstructions(),
            'pending' => $this->manager->pendingFor($user),
            'online' => $online->isAvailableFor($user),
            'onlineSandbox' => $online->isSandbox(),
            'transactions' => $transactions,
            'freeHabits' => $config->getMaxHabitsFree(),
            'freeConnections' => $config->getMaxConnectionsFree(),
        ]);
    }

    #[Route('/declarer', name: '_declare', methods: ['POST'])]
    public function declare(Request $request, PaymentProofs $proofs, \Doctrine\ORM\EntityManagerInterface $em): Response
    {
        $payload = $request->getPayload();
        if (!$this->isCsrfTokenValid('subscription_declare', $payload->getString('_csrf_token'))) {
            $this->addFlash('error', 'La page a expiré. Merci de réessayer.');

            return $this->redirectToRoute('app_subscription');
        }
        $user = $this->user();
        if ($this->manager->pendingFor($user)) {
            $this->addFlash('error', 'Un paiement est déjà en cours de vérification. Nous revenons vers vous très vite.');

            return $this->redirectToRoute('app_subscription');
        }
        $reference = trim($payload->getString('reference'));
        if ('' === $reference && 'CASH' !== $payload->getString('method')) {
            $this->addFlash('error', 'Indiquez la référence de votre paiement (n° de transaction, libellé du virement…) pour que nous puissions le retrouver.');

            return $this->redirectToRoute('app_subscription');
        }
        // Mobile Money (Orange Money) se paie en francs CFA (04/12/2026)
        if ('MOBILE_MONEY' === $payload->getString('method') && 'XAF' !== $payload->getString('currency')) {
            $this->addFlash('error', 'Le paiement par Mobile Money se fait en francs CFA : choisissez « Francs CFA », puis déclarez votre paiement.');

            return $this->redirectToRoute('app_subscription', ['devise' => 'XAF']);
        }
        // Preuve du paiement (04/12/2026) : obligatoire en Mobile Money, facultative sinon
        $file = $request->files->get('proof');
        $file = $file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile ? $file : null;
        if (null === $file && 'MOBILE_MONEY' === $payload->getString('method')) {
            $this->addFlash('error', 'Joignez la preuve de votre paiement : une capture du SMS de confirmation, ou une photo du reçu.');

            return $this->redirectToRoute('app_subscription');
        }
        $proof = null;
        if (null !== $file) {
            try {
                $proof = $proofs->store((int) $user->getId(), $file);
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('app_subscription');
            }
        }
        $paidAt = \DateTimeImmutable::createFromFormat('!Y-m-d', $payload->getString('paidAt')) ?: null;
        if ('DUO' === $payload->getString('period') && null === $this->couples->duoPartnerOf($user)) {
            $proofs->delete((int) $user->getId(), $proof);
            $this->addFlash('error', 'L\'abonnement Duo nécessite un espace couple : invitez d\'abord votre conjoint par e-mail depuis « Notre couple » (il doit avoir créé son compte).');

            return $this->redirectToRoute('app_subscription');
        }

        try {
            $t = $this->manager->declare($user, $payload->getString('period'), $payload->getString('currency'), $payload->getString('method'), $reference, $paidAt, trim($payload->getString('note')) ?: null);
        } catch (\InvalidArgumentException) {
            $proofs->delete((int) $user->getId(), $proof);
            $this->addFlash('error', 'Formule ou moyen de paiement invalide.');

            return $this->redirectToRoute('app_subscription');
        }
        if (null !== $proof) {
            $t->setProofFile($proof);
            $em->flush();
        }
        $this->addFlash('success', sprintf('Merci ! Votre paiement de %s est enregistré. Il sera vérifié sous 24 à 48 h ouvrées, et vous serez prévenu dès l\'activation de PRO.',
            SubscriptionManager::formatAmount($t->getAmount(), $t->getCurrency())));

        return $this->redirectToRoute('app_subscription');
    }

    #[Route('/recu/{id}', name: '_receipt', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function receipt(Transaction $transaction, PdfFactory $pdf): Response
    {
        $user = $this->user();
        $isOwner = $transaction->getSubscription()->getUser() === $user;
        if ((!$isOwner && !$this->isGranted('ROLE_ADMIN')) || Transaction::STATUS_VALIDATED !== $transaction->getStatus() || !$transaction->getReceiptNumber()) {
            throw $this->createNotFoundException();
        }

        $content = $pdf->render($this->renderView('abonnement/receipt.html.twig', [
            't' => $transaction,
            'customer' => $transaction->getSubscription()->getUser(),
            'amount' => SubscriptionManager::formatAmount($transaction->getAmount(), $transaction->getCurrency()),
        ]));

        return new Response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'recu-'.$transaction->getReceiptNumber().'.pdf'),
        ]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
