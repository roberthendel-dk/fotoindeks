<?php
/** @var array $fi @var array $d */
$inv = static fn(string $m): string => $d['error'] && $d['method'] === $m ? ' aria-invalid="true" aria-describedby="fejl"' : '';
$hidden = '<input type="hidden" name="_fi" value="' . esc_attr($d['nonce']) . '"><input type="hidden" name="til" value="' . esc_attr($d['til']) . '">';
$any = $d['password'] || $d['users'] || $d['mail'];
?>
<section class="narrow login">
  <h1>Log ind</h1>
  <?php if ($fi['session']) : ?>
    <p>Du er logget ind.</p>
    <p><a class="btn primary" href="<?php echo esc_url(home_url($d['til'])); ?>">Gå til arkivet</a> <a class="btn" href="<?php echo esc_url($fi['logout']); ?>">Log ud</a></p>
  <?php else : ?>
    <p class="lead"><?php echo $d['public'] ? 'Noget af arkivet kan kun ses af godkendte brugere.' : 'Arkivet kan kun ses af godkendte brugere.'; ?></p>
    <?php if ($d['error']) : ?><p class="error" id="fejl" role="alert"><?php echo fi_e($d['error']); ?></p><?php endif; ?>
    <?php if ($d['notice']) : ?><p class="notice" role="status"><?php echo fi_e($d['notice']); ?></p><?php endif; ?>

    <?php if ($d['password']) : ?>
      <form method="post" action="<?php echo esc_url(home_url('/login/')); ?>" class="form login-way">
        <h2>Med en adgangskode</h2>
        <?php echo $hidden; // phpcs:ignore -- escaped ovenfor ?>
        <input type="hidden" name="metode" value="kode">
        <label for="adgangskode">Adgangskode</label>
        <input id="adgangskode" name="adgangskode" type="password" autocomplete="current-password" required<?php echo $d['method'] === 'kode' || !$d['error'] ? ' autofocus' : ''; ?><?php echo $inv('kode'); ?>>
        <button class="btn primary" type="submit">Log ind</button>
      </form>
    <?php endif; ?>

    <?php if ($d['users']) : ?>
      <form method="post" action="<?php echo esc_url(home_url('/login/')); ?>" class="form login-way">
        <h2>Med din egen bruger</h2>
        <?php echo $hidden; // phpcs:ignore ?>
        <input type="hidden" name="metode" value="bruger">
        <label for="bruger">E-mail eller brugernavn</label>
        <input id="bruger" name="bruger" type="text" autocomplete="username" required<?php echo $inv('bruger'); ?>>
        <label for="brugerkode">Din kode</label>
        <input id="brugerkode" name="brugerkode" type="password" autocomplete="current-password" required<?php echo $inv('bruger'); ?>>
        <button class="btn" type="submit">Log ind</button>
      </form>
    <?php endif; ?>

    <?php if ($d['mail']) : ?>
      <form method="post" action="<?php echo esc_url(home_url('/login/')); ?>" class="form login-way">
        <h2>Med din arbejdsmail</h2>
        <?php echo $hidden; // phpcs:ignore ?>
        <input type="hidden" name="metode" value="mail">
        <p class="muted">Har din arbejdsplads adgang, sender vi et link, som logger dig ind.</p>
        <label for="mail">E-mail</label>
        <input id="mail" name="mail" type="email" autocomplete="email" required>
        <button class="btn" type="submit">Send login-link</button>
      </form>
    <?php endif; ?>

    <?php if ($d['invitations']) : ?><p class="muted">Har du fået et personligt link, så åbn det. Du er derefter logget ind.</p><?php endif; ?>
    <?php if (!$any && !$d['invitations']) : ?><p>Adgang gives af fotografen.</p><?php endif; ?>
  <?php endif; ?>
</section>
