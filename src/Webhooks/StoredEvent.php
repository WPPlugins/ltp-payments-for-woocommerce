<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

/** Un evento guardado en la cola de huérfanos: su cuerpo crudo se vuelve a procesar al enlazar el cobro. */
final readonly class StoredEvent
{
    public function __construct(
        public string $eventId,
        public string $eventType,
        public ?string $receivableId,
        public ?string $rawBody,
        public \LTPPayments\WooCommerce\Webhooks\EventState $state,
        /** Cuándo llegó por primera vez (para avisar de los que llevan demasiado esperando). */
        public ?\DateTimeImmutable $createdAt = null
    )
    {
    }
}
