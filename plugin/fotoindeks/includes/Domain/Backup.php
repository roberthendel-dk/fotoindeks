<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Database\Migrator;
use Fotoindeks\Media\Storage;

/**
 * Fuld backup som JSON (alle Fotoindeks-tabeller med uid'er) og valgfri ZIP med billedfilerne.
 *
 * Udeladt med vilje: login-sessioner, loginforsøg og søgeindekset (bygges igen), samt adgangskode-hash
 * og invitationstokens' hashes (adgang skal ikke kunne genskabes fra en fil, der ligger i en mappe).
 * Gendannelse kræver samme databaseversion, laver først en sikkerhedskopi og bygger søgeindeks og tal op igen.
 */
final class Backup
{
    public const FORMAT = 'fotoindeks-backup';
    private const SKIP = ['preview_sessions', 'login_attempts', 'search_index', 'email_logins'];
    private const SECRET_COLUMNS = ['preview_invitations' => ['token_hash'], 'access_groups' => ['password_hash']]; // koder kommer aldrig med i en sikkerhedskopi
    /** Kolonner, der peger frem på tabeller, som gendannes senere (fremmednøgle til images). Sættes til sidst. */
    private const DEFERRED = ['persons' => ['primary_image_id'], 'bands' => ['primary_image_id']];

    /** @return list<string> tabelnavne uden præfiks, i en rækkefølge der respekterer fremmednøgler */
    public static function tables(): array
    {
        global $wpdb;
        $prefix = Db::t('');
        $names = [];
        foreach (Migrator::available() as $file) {
            preg_match_all('/CREATE TABLE \{p\}(\w+)/', (string) file_get_contents($file), $m);
            foreach ($m[1] as $n) {
                if (!in_array($n, self::SKIP, true)) {
                    $names[] = $n;
                }
            }
        }
        unset($wpdb, $prefix);
        return array_values(array_unique($names));
    }

    public static function data(): array
    {
        global $wpdb;
        $tables = [];
        foreach (self::tables() as $t) {
            $rows = $wpdb->get_results('SELECT * FROM ' . Db::t($t), ARRAY_A) ?: [];
            foreach (self::SECRET_COLUMNS[$t] ?? [] as $col) {
                foreach ($rows as &$r) {
                    $r[$col] = null;
                }
                unset($r);
            }
            $tables[$t] = $rows;
        }
        $settings = get_option('fotoindeks_settings', []);
        return [
            'format' => self::FORMAT, 'plugin_version' => FOTOINDEKS_VERSION, 'schema' => Migrator::current(),
            'created_at' => gmdate('c'), 'site' => home_url('/'),
            'counts' => array_map('count', $tables), 'settings' => $settings, 'tables' => $tables,
            'note' => 'Adgangskode, sessioner og invitationstokens er ikke med. Billedfilerne ligger i den separate ZIP.',
        ];
    }

    public static function json(): array
    {
        $body = (string) wp_json_encode(self::data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        AuditLog::log('backup', 'system', null, 'Backup hentet (JSON, ' . size_format(strlen($body)) . ')');
        return ['filename' => 'fotoindeks-backup-' . gmdate('Y-m-d-His') . '.json', 'mime' => 'application/json', 'body' => $body];
    }

    /** ZIP med backup.json og billedfilerne (fuld størrelse) navngivet efter uid. Returnerer sti til en midlertidig fil. */
    public static function zipWithImages(): array
    {
        global $wpdb;
        if (!class_exists(\ZipArchive::class)) {
            throw new ValidationError('Serveren kan ikke lave ZIP-filer (ZipArchive mangler).', [], 500);
        }
        $tmp = (string) tempnam(get_temp_dir(), 'fi-backup');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            throw new ValidationError('ZIP-filen kunne ikke oprettes.', [], 500);
        }
        $zip->addFromString('backup.json', (string) wp_json_encode(self::data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $n = 0;
        foreach ($wpdb->get_results('SELECT uid, attachment_id FROM ' . Db::t('images'), ARRAY_A) ?: [] as $r) {
            $path = get_attached_file((int) $r['attachment_id']);
            if ($path && is_file($path)) {
                $zip->addFile($path, 'billeder/' . $r['uid'] . '.' . strtolower(pathinfo($path, PATHINFO_EXTENSION)));
                $zip->setCompressionName('billeder/' . $r['uid'] . '.' . strtolower(pathinfo($path, PATHINFO_EXTENSION)), \ZipArchive::CM_STORE);
                $n++;
            }
        }
        $zip->addFromString('LAESMIG.txt', "Fotoindeks-backup " . gmdate('Y-m-d H:i') . " UTC\n\nbackup.json: alle data (gendannes under Værktøjer → Backup).\nbilleder/: {$n} billeder i fuld størrelse, navngivet efter billedets uid.\nFilerne er uden EXIF- og GPS-data.\n");
        $zip->close();
        AuditLog::log('backup', 'system', null, "Backup hentet (ZIP med {$n} billeder)");
        unset($n);
        return ['filename' => 'fotoindeks-backup-' . gmdate('Y-m-d-His') . '.zip', 'mime' => 'application/zip', 'path' => $tmp];
    }

    /** Kontrollerer en backup og fortæller, hvad en gendannelse vil gøre. */
    public static function inspect(array $data): array
    {
        if (($data['format'] ?? '') !== self::FORMAT || !is_array($data['tables'] ?? null)) {
            throw new ValidationError('Filen er ikke en Fotoindeks-backup.', ['file' => 'format']);
        }
        if ((int) ($data['schema'] ?? 0) !== Migrator::current()) {
            throw new ValidationError(sprintf('Backuppen er lavet med databaseversion %d, men denne installation har version %d. Opdatér pluginet, så versionerne passer.', (int) ($data['schema'] ?? 0), Migrator::current()), ['file' => 'version']);
        }
        global $wpdb;
        $known = self::tables();
        $out = [];
        foreach ($known as $t) {
            $rows = $data['tables'][$t] ?? [];
            if (!is_array($rows)) {
                throw new ValidationError('Backuppen er beskadiget (' . $t . ').', ['file' => 'tabel']);
            }
            $out[] = ['table' => $t, 'backup' => count($rows), 'now' => (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . Db::t($t))];
        }
        $missing = array_values(array_diff(array_keys($data['tables']), $known));
        return ['created_at' => $data['created_at'] ?? null, 'plugin_version' => $data['plugin_version'] ?? null, 'site' => $data['site'] ?? null, 'tables' => $out, 'unknown_tables' => $missing,
            'images_missing' => self::missingAttachments($data['tables']['images'] ?? [])];
    }

    private static function missingAttachments(array $images): int
    {
        $n = 0;
        foreach ($images as $img) {
            $path = get_attached_file((int) ($img['attachment_id'] ?? 0));
            if (!$path || !is_file($path)) {
                $n++;
            }
        }
        return $n;
    }

    /** Erstatter alle data med backuppens. Gemmer først en sikkerhedskopi i den beskyttede mappe. */
    public static function restore(array $data): array
    {
        global $wpdb;
        $info = self::inspect($data);
        $safety = self::safetyCopy();
        $tables = self::tables();
        $existing = [];
        foreach ($tables as $t) {
            $existing[$t] = self::columns($t);
        }
        Db::transaction(static function () use ($wpdb, $tables, $data, $existing): void {
            $later = [];
            if (Db::isMysql()) {
                $wpdb->query('SET FOREIGN_KEY_CHECKS = 0');
            }
            try {
                foreach (array_reverse($tables) as $t) {
                    if ($t === 'categories') {
                        // Underkategorier først: forælder-nøglen er RESTRICT.
                        $wpdb->query('DELETE FROM ' . Db::t($t) . ' WHERE parent_id IS NOT NULL');
                    }
                    if ($wpdb->query('DELETE FROM ' . Db::t($t)) === false) {
                        throw new ValidationError('Gendannelsen kunne ikke tømme tabellen ' . $t . '. Intet er ændret.', ['file' => $t], 500);
                    }
                }
                foreach ($tables as $t) {
                    $cols = array_flip($existing[$t]);
                    $rows = (array) ($data['tables'][$t] ?? []);
                    if ($t === 'categories') {
                        usort($rows, static fn($a, $b): int => [($a['parent_id'] ?? null) !== null, (int) ($a['id'] ?? 0)] <=> [($b['parent_id'] ?? null) !== null, (int) ($b['id'] ?? 0)]);
                    }
                    foreach ($rows as $row) {
                        $row = array_intersect_key((array) $row, $cols);
                        foreach (self::SECRET_COLUMNS[$t] ?? [] as $c) {
                            unset($row[$c]);
                        }
                        foreach (self::DEFERRED[$t] ?? [] as $c) {
                            if (!empty($row[$c])) {
                                $later[] = [$t, (int) $row['id'], $c, (int) $row[$c]];
                            }
                            $row[$c] = null;
                        }
                        if ($t === 'preview_invitations') {
                            $row['revoked_at'] ??= Db::now(); // tokens er ikke med; gamle invitationer kan ikke bruges
                            $row['token_hash'] = hash('sha256', wp_generate_password(43, false));
                        }
                        if ($row !== [] && $wpdb->insert(Db::t($t), $row) === false) {
                            $why = preg_replace('/\s+/', ' ', wp_strip_all_tags(html_entity_decode((string) $wpdb->last_error)));
                            error_log('Fotoindeks gendannelse, ' . $t . ': ' . mb_substr((string) $why, max(0, (int) mb_strpos((string) $why, 'SQLSTATE')), 300));
                            throw new ValidationError('Gendannelsen stoppede ved tabellen ' . $t . '. Intet er ændret.', ['file' => $t], 500);
                        }
                    }
                }
                foreach ($later as [$t, $id, $c, $v]) {
                    $wpdb->update(Db::t($t), [$c => $v], ['id' => $id]);
                }
            } finally {
                if (Db::isMysql()) {
                    $wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
                }
            }
        });
        self::rebuild();
        if (is_array($data['settings'] ?? null)) {
            update_option('fotoindeks_settings', $data['settings']);
        }
        AuditLog::log('gendan_backup', 'system', null, 'Data gendannet fra backup lavet ' . ($data['created_at'] ?? 'ukendt tidspunkt'), ['sikkerhedskopi' => basename($safety)]);
        return ['restored' => true, 'tables' => $info['tables'], 'images_missing' => $info['images_missing'], 'safety_copy' => basename($safety)];
    }

    /** Bygger søgeindeks og cachede tal op igen. */
    public static function rebuild(): array
    {
        global $wpdb;
        $wpdb->query('DELETE FROM ' . Db::t('search_index'));
        $n = 0;
        foreach (array_map('intval', $wpdb->get_col('SELECT id FROM ' . Db::t('persons') . ' WHERE deleted_at IS NULL') ?: []) as $id) {
            Status::refresh($id);
            SearchIndex::syncPerson($id);
            $n++;
        }
        foreach (array_map('intval', $wpdb->get_col('SELECT id FROM ' . Db::t('bands') . ' WHERE deleted_at IS NULL') ?: []) as $id) {
            Status::refreshBand($id);
            SearchIndex::syncBand($id);
            $n++;
        }
        foreach (array_map('intval', $wpdb->get_col('SELECT id FROM ' . Db::t('organizations') . ' WHERE deleted_at IS NULL') ?: []) as $id) {
            SearchIndex::syncOrganization($id);
            $n++;
        }
        foreach (array_map('intval', $wpdb->get_col('SELECT id FROM ' . Db::t('events') . ' WHERE deleted_at IS NULL') ?: []) as $id) {
            SearchIndex::syncEvent($id);
            $n++;
        }
        foreach (array_map('intval', $wpdb->get_col('SELECT id FROM ' . Db::t('motifs') . ' WHERE deleted_at IS NULL') ?: []) as $id) {
            SearchIndex::syncMotif($id);
            $n++;
        }
        foreach (array_map('intval', $wpdb->get_col('SELECT id FROM ' . Db::t('event_series') . ' WHERE deleted_at IS NULL') ?: []) as $id) {
            SearchIndex::syncSeries($id);
        }
        return ['indexed' => $n];
    }

    /** @return list<string> */
    private static function columns(string $table): array
    {
        global $wpdb;
        $wpdb->query('SELECT * FROM ' . Db::t($table) . ' LIMIT 1');
        return array_values(array_filter((array) $wpdb->get_col_info('name')));
    }

    private static function safetyCopy(): string
    {
        $dir = Storage::dir() . '/backups';
        wp_mkdir_p($dir);
        Storage::protect($dir);
        $file = $dir . '/foer-gendannelse-' . gmdate('Y-m-d-His') . '-' . wp_generate_password(8, false) . '.json';
        file_put_contents($file, (string) wp_json_encode(self::data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $file;
    }
}
