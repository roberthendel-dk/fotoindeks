<?php
/** @var array $fi @var array $d */
$basic = !empty($d['basic']);
$member = static fn(array $m): string => '<li><a href="' . esc_url($m['url']) . '">' . fi_e($m['name']) . '</a>' . ($m['role'] ? ' <span class="muted">' . fi_e($m['role']) . '</span>' : '') . ($m['period'] ? ' <span class="num muted">' . fi_e($m['period']) . '</span>' : '') . fi_badge($m) . '</li>';
?>
<article class="profile<?php echo empty($d['image']) ? ' no-image' : ''; ?>">
  <?php if (!empty($d['image'])) : ?><div class="cover"><?php echo fi_img($d['image'], '', true, 'eager'); ?></div><?php endif; ?>
  <div class="info">
    <div class="kicker"><?php echo fi_e(implode(', ', $d['categories']) ?: 'Band'); ?></div>
    <h1><?php echo fi_e($d['name']); ?></h1>
    <?php echo fi_badge($d); ?>
    <?php if (!$basic && !empty($d['description'])) : ?><p class="lead"><?php echo fi_e($d['description']); ?></p><?php endif; ?>
    <dl class="facts">
      <?php if (!$basic && $d['genre']) : ?><div><dt>Genre</dt><dd><?php echo fi_e($d['genre']); ?></dd></div><?php endif; ?>
      <?php if (!$basic && $d['founded']) : ?><div><dt>Dannet</dt><dd class="num"><?php echo (int) $d['founded']; ?><?php echo $d['dissolved'] ? '–' . (int) $d['dissolved'] : ''; ?></dd></div><?php endif; ?>
      <?php if (!$basic && $d['counts']['first_year']) : ?><div><dt>Fotograferet</dt><dd class="num"><?php echo fi_e(fi_years($d['counts']['first_year'], $d['counts']['last_year'])); ?></dd></div><?php endif; ?>
      <?php if (!$basic && $d['counts']['events']) : ?><div><dt>Begivenheder</dt><dd class="num"><?php echo (int) $d['counts']['events']; ?></dd></div><?php endif; ?>
    </dl>
    <div class="actions">
      <?php if ($fi['contact']) : ?><a class="btn primary" href="<?php echo esc_url(home_url('/kontakt/')); ?>">Kontakt fotografen</a><?php endif; ?>
      <?php if (!$basic) : foreach ($d['links'] as $l) : echo fi_ext($l['url'], $l['link_type'] . ': ' . $l['title']) . fi_badge($l); endforeach; endif; ?>
    </div>
  </div>
</article>
<?php if (!$basic && ($d['members'] || $d['former'])) : ?>
<section class="members">
  <?php if ($d['members']) : ?><div><h2>Medlemmer</h2><ul><?php foreach ($d['members'] as $m) : echo $member($m); endforeach; ?></ul></div><?php endif; ?>
  <?php if ($d['former']) : ?><div><h2>Tidligere medlemmer</h2><ul><?php foreach ($d['former'] as $m) : echo $member($m); endforeach; ?></ul></div><?php endif; ?>
</section>
<?php endif; ?>
<?php if (!$basic) : fi_part('event-list', ['events' => $d['events']]); endif; ?>
