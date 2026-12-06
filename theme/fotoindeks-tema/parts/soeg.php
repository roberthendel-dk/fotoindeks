<?php
/** @var array $fi @var array $d */
$r = $d['results'];
$total = $r ? count($r['persons']) + count($r['bands']) + count($r['events']) + count($r['motifs'] ?? []) : 0;
?>
<section class="hero">
  <div><h1>Søgning</h1></div>
  <form class="search" role="search" method="get">
    <label class="sr" for="q">Søg</label>
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
    <input id="q" name="q" type="search" placeholder="Søg navn, band, begivenhed, motiv …" value="<?php echo esc_attr($d['query']); ?>" autofocus>
  </form>
</section>
<?php if (mb_strlen($d['query']) < 2) : ?>
  <p class="empty">Skriv mindst to tegn.</p>
<?php elseif ($total === 0) : ?>
  <p class="empty">Intet fundet for “<?php echo fi_e($d['query']); ?>”. Prøv en anden stavemåde eller et kortere navn.</p>
<?php else : ?>
  <?php if ($r['persons']) : ?><h2 class="sec">Personer</h2><ul class="gallery"><?php foreach ($r['persons'] as $p) : fi_part('card', ['p' => $p]); endforeach; ?></ul><?php endif; ?>
  <?php if ($r['bands']) : ?><h2 class="sec">Bands</h2><ul class="gallery"><?php foreach ($r['bands'] as $p) : fi_part('card', ['p' => $p]); endforeach; ?></ul><?php endif; ?>
  <?php if (!empty($r['motifs'])) : ?><h2 class="sec">Motiver</h2><ul class="gallery"><?php foreach ($r['motifs'] as $p) : fi_part('card', ['p' => $p]); endforeach; ?></ul><?php endif; ?>
  <?php if ($r['events']) : ?><h2 class="sec">Begivenheder</h2>
    <ul class="events"><?php foreach ($r['events'] as $e) : ?>
      <li class="erow"><div class="date num"><?php echo fi_e($e['date']); ?></div><div><a class="nm" href="<?php echo esc_url($e['url']); ?>"><?php echo fi_e($e['name']); ?></a><?php echo fi_badge($e); ?><div class="sub"><?php echo fi_e($e['location'] ?? ''); ?></div></div><div class="with"><?php echo fi_e(implode(', ', $e['with'])); ?></div></li>
    <?php endforeach; ?></ul>
  <?php endif; ?>
<?php endif; ?>
