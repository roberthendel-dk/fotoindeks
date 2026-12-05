<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/**
 * Eksport (Excel, CSV, JSON) og import (CSV/Excel læses i browseren og sendes hertil som rækker).
 *
 * Import overskriver aldrig automatisk: en række, der matcher en eksisterende post (samme uid eller samme navn),
 * springes over, medmindre brugeren vælger "udfyld tomme felter" eller "overskriv" for netop den række.
 * Rækkerne sendes i bidder på højst 200, og hver import får en post i importhistorikken.
 */
final class Transfer
{
    public const CHUNK = 200;
    private const VIS_IN = ['offentlig' => 'offentlig', 'ikke-offentlig' => 'ikke_offentlig', 'ikke offentlig' => 'ikke_offentlig', 'ikke_offentlig' => 'ikke_offentlig', 'skjult' => 'ikke_offentlig',
        'kun godkendte' => 'godkendte', 'godkendte' => 'godkendte'];
    private const VIS_OUT = ['ikke_offentlig' => 'Ikke-offentlig', 'godkendte' => 'Kun godkendte', 'offentlig' => 'Offentlig'];

    // ------------------------------------------------------------------ Felter

    /** Importfelter pr. type: nøgle => [label, kolonnenavne der genkendes, liste?] */
    public static function fields(string $type): array
    {
        $common = [
            'categories' => ['Kategorier', ['kategori', 'kategorier', 'category', 'categories'], true],
            'tags' => ['Tags', ['tag', 'tags', 'emneord'], true],
            'aliases' => ['Aliaser', ['alias', 'aliaser', 'aliases', 'andre navne', 'stavemåder'], true],
            'visibility' => ['Synlighed', ['synlighed', 'visibility'], false],
            'notes_internal' => ['Intern note', ['intern note', 'note', 'noter', 'notes'], false],
        ];
        return match ($type) {
            'persons' => [
                'uid' => ['uid', ['uid', 'id'], false],
                'display_name' => ['Navn', ['navn', 'name', 'visningsnavn', 'fulde navn'], false],
                'first_name' => ['Fornavn', ['fornavn', 'first name', 'first_name'], false],
                'middle_name' => ['Mellemnavn', ['mellemnavn', 'middle name'], false],
                'last_name' => ['Efternavn', ['efternavn', 'last name', 'last_name', 'surname'], false],
                'artist_name' => ['Kunstnernavn', ['kunstnernavn', 'artist name'], false],
                'profession' => ['Profession', ['profession', 'titel', 'stilling', 'erhverv'], false],
                'nationalities' => ['Nationaliteter', ['nationalitet', 'nationaliteter', 'land', 'lande', 'country'], true],
                'birth_year' => ['Fødselsår', ['fødselsår', 'foedselsaar', 'født', 'birth year'], false],
                'death_year' => ['Dødsår', ['dødsår', 'doedsaar', 'død', 'death year'], false],
                'description_public' => ['Offentlig beskrivelse', ['beskrivelse', 'offentlig beskrivelse', 'description'], false],
            ] + $common,
            'bands' => [
                'uid' => ['uid', ['uid', 'id'], false],
                'name' => ['Navn', ['navn', 'name', 'band', 'bandnavn'], false],
                'genre' => ['Genre', ['genre'], false],
                'country' => ['Land', ['land', 'country'], false],
                'founded_year' => ['Dannet', ['dannet', 'dannet år', 'founded'], false],
                'dissolved_year' => ['Opløst', ['opløst', 'oploest', 'dissolved'], false],
                'description_public' => ['Offentlig beskrivelse', ['beskrivelse', 'description'], false],
            ] + $common,
            'organizations' => [
                'uid' => ['uid', ['uid', 'id'], false],
                'name' => ['Navn', ['navn', 'name', 'organisation'], false],
                'type' => ['Type', ['type', 'organisationstype'], false],
                'city' => ['By', ['by', 'city'], false],
                'country' => ['Land', ['land', 'country'], false],
                'description_public' => ['Offentlig beskrivelse', ['beskrivelse', 'description'], false],
            ] + $common,
            'events' => [
                'uid' => ['uid', ['uid', 'id'], false],
                'name' => ['Navn', ['navn', 'name', 'begivenhed', 'titel'], false],
                'type' => ['Type', ['type', 'begivenhedstype'], false],
                'start' => ['Dato', ['dato', 'start', 'startdato', 'date'], false],
                'end' => ['Slutdato', ['slut', 'slutdato', 'end'], false],
                'location' => ['Sted', ['sted', 'spillested', 'location', 'venue'], false],
                'city' => ['By', ['by', 'city'], false],
                'country' => ['Land', ['land', 'country'], false],
                'series' => ['Serie', ['serie', 'series', 'festival'], false],
                'organizer' => ['Arrangør', ['arrangør', 'arrangoer', 'organizer'], false],
                'tags' => $common['tags'], 'visibility' => $common['visibility'], 'notes_internal' => $common['notes_internal'],
                'description_public' => ['Offentlig beskrivelse', ['beskrivelse', 'description'], false],
            ],
            default => throw new ValidationError('Import findes for personer, bands, organisationer og begivenheder.', ['type' => 'ugyldig']),
        };
    }

    public static function meta(): array
    {
        $out = [];
        foreach (['persons', 'bands', 'organizations', 'events'] as $t) {
            $f = [];
            foreach (self::fields($t) as $k => [$label, $aliases, $list]) {
                $f[] = ['key' => $k, 'label' => $label, 'aliases' => $aliases, 'list' => $list];
            }
            $out[] = ['type' => $t, 'label' => Overview::TYPES[$t], 'fields' => $f];
        }
        return ['types' => $out, 'chunk' => self::CHUNK, 'history' => self::history()];
    }

    // ------------------------------------------------------------------ Eksport

    /** @return array{headers:list<string>,rows:list<list<string>>} */
    public static function table(string $type, array $query = []): array
    {
        global $wpdb;
        if (!isset(Overview::TYPES[$type])) {
            throw new ValidationError('Ukendt type.', ['type' => 'ugyldig']);
        }
        $ids = $query === [] ? array_map('intval', $wpdb->get_col('SELECT id FROM ' . Db::t($type) . ' WHERE deleted_at IS NULL ORDER BY id') ?: []) : Overview::ids(['type' => $type] + $query);
        $rows = [];
        $list = static function (string $sql, array $ids) use ($wpdb): array {
            $m = [];
            if ($ids === []) {
                return $m;
            }
            foreach ($wpdb->get_results($wpdb->prepare(sprintf($sql, Db::placeholders($ids)), ...$ids), ARRAY_N) ?: [] as [$id, $v]) {
                $m[(int) $id][] = (string) $v;
            }
            return $m;
        };
        $j = static fn(array $m, int $id): string => implode(', ', array_unique($m[$id] ?? []));
        $catSql = static fn(string $rel, string $fk): string => 'SELECT x.' . $fk . ', CASE WHEN p.name IS NULL THEN c.name ELSE CONCAT(p.name, \' / \', c.name) END FROM ' . Db::t($rel) . ' x JOIN ' . Db::t('categories') . ' c ON c.id = x.category_id LEFT JOIN ' . Db::t('categories') . ' p ON p.id = c.parent_id WHERE x.' . $fk . ' IN (%s) ORDER BY c.name';
        $tagSql = static fn(string $rel, string $fk): string => 'SELECT x.' . $fk . ', g.name FROM ' . Db::t($rel) . ' x JOIN ' . Db::t('tags') . ' g ON g.id = x.tag_id WHERE x.' . $fk . ' IN (%s) ORDER BY g.name';
        $by = static function (string $sql, array $ids) use ($wpdb): array {
            if ($ids === []) {
                return [];
            }
            $m = [];
            foreach ($wpdb->get_results($wpdb->prepare(sprintf($sql, Db::placeholders($ids)), ...$ids), ARRAY_A) ?: [] as $r) {
                $m[(int) $r['id']] = $r;
            }
            return $m;
        };
        switch ($type) {
            case 'persons':
                $headers = ['uid', 'Navn', 'Fornavn', 'Mellemnavn', 'Efternavn', 'Kunstnernavn', 'Profession', 'Nationaliteter', 'Kategorier', 'Tags', 'Aliaser', 'Fødselsår', 'Dødsår', 'Status', 'Begivenheder', 'Billeder', 'Første fotografering', 'Seneste fotografering', 'Synlighed', 'Intern note', 'Oprettet', 'Senest ændret'];
                $data = $by('SELECT * FROM ' . Db::t('persons') . ' WHERE id IN (%s)', $ids);
                $nat = $list('SELECT person_id, country_code FROM ' . Db::t('person_nationalities') . ' WHERE person_id IN (%s) ORDER BY country_code', $ids);
                $cat = $list($catSql('person_categories', 'person_id'), $ids);
                $tag = $list($tagSql('person_tags', 'person_id'), $ids);
                $ali = $list('SELECT person_id, alias FROM ' . Db::t('person_aliases') . ' WHERE person_id IN (%s) ORDER BY alias', $ids);
                foreach ($ids as $id) {
                    $r = $data[$id] ?? null;
                    if ($r) {
                        $rows[] = [$r['uid'], $r['display_name'], $r['first_name'], $r['middle_name'], $r['last_name'], $r['artist_name'], $r['profession'], $j($nat, $id), $j($cat, $id), $j($tag, $id), $j($ali, $id), $r['birth_year'], $r['death_year'],
                            Status::LABELS[$r['status_cached']] ?? $r['status_cached'], $r['event_count'], $r['image_count'], self::date($r['first_photo_date']), self::date($r['last_photo_date']), self::VIS_OUT[$r['visibility']], $r['notes_internal'], $r['created_at'], $r['updated_at']];
                    }
                }
                break;
            case 'bands':
                $headers = ['uid', 'Navn', 'Genre', 'Land', 'Dannet', 'Opløst', 'Kategorier', 'Tags', 'Aliaser', 'Medlemmer', 'Begivenheder', 'Billeder', 'Synlighed', 'Intern note', 'Oprettet', 'Senest ændret'];
                $data = $by('SELECT * FROM ' . Db::t('bands') . ' WHERE id IN (%s)', $ids);
                $cat = $list($catSql('band_categories', 'band_id'), $ids);
                $tag = $list($tagSql('band_tags', 'band_id'), $ids);
                $ali = $list('SELECT band_id, alias FROM ' . Db::t('band_aliases') . ' WHERE band_id IN (%s) ORDER BY alias', $ids);
                $mem = $list('SELECT m.band_id, p.display_name FROM ' . Db::t('band_memberships') . ' m JOIN ' . Db::t('persons') . ' p ON p.id = m.person_id AND p.deleted_at IS NULL WHERE m.band_id IN (%s) ORDER BY p.sort_name', $ids);
                foreach ($ids as $id) {
                    if ($r = $data[$id] ?? null) {
                        $rows[] = [$r['uid'], $r['name'], $r['genre'], $r['country_code'], $r['founded_year'], $r['dissolved_year'], $j($cat, $id), $j($tag, $id), $j($ali, $id), $j($mem, $id), $r['event_count'], $r['image_count'], self::VIS_OUT[$r['visibility']], $r['notes_internal'], $r['created_at'], $r['updated_at']];
                    }
                }
                break;
            case 'organizations':
                $headers = ['uid', 'Navn', 'Type', 'By', 'Land', 'Kategorier', 'Tags', 'Aliaser', 'Personer', 'Synlighed', 'Intern note', 'Oprettet', 'Senest ændret'];
                $data = $by('SELECT o.*, t.name AS tname FROM ' . Db::t('organizations') . ' o LEFT JOIN ' . Db::t('organization_types') . ' t ON t.id = o.type_id WHERE o.id IN (%s)', $ids);
                $cat = $list($catSql('organization_categories', 'organization_id'), $ids);
                $tag = $list($tagSql('organization_tags', 'organization_id'), $ids);
                $ali = $list('SELECT organization_id, alias FROM ' . Db::t('organization_aliases') . ' WHERE organization_id IN (%s) ORDER BY alias', $ids);
                $mem = $list('SELECT m.organization_id, p.display_name FROM ' . Db::t('organization_memberships') . ' m JOIN ' . Db::t('persons') . ' p ON p.id = m.person_id AND p.deleted_at IS NULL WHERE m.organization_id IN (%s) ORDER BY p.sort_name', $ids);
                foreach ($ids as $id) {
                    if ($r = $data[$id] ?? null) {
                        $rows[] = [$r['uid'], $r['name'], $r['tname'], $r['city'], $r['country_code'], $j($cat, $id), $j($tag, $id), $j($ali, $id), $j($mem, $id), self::VIS_OUT[$r['visibility']], $r['notes_internal'], $r['created_at'], $r['updated_at']];
                    }
                }
                break;
            case 'events':
                $headers = ['uid', 'Navn', 'Type', 'Dato', 'Slutdato', 'Sted', 'By', 'Land', 'Serie', 'Arrangør', 'Tags', 'Personer', 'Bands', 'Organisationer', 'Billeder', 'Synlighed', 'Intern note', 'Oprettet', 'Senest ændret'];
                $data = $by('SELECT e.*, t.name AS tname, l.name AS lname, l.city AS lcity, l.country_code AS lcountry, s.name AS sname, (SELECT COUNT(*) FROM ' . Db::t('images') . ' i WHERE i.event_id = e.id AND i.deleted_at IS NULL) AS images FROM ' . Db::t('events') . ' e LEFT JOIN ' . Db::t('event_types') . ' t ON t.id = e.event_type_id LEFT JOIN ' . Db::t('locations') . ' l ON l.id = e.location_id LEFT JOIN ' . Db::t('event_series') . ' s ON s.id = e.series_id WHERE e.id IN (%s)', $ids);
                $tag = $list($tagSql('event_tags', 'event_id'), $ids);
                $per = $list('SELECT x.event_id, p.display_name FROM ' . Db::t('event_persons') . ' x JOIN ' . Db::t('persons') . ' p ON p.id = x.person_id AND p.deleted_at IS NULL WHERE x.event_id IN (%s) ORDER BY p.sort_name', $ids);
                $ban = $list('SELECT x.event_id, b.name FROM ' . Db::t('event_bands') . ' x JOIN ' . Db::t('bands') . ' b ON b.id = x.band_id AND b.deleted_at IS NULL WHERE x.event_id IN (%s) ORDER BY b.sort_name', $ids);
                $org = $list('SELECT x.event_id, o.name FROM ' . Db::t('event_organizations') . ' x JOIN ' . Db::t('organizations') . ' o ON o.id = x.organization_id AND o.deleted_at IS NULL WHERE x.event_id IN (%s) ORDER BY o.sort_name', $ids);
                foreach ($ids as $id) {
                    if ($r = $data[$id] ?? null) {
                        $end = $r['end_year'] !== null ? \Fotoindeks\Support\Input::sortDate((int) $r['end_year'], $r['end_month'] === null ? null : (int) $r['end_month'], $r['end_day'] === null ? null : (int) $r['end_day']) : null;
                        $rows[] = [$r['uid'], $r['name'], $r['tname'], self::date($r['sort_date']), self::date($end), $r['lname'], $r['lcity'], $r['lcountry'], $r['sname'], $r['organizer'], $j($tag, $id), $j($per, $id), $j($ban, $id), $j($org, $id), $r['images'], self::VIS_OUT[$r['visibility']], $r['notes_internal'], $r['created_at'], $r['updated_at']];
                    }
                }
                break;
            default: // images
                $headers = ['uid', 'Billedtekst', 'Dato', 'Begivenhed', 'Sted', 'Personer', 'Bands', 'Tags', 'Synlighed', 'Intern note', 'Uploadet'];
                foreach (array_chunk($ids, 200) as $chunk) {
                    $notes = $by('SELECT id, notes_internal, created_at FROM ' . Db::t('images') . ' WHERE id IN (%s)', $chunk);
                    foreach (Images::shapeMany($chunk) as $img) {
                        $id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('images') . ' WHERE uid = %s', $img['uid']));
                        $rows[] = [$img['uid'], $img['caption'], self::date($img['sort_date']), $img['event']['name'] ?? '', $img['location'] ?? '', implode(', ', array_column($img['persons'], 'name')), implode(', ', array_column($img['bands'], 'name')), implode(', ', $img['tags']), self::VIS_OUT[$img['visibility']], $notes[$id]['notes_internal'] ?? '', $notes[$id]['created_at'] ?? ''];
                    }
                }
        }
        $rows = array_map(static fn(array $r): array => array_map(static fn($v): string => $v === null ? '' : (string) $v, $r), $rows);
        return ['headers' => $headers, 'rows' => $rows];
    }

    /** 'YYYY-MM-00' → 'YYYY-MM', 'YYYY-00-00' → 'YYYY'. */
    private static function date(?string $d): string
    {
        if ($d === null || $d === '') {
            return '';
        }
        return (string) preg_replace(['/-00-00$/', '/-00$/'], ['', ''], $d);
    }

    /** Filindhold til download: ['filename','mime','body']. */
    public static function export(string $type, string $format, array $query = []): array
    {
        $t = self::table($type, $query);
        $base = 'fotoindeks-' . ['persons' => 'personer', 'bands' => 'bands', 'organizations' => 'organisationer', 'events' => 'begivenheder', 'images' => 'billeder'][$type] . '-' . gmdate('Y-m-d');
        AuditLog::log('eksport', rtrim($type, 's'), null, sprintf('Eksport af %d %s som %s', count($t['rows']), Overview::TYPES[$type], strtoupper($format)));
        return match ($format) {
            'csv' => ['filename' => $base . '.csv', 'mime' => 'text/csv; charset=utf-8', 'body' => self::csv($t['headers'], $t['rows'])],
            'json' => ['filename' => $base . '.json', 'mime' => 'application/json', 'body' => (string) wp_json_encode(array_map(static fn(array $r): array => array_combine($t['headers'], $r), $t['rows']), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)],
            'xlsx' => ['filename' => $base . '.xlsx', 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'body' => self::xlsx(Overview::TYPES[$type], $t['headers'], $t['rows'])],
            default => throw new ValidationError('Vælg Excel, CSV eller JSON.', ['format' => 'ugyldig']),
        };
    }

    /** CSV med semikolon og BOM, så dansk Excel åbner den korrekt. Formler neutraliseres. */
    public static function csv(array $headers, array $rows): string
    {
        $out = "\xEF\xBB\xBF";
        foreach (array_merge([$headers], $rows) as $r) {
            $out .= implode(';', array_map(static function ($v): string {
                $v = self::safeCell((string) $v);
                return preg_match('/[;"\r\n]/', $v) ? '"' . str_replace('"', '""', $v) . '"' : $v;
            }, $r)) . "\r\n";
        }
        return $out;
    }

    /** Celler, der starter med =, +, - eller @, kunne køre som formler i et regneark. */
    private static function safeCell(string $v): string
    {
        return $v !== '' && strpbrk($v[0], '=+-@') !== false && !is_numeric($v) ? "'" . $v : $v;
    }

    /** Et minimalt, gyldigt XLSX-ark med inline-tekst (ingen formler). */
    public static function xlsx(string $sheetName, array $headers, array $rows): string
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new ValidationError('Serveren kan ikke lave Excel-filer (ZipArchive mangler). Vælg CSV i stedet.', ['format' => 'zip'], 500);
        }
        $x = static fn(string $s): string => htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $col = static function (int $i): string {
            $s = '';
            for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
                $s = chr(65 + ($i - 1) % 26) . $s;
            }
            return $s;
        };
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n" . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>';
        foreach (array_merge([$headers], $rows) as $ri => $r) {
            $sheet .= '<row r="' . ($ri + 1) . '">';
            foreach (array_values($r) as $ci => $v) {
                $v = (string) $v;
                $ref = $col($ci) . ($ri + 1);
                if ($ri > 0 && $v !== '' && preg_match('/^-?(0|[1-9]\d{0,14})$/', $v)) {
                    $sheet .= '<c r="' . $ref . '"><v>' . $v . '</v></c>';
                } elseif ($v !== '') {
                    $sheet .= '<c r="' . $ref . '" t="inlineStr"' . ($ri === 0 ? ' s="1"' : '') . '><is><t xml:space="preserve">' . $x($v) . '</t></is></c>';
                }
            }
            $sheet .= '</row>';
        }
        $sheet .= '</sheetData></worksheet>';
        $tmp = (string) tempnam(get_temp_dir(), 'fi-xlsx');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $x(mb_substr($sheetName, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();
        $body = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $body;
    }

    /** Skabelon med kolonneoverskrifter til import. */
    public static function template(string $type): array
    {
        $headers = array_values(array_map(static fn(array $f): string => $f[0], array_filter(self::fields($type), static fn(string $k): bool => $k !== 'uid', ARRAY_FILTER_USE_KEY)));
        return ['filename' => 'fotoindeks-skabelon-' . $type . '.csv', 'mime' => 'text/csv; charset=utf-8', 'body' => self::csv($headers, [])];
    }

    // ------------------------------------------------------------------ Import

    /** Starter en import og opretter posten i historikken. */
    public static function start(array $d): array
    {
        global $wpdb;
        $type = (string) ($d['type'] ?? '');
        self::fields($type);
        $uid = Ulid::generate();
        $wpdb->insert(Db::t('import_history'), [
            'uid' => $uid, 'filename' => mb_substr(sanitize_file_name((string) ($d['filename'] ?? 'import')), 0, 255), 'entity_type' => $type,
            'rows_total' => max(0, (int) ($d['rows_total'] ?? 0)), 'status' => 'i_gang', 'column_map' => wp_json_encode($d['map'] ?? [], JSON_UNESCAPED_UNICODE),
            'report' => wp_json_encode([]), 'created_by' => get_current_user_id() ?: null, 'created_at' => Db::now(),
        ]);
        Db::check('Importen kunne ikke startes');
        return ['uid' => $uid];
    }

    /**
     * Gennemgår op til 200 rækker uden at gemme noget.
     * @param array $d type, map{feltnøgle: kolonneindeks}, rows[[...]], offset
     */
    public static function preview(array $d): array
    {
        [$type, $rows, $offset] = self::rowsInput($d);
        $out = [];
        $seen = [];
        foreach ($rows as $i => $row) {
            $n = $offset + $i;
            try {
                $values = self::parse($type, $row);
                $key = Text::fold((string) ($values['display_name'] ?? $values['name'] ?? '')) . '|' . ($values['start'] ?? '');
                $match = self::match($type, $values);
                $item = ['row' => $n, 'name' => $values['display_name'] ?? $values['name'] ?? '', 'warnings' => $values['_warnings'] ?? []];
                if ($match !== null) {
                    $current = self::current($type, $match['id']);
                    $item += ['action' => 'match', 'match' => ['uid' => $match['uid'], 'name' => $match['name'], 'via' => $match['via']], 'fill' => [], 'conflicts' => []];
                    foreach ($values as $k => $v) {
                        if ($k[0] === '_' || $k === 'uid' || $v === null || $v === '' || $v === []) {
                            continue;
                        }
                        $cur = $current[$k] ?? null;
                        if ($cur === null || $cur === '' || $cur === []) {
                            $item['fill'][] = self::label($type, $k);
                        } elseif (is_array($v) ? array_diff(array_map([Text::class, 'fold'], $v), array_map([Text::class, 'fold'], (array) $cur)) !== [] : Text::fold((string) $v) !== Text::fold((string) $cur)) {
                            $item['conflicts'][] = ['field' => self::label($type, $k), 'current' => is_array($cur) ? implode(', ', $cur) : (string) $cur, 'file' => is_array($v) ? implode(', ', $v) : (string) $v];
                        }
                    }
                } else {
                    $item['action'] = isset($seen[$key]) ? 'dublet_i_fil' : 'ny';
                    if ($item['action'] === 'dublet_i_fil') {
                        $item['warnings'][] = 'Samme navn står også i række ' . ($seen[$key] + 1) . '.';
                    } else {
                        $possible = match ($type) {
                            'persons' => Persons::duplicates($item['name'], null, 3),
                            'bands' => Duplicates::find('band', $item['name'], null, 3),
                            'organizations' => Duplicates::find('organization', $item['name'], null, 3),
                            default => [],
                        };
                        if ($possible !== []) {
                            $item['similar'] = array_map(static fn(array $p): string => ($p['display_name'] ?? $p['name']) . ' (' . $p['score'] . ' %)', $possible);
                        }
                    }
                }
                $seen[$key] ??= $n;
            } catch (ValidationError $e) {
                $item = ['row' => $n, 'name' => $row['display_name'] ?? $row['name'] ?? '', 'action' => 'fejl', 'error' => $e->getMessage(), 'warnings' => []];
            }
            $out[] = $item;
        }
        return ['rows' => $out];
    }

    /**
     * Udfører op til 200 rækker. decisions: rækkenummer => opret|udfyld|overskriv|spring.
     * Rækker uden valg: nye oprettes, eksisterende springes over (ingen automatisk overskrivning).
     */
    public static function run(array $d): array
    {
        global $wpdb;
        [$type, $rows, $offset] = self::rowsInput($d);
        $hist = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('import_history') . " WHERE uid = %s AND status = 'i_gang'", (string) ($d['import'] ?? '')), ARRAY_A);
        if (!$hist || $hist['entity_type'] !== $type) {
            throw new ValidationError('Importen findes ikke eller er afsluttet. Start forfra.', ['import' => 'ukendt'], 404);
        }
        $decisions = (array) ($d['decisions'] ?? []);
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
        foreach ($rows as $i => $row) {
            $n = $offset + $i;
            $choice = (string) ($decisions[$n] ?? $decisions[(string) $n] ?? '');
            try {
                $values = self::parse($type, $row);
                $match = self::match($type, $values);
                if ($choice === 'spring' || ($match !== null && !in_array($choice, ['udfyld', 'overskriv'], true))) {
                    $result['skipped']++;
                    continue;
                }
                if ($match === null) {
                    self::save($type, null, $values, 'opret');
                    $result['created']++;
                } else {
                    self::save($type, $match, $values, $choice);
                    $result['updated']++;
                }
            } catch (ValidationError $e) {
                $result['errors'][] = ['row' => $n, 'message' => $e->getMessage()];
                $result['skipped']++;
            }
        }
        $report = json_decode((string) $hist['report'], true) ?: [];
        $report = array_slice(array_merge($report, $result['errors']), 0, 500);
        $wpdb->query($wpdb->prepare('UPDATE ' . Db::t('import_history') . ' SET rows_created = rows_created + %d, rows_updated = rows_updated + %d, rows_skipped = rows_skipped + %d, report = %s WHERE id = %d',
            $result['created'], $result['updated'], $result['skipped'], wp_json_encode($report, JSON_UNESCAPED_UNICODE), (int) $hist['id']));
        return $result;
    }

    public static function finish(string $uid, bool $cancelled = false): array
    {
        global $wpdb;
        $t = Db::t('import_history');
        $wpdb->query($wpdb->prepare("UPDATE {$t} SET status = %s, finished_at = %s WHERE uid = %s AND status = 'i_gang'", $cancelled ? 'annulleret' : 'faerdig', Db::now(), $uid));
        $h = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE uid = %s", $uid), ARRAY_A);
        if (!$h) {
            throw new ValidationError('Importen findes ikke.', [], 404);
        }
        AuditLog::log('import', rtrim((string) $h['entity_type'], 's'), null, sprintf('Import af %s: %d oprettet, %d opdateret, %d sprunget over%s', $h['filename'], $h['rows_created'], $h['rows_updated'], $h['rows_skipped'], $cancelled ? ' (afbrudt)' : ''));
        return self::shapeHistory($h);
    }

    public static function history(): array
    {
        global $wpdb;
        return array_map([self::class, 'shapeHistory'], $wpdb->get_results('SELECT * FROM ' . Db::t('import_history') . ' ORDER BY id DESC LIMIT 20', ARRAY_A) ?: []);
    }

    private static function shapeHistory(array $h): array
    {
        return ['uid' => $h['uid'], 'filename' => $h['filename'], 'type' => $h['entity_type'], 'status' => $h['status'], 'total' => (int) $h['rows_total'], 'created' => (int) $h['rows_created'],
            'updated' => (int) $h['rows_updated'], 'skipped' => (int) $h['rows_skipped'], 'errors' => json_decode((string) $h['report'], true) ?: [], 'created_at' => $h['created_at'], 'finished_at' => $h['finished_at']];
    }

    /** @return array{0:string,1:list<array<string,string>>,2:int} rækker som feltnøgle => tekst */
    private static function rowsInput(array $d): array
    {
        $type = (string) ($d['type'] ?? '');
        $fields = self::fields($type);
        $rows = (array) ($d['rows'] ?? []);
        if (count($rows) > self::CHUNK) {
            throw new ValidationError(sprintf('Send højst %d rækker ad gangen.', self::CHUNK), ['rows' => 'for_mange']);
        }
        $map = [];
        foreach ((array) ($d['map'] ?? []) as $field => $col) {
            if (isset($fields[$field]) && $col !== null && $col !== '' && (int) $col >= 0) {
                $map[$field] = (int) $col;
            }
        }
        $nameField = $type === 'persons' ? 'display_name' : 'name';
        if (!isset($map[$nameField]) && !($type === 'persons' && (isset($map['first_name']) || isset($map['last_name'])))) {
            throw new ValidationError('Vælg, hvilken kolonne der indeholder navnet.', ['map' => 'navn']);
        }
        $out = [];
        foreach ($rows as $r) {
            $r = array_values((array) $r);
            $o = [];
            foreach ($map as $field => $col) {
                $o[$field] = Text::clean((string) ($r[$col] ?? ''));
            }
            $out[] = $o;
        }
        return [$type, $out, max(0, (int) ($d['offset'] ?? 0))];
    }

    /** Tekst fra filen → normaliserede værdier. Ukendte kategorier m.m. giver advarsler, ikke nye poster. */
    private static function parse(string $type, array $row): array
    {
        global $wpdb;
        $fields = self::fields($type);
        $v = ['_warnings' => []];
        $split = static fn(string $s): array => array_values(array_filter(array_map([Text::class, 'clean'], preg_split('/\s*[,;|]\s*/u', $s) ?: []), static fn(string $x): bool => $x !== ''));
        foreach ($row as $k => $s) {
            if ($s === '') {
                continue;
            }
            if ($fields[$k][2]) {
                $v[$k] = $split($s);
            } else {
                $v[$k] = $s;
            }
        }
        if ($type === 'persons' && empty($v['display_name'])) {
            $v['display_name'] = Text::clean(implode(' ', array_filter([$v['first_name'] ?? '', $v['middle_name'] ?? '', $v['last_name'] ?? ''])));
        }
        $name = $v['display_name'] ?? $v['name'] ?? '';
        if ($name === '') {
            throw new ValidationError('Rækken har intet navn.', ['name' => 'mangler']);
        }
        if (isset($v['visibility'])) {
            $vis = self::VIS_IN[mb_strtolower($v['visibility'])] ?? null;
            if ($vis === null) {
                throw new ValidationError('Ukendt synlighed: ' . $v['visibility'] . '. Brug Offentlig, Kun godkendte eller Ikke-offentlig.', ['visibility' => 'ugyldig']);
            }
            $v['visibility'] = $vis;
        }
        foreach (['nationalities', 'country'] as $k) {
            if (isset($v[$k])) {
                $v[$k] = is_array($v[$k]) ? array_map([self::class, 'countryCode'], $v[$k]) : self::countryCode($v[$k]);
                foreach ((array) $v[$k] as $c) {
                    if (!preg_match('/^[A-Za-z]{2}$/', $c)) {
                        throw new ValidationError('Land skal være landekoder med to bogstaver (fx DK, SE): ' . $c, [$k => 'ugyldig']);
                    }
                }
                $v[$k] = is_array($v[$k]) ? array_map('strtoupper', $v[$k]) : strtoupper($v[$k]);
            }
        }
        foreach (['birth_year', 'death_year', 'founded_year', 'dissolved_year'] as $k) {
            if (isset($v[$k]) && !preg_match('/^\d{4}$/', $v[$k])) {
                throw new ValidationError(self::label($type, $k) . ' skal være et årstal: ' . $v[$k], [$k => 'ugyldig']);
            }
        }
        if (isset($v['categories'])) {
            $ok = [];
            foreach ($v['categories'] as $c) {
                $uid = self::categoryUid($c);
                if ($uid === null) {
                    $v['_warnings'][] = 'Ukendt kategori springes over: ' . $c;
                } else {
                    $ok[] = $uid;
                }
            }
            $v['_categories'] = $ok;
        }
        if (isset($v['type'])) {
            $table = $type === 'events' ? 'event_types' : 'organization_types';
            $id = null;
            foreach ($wpdb->get_results('SELECT id, name FROM ' . Db::t($table), ARRAY_A) ?: [] as $t) {
                if (Text::fold($t['name']) === Text::fold($v['type'])) {
                    $id = (int) $t['id'];
                }
            }
            if ($id === null) {
                $v['_warnings'][] = 'Ukendt type springes over: ' . $v['type'];
                unset($v['type']);
            } else {
                $v['_type'] = $id;
            }
        }
        foreach (['start', 'end'] as $k) {
            if (isset($v[$k])) {
                $p = self::parseDate($v[$k]);
                if ($p === null) {
                    throw new ValidationError('Datoen kan ikke læses: ' . $v[$k] . '. Brug fx 2024, 2024-06 eller 2024-06-21.', [$k => 'ugyldig']);
                }
                $v['_' . $k] = $p;
                $v[$k] = \Fotoindeks\Support\Input::sortDate(...$p);
            }
        }
        return $v;
    }

    /** Almindelige landenavne på dansk og engelsk → landekode. Andet lades urørt (og afvises, hvis det ikke er en kode). */
    private static function countryCode(string $c): string
    {
        $map = ['danmark' => 'DK', 'denmark' => 'DK', 'sverige' => 'SE', 'sweden' => 'SE', 'norge' => 'NO', 'norway' => 'NO', 'island' => 'IS', 'iceland' => 'IS', 'finland' => 'FI',
            'faeroerne' => 'FO', 'faroe islands' => 'FO', 'gronland' => 'GL', 'greenland' => 'GL', 'tyskland' => 'DE', 'germany' => 'DE', 'holland' => 'NL', 'nederlandene' => 'NL', 'netherlands' => 'NL',
            'belgien' => 'BE', 'belgium' => 'BE', 'frankrig' => 'FR', 'france' => 'FR', 'england' => 'GB', 'storbritannien' => 'GB', 'united kingdom' => 'GB', 'uk' => 'GB', 'irland' => 'IE', 'ireland' => 'IE',
            'spanien' => 'ES', 'spain' => 'ES', 'portugal' => 'PT', 'italien' => 'IT', 'italy' => 'IT', 'schweiz' => 'CH', 'switzerland' => 'CH', 'ostrig' => 'AT', 'austria' => 'AT', 'polen' => 'PL', 'poland' => 'PL',
            'usa' => 'US', 'united states' => 'US', 'canada' => 'CA', 'australien' => 'AU', 'australia' => 'AU', 'japan' => 'JP'];
        return $map[Text::fold($c)] ?? $c;
    }

    /** @return array{0:int,1:?int,2:?int}|null */
    public static function parseDate(string $s): ?array
    {
        $s = trim($s);
        if (preg_match('/^(\d{4})$/', $s, $m)) {
            return [(int) $m[1], null, null];
        }
        if (preg_match('/^(\d{4})-(\d{1,2})$/', $s, $m)) {
            return (int) $m[2] >= 1 && (int) $m[2] <= 12 ? [(int) $m[1], (int) $m[2], null] : null;
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $s, $m) || (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/', $s, $n) && $m = [0, $n[3], $n[2], $n[1]])) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if ($mo === 0) {
                return [$y, null, null];
            }
            if ($d === 0) {
                return $mo <= 12 ? [$y, $mo, null] : null;
            }
            return checkdate($mo, $d, $y) ? [$y, $mo, $d] : null;
        }
        // Excel-serienummer (dage siden 1899-12-30).
        if (preg_match('/^\d{5}$/', $s)) {
            $ts = ((int) $s - 25569) * 86400;
            return [(int) gmdate('Y', $ts), (int) gmdate('n', $ts), (int) gmdate('j', $ts)];
        }
        return null;
    }

    private static function categoryUid(string $name): ?string
    {
        global $wpdb;
        static $all = null;
        $all ??= $wpdb->get_results('SELECT c.uid, c.name, p.name AS parent FROM ' . Db::t('categories') . ' c LEFT JOIN ' . Db::t('categories') . ' p ON p.id = c.parent_id WHERE c.deleted_at IS NULL', ARRAY_A) ?: [];
        $parts = array_map('trim', preg_split('/\s*[\/>]\s*/u', $name) ?: [$name]);
        $leaf = Text::fold((string) end($parts));
        $parent = count($parts) > 1 ? Text::fold($parts[0]) : null;
        $found = [];
        foreach ($all as $c) {
            if (Text::fold($c['name']) === $leaf && ($parent === null || Text::fold((string) $c['parent']) === $parent)) {
                $found[] = $c['uid'];
            }
        }
        return count($found) === 1 ? $found[0] : null; // tvetydige navne kræver "Forælder / Under"
    }

    /** Eksisterende post: samme uid, ellers samme navn (eller alias); begivenheder også samme dato. */
    private static function match(string $type, array $v): ?array
    {
        global $wpdb;
        $t = Db::t($type);
        $nameCol = $type === 'persons' ? 'display_name' : 'name';
        if (!empty($v['uid'])) {
            $r = $wpdb->get_row($wpdb->prepare("SELECT id, uid, {$nameCol} AS name FROM {$t} WHERE uid = %s AND deleted_at IS NULL", $v['uid']), ARRAY_A);
            if ($r) {
                return ['id' => (int) $r['id'], 'uid' => $r['uid'], 'name' => $r['name'], 'via' => 'uid'];
            }
        }
        $name = (string) ($v['display_name'] ?? $v['name']);
        $fold = Text::fold($name);
        $cands = $type === 'events'
            ? $wpdb->get_results($wpdb->prepare("SELECT id, uid, name, sort_date FROM {$t} WHERE deleted_at IS NULL AND name = %s", $name), ARRAY_A)
            : $wpdb->get_results($wpdb->prepare("SELECT id, uid, {$nameCol} AS name FROM {$t} WHERE deleted_at IS NULL AND (sort_name = %s OR {$nameCol} = %s)", Text::sortKey($name), $name), ARRAY_A);
        foreach ($cands ?: [] as $r) {
            if (Text::fold((string) $r['name']) === $fold && ($type !== 'events' || ($r['sort_date'] ?? null) === ($v['start'] ?? null))) {
                return ['id' => (int) $r['id'], 'uid' => $r['uid'], 'name' => $r['name'], 'via' => 'navn'];
            }
        }
        $alias = ['persons' => ['person_aliases', 'person_id'], 'bands' => ['band_aliases', 'band_id'], 'organizations' => ['organization_aliases', 'organization_id']][$type] ?? null;
        if ($alias) {
            $r = $wpdb->get_row($wpdb->prepare('SELECT x.id, x.uid, x.' . $nameCol . ' AS name FROM ' . Db::t($alias[0]) . " a JOIN {$t} x ON x.id = a.{$alias[1]} AND x.deleted_at IS NULL WHERE a.alias = %s", $name), ARRAY_A);
            if ($r) {
                return ['id' => (int) $r['id'], 'uid' => $r['uid'], 'name' => $r['name'], 'via' => 'alias'];
            }
        }
        return null;
    }

    /** Nuværende værdier i importens feltnavne (til sammenligning). */
    private static function current(string $type, int $id): array
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t($type) . ' WHERE id = %d', $id), ARRAY_A) ?: [];
        $col = static fn(string $sql): array => $wpdb->get_col($wpdb->prepare($sql, $id)) ?: [];
        $out = array_intersect_key($r, self::fields($type));
        if (isset($r['country_code'])) {
            $out['country'] = $r['country_code'];
        }
        $rel = ['persons' => ['person', 'person_id'], 'bands' => ['band', 'band_id'], 'organizations' => ['organization', 'organization_id'], 'events' => ['event', 'event_id']][$type];
        $out['tags'] = $col('SELECT g.name FROM ' . Db::t($rel[0] . '_tags') . ' x JOIN ' . Db::t('tags') . " g ON g.id = x.tag_id WHERE x.{$rel[1]} = %d");
        if ($type !== 'events') {
            $out['categories'] = $col('SELECT c.name FROM ' . Db::t($rel[0] . '_categories') . ' x JOIN ' . Db::t('categories') . " c ON c.id = x.category_id WHERE x.{$rel[1]} = %d");
            $out['aliases'] = $col('SELECT alias FROM ' . Db::t($rel[0] . '_aliases') . " WHERE {$rel[1]} = %d");
        }
        if ($type === 'persons') {
            $out['nationalities'] = $col('SELECT country_code FROM ' . Db::t('person_nationalities') . ' WHERE person_id = %d');
        }
        if ($type === 'events') {
            $out['start'] = $r['sort_date'];
            $loc = $r['location_id'] ? $wpdb->get_row($wpdb->prepare('SELECT name, city, country_code FROM ' . Db::t('locations') . ' WHERE id = %d', (int) $r['location_id']), ARRAY_A) : null;
            $out['location'] = $loc['name'] ?? null;
            $out['city'] = $loc['city'] ?? null;
            $out['country'] = $loc['country_code'] ?? null;
            $out['series'] = $r['series_id'] ? $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . Db::t('event_series') . ' WHERE id = %d', (int) $r['series_id'])) : null;
        }
        if (isset($r['event_type_id'])) {
            $out['type'] = $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . Db::t('event_types') . ' WHERE id = %d', (int) $r['event_type_id']));
        } elseif (isset($r['type_id'])) {
            $out['type'] = $wpdb->get_var($wpdb->prepare('SELECT name FROM ' . Db::t('organization_types') . ' WHERE id = %d', (int) $r['type_id']));
        }
        return $out;
    }

    /** Opretter eller opdaterer via de almindelige domæneklasser (samme validering og log som i brugerfladen). */
    private static function save(string $type, ?array $match, array $v, string $mode): void
    {
        $current = $match !== null ? self::current($type, $match['id']) : [];
        $fillOnly = $mode === 'udfyld';
        $empty = static fn($x): bool => $x === null || $x === '' || $x === [];
        $use = static fn(string $k): bool => array_key_exists($k, $v) && !$empty($v[$k]) && (!$fillOnly || $empty($current[$k] ?? null));
        $payload = [];
        foreach (['display_name', 'first_name', 'middle_name', 'last_name', 'artist_name', 'profession', 'name', 'genre', 'city', 'organizer', 'notes_internal', 'description_public', 'visibility', 'country'] as $k) {
            if ($use($k) && isset(self::fields($type)[$k])) {
                $payload[$k] = $v[$k];
            }
        }
        if ($type === 'events') {
            unset($payload['city'], $payload['country']);
        }
        foreach (['founded_year', 'dissolved_year', 'death_year'] as $k) {
            if ($use($k)) {
                $payload[$k] = (int) $v[$k];
            }
        }
        if ($use('birth_year')) {
            $payload['birth'] = ['year' => (int) $v['birth_year'], 'month' => null, 'day' => null];
        }
        // Lister: "udfyld" og "overskriv" lægger til (der slettes aldrig noget fra en liste ved import).
        $merge = static fn(array $cur, array $new): array => array_values(array_unique(array_merge($cur, $new)));
        if (!empty($v['tags'])) {
            $payload['tags'] = $merge($current['tags'] ?? [], $v['tags']);
        }
        if (!empty($v['_categories'])) {
            $have = $match !== null ? self::categoryUidsFor($type, $match['id']) : [];
            $payload['categories'] = $merge($have, $v['_categories']);
        }
        if (!empty($v['aliases'])) {
            $existing = $current['aliases'] ?? [];
            $payload['aliases'] = array_map(static fn(string $a): array => ['alias' => $a, 'type' => 'andet'], $merge($existing, $v['aliases']));
            if ($type === 'organizations') {
                $payload['aliases'] = array_column($payload['aliases'], 'alias');
            }
        }
        if (!empty($v['nationalities'])) {
            $payload['nationalities'] = $merge($current['nationalities'] ?? [], $v['nationalities']);
        }
        if (isset($v['_type']) && $use('type')) {
            $payload['type'] = $v['_type'];
        }
        if ($type === 'events') {
            foreach (['start', 'end'] as $k) {
                if (isset($v['_' . $k]) && $use($k)) {
                    $payload[$k] = ['year' => $v['_' . $k][0], 'month' => $v['_' . $k][1], 'day' => $v['_' . $k][2]];
                }
            }
            if (($use('location') || $use('city')) && !($fillOnly && !$empty($current['location'] ?? null))) {
                $payload['location'] = ['name' => $v['location'] ?? '', 'city' => $v['city'] ?? '', 'country' => $v['country'] ?? ''];
            }
            if ($use('series')) {
                $payload['series'] = ['name' => $v['series']];
            }
        }
        if ($type === 'organizations' && isset($payload['aliases']) && is_array($payload['aliases'][0] ?? null)) {
            $payload['aliases'] = array_column($payload['aliases'], 'alias');
        }
        $cls = ['persons' => Persons::class, 'bands' => Bands::class, 'organizations' => Organizations::class, 'events' => Events::class][$type];
        if ($match === null) {
            $cls::create($payload);
        } elseif ($payload !== []) {
            $cls::update($match['uid'], $payload);
        }
    }

    private static function categoryUidsFor(string $type, int $id): array
    {
        global $wpdb;
        $rel = ['persons' => ['person_categories', 'person_id'], 'bands' => ['band_categories', 'band_id'], 'organizations' => ['organization_categories', 'organization_id']][$type] ?? null;
        if (!$rel) {
            return [];
        }
        return $wpdb->get_col($wpdb->prepare('SELECT c.uid FROM ' . Db::t($rel[0]) . ' x JOIN ' . Db::t('categories') . " c ON c.id = x.category_id WHERE x.{$rel[1]} = %d", $id)) ?: [];
    }

    private static function label(string $type, string $k): string
    {
        return self::fields($type)[$k][0] ?? $k;
    }
}
