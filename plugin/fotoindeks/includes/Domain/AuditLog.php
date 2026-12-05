<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

use Fotoindeks\Database\Db;

/** Logger væsentlige administrative handlinger. */
final class AuditLog
{
    /** @param array<string,mixed>|null $diff */
    public static function log(string $action, string $entityType, ?string $entityUid, string $summary, ?array $diff = null): void
    {
        global $wpdb;
        $wpdb->insert(Db::t('audit_log'), [
            'user_id'     => get_current_user_id() ?: null,
            'action'      => $action,
            'entity_type' => $entityType,
            'entity_uid'  => $entityUid,
            'summary'     => mb_substr($summary, 0, 500),
            'diff'        => $diff !== null ? wp_json_encode($diff, JSON_UNESCAPED_UNICODE) : null,
            'created_at'  => Db::now(),
        ]);
    }

    /** @return list<array<string,mixed>> */
    public static function recent(int $limit = 10): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT a.action, a.entity_type, a.entity_uid, a.summary, a.created_at, u.display_name AS user_name FROM ' . Db::t('audit_log') . ' a LEFT JOIN ' . $wpdb->users . ' u ON u.ID = a.user_id ORDER BY a.id DESC LIMIT %d',
            $limit
        ), ARRAY_A) ?: [];
        return $rows;
    }
}
