<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/**
 * Kategorier i to niveauer (kategori → underkategori).
 * Kan oprettes, omdøbes, flyttes, sammenlægges, deaktiveres og slettes. Intet er hardkodet i brugerfladen.
 */
final class Categories
{
    /** @return list<array<string,mixed>> Træ med antal personer pr. kategori. */
    public static function tree(bool $includeInactive = true): array
    {
        global $wpdb;
        $c = Db::t('categories');
        $pc = Db::t('person_categories');
        $p = Db::t('persons');
        $rows = $wpdb->get_results(
            "SELECT c.id, c.uid, c.parent_id, c.name, c.sort_order, c.is_active,
                    (SELECT COUNT(*) FROM {$pc} x JOIN {$p} pp ON pp.id = x.person_id AND pp.deleted_at IS NULL WHERE x.category_id = c.id) AS person_count,
                    (SELECT COUNT(*) FROM " . Db::t('band_categories') . ' x JOIN ' . Db::t('bands') . " b ON b.id = x.band_id AND b.deleted_at IS NULL WHERE x.category_id = c.id) AS band_count,
                    (SELECT COUNT(*) FROM " . Db::t('organization_categories') . ' x JOIN ' . Db::t('organizations') . " o ON o.id = x.organization_id AND o.deleted_at IS NULL WHERE x.category_id = c.id) AS organization_count
             FROM {$c} c WHERE c.deleted_at IS NULL ORDER BY c.sort_order, c.name",
            ARRAY_A
        ) ?: [];
        $byParent = [];
        $uidById = [];
        foreach ($rows as $r) {
            $uidById[(int) $r['id']] = $r['uid'];
        }
        foreach ($rows as $r) {
            if (!$includeInactive && !(int) $r['is_active']) {
                continue;
            }
            $byParent[$r['parent_id'] === null ? 0 : (int) $r['parent_id']][] = $r;
        }
        $shape = static fn(array $r): array => [
            'uid' => $r['uid'],
            'name' => $r['name'],
            'parent_uid' => $r['parent_id'] !== null ? ($uidById[(int) $r['parent_id']] ?? null) : null,
            'sort_order' => (int) $r['sort_order'],
            'is_active' => (bool) (int) $r['is_active'],
            'person_count' => (int) $r['person_count'],
            'band_count' => (int) $r['band_count'],
            'organization_count' => (int) $r['organization_count'],
        ];
        $out = [];
        foreach ($byParent[0] ?? [] as $top) {
            $node = $shape($top);
            $node['children'] = array_map($shape, $byParent[(int) $top['id']] ?? []);
            $out[] = $node;
        }
        return $out;
    }

    public static function idForUid(string $uid): ?int
    {
        global $wpdb;
        $id = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('categories') . ' WHERE uid = %s AND deleted_at IS NULL', $uid));
        return $id !== null ? (int) $id : null;
    }

    /** @return array<string,mixed> */
    private static function row(string $uid): array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('categories') . ' WHERE uid = %s AND deleted_at IS NULL', $uid), ARRAY_A);
        if (!$row) {
            throw new ValidationError('Kategorien findes ikke.', [], 404);
        }
        return $row;
    }

    private static function assertUniqueName(?int $parentId, string $name, ?int $exceptId = null): void
    {
        global $wpdb;
        $c = Db::t('categories');
        $sql = $parentId === null
            ? "SELECT id, name FROM {$c} WHERE parent_id IS NULL AND deleted_at IS NULL"
            :$wpdb->prepare("SELECT id, name FROM {$c} WHERE parent_id = %d AND deleted_at IS NULL", $parentId);
        foreach ($wpdb->get_results($sql, ARRAY_A) ?: [] as $r) {
            if ((int) $r['id'] !== $exceptId && Text::fold($r['name']) === Text::fold($name)) {
                throw new ValidationError(sprintf('Der findes allerede en kategori med navnet "%s" her.', $r['name']), ['name' => 'findes']);
            }
        }
    }

    private static function parentIdFromUid(?string $parentUid): ?int
    {
        if ($parentUid === null || $parentUid === '') {
            return null;
        }
        $parent = self::row($parentUid);
        if ($parent['parent_id'] !== null) {
            throw new ValidationError('En underkategori kan ikke have sine egne underkategorier. Vælg en hovedkategori.', ['parent_uid' => 'niveau']);
        }
        return (int) $parent['id'];
    }

    /** @param array<string,mixed> $data */
    public static function create(array $data): array
    {
        global $wpdb;
        $name = Text::clean((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new ValidationError('Skriv et navn til kategorien.', ['name' => 'mangler']);
        }
        $parentId = self::parentIdFromUid(isset($data['parent_uid']) ? (string) $data['parent_uid'] : null);
        self::assertUniqueName($parentId, $name);
        $c = Db::t('categories');
        $order = (int) $wpdb->get_var($parentId === null
            ? "SELECT COALESCE(MAX(sort_order), 0) + 100 FROM {$c} WHERE parent_id IS NULL"
            : $wpdb->prepare("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM {$c} WHERE parent_id = %d", $parentId));
        $uid = Ulid::generate();
        $wpdb->insert($c, ['uid' => $uid, 'parent_id' => $parentId, 'name' => $name, 'sort_order' => $order, 'created_at' => Db::now(), 'updated_at' => Db::now()]);
        Db::check('Kategori kunne ikke oprettes');
        AuditLog::log('opret', 'kategori', $uid, 'Kategori oprettet: ' . $name);
        return ['uid' => $uid];
    }

    /** @param array<string,mixed> $data omdøb, flyt (parent_uid), deaktivér (is_active), rækkefølge (sort_order) */
    public static function update(string $uid, array $data): void
    {
        global $wpdb;
        $row = self::row($uid);
        $id = (int) $row['id'];
        $set = [];
        $parentId = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;

        if (array_key_exists('parent_uid', $data)) {
            $newParent = self::parentIdFromUid($data['parent_uid'] !== null ? (string) $data['parent_uid'] : null);
            if ($newParent === $id) {
                throw new ValidationError('En kategori kan ikke ligge under sig selv.');
            }
            if ($newParent !== null) {
                $hasChildren = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('categories') . ' WHERE parent_id = %d AND deleted_at IS NULL', $id));
                if ($hasChildren > 0) {
                    throw new ValidationError('Kategorien har underkategorier og kan derfor ikke selv blive en underkategori. Flyt underkategorierne først.');
                }
            }
            $parentId = $newParent;
            $set['parent_id'] = $newParent;
        }
        if (array_key_exists('name', $data)) {
            $name = Text::clean((string) $data['name']);
            if ($name === '') {
                throw new ValidationError('Skriv et navn til kategorien.', ['name' => 'mangler']);
            }
            $set['name'] = $name;
        }
        if (isset($set['name']) || array_key_exists('parent_id', $set)) {
            self::assertUniqueName($parentId, (string) ($set['name'] ?? $row['name']), $id);
        }
        if (array_key_exists('is_active', $data)) {
            $set['is_active'] = $data['is_active'] ? 1 : 0;
        }
        if (array_key_exists('sort_order', $data)) {
            $set['sort_order'] = (int) $data['sort_order'];
        }
        if ($set === []) {
            return;
        }
        $set['updated_at'] = Db::now();
        $wpdb->update(Db::t('categories'), $set, ['id' => $id]);
        Db::check('Kategori kunne ikke gemmes');
        AuditLog::log('ret', 'kategori', $uid, 'Kategori ændret: ' . ($set['name'] ?? $row['name']), $set);
        if (isset($set['name'])) {
            SearchIndex::reindexPersonsInCategory($id);
        }
    }

    /** Sletter kun ubrugte kategorier. Er den i brug, skal den sammenlægges eller deaktiveres. */
    public static function delete(string $uid): void
    {
        global $wpdb;
        $row = self::row($uid);
        $id = (int) $row['id'];
        $used = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('person_categories') . ' WHERE category_id = %d', $id))
              + (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('band_categories') . ' WHERE category_id = %d', $id))
              + (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('organization_categories') . ' WHERE category_id = %d', $id));
        if ($used > 0) {
            throw new ValidationError(sprintf('Kategorien bruges af %d registreringer. Sammenlæg den med en anden kategori, eller deaktivér den.', $used), [], 409);
        }
        $children = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('categories') . ' WHERE parent_id = %d AND deleted_at IS NULL', $id));
        if ($children > 0) {
            throw new ValidationError('Kategorien har underkategorier. Flyt eller slet dem først.', [], 409);
        }
        $wpdb->delete(Db::t('categories'), ['id' => $id]);
        AuditLog::log('slet', 'kategori', $uid, 'Kategori slettet: ' . $row['name']);
    }

    /** Flytter alle tilknytninger fra $uid til $targetUid og sletter derefter $uid. */
    public static function merge(string $uid, string $targetUid): array
    {
        if ($uid === $targetUid) {
            throw new ValidationError('Vælg en anden kategori at lægge den sammen med.');
        }
        $src = self::row($uid);
        $dst = self::row($targetUid);
        $srcId = (int) $src['id'];
        $dstId = (int) $dst['id'];
        global $wpdb;
        $children = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('categories') . ' WHERE parent_id = %d AND deleted_at IS NULL', $srcId));
        if ($children > 0) {
            throw new ValidationError('Kategorien har underkategorier. Flyt dem først, så intet går tabt.', [], 409);
        }
        $moved = Db::transaction(static function () use ($wpdb, $srcId, $dstId): int {
            $moved = 0;
            foreach (['person_categories' => 'person_id', 'band_categories' => 'band_id', 'organization_categories' => 'organization_id'] as $table => $col) {
                $t = Db::t($table);
                $wpdb->query($wpdb->prepare(
                    "INSERT INTO {$t} ({$col}, category_id) SELECT s.{$col}, %d FROM {$t} s WHERE s.category_id = %d AND NOT EXISTS (SELECT 1 FROM {$t} d WHERE d.{$col} = s.{$col} AND d.category_id = %d)",
                    $dstId,
                    $srcId,
                    $dstId
                ));
                Db::check('Sammenlægning fejlede');
                $moved += (int) $wpdb->query($wpdb->prepare("DELETE FROM {$t} WHERE category_id = %d", $srcId));
            }
            $wpdb->delete(Db::t('categories'), ['id' => $srcId]);
            Db::check('Sammenlægning fejlede');
            return $moved;
        });
        AuditLog::log('sammenlaeg', 'kategori', $uid, sprintf('Kategori "%s" lagt sammen med "%s" (%d tilknytninger)', $src['name'], $dst['name'], $moved));
        SearchIndex::reindexPersonsInCategory($dstId);
        return ['moved' => $moved];
    }

    /**
     * Kategori-uid'er → id'er. Ukendte uid'er giver en fejl, så intet forsvinder i stilhed.
     * @param list<string> $uids
     * @return list<int>
     */
    public static function idsForUids(array $uids): array
    {
        $ids = [];
        foreach (array_unique(array_filter(array_map('strval', $uids))) as $uid) {
            $id = self::idForUid($uid);
            if ($id === null) {
                throw new ValidationError('En af de valgte kategorier findes ikke længere. Genindlæs siden.', ['categories' => 'ukendt']);
            }
            $ids[] = $id;
        }
        return $ids;
    }

    /** @return list<int> Kategoriens id plus underkategoriernes id'er (til filtre). */
    public static function withChildren(int $id): array
    {
        global $wpdb;
        $children = $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . Db::t('categories') . ' WHERE parent_id = %d AND deleted_at IS NULL', $id)) ?: [];
        return array_merge([$id], array_map('intval', $children));
    }
}
