<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Webhooks;

/**
 * Convierte las cabeceras de `WP_REST_Request::get_headers()` a la forma que espera el verificador del SDK.
 *
 * WordPress canonicaliza los nombres (`X-LatinPay-Event` → `x_latinpay_event`: minúsculas y `-` → `_`) y guarda cada valor
 * como lista. El SDK busca `x-latinpay-event`, así que aquí solo se cambia `_` por `-` en el nombre. Los valores se dejan
 * como vienen (el SDK acepta una lista de un solo valor y rechaza una de más).
 *
 * No se fusionan duplicados en uno: si dos nombres acaban en el mismo (`x_latinpay_event` y `x-latinpay-event`), se pasan
 * TODOS sus valores juntos en una lista, para que el SDK la vea con más de un valor y rechace el aviso por ambiguo.
 */
final class WebhookHeaders
{
    /**
     * @param array<mixed> $headers
     * @return array<string, string|list<string>>
     */
    public static function fromWordPress(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $key = str_replace('_', '-', strtolower((string) $name));
            $values = is_array($value) ? array_values($value) : [$value];
            if (array_key_exists($key, $normalized)) {
                $previous = $normalized[$key];
                $normalized[$key] = array_merge(is_array($previous) ? $previous : [$previous], $values);
                continue;
            }
            $normalized[$key] = is_array($value) ? $values : $value;
        }
        /** @var array<string, string|list<string>> $normalized */
        return $normalized;
    }
}
