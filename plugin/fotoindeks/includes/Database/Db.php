<?php
declare(strict_types=1);

namespace Fotoindeks\Database;

/** Små hjælpere omkring $wpdb: tabelnavne, tidsstempler, transaktioner og databasetype. */
final class Db
{
    public static function t(string $table): string
    {
        return Migrator::prefix() . $table;
    }

    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /** Sand på rigtig MySQL/MariaDB. Falsk på udviklingsmiljøets SQLite-oversætter (bruges kun til test). */
    public static function isMysql(): bool
    {
        global $wpdb;
        return !(class_exists('WP_SQLite_DB', false) && $wpdb instanceof \WP_SQLite_DB);
    }

    /**
     * Kører $fn i en transaktion. Ved undtagelse rulles alt tilbage.
     * @template T
     * @param callable():T $fn
     * @return T
     */
    public static function transaction(callable $fn)
    {
        global $wpdb;
        // Indlejrede kald deltager i den ydre transaktion. MySQL ville ellers committe den ydre ved START TRANSACTION,
        // så "alt eller intet" (fx indsæt liste og Registrér koncert) ikke holdt.
        if (self::$depth > 0) {
            self::$depth++;
            try {
                return $fn();
            } finally {
                self::$depth--;
            }
        }
        self::$depth = 1;
        $wpdb->query('START TRANSACTION');
        try {
            $result = $fn();
            $wpdb->query('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            $wpdb->query('ROLLBACK');
            throw $e;
        } finally {
            self::$depth = 0;
        }
    }

    private static int $depth = 0;

    public static function inTransaction(): bool
    {
        return self::$depth > 0;
    }

    /** @param list<int|string> $values */
    public static function placeholders(array $values, string $type = '%d'): string
    {
        return implode(',', array_fill(0, max(1, count($values)), $type));
    }

    /** Kaster en undtagelse, hvis sidste forespørgsel fejlede. */
    public static function check(string $context): void
    {
        global $wpdb;
        if ($wpdb->last_error !== '') {
            throw new \RuntimeException($context . ': ' . $wpdb->last_error);
        }
    }
}
