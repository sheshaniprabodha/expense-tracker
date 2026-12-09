<?php
require_once __DIR__ . '/includes/init.php';
$user = require_login();
$uid  = (int) $user['id'];
$pdo  = db();

/* ---- Lifetime totals (always calculated from the database) ---- */
$st = $pdo->prepare('SELECT type, COALESCE(SUM(amount), 0) AS total FROM transactions WHERE user_id = :uid GROUP BY type');
$st->execute(['uid' => $uid]);
$totals = ['income' => 0.0, 'expense' => 0.0];
foreach ($st->fetchAll() as $row) {
    $totals[$row['type']] = (float) $row['total'];
}
$balance = $totals['income'] - $totals['expense'];

/* ---- This month vs last month ---- */
$monthStart = date('Y-m-01');
$monthEnd   = date('Y-m-t');
$lastStart  = date('Y-m-01', strtotime('first day of last month'));
$lastEnd    = date('Y-m-t', strtotime('first day of last month'));

$spentThisMonth = sum_between($uid, 'expense', $monthStart, $monthEnd);
$spentLastMonth = sum_between($uid, 'expense', $lastStart, $lastEnd);
$monthChange    = $spentLastMonth > 0 ? (($spentThisMonth - $spentLastMonth) / $spentLastMonth) * 100 : null;

/* ---- Recent transactions ---- */
$st = $pdo->prepare(
    'SELECT t.id, t.type, t.amount, t.description, t.transaction_date, c.name AS category_name, c.color
     FROM transactions t JOIN categories c ON c.id = t.category_id
     WHERE t.user_id = :uid
     ORDER BY t.transaction_date DESC, t.id DESC
     LIMIT 6'
);
$st->execute(['uid' => $uid]);
$recent = $st->fetchAll();

/* ---- Last 6 months: income vs expenses ---- */
$months = [];
$cursor = new DateTime('first day of this month');
$cursor->modify('-5 months');
for ($i = 0; $i < 6; $i++) {
    $months[$cursor->format('Y-m')] = ['label' => $cursor->format('M Y'), 'income' => 0.0, 'expense' => 0.0];
    $cursor->modify('+1 month');
}
$firstMonth = array_key_first($months) . '-01';

$st = $pdo->prepare(
    "SELECT DATE_FORMAT(transaction_date, '%Y-%m') AS ym, type, SUM(amount) AS total
     FROM transactions
     WHERE user_id = :uid AND transaction_date >= :start
     GROUP BY ym, type"
);
$st->execute(['uid' => $uid, 'start' => $firstMonth]);
foreach ($st->fetchAll() as $row) {
    if (isset($months[$row['ym']])) {
        $months[$row['ym']][$row['type']] = (float) $row['total'];
    }
}
$chartLabels  = array_column($months, 'label');
$chartIncome  = array_map('floatval', array_column($months, 'income'));
$chartExpense = array_map('floatval', array_column($months, 'expense'));
$hasMonthly   = (array_sum($chartIncome) + array_sum($chartExpense)) > 0;

/* ---- Expense by category (this month) ---- */
$st = $pdo->prepare(
    "SELECT c.name, c.color, SUM(t.amount) AS total
     FROM transactions t JOIN categories c ON c.id = t.category_id
     WHERE t.user_id = :uid AND t.type = 'expense' AND t.transaction_date BETWEEN :f AND :t
     GROUP BY c.id, c.name, c.color
     ORDER BY total DESC"
);
$st->execute(['uid' => $uid, 'f' => $monthStart, 't' => $monthEnd]);
$catStats = $st->fetchAll();
$catTotal = array_sum(array_map(fn($r) => (float) $r['total'], $catStats));

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

$pageTitle  = 'Dashboard';
$activePage = 'dashboard';
$useCharts  = true;
require __DIR__ . '/includes/header.php';
?>

<div class="mb-4">
    <h2 class="h4 fw-bold mb-1"><?= e($greeting) ?>, <?= e(explode(' ', $user['name'])[0]) ?></h2>
    <div class="text-muted">Here is how your money looks as of <?= e(date('j F Y')) ?>.</div>
</div>

<!-- Summary cards -->
<div class="row g-3 mb-4">
    <div class="col-12 col-lg-4">
        <div class="pb-card featured stat">
            <div class="stat-label"><span class="stat-icon"><i class="bi bi-wallet2"></i></span> Current balance</div>
            <div class="stat-value num"><?= e(money($balance)) ?></div>
            <div class="stat-note">Total income minus total expenses</div>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="pb-card stat">
            <div class="stat-label"><span class="stat-icon in"><i class="bi bi-arrow-down-left"></i></span> Income</div>
            <div class="stat-value num"><?= e(money($totals['income'])) ?></div>
            <div class="stat-note">All time</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="pb-card stat">
            <div class="stat-label"><span class="stat-icon out"><i class="bi bi-arrow-up-right"></i></span> Expenses</div>
            <div class="stat-value num"><?= e(money($totals['expense'])) ?></div>
            <div class="stat-note">All time</div>
        </div>
    </div>
    <div class="col-12 col-lg-3">
        <div class="pb-card stat">
            <div class="stat-label"><span class="stat-icon cal"><i class="bi bi-calendar3"></i></span> Spent in <?= e(date('F')) ?></div>
            <div class="stat-value num"><?= e(money($spentThisMonth)) ?></div>
            <div class="stat-note">
                <?php if ($monthChange === null): ?>
                    No spending recorded last month
                <?php else: ?>
                    <span class="<?= $monthChange > 0 ? 'trend-up' : 'trend-down' ?>">
                        <i class="bi <?= $monthChange > 0 ? 'bi-caret-up-fill' : 'bi-caret-down-fill' ?>"></i>
                        <?= e(number_format(abs($monthChange), 1)) ?>%
                    </span> vs last month
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Charts -->
<div class="row g-3 mb-4">
    <div class="col-12 col-xl-8">
        <div class="pb-card">
            <div class="pb-card-head">
                <div>
                    <h3 class="pb-card-title">Income vs expenses</h3>
                    <div class="pb-card-sub">Last 6 months</div>
                </div>
                <a href="reports.php" class="btn btn-outline-secondary btn-sm">Full reports</a>
            </div>
            <?php if ($hasMonthly): ?>
                <div class="chart-box"><canvas id="monthlyChart"></canvas></div>
                <script>
                    renderIncomeExpenseChart('monthlyChart', <?= json_for_js($chartLabels) ?>, <?= json_for_js($chartIncome) ?>, <?= json_for_js($chartExpense) ?>);
                </script>
            <?php else: ?>
                <div class="empty-state"><i class="bi bi-bar-chart"></i>Add a few transactions and your monthly chart will appear here.</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-12 col-xl-4">
        <div class="pb-card">
            <div class="pb-card-head">
                <div>
                    <h3 class="pb-card-title">Spending by category</h3>
                    <div class="pb-card-sub"><?= e(date('F Y')) ?></div>
                </div>
            </div>
            <?php if ($catStats): ?>
                <div class="chart-box sm"><canvas id="categoryChart"></canvas></div>
                <script>
                    renderDoughnut('categoryChart',
                        <?= json_for_js(array_column($catStats, 'name')) ?>,
                        <?= json_for_js(array_map('floatval', array_column($catStats, 'total'))) ?>,
                        <?= json_for_js(array_column($catStats, 'color')) ?>);
                </script>
            <?php else: ?>
                <div class="empty-state"><i class="bi bi-pie-chart"></i>No expenses recorded this month yet.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="row g-3">
    <!-- Recent transactions -->
    <div class="col-12 col-xl-7">
        <div class="pb-card">
            <div class="pb-card-head">
                <h3 class="pb-card-title">Recent transactions</h3>
                <a href="transactions.php" class="btn btn-outline-secondary btn-sm">View all</a>
            </div>
            <?php if ($recent): ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Details</th><th class="d-none d-sm-table-cell">Date</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                        <?php foreach ($recent as $r): ?>
                            <tr>
                                <td>
                                    <div class="tx-title"><?= e($r['description'] !== '' ? $r['description'] : $r['category_name']) ?></div>
                                    <span class="small text-muted"><span class="cat-dot me-1" style="background: <?= e($r['color']) ?>"></span><?= e($r['category_name']) ?></span>
                                </td>
                                <td class="d-none d-sm-table-cell text-muted"><?= e(format_date($r['transaction_date'])) ?></td>
                                <td class="text-end num <?= $r['type'] === 'income' ? 'amount-in' : 'amount-out' ?>">
                                    <?= $r['type'] === 'income' ? '+' : '−' ?><?= e(money($r['amount'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="bi bi-receipt"></i>
                    No transactions yet.
                    <div class="mt-3"><a href="transaction_form.php" class="btn btn-primary btn-sm">Add your first transaction</a></div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Category statistics -->
    <div class="col-12 col-xl-5">
        <div class="pb-card">
            <div class="pb-card-head">
                <div>
                    <h3 class="pb-card-title">Category breakdown</h3>
                    <div class="pb-card-sub">Share of <?= e(date('F')) ?> spending</div>
                </div>
            </div>
            <?php if ($catStats): ?>
                <?php foreach ($catStats as $c):
                    $pct = $catTotal > 0 ? ((float) $c['total'] / $catTotal) * 100 : 0; ?>
                    <div class="share-row">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <span class="fw-semibold text-truncate"><span class="cat-dot me-2" style="background: <?= e($c['color']) ?>"></span><?= e($c['name']) ?></span>
                            <span class="num text-nowrap"><?= e(money($c['total'])) ?> <span class="text-muted small">· <?= e(number_format($pct, 1)) ?>%</span></span>
                        </div>
                        <div class="share-bar"><span style="width: <?= e(number_format($pct, 2, '.', '')) ?>%; background: <?= e($c['color']) ?>"></span></div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state"><i class="bi bi-tags"></i>Category totals will show here once you record an expense this month.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
