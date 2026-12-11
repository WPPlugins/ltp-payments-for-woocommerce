<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/**
 * El resultado de verificar un aviso. El código HTTP lo dicta el verificador del SDK (`suggestedHttpStatus()`): el
 * plugin NO escribe un mapeo propio (FL3). Jamás se responde 4xx a un aviso con firma válida.
 */
final readonly class WebhookVerdict
{
    /**
     * @param bool $ok `true` si el aviso es auténtico, nuevo y legible (entonces `event` viene lleno).
     * @param int $httpStatus El código sugerido por el SDK.
     * @param string $reason El resultado del SDK en texto (`ok`, `duplicate_event`, `invalid_signature`…), para el registro.
     */
    public function __construct(public bool $ok, public int $httpStatus, public string $reason, public ?\LTPPayments\WooCommerce\Connection\IncomingEvent $event = null)
    {
    }
}
