<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce;

use LTPPayments\WooCommerce\Checkout\Gateway;
use LTPPayments\WooCommerce\Connection\Connection;
use LTPPayments\WooCommerce\Connection\SystemClock;
use LTPPayments\WooCommerce\Connection\WpOptionStore;
use LTPPayments\WooCommerce\Environment\Environment;
use LTPPayments\WooCommerce\Instructions\Instructions;
use LTPPayments\WooCommerce\Orders\AlertLog;
use LTPPayments\WooCommerce\Orders\AlertsSchema;
use LTPPayments\WooCommerce\Orders\ChargeRepository;
use LTPPayments\WooCommerce\Orders\ChargesSchema;
use LTPPayments\WooCommerce\Orders\Maintenance;
use LTPPayments\WooCommerce\Orders\Orders;
use LTPPayments\WooCommerce\Orders\PayerDocument;
use LTPPayments\WooCommerce\Orders\SchemaManager;
use LTPPayments\WooCommerce\Orders\WpdbDatabase;
use LTPPayments\WooCommerce\Orders\WpSites;
use LTPPayments\WooCommerce\Settings\Settings;
use LTPPayments\WooCommerce\Webhooks\Webhooks;
/**
 * La raíz de composición del plugin: la única clase que puede conocer las entradas públicas de todas las funcionalidades.
 *
 * El archivo principal (`ltp-payments-for-woocommerce.php`) y `uninstall.php` solo registran y delegan aquí (Regla 5.3). Esta clase
 * NO llama a WordPress: construye las piezas y se las pasa a cada funcionalidad, que es la que engancha sus ganchos. Así
 * se puede probar con unos pocos stubs (`tests/Support/wordpress-stubs.php`).
 *
 * Hoy: Environment, Connection («Conectar con LatinPay» y el acceso a Core con la llave guardada), Settings (WooCommerce ›
 * LatinPay), las tablas (cobros, pagos, eventos, nonces y alertas) con su retención, la ruta REST del webhook (`Webhooks`), los
 * pedidos (`Orders`), las instrucciones de pago (`Instructions`) y la pasarela del checkout clásico y por bloques (`Checkout`).
 */
final class Plugin
{
    /** Debe coincidir con la cabecera `Version` del archivo principal (lo comprueba una prueba). */
    public const VERSION = '0.1.0';
    public const SLUG = 'ltp-payments-for-woocommerce';
    /**
     * Se llama desde el archivo principal SOLO después de pasar la guardia de arranque (PHP, WordPress, sodium, WooCommerce).
     *
     * @param string $mainFile La ruta del archivo principal del plugin (`__FILE__`).
     */
    public static function boot(string $mainFile): void
    {
        $database = new WpdbDatabase();
        $clock = new SystemClock();
        // Datos: las tablas se crean al activar y se actualizan solas si cambia su versión; la retención es diaria y local.
        self::schemas($mainFile)->registerHooks();
        $maintenance = new Maintenance(new ChargeRepository($database), $clock);
        $maintenance->registerHooks();
        $maintenance->registerDeactivation($mainFile);
        $stores = Webhooks::stores($database, $clock);
        Webhooks::register($stores, $clock);
        Environment::register($mainFile, self::VERSION);
        // El acceso a Core sale SOLO de «Conectar con LatinPay» (la llave cifrada del canje): lo usan la pasarela y el receptor.
        Connection::register($stores->nonces, $stores->events, Settings::disableMethod(...), self::VERSION, Settings::connectionPageUrl(...), Webhooks::url(...));
        Settings::register($mainFile, self::VERSION);
        Orders::register(new ChargeRepository($database), new AlertLog($database, $clock), $clock);
        Instructions::register();
        Gateway::register(Settings::formFields(...), Settings::connectionBlockHtml(...));
    }
    /**
     * Activación: crea las tablas (en todos los sitios si se activa para toda la red). Se llama desde el archivo principal
     * tras pasar la guardia.
     */
    public static function activate(bool $networkWide, string $mainFile = ''): void
    {
        self::schemas($mainFile)->install($networkWide);
    }
    /**
     * Se llama desde `uninstall.php`. SIEMPRE borra la llave privada guardada. Los datos (tablas, registro de la conexión y
     * ajustes) solo se borran si el administrador marcó «Borrar también los datos del plugin». En multisitio, sitio por sitio.
     */
    public static function uninstall(): void
    {
        $schemas = self::schemas('');
        (new WpSites())->each(\true, static function () use ($schemas): void {
            Connection::wipeKey();
            if (Settings::deleteDataOnUninstall()) {
                // El documento del pagador que pudiera quedar en algún pedido (metas del pedido, no tablas propias).
                PayerDocument::deleteAll(new WpdbDatabase());
                $schemas->dropCurrentSite();
                Connection::deleteRecord();
                Environment::deleteUserData();
                Settings::deleteOptions();
            }
        });
        Maintenance::unschedule();
    }
    private static function schemas(string $mainFile): SchemaManager
    {
        return new SchemaManager([new ChargesSchema(), new AlertsSchema(), Webhooks::schema()], new WpdbDatabase(), new WpOptionStore(), new WpSites($mainFile));
    }
}
