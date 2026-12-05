<?php
/** @var array $fi @var array $d */
$year = fi_get('aar');
?>
<section class="hero">
  <div><h1>Begivenheder</h1><p>Koncerter, festivaler, kampe, pressemøder og portrætsessioner.</p></div>
  <form method="get" class="inline">
    <label for="aar">År</label>
    <select id="aar" name="aar" data-autosubmit>
      <option value="">Alle år</option>
      <?php foreach ($d['years'] as $y) : ?><option value="<?php echo (int) $y; ?>"<?php selected($year, (string) $y); ?>><?php echo (int) $y; ?></option><?php endforeach; ?>
    </select>
    <noscript><button class="btn sm">Vis</button></noscript>
  </form>
</section>
<?php if (!$d['items']) : ?>
  <p class="empty">Ingen begivenheder at vise.</p>
<?php else : ?>
  <ul class="events">
    <?php $last = null; foreach ($d['items'] as $e) :
      if ($e['year'] !== $last) : $last = $e['year']; ?><li class="grp"><h2><?php echo $e['year'] ? (int) $e['year'] : 'Uden år'; ?></h2></li><?php endif; ?>
      <li class="erow">
        <div class="date num"><?php echo fi_e($e['date']); ?></div>
        <div>
          <a class="nm" href="<?php echo esc_url($e['url']); ?>"><?php echo fi_e($e['name']); ?></a><?php echo fi_badge($e); ?>
          <div class="sub"><?php echo fi_e(implode(', ', array_filter([$e['event_type'], $e['location']]))); ?></div>
        </div>
        <div class="with"><?php echo fi_e(implode(', ', $e['with'])); ?><?php echo $e['others'] ? ' og ' . (int) $e['others'] . ' flere' : ''; ?></div>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
