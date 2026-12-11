<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Environment;

/**
 * El resultado de la prueba de Salud del sitio (`site_status_tests`, §9.1-E) a partir de los hallazgos. Lógica pura: el
 * formato es el que espera WordPress (`label`, `status`, `badge`, `description`, `actions`, `test`).
 *
 * Estado: `critical` si hay un hallazgo de gravedad «error», `recommended` si solo hay advertencias, `good` si no hay nada.
 */
final class SiteHealthResult
{
    public const TEST = 'ltp_payments_environment';
    /**
     * @param list<Finding> $findings
     * @param \Closure(Finding): string $textFor El texto (sin escapar) de cada hallazgo.
     * @return array{label: string, status: string, badge: array{label: string, color: string}, description: string, actions: string, test: string}
     */
    public static function build(array $findings, \Closure $textFor): array
    {
        $hasError = \false;
        $items = '';
        foreach ($findings as $finding) {
            $hasError = $hasError || $finding->severity === \LTPPayments\WooCommerce\Environment\Severity::Error;
            $items .= '<p>' . \esc_html($textFor($finding)) . '</p>';
        }
        if ($findings === []) {
            return ['label' => \__('El servidor cumple los requisitos de LTP Payments', 'ltp-payments-for-woocommerce'), 'status' => 'good', 'badge' => ['label' => 'LTP Payments', 'color' => 'green'], 'description' => '<p>' . \esc_html__('PHP, WordPress, WooCommerce y sodium cumplen lo que necesita el plugin.', 'ltp-payments-for-woocommerce') . '</p>', 'actions' => '', 'test' => self::TEST];
        }
        return ['label' => $hasError ? \__('El servidor no cumple los requisitos de LTP Payments', 'ltp-payments-for-woocommerce') : \__('El servidor cumple los requisitos de LatinPay, con avisos', 'ltp-payments-for-woocommerce'), 'status' => $hasError ? 'critical' : 'recommended', 'badge' => ['label' => 'LTP Payments', 'color' => $hasError ? 'red' : 'orange'], 'description' => $items, 'actions' => '', 'test' => self::TEST];
    }
}
