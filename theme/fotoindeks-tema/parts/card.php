<?php
/** Et kort i galleriet (person, band eller motiv). @var array $p */
$sub = match ($p['type']) {
    'band' => trim(implode(', ', array_filter(['Band', $p['genre'] ?? null, !empty($p['events']) ? $p['events'] . ' begivenheder' : null]))),
    'motif' => trim(implode(', ', array_filter([$p['motif_type'] ?? null, $p['place'] ?? null, !empty($p['images']) ? $p['images'] . ($p['images'] === 1 ? ' billede' : ' billeder') : null]))),
    default => trim(implode(', ', array_filter([$p['profession'] ?? null, fi_years($p['first_year'] ?? null, $p['last_year'] ?? null)]))),
};
?>
<li class="card">
  <a href="<?php echo esc_url($p['url']); ?>">
    <span class="ph"><?php echo !empty($p['image']) ? fi_img($p['image']) : '<span class="ini">' . fi_e(fi_initials($p['name'])) . '</span>'; ?></span>
    <span class="nm"><?php echo fi_e($p['name']); ?></span>
  </a>
  <div class="sub"><?php echo fi_e($sub); ?><?php echo fi_badge($p); ?></div>
</li>
