<?php
/** Et motiv med alle synlige billeder. @var array $fi @var array $d */
?>
<article class="profile<?php echo empty($d['image']) ? ' no-image' : ''; ?>">
  <?php if (!empty($d['image'])) : ?><div class="cover"><?php echo fi_img($d['image'], '', true, 'eager'); ?></div><?php endif; ?>
  <div class="info">
    <div class="kicker"><a href="<?php echo esc_url(home_url('/motiver/')); ?>">Motiver</a><?php echo $d['motif_type'] ? ', ' . fi_e($d['motif_type']) : ''; ?></div>
    <h1><?php echo fi_e($d['name']); ?></h1>
    <?php echo fi_badge($d); ?>
    <?php if (!empty($d['description'])) : ?><p class="lead"><?php echo fi_e($d['description']); ?></p><?php endif; ?>
    <dl class="facts">
      <?php if ($d['place']) : ?><div><dt>Sted</dt><dd><?php echo fi_e($d['place']); ?></dd></div><?php endif; ?>
      <?php if ($d['counts']['first_year']) : ?><div><dt>Fotograferet</dt><dd class="num"><?php echo fi_e(fi_years($d['counts']['first_year'], $d['counts']['last_year'])); ?></dd></div><?php endif; ?>
      <div><dt>Billeder</dt><dd class="num"><?php echo (int) $d['counts']['images']; ?></dd></div>
      <?php if ($d['categories']) : ?><div><dt>Emner</dt><dd><?php echo fi_e(implode(', ', $d['categories'])); ?></dd></div><?php endif; ?>
    </dl>
    <div class="actions">
      <?php if ($fi['contact']) : ?><a class="btn primary" href="<?php echo esc_url(home_url('/kontakt/')); ?>">Kontakt fotografen</a><?php endif; ?>
      <?php foreach ($d['links'] as $l) : echo fi_ext($l['url'], $l['link_type'] . ': ' . $l['title']) . fi_badge($l); endforeach; ?>
    </div>
  </div>
</article>
<?php if ($d['images']) : ?>
  <div class="shots big"><?php foreach ($d['images'] as $img) : echo fi_figure($img); endforeach; ?></div>
<?php else : ?>
  <p class="empty">Ingen billeder at vise endnu.</p>
<?php endif; ?>
