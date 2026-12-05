<?php
/** @var array $fi @var array $d */
?>
<section class="narrow">
  <h1>Kontakt</h1>
  <?php if ($d['intro']) : ?><p class="lead"><?php echo fi_e($d['intro']); ?></p><?php endif; ?>
  <p>Billeder i høj opløsning og brug af billeder aftales direkte med fotografen.</p>
  <dl class="facts stack">
    <?php if ($d['name']) : ?><div><dt>Fotograf</dt><dd><?php echo fi_e($d['name']); ?></dd></div><?php endif; ?>
    <?php if ($d['email']) : ?><div><dt>E-mail</dt><dd><a href="mailto:<?php echo esc_attr($d['email']); ?>"><?php echo fi_e($d['email']); ?></a></dd></div><?php endif; ?>
    <?php if ($d['phone']) : ?><div><dt>Telefon</dt><dd><a href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/', '', $d['phone'])); ?>"><?php echo fi_e($d['phone']); ?></a></dd></div><?php endif; ?>
    <?php if ($d['web']) : ?><div><dt>Web</dt><dd><?php echo fi_ext($d['web'], (string) wp_parse_url($d['web'], PHP_URL_HOST), ''); ?></dd></div><?php endif; ?>
  </dl>
</section>
