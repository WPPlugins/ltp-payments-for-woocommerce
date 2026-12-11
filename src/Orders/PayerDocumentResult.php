<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * Resultado de validar el documento del pagador según la {@see \LTPPayments\WooCommerce\Connection\PayerDocumentPolicy}.
 */
final readonly class PayerDocumentResult
{
    /**
     * @param ?array{type: int, number: string} $document `null` cuando es opcional y se dejó vacío.
     */
    private function __construct(public bool $valid, public ?array $document, public string $message = '')
    {
    }
    /** @param ?array{type: int, number: string} $document */
    public static function ok(?array $document = null): self
    {
        return new self(\true, $document);
    }
    public static function invalid(string $message): self
    {
        return new self(\false, null, $message);
    }
}
