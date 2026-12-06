<?php
declare(strict_types=1);

namespace Fotoindeks\Access;

use Fotoindeks\Database\Db;
use Fotoindeks\Domain\AuditLog;
use Fotoindeks\Domain\ValidationError;
use Fotoindeks\Security\Capabilities;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/**
 * Adgangsgrupper, fx "Kollegaer": godkendte brugere, der kun ser det offentlige plus det, der er delt med gruppen.
 *
 * Deling (access_grants) låser kun "Kun godkendte" op for gruppen – "Ikke-offentlig" forbliver lukket for alle.
 * Man kommer ind i en gruppe på fire måder: egen bruger (WordPress-bruger med rollen Preview og en gruppe),
 * gruppens fælles kode, en invitation til gruppen eller et login-link til en mail fra gruppens domæner.
 */
final class Groups
{
    public const TARGETS = ['person' => 'persons', 'band' => 'bands', 'organization' => 'organizations', 'event' => 'events', 'archive_link' => 'archive_links'];
    public const USER_META = 'fotoindeks_group';

    /** @return list<array<string,mixed>> */
    public static function all(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results('SELECT * FROM ' . Db::t('access_groups') . ' WHERE deleted_at IS NULL ORDER BY name', ARRAY_A) ?: [];
        return array_map([self::class, 'shape'], $rows);
    }

    private static function shape(array $r): array
    {
        global $wpdb;
        $id = (int) $r['id'];
        $counts = [];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT target_type, COUNT(*) AS n FROM ' . Db::t('access_grants') . ' WHERE group_id = %d GROUP BY target_type', $id), ARRAY_A) ?: [] as $c) {
            $counts[$c['target_type']] = (int) $c['n'];
        }
        return [
            'uid' => $r['uid'], 'name' => $r['name'], 'description' => $r['description'],
            'has_password' => (string) $r['password_hash'] !== '', 'email_domains' => self::domains((string) $r['email_domains']),
            'shared' => $counts, 'users' => count(get_users(['meta_key' => self::USER_META, 'meta_value' => $id, 'fields' => 'ID'])),
            'sessions' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('preview_sessions') . ' WHERE group_id = %d AND expires_at > %s', $id, Db::now())),
        ];
    }

    public static function idForUid(string $uid): int
    {
        global $wpdb;
        $id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('access_groups') . ' WHERE uid = %s AND deleted_at IS NULL', $uid));
        if (!$id) {
            throw new ValidationError('Gruppen findes ikke.', ['group' => 'ukendt'], 404);
        }
        return $id;
    }

    public static function row(int $id): ?array
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('access_groups') . ' WHERE id = %d AND deleted_at IS NULL', $id), ARRAY_A) ?: null;
    }

    public static function name(int $id): string
    {
        return (string) (self::row($id)['name'] ?? '');
    }

    /** "sn.dk, @jp.dk ; Politiken.dk" → ["sn.dk","jp.dk","politiken.dk"]. @return list<string> */
    public static function domains(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', mb_strtolower($raw)) ?: [] as $d) {
            $d = ltrim(trim($d), '@');
            if ($d !== '') {
                $out[] = $d;
            }
        }
        return array_values(array_unique($out));
    }

    /** @param array<string,mixed> $d name, description, email_domains, password (valgfri; "" = fjern) */
    public static function save(?string $uid, array $d): array
    {
        global $wpdb;
        $row = [];
        if ($uid === null || array_key_exists('name', $d)) {
            $name = Text::clean((string) ($d['name'] ?? ''));
            if ($name === '') {
                throw new ValidationError('Giv gruppen et navn, fx Kollegaer.', ['name' => 'mangler']);
            }
            $row['name'] = mb_substr($name, 0, 190);
        }
        if (array_key_exists('description', $d)) {
            $row['description'] = Text::clean((string) $d['description']) ?: null;
        }
        if (array_key_exists('email_domains', $d)) {
            $domains = self::domains(is_array($d['email_domains']) ? implode(',', $d['email_domains']) : (string) $d['email_domains']);
            foreach ($domains as $dom) {
                if (!preg_match('/^(?=.{3,190}$)([a-z0-9æøå](?:[a-z0-9æøå-]{0,61}[a-z0-9æøå])?\.)+[a-z]{2,}$/u', $dom)) {
                    throw new ValidationError('Ugyldigt domæne: ' . $dom . '. Skriv fx sn.dk.', ['email_domains' => 'ugyldig']);
                }
                if (in_array($dom, ['gmail.com', 'hotmail.com', 'outlook.com', 'live.dk', 'icloud.com', 'yahoo.com', 'yahoo.dk', 'mail.dk', 'me.com', 'hotmail.dk'], true)) {
                    throw new ValidationError($dom . ' er en offentlig mailtjeneste, som alle kan oprette en adresse hos. Brug et arbejdsdomæne.', ['email_domains' => 'offentlig']);
                }
            }
            $row['email_domains'] = $domains === [] ? null : implode(', ', $domains);
        }
        $passwordChanged = false;
        if (array_key_exists('password', $d) && $d['password'] !== null) {
            $pw = (string) $d['password'];
            if ($pw === '') {
                $row['password_hash'] = null;
            } else {
                if (mb_strlen($pw) < 8) {
                    throw new ValidationError('Gruppens kode skal være mindst 8 tegn.', ['password' => 'for_kort']);
                }
                if (Access::hasPassword() && password_verify($pw, (string) get_option('fotoindeks_access_password_hash', ''))) {
                    throw new ValidationError('Gruppens kode må ikke være den samme som den fælles adgangskode.', ['password' => 'samme']);
                }
                foreach ($wpdb->get_results('SELECT uid, password_hash FROM ' . Db::t('access_groups') . ' WHERE deleted_at IS NULL AND password_hash IS NOT NULL', ARRAY_A) ?: [] as $g) {
                    if ($g['uid'] !== $uid && password_verify($pw, (string) $g['password_hash'])) {
                        throw new ValidationError('En anden gruppe har allerede denne kode.', ['password' => 'samme']);
                    }
                }
                $row['password_hash'] = password_hash($pw, PASSWORD_DEFAULT);
            }
            $passwordChanged = true;
        }
        if ($uid === null) {
            $uid = Ulid::generate();
            $wpdb->insert(Db::t('access_groups'), $row + ['uid' => $uid, 'created_at' => Db::now(), 'updated_at' => Db::now()]);
            Db::check('Gruppen kunne ikke oprettes');
            AuditLog::log('opret', 'access', $uid, 'Adgangsgruppe oprettet: ' . $row['name']);
        } else {
            $id = self::idForUid($uid);
            if ($passwordChanged) {
                $wpdb->query($wpdb->prepare('UPDATE ' . Db::t('access_groups') . ' SET password_version = password_version + 1 WHERE id = %d', $id));
                $wpdb->query($wpdb->prepare('DELETE FROM ' . Db::t('preview_sessions') . " WHERE group_id = %d AND kind = 'gruppekode'", $id));
            }
            if ($row !== []) {
                $wpdb->update(Db::t('access_groups'), $row + ['updated_at' => Db::now()], ['id' => $id]);
            }
            AuditLog::log('ret', 'access', $uid, 'Adgangsgruppe ændret' . ($passwordChanged ? ' (ny kode – gamle sessioner lukket)' : ''));
        }
        return self::shape((array) self::row(self::idForUid($uid)));
    }

    /** Sletter gruppen: delinger, sessioner, login-links og invitationer til gruppen lukkes; brugerne mister gruppen. */
    public static function delete(string $uid): void
    {
        global $wpdb;
        $id = self::idForUid($uid);
        $wpdb->delete(Db::t('access_grants'), ['group_id' => $id]);
        $wpdb->delete(Db::t('email_logins'), ['group_id' => $id]);
        $wpdb->delete(Db::t('preview_sessions'), ['group_id' => $id]);
        $wpdb->query($wpdb->prepare('UPDATE ' . Db::t('preview_invitations') . ' SET revoked_at = %s WHERE group_id = %d AND revoked_at IS NULL', Db::now(), $id));
        foreach (get_users(['meta_key' => self::USER_META, 'meta_value' => $id, 'fields' => 'ID']) as $u) {
            delete_user_meta((int) $u, self::USER_META);
            update_user_meta((int) $u, 'fotoindeks_group_removed', 1); // ser intet, før de får en ny gruppe
        }
        $wpdb->update(Db::t('access_groups'), ['deleted_at' => Db::now(), 'password_hash' => null, 'email_domains' => null], ['id' => $id]);
        AuditLog::log('slet', 'access', $uid, 'Adgangsgruppe slettet');
    }

    // ------------------------------------------------------------------ Deling

    private static function targetId(string $type, string $uid): int
    {
        global $wpdb;
        $table = self::TARGETS[$type] ?? throw new ValidationError('Ukendt type.', ['type' => 'ugyldig']);
        $id = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t($table) . ' WHERE uid = %s AND deleted_at IS NULL', $uid));
        if (!$id) {
            throw new ValidationError('Posten findes ikke.', ['target' => 'ukendt'], 404);
        }
        return $id;
    }

    /** Grupper, en post er delt med. @return list<string> gruppe-uid'er */
    public static function sharedWith(string $type, string $uid): array
    {
        global $wpdb;
        $id = self::targetId($type, $uid);
        return $wpdb->get_col($wpdb->prepare('SELECT g.uid FROM ' . Db::t('access_grants') . ' x JOIN ' . Db::t('access_groups') . ' g ON g.id = x.group_id AND g.deleted_at IS NULL WHERE x.target_type = %s AND x.target_id = %d ORDER BY g.name', $type, $id)) ?: [];
    }

    /**
     * Sætter præcis de grupper, en post er delt med. For en begivenhed kan deltagerne (personer og bands) deles med.
     * @param list<string> $groupUids
     */
    public static function setShares(string $type, string $uid, array $groupUids, bool $withParticipants = false): array
    {
        global $wpdb;
        $id = self::targetId($type, $uid);
        $groupIds = array_values(array_unique(array_map([self::class, 'idForUid'], array_map('strval', $groupUids))));
        $t = Db::t('access_grants');
        Db::transaction(static function () use ($wpdb, $t, $type, $id, $groupIds, $withParticipants): void {
            $wpdb->delete($t, ['target_type' => $type, 'target_id' => $id]);
            $add = static function (string $tt, int $tid) use ($wpdb, $t, $groupIds): void {
                foreach ($groupIds as $g) {
                    if (!$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t} WHERE group_id = %d AND target_type = %s AND target_id = %d", $g, $tt, $tid))) {
                        $wpdb->insert($t, ['group_id' => $g, 'target_type' => $tt, 'target_id' => $tid, 'created_at' => Db::now()]);
                    }
                }
            };
            $add($type, $id);
            if ($type === 'event' && $withParticipants) {
                foreach (array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT person_id FROM ' . Db::t('event_persons') . " WHERE event_id = %d AND participation <> 'relateret'", $id)) ?: []) as $pid) {
                    $add('person', $pid);
                }
                foreach (array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT band_id FROM ' . Db::t('event_bands') . ' WHERE event_id = %d', $id)) ?: []) as $bid) {
                    $add('band', $bid);
                }
            }
            Db::check('Delingen kunne ikke gemmes');
        });
        AuditLog::log('ret', $type, $uid, $groupIds === [] ? 'Deling med grupper fjernet' : 'Delt med ' . implode(', ', array_map([self::class, 'name'], $groupIds)) . ($withParticipants ? ' (inkl. deltagere)' : ''));
        return self::sharedWith($type, $uid);
    }

    /** Alt, der er delt med en gruppe (til gruppens side i administrationen). */
    public static function shares(string $groupUid): array
    {
        global $wpdb;
        $gid = self::idForUid($groupUid);
        $out = [];
        $names = ['person' => 'display_name', 'band' => 'name', 'organization' => 'name', 'event' => 'name', 'archive_link' => 'title'];
        foreach (self::TARGETS as $type => $table) {
            $out[$type] = $wpdb->get_results($wpdb->prepare('SELECT t.uid, t.' . $names[$type] . ' AS name, t.visibility FROM ' . Db::t('access_grants') . ' x JOIN ' . Db::t($table) . " t ON t.id = x.target_id AND t.deleted_at IS NULL WHERE x.group_id = %d AND x.target_type = %s ORDER BY 2", $gid, $type), ARRAY_A) ?: [];
        }
        return $out;
    }

    // ------------------------------------------------------------------ Brugere med egen kode

    /** Godkendte brugere med eget login (WordPress-brugere med rollen Preview). */
    /** Roller, der kan styres herfra (aldrig administratorer). */
    public const USER_ROLES = ['fotoindeks_preview', Capabilities::STAFF_ROLE];
    public const LOGIN_META = 'fotoindeks_login';

    public static function users(): array
    {
        $out = [];
        foreach (get_users(['role__in' => self::USER_ROLES, 'orderby' => 'display_name']) as $u) {
            $out[] = self::userShape($u);
        }
        return $out;
    }

    /** Administratorerne (kun til visning – de styres i WordPress). */
    public static function admins(): array
    {
        return array_map(static fn(\WP_User $u): array => ['id' => $u->ID, 'name' => $u->display_name, 'email' => $u->user_email], get_users(['capability' => Capabilities::ADMIN]));
    }

    private static function userShape(\WP_User $u): array
    {
        $staff = in_array(Capabilities::STAFF_ROLE, (array) $u->roles, true);
        $gid = (int) get_user_meta($u->ID, self::USER_META, true);
        $rights = $staff ? Capabilities::rights($u->ID) : [];
        return ['id' => $u->ID, 'name' => $u->display_name, 'email' => $u->user_email, 'login' => $u->user_login,
            'access' => $staff ? Capabilities::presetFor($rights) : 'preview',
            'rights' => $rights,
            'login_method' => !$staff && get_user_meta($u->ID, self::LOGIN_META, true) === 'mail' ? 'mail' : 'kode',
            'group' => !$staff && $gid ? (self::row($gid)['uid'] ?? null) : null, 'group_name' => !$staff && $gid ? self::name($gid) : null,
            'last_login' => get_user_meta($u->ID, 'fotoindeks_last_login', true) ?: null];
    }

    /** En bruger, der kan styres herfra (Preview eller medarbejder), ellers 404. */
    private static function managed(int $id): \WP_User
    {
        $u = get_userdata($id);
        if (!$u || !array_intersect(self::USER_ROLES, (array) $u->roles) || $u->has_cap(Capabilities::ADMIN)) {
            throw new ValidationError('Brugeren findes ikke.', [], 404);
        }
        return $u;
    }

    /**
     * Opretter eller retter en bruger. Der sendes aldrig mail herfra – koden giver du selv videre.
     * @param array<string,mixed> $d name, email, password,
     *   access: preview | laeser | redaktoer | tilpasset (med rights: liste af områder),
     *   login: kode | mail (kun Preview: login-link til brugerens egen mail i stedet for en kode),
     *   group: uid eller "" = alle godkendte (kun Preview)
     */
    public static function saveUser(?int $id, array $d): array
    {
        $name = Text::clean((string) ($d['name'] ?? ''));
        $email = sanitize_email((string) ($d['email'] ?? ''));
        $pw = (string) ($d['password'] ?? '');
        $access = (string) ($d['access'] ?? ($id === null ? 'preview' : ''));
        if ($access !== '' && !in_array($access, ['preview', 'laeser', 'redaktoer', 'tilpasset'], true)) {
            throw new ValidationError('Ukendt rettighed.', ['access' => 'ugyldig']);
        }
        $existing = $id !== null ? self::managed($id) : null;
        $staff = $access !== '' ? $access !== 'preview' : ($existing && in_array(Capabilities::STAFF_ROLE, (array) $existing->roles, true));
        $loginMethod = (string) ($d['login'] ?? '');
        if ($loginMethod !== '' && !in_array($loginMethod, ['kode', 'mail'], true)) {
            throw new ValidationError('Ukendt loginmåde.', ['login' => 'ugyldig']);
        }
        if ($staff && $loginMethod === 'mail') {
            throw new ValidationError('Brugere med adgang til administrationen skal have en kode. Login-link til mail kan kun bruges til at se preview.', ['login' => 'kun_preview']);
        }
        $wasMail = $existing && get_user_meta($existing->ID, self::LOGIN_META, true) === 'mail';
        $useMail = !$staff && ($loginMethod === 'mail' || ($loginMethod === '' && $wasMail));
        $needPw = !$useMail && ($existing === null || $wasMail);
        if ($pw !== '' && mb_strlen($pw) < 8) {
            throw new ValidationError('Brugerens kode skal være mindst 8 tegn.', ['password' => 'for_kort']);
        }
        if ($needPw && $pw === '') {
            throw new ValidationError('Skriv en kode til brugeren (mindst 8 tegn).', ['password' => 'mangler']);
        }
        $role = $staff ? Capabilities::STAFF_ROLE : 'fotoindeks_preview';

        if ($existing === null) {
            if ($name === '' || !is_email($email)) {
                throw new ValidationError('Skriv navn og en gyldig e-mailadresse.', ['email' => 'ugyldig']);
            }
            if (email_exists($email)) {
                throw new ValidationError('Der findes allerede en bruger med denne e-mailadresse.', ['email' => 'findes']);
            }
            $login = sanitize_user(strtolower(strtok($email, '@') ?: 'bruger'), true);
            $base = $login;
            for ($i = 2; username_exists($login); $i++) {
                $login = $base . $i;
            }
            // wp_insert_user sender ingen mail. Ved login-link får brugeren en tilfældig kode, ingen kender.
            $id = wp_insert_user(['user_login' => $login, 'user_email' => $email, 'display_name' => $name, 'first_name' => $name,
                'user_pass' => $useMail ? wp_generate_password(40, true, true) : $pw, 'role' => $role]);
            if (is_wp_error($id)) {
                throw new ValidationError('Brugeren kunne ikke oprettes: ' . $id->get_error_message(), ['email' => 'fejl']);
            }
            AuditLog::log('opret', 'access', null, 'Bruger oprettet: ' . $name . ' (' . ($staff ? $access : 'preview') . ')');
        } else {
            $upd = ['ID' => $id];
            if ($name !== '') {
                $upd['display_name'] = $name;
            }
            if ($email !== '' && is_email($email) && $email !== $existing->user_email) {
                if (email_exists($email)) {
                    throw new ValidationError('Der findes allerede en bruger med denne e-mailadresse.', ['email' => 'findes']);
                }
                $upd['user_email'] = $email;
            }
            if ($useMail && !$wasMail) {
                $upd['user_pass'] = wp_generate_password(40, true, true); // den gamle kode virker ikke længere
            } elseif (!$useMail && $pw !== '') {
                $upd['user_pass'] = $pw; // logger brugeren ud overalt
            }
            $r = wp_update_user($upd);
            if (is_wp_error($r)) {
                throw new ValidationError($r->get_error_message());
            }
            if (!in_array($role, (array) $existing->roles, true)) {
                $existing->set_role($role);
                \WP_Session_Tokens::get_instance((int) $id)->destroy_all(); // ny rolle: log ud
            }
            AuditLog::log('ret', 'access', null, 'Bruger ændret: ' . ($name ?: $existing->display_name) . (isset($upd['user_pass']) ? ' (ny kode)' : ''));
        }
        $id = (int) $id;
        if ($staff) {
            $rights = $access === 'tilpasset' || $access === '' ? Capabilities::clean((array) ($d['rights'] ?? get_user_meta($id, Capabilities::RIGHTS_META, true) ?: [])) : Capabilities::PRESETS[$access];
            update_user_meta($id, Capabilities::RIGHTS_META, $rights);
            delete_user_meta($id, self::USER_META);
            delete_user_meta($id, self::LOGIN_META);
        } else {
            delete_user_meta($id, Capabilities::RIGHTS_META);
            update_user_meta($id, self::LOGIN_META, $useMail ? 'mail' : 'kode');
            if (array_key_exists('group', $d)) {
                $g = (string) $d['group'];
                if ($g === '') {
                    delete_user_meta($id, self::USER_META);
                } else {
                    update_user_meta($id, self::USER_META, self::idForUid($g));
                }
                delete_user_meta($id, 'fotoindeks_group_removed');
            }
        }
        clean_user_cache($id);
        return self::userShape(get_userdata($id));
    }

    public static function deleteUser(int $id): void
    {
        $u = self::managed($id);
        if ($id === get_current_user_id()) {
            throw new ValidationError('Du kan ikke slette dig selv.');
        }
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($id);
        AuditLog::log('slet', 'access', null, 'Bruger slettet: ' . $u->display_name);
    }

    /** Gruppen for en indlogget Preview-bruger: id, 0 = alle godkendte, -1 = ingen (gruppen er slettet). */
    public static function forUser(int $userId): int
    {
        $g = (int) get_user_meta($userId, self::USER_META, true);
        if ($g > 0) {
            return self::row($g) ? $g : -1;
        }
        return get_user_meta($userId, 'fotoindeks_group_removed', true) ? -1 : 0;
    }
}
