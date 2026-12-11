<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Checkout;

use LTPPayments\WooCommerce\Orders\ChargeState;
/**
 * Código reactivo (§7.7, FL11): el cobro NO se sincroniza con el carrito; se valida solo al hacer el checkout y el
 * código se reutiliza o se reemplaza. Decisión pura, sin WordPress.
 *
 * | Lo que se encuentra                                                   | Qué se hace                                          |
 * |-----------------------------------------------------------------------|------------------------------------------------------|
 * | Nada, o un cobro que no está activo                                   | Crear uno nuevo                                      |
 * | Activo, pero ya venció según `expires_at`                             | Crear uno nuevo; el anterior pasa a `expired`        |
 * | Activo y vigente, pero cambió el monto, la moneda o el carrito        | Crear uno nuevo; el anterior pasa a `superseded`     |
 * | Activo, mismo monto, moneda y carrito, pero la huella no coincide     | Crear uno nuevo; el anterior pasa a `superseded`     |
 * | Activo, mismo monto, moneda y carrito y huella, pero quedan menos 2 h | Crear uno nuevo (el anterior no cambia de estado)    |
 * | Activo, todo igual (huella incluida), y le quedan 2 h o más           | Reutilizar                                           |
 *
 * Reutilización estricta (2026-11-19): la huella es un HMAC de lo que iría a Core (pagador, monto, moneda; sin la descripción, que lleva
 * el número del pedido y es distinta a propósito) más las direcciones del pedido. Si falta la huella (cobro anterior a esta regla, sin clave, o ya purgada), no se reutiliza.
 *
 * Desvincular NO anula nada en Core (no se puede): el código anterior sigue pagable hasta vencer y, si lo pagan, se
 * completa SU pedido (ver `Orders\Decision`). Una moneda distinta cuenta como «cambió»: el cobro anterior ya no sirve a
 * este carrito.
 */
final readonly class ChargeReuse
{
    /** Vigencia restante mínima para reutilizar un código: 2 h (D-24, FL20). */
    public const MIN_REMAINING_SECONDS = 7200;
    public function __construct(private int $minimumRemainingSeconds = self::MIN_REMAINING_SECONDS)
    {
    }
    public function decide(?\LTPPayments\WooCommerce\Checkout\OpenCharge $open, \LTPPayments\WooCommerce\Checkout\CartSnapshot $cart, \DateTimeImmutable $now): \LTPPayments\WooCommerce\Checkout\ReuseDecision
    {
        if ($open === null) {
            return new \LTPPayments\WooCommerce\Checkout\ReuseDecision(\LTPPayments\WooCommerce\Checkout\ReuseAction::CreateNew, \LTPPayments\WooCommerce\Checkout\ReuseReason::NoOpenCharge);
        }
        $charge = $open->charge;
        if ($charge->state !== ChargeState::Active) {
            return new \LTPPayments\WooCommerce\Checkout\ReuseDecision(\LTPPayments\WooCommerce\Checkout\ReuseAction::CreateNew, \LTPPayments\WooCommerce\Checkout\ReuseReason::NotActive);
        }
        $remaining = $charge->expiresAt->getTimestamp() - $now->getTimestamp();
        if ($remaining <= 0) {
            return new \LTPPayments\WooCommerce\Checkout\ReuseDecision(\LTPPayments\WooCommerce\Checkout\ReuseAction::CreateNew, \LTPPayments\WooCommerce\Checkout\ReuseReason::Expired, null, ChargeState::Expired);
        }
        if (!$charge->amount->equals($cart->total) || $open->cartHash !== $cart->cartHash) {
            return new \LTPPayments\WooCommerce\Checkout\ReuseDecision(\LTPPayments\WooCommerce\Checkout\ReuseAction::CreateNew, \LTPPayments\WooCommerce\Checkout\ReuseReason::CartChanged, null, ChargeState::Superseded);
        }
        // Reutilización estricta: solo si el cobro que se crearía ahora sería IDÉNTICO al guardado (salvo las fechas). Sin huella
        // guardada, o sin huella actual, no hay con qué comparar y, ante la duda, se crea uno nuevo.
        if ($open->fingerprint === null || $cart->fingerprint === null || !hash_equals($open->fingerprint, $cart->fingerprint)) {
            return new \LTPPayments\WooCommerce\Checkout\ReuseDecision(\LTPPayments\WooCommerce\Checkout\ReuseAction::CreateNew, \LTPPayments\WooCommerce\Checkout\ReuseReason::DataChanged, null, ChargeState::Superseded);
        }
        if ($remaining < $this->minimumRemainingSeconds) {
            return new \LTPPayments\WooCommerce\Checkout\ReuseDecision(\LTPPayments\WooCommerce\Checkout\ReuseAction::CreateNew, \LTPPayments\WooCommerce\Checkout\ReuseReason::LowValidity);
        }
        return new \LTPPayments\WooCommerce\Checkout\ReuseDecision(\LTPPayments\WooCommerce\Checkout\ReuseAction::Reuse, \LTPPayments\WooCommerce\Checkout\ReuseReason::Reusable, $open->orderId);
    }
}
