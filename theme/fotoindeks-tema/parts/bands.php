<?php
/** @var array $fi @var array $d */
?>
<section class="hero">
  <div><h1>Bands</h1><p>Bands og grupper i arkivet.</p></div>
  <form class="search" role="search" method="get">
    <label class="sr" for="q">Søg i bands</label>
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
    <input id="q" name="q" type="search" placeholder="Søg band …" value="<?php echo esc_attr(fi_get('q')); ?>">
  </form>
</section>
<p class="count"><?php echo (int) $d['total']; ?> bands</p>
<?php if (!$d['items']) : ?>
  <p class="empty">Ingen bands at vise.</p>
<?php else : ?>
  <ul class="gallery">
    <?php foreach ($d['items'] as $p) : fi_part('card', ['p' => $p]); endforeach; ?>
  </ul>
<?php endif; ?>
