<?php

namespace App\Abonnement\Entity;

use App\Abonnement\Repository\TransactionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TransactionRepository::class)]
#[ORM\HasLifecycleCallbacks]
class Transaction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'transactions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Subscription $subscription = null;

    #[ORM\Column]
    private ?float $amount = null;

    #[ORM\Column(length: 10)]
    private string $currency = 'EUR';

    #[ORM\Column(length: 50)]
    private ?string $status = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $stripeInvoiceId = null;

    /** Moyen de paiement : BANK_TRANSFER, MOBILE_MONEY, CASH, CARD, SASPAY (paiement en ligne), GIFT (offert par l'administration). */
    #[ORM\Column(length: 30, options: ['default' => 'BANK_TRANSFER'])]
    private string $method = 'BANK_TRANSFER';

    /** Période achetée : MONTHLY ou YEARLY. */
    #[ORM\Column(length: 10, options: ['default' => 'MONTHLY'])]
    private string $period = 'MONTHLY';

    /** Référence donnée par le client (n° de transaction Mobile Money, libellé du virement…). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $reference = null;

    /** Preuve jointe par le client (capture du SMS, reçu), dans var/preuves-paiement/<membre>/ : voir PaymentProofs. */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $proofFile = null;

    /** Paiement en ligne : identifiant de la session de paiement chez le fournisseur (SasPay), pour la retrouver. */
    #[ORM\Column(length: 64, nullable: true, unique: true)]
    private ?string $providerReference = null;

    /** Date du paiement déclarée par le client. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    /** Numéro de reçu (attribué à la validation, séquentiel par année). */
    #[ORM\Column(length: 30, nullable: true, unique: true)]
    private ?string $receiptNumber = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $processedAt = null;

    /** Motif du refus, ou note de l'administrateur. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $adminNote = null;

    /** Montant rendu au client (remboursement, total ou partiel : droit de rétractation, CGV article 4). */
    #[ORM\Column(nullable: true)]
    private ?float $refundedAmount = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $refundedAt = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private ?\DateTimeInterface $createdAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt = new \DateTime();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSubscription(): ?Subscription
    {
        return $this->subscription;
    }

    public function setSubscription(?Subscription $subscription): static
    {
        $this->subscription = $subscription;

        return $this;
    }

    public function getAmount(): ?float
    {
        return $this->amount;
    }

    public function setAmount(float $amount): static
    {
        $this->amount = $amount;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = $currency;

        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getStripeInvoiceId(): ?string
    {
        return $this->stripeInvoiceId;
    }

    public function setStripeInvoiceId(?string $stripeInvoiceId): static
    {
        $this->stripeInvoiceId = $stripeInvoiceId;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public const STATUS_PENDING = 'PENDING';
    public const STATUS_VALIDATED = 'VALIDATED';
    public const STATUS_REJECTED = 'REJECTED';
    /**
     * Paiement en ligne commencé : le client est sur la page de SasPay. Ce n'est pas un paiement « à vérifier » : il ne
     * s'affiche ni dans la liste de l'administrateur ni dans l'historique du client tant que SasPay n'a pas confirmé.
     */
    public const STATUS_ONLINE = 'ONLINE';
    /** Paiement en ligne non abouti (abandonné, expiré, refusé par l'opérateur) : gardé pour la trace, jamais affiché. */
    public const STATUS_ABANDONED = 'ABANDONED';

    public const METHODS = [
        'BANK_TRANSFER' => 'Virement bancaire',
        'MOBILE_MONEY' => 'Mobile Money',
        'CASH' => 'Espèces',
        'CARD' => 'Carte bancaire',
        'SASPAY' => 'Mobile Money en ligne (SasPay)',
        'GIFT' => 'Offert',
    ];

    public function getMethod(): string { return $this->method; }
    public function setMethod(string $method): static { $this->method = $method; return $this; }
    public function getMethodLabel(): string { return self::METHODS[$this->method] ?? $this->method; }
    public function getPeriod(): string { return $this->period; }
    public function setPeriod(string $period): static { $this->period = $period; return $this; }
    public function getReference(): ?string { return $this->reference; }
    public function setReference(?string $reference): static { $this->reference = $reference; return $this; }
    public function getProofFile(): ?string { return $this->proofFile; }
    public function setProofFile(?string $proofFile): static { $this->proofFile = $proofFile; return $this; }
    public function getProviderReference(): ?string { return $this->providerReference; }
    public function setProviderReference(?string $providerReference): static { $this->providerReference = $providerReference; return $this; }
    public function isOnline(): bool { return self::STATUS_ONLINE === $this->status; }
    /** Visible du client et de l'administrateur : tout sauf un paiement en ligne en cours ou non abouti. */
    public function isShown(): bool { return !\in_array($this->status, [self::STATUS_ONLINE, self::STATUS_ABANDONED], true); }
    public function getPaidAt(): ?\DateTimeImmutable { return $this->paidAt; }
    public function setPaidAt(?\DateTimeImmutable $paidAt): static { $this->paidAt = $paidAt; return $this; }
    public function getReceiptNumber(): ?string { return $this->receiptNumber; }
    public function setReceiptNumber(?string $receiptNumber): static { $this->receiptNumber = $receiptNumber; return $this; }
    public function getProcessedAt(): ?\DateTimeImmutable { return $this->processedAt; }
    public function setProcessedAt(?\DateTimeImmutable $processedAt): static { $this->processedAt = $processedAt; return $this; }
    public function getAdminNote(): ?string { return $this->adminNote; }
    public function setAdminNote(?string $adminNote): static { $this->adminNote = $adminNote; return $this; }
    public function isPending(): bool { return self::STATUS_PENDING === $this->status; }
    public function getRefundedAmount(): ?float { return $this->refundedAmount; }
    public function getRefundedAt(): ?\DateTimeImmutable { return $this->refundedAt; }
    public function isRefunded(): bool { return null !== $this->refundedAt; }
    public function markRefunded(float $amount): static { $this->refundedAmount = $amount; $this->refundedAt = new \DateTimeImmutable(); return $this; }
    /** Un paiement réel validé, pas encore remboursé (un PRO offert ne se rembourse pas). */
    public function isRefundable(): bool { return self::STATUS_VALIDATED === $this->status && 'GIFT' !== $this->method && !$this->isRefunded() && $this->amount > 0; }
}
