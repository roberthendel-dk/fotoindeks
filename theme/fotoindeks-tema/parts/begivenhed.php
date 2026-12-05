<?php
/** @var array $fi @var array $d */
?>
<article class="eventpage">
  <div class="kicker"><?php echo fi_e(implode(', ', array_filter([$d['series'] ? 'Serie: ' . $d['series'] : null, $d['event_type']]))); ?></div>
  <h1><?php echo fi_e($d['name']); ?><?php echo fi_badge($d); ?></h1>
  <p class="lead num"><?php echo fi_e(implode(', ', array_filter([$d['date'], $d['location']]))); ?></p>
  <?php if ($d['description']) : ?><p class="desc"><?php echo fi_e($d['description']); ?></p><?php endif; ?>
  <dl class="facts">
    <?php if ($d['organizer']) : ?><div><dt>Arrangør</dt><dd><?php echo fi_e($d['organizer']); ?></dd></div><?php endif; ?>
    <?php if ($d['bands']) : ?><div><dt>Bands</dt><dd><?php echo implode(', ', array_map(static fn($b) => '<a href="' . esc_url($b['url']) . '">' . fi_e($b['name']) . '</a>' . fi_badge($b), $d['bands'])); ?></dd></div><?php endif; ?>
    <?php if ($d['persons']) : ?><div><dt>Fotograferet</dt><dd><?php echo implode(', ', array_map(static fn($p) => '<a href="' . esc_url($p['url']) . '">' . fi_e($p['name']) . '</a>' . fi_badge($p), $d['persons'])); ?></dd></div><?php endif; ?>
    <?php if ($d['organizations']) : ?><div><dt>Organisationer</dt><dd><?php echo fi_e(implode(', ', array_column($d['organizations'], 'name'))); ?></dd></div><?php endif; ?>
  </dl>
  <div class="actions">
    <?php if ($fi['contact']) : ?><a class="btn primary" href="<?php echo esc_url(home_url('/kontakt/')); ?>">Kontakt fotografen</a><?php endif; ?>
    <?php foreach ($d['links'] as $l) : echo fi_ext($l['url'], $l['link_type'] . ': ' . $l['title']) . fi_badge($l); endforeach; ?>
  </div>
  <?php if ($d['images']) : ?>
    <div class="shots big"><?php foreach ($d['images'] as $img) : echo fi_figure($img); endforeach; ?></div>
  <?php endif; ?>
  <?php if ($d['others']) : ?>
    <section class="series"><h2>Andre år i serien</h2>
      <ul><?php foreach ($d['others'] as $o) : ?><li><a href="<?php echo esc_url($o['url']); ?>"><?php echo fi_e($o['name']); ?></a><?php echo fi_badge($o); ?></li><?php endforeach; ?></ul>
    </section>
  <?php endif; ?>
</article>
