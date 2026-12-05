<?php
// Kopi af udviklingsrouteren. Start: cd <wordpress> && PHP_CLI_SERVER_WORKERS=6 php -S localhost:8890 router.php
// Router til PHP's indbyggede server, så WordPress' pæne URL'er virker lokalt (kun udvikling).
$root = __DIR__ . '/wordpress';
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (str_contains($path, '..')) { http_response_code(400); return true; }
$file = $root . $path;
// Efterligner Apache: en .htaccess med "Require all denied" lukker mappen (kun udvikling; Simply.com bruger Apache).
for ($d = dirname($file); strlen($d) >= strlen($root); $d = dirname($d)) {
    if (is_file($d . '/.htaccess') && str_contains((string) file_get_contents($d . '/.htaccess'), 'Require all denied')) {
        http_response_code(403); echo 'Forbidden'; return true;
    }
    if ($d === $root) { break; }
}
if ($path !== '/' && is_file($file) && !str_ends_with($file, '.php')) {
    $types = ['css' => 'text/css', 'js' => 'text/javascript', 'woff2' => 'font/woff2', 'svg' => 'image/svg+xml', 'png' => 'image/png'];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    header('Content-Type: ' . ($types[$ext] ?? (mime_content_type($file) ?: 'application/octet-stream')));
    readfile($file);
    return true;
}
if (is_file($file) && str_ends_with($file, '.php')) {
    chdir(dirname($file));
    require $file;
    return true;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
chdir($root);
require $root . '/index.php';
