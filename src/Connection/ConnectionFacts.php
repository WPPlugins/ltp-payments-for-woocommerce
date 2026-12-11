<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** Lo que se sabe de la conexión guardada en este momento; {@see StatusEvaluator} lo convierte en un estado. */
final readonly class ConnectionFacts
{
    public function __construct(
        /** ¿Hay un registro de conexión guardado? */
        public bool $hasRecord,
        /** El administrador pulsó «Desconectar». */
        public bool $disconnected,
        /** LatinPay avisó `store.credential_revoked`. */
        public bool $revoked,
        public \LTPPayments\WooCommerce\Connection\KeyState $key,
        public ?string $storedSiteUrl,
        public string $currentSiteUrl,
        public ?\DateTimeImmutable $expiresAt,
        public \DateTimeImmutable $now,
        /** Un intento de cobro dio «reconectar» (credencial rechazada por Core): el método se oculta hasta volver a conectar. */
        public bool $needsReconnect = \false,
        /** ¿Llegó ya el `webhook.test` de esta conexión? (FL16) */
        public bool $webhookVerified = \true
    )
    {
    }
}
