<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

/**
 * El resultado de verificar un aviso. Los valores coinciden con `outcome` de spec/vectors/webhook-verify.json.
 *
 * El estado HTTP sugerido sale de la política de reintentos de LatinPay: un 4xx (salvo 408 y 429) es un rechazo
 * DEFINITIVO y el aviso no se reintenta; un 5xx sí se reintenta. Por eso un `kid` desconocido (que puede ser la llave
 * nueva tras la renovación) y un aviso auténtico pero ilegible responden 503 y no 4xx.
 */
enum VerificationOutcome : string
{
    case Ok = 'ok';
    /** Mismo `X-LatinPay-Event-Id` ya procesado: se responde 2xx y NO se reprocesa. */
    case DuplicateEvent = 'duplicate_event';
    case Malformed = 'malformed';
    case StaleTimestamp = 'stale_timestamp';
    case IdentityMismatch = 'identity_mismatch';
    case UnknownKeyId = 'unknown_key_id';
    case InvalidSignature = 'invalid_signature';
    case ReplayedNonce = 'replayed_nonce';
    /**
     * Firma válida, pero el cuerpo no es un objeto JSON o un evento conocido no se puede tipar. Responde 503: un 4xx haría que
     * LatinPay lo diera por perdido, y degradarlo a `UnknownEvent` dejaría un pago ignorado sin ruido (spec/behavior/05).
     */
    case UnreadableEvent = 'unreadable_event';
    public function suggestedHttpStatus(): int
    {
        return match ($this) {
            self::Ok, self::DuplicateEvent => 200,
            self::Malformed, self::StaleTimestamp, self::IdentityMismatch, self::ReplayedNonce => 400,
            self::InvalidSignature => 401,
            self::UnknownKeyId, self::UnreadableEvent => 503,
        };
    }
}
