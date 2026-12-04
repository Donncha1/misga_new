<?php
// ---- Edit these for your server -------------------------------------------
const DB_HOST = 'localhost';
const DB_NAME = 'misga';
const DB_USER = 'root';
const DB_PASS = '';

// Admin page password. Leave empty to switch the admin page off. Create a hash with:
//   php -r "echo password_hash('choose-a-password', PASSWORD_DEFAULT);"
const ADMIN_PASSWORD_HASH = '';
// ---------------------------------------------------------------------------

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }
    return $pdo;
}

/** Escape text for safe HTML output. */
function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** "410-757-6733; 301-293-9930 ext 110" -> clickable tel: links (extensions kept). */
function phone_links(?string $phones): string
{
    if (!$phones) {
        return '';
    }
    $out = [];
    foreach (explode(';', $phones) as $p) {
        $p = trim($p);
        if ($p === '') {
            continue;
        }
        if (preg_match('/(\d{3})\D*(\d{3})\D*(\d{4})(?:\s*(?:ext\.?|x)\s*(\d+))?/i', $p, $m)) {
            $href = 'tel:+1' . $m[1] . $m[2] . $m[3] . (!empty($m[4]) ? ';ext=' . $m[4] : '');
            $out[] = '<a href="' . h($href) . '">' . h($p) . '</a>';
        } else {
            $out[] = h($p);
        }
    }
    return implode('<br>', $out);
}

/** Home-page content / site settings (see home_content.php). */
function site_info(): array
{
    static $info = null;
    return $info ??= require __DIR__ . '/home_content.php';
}

/** href (+ new-tab attributes for outside links) for a link, already escaped. */
function link_attrs(string $url): string
{
    $attrs = 'href="' . h($url) . '"';
    if (preg_match('~^https?://~i', $url)) {
        $attrs .= ' target="_blank" rel="noopener"';
    }
    return $attrs;
}

/** $full = true lets the page lay out its own full-width sections (home page). */
function page_header(string $title, bool $full = false): void
{
    $info = site_info();
    $self = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $here = $self === 'club.php' ? 'clubs.php' : $self;
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?></title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<a class="skip" href="#content">Skip to content</a>
<header class="site-header">
  <div class="bar">
    <a class="brand" href="index.php"><?= h($info['short']) ?><small><?= h($info['org']) ?></small></a>
    <nav class="site-nav" aria-label="Main">
      <?php foreach ($info['nav'] as [$label, $url]): ?>
        <a <?= link_attrs($url) ?><?= $url === $here ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
</header>
<main id="content"<?= $full ? '' : ' class="wrap"' ?>>
<?php
}

function page_footer(): void
{
    $info = site_info();
    ?>
</main>
<footer class="site-footer">
  <div class="inner">
    <span><?= h($info['org']) ?></span>
    <span>Comments and corrections are welcome. Webmaster:
      <a href="mailto:<?= h($info['webmaster']['email']) ?>"><?= h($info['webmaster']['name']) ?></a></span>
  </div>
</footer>
</body>
</html>
<?php
}
