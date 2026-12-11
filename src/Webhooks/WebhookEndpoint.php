<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

use LTPPayments\WooCommerce\Connection\Clock;
use LTPPayments\WooCommerce\Connection\Connection;
use LTPPayments\WooCommerce\Connection\ConnectionState;
use LTPPayments\WooCommerce\Connection\EventKind;
use LTPPayments\WooCommerce\Connection\IncomingEvent;
use LTPPayments\WooCommerce\Connection\LatinPayAccess;
use LTPPayments\WooCommerce\Connection\SystemClock;
use LTPPayments\WooCommerce\Orders\Action;
use LTPPayments\WooCommerce\Orders\ActionReason;
use LTPPayments\WooCommerce\Orders\ActionType;
use LTPPayments\WooCommerce\Orders\ChargeRepository;
use LTPPayments\WooCommerce\Orders\ChargeState;
use LTPPayments\WooCommerce\Orders\Decision;
use LTPPayments\WooCommerce\Orders\OrderLifecycle;
use LTPPayments\WooCommerce\Orders\Orders;
use LTPPayments\WooCommerce\Orders\OrderSnapshot;
use LTPPayments\WooCommerce\Orders\PaymentFactType;
/**
 * Receptor de webhooks de LatinPay (diseño §4, §7.2, F3).
 * Ruta REST única: `POST /wp-json/ltp-payments/v1/webhook`.
 * La autenticidad se verifica mediante firma Ed25519 v4 del SDK. Jamás responde 4xx a un aviso con firma válida.
 */
final class WebhookEndpoint
{
    public const ROUTE_NAMESPACE = 'ltp-payments/v1';
    public const ROUTE = '/webhook';
    /** Un aviso sin enlazar que lleva más de estas horas sin aplicarse deja una alerta (mantenimiento diario). */
    public const STALE_ORPHAN_HOURS = 24;
    private static ?self $instance = null;
    private ?\LTPPayments\WooCommerce\Webhooks\RejectionLog $rejectionLog;
    public function __construct(private readonly ?LatinPayAccess $access = null, private readonly ?\LTPPayments\WooCommerce\Webhooks\WebhookStores $stores = null, private readonly ?ChargeRepository $charges = null, private readonly ?OrderLifecycle $lifecycle = null, private readonly ?Clock $clock = null, ?\LTPPayments\WooCommerce\Webhooks\RejectionLog $rejectionLog = null)
    {
        $this->rejectionLog = $rejectionLog;
    }
    public static function register(?LatinPayAccess $access = null, ?\LTPPayments\WooCommerce\Webhooks\WebhookStores $stores = null, ?ChargeRepository $charges = null, ?OrderLifecycle $lifecycle = null, ?Clock $clock = null): self
    {
        $endpoint = new self($access, $stores, $charges, $lifecycle, $clock);
        $endpoint->registerHooks();
        self::$instance = $endpoint;
        return $endpoint;
    }
    public static function instance(): self
    {
        if (self::$instance === null) {
            throw new \LogicException('WebhookEndpoint no se ha registrado todavía.');
        }
        return self::$instance;
    }
    public function registerHooks(): void
    {
        add_action('rest_api_init', [$this, 'registerRoute']);
        add_action('ltp_payments_charge_linked', [$this, 'drainPendingFor']);
    }
    public function registerRoute(): void
    {
        register_rest_route(self::ROUTE_NAMESPACE, self::ROUTE, ['methods' => 'POST', 'callback' => [$this, 'handle'], 'permission_callback' => [$this, 'allowSignedRequests']]);
    }
    /**
     * Permiso de la ruta: es PÚBLICA a propósito.
     *
     * Quien llama es el servidor de LatinPay, no un usuario de WordPress: no hay sesión, cookie ni nonce contra los que
     * comprobar permisos. La autenticación real es la firma Ed25519 v4 del aviso, que {@see self::handle()} verifica con el
     * SDK antes de hacer nada; un aviso sin firma válida solo deja un rechazo en el registro y recibe 4xx. No se mueve la
     * verificación aquí porque exigiría responder con `WP_Error` (otro formato) y el verificador consume el nonce de cada
     * evento: verificarlo dos veces haría fallar el segundo intento por repetición.
     */
    public function allowSignedRequests(): bool
    {
        return \true;
    }
    /**
     * Atiende la petición HTTP del webhook.
     *
     * @param object $request Instancia de `WP_REST_Request`.
     * @return object Instancia de `WP_REST_Response`.
     */
    public function handle(object $request): object
    {
        $access = $this->access ?? Connection::access();
        $rawBody = method_exists($request, 'get_body') ? (string) $request->get_body() : '';
        // WordPress entrega los nombres como `x_latinpay_event` y los valores como listas: el SDK espera `x-latinpay-event`.
        $headers = \LTPPayments\WooCommerce\Webhooks\WebhookHeaders::fromWordPress(method_exists($request, 'get_headers') ? (array) $request->get_headers() : []);
        $verdict = $access->verifier()->verify($headers, $rawBody);
        if (!$verdict->ok) {
            $this->rejections()->rejected($verdict->httpStatus, $verdict->reason);
            return $this->response(null, $verdict->httpStatus);
        }
        /** @var IncomingEvent $event */
        $event = $verdict->event;
        $status = $this->processEvent($event, $rawBody);
        return $this->response(['status' => $status === 200 ? 'ok' : 'error'], $status);
    }
    /**
     * Procesa un evento ya verificado (FL3/FL4).
     *
     * Orden: se decide con el libro de pagos SIN escribirlo, se aplican los efectos al pedido y, SOLO si todo salió bien, se
     * anota el libro y se marca el evento como procesado. Si algo falla en medio se responde 503 y el reintento de Core vuelve
     * a pasar por la decisión (no ve un «ya registrado» que lo convierta en no-op y pierda el pago).
     *
     * @return int Código HTTP de respuesta (200 para confirmar a Core, 503 para reintentar).
     */
    public function processEvent(IncomingEvent $event, string $rawBody): int
    {
        $stores = $this->stores();
        $charges = $this->charges ?? Orders::instance()->repository();
        $lifecycle = $this->lifecycle ?? Orders::instance()->lifecycle();
        $clock = $this->clock ?? new SystemClock();
        // 1. Eventos informativos o de control
        if ($event->kind === EventKind::Unknown) {
            $stores->events->markIgnored($event->eventId, 'unknown');
            return 200;
        }
        // El aviso de prueba que Core envía tras «Conectar»: la conexión pasa de «verificando webhook» a «conectada» (FL16).
        if ($event->kind === EventKind::WebhookTest) {
            Connection::markWebhookVerified();
            $stores->events->markProcessed($event->eventId);
            return 200;
        }
        if ($event->kind === EventKind::CredentialRevoked) {
            Connection::markRevoked();
            $stores->events->markProcessed($event->eventId);
            return 200;
        }
        if ($event->receivableId === null) {
            $stores->events->markIgnored($event->eventId, 'no_receivable_id');
            return 200;
        }
        // 2. Buscar el cobro asociado
        $charge = $charges->findByReceivable($event->receivableId);
        // Los avisos de borrado de un cobro que esta tienda no conoce (de otra tienda o del comercio entero, o de un cobro que ya se
        // reemplazó) no se encolan: un borrado nunca llega antes de que el cobro se enlace, y esperarlo solo levantaría una alerta
        // `orphan_event_stale` por cada aviso ajeno. Se descartan con 200 (FL3). Lo mismo vale al reintentar los guardados.
        if ($charge === null && ($event->kind === EventKind::ReceivableDeleted || $event->kind === EventKind::ReceivableDeletionScheduled)) {
            $stores->events->markIgnored($event->eventId, 'unknown_receivable');
            return 200;
        }
        // Si no está enlazado aún (carrera: el webhook llegó antes de la respuesta del POST)
        if ($charge === null) {
            $stores->events->queueOrphan($event->eventId, $event->kind->value, $event->receivableId, $rawBody);
            return 200;
            // Responde 200 para no forzar reintentos fallidos innecesarios
        }
        // Tienda desconectada (§6.5, FL14): solo se ignora en silencio lo que ya no puede cambiar nada, un cobro PAGADO. Un
        // cobro «vencido» puede serlo solo por el reloj local (OrderScheduler), así que se procesa igual.
        $access = $this->access ?? Connection::access();
        $disconnected = $access->status()->state === ConnectionState::NotConnected;
        if ($disconnected && $charge->state === ChargeState::Paid) {
            $stores->events->markIgnored($event->eventId, 'disconnected_paid_charge');
            return 200;
        }
        // 3. Adquirir cerrojo por pedido
        $lock = $charges->acquireLock($charge->orderId, $clock->now(), 30);
        if ($lock === null) {
            // Pedido bloqueado por otro proceso: 503 para que Core reintente
            return 503;
        }
        try {
            // 4. Adaptar el evento a PaymentFact
            $fact = \LTPPayments\WooCommerce\Webhooks\WebhookEventAdapter::toPaymentFact($event);
            if ($fact === null) {
                $stores->events->markIgnored($event->eventId, 'unsupported_event');
                $charges->releaseLock($lock);
                return 200;
            }
            $order = function_exists('wc_get_order') ? wc_get_order($charge->orderId) : null;
            $order = is_object($order) ? $order : null;
            // `wc_get_order` devuelve también los pedidos en la papelera: para decidir cuentan como inexistentes, y un
            // pago sobre ellos solo deja alerta (no se marca el cobro como aplicado en silencio).
            if ($order !== null && method_exists($order, 'get_status') && $order->get_status() === 'trash') {
                $order = null;
            }
            $orderSnapshot = $order !== null ? $lifecycle->snapshot($order) : null;
            // 5. Libro de pagos por payment_id (§4.2): se DECIDE ahora, se ESCRIBE al final.
            $ledgerRecord = null;
            if ($fact->type === PaymentFactType::Succeeded || $fact->type === PaymentFactType::Reversed) {
                $previousEntry = $stores->ledger->entryFor($event->paymentId ?? '');
                $incomingEntry = $fact->type === PaymentFactType::Succeeded ? \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Succeeded : \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Reversed;
                $ledgerVerdict = (new \LTPPayments\WooCommerce\Webhooks\PaymentLedgerRules())->evaluate($previousEntry, $incomingEntry);
                if ($ledgerVerdict->action === \LTPPayments\WooCommerce\Webhooks\LedgerAction::RecordOnly) {
                    // Reversa antes del pago: solo se anota, el pedido no se toca.
                    $stores->ledger->record(\LTPPayments\WooCommerce\Webhooks\LedgerEntry::Reversed, $fact);
                    $stores->events->markProcessed($event->eventId);
                    $charges->releaseLock($lock);
                    return 200;
                }
                // Un `succeeded` repetido cuyo pedido sigue esperando sin pagar: el pago quedó anotado pero no aplicado (un
                // fallo a medias de una versión anterior o una referencia que no cuadraba). Vuelve a pasar por la decisión.
                $retryStuckPayment = $previousEntry === \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Succeeded && $incomingEntry === \LTPPayments\WooCommerce\Webhooks\LedgerEntry::Succeeded && $orderSnapshot !== null && $orderSnapshot->status->isWaiting() && !$orderSnapshot->isAlreadyPaid();
                if ($ledgerVerdict->action === \LTPPayments\WooCommerce\Webhooks\LedgerAction::NoOp && !$retryStuckPayment) {
                    $stores->events->markProcessed($event->eventId);
                    $charges->releaseLock($lock);
                    return 200;
                }
                $ledgerRecord = $ledgerVerdict->record;
            }
            // 6. Las acciones sobre el pedido
            $closesCharge = \false;
            if ($event->merchantReference !== null && $event->merchantReference !== $charge->merchantReference) {
                // El aviso es auténtico, pero no es de ESTE pedido según su referencia: nunca se completa (FL19).
                $actions = $this->referenceMismatch($orderSnapshot, $event, $charge->merchantReference);
            } elseif ($fact->type === PaymentFactType::Succeeded && $order !== null && self::alreadyApplied($order, $fact->paymentId)) {
                // El pago ya se aplicó a este pedido en un intento anterior que no llegó a terminar: solo se completa lo que faltó.
                $lifecycle->finishPaid($order, $charge->orderId);
                $actions = [];
            } else {
                $actions = (new Decision())->decide($orderSnapshot, $charge->snapshot(), $fact);
                $closesCharge = $fact->type === PaymentFactType::Deleted;
            }
            // 7. Aplicar al pedido WooCommerce
            foreach ($actions as $action) {
                $lifecycle->apply($order, $action, $event->receivableId, $event->paymentId);
            }
            // `receivable.deleted`: el cobro ya no existe en Core. Se cierra aunque el pedido no pueda cancelarse (ya cerrado, en la
            // papelera, pagado a mano o inexistente) y `Decision` solo lo ignore; si no, quedaría `active` o `deletion_scheduled` hasta
            // vencer (un cobro pagado no cambia: `markState` no pisa `paid`).
            if ($closesCharge) {
                $charges->markState($charge->orderId, ChargeState::Cancelled, $clock->now());
            }
            // Con la tienda desconectada, un pago de un cobro sin pagar siempre deja alerta (después de aplicar: completar un
            // pedido cierra sus alertas anteriores).
            if ($disconnected && $fact->type === PaymentFactType::Succeeded) {
                $lifecycle->apply($order, new Action(ActionType::Alert, ActionReason::PaymentWhileDisconnected, ['payment_id' => (string) $event->paymentId, 'receivable_id' => $event->receivableId]), $event->receivableId, $event->paymentId);
            }
            // 8. Solo ahora, con los efectos aplicados, el libro y el evento.
            if ($ledgerRecord !== null) {
                $stores->ledger->record($ledgerRecord, $fact);
            }
            $stores->events->markProcessed($event->eventId);
            $charges->releaseLock($lock);
            return 200;
        } catch (\Throwable $e) {
            $charges->releaseLock($lock);
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->error('Error al aplicar evento de webhook en pedido #' . $charge->orderId . ': ' . $e->getMessage(), ['source' => 'ltp-payments']);
            }
            return 503;
        }
    }
    /**
     * Drena los eventos huérfanos que hayan llegado antes de que el cobro se enlazara (§4.1).
     */
    public function drainPendingFor(string $receivableId): int
    {
        $stores = $this->stores();
        $drained = 0;
        foreach ($stores->events->pendingFor($receivableId) as $stored) {
            if ($this->retryStored($stored)) {
                $drained++;
            }
        }
        return $drained;
    }
    /**
     * Mantenimiento diario (local, sin red): reintenta TODOS los avisos que siguen sin enlazar (un drenado que falló, un
     * cobro que se enlazó sin disparar el drenado…) y deja una alerta por los que llevan más de
     * {@see self::STALE_ORPHAN_HOURS} horas sin poder aplicarse.
     *
     * @return int Cuántos se aplicaron.
     */
    public function retryPendingLinks(): int
    {
        $stores = $this->stores();
        $clock = $this->clock ?? new SystemClock();
        $applied = 0;
        foreach ($stores->events->allPending() as $stored) {
            if ($this->retryStored($stored)) {
                $applied++;
            }
        }
        $limit = $clock->now()->modify('-' . self::STALE_ORPHAN_HOURS . ' hours');
        foreach ($stores->events->allPending() as $stored) {
            if ($stored->createdAt === null || $stored->createdAt > $limit) {
                continue;
            }
            $this->alertStale($stored);
        }
        return $applied;
    }
    /** Vuelve a procesar un aviso guardado. `true` si quedó aplicado o descartado (ya no está pendiente). */
    private function retryStored(\LTPPayments\WooCommerce\Webhooks\StoredEvent $stored): bool
    {
        if ($stored->rawBody === null) {
            return \false;
        }
        $access = $this->access ?? Connection::access();
        $event = $access->verifier()->parseStored($stored->eventType, $stored->eventId, $stored->rawBody);
        if ($event === null) {
            return \false;
        }
        return $this->processEvent($event, $stored->rawBody) === 200 && $this->stores()->events->stateOf($stored->eventId)?->isProcessed() === \true;
    }
    private function alertStale(\LTPPayments\WooCommerce\Webhooks\StoredEvent $stored): void
    {
        $charges = $this->charges ?? Orders::instance()->repository();
        $lifecycle = $this->lifecycle ?? Orders::instance()->lifecycle();
        $order = null;
        if ($stored->receivableId !== null && function_exists('wc_get_order')) {
            $charge = $charges->findByReceivable($stored->receivableId);
            $found = $charge !== null ? wc_get_order($charge->orderId) : null;
            $order = is_object($found) ? $found : null;
        }
        $lifecycle->apply($order, new Action(ActionType::Alert, ActionReason::OrphanEventStale, ['event_id' => $stored->eventId, 'event_type' => $stored->eventType, 'receivable_id' => (string) $stored->receivableId]), $stored->receivableId);
    }
    /**
     * El `merchant_reference` del aviso no es el del cobro: el pedido que espera queda en espera con alerta; uno que ya no
     * espera (pagado, cerrado) no cambia de estado, solo nota y alerta.
     *
     * @return list<Action>
     */
    private function referenceMismatch(?OrderSnapshot $order, IncomingEvent $event, string $chargeReference): array
    {
        $data = ['payment_id' => (string) $event->paymentId, 'receivable_id' => (string) $event->receivableId, 'event_reference' => (string) $event->merchantReference, 'charge_reference' => $chargeReference];
        if ($order !== null && $order->status->isWaiting() && !$order->isAlreadyPaid()) {
            // `update_status` no deja nota si el estado no cambia (ya estaba en espera): la nota va aparte.
            return [new Action(ActionType::Hold, ActionReason::ReferenceMismatch, $data), new Action(ActionType::Note, ActionReason::ReferenceMismatch, $data)];
        }
        return [new Action(ActionType::Alert, ActionReason::ReferenceMismatch, $data)];
    }
    /** ¿El pedido ya figura pagado con ESTE `payment_id` (lo puso `payment_complete` como `transaction_id`)? */
    private static function alreadyApplied(object $order, ?string $paymentId): bool
    {
        if ($paymentId === null || $paymentId === '' || !method_exists($order, 'get_transaction_id') || !method_exists($order, 'is_paid')) {
            return \false;
        }
        return (bool) $order->is_paid() && (string) $order->get_transaction_id() === $paymentId;
    }
    private function stores(): \LTPPayments\WooCommerce\Webhooks\WebhookStores
    {
        return $this->stores ?? throw new \LogicException('WebhookEndpoint sin almacenes: se registra con Webhooks::register().');
    }
    private function rejections(): \LTPPayments\WooCommerce\Webhooks\RejectionLog
    {
        return $this->rejectionLog ??= new \LTPPayments\WooCommerce\Webhooks\RejectionLog($this->clock ?? new SystemClock());
    }
    private function response(mixed $data, int $status): object
    {
        if (class_exists('\WP_REST_Response')) {
            return new \WP_REST_Response($data, $status);
        }
        return new class($data, $status)
        {
            public function __construct(public mixed $data, public int $status)
            {
            }
        };
    }
}
