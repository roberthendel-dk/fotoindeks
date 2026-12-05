<?php
/** @var array $fi @var array $d */
$basic = !empty($d['basic']);
?>
<article class="profile<?php echo empty($d['image']) ? ' no-image' : ''; ?>">
  <?php if (!empty($d['image'])) : ?><div class="cover"><?php echo fi_img($d['image'], '', true, 'eager'); ?></div><?php endif; ?>
  <div class="info">
    <?php if ($d['categories']) : ?><div class="kicker"><?php echo fi_e(implode(', ', $d['categories'])); ?></div><?php endif; ?>
    <h1><?php echo fi_e($d['name']); ?></h1>
    <?php if (!empty($d['aka'])) : ?><div class="aka">Også kendt som <?php echo fi_e(implode(', ', $d['aka'])); ?></div><?php endif; ?>
    <?php echo fi_badge($d); ?>
    <?php if ($d['profession'] || !empty($d['description'])) : ?>
      <p class="lead"><?php echo fi_e($d['description'] ?? $d['profession']); ?></p>
    <?php endif; ?>
    <dl class="facts">
      <?php if ($basic && $d['profession']) : ?><div><dt>Profession</dt><dd><?php echo fi_e($d['profession']); ?></dd></div><?php endif; ?>
      <?php if ($d['country']) : ?><div><dt>Land</dt><dd><?php echo fi_e(class_exists('Locale') ? (\Locale::getDisplayRegion('-' . $d['country'], 'da') ?: $d['country']) : $d['country']); ?></dd></div><?php endif; ?>
      <?php if (!$basic) : foreach (array_slice($d['bands'], 0, 3) as $b) : ?>
        <div><dt><?php echo $b['current'] ? 'Band' : 'Tidligere band'; ?></dt><dd><?php echo $b['url'] ? '<a href="' . esc_url($b['url']) . '">' . fi_e($b['name']) . '</a>' : fi_e($b['name']); ?><?php echo $b['period'] ? ', ' . fi_e($b['period']) : ''; ?><?php echo fi_badge($b); ?></dd></div>
      <?php endforeach; foreach (array_slice($d['organizations'], 0, 2) as $o) : ?>
        <div><dt><?php echo $o['current'] ? 'Tilknyttet' : 'Tidligere'; ?></dt><dd><?php echo fi_e($o['name']); ?><?php echo $o['period'] ? ', ' . fi_e($o['period']) : ''; ?><?php echo fi_badge($o); ?></dd></div>
      <?php endforeach; ?>
        <?php if ($d['counts']['first_year']) : ?><div><dt>Fotograferet</dt><dd class="num"><?php echo fi_e(fi_years($d['counts']['first_year'], $d['counts']['last_year'])); ?></dd></div><?php endif; ?>
        <?php if ($d['counts']['events']) : ?><div><dt>Begivenheder</dt><dd class="num"><?php echo (int) $d['counts']['events']; ?></dd></div><?php endif; ?>
      <?php endif; ?>
    </dl>
    <div class="actions">
      <?php if ($fi['contact']) : ?><a class="btn primary" href="<?php echo esc_url(home_url('/kontakt/')); ?>">Kontakt fotografen</a><?php endif; ?>
      <?php if (!$basic) : foreach ($d['links'] as $l) : echo fi_ext($l['url'], $l['link_type'] . ': ' . $l['title']) . fi_badge($l); endforeach; endif; ?>
    </div>
  </div>
</article>

<?php if (!$basic) : fi_part('event-list', ['events' => $d['events']]); endif; ?>
