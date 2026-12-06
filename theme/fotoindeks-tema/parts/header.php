<?php
/** @var array $fi */
$v = $fi['view'];
$on = static fn(string ...$views): string => in_array($v, $views, true) ? ' aria-current="page" class="on"' : '';
?><!doctype html>
<html lang="da">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html(wp_get_document_title()); ?></title>
<meta name="robots" content="<?php echo $fi['indexable'] ? 'index, follow' : 'noindex, nofollow'; ?>">
<meta name="referrer" content="strict-origin-when-cross-origin">
<link rel="stylesheet" href="<?php echo esc_url(get_stylesheet_uri() . '?v=' . FI_TEMA_VERSION); ?>">
<script src="<?php echo fi_asset('tema.js'); ?>"></script>
</head>
<body class="v-<?php echo esc_attr($v); ?>">
<a class="skip" href="#indhold">Gå til indhold</a>
<?php if ($fi['admin']) : $as = (string) $fi['admin']['as']; ?>
<div class="adminbar" role="region" aria-label="Administrator-visning">
  <div class="in">
    <b>Administrator-visning</b>
    <span class="hide-s">Du ser præcis det, den valgte besøgende ser.</span>
    <form method="get" action="" class="as">
      <label for="fi-som">Se som</label>
      <select id="fi-som" name="fi_som" data-autosubmit>
        <option value="gk"<?php selected($as, 'gk'); ?>>Godkendt bruger</option>
        <option value="pub"<?php selected($as, 'pub'); ?>>Offentlig besøgende</option>
        <?php foreach ($fi['admin']['groups'] ?? [] as $g) : ?>
          <option value="grp:<?php echo esc_attr($g['uid']); ?>"<?php selected($as, 'grp:' . $g['uid']); ?>>Gruppe: <?php echo fi_e($g['name']); ?></option>
        <?php endforeach; ?>
        <?php foreach ($fi['admin']['invitations'] as $inv) : ?>
          <option value="inv:<?php echo esc_attr($inv['uid']); ?>"<?php selected($as, 'inv:' . $inv['uid']); ?>>Invitation: <?php echo fi_e($inv['label']); ?></option>
        <?php endforeach; ?>
      </select>
      <noscript><button>Skift</button></noscript>
    </form>
    <?php if ($fi['admin']['hidden']) : ?>
      <details class="hidden-list"><summary>Vis skjulte (<?php echo count($fi['admin']['hidden']); ?>)</summary>
        <ul><?php foreach (array_slice($fi['admin']['hidden'], 0, 200) as $h) : ?><li><b><?php echo fi_e($h['name']); ?></b> <span><?php echo fi_e($h['reason']); ?></span></li><?php endforeach; ?></ul>
      </details>
    <?php endif; ?>
    <a class="back" href="<?php echo esc_url(home_url('/admin/')); ?>">Tilbage til administrationen</a>
  </div>
</div>
<?php endif; ?>
<header class="top">
  <div class="in">
    <a class="logo" href="<?php echo esc_url(home_url('/')); ?>"><?php echo fi_e($fi['contact']['name'] ?? '' ?: $fi['system_name']); ?> <small>Fotoarkiv</small></a>
    <nav aria-label="Hovedmenu">
      <a href="<?php echo esc_url(home_url('/')); ?>"<?php echo $on('arkiv', 'person'); ?>>Arkiv</a>
      <a href="<?php echo esc_url(home_url('/bands/')); ?>"<?php echo $on('bands', 'band'); ?>>Bands</a>
      <a href="<?php echo esc_url(home_url('/begivenheder/')); ?>"<?php echo $on('begivenheder', 'begivenhed'); ?>>Begivenheder</a>
      <?php if (!empty($fi['motifs'])) : ?><a href="<?php echo esc_url(home_url('/motiver/')); ?>"<?php echo $on('motiver', 'motiv'); ?>>Motiver</a><?php endif; ?>
      <?php if ($fi['contact']) : ?><a href="<?php echo esc_url(home_url('/kontakt/')); ?>"<?php echo $on('kontakt'); ?>>Kontakt</a><?php endif; ?>
      <?php if ($fi['session'] && !$fi['admin']) : ?>
        <a class="muted" href="<?php echo esc_url($fi['logout']); ?>">Log ud</a>
      <?php elseif (!$fi['session']) : ?>
        <a class="btn sm" href="<?php echo esc_url(home_url('/login/')); ?>"<?php echo $on('login'); ?>>Log ind</a>
      <?php endif; ?>
      <button type="button" class="ghost" data-theme-toggle aria-label="Skift mellem lys og mørk">Lys/mørk</button>
    </nav>
  </div>
</header>
<main id="indhold" class="main">
