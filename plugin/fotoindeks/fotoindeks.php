<?php
/**
 * Plugin Name:       Fotoindeks
 * Description:       Søgbart register over personer, bands, organisationer og begivenheder, som fotografen har fotograferet.
 * Version:           0.6.0
 * Requires at least: 6.8
 * Requires PHP:      8.2
 * Author:            Robert Hendel
 * License:           GPL-2.0-or-later
 * Text Domain:       fotoindeks
 * Domain Path:       /languages
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

const FOTOINDEKS_VERSION = '0.6.0';
const FOTOINDEKS_FILE    = __FILE__;
define('FOTOINDEKS_DIR', plugin_dir_path(__FILE__));
define('FOTOINDEKS_URL', plugin_dir_url(__FILE__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'Fotoindeks\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = FOTOINDEKS_DIR . 'includes/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

register_activation_hook(__FILE__, [\Fotoindeks\Plugin::class, 'activate']);
register_deactivation_hook(__FILE__, [\Fotoindeks\Plugin::class, 'deactivate']);

add_action('plugins_loaded', static function (): void {
    \Fotoindeks\Plugin::instance()->boot();
});

if (!function_exists('fotoindeks_view')) {
    /**
     * Til temaet: den aktuelle preview-side – view, data (allerede filtreret efter perspektivet), perspektiv m.m. – eller null.
     * Temaet læser aldrig tabellerne direkte.
     */
    function fotoindeks_view(): ?array
    {
        return \Fotoindeks\Preview\Router::current();
    }
}
