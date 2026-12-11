<?php
/**
 * Desinstalación de LTP Payments for WooCommerce.
 *
 * Solo comprueba que WordPress está desinstalando el plugin y delega en la clase de la raíz de composición. SINTAXIS DE
 * PHP 7.4, igual que el archivo principal: con PHP anterior a 8.2 no carga nada de `src/` ni lanza un error fatal.
 *
 * Aunque no se pueda cargar `src/` (PHP anterior a 8.2 o sin `vendor/`), la llave privada cifrada y la conexión a medias
 * (lleva el `code_verifier`) se borran igual, directamente con `delete_option()`: nunca se quedan en la base tras desinstalar.
 * Los nombres son los de `Connection\EncryptedKeyStore::OPTION` y `Connection\PendingConnections::OPTION` (lo fija una prueba).
 *
 * @package LTPPayments\WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$ltp_payments_wipe_keys = static function () {
	$options = array( 'ltp_payments_private_key', 'ltp_payments_connect_pending' );
	$wipe    = static function () use ( $options ) {
		foreach ( $options as $option ) {
			delete_option( $option );
		}
	};

	if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
			switch_to_blog( (int) $site_id );
			$wipe();
			restore_current_blog();
		}
		return;
	}

	$wipe();
};

if ( version_compare( PHP_VERSION, '8.2.0', '<' ) ) {
	$ltp_payments_wipe_keys();
	return;
}

$ltp_payments_autoload = dirname( __FILE__ ) . '/vendor/autoload.php';
if ( ! is_readable( $ltp_payments_autoload ) ) {
	$ltp_payments_wipe_keys();
	return;
}

require_once $ltp_payments_autoload;

\LTPPayments\WooCommerce\Plugin::uninstall();
