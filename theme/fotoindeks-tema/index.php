<?php
/**
 * Alle sider går herigennem. Pluginet har allerede afgjort adgang, perspektiv, statuskode og headere.
 */
declare(strict_types=1);

$fi = function_exists('fotoindeks_view') ? fotoindeks_view() : null;
if ($fi === null) {
    status_header(503);
    echo '<!doctype html><meta charset="utf-8"><title>Fotoindeks</title><p>Fotoindeks-pluginet er ikke aktivt.</p>';
    return;
}
$view = (string) $fi['view'];
$known = ['arkiv', 'bands', 'begivenheder', 'motiver', 'person', 'band', 'begivenhed', 'motiv', 'soeg', 'kontakt', 'login', 'adgang', '404'];
if (!in_array($view, $known, true)) {
    $view = '404';
}
fi_part('header', ['fi' => $fi]);
fi_part($view, ['fi' => $fi, 'd' => $fi['data']]);
fi_part('footer', ['fi' => $fi]);
