<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

/** Un {@see EncryptionSecret} que lee su valor con una función. */
final class ReadSecret implements \LTPPayments\WooCommerce\Connection\EncryptionSecret
{
    /** @param \Closure(): (string|null) $reader */
    public function __construct(private readonly \LTPPayments\WooCommerce\Connection\SecretOrigin $origin, private readonly \Closure $reader)
    {
    }
    public function value(): ?string
    {
        $value = ($this->reader)();
        return is_string($value) && $value !== '' ? $value : null;
    }
    public function origin(): \LTPPayments\WooCommerce\Connection\SecretOrigin
    {
        return $this->origin;
    }
}
