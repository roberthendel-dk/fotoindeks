<?php
/** @var array $fi */
$c = $fi['contact'];
?>
</main>
<footer class="foot">
  <div class="in">
    <span>© <?php echo fi_e(($c['name'] ?? '') ?: $fi['system_name']); ?>. Billeder må ikke anvendes uden aftale.</span>
    <?php if ($c && $c['email']) : ?><a href="mailto:<?php echo esc_attr($c['email']); ?>"><?php echo fi_e($c['email']); ?></a><?php endif; ?>
    <?php if ($fi['perspective'] === 'gk') : ?><span class="muted">Du er logget ind. Det, der er mærket “Kun godkendte”, må ikke deles videre.</span><?php endif; ?>
  </div>
</footer>
</body>
</html>
