<?php
// Template page: club.php?slug=bayhills
require __DIR__ . '/config.php';

$slug = $_GET['slug'] ?? '';
if (!preg_match('/^[A-Za-z0-9_-]{1,100}$/', $slug)) {
    http_response_code(404);
    page_header('Club not found');
    echo '<h1>Club not found</h1><p><a href="clubs.php">Back to the club index</a></p>';
    page_footer();
    exit;
}

$pdo = db();

$stmt = $pdo->prepare('SELECT * FROM clubs WHERE slug = ?');
$stmt->execute([$slug]);
$club = $stmt->fetch();

if (!$club) {
    http_response_code(404);
    page_header('Club not found');
    echo '<h1>Club not found</h1><p><a href="clubs.php">Back to the club index</a></p>';
    page_footer();
    exit;
}

// Contacts: one person can fill several roles (clubs.*_id -> contacts.id),
// plus any extra roles from club_other_contacts.
$contacts = [];
$slots = [
    'MISGA Rep'       => 'misga_rep_id',
    'Assistant Rep'   => 'assistant_rep_id',
    'General Manager' => 'general_manager_id',
];
$cstmt = $pdo->prepare('SELECT name, phones, email FROM contacts WHERE id = ?');
foreach ($slots as $role => $col) {
    if ($club[$col]) {
        $cstmt->execute([$club[$col]]);
        if ($person = $cstmt->fetch()) {
            $contacts[] = ['role' => $role] + $person;
        }
    }
}
$stmt = $pdo->prepare(
    'SELECT o.role, c.name, c.phones, c.email
       FROM club_other_contacts o
       JOIN contacts c ON c.id = o.contact_id
      WHERE o.club_id = ? ORDER BY o.id'
);
$stmt->execute([$club['id']]);
$contacts = array_merge($contacts, $stmt->fetchAll());

$stmt = $pdo->prepare('SELECT * FROM club_directions WHERE club_id = ? ORDER BY sort_order');
$stmt->execute([$club['id']]);
$directions = $stmt->fetchAll();

$notes  = array_filter(array_map('trim', explode("\n", (string)$club['notes'])));
$extras = $club['extras'] ? (json_decode($club['extras'], true) ?: []) : [];

// Only embed maps that really are Google Maps.
$mapOk = $club['map_embed_url']
    && str_starts_with($club['map_embed_url'], 'https://www.google.com/maps/');

page_header('MISGA Member Club: ' . $club['name']);
?>

<p class="eyebrow">MISGA Member Club:</p>
<h1><?= h($club['name']) ?></h1>

<?php if ($club['image_url']): ?>
  <img class="hero" src="<?= h($club['image_url']) ?>" alt="<?= h($club['name']) ?>">
<?php endif; ?>

<address>
  <?= h($club['street']) ?><br>
  <?= h($club['city']) ?>, <?= h($club['state']) ?> <?= h($club['zip']) ?>
</address>

<?php if ($club['website_url']): ?>
  <p>Club Website: <a href="<?= h($club['website_url']) ?>" target="_blank" rel="noopener"><?= h($club['name']) ?></a></p>
<?php endif; ?>

<?php if ($notes): ?>
  <hr>
  <ul class="notes">
    <?php foreach ($notes as $n): ?><li><?= h($n) ?></li><?php endforeach; ?>
  </ul>
<?php endif; ?>

<hr>
<h3>Map &amp; Directions</h3>

<?php foreach ($contacts as $c): ?>
  <div class="contact">
    <strong><?= h($c['role']) ?>:</strong><br>
    <?= h($c['name']) ?><br>
    <?php if ($c['phones']): ?><?= phone_links($c['phones']) ?><br><?php endif; ?>
    <?php if ($c['email']): ?><a href="mailto:<?= h($c['email']) ?>"><?= h($c['email']) ?></a><?php endif; ?>
  </div>
<?php endforeach; ?>

<?php if ($mapOk): ?>
  <iframe class="map" src="<?= h($club['map_embed_url']) ?>" loading="lazy"
          referrerpolicy="no-referrer-when-downgrade" allowfullscreen
          title="Map to <?= h($club['name']) ?>"></iframe>
<?php endif; ?>

<?php if ($directions): ?>
  <h3>Directions</h3>
  <?php foreach ($directions as $d): ?>
    <h5><?= h($d['route_from']) ?>:</h5>
    <p><?= nl2br(h($d['directions'])) ?></p>
  <?php endforeach; ?>
  <?php if ($club['directions_notes']): ?><p><?= h($club['directions_notes']) ?></p><?php endif; ?>
<?php endif; ?>

<?php if ($club['cost_amount'] !== null || $club['payment'] || $club['cost_notes']): ?>
  <hr>
  <?php if ($club['cost_amount'] !== null): ?>
    <p><strong><?= h($club['cost_label'] ?: 'Cost') ?>:</strong>
       $<?= h(rtrim(rtrim(number_format((float)$club['cost_amount'], 2), '0'), '.')) ?></p>
  <?php endif; ?>
  <?php if ($club['payment']): ?><p>Payment: <?= h($club['payment']) ?></p><?php endif; ?>
  <?php if ($club['cost_notes']): ?><p><?= h($club['cost_notes']) ?></p><?php endif; ?>
<?php endif; ?>

<?php if ($club['pro_shop_phone']): ?>
  <hr>
  <p><strong>Pro Shop:</strong> <?= phone_links($club['pro_shop_phone']) ?></p>
<?php endif; ?>

<?php if ($extras): ?>
  <hr>
  <?php foreach ($extras as $label => $value): ?>
    <p><strong><?= h((string)$label) ?>:</strong> <?= h((string)$value) ?></p>
  <?php endforeach; ?>
<?php endif; ?>

<?php page_footer(); ?>
