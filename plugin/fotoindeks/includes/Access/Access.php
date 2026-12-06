<?php
declare(strict_types=1);

namespace Fotoindeks\Access;

use Fotoindeks\Database\Db;
use Fotoindeks\Domain\AuditLog;
use Fotoindeks\Domain\ValidationError;
use Fotoindeks\Security\Capabilities;
use Fotoindeks\Security\LoginLimiter;
use Fotoindeks\Support\Input;
use Fotoindeks\Support\Settings;
use Fotoindeks\Support\Text;
use Fotoindeks\Support\Ulid;

/**
 * Godkendt adgang til preview ud over WordPress-brugere med rollen Preview:
 *  - en fælles adgangskode (gemt som hash og versioneret – et skift lukker alle sessioner med den gamle)
 *  - personlige invitationslinks med udløb, maks. antal besøg og tilbagekaldelse
 * Begge giver en session: tilfældigt token i en cookie (HttpOnly, Secure på https, SameSite=Lax);
 * kun tokenets SHA-256 gemmes. Varigheden er en indstilling (standard 30 dage).
 *
 * "Vis som preview": en Fotoindeks-administrator kan vælge perspektiv for sine egne visninger af temaet.
 */
final class Access
{
    public const COOKIE = 'fi_preview';
    public const AS_COOKIE = 'fi_som';
    private const LIMIT_SCOPE = 'preview';

    private static ?array $session = null;
    private static bool $resolved = false;

    public function register(): void
    {
        add_filter('fotoindeks_perspective', [self::class, 'perspectiveFromSession']);
    }

    // ------------------------------------------------------------------ Perspektiv

    /** Gyldig session → godkendt bruger (eller en gruppe: grp:{id}). Ellers uændret (offentlig eller ingen adgang). */
    public static function perspectiveFromSession(string $fallback): string
    {
        $s = self::session();
        if ($s === null) {
            return $fallback;
        }
        return $s['group_id'] ? 'grp:' . $s['group_id'] : 'gk';
    }

    /**
     * Administratorens valgte "Vis som"-perspektiv: pub, gk, grp:{uid} eller inv:{uid}. Null = ingen valgt.
     * Gælder kun for temaet og billed-endpointet, aldrig for administrationens API.
     */
    public static function previewAs(): ?string
    {
        if (!current_user_can(Capabilities::ADMIN)) {
            return null;
        }
        $v = (string) wp_unslash($_COOKIE[self::AS_COOKIE] ?? '');
        if ($v === 'pub' || $v === 'gk') {
            return $v;
        }
        if (preg_match('/^grp:([0-9A-HJKMNP-TV-Z]{26})$/', $v, $m)) {
            global $wpdb;
            $gid = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . Db::t('access_groups') . ' WHERE uid = %s AND deleted_at IS NULL', $m[1]));
            return $gid ? 'grp:' . $gid : (Settings::get('public_part_enabled') ? 'pub' : 'none');
        }
        if (preg_match('/^inv:([0-9A-HJKMNP-TV-Z]{26})$/', $v, $m)) {
            // En bestemt invitation: godkendt, hvis den stadig er gyldig – ellers som en offentlig besøgende.
            $inv = self::invitationRow($m[1]);
            if ($inv === null || !self::invitationUsable($inv)) {
                return Settings::get('public_part_enabled') ? 'pub' : 'none';
            }
            return $inv['group_id'] ? 'grp:' . (int) $inv['group_id'] : 'gk';
        }
        return null;
    }

    public static function setPreviewAs(string $value): void
    {
        if (!current_user_can(Capabilities::ADMIN)) {
            return;
        }
        $ok = $value === 'pub' || $value === 'gk' || preg_match('/^(inv|grp):[0-9A-HJKMNP-TV-Z]{26}$/', $value);
        self::cookie(self::AS_COOKIE, $ok ? $value : '', $ok ? time() + DAY_IN_SECONDS : time() - 3600, false);
    }

    // ------------------------------------------------------------------ Sessioner

    /** Den aktuelle gyldige session (cachet pr. forespørgsel), eller null. */
    public static function session(): ?array
    {
        if (self::$resolved) {
            return self::$session;
        }
        self::$resolved = true;
        $token = (string) ($_COOKIE[self::COOKIE] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return null;
        }
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('preview_sessions') . ' WHERE id = %s', hash('sha256', $token)), ARRAY_A);
        if (!$row || strtotime($row['expires_at'] . ' UTC') < time()) {
            return null;
        }
        $groupId = $row['group_id'] === null ? null : (int) $row['group_id'];
        if ($groupId !== null) {
            $g = $wpdb->get_row($wpdb->prepare('SELECT password_version, email_domains, deleted_at FROM ' . Db::t('access_groups') . ' WHERE id = %d', $groupId), ARRAY_A);
            if (!$g || $g['deleted_at'] !== null) {
                return null; // gruppen er slettet
            }
        }
        if ($row['kind'] === 'adgangskode') {
            if (!Settings::get('access_password') || (int) $row['password_version'] !== self::passwordVersion()) {
                return null;
            }
        } elseif ($row['kind'] === 'gruppekode') {
            if (!isset($g) || (int) $row['password_version'] !== (int) $g['password_version']) {
                return null; // gruppens kode er skiftet eller fjernet
            }
        } elseif ($row['kind'] === 'mail') {
            if (!isset($g) || ($g['email_domains'] ?? '') === '') {
                return null; // domænerne er fjernet fra gruppen
            }
        } else {
            if (!Settings::get('access_invitations')) {
                return null;
            }
            $inv = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('preview_invitations') . ' WHERE id = %d', (int) $row['invitation_id']), ARRAY_A);
            // En tilbagekaldt eller udløbet invitation lukker også de sessioner, den har åbnet.
            if (!$inv || $inv['revoked_at'] !== null || ($inv['expires_at'] !== null && strtotime($inv['expires_at'] . ' UTC') < time())) {
                return null;
            }
        }
        if (strtotime($row['last_seen_at'] . ' UTC') < time() - 300) {
            $wpdb->update(Db::t('preview_sessions'), ['last_seen_at' => Db::now()], ['id' => $row['id']]);
        }
        self::$session = ['kind' => $row['kind'], 'invitation_id' => $row['invitation_id'] === null ? null : (int) $row['invitation_id'], 'group_id' => $groupId, 'expires_at' => $row['expires_at']];
        return self::$session;
    }

    private static function startSession(string $kind, ?int $invitationId, ?int $groupId = null, ?int $passwordVersion = null): void
    {
        global $wpdb;
        $token = self::token();
        $days = max(1, min(365, (int) Settings::get('preview_session_days')));
        $wpdb->insert(Db::t('preview_sessions'), [
            'id' => hash('sha256', $token),
            'kind' => $kind,
            'invitation_id' => $invitationId,
            'password_version' => $kind === 'adgangskode' ? self::passwordVersion() : $passwordVersion,
            'group_id' => $groupId,
            'expires_at' => gmdate('Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS),
            'last_seen_at' => Db::now(),
            'created_at' => Db::now(),
        ]);
        Db::check('Sessionen kunne ikke oprettes');
        self::cookie(self::COOKIE, $token, time() + $days * DAY_IN_SECONDS, true);
        $_COOKIE[self::COOKIE] = $token;
        self::$resolved = false;
        // Ryd udløbne sessioner løbende.
        if (wp_rand(1, 20) === 1) {
            $wpdb->query($wpdb->prepare('DELETE FROM ' . Db::t('preview_sessions') . ' WHERE expires_at < %s', Db::now()));
        }
    }

    public static function logout(): void
    {
        global $wpdb;
        $token = (string) ($_COOKIE[self::COOKIE] ?? '');
        if ($token !== '') {
            $wpdb->delete(Db::t('preview_sessions'), ['id' => hash('sha256', $token)]);
        }
        self::cookie(self::COOKIE, '', time() - 3600, true);
        unset($_COOKIE[self::COOKIE]);
        self::$session = null;
        self::$resolved = true;
    }

    private static function cookie(string $name, string $value, int $expires, bool $httpOnly): void
    {
        if (headers_sent()) {
            return;
        }
        setcookie($name, $value, ['expires' => $expires, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN ?: '', 'secure' => is_ssl(), 'httponly' => $httpOnly, 'samesite' => 'Lax']);
    }

    /** 32 tilfældige bytes, base64url (43 tegn). */
    private static function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    // ------------------------------------------------------------------ Fælles adgangskode

    public static function passwordVersion(): int
    {
        return (int) get_option('fotoindeks_access_password_version', 0);
    }

    public static function hasPassword(): bool
    {
        return (string) get_option('fotoindeks_access_password_hash', '') !== '';
    }

    /** Sætter en ny fælles adgangskode. Alle sessioner med den gamle lukkes (versionen tælles op). */
    public static function setPassword(string $plain): void
    {
        if (mb_strlen($plain) < 8) {
            throw new ValidationError('Den fælles adgangskode skal være mindst 8 tegn.', ['password' => 'for_kort']);
        }
        global $wpdb;
        // Må ikke være en gruppes kode – ellers ville gruppens medlemmer pludselig se alt "Kun godkendte".
        foreach ($wpdb->get_col('SELECT password_hash FROM ' . Db::t('access_groups') . ' WHERE deleted_at IS NULL AND password_hash IS NOT NULL') ?: [] as $h) {
            if (password_verify($plain, (string) $h)) {
                throw new ValidationError('En adgangsgruppe bruger allerede denne kode. Vælg en anden.', ['password' => 'samme']);
            }
        }
        update_option('fotoindeks_access_password_hash', password_hash($plain, PASSWORD_DEFAULT), false);
        update_option('fotoindeks_access_password_version', self::passwordVersion() + 1, false);
        update_option('fotoindeks_access_password_changed', Db::now(), false);
        $wpdb->query("DELETE FROM " . Db::t('preview_sessions') . " WHERE kind = 'adgangskode'");
        AuditLog::log('ret', 'access', null, 'Fælles adgangskode skiftet – alle sessioner med den gamle er lukket');
    }

    /**
     * Login med den fælles adgangskode. Samme begrænsning som WordPress-login: 5 forsøg → 15 min. lås pr. IP.
     * @return true|string true eller en fejlbesked
     */
    public static function loginWithPassword(string $plain): bool|string
    {
        global $wpdb;
        $main = Settings::get('access_password') && self::hasPassword();
        $groups = $wpdb->get_results('SELECT id, password_hash, password_version FROM ' . Db::t('access_groups') . ' WHERE deleted_at IS NULL AND password_hash IS NOT NULL', ARRAY_A) ?: [];
        if (!$main && $groups === []) {
            return 'Login med adgangskode er ikke slået til.';
        }
        $key = LoginLimiter::key('', self::LIMIT_SCOPE);
        if (LoginLimiter::isLocked($key, self::LIMIT_SCOPE)) {
            return sprintf('For mange forkerte forsøg. Prøv igen om %d minutter.', (int) Settings::get('login_lock_minutes'));
        }
        // Den fælles kode giver alt "Kun godkendte"; en gruppes kode giver gruppens udvalg.
        if ($main && password_verify($plain, (string) get_option('fotoindeks_access_password_hash', ''))) {
            LoginLimiter::record($key, true, self::LIMIT_SCOPE);
            self::startSession('adgangskode', null);
            return true;
        }
        foreach ($groups as $g) {
            if (password_verify($plain, (string) $g['password_hash'])) {
                LoginLimiter::record($key, true, self::LIMIT_SCOPE);
                self::startSession('gruppekode', null, (int) $g['id'], (int) $g['password_version']);
                return true;
            }
        }
        LoginLimiter::record($key, false, self::LIMIT_SCOPE);
        return 'Forkert adgangskode.';
    }

    /** Kan man logge ind med en kode (den fælles eller en gruppes)? */
    public static function passwordLoginAvailable(): bool
    {
        global $wpdb;
        return (Settings::get('access_password') && self::hasPassword())
            || (bool) $wpdb->get_var('SELECT 1 FROM ' . Db::t('access_groups') . ' WHERE deleted_at IS NULL AND password_hash IS NOT NULL LIMIT 1');
    }

    /** Har mindst én gruppe maildomæner (login-link)? */
    public static function emailLoginAvailable(): bool
    {
        global $wpdb;
        return (bool) $wpdb->get_var('SELECT 1 FROM ' . Db::t('access_groups') . " WHERE deleted_at IS NULL AND email_domains IS NOT NULL AND email_domains <> '' LIMIT 1")
            || (Settings::get('access_preview_role') && get_users(['role' => 'fotoindeks_preview', 'meta_key' => Groups::LOGIN_META, 'meta_value' => 'mail', 'number' => 1, 'fields' => 'ID']) !== []);
    }

    /**
     * Login for en bruger med egen kode (Preview eller medarbejder). Administratorer logger ind via WordPress, og
     * brugere med login-link har ingen kode. Samme svar ved ukendt bruger og forkert kode.
     * @return true|string
     */
    public static function loginAsUser(string $login, string $plain): bool|string
    {
        $login = trim($login);
        $key = LoginLimiter::key(strtolower($login), self::LIMIT_SCOPE);
        $ipKey = LoginLimiter::key('', self::LIMIT_SCOPE);
        if (LoginLimiter::isLocked($ipKey, self::LIMIT_SCOPE) || LoginLimiter::isLocked($key, self::LIMIT_SCOPE)) {
            return sprintf('For mange forkerte forsøg. Prøv igen om %d minutter.', (int) Settings::get('login_lock_minutes'));
        }
        $fail = 'Forkert bruger eller kode.';
        $u = is_email($login) ? get_user_by('email', $login) : get_user_by('login', $login);
        if (!$u || !array_intersect(Groups::USER_ROLES, (array) $u->roles) || $u->has_cap(Capabilities::ADMIN) || $plain === ''
            || get_user_meta($u->ID, Groups::LOGIN_META, true) === 'mail') {
            LoginLimiter::record($key, false, self::LIMIT_SCOPE);
            LoginLimiter::record($ipKey, false, self::LIMIT_SCOPE);
            return $fail;
        }
        if (!Settings::get('access_preview_role') && !in_array(Capabilities::STAFF_ROLE, (array) $u->roles, true)) {
            return 'Login med egen bruger er ikke slået til.';
        }
        $res = wp_signon(['user_login' => $u->user_login, 'user_password' => $plain, 'remember' => true], is_ssl());
        if (is_wp_error($res)) {
            LoginLimiter::record($key, false, self::LIMIT_SCOPE);
            LoginLimiter::record($ipKey, false, self::LIMIT_SCOPE);
            return $fail;
        }
        LoginLimiter::record($key, true, self::LIMIT_SCOPE);
        wp_set_current_user($res->ID);
        return true;
    }

    // ------------------------------------------------------------------ Login med mail fra et godkendt domæne

    /**
     * Sender et engangslink (gyldigt i 30 minutter), hvis mailens domæne hører til en gruppe.
     * Svaret er det samme, uanset om domænet giver adgang, så man ikke kan afprøve domæner.
     */
    public static function requestEmailLogin(string $email): string
    {
        global $wpdb;
        $neutral = 'Hvis adressen giver adgang, har vi sendt et login-link. Det virker i 30 minutter. Tjek også spam.';
        $email = strtolower(trim(sanitize_email($email)));
        $key = LoginLimiter::key($email, self::LIMIT_SCOPE);
        $ipKey = LoginLimiter::key('', self::LIMIT_SCOPE);
        if (LoginLimiter::isLocked($ipKey, self::LIMIT_SCOPE) || LoginLimiter::isLocked($key, self::LIMIT_SCOPE)) {
            return sprintf('For mange forsøg. Prøv igen om %d minutter.', (int) Settings::get('login_lock_minutes'));
        }
        // Hver forespørgsel tæller som et forsøg, så der ikke kan sendes mange mails.
        LoginLimiter::record($key, false, self::LIMIT_SCOPE);
        LoginLimiter::record($ipKey, false, self::LIMIT_SCOPE);
        if (!is_email($email)) {
            return 'Skriv en gyldig e-mailadresse.';
        }
        $domain = substr($email, strrpos($email, '@') + 1);
        $userId = null;
        $u = get_user_by('email', $email);
        if ($u && Settings::get('access_preview_role') && in_array('fotoindeks_preview', (array) $u->roles, true) && get_user_meta($u->ID, Groups::LOGIN_META, true) === 'mail') {
            $userId = (int) $u->ID;
        }
        $groupId = null;
        foreach ($userId !== null ? [] : ($wpdb->get_results('SELECT id, email_domains FROM ' . Db::t('access_groups') . ' WHERE deleted_at IS NULL AND email_domains IS NOT NULL ORDER BY id', ARRAY_A) ?: []) as $g) {
            if (in_array($domain, Groups::domains((string) $g['email_domains']), true)) {
                $groupId = (int) $g['id'];
                break;
            }
        }
        if ($groupId === null && $userId === null) {
            return $neutral;
        }
        $token = self::token();
        $wpdb->insert(Db::t('email_logins'), ['token_hash' => hash('sha256', $token), 'email' => $email, 'group_id' => $groupId, 'user_id' => $userId, 'expires_at' => gmdate('Y-m-d H:i:s', time() + 30 * MINUTE_IN_SECONDS), 'created_at' => Db::now()]);
        $url = home_url('/adgang/mail/' . $token);
        $name = (string) Settings::get('system_name');
        wp_mail($email, "Log ind på {$name}", "Hej\n\nKlik på linket for at logge ind på {$name}:\n{$url}\n\nLinket virker i 30 minutter og kun én gang.\nHar du ikke bedt om det, kan du se bort fra mailen.\n");
        AuditLog::log('ret', 'access', null, $userId !== null ? 'Login-link sendt til en bruger' : 'Login-link sendt til en adresse på ' . $domain);
        return $neutral;
    }

    /** Bruger et login-link fra mailen. @return true|string */
    public static function useEmailLogin(string $token): bool|string
    {
        global $wpdb;
        $fail = 'Linket er ikke gyldigt længere. Bed om et nyt på login-siden.';
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return $fail;
        }
        $t = Db::t('email_logins');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE token_hash = %s", hash('sha256', $token)), ARRAY_A);
        if (!$row || $row['used_at'] !== null || strtotime($row['expires_at'] . ' UTC') < time()) {
            return $fail;
        }
        // Atomisk: kun ét klik kan bruge linket.
        if (!$wpdb->query($wpdb->prepare("UPDATE {$t} SET used_at = %s WHERE id = %d AND used_at IS NULL", Db::now(), (int) $row['id']))) {
            return $fail;
        }
        if (!empty($row['user_id'])) {
            // Login-link for en bestemt bruger: brugeren skal stadig findes, være Preview og bruge login-link.
            $u = get_userdata((int) $row['user_id']);
            if (!$u || !Settings::get('access_preview_role') || !in_array('fotoindeks_preview', (array) $u->roles, true)
                || get_user_meta($u->ID, Groups::LOGIN_META, true) !== 'mail' || strtolower($u->user_email) !== strtolower((string) $row['email'])) {
                return $fail;
            }
            wp_set_auth_cookie($u->ID, true, is_ssl());
            wp_set_current_user($u->ID);
            update_user_meta($u->ID, 'fotoindeks_last_login', gmdate('Y-m-d H:i:s'));
            AuditLog::log('ret', 'access', null, 'Login med login-link: ' . $u->display_name);
            return true;
        }
        $g = $wpdb->get_row($wpdb->prepare('SELECT id, email_domains FROM ' . Db::t('access_groups') . ' WHERE id = %d AND deleted_at IS NULL', (int) $row['group_id']), ARRAY_A);
        $domain = substr((string) $row['email'], strrpos((string) $row['email'], '@') + 1);
        if (!$g || !in_array($domain, Groups::domains((string) $g['email_domains']), true)) {
            return $fail; // domænet er fjernet fra gruppen i mellemtiden
        }
        self::startSession('mail', null, (int) $g['id']);
        AuditLog::log('ret', 'access', null, 'Login med mail på ' . $domain);
        return true;
    }

    // ------------------------------------------------------------------ Invitationer

    /**
     * Opretter en invitation. Linket (med tokenet) returneres kun her – kun hashen gemmes.
     * @param array<string,mixed> $d label, email, expires (YYYY-MM-DD), max_uses
     * @return array{uid:string,url:string}
     */
    public static function createInvitation(array $d): array
    {
        global $wpdb;
        $in = new Input($d);
        $label = $in->name('label', 'Skriv, hvem invitationen er til.', 190);
        $email = trim((string) ($d['email'] ?? ''));
        if ($email !== '' && !is_email($email)) {
            throw new ValidationError('E-mailadressen er ugyldig.', ['email' => 'ugyldig']);
        }
        $expires = self::expires($d['expires'] ?? null);
        $max = isset($d['max_uses']) && $d['max_uses'] !== '' && $d['max_uses'] !== null ? (int) $d['max_uses'] : null;
        if ($max !== null && ($max < 1 || $max > 100000)) {
            throw new ValidationError('Maks. antal besøg skal være mindst 1.', ['max_uses' => 'ugyldig']);
        }
        $groupId = !empty($d['group']) ? Groups::idForUid((string) $d['group']) : null;
        $token = self::token();
        $uid = Ulid::generate();
        $wpdb->insert(Db::t('preview_invitations'), [
            'group_id' => $groupId,
            'uid' => $uid, 'label' => $label, 'email' => $email === '' ? null : $email, 'token_hash' => hash('sha256', $token),
            'max_uses' => $max, 'expires_at' => $expires, 'created_by' => get_current_user_id() ?: null, 'created_at' => Db::now(),
        ]);
        Db::check('Invitationen kunne ikke oprettes');
        AuditLog::log('opret', 'invitation', $uid, 'Invitation oprettet: ' . $label);
        return ['uid' => $uid, 'url' => home_url('/adgang/' . $token)];
    }

    private static function expires(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) {
            throw new ValidationError('Udløbsdatoen er ugyldig.', ['expires' => 'ugyldig']);
        }
        if ($v < gmdate('Y-m-d')) {
            throw new ValidationError('Udløbsdatoen ligger i fortiden.', ['expires' => 'fortid']);
        }
        return $v . ' 23:59:59';
    }

    public static function revokeInvitation(string $uid): void
    {
        global $wpdb;
        $inv = self::invitationRow($uid) ?? throw new ValidationError('Invitationen findes ikke.', [], 404);
        $wpdb->update(Db::t('preview_invitations'), ['revoked_at' => Db::now()], ['id' => (int) $inv['id']]);
        $wpdb->delete(Db::t('preview_sessions'), ['invitation_id' => (int) $inv['id']]);
        AuditLog::log('ret', 'invitation', $uid, 'Invitation tilbagekaldt: ' . $inv['label']);
    }

    /** Forny: ny udløbsdato (og evt. nyt maks.), genåbner en tilbagekaldt invitation med samme link. */
    public static function renewInvitation(string $uid, array $d): void
    {
        global $wpdb;
        $inv = self::invitationRow($uid) ?? throw new ValidationError('Invitationen findes ikke.', [], 404);
        $row = ['revoked_at' => null, 'expires_at' => self::expires($d['expires'] ?? null)];
        if (array_key_exists('max_uses', $d)) {
            $row['max_uses'] = $d['max_uses'] === null || $d['max_uses'] === '' ? null : max(1, (int) $d['max_uses']);
            $row['use_count'] = 0;
        }
        $wpdb->update(Db::t('preview_invitations'), $row, ['id' => (int) $inv['id']]);
        AuditLog::log('ret', 'invitation', $uid, 'Invitation fornyet: ' . $inv['label']);
    }

    public static function invitationRow(string $uid): ?array
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('preview_invitations') . ' WHERE uid = %s', $uid), ARRAY_A);
        return $r ?: null;
    }

    private static function invitationUsable(array $inv): bool
    {
        return Settings::get('access_invitations') && $inv['revoked_at'] === null
            && ($inv['expires_at'] === null || strtotime($inv['expires_at'] . ' UTC') >= time())
            && ($inv['max_uses'] === null || (int) $inv['use_count'] < (int) $inv['max_uses']);
    }

    /** Status til visning: aktiv, udløbet, tilbagekaldt eller opbrugt. */
    private static function invitationState(array $inv): string
    {
        if ($inv['revoked_at'] !== null) {
            return 'tilbagekaldt';
        }
        if ($inv['expires_at'] !== null && strtotime($inv['expires_at'] . ' UTC') < time()) {
            return 'udløbet';
        }
        if ($inv['max_uses'] !== null && (int) $inv['use_count'] >= (int) $inv['max_uses']) {
            return 'opbrugt';
        }
        return 'aktiv';
    }

    /**
     * Et besøg via invitationslinket: tæller et besøg og giver en session.
     * @return true|string true eller en neutral fejlbesked (afslører ikke, om linket har eksisteret)
     */
    public static function useInvitation(string $token): bool|string
    {
        global $wpdb;
        $fail = 'Linket er ikke gyldigt længere. Kontakt fotografen for et nyt.';
        if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
            return $fail;
        }
        $inv = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Db::t('preview_invitations') . ' WHERE token_hash = %s', hash('sha256', $token)), ARRAY_A);
        if (!$inv || !self::invitationUsable($inv)) {
            return $fail;
        }
        // Atomisk optælling, så maks. antal besøg holder ved samtidige klik.
        $n = $wpdb->query($wpdb->prepare(
            'UPDATE ' . Db::t('preview_invitations') . ' SET use_count = use_count + 1, last_used_at = %s WHERE id = %d AND (max_uses IS NULL OR use_count < max_uses)',
            Db::now(),
            (int) $inv['id']
        ));
        if (!$n) {
            return $fail;
        }
        if ($inv['group_id'] !== null && !Groups::row((int) $inv['group_id'])) {
            return $fail;
        }
        self::startSession('invitation', (int) $inv['id'], $inv['group_id'] === null ? null : (int) $inv['group_id']);
        return true;
    }

    /** Invitationer til administrationen (aldrig med token eller hash). */
    public static function invitations(): array
    {
        global $wpdb;
        $rows = $wpdb->get_results('SELECT i.*, (SELECT COUNT(*) FROM ' . Db::t('preview_sessions') . ' s WHERE s.invitation_id = i.id AND s.expires_at > \'' . esc_sql(Db::now()) . '\') AS sessions FROM ' . Db::t('preview_invitations') . ' i ORDER BY i.created_at DESC, i.id DESC', ARRAY_A) ?: [];
        return array_map(static fn(array $r): array => [
            'uid' => $r['uid'], 'label' => $r['label'], 'email' => $r['email'],
            'max_uses' => $r['max_uses'] === null ? null : (int) $r['max_uses'], 'use_count' => (int) $r['use_count'],
            'expires_at' => $r['expires_at'], 'revoked_at' => $r['revoked_at'], 'last_used_at' => $r['last_used_at'], 'created_at' => $r['created_at'],
            'state' => self::invitationState($r), 'sessions' => (int) $r['sessions'],
            'group' => $r['group_id'] ? (Groups::row((int) $r['group_id'])['uid'] ?? null) : null, 'group_name' => $r['group_id'] ? Groups::name((int) $r['group_id']) : null,
        ], $rows);
    }

    /** Sender linket med wp_mail. Linket skal sendes med, da kun hashen er gemt. */
    public static function sendInvitation(string $uid, string $url, string $to = ''): void
    {
        $inv = self::invitationRow($uid) ?? throw new ValidationError('Invitationen findes ikke.', [], 404);
        $to = $to !== '' ? $to : (string) $inv['email'];
        if (!is_email($to)) {
            throw new ValidationError('Skriv en gyldig e-mailadresse.', ['email' => 'ugyldig']);
        }
        if (!str_starts_with($url, home_url('/adgang/'))) {
            throw new ValidationError('Linket er ugyldigt.', ['url' => 'ugyldig']);
        }
        $name = (string) Settings::get('system_name');
        $body = "Hej\n\nDu er inviteret til at se {$name}.\n\nÅbn linket her:\n{$url}\n\n"
            . ($inv['expires_at'] ? 'Linket virker til og med ' . substr((string) $inv['expires_at'], 0, 10) . ".\n" : '')
            . "Del ikke linket med andre.\n";
        if (!wp_mail($to, "Invitation til {$name}", $body)) {
            throw new ValidationError('Mailen kunne ikke sendes. Kopiér linket i stedet.', ['email' => 'afsendelse']);
        }
        AuditLog::log('ret', 'invitation', $uid, 'Invitation sendt som mail');
    }

    /** Oversigt til skærmen "Brugere og adgang". */
    public static function overview(): array
    {
        global $wpdb;
        $count = static function (string $t, string $vis) use ($wpdb): int {
            return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t($t) . ' WHERE deleted_at IS NULL AND visibility = %s', $vis));
        };
        $out = [];
        foreach (['offentlig', 'godkendte', 'ikke_offentlig'] as $v) {
            $out[$v] = ['persons' => $count('persons', $v), 'bands' => $count('bands', $v), 'events' => $count('events', $v), 'images' => $count('images', $v)];
        }
        return [
            'counts' => $out,
            'password_set' => self::hasPassword(),
            'password_changed' => get_option('fotoindeks_access_password_changed') ?: null,
            'sessions' => (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Db::t('preview_sessions') . ' WHERE expires_at > %s', Db::now())),
            'preview_users' => array_map(static fn(\WP_User $u): array => ['id' => $u->ID, 'name' => $u->display_name, 'email' => $u->user_email], get_users(['role' => 'fotoindeks_preview'])),
            'admins' => Groups::admins(),
            'areas' => Capabilities::AREAS,
            'presets' => Capabilities::PRESETS,
            'invitations' => self::invitations(),
            'groups' => Groups::all(),
            'users' => Groups::users(),
            'site' => home_url('/'),
        ];
    }

    /** Lukker alle preview-sessioner (fx "Luk hele siden"). */
    public static function closeAllSessions(): int
    {
        global $wpdb;
        $n = (int) $wpdb->query('DELETE FROM ' . Db::t('preview_sessions'));
        AuditLog::log('ret', 'access', null, 'Alle preview-sessioner lukket');
        return $n;
    }

    public static function slugSafe(string $s): string
    {
        return Text::slug($s);
    }
}
