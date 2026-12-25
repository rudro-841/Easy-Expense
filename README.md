# EasyExpense

EasyExpense is a PHP and MariaDB expense tracker with private personal spaces and optional shared family spaces. It includes budgets, recurring expenses, receipts and notes, bill splitting, custom categories, reminders, reports, and spending insights.

## Requirements

- PHP 8.1 or newer, with PDO MySQL, fileinfo, and PHP sessions enabled
- MariaDB 10.4 or newer (the included upgrade migrations are written for MariaDB)
- Apache or another web server configured to run PHP
- An internet connection in the browser for the hosted fonts, icons, and Chart.js assets

## Run locally with XAMPP

1. Install XAMPP and start **Apache** and **MySQL**.
2. Put the project in `C:\xampp\htdocs\EasyExpense-main`. The `frontend` folder should be at `C:\xampp\htdocs\EasyExpense-main\frontend`.
3. Open phpMyAdmin at `http://localhost/phpmyadmin`.
4. For a **new database**, import [`database/schema.sql`](database/schema.sql). It creates and selects the `easyexpense` database and creates the latest tables.
5. Open the app at `http://localhost/EasyExpense-main/frontend/signup.html` and create an account. Sign in at `http://localhost/EasyExpense-main/frontend/signin.html`.

By default, [`frontend/database.php`](frontend/database.php) connects to `127.0.0.1`, database `easyexpense`, user `root`, and a blank password. Those defaults are for a standard local XAMPP setup only.

### Existing databases and migrations

Do not import the fresh-install schema over a database that already contains app data. Back up the database first, then apply only migrations that database still needs, in order:

1. [`database/migrate-family.sql`](database/migrate-family.sql) — only for an older database that has not yet added family spaces. This migration is not safe to run twice.
2. [`database/migrate-features.sql`](database/migrate-features.sql) — budgets, recurring expenses, reports, and account features.
3. [`database/migrate-family-features.sql`](database/migrate-family-features.sql) — notes, custom categories, receipts, and bill splits.

The XAMPP database used during development already has these migrations applied. For a new hosting account, import `schema.sql` instead of running the migrations.

## Host it publicly

Use a PHP hosting provider with MariaDB/MySQL support, such as shared hosting with cPanel or a managed PHP host. **Static hosting** (for example, GitHub Pages) cannot run this app’s PHP endpoints. Do not expose your XAMPP computer directly to the internet with router port forwarding; keep XAMPP for local development.

1. **Create the site and database.** Add a domain or subdomain, create a MariaDB database and a dedicated database user with a strong password, and grant that user access to the app database.
2. **Upload the app.** Set the website’s document root to the contents of the `frontend` directory (or upload those contents into the host’s document root). Keep the `database` directory and SQL files outside the public document root.
3. **Set up the database.** For a new site, import `database/schema.sql` using the hosting control panel. Some hosts assign a prefixed database name (for example, `account_easyexpense`) and do not allow scripts to create databases. In that case, select the assigned database and use a deployment copy of the schema with its initial `CREATE DATABASE` and `USE easyexpense` statements adjusted or removed. Apply the same database-name adjustment to migration scripts when needed. If you are moving an existing database, back it up and follow the migration guidance above; do not replace it with a blank schema.
4. **Configure PHP environment variables.** The app reads database settings from its process environment:

   ```text
   DB_HOST=your-database-host
   DB_NAME=your-database-name
   DB_USER=your-dedicated-database-user
   DB_PASSWORD=your-strong-database-password
   ```

   Configure these in your hosting control panel or PHP service settings. A `.env` file is not loaded automatically. Never publish production credentials or use the XAMPP `root` account for a public site.
5. **Configure private receipt storage.** Set `EASYEXPENSE_RECEIPTS_DIR` to an absolute, writable directory **outside the website document root**, for example `/home/your-user/private/easyexpense-receipts`. The PHP process needs permission to create and remove files there. Do not make the directory world-writable.
6. **Enable HTTPS.** Turn on the host’s SSL certificate before sharing the site, then verify the site loads at `https://...`.
7. **Test the deployment.** Create a test account and check sign-up/sign-in, personal expenses, family membership, receipt upload/view, and a database backup. Remove the test account afterward.

The dashboard is served through `dashboard.php`, which requires a signed-in user. If the domain’s document root is the `frontend` directory, the sign-in URL is `https://your-domain/signin.html`; if the app is in a subdirectory, include that subdirectory in the URL.

## Data, backups, and recurring expenses

- Personal backup downloads include personal expenses, notes, and custom categories. They do **not** include family records or receipt images.
- Back up the MariaDB database and the private receipt-storage directory separately, and keep both backups somewhere private.
- Recurring expenses are generated when a user opens that personal or family space; this project does not require a scheduled task for that behavior.

## Project layout

- [`frontend/`](frontend/) — PHP endpoints, sign-in pages, dashboard, JavaScript, and styles
- [`database/schema.sql`](database/schema.sql) — complete schema for a fresh install
- [`database/`](database/) — additive database migrations for existing installations
# Easy-Expense
