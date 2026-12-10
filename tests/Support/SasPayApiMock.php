<?php

namespace App\Tests\Support;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Faux SasPay pour les tests du paiement en ligne (aucune requête ne sort de la machine).
 * - POST /checkout-sessions/ ouvre une session « sess_N » (statut PENDING) et garde la demande dans self::$created ;
 * - GET /checkout-sessions/{id}/ renvoie la session, avec le statut réglé par le test dans self::$status ;
 * - self::$down simule une panne.
 */
final class SasPayApiMock extends MockHttpClient
{
    /** @var array<string, array<string, mixed>> sessions ouvertes, par identifiant */
    public static array $created = [];
    /** @var array<string, string> statut forcé par session (PAID, EXPIRED…) */
    public static array $status = [];
    public static bool $down = false;
    public static int $requests = 0;

    public static function clear(): void
    {
        self::$created = self::$status = [];
        self::$down = false;
        self::$requests = 0;
    }

    public function __construct()
    {
        parent::__construct(function (string $method, string $url, array $options): MockResponse {
            ++self::$requests;
            if (self::$down) {
                return new MockResponse('', ['error' => 'Idle timeout reached']);
            }
            $json = static fn (array $data, int $code = 200) => new MockResponse(json_encode($data, \JSON_THROW_ON_ERROR), ['http_code' => $code, 'response_headers' => ['content-type' => 'application/json']]);
            $path = (string) parse_url($url, \PHP_URL_PATH);
            if ('POST' === $method && str_ends_with($path, '/checkout-sessions/')) {
                $body = json_decode((string) ($options['body'] ?? '{}'), true);
                $id = 'sess_'.(\count(self::$created) + 1).'_'.bin2hex(random_bytes(3));
                self::$created[$id] = $body + ['url' => $url];

                return $json(['success' => true, 'data' => ['id' => $id, 'checkout_url' => 'https://sandbox-checkout.saspay.me/checkout/'.$id, 'status' => 'PENDING'], 'code' => 201], 201);
            }
            if ('GET' === $method && str_ends_with($path, '/checkout-sessions/')) {
                return $json(['success' => true, 'data' => ['results' => [], 'count' => 0], 'code' => 200]);
            }
            if ('GET' === $method && preg_match('#/checkout-sessions/([^/]+)/$#', $path, $m) && isset(self::$created[$m[1]])) {
                $s = self::$created[$m[1]];

                return $json(['success' => true, 'data' => ['id' => $m[1], 'status' => self::$status[$m[1]] ?? 'PENDING', 'amount' => $s['amount'], 'currency' => $s['currency'], 'transaction' => 'txn_'.$m[1]], 'code' => 200]);
            }

            return $json(['success' => false, 'error' => ['message' => 'Introuvable', 'code' => 'not_found'], 'code' => 404], 404);
        });
    }
}
