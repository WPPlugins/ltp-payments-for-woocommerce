<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Webhooks;

use LTPPaymentsVendor\LatinPay\Webhooks\Events\WebhookEvent;
/**
 * Lo que devuelve {@see WebhookVerifier::verify()}. Nunca se lanza una excepción por un aviso mal hecho: se devuelve el
 * resultado, y el integrador responde con {@see suggestedHttpStatus()}.
 */
final readonly class VerificationResult
{
    public function __construct(public VerificationOutcome $outcome, public ?WebhookEvent $event = null)
    {
    }
    public function isOk(): bool
    {
        return $this->outcome === VerificationOutcome::Ok;
    }
    public function suggestedHttpStatus(): int
    {
        return $this->outcome->suggestedHttpStatus();
    }
}
