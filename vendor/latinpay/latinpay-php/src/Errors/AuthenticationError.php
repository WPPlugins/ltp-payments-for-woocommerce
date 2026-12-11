<?php

declare (strict_types=1);
namespace LTPPaymentsVendor\LatinPay\Errors;

/**
 * `40`: credenciales inválidas o ausentes. La API NO indica la causa a propósito.
 *
 * Qué revisar, en este orden: que el nonce no se repita, el reloj del servidor, que se firman los mismos bytes que se
 * envían y, si hay cuerpo, que la petición lleva `Content-Type: application/json`.
 */
final class AuthenticationError extends ApiError
{
    public const CODE = '40';
    public function __construct(string $description, mixed $details = null, ?string $rawBody = null)
    {
        parent::__construct(self::CODE, $description, $details, $rawBody);
    }
}
