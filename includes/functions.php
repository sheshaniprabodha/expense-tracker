<?php
/**
 * Reusable helper functions.
 */

/* ---------------------------------------------------------------- Output */

/** Escape a value for safe HTML output (XSS protection). */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Encode data for use inside an inline <script> block. */
function json_for_js($value): string
{
    return json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

function money($amount): string
{
    return CURRENCY . number_format((float) $amount, 2);
}

function format_date(string $date, string $format = 'd M Y'): string
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d ? $d->format($format) : $date;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $out !== '' ? $out : '?';
}

/* ------------------------------------------------------------ Navigation */

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Only allow redirects back to our own transaction/category pages. */
function safe_return($url, string $default): string
{
    if (is_string($url) && preg_match('/^(transactions|categories)\.php(\?[A-Za-z0-9_=&%.\-+]*)?$/', $url)) {
        return $url;
    }
    return $default;
}

/* -------------------------------------------------------- Flash messages */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/* ------------------------------------------------------------------ CSRF */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
        http_response_code(419);
        exit('Your form session expired. Please go back, refresh the page and try again.');
    }
}

/* ----------------------------------------------------------- Input utils */

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

function get_str(string $key): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

function post_str(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

function valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if ($d === false || $d->format('Y-m-d') !== $date) {
        return false;
    }
    $year = (int) $d->format('Y');
    return $year >= 1990 && $year <= 2100;   // keeps values inside a sensible range
}

function valid_color(string $color): bool
{
    return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $color);
}

/** Parse "1,250.50" into a float. Returns null when invalid or out of range. */
function parse_amount(string $raw): ?float
{
    $raw = str_replace([',', ' '], '', $raw);
    if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $raw)) {
        return null;
    }
    $value = (float) $raw;
    return $value > 0 ? $value : null;
}

/* ------------------------------------------------------- Authentication */

/** Current logged-in user (id, name, email) or null. Cached per request. */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['user_id'])) {
        $st = db()->prepare('SELECT id, name, email FROM users WHERE id = :id');
        $st->execute(['id' => (int) $_SESSION['user_id']]);
        $row = $st->fetch();
        if ($row) {
            $user = $row;
        } else {
            unset($_SESSION['user_id']); // account no longer exists
        }
    }
    return $user;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        redirect('login.php');
    }
    return $user;
}

function guest_only(): void
{
    if (current_user()) {
        redirect('dashboard.php');
    }
}

function login_user(int $userId): void
{
    session_regenerate_id(true); // prevents session fixation
    $_SESSION['user_id'] = $userId;
}

/** Starter categories created for every new account. */
function seed_default_categories(PDO $pdo, int $userId): void
{
    $defaults = [
        ['Salary', 'income', '#3FCB8E'], ['Freelance', 'income', '#2BA6A0'],
        ['Investments', 'income', '#6C8EAD'], ['Gifts', 'income', '#A7D8C0'],
        ['Food & Dining', 'expense', '#F2A65A'], ['Transport', 'expense', '#4C7BD9'],
        ['Housing', 'expense', '#0B1F3A'], ['Utilities', 'expense', '#8E7CC3'],
        ['Shopping', 'expense', '#E4668C'], ['Health', 'expense', '#E5484D'],
        ['Entertainment', 'expense', '#F2C94C'], ['Education', 'expense', '#5FB6D9'],
    ];
    $st = $pdo->prepare('INSERT INTO categories (user_id, name, type, color) VALUES (:u, :n, :t, :c)');
    foreach ($defaults as [$name, $type, $color]) {
        $st->execute(['u' => $userId, 'n' => $name, 't' => $type, 'c' => $color]);
    }
}

/* ------------------------------------------------------------ Data utils */

/** Sum of transactions of a type between two dates (inclusive) for a user. */
function sum_between(int $userId, string $type, string $from, string $to): float
{
    $st = db()->prepare(
        'SELECT COALESCE(SUM(amount), 0) FROM transactions
         WHERE user_id = :uid AND type = :type AND transaction_date BETWEEN :from AND :to'
    );
    $st->execute(['uid' => $userId, 'type' => $type, 'from' => $from, 'to' => $to]);
    return (float) $st->fetchColumn();
}

/**
 * Build the WHERE clause for the transaction list from the search/filter inputs.
 * Returns [sql, params] - all values are bound as parameters.
 */
function build_transaction_where(int $userId, array $f): array
{
    $where  = ['t.user_id = :uid'];
    $params = ['uid' => $userId];

    if ($f['q'] !== '') {
        $where[] = '(t.description LIKE :q1 OR c.name LIKE :q2)';
        $like = '%' . addcslashes($f['q'], '%_\\') . '%';
        $params['q1'] = $like;
        $params['q2'] = $like;
    }
    if ($f['type'] !== '') {
        $where[] = 't.type = :type';
        $params['type'] = $f['type'];
    }
    if ($f['category_id'] > 0) {
        $where[] = 't.category_id = :cat';
        $params['cat'] = $f['category_id'];
    }
    if ($f['from'] !== '') {
        $where[] = 't.transaction_date >= :dfrom';
        $params['dfrom'] = $f['from'];
    }
    if ($f['to'] !== '') {
        $where[] = 't.transaction_date <= :dto';
        $params['dto'] = $f['to'];
    }
    return [implode(' AND ', $where), $params];
}
