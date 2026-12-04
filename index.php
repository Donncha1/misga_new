<?php
// Home page. Text and links live in home_content.php.
require __DIR__ . '/config.php';
$c = site_info();

page_header($c['org'] . ' (' . $c['short'] . ')', true);
?>

<section class="hero">
  <div class="inner">
    <p class="eyebrow-light">Welcome to the <?= h($c['short']) ?> website</p>
    <h1><?= h($c['org']) ?></h1>
    <p class="lead"><?= h($c['tagline']) ?></p>
    <div class="cta">
      <a class="cta-btn solid" <?= link_attrs($c['schedule']['url']) ?>><?= h($c['schedule']['label']) ?></a>
      <a class="cta-btn" href="clubs.php">Find a member club</a>
    </div>
  </div>
</section>

<?php if (!empty($c['notice'])): ?>
<section class="section tight">
  <div class="notice" role="note">
    <strong><?= h($c['notice']['title']) ?></strong>
    <p><?= h($c['notice']['text']) ?></p>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="features">
    <a class="feature" <?= link_attrs($c['schedule']['url']) ?>>
      <span class="tag">Calendar</span>
      <strong><?= h($c['schedule']['label']) ?></strong>
      <span class="arrow" aria-hidden="true">→</span>
    </a>
    <a class="feature" <?= link_attrs($c['misgagram']['url']) ?>>
      <span class="tag">Newsletter</span>
      <strong><?= h($c['misgagram']['label']) ?></strong>
      <span class="arrow" aria-hidden="true">→</span>
    </a>
  </div>
</section>

<section class="section">
  <h2>Explore</h2>
  <div class="cards">
    <?php foreach ($c['quick'] as [$label, $url]): ?>
      <a class="card" <?= link_attrs($url) ?>>
        <span><?= h($label) ?></span><span class="arrow" aria-hidden="true">→</span>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<section class="section">
  <h2>Championships</h2>
  <?php foreach ($c['championships'] as $year => $events): ?>
    <h3 class="year"><?= h((string)$year) ?></h3>
    <div class="champ">
      <?php foreach ($events as $e): ?>
        <div class="champ-row">
          <span class="champ-name"><?= h($e['name']) ?></span>
          <span class="chips">
            <?php foreach ($e['links'] as [$label, $url]): ?>
              <a class="chip" <?= link_attrs($url) ?>><?= h($label) ?></a>
            <?php endforeach; ?>
          </span>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
</section>

<?php if (!empty($c['map']) && str_starts_with($c['map'], 'https://www.google.com/maps/')): ?>
<section class="section">
  <h2>Map</h2>
  <div class="map-frame">
    <iframe src="<?= h($c['map']) ?>" loading="lazy" title="MISGA map"
            referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="resources">
    <?php foreach ($c['resources'] as $heading => $links): ?>
      <div>
        <h3><?= h($heading) ?></h3>
        <ul class="link-list">
          <?php foreach ($links as [$label, $url]): ?>
            <li><a <?= link_attrs($url) ?>><?= h($label) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<?php page_footer(); ?>
