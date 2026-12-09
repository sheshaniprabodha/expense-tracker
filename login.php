<?php
require_once __DIR__ . '/includes/init.php';
guest_only();

const MAX_ATTEMPTS = 5;      // failed attempts allowed per session...
const LOCK_SECONDS = 60;     // ...before a short cool-down

$error = '';
$email = '';

if (is_post()) {
    verify_csrf();

    $email    = strtolower(post_str('email'));
    $password = (string) ($_POST['password'] ?? '');

    $lockedUntil = (int) ($_SESSION['login_locked_until'] ?? 0);

    if ($lockedUntil > time()) {
        $error = 'Too many failed attempts. Please wait ' . ($lockedUntil - time()) . ' seconds and try again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Enter your email and password.';
    } else {
        $st = db()->prepare('SELECT id, password_hash FROM users WHERE email = :email');
        $st->execute(['email' => $email]);
        $row = $st->fetch();

        // Always run password_verify so response time doesn't reveal whether the email exists.
        $hash = $row['password_hash'] ?? '$2y$10$hYSi6ZsctpSGoTmsh1dRQuqPBJufFPlwFbReRqFqygEYMiawoFZky';
        $ok = password_verify($password, $hash) && $row !== false;

        if ($ok) {
            unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
            login_user((int) $row['id']);
            redirect('dashboard.php');
        }

        $_SESSION['login_attempts'] = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
        if ($_SESSION['login_attempts'] >= MAX_ATTEMPTS) {
            $_SESSION['login_locked_until'] = time() + LOCK_SECONDS;
            $_SESSION['login_attempts'] = 0;
        }
        $error = 'Incorrect email or password.';
    }
}

$pageTitle = 'Log in';
require __DIR__ . '/includes/auth_header.php';
?>
<h1>Welcome back</h1>
<p class="text-muted mb-4">Log in to see your finances.</p>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<form method="post" novalidate>
    <?= csrf_field() ?>

    <div class="mb-3">
        <label for="email" class="form-label">Email</label>
        <input type="email" id="email" name="email" class="form-control" value="<?= e($email) ?>"
               maxlength="150" autocomplete="email" required autofocus>
    </div>

    <div class="mb-4">
        <label for="password" class="form-label">Password</label>
        <div class="input-group">
            <input type="password" id="password" name="password" class="form-control" maxlength="72"
                   autocomplete="current-password" required>
            <button class="btn btn-outline-secondary" type="button" data-toggle-password="#password" aria-label="Show or hide password">
                <i class="bi bi-eye"></i>
            </button>
        </div>
    </div>

    <button type="submit" class="btn btn-primary w-100 py-2">Log in</button>
</form>

<p class="text-center text-muted mt-4 mb-0">New here? <a href="register.php" class="fw-semibold">Create an account</a></p>
<?php require __DIR__ . '/includes/auth_footer.php'; ?>
