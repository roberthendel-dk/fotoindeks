<?php
declare(strict_types=1);

namespace Fotoindeks\Database;

/**
 * Kører versionsnummererede SQL-migrationer fra /migrations (NNNN_navn.sql) én gang hver.
 * {p} erstattes af tabelpræfikset (fx wp_fi_). Migrationer er additive og må aldrig slette data.
 */
final class Migrator
{
    public const OPTION = 'fotoindeks_db_version';

    public static function prefix(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'fi_';
    }

    /** @return array<int,string> version => fil */
    public static function available(): array
    {
        $files = glob(FOTOINDEKS_DIR . 'migrations/*.sql') ?: [];
        $out = [];
        foreach ($files as $file) {
            if (preg_match('/(\d{4})_[a-z0-9_]+\.sql$/', $file, $m)) {
                $out[(int) $m[1]] = $file;
            }
        }
        ksort($out);
        return $out;
    }

    public static function current(): int
    {
        return (int) get_option(self::OPTION, 0);
    }

    public static function isPending(): bool
    {
        $available = self::available();
        return $available !== [] && max(array_keys($available)) > self::current();
    }

    public static function run(): void
    {
        global $wpdb;
        $current = self::current();
        foreach (self::available() as $version => $file) {
            if ($version <= $current) {
                continue;
            }
            foreach (self::statements((string) file_get_contents($file)) as $sql) {
                // CREATE TABLE gøres idempotent, så en afbrudt migration kan køres igen.
                $sql = preg_replace('/^CREATE TABLE (?!IF NOT EXISTS)/i', 'CREATE TABLE IF NOT EXISTS ', $sql) ?? $sql;
                if (stripos($sql, 'ALTER TABLE') === 0 && (self::constraintExists($sql) || self::columnExists($sql))) {
                    continue;
                }
                if (stripos($sql, 'CREATE INDEX') === 0 && self::indexExists($sql)) {
                    continue;
                }
                if ($wpdb->query($sql) === false) {
                    throw new \RuntimeException(sprintf('Migration %04d fejlede: %s', $version, $wpdb->last_error));
                }
            }
            update_option(self::OPTION, $version, true);
        }
    }

    /** @return list<string> */
    public static function statements(string $sql): array
    {
        $sql = preg_replace('/--[^\n]*/', '', $sql) ?? $sql;
        $sql = str_replace('{p}', self::prefix(), $sql);
        return array_values(array_filter(array_map('trim', explode(';', $sql)), static fn(string $s): bool => $s !== ''));
    }

    private static function columnExists(string $alter): bool
    {
        global $wpdb;
        if (!preg_match('/ALTER TABLE\s+(\S+)\s+ADD COLUMN\s+(\S+)/i', $alter, $m)) {
            return false;
        }
        $cols = $wpdb->get_col("SHOW COLUMNS FROM {$m[1]}") ?: [];
        return in_array($m[2], $cols, true);
    }

    private static function indexExists(string $create): bool
    {
        global $wpdb;
        if (!preg_match('/CREATE INDEX\s+(\S+)\s+ON\s+(\S+)/i', $create, $m)) {
            return false;
        }
        foreach ($wpdb->get_results("SHOW INDEX FROM {$m[2]}", ARRAY_A) ?: [] as $idx) {
            if (($idx['Key_name'] ?? '') === $m[1]) {
                return true;
            }
        }
        return false;
    }

    private static function constraintExists(string $alter): bool
    {
        global $wpdb;
        if (!preg_match('/ALTER TABLE\s+(\S+)\s+ADD CONSTRAINT\s+(\S+)/i', $alter, $m)) {
            return false;
        }
        $found = $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND CONSTRAINT_NAME = %s',
            $m[1],
            $m[2]
        ));
        return (int) $found > 0;
    }
}
