<?php
// Session + CSRF helpers shared by admin.php and api.php
require_once __DIR__ . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Strict',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

function is_admin(): bool
{
    return !empty($_SESSION['admin']);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** True when the request carries the session's CSRF token in the X-CSRF-Token header. */
function csrf_ok(): bool
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return $sent !== '' && hash_equals($_SESSION['csrf'] ?? '', $sent);
}

/**
 * Call at the top of every admin page. Handles sign-in and sign-out and stops the
 * script (after showing the right page) unless an admin is signed in.
 */
function admin_gate(): void
{
    $self   = basename($_SERVER['SCRIPT_NAME'] ?? 'admin.php');
    $method = $_SERVER['REQUEST_METHOD'];
    $do     = $_POST['do'] ?? '';
    $error  = '';

    if ($method === 'POST' && $do === 'login' && ADMIN_PASSWORD_HASH !== '') {
        if (password_verify((string)($_POST['password'] ?? ''), ADMIN_PASSWORD_HASH)) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            header('Location: ' . $self);
            exit;
        }
        sleep(1); // slow down guessing
        $error = 'Wrong password.';
    }
    if ($method === 'POST' && $do === 'logout' && hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        $_SESSION = [];
        session_destroy();
        header('Location: ' . $self);
        exit;
    }

    if (ADMIN_PASSWORD_HASH === '') {
        page_header('Admin');
        ?>
<h1>Admin is switched off</h1>
<p>Set <code>ADMIN_PASSWORD_HASH</code> in <code>config.php</code> to turn it on. Create the hash with:</p>
<pre>php -r "echo password_hash('choose-a-password', PASSWORD_DEFAULT);"</pre>
<?php
        page_footer();
        exit;
    }

    if (!is_admin()) {
        page_header('Admin sign-in');
        ?>
<h1>Admin sign-in</h1>
<?php if ($error): ?><p class="msg bad"><?= h($error) ?></p><?php endif; ?>
<form method="post" class="login">
  <input type="hidden" name="do" value="login">
  <label>Password <input type="password" name="password" required autofocus></label>
  <button class="btn primary">Sign in</button>
</form>
<?php
        page_footer();
        exit;
    }
}

/** Title row for admin pages: page title, Clubs/Contacts tabs and a sign-out button. */
function admin_bar(string $title, string $active): void
{
    ?>
<div class="admin-bar">
  <h1><?= h($title) ?></h1>
  <form method="post">
    <input type="hidden" name="do" value="logout">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <button class="btn">Sign out</button>
  </form>
</div>
<nav class="subnav">
  <a href="admin.php"<?= $active === 'clubs' ? ' class="active"' : '' ?>>Clubs</a>
  <a href="admin_contacts.php"<?= $active === 'contacts' ? ' class="active"' : '' ?>>Contacts</a>
</nav>
<?php
}
