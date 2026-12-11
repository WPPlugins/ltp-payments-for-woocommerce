<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/** `11`: faltan campos obligatorios (`data.campos`). */
final class MissingFieldsError extends ApiError
{
    public const CODE = '11';
    public function __construct(string $description, mixed $details = null, ?string $rawBody = null)
    {
        parent::__construct(self::CODE, $description, $details, $rawBody);
    }
    /** @return list<string> */
    public function fields(): array
    {
        $campos = is_array($this->details) ? $this->details['campos'] ?? [] : [];
        return is_array($campos) ? array_values(array_map('strval', $campos)) : [];
    }
}
