<?php
/** @var array $fi @var array $d */
?>
<section class="narrow login">
  <h1>Log ind</h1>
  <?php if ($fi['session']) : ?>
    <p>Du er logget ind.</p>
    <p><a class="btn primary" href="<?php echo esc_url(home_url($d['til'])); ?>">Gå til arkivet</a> <a class="btn" href="<?php echo esc_url($fi['logout']); ?>">Log ud</a></p>
  <?php else : ?>
    <p class="lead"><?php echo $d['public'] ? 'Noget af arkivet kan kun ses af godkendte brugere.' : 'Arkivet kan kun ses af godkendte brugere.'; ?></p>
    <?php if ($d['error']) : ?><p class="error" id="fejl" role="alert"><?php echo fi_e($d['error']); ?></p><?php endif; ?>
    <?php if ($d['password']) : ?>
      <form method="post" action="<?php echo esc_url(home_url('/login/')); ?>" class="form">
        <input type="hidden" name="_fi" value="<?php echo esc_attr($d['nonce']); ?>">
        <input type="hidden" name="til" value="<?php echo esc_attr($d['til']); ?>">
        <label for="adgangskode">Adgangskode</label>
        <input id="adgangskode" name="adgangskode" type="password" autocomplete="current-password" required autofocus<?php echo $d['error'] ? ' aria-invalid="true" aria-describedby="fejl"' : ''; ?>>
        <button class="btn primary" type="submit">Log ind</button>
      </form>
    <?php endif; ?>
    <?php if ($d['invitations']) : ?><p class="muted">Har du fået et personligt link, så åbn det. Du er derefter logget ind.</p><?php endif; ?>
    <?php if ($d['wp_login']) : ?><p class="muted">Har du en brugerkonto? <a href="<?php echo esc_url($d['wp_login']); ?>">Log ind med brugernavn</a>.</p><?php endif; ?>
    <?php if (!$d['password'] && !$d['invitations'] && !$d['wp_login']) : ?><p>Adgang gives af fotografen.</p><?php endif; ?>
  <?php endif; ?>
</section>
