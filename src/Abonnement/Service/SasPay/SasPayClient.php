<?php

namespace App\Abonnement\Service\SasPay;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Échanges avec SasPay (Mobile Money en ligne, francs CFA), documentation : https://docs.saspay.me (10/12/2026).
 *
 * - Les deux secrets vivent seulement sur le serveur (.env.prod.local, écrits par bin/ops/configurer-saspay.sh) :
 *   SASPAY_SECRET_KEY (clé d'API) et SASPAY_WEBHOOK_SECRET (secret de signature des avis de paiement).
 * - Le mode se lit sur la clé : « sk_test_… » parle au bac à sable de SasPay (aucun argent réel), « sk_live_… » au
 *   service réel. On ne règle pas l'adresse à part : SasPay prévient qu'une clé d'essai envoyée au service réel
 *   déplace de l'argent réel, le mélange est donc impossible ici.
 * - On ne fait confiance qu'à ce que SasPay répond quand on l'interroge (statut d'une session de paiement) : un avis
 *   de paiement reçu sert seulement de signal pour aller vérifier.
 */
class SasPayClient
{
    private const LIVE_URL = 'https://api.saspay.me/api/v1';
    private const SANDBOX_URL = 'https://sandbox-api.saspay.me/api/v1';
    /** Écart toléré entre l'heure de l'avis et la nôtre (recommandation de SasPay). */
    public const WEBHOOK_TOLERANCE = 300;

    public function __construct(
        private readonly HttpClientInterface $http,
        #[Autowire('%env(default::SASPAY_SECRET_KEY)%')] private readonly ?string $secretKey = null,
        #[Autowire('%env(default::SASPAY_WEBHOOK_SECRET)%')] private readonly ?string $webhookSecret = null,
    ) {
    }

    /** Les deux secrets sont posés et la clé a une forme connue. */
    public function isConfigured(): bool
    {
        return null !== $this->mode() && '' !== trim((string) $this->webhookSecret);
    }

    public function isSandbox(): bool
    {
        return 'test' === $this->mode();
    }

    /** « test », « live » ou null si la clé manque ou n'a pas une forme connue. */
    public function mode(): ?string
    {
        $key = trim((string) $this->secretKey);

        return match (true) {
            str_starts_with($key, 'sk_test_') => 'test',
            str_starts_with($key, 'sk_live_') => 'live',
            default => null,
        };
    }

    /**
     * Ouvre une session de paiement (page de paiement hébergée par SasPay).
     *
     * @param array<string, string> $metadata
     *
     * @return array{id: string, checkout_url: string}
     */
    public function createCheckout(float $amount, string $currency, string $email, string $name, string $description, string $returnUrl, array $metadata): array
    {
        $data = $this->request('POST', '/checkout-sessions/', [
            'amount' => number_format($amount, 2, '.', ''),
            'currency' => $currency,
            'customer_email' => $email,
            'customer_name' => mb_substr($name, 0, 120),
            'description' => mb_substr($description, 0, 200),
            'return_url' => $returnUrl,
            'metadata' => $metadata,
            // Le client paie exactement le prix affiché ; les frais de SasPay sont retenus sur la somme reçue
            'fee_charge_mode' => 'DEDUCTED',
        ]);
        $id = (string) ($data['id'] ?? '');
        $url = (string) ($data['checkout_url'] ?? '');
        if ('' === $id || !self::isCheckoutUrl($url)) {
            throw new SasPayException('Réponse inattendue de SasPay à l\'ouverture du paiement.');
        }

        return ['id' => $id, 'checkout_url' => $url];
    }

    /**
     * Session de paiement telle que SasPay la connaît.
     *
     * @return array<string, mixed> au moins « status » : PENDING, PAID, EXPIRED ou CANCELLED
     */
    public function checkoutSession(string $id): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) {
            throw new SasPayException('Identifiant de session invalide.');
        }
        $data = $this->request('GET', '/checkout-sessions/'.$id.'/');
        if (!\is_string($data['status'] ?? null)) {
            throw new SasPayException('Statut absent de la réponse de SasPay.');
        }

        return $data;
    }

    /** Petit appel qui vérifie que la clé est acceptée (bin/ops/configurer-saspay.sh). */
    public function ping(): void
    {
        $this->request('GET', '/checkout-sessions/?page_size=1');
    }

    /**
     * Avis de paiement signé : HMAC-SHA256 de « {horodatage}.{corps brut} » avec le secret de signature, en hexadécimal
     * (en-têtes X-Webhook-Signature et X-Webhook-Timestamp), refusé s'il a plus de 5 minutes d'écart.
     */
    public function isValidWebhook(string $rawBody, ?string $timestamp, ?string $signature, ?int $now = null): bool
    {
        $secret = trim((string) $this->webhookSecret);
        if ('' === $secret || null === $timestamp || null === $signature || !ctype_digit($timestamp)) {
            return false;
        }
        if (abs(($now ?? time()) - (int) $timestamp) > self::WEBHOOK_TOLERANCE) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret), strtolower(trim($signature)));
    }

    /** Seules les pages de paiement de SasPay, en https, sont acceptées comme destination. */
    public static function isCheckoutUrl(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));

        return 'https' === ($parts['scheme'] ?? null) && ('saspay.me' === $host || str_ends_with($host, '.saspay.me'));
    }

    /**
     * @param array<string, mixed>|null $json
     *
     * @return array<string, mixed> le contenu de « data »
     */
    private function request(string $method, string $path, ?array $json = null): array
    {
        $mode = $this->mode();
        if (null === $mode) {
            throw new SasPayException('SasPay n\'est pas configuré.');
        }
        $options = [
            'headers' => ['Authorization' => 'Bearer '.trim((string) $this->secretKey), 'Accept' => 'application/json'],
            'timeout' => 15,
        ];
        if (null !== $json) {
            $options['json'] = $json;
        }
        try {
            $response = $this->http->request($method, ('test' === $mode ? self::SANDBOX_URL : self::LIVE_URL).$path, $options);
            $status = $response->getStatusCode();
            $body = $response->toArray(false);
        } catch (ExceptionInterface|\JsonException $e) {
            throw new SasPayException('SasPay ne répond pas.', 0, $e);
        }
        if ($status >= 400 || false === ($body['success'] ?? true)) {
            $code = \is_array($body['error'] ?? null) ? (string) ($body['error']['code'] ?? '') : '';
            throw new SasPayException(sprintf('SasPay a refusé la demande (HTTP %d%s).', $status, '' !== $code ? ', '.$code : ''));
        }
        // Les réponses sont normalement enveloppées dans « data » ; quelques exemples de la documentation ne le sont pas
        $data = $body['data'] ?? $body;

        return \is_array($data) ? $data : [];
    }
}
