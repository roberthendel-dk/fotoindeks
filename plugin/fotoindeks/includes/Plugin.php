<?php
declare(strict_types=1);

namespace Fotoindeks;

use Fotoindeks\Admin\AppShell;
use Fotoindeks\Database\Migrator;
use Fotoindeks\Database\Seeder;
use Fotoindeks\Rest\Routes;
use Fotoindeks\Security\Capabilities;
use Fotoindeks\Security\LoginLimiter;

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
        flush_rewrite_rules();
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
        (new AppShell())->register();
        add_action('rest_api_init', [Routes::class, 'register']);
    }
}
