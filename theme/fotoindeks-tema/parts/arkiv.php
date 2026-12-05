<?php
/** @var array $fi @var array $d */
$list = $d['list'];
$gallery = fi_get('visning') === 'galleri';
$cat = fi_get('kategori');
$sort = fi_get('sort') ?: 'navn';
$letter = fi_get('bogstav');
$intro = $fi['intro'] ?: 'Et udvalg af de musikere, sportsfolk, politikere og kulturpersoner, der er fotograferet.';
?>
<section class="hero">
  <div>
    <h1>Personer i arkivet</h1>
    <p><?php echo fi_e($intro); ?><?php echo $fi['contact'] ? ' Kontakt for billeder i høj opløsning.' : ''; ?></p>
  </div>
  <form class="search" role="search" method="get" action="<?php echo esc_url(home_url('/soeg/')); ?>">
    <label class="sr" for="q">Søg</label>
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
    <input id="q" name="q" type="search" placeholder="Søg navn, band, begivenhed …" value="<?php echo esc_attr(fi_get('q')); ?>">
  </form>
</section>

<div class="filters">
  <nav class="chips" aria-label="Kategorier">
    <a href="<?php echo fi_q(['kategori' => '']); ?>"<?php echo $cat === '' ? ' class="on" aria-current="true"' : ''; ?>>Alle</a>
    <?php foreach ($list['categories_all'] as $c) : ?>
      <a href="<?php echo fi_q(['kategori' => $c]); ?>"<?php echo $cat === $c ? ' class="on" aria-current="true"' : ''; ?>><?php echo fi_e($c); ?></a>
    <?php endforeach; ?>
  </nav>
  <form method="get" class="inline">
    <?php foreach (['kategori', 'visning', 'bogstav'] as $keep) : if (fi_get($keep) !== '') : ?><input type="hidden" name="<?php echo $keep; ?>" value="<?php echo esc_attr(fi_get($keep)); ?>"><?php endif; endforeach; ?>
    <label for="aar">År</label>
    <select id="aar" name="aar" data-autosubmit>
      <option value="">Alle år</option>
      <?php foreach ($list['years'] as $y) : ?><option value="<?php echo (int) $y; ?>"<?php selected(fi_get('aar'), (string) $y); ?>><?php echo (int) $y; ?></option><?php endforeach; ?>
    </select>
    <label for="sort">Sortér</label>
    <select id="sort" name="sort" data-autosubmit>
      <option value="navn"<?php selected($sort, 'navn'); ?>>Navn A–Å</option>
      <option value="seneste"<?php selected($sort, 'seneste'); ?>>Seneste fotografering</option>
      <option value="begivenheder"<?php selected($sort, 'begivenheder'); ?>>Antal begivenheder</option>
    </select>
    <noscript><button class="btn sm">Vis</button></noscript>
  </form>
  <div class="toggle" role="group" aria-label="Visning">
    <a href="<?php echo fi_q(['visning' => '']); ?>"<?php echo !$gallery ? ' class="on" aria-current="true"' : ''; ?>>Liste</a>
    <a href="<?php echo fi_q(['visning' => 'galleri']); ?>"<?php echo $gallery ? ' class="on" aria-current="true"' : ''; ?>>Galleri</a>
  </div>
</div>

<?php if (!$gallery) : ?>
<nav class="letters" aria-label="Alfabetisk">
  <?php foreach (['A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q','R','S','T','U','V','W','X','Y','Z','Æ','Ø','Å'] as $l) : $n = $list['letters'][$l] ?? 0; ?>
    <?php if ($n) : ?><a href="<?php echo fi_q(['bogstav' => $letter === $l ? '' : $l]); ?>"<?php echo $letter === $l ? ' class="on" aria-current="true"' : ''; ?>><?php echo $l; ?></a><?php else : ?><span aria-hidden="true"><?php echo $l; ?></span><?php endif; ?>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<p class="count"><?php echo (int) $list['total']; ?> <?php echo $list['total'] === 1 ? 'person' : 'personer'; ?><?php echo $gallery && !empty($d['bands']['total']) && fi_get('kategori') === '' && fi_get('aar') === '' ? ' og ' . (int) $d['bands']['total'] . ' bands' : ''; ?></p>

<?php if (!$list['items'] && !($gallery && !empty($d['bands']['items']))) : ?>
  <p class="empty">Ingen personer matcher. Prøv en anden kategori eller et andet år.</p>
<?php elseif ($gallery) :
    $cards = $list['items'];
    if ($cat === '' && fi_get('aar') === '' && $letter === '' && !empty($d['bands']['items'])) {
        $cards = array_merge($cards, $d['bands']['items']);
        usort($cards, static fn($a, $b) => strcoll($a['name'], $b['name']));
    }
?>
  <ul class="gallery">
    <?php foreach ($cards as $p) : fi_part('card', ['p' => $p]); endforeach; ?>
  </ul>
<?php else : ?>
  <ul class="rows">
    <?php $last = ''; foreach ($list['items'] as $p) :
      $first = mb_strtoupper(mb_substr($p['name'], 0, 1));
      if ($sort === 'navn' && $first !== $last) : $last = $first; ?><li class="grp" aria-hidden="true"><?php echo fi_e($first); ?></li><?php endif; ?>
      <li class="row">
        <a class="av" href="<?php echo esc_url($p['url']); ?>" tabindex="-1" aria-hidden="true"><?php echo !empty($p['image']) ? fi_img($p['image']) : '<span>' . fi_e(fi_initials($p['name'])) . '</span>'; ?></a>
        <div class="who">
          <a class="nm" href="<?php echo esc_url($p['url']); ?>"><?php echo fi_e($p['name']); ?></a><?php if (!empty($p['aka'])) : ?> <small><?php echo fi_e($p['aka']); ?></small><?php endif; ?><?php echo fi_badge($p); ?>
          <div class="sub"><?php echo fi_e($p['profession'] ?: implode(', ', $p['categories'])); ?></div>
        </div>
        <div class="latest"><?php echo !empty($p['latest']) ? '<a href="' . esc_url($p['latest']['url']) . '">' . fi_e($p['latest']['name']) . '</a>' : '<span class="muted">—</span>'; ?></div>
        <div class="yrs num"><?php echo fi_e(fi_years($p['first_year'] ?? null, $p['last_year'] ?? null)); ?></div>
        <div class="ev num"><?php echo empty($p['basic']) && !empty($p['events']) ? (int) $p['events'] . ' beg.' : ''; ?></div>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<?php if ($list['pages'] > 1) : ?>
<nav class="pager" aria-label="Sider">
  <?php for ($i = 1; $i <= $list['pages']; $i++) : ?>
    <a href="<?php echo fi_q(['side' => $i > 1 ? $i : '']); ?>"<?php echo $i === $list['page'] ? ' class="on" aria-current="page"' : ''; ?>><?php echo $i; ?></a>
  <?php endfor; ?>
</nav>
<?php endif; ?>
