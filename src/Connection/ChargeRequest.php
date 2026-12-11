<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPayments\WooCommerce\Money\Money;
/**
 * Lo que el plugin le pide a LatinPay al crear un cobro: la clave de idempotencia y el cuerpo, en tipos propios.
 *
 * Es solo datos: no habla con el SDK. La implementación de {@see LatinPayAccess} lo convierte a la petición del SDK.
 * Se guarda tal cual (`body()` + clave) ANTES de llamar a Core y, ante un resultado incierto, se repite idéntico.
 *
 * Es el cuerpo CERRADO de «Solo cobros» (`POST /api/checkout/v1/receivables`, spec/behavior/08 §5): description, currency,
 * amount (texto), due_date, code_expires_at, merchant_reference y payer. Nada más: Core rechaza con `10` cualquier otro campo,
 * así que aquí no hay tipo de código, mora ni `commission_payer` (la comisión la paga el comercio, FL9).
 */
final readonly class ChargeRequest
{
    /**
     * @param string $idempotencyKey Clave de idempotencia: el ID interno del pedido (FL5).
     * @param string $merchantReference ID interno del pedido; Core admite 20 caracteres como máximo.
     * @param string $description Texto del cobro, con el número visible del pedido.
     * @param string $dueDate `YYYY-MM-DD`, fecha de America/Lima.
     * @param string $codeExpiresAt Instante ISO-8601 con la hora de Lima explícita, a no más de 72 h (FL7; lo valida Core).
     * @throws InvalidChargeRequest
     */
    public function __construct(public string $idempotencyKey, public string $merchantReference, public string $description, public Money $amount, public string $dueDate, public string $codeExpiresAt, public \LTPPayments\WooCommerce\Connection\ChargePayer $payer)
    {
        if (preg_match('/^[\x21-\x7E]{1,100}$/D', $idempotencyKey) !== 1) {
            throw new \LTPPayments\WooCommerce\Connection\InvalidChargeRequest('La clave de idempotencia debe tener de 1 a 100 caracteres visibles.');
        }
        if ($merchantReference === '' || strlen($merchantReference) > 20) {
            throw new \LTPPayments\WooCommerce\Connection\InvalidChargeRequest('merchant_reference debe tener de 1 a 20 caracteres.');
        }
        if (trim($description) === '') {
            throw new \LTPPayments\WooCommerce\Connection\InvalidChargeRequest('La descripción del cobro es obligatoria.');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dueDate) !== 1) {
            throw new \LTPPayments\WooCommerce\Connection\InvalidChargeRequest('due_date debe tener el formato YYYY-MM-DD.');
        }
        if (\DateTimeImmutable::createFromFormat(\DATE_ATOM, $codeExpiresAt) === \false) {
            throw new \LTPPayments\WooCommerce\Connection\InvalidChargeRequest('code_expires_at debe ser un instante ISO-8601 con zona horaria.');
        }
    }
    /** El mismo cuerpo con otra clave de idempotencia: Core lo trata como un cobro nuevo. */
    public function withIdempotencyKey(string $idempotencyKey): self
    {
        return new self($idempotencyKey, $this->merchantReference, $this->description, $this->amount, $this->dueDate, $this->codeExpiresAt, $this->payer);
    }
    /**
     * El cuerpo como mapa, con los nombres de la API, en un orden fijo. NO incluye la clave de idempotencia (va en una
     * cabecera). Es lo que se guarda para repetir la petición.
     *
     * @return array<string, mixed>
     */
    public function body(): array
    {
        return ['description' => $this->description, 'currency' => $this->amount->currency(), 'amount' => $this->amount->toText(), 'due_date' => $this->dueDate, 'code_expires_at' => $this->codeExpiresAt, 'merchant_reference' => $this->merchantReference, 'payer' => $this->payer->toArray()];
    }
    /**
     * Reconstruye un pedido de cobro desde lo guardado.
     *
     * @param array<mixed> $body Lo que devolvió {@see self::body()}.
     * @throws InvalidChargeRequest Si falta un campo, tiene otro tipo o el importe no es válido.
     */
    public static function fromStored(string $idempotencyKey, array $body): self
    {
        $description = $body['description'] ?? null;
        $currency = $body['currency'] ?? null;
        $amount = $body['amount'] ?? null;
        $dueDate = $body['due_date'] ?? null;
        $codeExpiresAt = $body['code_expires_at'] ?? null;
        $merchantReference = $body['merchant_reference'] ?? null;
        $payer = $body['payer'] ?? null;
        if (!is_string($description) || !is_string($currency) || !is_string($amount) || !is_string($dueDate) || !is_string($codeExpiresAt) || !is_string($merchantReference) || !is_array($payer)) {
            throw new \LTPPayments\WooCommerce\Connection\InvalidChargeRequest('El cuerpo guardado del cobro está incompleto o tiene tipos inesperados.');
        }
        try {
            $money = Money::fromText($amount, $currency);
        } catch (\InvalidArgumentException $error) {
            throw new \LTPPayments\WooCommerce\Connection\InvalidChargeRequest('El importe guardado del cobro no es válido.', 0, $error);
        }
        return new self($idempotencyKey, $merchantReference, $description, $money, $dueDate, $codeExpiresAt, \LTPPayments\WooCommerce\Connection\ChargePayer::fromArray($payer));
    }
}
