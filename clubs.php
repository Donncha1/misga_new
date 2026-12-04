<?php
// Club index: lists every club alphabetically, linking to club.php
require __DIR__ . '/config.php';

$clubs = db()->query('SELECT slug, name, city, state FROM clubs ORDER BY name')->fetchAll();

page_header('MISGA Member Clubs');
?>
<h1>MISGA Member Clubs</h1>
<ul class="clublist">
  <?php foreach ($clubs as $c): ?>
    <li>
      <a href="club.php?slug=<?= urlencode($c['slug']) ?>"><?= h($c['name']) ?></a>
      <span><?= h($c['city']) ?>, <?= h($c['state']) ?></span>
    </li>
  <?php endforeach; ?>
</ul>
<?php page_footer(); ?>
