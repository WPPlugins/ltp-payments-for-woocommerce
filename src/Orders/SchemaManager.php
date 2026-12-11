<?php

declare (strict_types=1);
namespace LTPPayments\WooCommerce\Orders;

use LTPPayments\WooCommerce\Connection\OptionStore;
/**
 * Instala, actualiza y borra las tablas propias de TODAS las funcionalidades (cada una aporta su {@see Schema}), también en
 * multisitio (§5). La versión instalada se guarda en una opción del sitio; si cambia, se vuelve a aplicar `dbDelta`
 * (idempotente), así que las actualizaciones del plugin no dependen de la reactivación.
 */
final class SchemaManager
{
    public const VERSION_OPTION = 'ltp_payments_db_version';
    /** @param list<Schema> $schemas */
    public function __construct(private readonly array $schemas, private readonly \LTPPayments\WooCommerce\Orders\Database $database, private readonly OptionStore $options, private readonly \LTPPayments\WooCommerce\Orders\Sites $sites)
    {
    }
    /** La versión combinada del esquema, por ejemplo `charges:1,webhooks:1`. */
    public function version(): string
    {
        return implode(',', array_map(static fn(\LTPPayments\WooCommerce\Orders\Schema $schema): string => $schema->key() . ':' . $schema->version(), $this->schemas));
    }
    public function registerHooks(): void
    {
        \add_action('init', [$this, 'upgradeIfNeeded'], 5);
        // VERIFICAR: la prioridad. WordPress crea las tablas propias del sitio nuevo con esta acción; se actúa después.
        \add_action('wp_initialize_site', [$this, 'handleNewSite'], 900);
    }
    /** Activación: crea las tablas del sitio, o de todos los sitios si se activa para toda la red. */
    public function install(bool $networkWide): void
    {
        $this->sites->each($networkWide, function (): void {
            $this->installCurrentSite();
        });
    }
    public function installCurrentSite(): void
    {
        foreach ($this->schemas as $schema) {
            $this->database->applySchema($schema->statements($this->database));
        }
        $this->options->set(self::VERSION_OPTION, $this->version());
    }
    /** Actualiza las tablas del sitio actual si la versión guardada no es la de este plugin. @return bool `true` si actualizó. */
    public function upgradeIfNeeded(): bool
    {
        if ($this->options->get(self::VERSION_OPTION) === $this->version()) {
            return \false;
        }
        $this->installCurrentSite();
        return \true;
    }
    /** `wp_initialize_site`: un sitio nuevo de una red con el plugin activo para toda la red recibe sus tablas. */
    public function handleNewSite(object $site): void
    {
        $blogId = isset($site->blog_id) ? (int) $site->blog_id : 0;
        if ($blogId > 0 && $this->sites->networkActive()) {
            $this->sites->inSite($blogId, function (): void {
                $this->installCurrentSite();
            });
        }
    }
    /** Borra las tablas y la versión del sitio actual (desinstalar con borrado de datos). */
    public function dropCurrentSite(): void
    {
        foreach ($this->schemas as $schema) {
            foreach ($schema->tables($this->database) as $table) {
                $this->database->dropTable($table);
            }
        }
        $this->options->delete(self::VERSION_OPTION);
    }
}
