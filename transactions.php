<?php
require_once __DIR__ . '/includes/init.php';
$user = require_login();
$uid  = (int) $user['id'];
$pdo  = db();

/* ---- Read & validate filters from the query string ---- */
$typeIn = get_str('type');
$catIn  = get_str('category_id');
$fromIn = get_str('from');
$toIn   = get_str('to');

$filters = [
    'q'           => mb_substr(get_str('q'), 0, 100),
    'type'        => in_array($typeIn, ['income', 'expense'], true) ? $typeIn : '',
    'category_id' => ctype_digit($catIn) ? (int) $catIn : 0,
    'from'        => valid_date($fromIn) ? $fromIn : '',
    'to'          => valid_date($toIn) ? $toIn : '',
];
[$whereSql, $params] = build_transaction_where($uid, $filters);

$baseSelect =
    'FROM transactions t JOIN categories c ON c.id = t.category_id WHERE ' . $whereSql;
$columns =
    'SELECT t.id, t.type, t.amount, t.description, t.transaction_date, c.name AS category_name, c.color ';

/* ---- CSV export of the current filter ---- */
if (get_str('export') === '1') {
    $st = $pdo->prepare($columns . $baseSelect . ' ORDER BY t.transaction_date DESC, t.id DESC');
    $st->execute($params);

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="transactions-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows special characters correctly
    fputcsv($out, ['Date', 'Type', 'Category', 'Description', 'Amount'], ',', '"', '\\');
    $safe = function (string $v): string {
        // Neutralise spreadsheet formula injection
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    };
    foreach ($st->fetchAll() as $r) {
        fputcsv($out, [$r['transaction_date'], $r['type'], $safe($r['category_name']), $safe($r['description']), $r['amount']], ',', '"', '\\');
    }
    fclose($out);
    exit;
}

/* ---- Totals for the filtered result ---- */
$st = $pdo->prepare(
    'SELECT COUNT(*) AS cnt,
            COALESCE(SUM(CASE WHEN t.type = \'income\'  THEN t.amount END), 0) AS total_in,
            COALESCE(SUM(CASE WHEN t.type = \'expense\' THEN t.amount END), 0) AS total_out ' . $baseSelect
);
$st->execute($params);
$sum = $st->fetch();
$totalRows = (int) $sum['cnt'];

/* ---- Pagination ---- */
$perPage    = PER_PAGE;
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page       = ctype_digit(get_str('page')) ? max(1, (int) get_str('page')) : 1;
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$st = $pdo->prepare(
    $columns . $baseSelect . ' ORDER BY t.transaction_date DESC, t.id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset
);
$st->execute($params);
$rows = $st->fetchAll();

/* ---- Categories for the filter dropdown ---- */
$st = $pdo->prepare('SELECT id, name, type FROM categories WHERE user_id = :uid ORDER BY type, name');
$st->execute(['uid' => $uid]);
$allCats = $st->fetchAll();

$hasFilters = $filters['q'] !== '' || $filters['type'] !== '' || $filters['category_id'] > 0 || $filters['from'] !== '' || $filters['to'] !== '';

/** Build a URL that keeps the active filters. */
function tx_url(array $filters, array $extra = []): string
{
    $q = array_filter($filters, fn($v) => $v !== '' && $v !== 0);
    return 'transactions.php' . ($q + $extra ? '?' . http_build_query($q + $extra) : '');
}
$currentUrl = tx_url($filters, $page > 1 ? ['page' => $page] : []);

$pageTitle  = 'Transactions';
$activePage = 'transactions';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="text-muted">Search, filter and manage everything you have recorded.</div>
    <div class="d-flex gap-2">
        <a href="<?= e(tx_url($filters, ['export' => 1])) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-download me-1"></i>Export CSV</a>
        <a href="transaction_form.php" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Add transaction</a>
    </div>
</div>

<!-- Filters -->
<form method="get" class="pb-card mb-3" action="transactions.php">
    <div class="row g-3 align-items-end">
        <div class="col-12 col-md-6 col-xl-3">
            <label for="q" class="form-label">Search</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-search"></i></span>
                <input type="search" id="q" name="q" class="form-control" placeholder="Description or category"
                       value="<?= e($filters['q']) ?>" maxlength="100">
            </div>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <label for="type" class="form-label">Type</label>
            <select id="type" name="type" class="form-select">
                <option value="">All types</option>
                <option value="income"  <?= $filters['type'] === 'income' ? 'selected' : '' ?>>Income</option>
                <option value="expense" <?= $filters['type'] === 'expense' ? 'selected' : '' ?>>Expense</option>
            </select>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <label for="category_id" class="form-label">Category</label>
            <select id="category_id" name="category_id" class="form-select">
                <option value="">All categories</option>
                <?php foreach (['income' => 'Income', 'expense' => 'Expense'] as $t => $label): ?>
                    <optgroup label="<?= e($label) ?>">
                        <?php foreach ($allCats as $c): if ($c['type'] !== $t) continue; ?>
                            <option value="<?= (int) $c['id'] ?>" <?= $filters['category_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <label for="from" class="form-label">From</label>
            <input type="date" id="from" name="from" class="form-control" value="<?= e($filters['from']) ?>">
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <label for="to" class="form-label">To</label>
            <input type="date" id="to" name="to" class="form-control" value="<?= e($filters['to']) ?>">
        </div>
        <div class="col-12 col-xl-1 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-fill">Apply</button>
            <?php if ($hasFilters): ?>
                <a href="transactions.php" class="btn btn-outline-secondary" title="Clear filters" aria-label="Clear filters"><i class="bi bi-x-lg"></i></a>
            <?php endif; ?>
        </div>
    </div>
</form>

<!-- Result summary -->
<div class="row g-3 mb-3">
    <div class="col-4"><div class="pb-card stat"><div class="stat-label">Showing</div><div class="stat-value num fs-4"><?= e($totalRows) ?></div><div class="stat-note">transaction<?= $totalRows === 1 ? '' : 's' ?><?= $hasFilters ? ' (filtered)' : '' ?></div></div></div>
    <div class="col-4"><div class="pb-card stat"><div class="stat-label">Income</div><div class="stat-value num fs-4 amount-in"><?= e(money($sum['total_in'])) ?></div></div></div>
    <div class="col-4"><div class="pb-card stat"><div class="stat-label">Expenses</div><div class="stat-value num fs-4"><?= e(money($sum['total_out'])) ?></div></div></div>
</div>

<!-- Table -->
<div class="pb-card">
    <?php if ($rows): ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                <tr>
                    <th>Date</th><th>Description</th><th class="d-none d-md-table-cell">Category</th>
                    <th class="d-none d-sm-table-cell">Type</th><th class="text-end">Amount</th><th class="text-end">Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r):
                    $label = ($r['description'] !== '' ? $r['description'] : $r['category_name']) . ' (' . money($r['amount']) . ')'; ?>
                    <tr>
                        <td class="text-nowrap"><?= e(format_date($r['transaction_date'])) ?></td>
                        <td>
                            <div class="tx-title"><?= e($r['description'] !== '' ? $r['description'] : '—') ?></div>
                            <div class="small text-muted d-md-none"><?= e($r['category_name']) ?></div>
                        </td>
                        <td class="d-none d-md-table-cell">
                            <span class="pill pill-cat"><span class="cat-dot" style="background: <?= e($r['color']) ?>"></span><?= e($r['category_name']) ?></span>
                        </td>
                        <td class="d-none d-sm-table-cell"><span class="pill pill-<?= e($r['type']) ?>"><?= e(ucfirst($r['type'])) ?></span></td>
                        <td class="text-end num text-nowrap <?= $r['type'] === 'income' ? 'amount-in' : 'amount-out' ?>">
                            <?= $r['type'] === 'income' ? '+' : '−' ?><?= e(money($r['amount'])) ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <a href="transaction_form.php?id=<?= (int) $r['id'] ?>" class="btn-row-action" title="Edit" aria-label="Edit transaction"><i class="bi bi-pencil"></i></a>
                            <button type="button" class="btn-row-action danger" title="Delete" aria-label="Delete transaction"
                                    data-bs-toggle="modal" data-bs-target="#deleteModal"
                                    data-id="<?= (int) $r['id'] ?>" data-label="<?= e($label) ?>"><i class="bi bi-trash3"></i></button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3" aria-label="Pagination">
                <div class="small text-muted">Page <?= e($page) ?> of <?= e($totalPages) ?></div>
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e(tx_url($filters, ['page' => max(1, $page - 1)])) ?>">Previous</a></li>
                    <?php for ($p = max(1, $page - 2); $p <= min($totalPages, $page + 2); $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>"><a class="page-link" href="<?= e(tx_url($filters, ['page' => $p])) ?>"><?= $p ?></a></li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e(tx_url($filters, ['page' => min($totalPages, $page + 1)])) ?>">Next</a></li>
                </ul>
            </nav>
        <?php endif; ?>
    <?php else: ?>
        <div class="empty-state">
            <i class="bi bi-search"></i>
            <?= $hasFilters ? 'No transactions match these filters.' : 'You have not recorded any transactions yet.' ?>
            <div class="mt-3">
                <?php if ($hasFilters): ?>
                    <a href="transactions.php" class="btn btn-outline-secondary btn-sm">Clear filters</a>
                <?php else: ?>
                    <a href="transaction_form.php" class="btn btn-primary btn-sm">Add your first transaction</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Delete confirmation -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="transaction_delete.php" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="">
            <input type="hidden" name="return" value="<?= e($currentUrl) ?>">
            <div class="modal-header border-0 pb-0">
                <h2 class="modal-title h5 fw-bold" id="deleteTitle">Delete this transaction?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-1 fw-semibold" data-delete-label></p>
                <p class="text-muted mb-0">This removes it from your totals and reports. You can't undo this.</p>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep it</button>
                <button type="submit" class="btn btn-danger">Delete transaction</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
