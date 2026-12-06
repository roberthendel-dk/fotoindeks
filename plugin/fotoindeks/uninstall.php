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
// Billederne: vedhæftningerne og deres filer i den beskyttede mappe.
foreach ($wpdb->get_col($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", '_fotoindeks_image')) ?: [] as $attId) {
    wp_delete_attachment((int) $attId, true);
}
$dir = trailingslashit(wp_get_upload_dir()['basedir']) . 'fotoindeks';
if (is_dir($dir)) {
    foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (is_file($f)) {
            unlink($f);
        }
    }
    @rmdir($dir);
}
$prefix = $wpdb->prefix . 'fi_';
$tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($prefix) . '%')) ?: [];
$wpdb->query('SET FOREIGN_KEY_CHECKS = 0');
foreach ($tables as $table) {
    $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
}
$wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
foreach (['fotoindeks_db_version', 'fotoindeks_seeded', 'fotoindeks_settings', 'fotoindeks_delete_on_uninstall', 'fotoindeks_rewrite_version', 'fotoindeks_not_duplicates', 'fotoindeks_last_maintenance', 'fotoindeks_access_password_hash', 'fotoindeks_access_password_version', 'fotoindeks_access_password_changed'] as $option) {
    delete_option($option);
}
foreach (['fotoindeks_group', 'fotoindeks_group_removed', 'fotoindeks_last_login', 'fotoindeks_rights', 'fotoindeks_preset', 'fotoindeks_login'] as $meta) {
    delete_metadata('user', 0, $meta, '', true);
}
wp_clear_scheduled_hook('fotoindeks_daily');
remove_role('fotoindeks_administrator');
remove_role('fotoindeks_preview');
remove_role('fotoindeks_medarbejder');
foreach (['administrator'] as $role) {
    $r = get_role($role);
    if ($r) {
        $r->remove_cap('fotoindeks_admin');
        $r->remove_cap('fotoindeks_preview');
        $r->remove_cap('fotoindeks_access');
    }
}
