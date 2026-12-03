<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Text;

/** Tags genbruges på tværs af profiler. Samme tag med forskellig stavning (store/små bogstaver, accenter) bliver ét. */
final class Tags
{
    public static function ensure(string $name): int
    {
        global $wpdb;
        $t = Db::t('tags');
        $folded = Text::fold($name);
        foreach ($wpdb->get_results("SELECT id, name FROM {$t}", ARRAY_A) ?: [] as $r) {
            if (Text::fold($r['name']) === $folded) {
                return (int) $r['id'];
            }
        }
        $wpdb->insert($t, ['name' => $name, 'created_at' => Db::now()]);
        Db::check('Tag kunne ikke oprettes');
        return (int) $wpdb->insert_id;
    }

    /** @return list<array{name:string,count:int}> */
    public static function all(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results(
            'SELECT t.name, (SELECT COUNT(*) FROM ' . Db::t('person_tags') . ' x WHERE x.tag_id = t.id) AS n FROM ' . Db::t('tags') . ' t ORDER BY t.name',
            ARRAY_A
        ) ?: [];
        return array_map(static fn(array $r): array => ['name' => $r['name'], 'count' => (int) $r['n']], $rows);
    }
}
