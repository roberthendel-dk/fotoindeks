<?php
/** Begivenheder med billeder på en person- eller bandprofil. @var array $events */
if (!$events) {
    return;
}
?>
<section class="timeline" aria-label="Begivenheder">
  <?php foreach ($events as $e) : ?>
    <div class="tl">
      <div class="date num"><?php echo fi_e($e['date'] ?? ''); ?></div>
      <div>
        <h2><?php echo $e['url'] ? '<a href="' . esc_url($e['url']) . '">' . fi_e($e['name']) . '</a>' : fi_e($e['name']); ?><?php echo fi_badge($e); ?></h2>
        <?php
        $sub = array_filter([$e['location'] ?? null, !empty($e['with']) ? 'med ' . implode(', ', $e['with']) : null, !empty($e['individual']) ? 'individuelt: ' . implode(', ', $e['individual']) : null]);
        if ($sub) : ?><div class="sub"><?php echo fi_e(implode(', ', $sub)); ?></div><?php endif; ?>
        <?php if (!empty($e['images'])) : ?>
          <div class="shots">
            <?php foreach ($e['images'] as $img) : echo fi_figure($img); endforeach; ?>
          </div>
          <?php if (!empty($e['more'])) : ?>
            <details class="more"><summary>Vis alle (<?php echo count($e['images']) + count($e['more']); ?>)</summary>
              <div class="shots"><?php foreach ($e['more'] as $img) : echo fi_figure($img); endforeach; ?></div>
            </details>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</section>
