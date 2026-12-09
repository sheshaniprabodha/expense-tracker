<?php
require_once __DIR__ . '/includes/init.php';
$user = require_login();
$uid  = (int) $user['id'];
$pdo  = db();

/* ---- Which transaction are we editing? (0 = new) ---- */
$idRaw = is_post() ? post_str('id') : get_str('id');
$id    = ctype_digit($idRaw) ? (int) $idRaw : 0;

$tx = null;
if ($id > 0) {
    $st = $pdo->prepare('SELECT * FROM transactions WHERE id = :id AND user_id = :uid');
    $st->execute(['id' => $id, 'uid' => $uid]);
    $tx = $st->fetch();
    if (!$tx) {
        flash('danger', 'That transaction could not be found.');
        redirect('transactions.php');
    }
}

/* ---- User's categories ---- */
$st = $pdo->prepare('SELECT id, name, type FROM categories WHERE user_id = :uid ORDER BY name');
$st->execute(['uid' => $uid]);
$categories = $st->fetchAll();

/* ---- Form defaults ---- */
$presetType = get_str('type');
$form = [
    'type'        => $tx['type'] ?? (in_array($presetType, ['income', 'expense'], true) ? $presetType : 'expense'),
    'amount'      => $tx ? number_format((float) $tx['amount'], 2, '.', '') : '',
    'category_id' => $tx ? (string) $tx['category_id'] : '',
    'date'        => $tx['transaction_date'] ?? date('Y-m-d'),
    'description' => $tx['description'] ?? '',
];
$errors = [];

if (is_post()) {
    verify_csrf();

    $form['type']        = post_str('type');
    $form['amount']      = post_str('amount');
    $form['category_id'] = post_str('category_id');
    $form['date']        = post_str('date');
    $form['description'] = post_str('description');

    if (!in_array($form['type'], ['income', 'expense'], true)) {
        $errors['type'] = 'Choose income or expense.';
    }

    $amount = parse_amount($form['amount']);
    if ($amount === null) {
        $errors['amount'] = 'Enter an amount greater than 0, with up to 2 decimals.';
    }

    if (!valid_date($form['date'])) {
        $errors['date'] = 'Choose a valid date.';
    }

    if (mb_strlen($form['description']) > 255) {
        $errors['description'] = 'Keep the description under 255 characters.';
    }

    // The category must belong to this user AND match the chosen type
    $categoryId = 0;
    if (!ctype_digit($form['category_id'])) {
        $errors['category_id'] = 'Choose a category.';
    } else {
        $st = $pdo->prepare('SELECT id, type FROM categories WHERE id = :id AND user_id = :uid');
        $st->execute(['id' => (int) $form['category_id'], 'uid' => $uid]);
        $cat = $st->fetch();
        if (!$cat) {
            $errors['category_id'] = 'Choose one of your categories.';
        } elseif (!isset($errors['type']) && $cat['type'] !== $form['type']) {
            $errors['category_id'] = 'This category is for ' . $cat['type'] . ', not ' . $form['type'] . '.';
        } else {
            $categoryId = (int) $cat['id'];
        }
    }

    if (!$errors) {
        try {
            if ($tx) {
                $st = $pdo->prepare(
                    'UPDATE transactions
                     SET type = :type, amount = :amount, category_id = :cat, description = :descr, transaction_date = :tdate
                     WHERE id = :id AND user_id = :uid'
                );
                $st->execute([
                    'type' => $form['type'], 'amount' => number_format($amount, 2, '.', ''), 'cat' => $categoryId,
                    'descr' => $form['description'], 'tdate' => $form['date'], 'id' => $id, 'uid' => $uid,
                ]);
                flash('success', 'Transaction updated.');
            } else {
                $st = $pdo->prepare(
                    'INSERT INTO transactions (user_id, category_id, type, amount, description, transaction_date)
                     VALUES (:uid, :cat, :type, :amount, :descr, :tdate)'
                );
                $st->execute([
                    'uid' => $uid, 'cat' => $categoryId, 'type' => $form['type'],
                    'amount' => number_format($amount, 2, '.', ''), 'descr' => $form['description'], 'tdate' => $form['date'],
                ]);
                flash('success', ucfirst($form['type']) . ' of ' . money($amount) . ' added.');
            }
            redirect('transactions.php');
        } catch (PDOException $ex) {
            error_log('Saving transaction failed: ' . $ex->getMessage());
            $errors['form'] = 'Could not save the transaction. Please try again.';
        }
    }
}

$hasType = ['income' => false, 'expense' => false];
foreach ($categories as $c) {
    $hasType[$c['type']] = true;
}

$pageTitle  = $tx ? 'Edit transaction' : 'Add transaction';
$activePage = 'transactions';
$pageScripts = ['assets/js/transaction-form.js'];
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-lg-8 col-xl-6">
        <div class="pb-card">
            <h2 class="h5 fw-bold mb-1"><?= $tx ? 'Edit transaction' : 'New transaction' ?></h2>
            <p class="text-muted mb-4">Record money coming in or going out.</p>

            <?php if (!empty($errors['form'])): ?>
                <div class="alert alert-danger"><?= e($errors['form']) ?></div>
            <?php endif; ?>

            <form method="post" id="txForm" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $id ?>">

                <div class="mb-4">
                    <label class="form-label d-block">Type</label>
                    <div class="btn-group w-100 type-toggle" role="group" aria-label="Transaction type">
                        <input type="radio" class="btn-check" name="type" id="typeExpense" value="expense" <?= $form['type'] === 'expense' ? 'checked' : '' ?>>
                        <label class="btn t-expense" for="typeExpense"><i class="bi bi-arrow-up-right me-1"></i>Expense</label>
                        <input type="radio" class="btn-check" name="type" id="typeIncome" value="income" <?= $form['type'] === 'income' ? 'checked' : '' ?>>
                        <label class="btn t-income" for="typeIncome"><i class="bi bi-arrow-down-left me-1"></i>Income</label>
                    </div>
                    <?php if (isset($errors['type'])): ?><div class="text-danger small mt-1"><?= e($errors['type']) ?></div><?php endif; ?>
                </div>

                <div class="row g-3">
                    <div class="col-12 col-sm-6">
                        <label for="amount" class="form-label">Amount</label>
                        <div class="input-group has-validation">
                            <span class="input-group-text"><?= e(trim(CURRENCY)) ?></span>
                            <input type="text" inputmode="decimal" id="amount" name="amount" placeholder="0.00"
                                   class="form-control <?= isset($errors['amount']) ? 'is-invalid' : '' ?>"
                                   value="<?= e($form['amount']) ?>" required autocomplete="off">
                            <div class="invalid-feedback"><?= e($errors['amount'] ?? '') ?></div>
                        </div>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label for="date" class="form-label">Date</label>
                        <input type="date" id="date" name="date" class="form-control <?= isset($errors['date']) ? 'is-invalid' : '' ?>"
                               value="<?= e($form['date']) ?>" required>
                        <div class="invalid-feedback"><?= e($errors['date'] ?? '') ?></div>
                    </div>

                    <div class="col-12">
                        <label for="category_id" class="form-label">Category</label>
                        <select id="category_id" name="category_id" class="form-select <?= isset($errors['category_id']) ? 'is-invalid' : '' ?>" required>
                            <option value="">Choose a category</option>
                            <?php foreach ($categories as $c): if ($c['type'] !== $form['type']) continue; ?>
                                <option value="<?= (int) $c['id'] ?>" <?= $form['category_id'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"><?= e($errors['category_id'] ?? '') ?></div>
                        <div class="form-text" id="noCatHint" <?= $hasType[$form['type']] ? 'hidden' : '' ?>>
                            You have no <span data-type-name><?= e($form['type']) ?></span> categories yet.
                            <a href="categories.php">Add one</a> first.
                        </div>
                    </div>

                    <div class="col-12">
                        <label for="description" class="form-label">Description <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" id="description" name="description" maxlength="255"
                               class="form-control <?= isset($errors['description']) ? 'is-invalid' : '' ?>"
                               value="<?= e($form['description']) ?>" placeholder="e.g. Weekly groceries">
                        <div class="invalid-feedback"><?= e($errors['description'] ?? '') ?></div>
                    </div>
                </div>

                <div class="d-flex gap-2 mt-4">
                    <button type="submit" class="btn btn-primary px-4"><?= $tx ? 'Save changes' : 'Add transaction' ?></button>
                    <a href="transactions.php" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>window.PB_CATEGORIES = <?= json_for_js(array_map(fn($c) => ['id' => (string) $c['id'], 'name' => $c['name'], 'type' => $c['type']], $categories)) ?>;</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
