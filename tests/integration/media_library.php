<?php
/**
 * Hent billeder fra WordPress' mediebibliotek ind i Fotoindeks. Indlæses af run.php (check(), rest()) som administrator.
 */
declare(strict_types=1);

use Fotoindeks\Media\Library;
use Fotoindeks\Media\Storage;
use Fotoindeks\Support\Settings;

require_once __DIR__ . '/fixtures.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
global $wpdb;
$P = $wpdb->prefix . 'fi_';

/** Et almindeligt billede i mediebiblioteket (som om det var uploadet via WordPress). */
$libAdd = static function (string $type = 'jpg', int $w = 1200, int $h = 800, string $title = 'Mediebibliotek', string $excerpt = ''): int {
    $src = fi_fixture($type, $w, $h, true);
    $up = wp_upload_dir();
    $dest = $up['path'] . '/' . sanitize_file_name(strtolower($title)) . '-' . wp_generate_password(6, false) . '.' . $type;
    copy($src, $dest);
    $id = wp_insert_attachment(['post_mime_type' => ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'][$type], 'post_title' => $title, 'post_excerpt' => $excerpt, 'post_status' => 'inherit'], $dest);
    wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $dest));
    return (int) $id;
};

Settings::update(['images_default_limit' => 5]);
[, $ev] = rest('POST', '/events', ['name' => 'Mediebibliotekskoncert', 'start' => ['year' => 2025, 'month' => 4, 'day' => 2]]);
[, $pe] = rest('POST', '/persons', ['display_name' => 'Medie Testesen']);
rest('POST', "/events/{$ev['uid']}/persons", ['person' => $pe['uid'], 'participation' => 'individuel']);

$a = $libAdd('jpg', 3200, 2000, 'Scene foto', 'Fra scenen');
$b = $libAdd('png', 900, 600, 'Backstage');
$gifSrc = fi_fixture('jpg', 40, 40, false);
$gifId = (int) wp_insert_attachment(['post_mime_type' => 'application/pdf', 'post_title' => 'Kontrakt pdf', 'post_status' => 'inherit'], $gifSrc);
$fiImage = (int) $wpdb->get_var("SELECT attachment_id FROM {$P}images LIMIT 1");

// ------------------------------------------------------------ Liste
[$st, $list] = rest('GET', '/media-library');
$ids = array_column($list['items'], 'id');
check('mediebibliotek: viser almindelige JPEG/PNG-billeder', $st === 200 && in_array($a, $ids, true) && in_array($b, $ids, true));
check('mediebibliotek: viser hverken Fotoindeks\' egne billeder eller PDF\'er', !in_array($fiImage, $ids, true) && !in_array($gifId, $ids, true));
$item = $list['items'][array_search($a, $ids, true)];
check('mediebibliotek: miniature, mål og "ikke hentet ind" pr. billede', $item['thumb'] !== null && str_starts_with((string) $item['thumb'], '/') && $item['width'] > 0 && $item['imported'] === 0);
[, $search] = rest('GET', '/media-library', null, ['q' => 'Backstage']);
check('mediebibliotek: søgning på titel', array_column($search['items'], 'id') === [$b]);

// ------------------------------------------------------------ Hent ind
$origPath = wp_get_original_image_path($a);
$origMd5 = md5_file($origPath);
[$st, $imp] = rest('POST', '/media-library/import', ['attachment' => $a, 'data' => ['event' => $ev['uid'], 'persons' => [$pe['uid']], 'visibility' => 'offentlig']]);
$img = $imp['image'] ?? [];
check('hent ind: opretter et Fotoindeks-billede med begivenhed, person og synlighed', $st === 201 && ($img['event']['uid'] ?? '') === $ev['uid'] && array_column($img['persons'] ?? [], 'uid') === [$pe['uid']] && $img['visibility'] === 'offentlig', (string) $st);
$newAtt = (int) $wpdb->get_var($wpdb->prepare("SELECT attachment_id FROM {$P}images WHERE uid = %s", $img['uid'] ?? ''));
$files = Storage::files($newAtt);
check('hent ind: kopien ligger i den beskyttede mappe, uden GPS og skaleret til 2560 px', $files !== [] && array_filter($files, static fn(string $f): bool => dirname($f) !== Storage::dir()) === [] && array_filter($files, 'fi_has_gps') === [] && $img['width'] === 2560);
check('hent ind: bruger originalen (ikke WordPress\' "-scaled"-udgave) og billedteksten fra mediebiblioteket', ($img['caption'] ?? '') === 'Fra scenen' && str_ends_with((string) get_attached_file($a), '-scaled.jpg'));
check('hent ind: originalen i mediebiblioteket er urørt', get_post($a) !== null && md5_file($origPath) === $origMd5 && fi_has_gps($origPath));
check('hent ind: kopien er markeret som Fotoindeks-billede og husker kilden', (bool) get_post_meta($newAtt, Storage::META_FLAG, true) && (int) get_post_meta($newAtt, Library::SOURCE_META, true) === $a);
[, $list2] = rest('GET', '/media-library');
check('hent ind: listen viser "hentet ind før"', $list2['items'][array_search($a, array_column($list2['items'], 'id'), true)]['imported'] === 1);
check('hent ind: personens tal opdateres', (int) $wpdb->get_var($wpdb->prepare("SELECT image_count FROM {$P}persons WHERE uid = %s", $pe['uid'])) === 1);
check('hent ind: logges', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$P}audit_log WHERE summary LIKE 'Billede hentet fra mediebiblioteket%'") === 1);

// Billedgrænsen gælder også her.
rest('POST', "/events/{$ev['uid']}/persons", ['person' => $pe['uid'], 'participation' => 'individuel', 'image_limit_mode' => 'tal', 'image_limit' => 1]);
$attsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'");
[$st, $err] = rest('POST', '/media-library/import', ['attachment' => $b, 'data' => ['event' => $ev['uid'], 'persons' => [$pe['uid']]]]);
check('hent ind: billedgrænsen afviser, og der efterlades ingen halve filer', $st === 409 && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment'") === $attsBefore, (string) $st);
rest('POST', "/events/{$ev['uid']}/persons", ['person' => $pe['uid'], 'participation' => 'individuel', 'image_limit_mode' => 'arv']);

// ------------------------------------------------------------ Slet originalen
[$st, $r1] = rest('POST', '/media-library/import', ['attachment' => $b, 'data' => ['event' => $ev['uid']], 'delete_original' => true]);
check('slet original: en ubrugt original slettes efter kopieringen', $st === 201 && $r1['original_deleted'] === true && get_post($b) === null && $r1['image']['uid'] !== '');
$c = $libAdd('jpg', 800, 600, 'Udvalgt billede');
$postId = wp_insert_post(['post_title' => 'Et indlæg', 'post_status' => 'publish', 'post_content' => 'Tekst']);
update_post_meta($postId, '_thumbnail_id', $c);
[$st, $r2] = rest('POST', '/media-library/import', ['attachment' => $c, 'data' => [], 'delete_original' => true]);
check('slet original: en original, der bruges som udvalgt billede, bevares med begrundelse', $st === 201 && $r2['original_deleted'] === false && get_post($c) !== null && str_contains((string) $r2['original_kept'], 'udvalgt'));
$d = $libAdd('jpg', 800, 600, 'I indholdet');
wp_insert_post(['post_title' => 'Andet indlæg', 'post_status' => 'publish', 'post_content' => '<img class="wp-image-' . $d . '" src="x.jpg">']);
[, $r3] = rest('POST', '/media-library/import', ['attachment' => $d, 'data' => [], 'delete_original' => true]);
check('slet original: en original, der bruges i et indlæg, bevares', $r3['original_deleted'] === false && get_post($d) !== null);

// ------------------------------------------------------------ Afvisninger og adgang
check('afvis: Fotoindeks\' eget billede kan ikke hentes ind igen', rest('POST', '/media-library/import', ['attachment' => $fiImage, 'data' => []])[0] === 404);
check('afvis: PDF og andre filtyper', rest('POST', '/media-library/import', ['attachment' => $gifId, 'data' => []])[0] === 400);
check('afvis: ukendt id', rest('POST', '/media-library/import', ['attachment' => 99999999, 'data' => []])[0] === 404);
check('afvis: en almindelig side kan ikke hentes ind', rest('POST', '/media-library/import', ['attachment' => $postId, 'data' => []])[0] === 404);
$me = get_current_user_id();
wp_set_current_user(0);
check('adgang: mediebiblioteket i Fotoindeks kræver administrator', rest('GET', '/media-library')[0] === 401 && rest('POST', '/media-library/import', ['attachment' => $c, 'data' => []])[0] === 401);
wp_set_current_user($me);

// ------------------------------------------------------------ Eget link til originalen pr. billede
Settings::update(['public_part_enabled' => true]);
rest('PUT', '/events/' . $ev['uid'], ['visibility' => 'offentlig']);
rest('PUT', '/persons/' . $pe['uid'], ['visibility' => 'offentlig']);
rest('POST', "/events/{$ev['uid']}/persons", ['person' => $pe['uid'], 'participation' => 'individuel', 'visibility' => 'offentlig']);
[$st, $lnk] = rest('POST', '/archive-links', ['url' => 'https://www.jottacloud.com/s/fiktivt-enkeltbillede-123', 'title' => 'Enkelt billede', 'link_type' => 'billede', 'visibility' => 'godkendte']);
[$st2, $upd] = rest('PUT', '/images/' . $img['uid'], ['archive_link' => $lnk['uid'], 'visibility' => 'offentlig']);
check('billedlink: et billede kan få sit eget link til originalen', $st === 201 && $st2 === 200 && ($upd['archive_link']['url'] ?? '') === 'https://www.jottacloud.com/s/fiktivt-enkeltbillede-123', "{$st}/{$st2}");
$slug = (string) $wpdb->get_var($wpdb->prepare("SELECT slug FROM {$P}persons WHERE uid = %s", $pe['uid']));
$json = static fn(string $persp): string => (string) wp_json_encode(\Fotoindeks\Preview\Preview::person($slug, $persp));
check('billedlink: godkendte ser "kun godkendte"-linket ved billedet, offentligheden gør ikke', str_contains($json('gk'), 'fiktivt-enkeltbillede-123') && !str_contains($json('pub'), 'fiktivt-enkeltbillede-123') && str_contains($json('pub'), '"src"'));
rest('PUT', '/archive-links/' . $lnk['uid'], ['visibility' => 'offentlig']);
check('billedlink: et offentligt link vises også offentligt', str_contains($json('pub'), 'fiktivt-enkeltbillede-123'));
rest('PUT', '/events/' . $ev['uid'], ['visibility' => 'ikke_offentlig']);
check('billedlink: billedet og linket forsvinder, når begivenheden er ikke-offentlig', !str_contains($json('pub'), 'fiktivt-enkeltbillede-123') && !str_contains($json('gk'), 'fiktivt-enkeltbillede-123'));
Settings::update(['public_part_enabled' => false]);

// Oprydning
foreach ([$a, $c, $d, $gifId] as $id) {
    wp_delete_attachment($id, true);
}
