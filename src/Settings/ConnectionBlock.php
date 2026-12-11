<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Settings;

use LTPPayments\WooCommerce\Connection\ConnectionState;
use LTPPayments\WooCommerce\Connection\ConnectionStatus;
/**
 * El bloque de estado de la conexión para la página de ajustes: estado («Sin conectar», «Conectada, verificando webhook»,
 * «Conectada»…), avisos y los botones «Conectar con LatinPay» / «Reconectar» y «Desconectar». Todo lo que se imprime va
 * escapado aquí.
 *
 * Los botones son ENLACES con nonce (los genera `Connection`) y no formularios, porque este bloque va dentro del formulario
 * de ajustes de WooCommerce y los formularios no se anidan. «Desconectar» es solo local: no llama a Core ni revoca la
 * credencial (FL14); el texto lo dice.
 */
final class ConnectionBlock
{
    /**
     * @param string $stateLabel El estado en texto (de `Connection`).
     * @param string|null $noticeText El aviso que corresponde al estado (vencimiento, reconectar…), si lo hay.
     * @param int|null $pendingMinutes Minutos que le quedan al «Conectar» pendiente de este administrador, o `null`.
     * @param string|null $secretOrigin De dónde sale el secreto que cifra la llave (de `Connection`), o `null` para no mostrarlo.
     */
    public static function html(ConnectionStatus $status, string $stateLabel, ?string $noticeText, ?int $pendingMinutes, string $connectUrl, string $disconnectUrl, ?string $secretOrigin = null): string
    {
        $html = '<div class="ltp-payments-connection">';
        $html .= '<p><strong>' . \esc_html__('Estado:', 'ltp-payments-for-woocommerce') . '</strong> ' . \esc_html($stateLabel) . '</p>';
        if ($secretOrigin !== null && $secretOrigin !== '') {
            $html .= '<p class="description ltp-payments-secret-origin"><strong>' . \esc_html__('Cifrado:', 'ltp-payments-for-woocommerce') . '</strong> ' . \esc_html($secretOrigin) . '</p>';
        }
        if ($noticeText !== null && $noticeText !== '') {
            $html .= '<p class="description">' . \esc_html($noticeText) . '</p>';
        }
        if ($pendingMinutes !== null) {
            $html .= '<p class="description">' . \esc_html(\sprintf(
                /* translators: %d: minutos que le quedan a la conexión pendiente. */
                \_n('Conexión pendiente: termina la autorización en el Portal de LatinPay (queda %d minuto). Si el Portal te mostró un código, pégalo abajo.', 'Conexión pendiente: termina la autorización en el Portal de LatinPay (quedan %d minutos). Si el Portal te mostró un código, pégalo abajo.', $pendingMinutes, 'ltp-payments-for-woocommerce'),
                $pendingMinutes
            )) . '</p>';
        }
        $connectLabel = $status->state === ConnectionState::NotConnected ? \__('Conectar con LatinPay', 'ltp-payments-for-woocommerce') : \__('Reconectar', 'ltp-payments-for-woocommerce');
        // En otra pestaña: el administrador no abandona su tienda; al volver, `connect-tab.js` recarga esta página.
        $html .= '<p><a class="button button-primary" href="' . \esc_url($connectUrl) . '" target="_blank" rel="noopener noreferrer"' . ' data-ltp-payments-connect="1">' . \esc_html($connectLabel) . '</a>';
        if ($status->state !== ConnectionState::NotConnected) {
            $html .= ' <a class="button" href="' . \esc_url($disconnectUrl) . '">' . \esc_html__('Desconectar', 'ltp-payments-for-woocommerce') . '</a>';
        }
        $html .= '</p>';
        $html .= '<p class="description">' . \esc_html__('LatinPay se abre en otra pestaña. Al terminar la autorización, vuelve a esta pestaña: se actualiza sola.', 'ltp-payments-for-woocommerce') . '</p>';
        if ($status->state !== ConnectionState::NotConnected) {
            $html .= '<p class="description">' . \esc_html__('Desconectar solo afecta a esta tienda: deshabilita el método de pago y borra la llave guardada aquí, pero no revoca la credencial. Revócala desde tu Portal de LatinPay si ya no la usas.', 'ltp-payments-for-woocommerce') . '</p>';
        }
        return $html . '</div>';
    }
    /**
     * El campo de contingencia (DECISIONES 3.3): si el retorno del navegador falla, el Portal muestra el código y aquí se pega.
     * Es un formulario propio (POST a `admin-post.php` con nonce): solo se dibuja FUERA de otro formulario.
     *
     * @param array<string, string> $hiddenFields `action` y nonce (de `Connection`).
     */
    public static function codeFormHtml(string $action, array $hiddenFields, string $codeField): string
    {
        $html = '<form method="post" class="ltp-payments-connect-code" action="' . \esc_url($action) . '">';
        foreach ($hiddenFields as $name => $value) {
            $html .= '<input type="hidden" name="' . \esc_attr($name) . '" value="' . \esc_attr($value) . '">';
        }
        $html .= '<p><label for="ltp-payments-code">' . \esc_html__('Código de autorización del Portal', 'ltp-payments-for-woocommerce') . '</label><br>';
        $html .= '<input type="text" id="ltp-payments-code" class="regular-text code" name="' . \esc_attr($codeField) . '" autocomplete="off" spellcheck="false" required> ';
        $html .= '<button type="submit" class="button">' . \esc_html__('Conectar con este código', 'ltp-payments-for-woocommerce') . '</button></p>';
        return $html . '</form>';
    }
}
