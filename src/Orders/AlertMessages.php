<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

/** Textos en español para las notas de pedido y la lista «Requiere atención» (diseño §4.3, §7.3, §7.8). */
final class AlertMessages
{
    public static function title(\LTPPayments\WooCommerce\Orders\AlertKind $kind): string
    {
        return match ($kind) {
            \LTPPayments\WooCommerce\Orders\AlertKind::AmountMismatch => __('Importe del pago no coincide con el pedido', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::PossibleDoublePayment => __('Posible doble pago recibido', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::PaymentOnClosedOrder => __('Pago recibido en pedido cerrado o cancelado', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::PaymentWithoutOrder => __('Pago recibido sin pedido asociado (huérfano)', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::SupersededCodePaid => __('Se pagó un código de cobro anterior (reemplazado)', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::ReversedOnPaidOrder => __('Reversa recibida en pedido pagado', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::ReversedAfterDelivery => __('Reversa recibida en pedido ya entregado/completado', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::ReversedOnClosedOrder => __('Reversa recibida en pedido cerrado', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::ExpiredUnconfirmed => __('Código vencido sin confirmación de pago', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::ChargeMismatch => __('Total o moneda modificado con cobro activo', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::OrderClosedWithLiveCharge => __('Pedido cerrado con cobro activo', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::CreationRateLimited => __('Límite de peticiones alcanzado en LatinPay', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::CreationLimitExceeded => __('Cupo de cobros excedido en LatinPay', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::CreationUnavailable => __('Servicio LatinPay no disponible al crear cobro', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::CreationNeedsReconnect => __('Credencial de LatinPay rechazada: requiere reconectar', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::ReferenceMismatch => __('El aviso de pago no corresponde a la referencia del pedido', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::PaymentWhileDisconnected => __('Pago recibido con la tienda desconectada de LatinPay', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::OrphanEventStale => __('Aviso de LatinPay sin aplicar desde hace más de 24 horas', 'ltp-payments-for-woocommerce'),
        };
    }
    /**
     * @param array<string, string> $details
     */
    public static function description(\LTPPayments\WooCommerce\Orders\AlertKind $kind, array $details = []): string
    {
        $expected = $details['expected'] ?? '';
        $received = $details['received'] ?? '';
        $paymentId = $details['payment_id'] ?? '';
        return match ($kind) {
            \LTPPayments\WooCommerce\Orders\AlertKind::AmountMismatch => sprintf(
                /* translators: 1: monto recibido, 2: monto esperado. */
                __('Se recibió un pago de %1$s pero el pedido esperaba %2$s. El pedido se mantuvo en espera.', 'ltp-payments-for-woocommerce'),
                $received !== '' ? $received : __('monto recibido', 'ltp-payments-for-woocommerce'),
                $expected !== '' ? $expected : __('monto esperado', 'ltp-payments-for-woocommerce')
            ),
            \LTPPayments\WooCommerce\Orders\AlertKind::PossibleDoublePayment => sprintf(
                /* translators: %s: ID del pago. */
                __('Llegó una confirmación de pago (ID: %s) para un pedido que ya figuraba como pagado.', 'ltp-payments-for-woocommerce'),
                $paymentId !== '' ? $paymentId : '—'
            ),
            \LTPPayments\WooCommerce\Orders\AlertKind::PaymentOnClosedOrder => sprintf(
                /* translators: %s: ID del pago. */
                __('Llegó un pago (ID: %s) para un pedido cancelado o cerrado. El pedido no se resucita automáticamente.', 'ltp-payments-for-woocommerce'),
                $paymentId !== '' ? $paymentId : '—'
            ),
            \LTPPayments\WooCommerce\Orders\AlertKind::PaymentWithoutOrder => sprintf(
                /* translators: %s: ID del pago. */
                __('Se recibió el pago (ID: %s) pero no se encontró el pedido correspondiente en la tienda.', 'ltp-payments-for-woocommerce'),
                $paymentId !== '' ? $paymentId : '—'
            ),
            \LTPPayments\WooCommerce\Orders\AlertKind::SupersededCodePaid => sprintf(
                /* translators: %s: ID del pago. */
                __('El cliente pagó el código anterior reemplazado (ID pago: %s). El pedido correspondiente fue completado; verifique si existe otro pedido duplicado.', 'ltp-payments-for-woocommerce'),
                $paymentId !== '' ? $paymentId : '—'
            ),
            \LTPPayments\WooCommerce\Orders\AlertKind::ReversedOnPaidOrder => sprintf(
                /* translators: %s: ID del pago. */
                __('Se recibió una reversa (ID pago: %s) para un pedido en procesamiento. Se cambió el estado a «En espera».', 'ltp-payments-for-woocommerce'),
                $paymentId !== '' ? $paymentId : '—'
            ),
            \LTPPayments\WooCommerce\Orders\AlertKind::ReversedAfterDelivery => sprintf(
                /* translators: %s: ID del pago. */
                __('Se recibió una reversa (ID pago: %s) para un pedido completado (entregado). Revise el caso con el cliente.', 'ltp-payments-for-woocommerce'),
                $paymentId !== '' ? $paymentId : '—'
            ),
            \LTPPayments\WooCommerce\Orders\AlertKind::ReversedOnClosedOrder => sprintf(
                /* translators: %s: ID del pago. */
                __('Se recibió una reversa (ID pago: %s) para un pedido que ya estaba cerrado o cancelado.', 'ltp-payments-for-woocommerce'),
                $paymentId !== '' ? $paymentId : '—'
            ),
            \LTPPayments\WooCommerce\Orders\AlertKind::ExpiredUnconfirmed => __('El código de cobro venció sin confirmación de pago. El pedido se conserva en espera para revisión manual.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::ChargeMismatch => sprintf(
                /* translators: 1: monto esperado, 2: monto recibido. */
                __('Se detectó un cambio en el total o moneda del pedido (esperado: %1$s, actual: %2$s) mientras existía un código de cobro activo.', 'ltp-payments-for-woocommerce'),
                $expected !== '' ? $expected : '—',
                $received !== '' ? $received : '—'
            ),
            \LTPPayments\WooCommerce\Orders\AlertKind::OrderClosedWithLiveCharge => __('El pedido fue cancelado o enviado a papelera mientras el código de cobro seguía vigente.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::CreationRateLimited => __('Core rechazó la creación del cobro por exceder el límite de peticiones por minuto.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::CreationLimitExceeded => __('Core rechazó la creación del cobro por superar el cupo de monto o deudas diarias asignado.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::CreationUnavailable => self::creationUnavailableDescription($details),
            \LTPPayments\WooCommerce\Orders\AlertKind::CreationNeedsReconnect => __('LatinPay rechazó la credencial de la tienda. Se debe reconectar en los ajustes del plugin.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\AlertKind::ReferenceMismatch => sprintf(
                /* translators: 1: ID del pago, 2: referencia que trae el aviso, 3: referencia del cobro guardado. */
                __('El aviso de pago (ID: %1$s) trae la referencia «%2$s», distinta de la del cobro guardado («%3$s»). El pedido no se completó y queda en espera para revisión.', 'ltp-payments-for-woocommerce'),
                $paymentId !== '' ? $paymentId : '—',
                $details['event_reference'] ?? '—',
                $details['charge_reference'] ?? '—'
            ),
            \LTPPayments\WooCommerce\Orders\AlertKind::PaymentWhileDisconnected => sprintf(
                /* translators: %s: ID del pago. */
                __('Llegó un pago (ID: %s) de un cobro sin pagar mientras la tienda estaba desconectada de LatinPay. Revise el pedido y vuelva a conectar la tienda.', 'ltp-payments-for-woocommerce'),
                $paymentId !== '' ? $paymentId : '—'
            ),
            \LTPPayments\WooCommerce\Orders\AlertKind::OrphanEventStale => sprintf(
                /* translators: 1: ID del aviso, 2: tipo de aviso, 3: ID del cobro en LatinPay. */
                __('El aviso %1$s (%2$s) llegó antes de que su cobro quedara enlazado y lleva más de 24 horas sin poder aplicarse. Se reintenta cada día; revise el cobro %3$s.', 'ltp-payments-for-woocommerce'),
                $details['event_id'] ?? '—',
                $details['event_type'] ?? '—',
                $details['receivable_id'] ?? '—'
            ),
        };
    }
    public static function orderNote(\LTPPayments\WooCommerce\Orders\Action $action): string
    {
        $paymentId = $action->data['payment_id'] ?? '';
        $expected = $action->data['expected'] ?? '';
        $received = $action->data['received'] ?? '';
        return match ($action->reason) {
            \LTPPayments\WooCommerce\Orders\ActionReason::PaymentConfirmed => sprintf(
                /* translators: 1: monto recibido, 2: ID del pago. */
                __('LatinPay: Pago confirmado por %1$s (ID de pago: %2$s).', 'ltp-payments-for-woocommerce'),
                $received !== '' ? $received : '',
                $paymentId !== '' ? $paymentId : '—'
            ),
            \LTPPayments\WooCommerce\Orders\ActionReason::AmountMismatch => sprintf(
                /* translators: 1: monto recibido, 2: monto esperado, 3: ID del pago. */
                __('LatinPay [Alerta]: Importe distinto. Se recibió %1$s (esperado: %2$s, ID de pago: %3$s). El pedido se retiene en espera.', 'ltp-payments-for-woocommerce'),
                $received,
                $expected,
                $paymentId
            ),
            \LTPPayments\WooCommerce\Orders\ActionReason::PossibleDoublePayment => sprintf(
                /* translators: %s: ID del pago. */
                __('LatinPay [Alerta]: Posible doble pago recibido (ID de pago: %s) en un pedido ya pagado.', 'ltp-payments-for-woocommerce'),
                $paymentId
            ),
            \LTPPayments\WooCommerce\Orders\ActionReason::PaymentOnClosedOrder => sprintf(
                /* translators: 1: ID del pago, 2: monto recibido. */
                __('LatinPay [Alerta]: Pago recibido (ID de pago: %1$s, monto: %2$s) en un pedido cerrado/cancelado. No se resucita.', 'ltp-payments-for-woocommerce'),
                $paymentId,
                $received
            ),
            \LTPPayments\WooCommerce\Orders\ActionReason::PaymentWithoutOrder => sprintf(
                /* translators: %s: ID del pago. */
                __('LatinPay [Alerta]: Pago recibido sin pedido asociado (ID de pago: %s).', 'ltp-payments-for-woocommerce'),
                $paymentId
            ),
            \LTPPayments\WooCommerce\Orders\ActionReason::SupersededCodePaid => sprintf(
                /* translators: %s: ID del pago. */
                __('LatinPay: Se pagó el código reemplazado de este pedido (ID de pago: %s). Pedido completado. Verifique posible cobro duplicado.', 'ltp-payments-for-woocommerce'),
                $paymentId
            ),
            \LTPPayments\WooCommerce\Orders\ActionReason::ReversalBeforePayment => sprintf(
                /* translators: %s: ID del pago. */
                __('LatinPay: Se recibió aviso de reversa antes del pago (ID de pago: %s). Registrado en el libro de pagos.', 'ltp-payments-for-woocommerce'),
                $paymentId
            ),
            \LTPPayments\WooCommerce\Orders\ActionReason::ReversedOnPaidOrder => sprintf(
                /* translators: %s: ID del pago. */
                __('LatinPay [Alerta]: Reversa recibida (ID de pago: %s). El pedido pasa a «En espera».', 'ltp-payments-for-woocommerce'),
                $paymentId
            ),
            \LTPPayments\WooCommerce\Orders\ActionReason::ReversedAfterDelivery => sprintf(
                /* translators: %s: ID del pago. */
                __('LatinPay [Alerta]: Reversa recibida (ID de pago: %s) en un pedido ya completado/entregado.', 'ltp-payments-for-woocommerce'),
                $paymentId
            ),
            \LTPPayments\WooCommerce\Orders\ActionReason::ReversedOnClosedOrder => sprintf(
                /* translators: %s: ID del pago. */
                __('LatinPay [Alerta]: Reversa recibida (ID de pago: %s) en un pedido cerrado.', 'ltp-payments-for-woocommerce'),
                $paymentId
            ),
            \LTPPayments\WooCommerce\Orders\ActionReason::ChargeExpired => __('LatinPay: El cobro venció según Core (receivable.expired). Pedido cancelado y stock repuesto.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ActionReason::ChargeCancelled => __('LatinPay: El cobro fue cancelado en LatinPay (receivable.cancelled). Pedido cancelado.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ActionReason::ChargeDeleted => __('LatinPay: Core borró el cobro (receivable.deleted). Pedido cancelado y stock repuesto.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ActionReason::ChargeDeletionScheduled => __('LatinPay: Core programó el borrado de este cobro (receivable.deletion_scheduled). El código ya no se reutiliza; el pedido sigue en espera hasta que Core confirme el borrado.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ActionReason::OrderAlreadyPaid => __('LatinPay: Aviso de cobro vencido/cancelado recibido, pero el pedido ya figura como pagado. Se mantiene el estado.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ActionReason::OrderAlreadyClosed => __('LatinPay: Aviso de cobro vencido/cancelado recibido para un pedido que ya estaba cerrado.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ActionReason::NoOrder => __('LatinPay: Aviso recibido sin acción requerida.', 'ltp-payments-for-woocommerce'),
            \LTPPayments\WooCommerce\Orders\ActionReason::ReferenceMismatch => sprintf(
                /* translators: 1: ID del pago, 2: referencia que trae el aviso, 3: referencia del cobro guardado. */
                __('LatinPay [Alerta]: El aviso de pago (ID de pago: %1$s) trae la referencia «%2$s», distinta de la del cobro («%3$s»). No se completa el pedido.', 'ltp-payments-for-woocommerce'),
                $paymentId,
                $action->data['event_reference'] ?? '',
                $action->data['charge_reference'] ?? ''
            ),
            \LTPPayments\WooCommerce\Orders\ActionReason::PaymentWhileDisconnected => sprintf(
                /* translators: %s: ID del pago. */
                __('LatinPay [Alerta]: Pago recibido (ID de pago: %s) con la tienda desconectada de LatinPay.', 'ltp-payments-for-woocommerce'),
                $paymentId
            ),
            \LTPPayments\WooCommerce\Orders\ActionReason::OrphanEventStale => sprintf(
                /* translators: %s: ID del aviso. */
                __('LatinPay [Alerta]: El aviso %s lleva más de 24 horas sin poder aplicarse a este pedido.', 'ltp-payments-for-woocommerce'),
                $action->data['event_id'] ?? ''
            ),
        };
    }
    /**
     * @param array<string, string> $details
     */
    private static function creationUnavailableDescription(array $details): string
    {
        $base = __('No se pudo conectar con LatinPay al emitir el código de pago.', 'ltp-payments-for-woocommerce');
        $reason = trim($details['reason'] ?? '');
        $httpStatus = trim($details['http_status'] ?? '');
        $requestId = trim($details['x_request_id'] ?? '');
        $parts = [];
        if ($reason !== '') {
            /* translators: %s: motivo. */
            $parts[] = sprintf(__('motivo: %s', 'ltp-payments-for-woocommerce'), $reason);
        }
        if ($httpStatus !== '') {
            /* translators: %s: código de estado HTTP. */
            $parts[] = sprintf(__('HTTP %s', 'ltp-payments-for-woocommerce'), $httpStatus);
        }
        if ($requestId !== '') {
            $parts[] = sprintf('X-Request-Id: %s', $requestId);
        } elseif ($httpStatus !== '') {
            $parts[] = __('sin X-Request-Id', 'ltp-payments-for-woocommerce');
        }
        if ($parts === []) {
            return $base;
        }
        return $base . ' (' . implode(', ', $parts) . ')';
    }
}
