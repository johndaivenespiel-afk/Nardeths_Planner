# Nardeth's Wedding & Events Catering Services

PHP/MySQL application for XAMPP. Keep Apache and MySQL running while using the pages in `html/`.

## Database setup and backup

[`database/nardeth_catering_db.sql`](database/nardeth_catering_db.sql) is the complete schema bootstrap. It uses `CREATE DATABASE IF NOT EXISTS`, `CREATE TABLE IF NOT EXISTS`, and duplicate-safe package catalog inserts; it contains no `DROP` statements. Import it for a fresh installation. It does not upgrade existing tables, so do not treat it as a migration for an existing database. Back up and review an existing database separately before applying any schema changes.

1. Start Apache and MySQL in the XAMPP Control Panel.
2. In phpMyAdmin, import `database/nardeth_catering_db.sql` for a fresh install. The script creates/selects `nardeth_catering_db`, creates the schema, and inserts the three package rows shown on the current site. It does not insert accounts or transactions.
3. For an existing database, first compare its schema with `database/DATABASE_SCHEMA_DOCUMENTATION.md`; this bootstrap does not add missing columns to existing tables. The SQL files referenced in older setup notes are not present in this checkout.
4. PDO settings use `127.0.0.1`, database `nardeth_catering_db`, MySQL user `root`, and an empty password only as fallbacks. Configure `NARDETH_DB_HOST`, `NARDETH_DB_NAME`, `NARDETH_DB_USER`, and `NARDETH_DB_PASS` for the local environment as needed.
5. Open `http://localhost/Nardeth's%20Planner/`.
6. Create the first administrator from the project directory:

   ```text
   C:\xampp\php\php.exe backend\auth\create_admin.php admin@example.com
   ```

   The command prints a random initial password once. Save it securely. Customers cannot register as administrators.

## Data model

- `users` stores login credentials, role, username, shared admin profile fields, last login, and the sample-data marker.
- `customers` stores customer profile details and links one-to-one to `users`.
- `packages` and `services` store the catalog. Admin uses `services.is_customer_selectable` to control which active services customers can choose while booking; `package_services` keeps package display lists.
- `bookings` link customers and optional wedding packages. Package name and price snapshots plus `booking_services` preserve the services the customer selected at submission time.
- `payments` link a booking, customer, and recording admin. Sample bookings are not eligible for payment recording; no sample payments are created.
- `notifications` are assigned to a user and can reference a booking, appointment, or payment.
- `appointments` store consultation requests, an optional custom purpose, and links to customers.
- `api_tokens` stores SHA-256 token hashes used by the optional REST API; raw bearer tokens are returned once and not stored.

## Admin backup and restore

The admin sidebar's **Backup & Restore** page exports the configured `nardeth_catering_db` database as a downloadable SQL file. Backups are stored outside the public web root in a protected `nardeth-catering-backups` directory beside the web root; set `NARDETH_BACKUP_DIR` to another absolute, writable path outside the web root if needed. The web server's PHP account must be able to create files there. `NARDETH_MYSQLDUMP_PATH` and `NARDETH_MYSQL_PATH` can point to the installed MySQL command-line utilities; XAMPP defaults to `C:\xampp\mysql\bin\mysqldump.exe` and `mysql.exe`. Database credentials continue to come from the existing `NARDETH_DB_*` environment settings.

To make a backup, sign in as an administrator, open **Backup & Restore**, and select **Create Backup**. The browser downloads the SQL file; the same file is listed in backup history and can be downloaded again. The history type column labels new administrator-created backups **Manual** and pre-restore snapshots **Automatic**. Older backup manifests without a recorded type are shown as **Type not recorded**. Select one or more history rows and use **Delete selected** to permanently remove unwanted backup files after reviewing the confirmation list. This does not change database records. For a restore, select a downloaded `.sql` file from the computer, upload it for validation, review the target database and warning, then type `RESTORE nardeth_catering_db` and confirm. The server creates a safety backup before replacing database data. Restore files must be unmodified backups created by this installation because the server verifies a private signature before importing SQL. Keep the protected `.backup-signing-key` file with the backup storage; without it, older files cannot pass validation.

Restore uploads are sent in disk-staged chunks sized to fit the server's PHP limits, so large SQL files do not need to fit in one PHP request or in memory. The application applies a 1 GB total restore limit by default; set `NARDETH_BACKUP_MAX_UPLOAD_BYTES` to change it. PHP request limits must allow at least 128 KB per upload part. This database backup includes schema and database records; it does not include uploaded images or documents. Back up `Assets/uploads` separately if those files need protection.

Sample rows are explicitly marked with `is_sample=1` in applicable tables. Existing rows remain `is_sample=0`; sample customer and relationship rows are identified through their parent records. Admin views label samples, dashboard totals exclude them, and customer-facing views do not show them. Sample accounts are inactive and cannot authenticate.

To insert five fictional, nonfinancial examples into each approved operational table on a database with no sample rows, run this once from the project directory:

```text
C:\xampp\php\php.exe backend\seed_sample_data.php
```

The CLI seeder uses prepared statements and a transaction, refuses repeat runs when sample data already exists, and does not create payments, package catalog rows, or availability settings. Do not run it against production data unless those sample rows are wanted.

## Connected features

- Customer and admin login, registration, role checks, CSRF-protected updates, profile editing, image upload validation, and password changes.
- Customer booking status, profile summary, payment history, appointment history, and persistent notifications.
- Admin booking review, approval/decline, payment recording/correction, customer records, service management, and package-service assignment.
- Admin dashboard metrics and popular services calculated from database records.
- Admin appointment review, decisions, remarks, and appointment-linked notifications.
- Customer home and package pages load current active package pricing and inclusions from MySQL.

The Admin customer listing is read-only. Payment records have no delete action so the financial audit trail is retained. The package catalog is limited to Basic, Standard, and Premium. Services may be deleted from the active catalog; their package links are removed while booking snapshots retain previously selected details. Packages can be deactivated rather than deleted.

All authenticated mutations use the session CSRF token available from `backend/auth/session.php`. Database settings are in `backend/config/database.php`.

## REST API

An additional versioned JSON API is available under `/api/v1`. It reuses the existing PHP backend handlers and database. The fresh-install schema includes `api_tokens`; the application does not run migrations automatically. See [`API/README.md`](API/README.md) for authentication, routes, CORS setup, and Postman examples. Existing website pages continue using the session-based backend directly.
