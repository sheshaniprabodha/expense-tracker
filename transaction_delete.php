<?php
require_once __DIR__ . '/includes/init.php';
$user = require_login();

if (!is_post()) {
    redirect('transactions.php');
}
verify_csrf();

$return = safe_return($_POST['return'] ?? '', 'transactions.php');
$id     = post_str('id');

if (!ctype_digit($id)) {
    flash('danger', 'That transaction could not be found.');
    redirect($return);
}

// user_id in the WHERE clause guarantees users can only delete their own rows
$st = db()->prepare('DELETE FROM transactions WHERE id = :id AND user_id = :uid');
$st->execute(['id' => (int) $id, 'uid' => (int) $user['id']]);

if ($st->rowCount() > 0) {
    flash('success', 'Transaction deleted.');
} else {
    flash('danger', 'That transaction could not be found.');
}
redirect($return);
