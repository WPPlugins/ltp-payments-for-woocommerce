<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * Las llaves PÚBLICAS de LatinPay con las que se verifican los webhooks (`kid` → PEM SPKI). No son secretas.
 *
 * Las de cada tienda vienen en el canje de «Conectar» (`webhook_signing_keys`) y, tras una rotación, las da
 * {@see CheckoutWebhookKeys} (`GET /api/checkout/v1/signing-keys`). Esta clase solo añade:
 *
 *  - las de {@see self::PRODUCTION} (vacía: no hace falta mientras el canje traiga las llaves);
 *  - en modo desarrollo ({@see PortalEndpoints}), las de la constante `LATINPAY_DEV_WEBHOOK_PUBLIC_KEYS` (JSON
 *    `{"kid": "-----BEGIN PUBLIC KEY-----…"}`). NUNCA EN PRODUCCIÓN.
 */
final class LatinPayKeys
{
    /** @var array<string, string> */
    public const PRODUCTION = [];
    public const DEV_CONSTANT = 'LATINPAY_DEV_WEBHOOK_PUBLIC_KEYS';
    /**
     * @param array<string, string> $production
     * @return array<string, string>
     */
    public static function resolve(array $production, bool $development, mixed $developmentJson): array
    {
        $keys = $production;
        if ($development) {
            foreach (self::decode($developmentJson) as $kid => $pem) {
                $keys[$kid] ??= $pem;
            }
        }
        return $keys;
    }
    /** @return array<string, string> */
    public static function fromWordPress(\LTPPayments\WooCommerce\Connection\PortalEndpoints $portal): array
    {
        return self::resolve(self::PRODUCTION, $portal->development, \defined(self::DEV_CONSTANT) ? \constant(self::DEV_CONSTANT) : null);
    }
    /** @return array<string, string> */
    private static function decode(mixed $json): array
    {
        if (!is_string($json) || trim($json) === '') {
            return [];
        }
        try {
            $decoded = json_decode($json, \true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        $keys = [];
        foreach (is_array($decoded) ? $decoded : [] as $kid => $pem) {
            if (is_string($pem) && $pem !== '' && (string) $kid !== '') {
                $keys[(string) $kid] = $pem;
            }
        }
        return $keys;
    }
}
