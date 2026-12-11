<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/**
 * Exportador y borrador de datos personales de WordPress (Herramientas › Exportar / Borrar datos personales; WC13, T11).
 *
 * Cubre lo que guarda LatinPay del pagador, por pedido de ese correo:
 *  - el documento guardado en el pedido (`_ltp_payments_document_type` y `_ltp_payments_document_number`, {@see PayerDocument});
 *  - el cuerpo enviado a LatinPay (`ltp_payments_charges.request_json`: nombre, correo, teléfono y documento del pagador).
 *
 * El borrado conserva el cuerpo de un cobro que todavía se está creando (`creating`): ante un resultado incierto hay que
 * repetir EXACTAMENTE ese cuerpo con la misma clave (FL5). Se avisa y se borra en cuanto se resuelva (al pagar o por la
 * retención). El resto de la fila (importes, estados, código) no es dato del pagador y se conserva para la contabilidad.
 */
final class PrivacyData
{
    public const ID = 'ltp-payments-for-woocommerce';
    public const PAGE_SIZE = 20;
    /** @param \Closure(string, int, int): list<object> $ordersOf Los pedidos de ese correo (página, tamaño). */
    public function __construct(private readonly \LTPPayments\WooCommerce\Orders\ChargeRepository $charges, private readonly \Closure $ordersOf, private readonly \Closure $now)
    {
    }
    public static function forWordPress(\LTPPayments\WooCommerce\Orders\ChargeRepository $charges, \Closure $now): self
    {
        return new self($charges, static function (string $email, int $page, int $size): array {
            if (!\function_exists('wc_get_orders') && !\function_exists('LTPPaymentsVendor\wc_get_orders')) {
                return [];
            }
            // `customer` acepta un correo: busca por el de facturación y por el del cliente registrado.
            $orders = \wc_get_orders(['customer' => $email, 'limit' => $size, 'page' => $page, 'type' => 'shop_order']);
            return is_array($orders) ? array_values(array_filter($orders, 'is_object')) : [];
        }, $now);
    }
    public function registerHooks(): void
    {
        \add_filter('wp_privacy_personal_data_exporters', [$this, 'addExporter']);
        \add_filter('wp_privacy_personal_data_erasers', [$this, 'addEraser']);
    }
    /**
     * @param array<string, mixed> $exporters
     * @return array<string, mixed>
     */
    public function addExporter(array $exporters): array
    {
        $exporters[self::ID] = ['exporter_friendly_name' => \__('Pagos con LatinPay', 'ltp-payments-for-woocommerce'), 'callback' => [$this, 'export']];
        return $exporters;
    }
    /**
     * @param array<string, mixed> $erasers
     * @return array<string, mixed>
     */
    public function addEraser(array $erasers): array
    {
        $erasers[self::ID] = ['eraser_friendly_name' => \__('Pagos con LatinPay', 'ltp-payments-for-woocommerce'), 'callback' => [$this, 'erase']];
        return $erasers;
    }
    /** @return array{data: list<array<string, mixed>>, done: bool} */
    public function export(string $email, int $page = 1): array
    {
        $orders = ($this->ordersOf)($email, max(1, $page), self::PAGE_SIZE);
        $data = [];
        foreach ($orders as $order) {
            $orderId = method_exists($order, 'get_id') ? (int) $order->get_id() : 0;
            if ($orderId <= 0) {
                continue;
            }
            $items = [];
            if (method_exists($order, 'get_meta')) {
                $type = $order->get_meta(\LTPPayments\WooCommerce\Orders\PayerDocument::META_TYPE);
                $number = $order->get_meta(\LTPPayments\WooCommerce\Orders\PayerDocument::META_NUMBER);
                if (is_scalar($type) && (string) $type !== '') {
                    $items[] = ['name' => \__('Tipo de documento (guardado en el pedido)', 'ltp-payments-for-woocommerce'), 'value' => (string) $type];
                }
                if (is_scalar($number) && (string) $number !== '') {
                    $items[] = ['name' => \__('Número de documento (guardado en el pedido)', 'ltp-payments-for-woocommerce'), 'value' => (string) $number];
                }
            }
            foreach (self::payerOf($this->charges->findByOrder($orderId)) as $key => $value) {
                $items[] = ['name' => self::label($key), 'value' => $value];
            }
            if ($items !== []) {
                $data[] = ['group_id' => 'ltp-payments', 'group_label' => \__('Pagos con LatinPay', 'ltp-payments-for-woocommerce'), 'item_id' => 'ltp-payments-order-' . $orderId, 'data' => $items];
            }
        }
        return ['data' => $data, 'done' => count($orders) < self::PAGE_SIZE];
    }
    /** @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool} */
    public function erase(string $email, int $page = 1): array
    {
        // Se avanza por páginas igual que el exportador: borrar estos datos no quita el pedido de la lista.
        $orders = ($this->ordersOf)($email, max(1, $page), self::PAGE_SIZE);
        $removed = \false;
        $retained = \false;
        $messages = [];
        foreach ($orders as $order) {
            $orderId = method_exists($order, 'get_id') ? (int) $order->get_id() : 0;
            if ($orderId <= 0) {
                continue;
            }
            if (\LTPPayments\WooCommerce\Orders\PayerDocument::forget($order)) {
                $removed = \true;
            }
            $charge = $this->charges->findByOrder($orderId);
            if ($charge === null || $charge->requestJson === null) {
                continue;
            }
            if ($charge->state === \LTPPayments\WooCommerce\Orders\ChargeState::Creating) {
                $retained = \true;
                $messages[] = sprintf(
                    /* translators: %d: ID del pedido. */
                    \__('Pedido #%d: se conservan los datos del pagador enviados a LatinPay porque el cobro aún se está creando; se borran solos al confirmarse o vencer.', 'ltp-payments-for-woocommerce'),
                    $orderId
                );
                continue;
            }
            $this->charges->purgeRequest($orderId, ($this->now)());
            $removed = \true;
        }
        return ['items_removed' => $removed, 'items_retained' => $retained, 'messages' => $messages, 'done' => count($orders) < self::PAGE_SIZE];
    }
    /** @return array<string, string> Los datos del pagador del cuerpo guardado. */
    private static function payerOf(?\LTPPayments\WooCommerce\Orders\ChargeRecord $charge): array
    {
        if ($charge === null || $charge->requestJson === null) {
            return [];
        }
        $decoded = json_decode($charge->requestJson, \true);
        $payer = is_array($decoded) && is_array($decoded['request']['payer'] ?? null) ? $decoded['request']['payer'] : [];
        $out = [];
        foreach (['name', 'email', 'phone_number', 'document_type', 'document'] as $key) {
            if (isset($payer[$key]) && is_scalar($payer[$key]) && (string) $payer[$key] !== '') {
                $out[$key] = (string) $payer[$key];
            }
        }
        return $out;
    }
    private static function label(string $key): string
    {
        return match ($key) {
            'name' => \__('Nombre enviado a LatinPay', 'ltp-payments-for-woocommerce'),
            'email' => \__('Correo enviado a LatinPay', 'ltp-payments-for-woocommerce'),
            'phone_number' => \__('Teléfono enviado a LatinPay', 'ltp-payments-for-woocommerce'),
            'document_type' => \__('Tipo de documento enviado a LatinPay', 'ltp-payments-for-woocommerce'),
            default => \__('Número de documento enviado a LatinPay', 'ltp-payments-for-woocommerce'),
        };
    }
}
