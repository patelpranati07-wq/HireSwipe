# HireSwipe — Second Independent Installation

This is a separate copy of HireSwipe. It connects only to the MySQL database named **`hireswipe_second`** and does not read or modify the original **`hireswipe`** database.

The included SQL file creates the tables with **no pre-entered users, employers, employees, jobs, interviews, or decisions**. Register new accounts in this copy so that records entered here remain separate from the first project.

## 1. Install with XAMPP

1. Extract the `hireswipe_second` folder into `C:\xampp\htdocs\`.
2. Start **Apache** and **MySQL** in XAMPP.
3. Open `http://localhost/phpmyadmin`.
4. Click **Import** from the phpMyAdmin home page. You do not need to create or select a database first.
5. Choose **`schema_hireswipe_second.sql`** from this folder and click **Go**.
6. The SQL file creates and selects the `hireswipe_second` database and creates its empty tables.
7. Check `db.php`: the database name should be `hireswipe_second`. The default XAMPP username/password are `root` / blank. If your MySQL root account has a password, set `$DB_PASS` accordingly.
8. Open `http://localhost/hireswipe_second/` or `http://localhost/hireswipe_second/login.php`.

## 2. Create fresh accounts

Use **Sign up** to create a new employer or job-seeker account. Do not expect the demo accounts from the first project to work here: this database intentionally starts empty.

## 3. Database details

- Database name: `hireswipe_second`
- SQL schema file: `schema_hireswipe_second.sql`
- Connection file: `db.php`
- Host: `127.0.0.1`
- Default username: `root`
- Default password: blank (change if your local MySQL setup uses a password)

**Important:** Import only `schema_hireswipe_second.sql` for this fresh installation. Do not import `schema_mysql.sql`, `migration_v2.sql`, or `migration_v3.sql` as part of the fresh setup; those are legacy/upgrade files retained from the original project.

## 4. Troubleshooting

- **Access denied for root:** update `$DB_USER` and `$DB_PASS` in `db.php` to match your MySQL account.
- **Unknown database:** import `schema_hireswipe_second.sql` again from the phpMyAdmin home page.
- **Table/column missing:** make sure `db.php` points to `hireswipe_second` and that the schema import completed successfully.
- **Profile image upload fails:** ensure `uploads/profiles/` is writable by Apache.

## 5. Included features

This copy retains the HireSwipe pages and styling from the updated project, including login, registration, employer and employee dashboards, candidate discovery, accept/reject decisions, profiles, job posts, and interviews.

## Forgot / reset password
- Open `forgot_password.php` from the sign-in page.
- Enter the email address registered in this database.
- For this local XAMPP build, the page displays the one-time reset link on screen because SMTP/email delivery is not configured.
- Open the link within 30 minutes and set a new password. Tokens are stored as SHA-256 hashes, expire, and can be used only once.
- Password rule: minimum 8 characters, starts with an uppercase letter, and includes a number and a special symbol.

The refreshed visual theme is named Coastal Ink (deep green, sea-glass teal and warm coral). The login and home-page copy has also been rewritten.
