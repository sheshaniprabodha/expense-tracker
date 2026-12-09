# Pocketbook – Personal Expense Tracker

A multi-user personal finance web app built with **PHP, MySQL, Bootstrap 5, JavaScript and Chart.js**.
Track income and expenses, organise them into categories, and see where your money goes with
monthly, weekly and category reports.

> Built as a beginner-friendly full-stack mini project: plain PHP (no framework), PDO prepared
> statements, session-based authentication and a clean folder structure that is easy to read.

## Features

| Area | What you can do |
|---|---|
| **Authentication** | Register, log in, log out. Passwords hashed with `password_hash()` (bcrypt). Every user only sees their own data. |
| **Dashboard** | Current balance, total income, total expenses, spending this month vs last month, income-vs-expense chart (last 6 months), category doughnut chart + breakdown, recent transactions. |
| **Transactions** | Add, edit, delete. Search by text, filter by type, category and date range. Pagination. Export the filtered list to CSV. |
| **Categories** | Add, edit, delete. Separate income and expense categories with a colour each. A category that still has transactions can't be deleted. |
| **Reports** | Monthly income/expense report per year (chart + table), weekly expense summary (last 8 weeks), category-wise expense analysis for any month or whole year. |
| **UI** | Dark navy sidebar, top bar, soft-green accents, responsive layout, mobile slide-in menu, empty states and flash messages. |

## Tech stack

- **Frontend:** HTML5, CSS3, Bootstrap 5.3, Bootstrap Icons, vanilla JavaScript, Chart.js 4
- **Backend:** PHP 7.4+ (tested target: PHP 8.x as shipped with XAMPP), PDO
- **Database:** MySQL / MariaDB (InnoDB, foreign keys)
- **Environment:** XAMPP (Apache + MySQL)

## Project structure

```
expense-tracker/
├── index.php                 # redirects to login or dashboard
├── login.php  register.php  logout.php
├── dashboard.php
├── transactions.php          # list + search/filter/pagination/CSV export
├── transaction_form.php      # add + edit
├── transaction_delete.php
├── categories.php            # add / edit / delete (modals)
├── reports.php
├── config/
│   └── config.php            # DB credentials & app settings
├── includes/
│   ├── init.php              # session + config + helpers bootstrap
│   ├── db.php                # PDO connection
│   ├── functions.php         # escaping, CSRF, auth, validation helpers
│   ├── header.php  footer.php            # app layout (sidebar + top bar)
│   └── auth_header.php  auth_footer.php  # login/register layout
├── assets/
│   ├── css/style.css
│   └── js/  app.js  charts.js  transaction-form.js
└── database/
    ├── schema.sql            # creates database + tables
    └── demo_data.sql         # optional demo user, categories, ~100 transactions
```

## Installation (XAMPP)

1. **Install XAMPP** (https://www.apachefriends.org) and open the XAMPP Control Panel.
2. **Start Apache and MySQL.**
3. **Copy the project folder** `expense-tracker` into XAMPP's web root:
   - Windows: `C:\xampp\htdocs\expense-tracker`
   - macOS: `/Applications/XAMPP/htdocs/expense-tracker`
   - Linux: `/opt/lampp/htdocs/expense-tracker`
4. **Create the database.** Open http://localhost/phpmyadmin → **Import** tab →
   choose `database/schema.sql` → **Go**.
5. **(Optional) Load demo data.** Import `database/demo_data.sql` the same way
   (run it once, after `schema.sql`).
6. **Check the settings** in `config/config.php`. XAMPP's defaults (`root`, empty password,
   database `expense_tracker`) already work. Change `CURRENCY` and `APP_TIMEZONE` if you like.
7. **Open the app:** http://localhost/expense-tracker/

### Demo account (if you imported `demo_data.sql`)

| Email | Password |
|---|---|
| `demo@example.com` | `Demo@1234` |

Or click **Create an account** – new accounts get a set of starter categories automatically.

> **Internet access is needed on first load**: Bootstrap, Bootstrap Icons, Chart.js and the
> Manrope font are loaded from CDNs. To work fully offline, download those files into `assets/`
> and update the `<link>`/`<script>` tags in `includes/head_assets.php`, `includes/header.php` and `includes/footer.php`.

## Security notes

- **SQL injection:** every query uses PDO prepared statements (real, non-emulated). User-controlled values are never concatenated into SQL (only validated integers are used for `LIMIT`/`OFFSET`).
- **XSS:** all output goes through `e()` (`htmlspecialchars`). Data passed to JavaScript uses `json_encode` with `JSON_HEX_*` flags.
- **CSRF:** every state-changing request is a POST protected by a per-session token; logout and delete are POST-only.
- **Passwords:** `password_hash()` / `password_verify()`; session ID regenerated on login (prevents session fixation); simple login throttle (5 failures → 60 s pause).
- **Data isolation:** every query is scoped with `user_id`, including edit and delete, so users can't touch each other's rows.
- **Cookies:** `HttpOnly`, `SameSite=Lax`, `Secure` when served over HTTPS.
- `config/`, `includes/` and `database/` contain an `.htaccess` that blocks direct browser access on Apache.
- For a real deployment also: use a dedicated MySQL user (not `root`), serve over HTTPS and set `APP_DEBUG` to `false`.

## Database design

```
users 1 ──< categories 1 ──< transactions >── 1 users
```

- `users(id, name, email UNIQUE, password_hash, created_at)`
- `categories(id, user_id FK, name, type ENUM, color, UNIQUE(user_id,name,type))`
- `transactions(id, user_id FK, category_id FK, type ENUM, amount DECIMAL(12,2), description, transaction_date, ...)`
- Deleting a user cascades to their categories and transactions; a category that still has transactions is protected (`ON DELETE RESTRICT`).
- All dashboard, report and balance figures are calculated with SQL aggregates – nothing is hard-coded.

## Manual test checklist

Run through this after installing:

- [ ] Register a new account → lands on the dashboard with starter categories and zeros everywhere.
- [ ] Log out, log in with wrong password (error shown), then with the right one.
- [ ] Add an **income** (e.g. 1000) and an **expense** (e.g. 250.50) → balance shows 749.50.
- [ ] Edit the expense amount → totals update. Delete it → totals update.
- [ ] Transactions page: search by text, filter by type / category / date range, clear filters, export CSV.
- [ ] Categories: add, rename, change colour; try to delete one that has transactions (blocked) and one that has none (works).
- [ ] Reports: switch year and month, check the three charts and tables match your data.
- [ ] Register a second account → it must not see the first account's data.
- [ ] Resize the browser below 992 px → sidebar becomes a slide-in menu.

## Troubleshooting

| Problem | Fix |
|---|---|
| "Database connection failed" | Start MySQL in XAMPP, import `schema.sql`, check `config/config.php`. |
| Blank page / PHP errors | Use PHP 7.4 or newer (XAMPP 8.x recommended). Set `APP_DEBUG` to `true` temporarily. |
| Charts/styles missing | You're offline – the CDN files can't load (see the note above). |
| Port 80 busy | Change Apache's port in XAMPP and open `http://localhost:8080/expense-tracker/`. |
| Demo import fails with "duplicate entry" | It was already imported. Drop the database and re-import both files. |

## Ideas for future improvements

Budgets per category, recurring transactions, receipt uploads, dark mode toggle, password reset by email, profile page.

## License

MIT – free to use for learning and portfolio projects.
