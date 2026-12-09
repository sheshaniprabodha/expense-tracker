<?php
// Application configuration.
 
// ---- Database -------------------------------------------------------------
define('DB_HOST', 'localhost');
define('DB_NAME', 'expense_tracker');
define('DB_USER', 'root');
define('DB_PASS', '');            // XAMPP default is an empty password
define('DB_CHARSET', 'utf8mb4');

// ---- Application ----------------------------------------------------------
define('APP_NAME', 'Pocketbook');
define('CURRENCY', 'Rs. ');         
define('APP_TIMEZONE', 'Asia/Colombo');
define('PER_PAGE', 10);           // Rows per page in the transaction list
define('APP_DEBUG', false);       // true = show technical DB errors (development only)
