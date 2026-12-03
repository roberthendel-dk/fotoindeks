<?php
/**
 * Afinstallation. Data slettes KUN, hvis indstillingen "Slet alle data ved afinstallation" er slået til.
 * Ellers bevares alle tabeller og indstillinger, så pluginet kan installeres igen uden tab.
 */
declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

if (!get_option('fotoindeks_delete_on_uninstall')) {
    return;
}

global $wpdb;
$prefix = $wpdb->prefix . 'fi_';
$tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($prefix) . '%')) ?: [];
$wpdb->query('SET FOREIGN_KEY_CHECKS = 0');
foreach ($tables as $table) {
    $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
}
$wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
foreach (['fotoindeks_db_version', 'fotoindeks_seeded', 'fotoindeks_settings', 'fotoindeks_delete_on_uninstall'] as $option) {
    delete_option($option);
}
remove_role('fotoindeks_administrator');
remove_role('fotoindeks_preview');
foreach (['administrator'] as $role) {
    $r = get_role($role);
    if ($r) {
        $r->remove_cap('fotoindeks_admin');
        $r->remove_cap('fotoindeks_preview');
    }
}
