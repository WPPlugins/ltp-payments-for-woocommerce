<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Errors\ApiError;
use LTPPaymentsVendor\LatinPay\Errors\ConfigurationError;
use LTPPaymentsVendor\LatinPay\Errors\InvalidRequestError;
use LTPPaymentsVendor\LatinPay\Errors\KeyGenerationError;
use LTPPaymentsVendor\LatinPay\Errors\LatinPayError;
use LTPPaymentsVendor\LatinPay\Errors\MissingFieldsError;
use LTPPaymentsVendor\LatinPay\Errors\RateLimitedError;
use LTPPaymentsVendor\LatinPay\Errors\SigningError;
use LTPPaymentsVendor\LatinPay\Errors\UncertainResultError;
use LTPPaymentsVendor\LatinPay\Errors\UnexpectedResponseError;
use LTPPaymentsVendor\LatinPay\Errors\ValidationError;
use LTPPaymentsVendor\LatinPay\Receivables\Receivable;
use LTPPayments\WooCommerce\Connection\Outcome\Created;
use LTPPayments\WooCommerce\Connection\Outcome\NeedsReconnect;
use LTPPayments\WooCommerce\Connection\Outcome\RateLimited;
use LTPPayments\WooCommerce\Connection\Outcome\Rejected;
use LTPPayments\WooCommerce\Connection\Outcome\Uncertain;
use LTPPayments\WooCommerce\Connection\Outcome\Unavailable;
/**
 * Traduce lo que devuelve o lanza el SDK a los resultados del plugin (diseño §6.1). Es el único sitio que conoce los
 * tipos de error del SDK; el resto del plugin solo ve {@see ChargeOutcome}.
 *
 * | Del SDK                                                | Resultado del plugin |
 * |--------------------------------------------------------|----------------------|
 * | `Receivable` con su orden de pago                      | `Created` (con `pendingDeletionAt` si Core lo trae) |
 * | `ApiError` con código `40`, `41` o `46`                | `NeedsReconnect`     |
 * | `RateLimitedError` (`42`)                              | `RateLimited`        |
 * | `UncertainResultError`                                 | `Uncertain`          |
 * | `ValidationError` (`10`) y `MissingFieldsError` (`11`) | `Rejected`           |
 * | todo lo demás                                          | `Unavailable`        |
 *
 * `LimitExceeded` aún no se produce: ningún error del SDK lo expresa (los cupos por tienda no existen todavía).
 */
final class OutcomeTranslator
{
    /** Los códigos de Core que significan «esta credencial ya no sirve». */
    private const RECONNECT_CODES = ['40', '41', '46'];
    /**
     * El código de pago que se muestra al cliente: letras, dígitos y guion, de 1 a 32. Lo que no cumpla es una respuesta
     * inesperada de Core (no se guarda ni se muestra).
     */
    public const LOOKUP_CODE_PATTERN = '/^[A-Za-z0-9-]{1,32}$/D';
    public function fromReceivable(Receivable $receivable): \LTPPayments\WooCommerce\Connection\ChargeOutcome
    {
        $order = $receivable->paymentOrder;
        if ($order === null) {
            // El cobro existe, pero la respuesta no trae el código que hay que mostrar: no se puede completar el pedido.
            return new Unavailable('missing_payment_order');
        }
        if (preg_match(self::LOOKUP_CODE_PATTERN, $order->lookupCode) !== 1) {
            return new Unavailable('unexpected_response');
        }
        $pendingDeletionAt = $receivable->pendingDeletionAt !== null && $receivable->pendingDeletionAt !== '' ? $receivable->pendingDeletionAt : null;
        return new Created($receivable->id, $order->lookupCode, $order->paymentUrl, $order->expiresAt, $receivable->replayed, $pendingDeletionAt);
    }
    public function fromError(LatinPayError $error): \LTPPayments\WooCommerce\Connection\ChargeOutcome
    {
        if ($error instanceof ApiError && in_array($error->apiCode, self::RECONNECT_CODES, \true)) {
            return new NeedsReconnect($error->apiCode);
        }
        if ($error instanceof RateLimitedError) {
            return new RateLimited($error->retryAfterSeconds);
        }
        if ($error instanceof UncertainResultError) {
            return new Uncertain($error->reason, $error->idempotencyKey());
        }
        if ($error instanceof MissingFieldsError) {
            return new Rejected(array_fill_keys($error->fields(), [Rejected::MISSING]), $error->getMessage());
        }
        if ($error instanceof ValidationError) {
            return new Rejected(self::validationFields($error->details), $error->getMessage());
        }
        if ($error instanceof InvalidRequestError && self::isDocumentPolicyError($error)) {
            $message = \function_exists('__') ? \__('Debes ingresar un tipo y número de documento válido para pagar con LatinPay.', 'ltp-payments-for-woocommerce') : 'Debes ingresar un tipo y número de documento válido para pagar con LatinPay.';
            return new Rejected([], $message);
        }
        return new Unavailable(self::unavailableReason($error), $error->idempotencyKey(), $error instanceof UnexpectedResponseError ? $error->httpStatus : null, $error instanceof UnexpectedResponseError ? $error->requestId : null);
    }
    /**
     * El `data` de un `10` es un mapa campo → mensaje (o lista de mensajes). Lo que no tenga esa forma se ignora: el
     * mensaje general de Core queda en `Rejected::$message`.
     *
     * @return array<string, list<string>>
     */
    private static function validationFields(mixed $details): array
    {
        if (!is_array($details)) {
            return [];
        }
        $fields = [];
        foreach ($details as $field => $messages) {
            $list = [];
            foreach (is_array($messages) ? $messages : [$messages] as $message) {
                if (is_string($message) && $message !== '') {
                    $list[] = $message;
                }
            }
            if ($list !== []) {
                $fields[(string) $field] = $list;
            }
        }
        return $fields;
    }
    private static function isDocumentPolicyError(InvalidRequestError $error): bool
    {
        $message = $error->getMessage();
        return str_contains($message, 'payer.document');
    }
    private static function unavailableReason(LatinPayError $error): string
    {
        return match (\true) {
            $error instanceof ApiError => 'api_' . $error->apiCode,
            $error instanceof UnexpectedResponseError => 'unexpected_response',
            $error instanceof SigningError => 'signing',
            $error instanceof ConfigurationError => 'configuration',
            $error instanceof InvalidRequestError => 'invalid_request',
            $error instanceof KeyGenerationError => 'key_generation',
            default => 'unknown',
        };
    }
}
