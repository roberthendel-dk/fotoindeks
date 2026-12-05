<?php
/** @var array $fi @var array $d */
?>
<section class="narrow">
  <h1>Linket virker ikke</h1>
  <p class="lead"><?php echo fi_e($d['message']); ?></p>
  <p><a class="btn" href="<?php echo esc_url(home_url('/login/')); ?>">Log ind på anden måde</a></p>
</section>
