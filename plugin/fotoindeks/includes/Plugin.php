<?php
declare(strict_types=1);

namespace Fotoindeks;

use Fotoindeks\Admin\AppShell;
use Fotoindeks\Database\Migrator;
use Fotoindeks\Database\Seeder;
use Fotoindeks\Rest\Routes;
use Fotoindeks\Security\Capabilities;
use Fotoindeks\Security\Lockdown;
use Fotoindeks\Security\LoginLimiter;
use Fotoindeks\Media\ImageEndpoint;
use Fotoindeks\Media\Storage;
use Fotoindeks\Access\Access;
use Fotoindeks\Preview\PreviewRoutes;
use Fotoindeks\Preview\Router;

/**
 * Samler pluginets hooks. Al forretningslogik ligger i Domain\*, al adgang i Security\*.
 */
final class Plugin
{
    private static ?Plugin $instance = null;

    public static function instance(): Plugin
    {
        return self::$instance ??= new Plugin();
    }

    public static function activate(): void
    {
        Migrator::run();
        Seeder::run();
        Capabilities::install();
        AppShell::addRewriteRules();
        ImageEndpoint::addRewriteRules();
        Router::addRewriteRules();
        Storage::dir();
        flush_rewrite_rules();
        update_option('fotoindeks_rewrite_version', Router::RULES_VERSION, true);
    }

    public static function deactivate(): void
    {
        flush_rewrite_rules();
    }

    public function boot(): void
    {
        // Kør nye migrationer efter en opdatering af pluginet (aldrig destruktive).
        if (Migrator::isPending()) {
            Migrator::run();
            Seeder::run();
            Capabilities::install();
        }

        (new LoginLimiter())->register();
        (new Lockdown())->register();
        (new AppShell())->register();
        (new ImageEndpoint())->register();
        (new Access())->register();
        (new Router())->register();
        // Nye adresser (fx /fi-billede/, /person/) efter en opdatering: skyl reglerne én gang.
        if ((int) get_option('fotoindeks_rewrite_version') !== Router::RULES_VERSION) {
            add_action('init', static function (): void {
                Storage::dir();
                flush_rewrite_rules();
                update_option('fotoindeks_rewrite_version', Router::RULES_VERSION, true);
            }, 99);
        }
        add_action('rest_api_init', [Routes::class, 'register']);
        add_action('rest_api_init', [PreviewRoutes::class, 'register']);
    }
}
