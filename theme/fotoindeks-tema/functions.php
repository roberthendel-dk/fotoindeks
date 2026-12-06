<?php
/**
 * Fotoindeks-tema: den eksterne preview-visning.
 *
 * Temaet læser ALDRIG Fotoindeks-tabellerne. Al data kommer fra pluginets fotoindeks_view(), som allerede
 * er filtreret efter den besøgendes perspektiv og kun indeholder whitelistede felter.
 * Temaet kalder ikke wp_head()/wp_footer(), så intet indlejret script eller stil kommer med (streng CSP).
 */
declare(strict_types=1);

const FI_TEMA_VERSION = '0.5.0';

add_action('after_setup_theme', static function (): void {
    add_theme_support('title-tag');
    show_admin_bar(false); // preview-bjælken erstatter WordPress' værktøjslinje
});

function fi_asset(string $path): string
{
    return esc_url(get_template_directory_uri() . '/assets/' . $path . '?v=' . FI_TEMA_VERSION);
}

function fi_e(?string $s): string
{
    return esc_html((string) $s);
}

/** Initialer til navne uden synlige billeder (samme format, så gitteret står roligt). */
function fi_initials(string $name): string
{
    $parts = preg_split('/[\s\-]+/u', trim($name)) ?: [];
    $ini = mb_substr($parts[0] ?? '', 0, 1) . (count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : '');
    return mb_strtoupper($ini);
}

function fi_years(?int $first, ?int $last): string
{
    if (!$first && !$last) {
        return '';
    }
    return $first === $last || !$last ? (string) ($first ?: $last) : $first . '–' . $last;
}

/** Diskret mærkat på det, en godkendt bruger ser, men som ikke må deles videre. */
function fi_badge(array $item): string
{
    return !empty($item['gk_only']) ? ' <span class="gk" title="Ses kun af godkendte brugere">Kun godkendte</span>' : '';
}

/** Et billede fra preview-data (aldrig en tom plads: uden billede vises intet). */
function fi_img(?array $img, string $class = '', bool $large = false, string $loading = 'lazy'): string
{
    if (!$img) {
        return '';
    }
    return sprintf(
        '<img class="%s" src="%s" alt="%s"%s%s loading="%s" decoding="async">',
        esc_attr($class),
        esc_url($large ? $img['large'] : $img['src']),
        esc_attr((string) $img['alt']),
        !empty($img['w']) ? ' width="' . (int) $img['w'] . '"' : '',
        !empty($img['h']) ? ' height="' . (int) $img['h'] . '"' : '',
        esc_attr($loading)
    );
}

/** Billede i et link til den store version. */
function fi_figure(array $img): string
{
    // Med eget link: billedet åbner originalen (fx i Jottacloud) i en ny fane.
    // Uden link kan billedet ikke klikkes – den store udgave på WordPress åbnes aldrig.
    if (!empty($img['original'])) {
        $label = 'Åbn originalen' . (!empty($img['alt']) ? ': ' . $img['alt'] : '') . ' (åbner i ny fane)';
        return '<a class="shot has-orig" href="' . esc_url((string) $img['original'], ['http', 'https']) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr($label) . '">'
            . fi_img($img, '') . '<span class="shot-orig" aria-hidden="true">Original ↗</span></a>';
    }
    return '<span class="shot">' . fi_img($img, '') . '</span>';
}

/** Ekstern link (arkivlinks): altid ny fane og uden at sende Fotoindeks' adresse videre. */
function fi_ext(string $url, string $label, string $class = 'btn'): string
{
    return '<a class="' . esc_attr($class) . '" href="' . esc_url($url, ['http', 'https']) . '" target="_blank" rel="noopener noreferrer">' . esc_html($label) . '</a>';
}

/** Adresse med ændrede filtre (bevarer de øvrige). */
function fi_q(array $set): string
{
    $q = array_merge(array_map('sanitize_text_field', wp_unslash($_GET)), $set);
    unset($q['side'], $q['fi_som']);
    if (array_key_exists('side', $set)) {
        $q['side'] = $set['side'];
    }
    $q = array_filter($q, static fn($v): bool => $v !== '' && $v !== null);
    $path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    return esc_url(home_url($path) . ($q ? '?' . http_build_query($q) : ''));
}

function fi_get(string $k): string
{
    return sanitize_text_field(wp_unslash((string) ($_GET[$k] ?? '')));
}

function fi_part(string $name, array $vars = []): void
{
    $file = get_template_directory() . '/parts/' . $name . '.php';
    if (is_file($file)) {
        extract($vars, EXTR_SKIP); // phpcs:ignore
        include $file;
    }
}
