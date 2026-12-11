<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Connection;

use LTPPaymentsVendor\LatinPay\Webhooks\Events\PaymentReversed;
use LTPPaymentsVendor\LatinPay\Webhooks\Events\PaymentSucceeded;
use LTPPaymentsVendor\LatinPay\Webhooks\Events\ReceivableCancelled;
use LTPPaymentsVendor\LatinPay\Webhooks\Events\ReceivableDeleted;
use LTPPaymentsVendor\LatinPay\Webhooks\Events\ReceivableDeletionScheduled;
use LTPPaymentsVendor\LatinPay\Webhooks\Events\ReceivableExpired;
use LTPPaymentsVendor\LatinPay\Webhooks\Events\WebhookEvent;
use LTPPaymentsVendor\LatinPay\Webhooks\Events\WebhookTest;
use LTPPayments\WooCommerce\Money\InvalidMoney;
use LTPPayments\WooCommerce\Money\Money;
/**
 * Convierte los eventos tipados del SDK en {@see IncomingEvent}, el tipo del plugin (el resto del plugin nunca ve clases del
 * SDK). Es el único sitio que conoce la forma de los eventos.
 *
 * PROVISIONAL (diseño §13.1): el SDK actual solo trae `amount`, así que `subtotal = amount`, `commission = 0.00` y
 * `total = amount`. Si el cuerpo ya trae los campos nuevos de «Solo cobros» (`subtotal`, `commission`, `total`), se usan
 * tal cual. `merchant_reference` y `store_id` se leen del cuerpo si vienen (el SDK aún no los expone como propiedades).
 * VERIFICAR: nombres y tipos de esos campos cuando Core y el SDK publiquen el contrato de «Solo cobros».
 *
 * `store.credential_revoked` todavía no es un evento tipado del SDK: llega como `UnknownEvent` y se reconoce por su tipo.
 */
final class EventTranslator
{
    /**
     * @throws InvalidMoney Si el evento, auténtico, trae un importe ilegible (el llamador responde 503: se reintenta).
     */
    public function translate(WebhookEvent $event): \LTPPayments\WooCommerce\Connection\IncomingEvent
    {
        $payload = $event->payload();
        $merchantId = self::text($payload['merchant_id'] ?? null) ?? '';
        $reference = self::text($payload['merchant_reference'] ?? null);
        $storeId = self::text($payload['store_id'] ?? null);
        if ($event instanceof PaymentSucceeded) {
            return $this->payment(\LTPPayments\WooCommerce\Connection\EventKind::PaymentSucceeded, $event->eventId(), $event->merchantId, $event->receivableId, $event->paymentId, $event->amount, $event->currency, $payload);
        }
        if ($event instanceof PaymentReversed) {
            return $this->payment(\LTPPayments\WooCommerce\Connection\EventKind::PaymentReversed, $event->eventId(), $event->merchantId, $event->receivableId, $event->paymentId, $event->amount, $event->currency, $payload);
        }
        if ($event instanceof ReceivableExpired) {
            return new \LTPPayments\WooCommerce\Connection\IncomingEvent(\LTPPayments\WooCommerce\Connection\EventKind::ReceivableExpired, $event->eventId(), $event->merchantId, $event->receivableId, null, null, null, null, $reference, $storeId);
        }
        if ($event instanceof ReceivableCancelled) {
            return new \LTPPayments\WooCommerce\Connection\IncomingEvent(\LTPPayments\WooCommerce\Connection\EventKind::ReceivableCancelled, $event->eventId(), $event->merchantId, $event->receivableId, null, null, null, null, $reference, $storeId);
        }
        // Estos avisos llegan solo con `merchant_id` y `receivable_id` (sin `store_id` ni `merchant_reference`): el plugin los cruza
        // por `receivable_id` y ignora con 200 los que no son de esta tienda (FL3).
        if ($event instanceof ReceivableDeletionScheduled) {
            return new \LTPPayments\WooCommerce\Connection\IncomingEvent(\LTPPayments\WooCommerce\Connection\EventKind::ReceivableDeletionScheduled, $event->eventId(), $event->merchantId, $event->receivableId, null, null, null, null, $reference, $storeId);
        }
        if ($event instanceof ReceivableDeleted) {
            return new \LTPPayments\WooCommerce\Connection\IncomingEvent(\LTPPayments\WooCommerce\Connection\EventKind::ReceivableDeleted, $event->eventId(), $event->merchantId, $event->receivableId, null, null, null, null, $reference, $storeId);
        }
        if ($event instanceof WebhookTest) {
            return new \LTPPayments\WooCommerce\Connection\IncomingEvent(\LTPPayments\WooCommerce\Connection\EventKind::WebhookTest, $event->eventId(), $event->merchantId, null, null, null, null, null, null, $storeId);
        }
        $kind = $event->type() === \LTPPayments\WooCommerce\Connection\EventKind::CredentialRevoked->value ? \LTPPayments\WooCommerce\Connection\EventKind::CredentialRevoked : \LTPPayments\WooCommerce\Connection\EventKind::Unknown;
        return new \LTPPayments\WooCommerce\Connection\IncomingEvent($kind, $event->eventId(), $merchantId, self::text($payload['receivable_id'] ?? null), null, null, null, null, $reference, $storeId);
    }
    /** @param array<string, mixed> $payload */
    private function payment(\LTPPayments\WooCommerce\Connection\EventKind $kind, string $eventId, string $merchantId, string $receivableId, string $paymentId, string $amount, string $currency, array $payload): \LTPPayments\WooCommerce\Connection\IncomingEvent
    {
        $subtotal = self::text($payload['subtotal'] ?? null);
        $commission = self::text($payload['commission'] ?? null);
        $total = self::text($payload['total'] ?? null);
        if ($subtotal !== null && $commission !== null && $total !== null) {
            $money = [Money::fromText($subtotal, $currency), Money::fromText($commission, $currency), Money::fromText($total, $currency)];
        } else {
            $paid = Money::fromText($amount, $currency);
            $money = [$paid, Money::fromCents(0, $currency), $paid];
        }
        return new \LTPPayments\WooCommerce\Connection\IncomingEvent($kind, $eventId, $merchantId, $receivableId, $paymentId, $money[0], $money[1], $money[2], self::text($payload['merchant_reference'] ?? null), self::text($payload['store_id'] ?? null));
    }
    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
