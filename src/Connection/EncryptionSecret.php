<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** Una fuente del secreto de cifrado. Inyectable: la prueba da secretos fijos; WordPress, las constantes reales. */
interface EncryptionSecret
{
    /** El secreto, o `null`/vacío si esta fuente no lo tiene. */
    public function value(): ?string;
    public function origin(): \LTPPayments\WooCommerce\Connection\SecretOrigin;
}
