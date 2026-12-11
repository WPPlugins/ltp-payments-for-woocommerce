<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/**
 * El HTML de los avisos de entorno. Todo lo que se imprime va escapado aquí; el resto del plugin no arma HTML de estos avisos.
 */
final class NoticeView
{
    /**
     * Un aviso de administrador de WordPress (`notice notice-error|notice-warning`).
     *
     * @param string|null $dismissUrl La dirección (con nonce) que guarda que el usuario lo descartó, o `null` si no se puede
     *        descartar. Con ella el aviso es `is-dismissible` y la «X» llama a esa dirección (ver `dismiss-notice.js`).
     */
    public static function notice(\LTPPayments\WooCommerce\Environment\Severity $severity, string $text, ?string $dismissUrl): string
    {
        $class = $severity === \LTPPayments\WooCommerce\Environment\Severity::Error ? 'notice-error' : 'notice-warning';
        $dismiss = $dismissUrl !== null ? ' is-dismissible' : '';
        $data = $dismissUrl !== null ? ' data-ltp-payments-dismiss="' . \esc_url($dismissUrl) . '"' : '';
        return \sprintf('<div class="notice %1$s%2$s ltp-payments-notice"%3$s><p><strong>%4$s</strong> %5$s</p></div>', \esc_attr($class), $dismiss, $data, \esc_html__('LTP Payments for WooCommerce:', 'ltp-payments-for-woocommerce'), \esc_html($text));
    }
    /**
     * El bloque PERSISTENTE de la página de ajustes: no se puede descartar y lista todos los hallazgos. Sin hallazgos,
     * devuelve una cadena vacía.
     *
     * @param list<array{severity: Severity, text: string}> $items
     */
    public static function persistentBlock(array $items): string
    {
        if ($items === []) {
            return '';
        }
        $html = '<div class="ltp-payments-environment">';
        foreach ($items as $item) {
            $class = $item['severity'] === \LTPPayments\WooCommerce\Environment\Severity::Error ? 'notice-error' : 'notice-warning';
            $html .= \sprintf('<div class="notice %1$s inline"><p>%2$s</p></div>', \esc_attr($class), \esc_html($item['text']));
        }
        return $html . '</div>';
    }
}
