<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Connection\ChargePayer;
use LTPPayments\WooCommerce\Connection\PayerDocumentCheck;
use LTPPayments\WooCommerce\Connection\PayerDocumentMode;
use LTPPayments\WooCommerce\Connection\PayerDocumentPolicy;
use LTPPayments\WooCommerce\Money\Money;
/**
 * El documento del pagador guardado en el pedido (FL10): lo escribe el checkout por bloques en la Store API y lo lee la
 * pasarela al crear el cobro. Es un dato personal que solo hace falta HASTA que el cobro existe: se borra en cuanto el cobro
 * se enlaza o su cuerpo se purga, al pagar, con el borrador de datos personales y al desinstalar con borrado de datos.
 *
 * El criterio de validación es el del checkout clásico (tipo 1, 4 o 6 y número no vacío tras `sanitize_text_field`), con un
 * largo máximo: así los dos checkouts aceptan lo mismo.
 */
final class PayerDocument
{
    public const META_TYPE = '_ltp_payments_document_type';
    public const META_NUMBER = '_ltp_payments_document_number';
    /** Los tipos que acepta Core: 1 DNI, 4 CE, 6 RUC. */
    public const TYPES = ChargePayer::DOCUMENT_TYPES;
    /** Un RUC tiene 11 dígitos y un CE hasta 12 caracteres; más de esto no es un documento. */
    public const MAX_NUMBER_LENGTH = 20;
    /** Política vigente del documento del pagador (definida por el SDK). */
    public static function policy(): PayerDocumentPolicy
    {
        return PayerDocumentPolicy::default();
    }
    public static function invalidMessage(): string
    {
        return \function_exists('__') ? \__('Debes ingresar un tipo y número de documento válido para pagar con LatinPay.', 'ltp-payments-for-woocommerce') : 'Debes ingresar un tipo y número de documento válido para pagar con LatinPay.';
    }
    public static function incompleteMessage(): string
    {
        return \function_exists('__') ? \__('Debes ingresar tanto el tipo como el número de documento, o dejar ambos vacíos.', 'ltp-payments-for-woocommerce') : 'Debes ingresar tanto el tipo como el número de documento, o dejar ambos vacíos.';
    }
    /**
     * Valida y resuelve el documento contra la política vigente (o la inyectada en pruebas).
     */
    public static function resolve(mixed $type, mixed $number, ?Money $amount, ?PayerDocumentPolicy $policy = null): \LTPPayments\WooCommerce\Orders\PayerDocumentResult
    {
        $policy ??= self::policy();
        $typeEmpty = $type === null || is_scalar($type) && trim((string) $type) === '';
        $numberSanitized = is_scalar($number) ? self::sanitizeNumber((string) $number) : '';
        $numberEmpty = $number === null || is_scalar($number) && $numberSanitized === '';
        $docType = null;
        $malformed = \false;
        if (!$typeEmpty) {
            $typeText = is_scalar($type) ? trim((string) $type) : '';
            if (preg_match('/^\d{1,2}$/', $typeText) === 1 && in_array((int) $typeText, self::TYPES, \true)) {
                $docType = (int) $typeText;
            } else {
                $malformed = \true;
            }
        }
        $docNumber = null;
        if (!$numberEmpty) {
            if (is_scalar($number) && mb_strlen($numberSanitized) <= self::MAX_NUMBER_LENGTH) {
                $docNumber = $numberSanitized;
            } else {
                $malformed = \true;
            }
        }
        if ($malformed) {
            return \LTPPayments\WooCommerce\Orders\PayerDocumentResult::invalid(self::invalidMessage());
        }
        if ($amount === null) {
            if ($docType !== null && $docNumber !== null) {
                return \LTPPayments\WooCommerce\Orders\PayerDocumentResult::ok(['type' => $docType, 'number' => $docNumber]);
            }
            if ($docType !== null || $docNumber !== null) {
                return \LTPPayments\WooCommerce\Orders\PayerDocumentResult::invalid(self::incompleteMessage());
            }
            return $policy->mode() === PayerDocumentMode::Optional ? \LTPPayments\WooCommerce\Orders\PayerDocumentResult::ok(null) : \LTPPayments\WooCommerce\Orders\PayerDocumentResult::invalid(self::invalidMessage());
        }
        return match ($policy->check($docType, $docNumber, $amount)) {
            PayerDocumentCheck::Ok => \LTPPayments\WooCommerce\Orders\PayerDocumentResult::ok($docType !== null && $docNumber !== null ? ['type' => $docType, 'number' => $docNumber] : null),
            PayerDocumentCheck::Missing => \LTPPayments\WooCommerce\Orders\PayerDocumentResult::invalid(self::invalidMessage()),
            PayerDocumentCheck::Incomplete => \LTPPayments\WooCommerce\Orders\PayerDocumentResult::invalid(self::incompleteMessage()),
        };
    }
    /**
     * Lee y valida el tipo y el número tal como llegan del formulario.
     *
     * @return array{type: int, number: string}|null `null` si no es un documento válido.
     */
    public static function parse(mixed $type, mixed $number): ?array
    {
        if (!is_scalar($type) || !is_scalar($number)) {
            return null;
        }
        $typeText = trim((string) $type);
        if (preg_match('/^\d{1,2}$/', $typeText) !== 1) {
            return null;
        }
        $docType = (int) $typeText;
        $docNumber = self::sanitizeNumber((string) $number);
        if (!in_array($docType, self::TYPES, \true) || $docNumber === '' || mb_strlen($docNumber) > self::MAX_NUMBER_LENGTH) {
            return null;
        }
        return ['type' => $docType, 'number' => $docNumber];
    }
    private static function sanitizeNumber(string $raw): string
    {
        return trim(\function_exists('sanitize_text_field') ? \sanitize_text_field($raw) : \wp_strip_all_tags($raw));
    }
    /** Guarda el documento en el pedido (sin guardar el pedido: lo guarda WooCommerce al terminar el checkout). */
    public static function remember(object $order, int $type, string $number): void
    {
        if (method_exists($order, 'update_meta_data')) {
            $order->update_meta_data(self::META_TYPE, (string) $type);
            $order->update_meta_data(self::META_NUMBER, $number);
        }
    }
    /**
     * Borra el documento del pedido y lo guarda.
     *
     * @return bool `true` si había algo que borrar.
     */
    public static function forget(object $order): bool
    {
        if (!method_exists($order, 'get_meta') || !method_exists($order, 'delete_meta_data')) {
            return \false;
        }
        $had = \false;
        foreach ([self::META_TYPE, self::META_NUMBER] as $key) {
            $value = $order->get_meta($key);
            if ($value !== '' && $value !== null && $value !== \false) {
                $order->delete_meta_data($key);
                $had = \true;
            }
        }
        if ($had && method_exists($order, 'save')) {
            $order->save();
        }
        return $had;
    }
    /** Borra el documento del pedido con ese ID, si existe. */
    public static function forgetFor(int $orderId): bool
    {
        if ($orderId <= 0 || !\function_exists('wc_get_order') && !\function_exists('LTPPaymentsVendor\wc_get_order')) {
            return \false;
        }
        $order = \wc_get_order($orderId);
        return is_object($order) && self::forget($order);
    }
    /**
     * Desinstalar con borrado de datos: borra esas metas de TODOS los pedidos del sitio, en la tabla de metas de entradas y en
     * la de HPOS (si existe).
     */
    public static function deleteAll(\LTPPayments\WooCommerce\Orders\Database $database): void
    {
        $keys = [self::META_TYPE, self::META_NUMBER];
        $database->execute('DELETE FROM ' . $database->table('postmeta') . ' WHERE meta_key IN (%s, %s)', $keys);
        $hpos = $database->table('wc_orders_meta');
        if ($database->fetchAll('SHOW TABLES LIKE %s', [$hpos]) !== []) {
            $database->execute('DELETE FROM ' . $hpos . ' WHERE meta_key IN (%s, %s)', $keys);
        }
    }
}
