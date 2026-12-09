<?php
require_once __DIR__ . '/includes/init.php';
$user = require_login();
$uid  = (int) $user['id'];
$pdo  = db();

/* ---- Filters: year (monthly report) and month (category analysis) ---- */
$st = $pdo->prepare('SELECT MIN(YEAR(transaction_date)) FROM transactions WHERE user_id = :uid');
$st->execute(['uid' => $uid]);
$minYear     = (int) ($st->fetchColumn() ?: date('Y'));
$currentYear = (int) date('Y');
$minYear     = min($minYear, $currentYear);

$yearIn = get_str('year');
$year   = ctype_digit($yearIn) && (int) $yearIn >= $minYear && (int) $yearIn <= $currentYear ? (int) $yearIn : $currentYear;

$monthIn = get_str('month');
$month   = ctype_digit($monthIn) && (int) $monthIn >= 0 && (int) $monthIn <= 12
    ? (int) $monthIn
    : ($year === $currentYear ? (int) date('n') : 0);   // 0 = whole year

/* ================= 1. Monthly income & expense report ================= */
$monthly = [];
for ($m = 1; $m <= 12; $m++) {
    $monthly[$m] = ['label' => date('M', mktime(0, 0, 0, $m, 1, 2000)), 'income' => 0.0, 'expense' => 0.0];
}
$st = $pdo->prepare(
    'SELECT MONTH(transaction_date) AS m, type, SUM(amount) AS total
     FROM transactions
     WHERE user_id = :uid AND transaction_date BETWEEN :f AND :t
     GROUP BY m, type'
);
$st->execute(['uid' => $uid, 'f' => "$year-01-01", 't' => "$year-12-31"]);
foreach ($st->fetchAll() as $row) {
    $monthly[(int) $row['m']][$row['type']] = (float) $row['total'];
}
$yearIncome  = array_sum(array_column($monthly, 'income'));
$yearExpense = array_sum(array_column($monthly, 'expense'));
$hasYearData = ($yearIncome + $yearExpense) > 0;

/* ================= 2. Weekly expense summary (last 8 weeks, Mon-Sun) ================= */
$weeks = [];
$monday = new DateTime('monday this week');
$monday->modify('-7 weeks');
for ($i = 0; $i < 8; $i++) {
    $key = $monday->format('Y-m-d');
    $end = (clone $monday)->modify('+6 days');
    $weeks[$key] = [
        'label'   => $monday->format('j M'),
        'range'   => $monday->format('j M') . ' – ' . $end->format('j M'),
        'total'   => 0.0,
        'count'   => 0,
    ];
    $monday->modify('+1 week');
}
$weekFrom = array_key_first($weeks);
$weekTo   = (new DateTime('monday this week'))->modify('+6 days')->format('Y-m-d');

$st = $pdo->prepare(
    "SELECT DATE_SUB(transaction_date, INTERVAL WEEKDAY(transaction_date) DAY) AS week_start,
            SUM(amount) AS total, COUNT(*) AS cnt
     FROM transactions
     WHERE user_id = :uid AND type = 'expense' AND transaction_date BETWEEN :f AND :t
     GROUP BY week_start"
);
$st->execute(['uid' => $uid, 'f' => $weekFrom, 't' => $weekTo]);
foreach ($st->fetchAll() as $row) {
    $k = substr((string) $row['week_start'], 0, 10);
    if (isset($weeks[$k])) {
        $weeks[$k]['total'] = (float) $row['total'];
        $weeks[$k]['count'] = (int) $row['cnt'];
    }
}
$weekTotals  = array_map('floatval', array_column($weeks, 'total'));
$weekSum     = array_sum($weekTotals);
$hasWeekData = $weekSum > 0;

/* ================= 3. Category-wise expense analysis ================= */
if ($month === 0) {
    $catFrom = "$year-01-01";
    $catTo   = "$year-12-31";
    $catPeriod = (string) $year;
} else {
    $catFrom = sprintf('%04d-%02d-01', $year, $month);
    $catTo   = date('Y-m-t', strtotime($catFrom));
    $catPeriod = date('F Y', strtotime($catFrom));
}
$st = $pdo->prepare(
    "SELECT c.name, c.color, SUM(t.amount) AS total, COUNT(t.id) AS cnt
     FROM transactions t JOIN categories c ON c.id = t.category_id
     WHERE t.user_id = :uid AND t.type = 'expense' AND t.transaction_date BETWEEN :f AND :t
     GROUP BY c.id, c.name, c.color
     ORDER BY total DESC"
);
$st->execute(['uid' => $uid, 'f' => $catFrom, 't' => $catTo]);
$catRows  = $st->fetchAll();
$catTotal = array_sum(array_map(fn($r) => (float) $r['total'], $catRows));

$pageTitle  = 'Reports';
$activePage = 'reports';
$useCharts  = true;
require __DIR__ . '/includes/header.php';
?>

<!-- Report filters -->
<form method="get" action="reports.php" class="pb-card mb-4">
    <div class="row g-3 align-items-end">
        <div class="col-6 col-md-3 col-xl-2">
            <label for="year" class="form-label">Year</label>
            <select id="year" name="year" class="form-select">
                <?php for ($y = $currentYear; $y >= $minYear; $y--): ?>
                    <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="col-6 col-md-3 col-xl-2">
            <label for="month" class="form-label">Month (category analysis)</label>
            <select id="month" name="month" class="form-select">
                <option value="0" <?= $month === 0 ? 'selected' : '' ?>>Whole year</option>
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>><?= e(date('F', mktime(0, 0, 0, $m, 1, 2000))) ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="col-12 col-md-3 col-xl-2">
            <button type="submit" class="btn btn-primary w-100">Update reports</button>
        </div>
    </div>
</form>

<!-- 1. Monthly report -->
<div class="pb-card mb-4">
    <div class="pb-card-head">
        <div>
            <h2 class="pb-card-title">Monthly income and expenses, <?= e($year) ?></h2>
            <div class="pb-card-sub">Net = income minus expenses</div>
        </div>
        <div class="d-flex gap-4 flex-wrap">
            <div><div class="pb-card-sub">Income</div><div class="fw-bold num amount-in"><?= e(money($yearIncome)) ?></div></div>
            <div><div class="pb-card-sub">Expenses</div><div class="fw-bold num"><?= e(money($yearExpense)) ?></div></div>
            <div><div class="pb-card-sub">Net</div><div class="fw-bold num <?= $yearIncome - $yearExpense >= 0 ? 'amount-in' : 'text-danger' ?>"><?= e(money($yearIncome - $yearExpense)) ?></div></div>
        </div>
    </div>

    <?php if ($hasYearData): ?>
        <div class="chart-box mb-4"><canvas id="monthlyChart"></canvas></div>
        <script>
            renderIncomeExpenseChart('monthlyChart',
                <?= json_for_js(array_column($monthly, 'label')) ?>,
                <?= json_for_js(array_map('floatval', array_column($monthly, 'income'))) ?>,
                <?= json_for_js(array_map('floatval', array_column($monthly, 'expense'))) ?>);
        </script>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead><tr><th>Month</th><th class="text-end">Income</th><th class="text-end">Expenses</th><th class="text-end">Net</th></tr></thead>
                <tbody>
                <?php foreach ($monthly as $m): $net = $m['income'] - $m['expense']; ?>
                    <tr>
                        <td class="fw-semibold"><?= e($m['label']) ?></td>
                        <td class="text-end num amount-in"><?= e(money($m['income'])) ?></td>
                        <td class="text-end num"><?= e(money($m['expense'])) ?></td>
                        <td class="text-end num fw-semibold <?= $net < 0 ? 'text-danger' : '' ?>"><?= $net < 0 ? '−' : '' ?><?= e(money(abs($net))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td>Total</td>
                        <td class="text-end num amount-in"><?= e(money($yearIncome)) ?></td>
                        <td class="text-end num"><?= e(money($yearExpense)) ?></td>
                        <td class="text-end num"><?= $yearIncome - $yearExpense < 0 ? '−' : '' ?><?= e(money(abs($yearIncome - $yearExpense))) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state"><i class="bi bi-calendar-x"></i>No transactions recorded in <?= e($year) ?>.</div>
    <?php endif; ?>
</div>

<div class="row g-3">
    <!-- 2. Weekly summary -->
    <div class="col-12 col-xl-6">
        <div class="pb-card">
            <div class="pb-card-head">
                <div>
                    <h2 class="pb-card-title">Weekly expense summary</h2>
                    <div class="pb-card-sub">Last 8 weeks, Monday to Sunday</div>
                </div>
                <div class="text-end"><div class="pb-card-sub">8-week total</div><div class="fw-bold num"><?= e(money($weekSum)) ?></div></div>
            </div>
            <?php if ($hasWeekData): ?>
                <div class="chart-box sm mb-3"><canvas id="weeklyChart"></canvas></div>
                <script>
                    renderSimpleBar('weeklyChart', <?= json_for_js(array_column($weeks, 'label')) ?>,
                        <?= json_for_js($weekTotals) ?>, 'Expenses', '#0B1F3A');
                </script>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead><tr><th>Week</th><th class="text-end">Spent</th><th class="text-end d-none d-sm-table-cell">Entries</th><th class="text-end">Per day</th></tr></thead>
                        <tbody>
                        <?php foreach (array_reverse($weeks, true) as $w): ?>
                            <tr>
                                <td><?= e($w['range']) ?></td>
                                <td class="text-end num fw-semibold"><?= e(money($w['total'])) ?></td>
                                <td class="text-end d-none d-sm-table-cell"><?= (int) $w['count'] ?></td>
                                <td class="text-end num text-muted"><?= e(money($w['total'] / 7)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state"><i class="bi bi-calendar-week"></i>No expenses in the last 8 weeks.</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 3. Category analysis -->
    <div class="col-12 col-xl-6">
        <div class="pb-card">
            <div class="pb-card-head">
                <div>
                    <h2 class="pb-card-title">Expenses by category</h2>
                    <div class="pb-card-sub"><?= e($catPeriod) ?></div>
                </div>
                <div class="text-end"><div class="pb-card-sub">Total spent</div><div class="fw-bold num"><?= e(money($catTotal)) ?></div></div>
            </div>
            <?php if ($catRows): ?>
                <div class="chart-box sm mb-3"><canvas id="categoryChart"></canvas></div>
                <script>
                    renderDoughnut('categoryChart',
                        <?= json_for_js(array_column($catRows, 'name')) ?>,
                        <?= json_for_js(array_map('floatval', array_column($catRows, 'total'))) ?>,
                        <?= json_for_js(array_column($catRows, 'color')) ?>);
                </script>
                <?php foreach ($catRows as $c): $pct = $catTotal > 0 ? ((float) $c['total'] / $catTotal) * 100 : 0; ?>
                    <div class="share-row">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <span class="fw-semibold text-truncate"><span class="cat-dot me-2" style="background: <?= e($c['color']) ?>"></span><?= e($c['name']) ?>
                                <span class="text-muted fw-normal small">· <?= (int) $c['cnt'] ?> entr<?= (int) $c['cnt'] === 1 ? 'y' : 'ies' ?></span></span>
                            <span class="num text-nowrap"><?= e(money($c['total'])) ?> <span class="text-muted small">· <?= e(number_format($pct, 1)) ?>%</span></span>
                        </div>
                        <div class="share-bar"><span style="width: <?= e(number_format($pct, 2, '.', '')) ?>%; background: <?= e($c['color']) ?>"></span></div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state"><i class="bi bi-pie-chart"></i>No expenses recorded for <?= e($catPeriod) ?>.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
