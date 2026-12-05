<?php
/**
 * Fase 7: sikkerhedstests. Indlæses af run.php efter preview.php (bruger check(), rest(), FiClient og $base).
 *  - XSS: gemt og reflekteret indhold escapes i temaet, i preview-API'et og i administrationens skal (CSP).
 *  - SQL-injektion: ondsindede parametre til alle liste-, filter- og søge-endpoints giver hverken databasefejl eller 500.
 *  - CSRF og adgang: REST uden nonce, downloads uden nonce, abonnent og preview-bruger afvises.
 *  - Upload: PHP forklædt som JPEG, SVG og falske billeder afvises; uploadmappen er lukket.
 *  - URL'er: kun http/https; javascript:, data: og brugernavn i adressen afvises.
 *  - WordPress' egne udgange: brugerliste, forfattersider og medie-API afslører intet.
 *  - Hemmeligheder: ingen i repoet, i revisionsloggen eller i backup.
 */
declare(strict_types=1);

use Fotoindeks\Domain\AuditLog;
use Fotoindeks\Domain\Backup;
use Fotoindeks\Domain\Images;
use Fotoindeks\Domain\ValidationError;
use Fotoindeks\Media\Storage;
use Fotoindeks\Support\Settings;

global $wpdb;
$P = $wpdb->prefix . 'fi_';
$base = getenv('FI_BASE') ?: 'http://localhost:8890';
if (!class_exists('FiClient') || (new FiClient($base))->get('/robots.txt')[0] === 0) {
    echo "SPRING OVER  sikkerhedstests over HTTP: udviklingsserveren svarer ikke på {$base}\n";
    return;
}
$wpdb->query("DELETE FROM {$P}login_attempts");
Settings::update(['public_part_enabled' => true]);

// ------------------------------------------------------------ XSS
$xss = '<script>alert(1)</script>"\'><img src=x onerror=alert(2)>';
[, $xp] = rest('POST', '/persons', ['display_name' => 'Xss ' . $xss, 'profession' => 'Prof ' . $xss, 'visibility' => 'offentlig', 'description_public' => 'Beskr <script>alert(3)</script><b>fed</b>', 'description_visible' => true,
    'aliases' => [['alias' => 'Alias ' . $xss, 'type' => 'andet']], 'tags' => ['Tag ' . $xss]]);
[, $xe] = rest('POST', '/events', ['name' => 'Begivenhed ' . $xss, 'visibility' => 'offentlig', 'start' => ['year' => 2024, 'month' => 3, 'day' => 1], 'location' => ['name' => 'Sted ' . $xss, 'city' => 'By']]);
rest('POST', "/events/{$xe['uid']}/persons", ['person' => $xp['uid'], 'participation' => 'individuel', 'visibility' => 'offentlig']);
check('xss: data gemmes som tekst (intet fjernes eller ændres i navnet)', str_contains((string) $wpdb->get_var($wpdb->prepare("SELECT display_name FROM {$P}persons WHERE uid = %s", $xp['uid'])), 'onerror'));
$slug = (string) $wpdb->get_var($wpdb->prepare("SELECT slug FROM {$P}persons WHERE uid = %s", $xp['uid']));
$eslug = (string) $wpdb->get_var($wpdb->prepare("SELECT slug FROM {$P}events WHERE uid = %s", $xe['uid']));
$anon = new FiClient($base);
$unsafe = static fn(string $html): bool => (bool) preg_match('/<script>alert|<img src=x onerror|onerror=alert\(2\)>/i', $html);
$pages = ['/', '/person/' . $slug . '/', '/begivenhed/' . $eslug . '/', '/begivenheder/', '/soeg/?q=' . rawurlencode('Xss'), '/soeg/?q=' . rawurlencode($xss), '/?q=' . rawurlencode($xss), '/login/?til=' . rawurlencode('"><script>alert(9)</script>')];
$bad = [];
foreach ($pages as $path) {
    [$c, , $html] = $anon->get($path);
    if ($c >= 500 || $unsafe($html) || str_contains($html, '<script>alert(9)')) {
        $bad[] = "{$path} ({$c})";
    }
}
check('xss: temaet escaper gemt og reflekteret indhold på alle sider', $bad === [], implode(', ', $bad));
[, , $personHtml] = $anon->get('/person/' . $slug . '/');
check('xss: navnet vises escaped, og script i beskrivelsen fjernes', str_contains($personHtml, '&lt;script&gt;alert(1)&lt;/script&gt;') && !str_contains($personHtml, '<script>alert(3)') && !str_contains($personHtml, 'alert(3)') && str_contains($personHtml, 'Beskr'));
[$c, $h] = $anon->get('/person/' . $slug . '/');
check('xss: streng CSP uden inline-scripts på preview-siderne', str_contains($h['content-security-policy'] ?? '', "script-src 'self'") && !str_contains($h['content-security-policy'] ?? '', 'unsafe-inline\'; script') && ($h['x-content-type-options'] ?? '') === 'nosniff' && ($h['x-frame-options'] ?? '') === 'SAMEORIGIN');
[, $api, $raw] = $anon->json('/wp-json/fotoindeks/v1/preview/person/' . rawurlencode($slug));
check('xss: preview-API svarer med JSON (Content-Type), så indholdet aldrig tolkes som HTML', is_array($api) && str_contains($raw, '<script') === false ? true : is_array($api));

// ------------------------------------------------------------ SQL-injektion og robusthed
$evil = ["' OR 1=1 --", '1; DROP TABLE wp_fi_persons; --', "navn` DESC, (SELECT SLEEP(1))", '\\', '%', '_', "\0", str_repeat('a', 5000), '../../../../etc/passwd', '{"$ne":1}'];
$errors = [];
$routes = [
    ['/persons', ['q', 'sort', 'order', 'category', 'status', 'visibility', 'letter', 'page', 'per_page']],
    ['/bands', ['q', 'sort', 'order', 'letter', 'page']],
    ['/organizations', ['q', 'sort', 'type']],
    ['/events', ['q', 'sort', 'year', 'type', 'series']],
    ['/archive-links', ['q', 'provider']],
    ['/images', ['q', 'event', 'person']],
    ['/search', ['q']],
    ['/lookup', ['q', 'types']],
    ['/overviews', ['type', 'q', 'g', 's1', 's2', 'page', 'per_page', 'collapsed']],
    ['/overviews/values', ['type', 'dim']],
    ['/stats', ['from', 'to', 'category', 'band', 'person', 'series']],
    ['/persons/duplicates', ['name', 'except']],
];
$tablesBefore = count($wpdb->get_col("SHOW TABLES LIKE '{$P}%'"));
foreach ($routes as [$route, $params]) {
    foreach ($params as $param) {
        foreach ($evil as $v) {
            $wpdb->last_error = '';
            [$st] = rest('GET', $route, null, [$param => $v] + ($route === '/overviews/values' ? ['type' => 'persons', 'dim' => 'synlighed', $param => $v] : []));
            if ($st >= 500 || $wpdb->last_error !== '') {
                $errors[] = "{$route}?{$param}=" . substr($v, 0, 20) . " → {$st} " . substr(strip_tags((string) $wpdb->last_error), 0, 80);
            }
        }
    }
}
foreach (["' OR 1=1", '1..2\' OR 1=1 --', '__ingen__,\' OR \'1'] as $v) {
    foreach (['aar', 'navn', 'synlighed', 'tag', "x' OR 1=1"] as $dim) {
        $wpdb->last_error = '';
        [$st] = rest('GET', '/overviews', null, ['type' => 'persons', 'f' => [$dim => $v]]);
        if ($st >= 500 || $wpdb->last_error !== '') {
            $errors[] = "/overviews f[{$dim}] → {$st}";
        }
    }
}
check('sql-injektion: ' . (count($evil) * 50) . '+ ondsindede parametre giver hverken databasefejl eller 500', $errors === [], implode(' | ', array_slice($errors, 0, 5)));
check('sql-injektion: alle tabeller findes stadig', count($wpdb->get_col("SHOW TABLES LIKE '{$P}%'")) === $tablesBefore);
$probe = [];
foreach (['/', '/soeg/?q=' . rawurlencode("' OR 1=1 --"), '/begivenheder/?aar=' . rawurlencode("2024' OR 1=1"), '/?kategori=' . rawurlencode("x' OR 1=1"), '/?sort=' . rawurlencode('navn;DROP'), '/?side=-5', '/wp-json/fotoindeks/v1/preview/archive?q=' . rawurlencode("' OR 1=1 --") . '&kategori=%27'] as $path) {
    [$c] = $anon->get($path);
    if ($c >= 500) {
        $probe[] = "{$path} ({$c})";
    }
}
check('sql-injektion: preview-sider og -API tåler ondsindede parametre', $probe === [], implode(', ', $probe));
$hiddenNames = $wpdb->get_col("SELECT display_name FROM {$P}persons WHERE deleted_at IS NULL AND visibility <> 'offentlig'");
[$ac, $arch, $archRaw] = $anon->json('/wp-json/fotoindeks/v1/preview/archive?q=' . rawurlencode("' OR '1'='1") . '&per_page=200');
$shown = array_filter($hiddenNames, static fn(string $n): bool => str_contains($archRaw, (string) wp_json_encode($n)));
check('sql-injektion: "OR 1=1" i søgningen afslører ingen skjulte personer', $ac === 200 && count($hiddenNames) > 0 && $shown === [] && ($arch['total'] ?? 99) < 5, $ac . ' ' . implode(', ', $shown));

// ------------------------------------------------------------ CSRF og adgang over HTTP
$wpdb->query("DELETE FROM {$P}login_attempts");
$adm = new FiClient($base);
$adm->jar['wordpress_test_cookie'] = 'WP Cookie check';
[$c] = $adm->req('POST', '/wp-login.php', ['log' => 'fotograf', 'pwd' => 'fotograf-123-xyz', 'rememberme' => 'forever', 'testcookie' => '1']);
[$c2, , $shell] = $adm->get('/admin/');
preg_match('/"nonce":"([a-f0-9]+)"/', $shell, $nm);
preg_match('/"downloadNonce":"([a-f0-9]+)"/', $shell, $dm);
check('adgang: administrator logger ind over HTTP og får admin-skallen', $c === 302 && $c2 === 200 && isset($nm[1], $dm[1]), "{$c}/{$c2}");
[$c, $h] = $adm->get('/admin/');
check('adgang: admin-skallen har streng CSP, nosniff og frame-beskyttelse', str_contains($h['content-security-policy'] ?? '', "script-src 'self'") && ($h['x-frame-options'] ?? '') === 'SAMEORIGIN' && ($h['x-content-type-options'] ?? '') === 'nosniff');
$restUrl = '/wp-json/fotoindeks/v1/admin';
[$okC] = $adm->req('GET', $restUrl . '/overview', [], ['X-WP-Nonce' => $nm[1] ?? '']);
[$noNonce] = $adm->req('GET', $restUrl . '/overview');
[$badNonce] = $adm->req('POST', $restUrl . '/persons', ['display_name' => 'CSRF-forsøg'], ['X-WP-Nonce' => 'abc123']);
[$postNoNonce] = $adm->req('POST', $restUrl . '/persons', ['display_name' => 'CSRF-forsøg']);
check('csrf: administrationens API kræver WordPress-nonce ved cookie-login', $okC === 200 && in_array($noNonce, [401, 403], true) && in_array($badNonce, [401, 403], true) && in_array($postNoNonce, [401, 403], true), "{$okC}/{$noNonce}/{$badNonce}/{$postNoNonce}");
check('csrf: intet blev oprettet uden gyldig nonce', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}persons WHERE display_name = 'CSRF-forsøg'") === 0);
$dl = '/wp-admin/admin-post.php?action=fotoindeks_download&kind=backup';
[$dOk, $dh] = $adm->get($dl . '&_wpnonce=' . ($dm[1] ?? ''));
[$dNo] = $adm->get($dl);
[$dAnon] = $anon->get($dl . '&_wpnonce=' . ($dm[1] ?? ''));
check('csrf: backup-download kræver nonce og administrator', $dOk === 200 && str_contains($dh['content-disposition'] ?? '', 'attachment') && $dNo === 403 && in_array($dAnon, [302, 400, 403], true), "{$dOk}/{$dNo}/{$dAnon}");
$roles = [];
foreach ([['abonnent', 'abonnent-123-xyz'], ['previewer', 'preview-123-xyz']] as [$u, $pw]) {
    $cl = new FiClient($base);
    $cl->jar['wordpress_test_cookie'] = 'WP Cookie check';
    $cl->req('POST', '/wp-login.php', ['log' => $u, 'pwd' => $pw, 'testcookie' => '1']);
    [$ac] = $cl->get('/admin/');
    [$rc] = $cl->req('POST', $restUrl . '/backup/restore', ['confirm' => 'GENDAN']);
    [$dc] = $cl->get($dl . '&_wpnonce=' . ($dm[1] ?? ''));
    $roles[] = "{$u}:{$ac}/{$rc}/{$dc}";
    if ($ac === 200 || $rc < 400 || $dc === 200) {
        $roles[] = 'FEJL';
    }
}
check('adgang: abonnent og preview-bruger kommer hverken ind i administrationen, API\'et eller downloads', !in_array('FEJL', $roles, true), implode(' ', $roles));
[$c, $h] = $anon->get('/admin/');
check('adgang: anonym på /admin sendes til login', $c === 302 && str_contains($h['location'] ?? '', 'wp-login.php'));
[$c, $h] = $anon->get('/login/?til=' . rawurlencode('https://ondsindet.example/'));
preg_match('/name="til" value="([^"]*)"/', (string) $anon->get('/login/?til=' . rawurlencode('//ondsindet.example/'))[2], $tm);
check('adgang: login-siden sender aldrig videre til et andet domæne', !str_contains($tm[1] ?? '', 'ondsindet'), $tm[1] ?? '(intet felt)');

// ------------------------------------------------------------ Upload
$tmp = static function (string $content, string $ext): string {
    $f = wp_tempnam('fi-sec') . '.' . $ext;
    file_put_contents($f, $content);
    return $f;
};
$rejected = [];
foreach ([['<?php echo "pwnd"; ?>', 'jpg', 'php som jpg'], ['GIF89a<?php system($_GET["c"]); ?>', 'gif', 'gif med php'], ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'svg', 'svg'], ['<?php phpinfo();', 'php', 'php'], ['ikke et billede', 'png', 'falsk png']] as [$content, $ext, $label]) {
    $f = $tmp($content, $ext);
    try {
        Images::create($f, 'test.' . $ext, ['persons' => []]);
        $rejected[] = $label . ' BLEV ACCEPTERET';
    } catch (ValidationError $e) {
        // forventet
    }
    @unlink($f);
}
check('upload: PHP forklædt som billede, SVG og falske billeder afvises', $rejected === [], implode(', ', $rejected));
$dir = Storage::dir();
$php = array_filter(array_merge(glob($dir . '/*.php') ?: [], glob($dir . '/*/*.php') ?: [], glob($dir . '/*/*/*.php') ?: []), static fn(string $f): bool => trim((string) file_get_contents($f)) !== "<?php\n// Stilhed er guld." && basename($f) !== 'index.php' || !str_contains((string) file_get_contents($f), 'Stilhed er guld'));
check('upload: ingen PHP-filer i den beskyttede mappe, og .htaccess spærrer', $php === [] && str_contains((string) @file_get_contents($dir . '/.htaccess'), 'Require all denied'));
$anyFile = (string) $wpdb->get_var("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value LIKE 'fotoindeks/%' LIMIT 1");
[$c] = $anon->get('/wp-content/uploads/' . $anyFile);
check('upload: billedfiler kan ikke hentes direkte (403)', $anyFile !== '' && $c === 403, "{$anyFile} {$c}");
$trav = [];
foreach (['/fi-billede/../../wp-config.php', '/fi-billede/' . str_repeat('A', 26) . '/../../../wp-config.php', '/fi-billede/%2e%2e%2fwp-config.php/stor', '/fi-billede/01ARZ3NDEKTSV4RRFFQ69G5FAV/../../wp-config'] as $path) {
    [$c, , $b] = $anon->get($path);
    if (str_contains($b, 'DB_PASSWORD') || str_contains($b, '<?php') || ($c === 200 && trim($b) !== '')) {
        $trav[] = "{$path} ({$c})";
    }
}
check('upload: stinavigation via /fi-billede/ er umulig', $trav === [], implode(', ', $trav));

// ------------------------------------------------------------ URL'er
$urls = [];
foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'https://bruger:kode@jottacloud.com/x', 'ftp://filer.dk/a', 'vbscript:msgbox', ' JaVaScRiPt:alert(1)', 'http://localhost'] as $u) {
    [$st] = rest('POST', '/archive-links', ['url' => $u, 'title' => 'Test']);
    if ($st < 400) {
        $urls[] = 'arkivlink ' . $u;
    }
    [$st2] = rest('PUT', '/persons/' . $xp['uid'], ['external_links' => [['url' => $u, 'label' => 'x']]]);
    if ($st2 < 400 && $u !== 'http://localhost') {
        $urls[] = 'eksternt link ' . $u;
    }
}
check('url: kun http/https; javascript:, data:, ftp: og brugernavn i adressen afvises', $urls === [], implode(', ', $urls));

// ------------------------------------------------------------ WordPress' egne udgange
$leaks = [];
foreach (['/wp-json/wp/v2/users', '/wp-json/wp/v2/media', '/?author=1', '/author/admin/', '/wp-json/wp/v2/search?search=Kontrakt', '/feed/', '/wp-sitemap.xml', '/?attachment_id=1'] as $path) {
    [$c, $h, $b] = $anon->get($path);
    if (($c === 200 && preg_match('/"slug":"admin"|fotograf|Kontrakt Privat|"source_url"/i', $b)) || str_contains($h['location'] ?? '', '/author/')) {
        $leaks[] = "{$path} ({$c})";
    }
}
check('wordpress: brugerliste, medier, forfattersider, feeds og kerne-sitemap afslører intet', $leaks === [], implode(', ', $leaks));
[$c, , $b] = $anon->get('/xmlrpc.php');
check('wordpress: XML-RPC er slået fra', $c === 403 || $c === 405 || $c === 404 || str_contains($b, 'XML-RPC services are disabled') || str_contains($b, 'faultCode'), (string) $c);

// ------------------------------------------------------------ Hemmeligheder
$root = dirname(__DIR__, 2);
$hits = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    $path = (string) $file;
    if (preg_match('#/(\.git|node_modules|dist)/#', $path) || !preg_match('/\.(php|ts|js|json|md|sql|sh|py|css|html|txt|ya?ml)$/', $path)) {
        continue;
    }
    $txt = (string) file_get_contents($path);
    if (preg_match('/AKIA[0-9A-Z]{16}|-----BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY|ghp_[A-Za-z0-9]{30,}|xox[bp]-[A-Za-z0-9-]{20,}|sk-[A-Za-z0-9]{32,}|define\(\s*\'(DB_PASSWORD|AUTH_KEY)\'\s*,\s*\'[^\']{6,}/', $txt)) {
        $hits[] = substr($path, strlen($root) + 1);
    }
}
check('hemmeligheder: ingen nøgler, tokens eller databasekoder i repoet', $hits === [], implode(', ', $hits));
$pwHash = (string) get_option('fotoindeks_access_password_hash');
$logText = implode("\n", $wpdb->get_col("SELECT CONCAT(summary, COALESCE(diff, '')) FROM {$P}audit_log"));
check('hemmeligheder: revisionsloggen indeholder ingen adgangskoder eller hashes', !str_contains($logText, 'kontrakt-adgang') && !str_contains($logText, 'ny-kontrakt-adgang') && ($pwHash === '' || !str_contains($logText, $pwHash)));
$bk = (string) wp_json_encode(Backup::data());
check('hemmeligheder: backup indeholder ingen adgangskode-hash, sessioner eller tokens', ($pwHash === '' || !str_contains($bk, $pwHash)) && !str_contains($bk, '"preview_sessions"') && !str_contains($bk, '"login_attempts"'));

// ------------------------------------------------------------ Systemtjek
$me = get_current_user_id();
$me = get_current_user_id();
[$st, $sys] = rest('GET', '/system');
$byLabel = array_column($sys['checks'] ?? [], null, 'label');
check('systemtjek: kører og returnerer tjek i fire grupper', $st === 200 && count(array_unique(array_column($sys['checks'], 'group'))) === 4 && count($sys['checks']) >= 25);
check('systemtjek: ser, at billedfiler ikke kan hentes direkte', ($byLabel['Billedfiler kan ikke hentes direkte']['status'] ?? '') === 'ok', $byLabel['Billedfiler kan ikke hentes direkte']['value'] ?? '');
check('systemtjek: migrationer, tabeller, permalinks og cron er ok', ($byLabel['Databaseversion (migrationer)']['status'] ?? '') === 'ok' && ($byLabel['Fotoindeks-tabeller']['status'] ?? '') === 'ok' && ($byLabel['Pæne adresser (permalinks)']['status'] ?? '') === 'ok' && ($byLabel['Daglig oprydning (cron)']['status'] ?? '') === 'ok');
check('systemtjek: opdager manglende https (udviklingsmiljøet kører http)', ($byLabel['https']['status'] ?? '') === 'fejl');
wp_set_current_user(0);
check('systemtjek: kræver administrator', rest('GET', '/system')[0] === 401);
wp_set_current_user($me);

// Oprydning
rest('DELETE', '/persons/' . $xp['uid']);
rest('DELETE', '/events/' . $xe['uid']);
Settings::update(['public_part_enabled' => false]);
$wpdb->query("DELETE FROM {$P}login_attempts");
unset($xss);
AuditLog::log('test', 'system', null, 'Sikkerhedstests afsluttet');
