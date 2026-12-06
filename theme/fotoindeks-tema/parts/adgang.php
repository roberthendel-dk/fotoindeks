<?php
/** @var array $fi @var array $d */
?>
<section class="narrow">
  <?php if (!empty($d['confirm'])) : ?>
    <h1>Log ind</h1>
    <p class="lead">Tryk på knappen for at logge ind.</p>
    <form method="post" action="<?php echo esc_url($d['action']); ?>">
      <input type="hidden" name="_fi" value="<?php echo esc_attr($d['nonce']); ?>">
      <button class="btn primary" type="submit" autofocus>Log ind</button>
    </form>
  <?php else : ?>
    <h1>Linket virker ikke</h1>
    <p class="lead"><?php echo fi_e($d['message']); ?></p>
    <p><a class="btn" href="<?php echo esc_url(home_url('/login/')); ?>">Log ind på anden måde</a></p>
  <?php endif; ?>
</section>
