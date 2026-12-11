<?php
/**
 * Plugin Name: LTP Payments for WooCommerce
 * Description: Accept payments with LatinPay payment codes and receive the confirmation by webhook. Connects to the LatinPay S.A.C. payment service.
 * Version: 0.1.0
 * Author: LatinPay S.A.C.
 * Author URI: https://latinpay.pe
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * Requires Plugins: woocommerce
 * WC requires at least: 8.2
 * WC tested up to: 11.3
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ltp-payments-for-woocommerce
 * Domain Path: /languages
 *
 * "Tested up to" va SOLO en readme.txt (WordPress.org lo rechaza en esta cabecera). Probado el 2026-11-23 con
 * bin/prueba-wordpress.sh en WordPress 7.1.4 + WooCommerce 11.3.1: de ahí salen 7.1 (readme) y 11.3 (aquí y en el readme).
 *
 * @package LTPPayments\WooCommerce
 *
 * ESTE ARCHIVO SE ESCRIBE EN SINTAXIS DE PHP 7.4 (DECISIONES PH2, diseño §9.1-C).
 * PHP compila cada archivo al incluirlo: con PHP anterior a 8.2 este archivo tiene que poder analizarse para mostrar un
 * aviso en lugar de una pantalla blanca. Por eso aquí no hay tipos de propiedad, `match`, argumentos con nombre,
 * `readonly`, enums, `str_contains`, `never` ni `?->`, ni se referencia ninguna clase de `src/` ni del SDK fuera de la
 * ruta que pasa la guardia. Solo registra y delega (Regla 5.3). Lo comprueba tests/ArchitectureTest.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compara solo la parte numérica de una versión: «6.6-RC2» cuenta como 6.6.
 *
 * @param string $version Versión hallada.
 * @param string $minimum Versión mínima.
 * @return bool
 */
function ltp_payments_version_at_least( $version, $minimum ) {
	if ( 1 !== preg_match( '/^\d+(?:\.\d+)*/', (string) $version, $matches ) ) {
		return false;
	}

	return version_compare( $matches[0], $minimum, '>=' );
}

/**
 * Primera guardia: PHP, WordPress y sodium. Se evalúa al cargar el archivo, antes de tocar nada de `src/`.
 *
 * @param string $php_version Versión de PHP (PHP_VERSION).
 * @param string $wp_version Versión de WordPress.
 * @param bool   $sodium_ok ¿Existen las funciones de sodium que necesita el SDK?
 * @return array|null `null` si todo está bien; si no, ['code' => ..., 'found' => ...].
 */
function ltp_payments_environment_problem( $php_version, $wp_version, $sodium_ok ) {
	if ( version_compare( $php_version, '8.2.0', '<' ) ) {
		return array(
			'code'  => 'php_unsupported',
			'found' => (string) $php_version,
		);
	}

	if ( ! ltp_payments_version_at_least( $wp_version, '6.6' ) ) {
		return array(
			'code'  => 'wp_unsupported',
			'found' => (string) $wp_version,
		);
	}

	if ( ! $sodium_ok ) {
		return array(
			'code'  => 'sodium_missing',
			'found' => '',
		);
	}

	return null;
}

/**
 * Segunda guardia: WooCommerce activo y con la versión mínima. Solo puede comprobarse en `plugins_loaded`.
 *
 * @param string|null $wc_version `WC_VERSION`, o null si WooCommerce no está cargado.
 * @return array|null
 */
function ltp_payments_woocommerce_problem( $wc_version ) {
	if ( null === $wc_version || '' === $wc_version ) {
		return array(
			'code'  => 'wc_missing',
			'found' => '',
		);
	}

	if ( ! ltp_payments_version_at_least( $wc_version, '8.2' ) ) {
		return array(
			'code'  => 'wc_unsupported',
			'found' => (string) $wc_version,
		);
	}

	return null;
}

/**
 * El texto del aviso, ya escapado. El texto se arma aquí (y no al cargar el archivo) para traducirlo cuando WordPress
 * ya cargó los idiomas.
 *
 * @param array $problem ['code' => ..., 'found' => ...].
 * @return string
 */
function ltp_payments_problem_message( $problem ) {
	$found = isset( $problem['found'] ) ? esc_html( (string) $problem['found'] ) : '';

	switch ( $problem['code'] ) {
		case 'php_unsupported':
			/* translators: %s: versión de PHP del servidor. */
			return sprintf( esc_html__( 'LTP Payments necesita PHP 8.2 o superior; tu servidor usa %s.', 'ltp-payments-for-woocommerce' ), $found );
		case 'wp_unsupported':
			/* translators: %s: versión de WordPress. */
			return sprintf( esc_html__( 'LTP Payments necesita WordPress 6.6 o superior; tu sitio usa %s.', 'ltp-payments-for-woocommerce' ), $found );
		case 'sodium_missing':
			return esc_html__( 'LTP Payments necesita las funciones de sodium de PHP y no están disponibles en este servidor.', 'ltp-payments-for-woocommerce' );
		case 'wc_missing':
			return esc_html__( 'LTP Payments necesita que WooCommerce esté instalado y activo.', 'ltp-payments-for-woocommerce' );
		case 'wc_unsupported':
			/* translators: %s: versión de WooCommerce. */
			return sprintf( esc_html__( 'LTP Payments necesita WooCommerce 8.2 o superior; tu tienda usa %s.', 'ltp-payments-for-woocommerce' ), $found );
		case 'autoload_missing':
			return esc_html__( 'Faltan las dependencias del plugin (vendor/autoload.php). Reinstálalo desde un paquete completo.', 'ltp-payments-for-woocommerce' );
	}

	return esc_html__( 'LTP Payments no puede iniciarse en este servidor.', 'ltp-payments-for-woocommerce' );
}

/**
 * Pinta el aviso de administrador. Antes de que WooCommerce esté activo `manage_woocommerce` no existe, así que se usa
 * `activate_plugins`: quien puede activar plugins puede arreglar el entorno.
 *
 * @param array $problem Ver ltp_payments_problem_message().
 * @return void
 */
function ltp_payments_render_notice( $problem ) {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
		esc_html__( 'LTP Payments for WooCommerce:', 'ltp-payments-for-woocommerce' ),
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ya escapado en ltp_payments_problem_message().
		ltp_payments_problem_message( $problem )
	);
}

/**
 * Registra el aviso para `admin_notices`. No carga nada de `src/` ni registra la pasarela: el plugin queda inerte.
 *
 * @param array $problem Ver ltp_payments_problem_message().
 * @return void
 */
function ltp_payments_report_problem( $problem ) {
	add_action(
		'admin_notices',
		function () use ( $problem ) {
			ltp_payments_render_notice( $problem );
		}
	);
}

/**
 * Declara la compatibilidad con HPOS y con el checkout por bloques. Solo se registra tras pasar TODA la guardia.
 *
 * VERIFICAR: los identificadores 'custom_order_tables' y 'cart_checkout_blocks' y que la ruta que espera WooCommerce
 * es la del archivo principal del plugin, contra la documentación de WooCommerce 8.2.
 *
 * @return void
 */
function ltp_payments_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
}

/**
 * `plugins_loaded`: segunda guardia y, solo si pasa, carga el autoload y delega en la raíz de composición.
 *
 * VERIFICAR: que `WC_VERSION` ya esté definida cuando corre `plugins_loaded` con prioridad 11 (WooCommerce la define al
 * incluirse su archivo principal, que WordPress hace antes de `plugins_loaded`), y que `Requires Plugins` (WordPress 6.5)
 * basta para que WooCommerce se active antes que este plugin.
 *
 * @return void
 */
function ltp_payments_boot() {
	$problem = ltp_payments_woocommerce_problem( defined( 'WC_VERSION' ) ? WC_VERSION : null );

	if ( null === $problem ) {
		$autoload = dirname( __FILE__ ) . '/vendor/autoload.php';
		if ( ! is_readable( $autoload ) ) {
			$problem = array(
				'code'  => 'autoload_missing',
				'found' => '',
			);
		}
	}

	if ( null !== $problem ) {
		ltp_payments_report_problem( $problem );
		return;
	}

	add_action( 'before_woocommerce_init', 'ltp_payments_declare_compatibility' );

	require_once dirname( __FILE__ ) . '/vendor/autoload.php';

	\LTPPayments\WooCommerce\Plugin::boot( __FILE__ );
}

/**
 * Primera guardia y registro. Con parámetros para poder probarla; sin ellos lee el entorno real.
 *
 * @param string|null $php_version Versión de PHP; por defecto PHP_VERSION.
 * @param string|null $wp_version Versión de WordPress; por defecto la global `$wp_version`.
 * @param bool|null   $sodium_ok ¿Hay funciones de sodium?; por defecto se comprueba.
 * @return bool `true` si pasó la primera guardia y quedó registrada la segunda.
 */
function ltp_payments_load( $php_version = null, $wp_version = null, $sodium_ok = null ) {
	if ( null === $php_version ) {
		$php_version = PHP_VERSION;
	}
	if ( null === $wp_version ) {
		$wp_version = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '';
	}
	if ( null === $sodium_ok ) {
		$sodium_ok = function_exists( 'sodium_crypto_sign_detached' ) && function_exists( 'sodium_crypto_sign_verify_detached' );
	}

	$problem = ltp_payments_environment_problem( $php_version, $wp_version, $sodium_ok );
	if ( null !== $problem ) {
		ltp_payments_report_problem( $problem );
		return false;
	}

	add_action( 'plugins_loaded', 'ltp_payments_boot', 11 );

	return true;
}

/**
 * Activación: crea las tablas. WordPress activa el plugin en una petición donde `plugins_loaded` ya pasó, así que esto NO
 * puede esperar a `ltp_payments_boot()`. Pasa por la misma guardia (PHP, WordPress y sodium): con un entorno que no puede
 * usarlo no carga nada de `src/` ni crea tablas (el aviso ya lo muestra `ltp_payments_load()`).
 *
 * VERIFICAR: que `register_activation_hook()` con `__FILE__` recibe `$network_wide` en WordPress 6.6 y que, activando desde
 * WP-CLI o por red, las tablas se crean en cada sitio.
 *
 * @param bool $network_wide `true` si se activa para toda la red (multisitio).
 * @return void
 */
function ltp_payments_activate( $network_wide = false ) {
	$wp_version = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '';
	$sodium_ok  = function_exists( 'sodium_crypto_sign_detached' ) && function_exists( 'sodium_crypto_sign_verify_detached' );

	if ( null !== ltp_payments_environment_problem( PHP_VERSION, $wp_version, $sodium_ok ) ) {
		return;
	}

	$autoload = dirname( __FILE__ ) . '/vendor/autoload.php';
	if ( ! is_readable( $autoload ) ) {
		return;
	}

	require_once $autoload;

	\LTPPayments\WooCommerce\Plugin::activate( (bool) $network_wide, __FILE__ );
}

ltp_payments_load();

register_activation_hook( __FILE__, 'ltp_payments_activate' );
