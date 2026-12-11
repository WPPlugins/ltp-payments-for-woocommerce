<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

use LTPPayments\WooCommerce\Connection\ChargePayer;
use LTPPayments\WooCommerce\Connection\ChargeRequest;
use LTPPayments\WooCommerce\Connection\InvalidChargeRequest;
use LTPPayments\WooCommerce\Money\Money;
/**
 * El plan de UN cobro: la clave de idempotencia y el cuerpo exacto, listos para guardarse ANTES de llamar a Core (FL5).
 *
 * Reglas:
 *  - `Idempotency-Key` y `merchant_reference` son el ID INTERNO del pedido (estable y único), no el número visible; el
 *    número visible va en la `description` para que el comerciante concilie a simple vista en el Portal.
 *  - `merchant_reference` admite 20 caracteres como máximo: el ID interno es numérico, de hasta 20 dígitos.
 *  - Se guarda con {@see self::toJson()} antes de llamar. Ante un resultado incierto NO se recalcula nada (ni
 *    `code_expires_at`): se reconstruye con {@see self::fromJson()} y se repite idéntico.
 *
 * El cuerpo guardado lleva datos del pagador: se purga al confirmar el pago (diseño §5 y §7.9).
 *
 * No lleva `commission_payer`: el cuerpo «Solo cobros» es cerrado y la comisión la paga el comercio (FL9).
 */
final readonly class ChargePlan
{
    private const STORAGE_VERSION = 1;
    private const JSON_FLAGS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES;
    /** Largo máximo del número visible dentro de la descripción. */
    private const MAX_ORDER_NUMBER_CHARS = 40;
    private function __construct(private ChargeRequest $request)
    {
    }
    /**
     * @param string $orderId ID interno del pedido: solo dígitos, de 1 a 20.
     * @param string $orderNumber El número visible (`get_order_number()`), solo para la descripción.
     * @throws InvalidChargePlan
     */
    public static function create(string $orderId, string $orderNumber, Money $total, \LTPPayments\WooCommerce\Checkout\ChargeSchedule $schedule, ChargePayer $payer): self
    {
        if (preg_match('/^[0-9]{1,20}$/D', $orderId) !== 1) {
            throw new \LTPPayments\WooCommerce\Checkout\InvalidChargePlan('El ID interno del pedido debe ser numérico, de 1 a 20 dígitos.');
        }
        try {
            return new self(new ChargeRequest($orderId, $orderId, self::description($orderId, $orderNumber), $total, $schedule->dueDate, $schedule->codeExpiresAtText(), $payer));
        } catch (InvalidChargeRequest $error) {
            throw new \LTPPayments\WooCommerce\Checkout\InvalidChargePlan($error->getMessage(), 0, $error);
        }
    }
    /**
     * Reconstruye el plan guardado.
     *
     * @throws InvalidChargePlan Si el JSON no se entiende, es de otra versión o le falta algo.
     */
    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, \true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new \LTPPayments\WooCommerce\Checkout\InvalidChargePlan('El plan guardado no es JSON válido.', 0, $error);
        }
        if (!is_array($data) || ($data['v'] ?? null) !== self::STORAGE_VERSION) {
            throw new \LTPPayments\WooCommerce\Checkout\InvalidChargePlan('El plan guardado es de una versión que este plugin no entiende.');
        }
        $key = $data['idempotency_key'] ?? null;
        $body = $data['request'] ?? null;
        if (!is_string($key) || !is_array($body)) {
            throw new \LTPPayments\WooCommerce\Checkout\InvalidChargePlan('El plan guardado está incompleto.');
        }
        try {
            return new self(ChargeRequest::fromStored($key, $body));
        } catch (InvalidChargeRequest $error) {
            throw new \LTPPayments\WooCommerce\Checkout\InvalidChargePlan($error->getMessage(), 0, $error);
        }
    }
    /**
     * Este plan con la clave de idempotencia SIGUIENTE a `$usedKey` (`<pedido>-r1`, `<pedido>-r2`…): Core lo trata como un cobro nuevo.
     * Se usa cuando el cobro que devolvió Core ya tiene el borrado programado (D3) y no sirve; el `merchant_reference` no cambia.
     *
     * @param string $usedKey La clave con la que se obtuvo el cobro que no sirve.
     */
    public function replacement(string $usedKey): self
    {
        $key = $usedKey;
        $next = preg_match('/^(\d+)-r(\d+)$/D', $key, $parts) === 1 ? $parts[1] . '-r' . ((int) $parts[2] + 1) : $key . '-r1';
        return new self($this->request->withIdempotencyKey($next));
    }
    /** El plan serializado, determinista, para guardarlo antes de llamar. */
    public function toJson(): string
    {
        return json_encode(['v' => self::STORAGE_VERSION, 'idempotency_key' => $this->request->idempotencyKey, 'request' => $this->request->body()], self::JSON_FLAGS);
    }
    /** El pedido que se le pasa a `LatinPayAccess::createCharge()`. */
    public function request(): ChargeRequest
    {
        return $this->request;
    }
    public function idempotencyKey(): string
    {
        return $this->request->idempotencyKey;
    }
    public function merchantReference(): string
    {
        return $this->request->merchantReference;
    }
    public function codeExpiresAt(): \DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat(\DATE_ATOM, $this->request->codeExpiresAt);
        // El constructor de ChargeRequest ya comprobó el formato; esto solo satisface al análisis estático.
        return $parsed === \false ? throw new \LogicException('code_expires_at inválido.') : $parsed;
    }
    /**
     * ¿Ya venció el código de este plan? Repetir un plan vencido no sirve: Core lo rechazaría y la misma clave no admite
     * otro cuerpo, así que hace falta un pedido nuevo (§7.1, FL6).
     */
    public function isExpiredAt(\DateTimeImmutable $now): bool
    {
        return $this->codeExpiresAt()->getTimestamp() <= $now->getTimestamp();
    }
    /** «Pedido #1234»: el número visible, sin controles y recortado. Si queda vacío, el ID interno. */
    private static function description(string $orderId, string $orderNumber): string
    {
        if (preg_match('//u', $orderNumber) !== 1) {
            throw new \LTPPayments\WooCommerce\Checkout\InvalidChargePlan('El número del pedido no es UTF-8 válido.');
        }
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $orderNumber));
        $characters = preg_split('//u', $clean, -1, \PREG_SPLIT_NO_EMPTY);
        $clean = implode('', array_slice($characters === \false ? [] : $characters, 0, self::MAX_ORDER_NUMBER_CHARS));
        return 'Pedido #' . ($clean === '' ? $orderId : $clean);
    }
}
