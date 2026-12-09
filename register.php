<?php
require_once __DIR__ . '/includes/init.php';
guest_only();

$errors = [];
$name = '';
$email = '';

if (is_post()) {
    verify_csrf();

    $name     = post_str('name');
    $email    = strtolower(post_str('email'));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm_password'] ?? '');

    // ---- Validation ----
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors['name'] = 'Enter your name (2 to 100 characters).';
    }
    if ($email === '' || mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $errors['password'] = 'Use at least 8 characters with a letter and a number.';
    } elseif (strlen($password) > 72) {
        $errors['password'] = 'Password must be 72 characters or fewer.';
    }
    if ($password !== $confirm) {
        $errors['confirm_password'] = 'The two passwords do not match.';
    }

    // ---- Create the account ----
    if (!$errors) {
        $pdo = db();
        $st = $pdo->prepare('SELECT id FROM users WHERE email = :email');
        $st->execute(['email' => $email]);

        if ($st->fetch()) {
            $errors['email'] = 'An account with this email already exists. Try logging in.';
        } else {
            try {
                $pdo->beginTransaction();
                $ins = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (:name, :email, :hash)');
                $ins->execute([
                    'name'  => $name,
                    'email' => $email,
                    'hash'  => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $userId = (int) $pdo->lastInsertId();
                seed_default_categories($pdo, $userId);
                $pdo->commit();

                login_user($userId);
                flash('success', 'Welcome to ' . APP_NAME . ', ' . $name . '! We added some starter categories for you.');
                redirect('dashboard.php');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Registration failed: ' . $ex->getMessage());
                $errors['form'] = 'Could not create your account. Please try again.';
            }
        }
    }
}

$pageTitle = 'Create account';
require __DIR__ . '/includes/auth_header.php';
?>
<h1>Create your account</h1>
<p class="text-muted mb-4">It takes less than a minute.</p>

<?php if (!empty($errors['form'])): ?>
    <div class="alert alert-danger"><?= e($errors['form']) ?></div>
<?php endif; ?>

<form method="post" novalidate>
    <?= csrf_field() ?>

    <div class="mb-3">
        <label for="name" class="form-label">Full name</label>
        <input type="text" id="name" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
               value="<?= e($name) ?>" maxlength="100" autocomplete="name" required autofocus>
        <div class="invalid-feedback"><?= e($errors['name'] ?? '') ?></div>
    </div>

    <div class="mb-3">
        <label for="email" class="form-label">Email</label>
        <input type="email" id="email" name="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
               value="<?= e($email) ?>" maxlength="150" autocomplete="email" required>
        <div class="invalid-feedback"><?= e($errors['email'] ?? '') ?></div>
    </div>

    <div class="mb-3">
        <label for="password" class="form-label">Password</label>
        <div class="input-group has-validation">
            <input type="password" id="password" name="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                   minlength="8" maxlength="72" autocomplete="new-password" required>
            <button class="btn btn-outline-secondary" type="button" data-toggle-password="#password" aria-label="Show or hide password">
                <i class="bi bi-eye"></i>
            </button>
            <div class="invalid-feedback"><?= e($errors['password'] ?? '') ?></div>
        </div>
        <div class="form-text">At least 8 characters, with a letter and a number.</div>
    </div>

    <div class="mb-4">
        <label for="confirm_password" class="form-label">Confirm password</label>
        <input type="password" id="confirm_password" name="confirm_password"
               class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>"
               maxlength="72" autocomplete="new-password" required>
        <div class="invalid-feedback"><?= e($errors['confirm_password'] ?? '') ?></div>
    </div>

    <button type="submit" class="btn btn-primary w-100 py-2">Create account</button>
</form>

<p class="text-center text-muted mt-4 mb-0">Already have an account? <a href="login.php" class="fw-semibold">Log in</a></p>
<?php require __DIR__ . '/includes/auth_footer.php'; ?>
