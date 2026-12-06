<?php
/** Motiver: genrefotos, steder, natur, stemning m.m. @var array $fi @var array $d */
$type = fi_get('type');
?>
<section class="hero">
  <div><h1>Motiver</h1><p>Genrefotos, steder, natur og stemninger.</p></div>
  <form class="search" role="search" method="get">
    <label class="sr" for="q">Søg i motiver</label>
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
    <input id="q" name="q" type="search" placeholder="Søg motiv, sted eller emne …" value="<?php echo esc_attr(fi_get('q')); ?>">
    <?php if ($type !== '') : ?><input type="hidden" name="type" value="<?php echo esc_attr($type); ?>"><?php endif; ?>
  </form>
</section>
<?php if (count($d['types']) > 1) : ?>
  <nav class="chips" aria-label="Type">
    <a href="<?php echo fi_q(['type' => null]); ?>"<?php echo $type === '' ? ' class="on" aria-current="true"' : ''; ?>>Alle</a>
    <?php foreach ($d['types'] as $t) : ?>
      <a href="<?php echo fi_q(['type' => $t['slug']]); ?>"<?php echo $type === $t['slug'] ? ' class="on" aria-current="true"' : ''; ?>><?php echo fi_e($t['name']); ?> <span class="num muted"><?php echo (int) $t['total']; ?></span></a>
    <?php endforeach; ?>
  </nav>
<?php endif; ?>
<p class="count"><?php echo (int) $d['total']; ?> <?php echo $d['total'] === 1 ? 'motiv' : 'motiver'; ?></p>
<?php if (!$d['items']) : ?>
  <p class="empty">Ingen motiver at vise.</p>
<?php else : ?>
  <ul class="gallery">
    <?php foreach ($d['items'] as $p) : fi_part('card', ['p' => $p]); endforeach; ?>
  </ul>
<?php endif; ?>
