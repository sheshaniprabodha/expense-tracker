<?php
require_once __DIR__ . '/includes/init.php';
$user = require_login();
$uid  = (int) $user['id'];
$pdo  = db();

/* ---- Handle add / edit / delete (all POST + CSRF protected) ---- */
if (is_post()) {
    verify_csrf();
    $action = post_str('action');

    if ($action === 'add' || $action === 'edit') {
        $name  = post_str('name');
        $color = strtolower(post_str('color'));
        $type  = post_str('type');
        $id    = ctype_digit(post_str('id')) ? (int) post_str('id') : 0;
        $err   = '';

        if (mb_strlen($name) < 1 || mb_strlen($name) > 50) {
            $err = 'Enter a category name (1 to 50 characters).';
        } elseif (!valid_color($color)) {
            $err = 'Choose a valid colour.';
        } elseif ($action === 'add' && !in_array($type, ['income', 'expense'], true)) {
            $err = 'Choose income or expense.';
        }

        if ($err === '') {
            try {
                if ($action === 'add') {
                    $st = $pdo->prepare('INSERT INTO categories (user_id, name, type, color) VALUES (:uid, :name, :type, :color)');
                    $st->execute(['uid' => $uid, 'name' => $name, 'type' => $type, 'color' => $color]);
                    flash('success', 'Category “' . $name . '” added.');
                } else {
                    // The type is never changed on edit, so existing transactions stay consistent.
                    $st = $pdo->prepare('UPDATE categories SET name = :name, color = :color WHERE id = :id AND user_id = :uid');
                    $st->execute(['name' => $name, 'color' => $color, 'id' => $id, 'uid' => $uid]);
                    flash('success', 'Category updated.');
                }
            } catch (PDOException $ex) {
                if ($ex->getCode() === '23000') { // duplicate (user, name, type)
                    flash('danger', 'You already have a category called “' . $name . '” of that type.');
                } else {
                    error_log('Category save failed: ' . $ex->getMessage());
                    flash('danger', 'Could not save the category. Please try again.');
                }
            }
        } else {
            flash('danger', $err);
        }
    } elseif ($action === 'delete') {
        $id = ctype_digit(post_str('id')) ? (int) post_str('id') : 0;

        $st = $pdo->prepare(
            'SELECT c.name, (SELECT COUNT(*) FROM transactions t WHERE t.category_id = c.id) AS used
             FROM categories c WHERE c.id = :id AND c.user_id = :uid'
        );
        $st->execute(['id' => $id, 'uid' => $uid]);
        $cat = $st->fetch();

        if (!$cat) {
            flash('danger', 'That category could not be found.');
        } elseif ((int) $cat['used'] > 0) {
            flash('danger', '“' . $cat['name'] . '” is used by ' . (int) $cat['used']
                . ' transaction' . ((int) $cat['used'] === 1 ? '' : 's') . '. Move or delete those transactions first.');
        } else {
            $st = $pdo->prepare('DELETE FROM categories WHERE id = :id AND user_id = :uid');
            $st->execute(['id' => $id, 'uid' => $uid]);
            flash('success', 'Category “' . $cat['name'] . '” deleted.');
        }
    }
    redirect('categories.php'); // Post/Redirect/Get
}

/* ---- Load categories with usage counts ---- */
$st = $pdo->prepare(
    'SELECT c.id, c.name, c.type, c.color, COUNT(t.id) AS tx_count
     FROM categories c LEFT JOIN transactions t ON t.category_id = c.id
     WHERE c.user_id = :uid
     GROUP BY c.id, c.name, c.type, c.color
     ORDER BY c.name'
);
$st->execute(['uid' => $uid]);
$grouped = ['income' => [], 'expense' => []];
foreach ($st->fetchAll() as $row) {
    $grouped[$row['type']][] = $row;
}

$sections = [
    'expense' => ['Expense categories', 'bi-arrow-up-right', 'out'],
    'income'  => ['Income categories',  'bi-arrow-down-left', 'in'],
];

$pageTitle  = 'Categories';
$activePage = 'categories';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="text-muted">Group your income and expenses the way you think about them.</div>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#categoryModal">
        <i class="bi bi-plus-lg me-1"></i>Add category
    </button>
</div>

<div class="row g-3">
    <?php foreach ($sections as $type => [$title, $icon, $cls]): ?>
        <div class="col-12 col-lg-6">
            <div class="pb-card">
                <div class="pb-card-head">
                    <h2 class="pb-card-title d-flex align-items-center gap-2">
                        <span class="stat-icon <?= e($cls) ?>"><i class="bi <?= e($icon) ?>"></i></span>
                        <?= e($title) ?> <span class="text-muted fw-normal">(<?= count($grouped[$type]) ?>)</span>
                    </h2>
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#categoryModal" data-type="<?= e($type) ?>">
                        <i class="bi bi-plus-lg"></i> Add
                    </button>
                </div>

                <?php if ($grouped[$type]): ?>
                    <?php foreach ($grouped[$type] as $c): ?>
                        <div class="cat-item">
                            <span class="cat-swatch" style="background: <?= e($c['color']) ?>"><i class="bi bi-tag-fill"></i></span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-semibold text-truncate"><?= e($c['name']) ?></div>
                                <div class="small text-muted"><?= (int) $c['tx_count'] ?> transaction<?= (int) $c['tx_count'] === 1 ? '' : 's' ?></div>
                            </div>
                            <button type="button" class="btn-row-action" title="Edit" aria-label="Edit <?= e($c['name']) ?>"
                                    data-bs-toggle="modal" data-bs-target="#categoryModal"
                                    data-id="<?= (int) $c['id'] ?>" data-name="<?= e($c['name']) ?>"
                                    data-color="<?= e($c['color']) ?>" data-type="<?= e($c['type']) ?>"><i class="bi bi-pencil"></i></button>
                            <button type="button" class="btn-row-action danger" title="Delete" aria-label="Delete <?= e($c['name']) ?>"
                                    data-bs-toggle="modal" data-bs-target="#deleteModal"
                                    data-id="<?= (int) $c['id'] ?>" data-label="<?= e($c['name']) ?>"><i class="bi bi-trash3"></i></button>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state"><i class="bi bi-tags"></i>No <?= e($type) ?> categories yet.</div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Add / edit modal -->
<div class="modal fade" id="categoryModal" tabindex="-1" aria-labelledby="categoryModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="categories.php" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="id" value="">
            <input type="hidden" name="type" value="" data-type-fixed disabled>
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title h5 fw-bold" id="categoryModalTitle" data-modal-title>Add category</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="catName" class="form-label">Name</label>
                    <input type="text" id="catName" name="name" class="form-control" maxlength="50" required>
                </div>
                <div class="row g-3">
                    <div class="col-8" data-type-wrap>
                        <label for="catType" class="form-label">Type</label>
                        <select id="catType" name="type" class="form-select">
                            <option value="expense">Expense</option>
                            <option value="income">Income</option>
                        </select>
                    </div>
                    <div class="col-4">
                        <label for="catColor" class="form-label">Colour</label>
                        <input type="color" id="catColor" name="color" class="form-control form-control-color w-100" value="#3FCB8E">
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save category</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete modal -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="categories.php" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title h5 fw-bold" id="deleteTitle">Delete this category?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-1 fw-semibold" data-delete-label></p>
                <p class="text-muted mb-0">Categories that still have transactions can't be deleted.</p>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep it</button>
                <button type="submit" class="btn btn-danger">Delete category</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
