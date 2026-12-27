# Project and Database Audit

## Scope reviewed

The project tree contains the public root redirect, customer/admin HTML pages, CSS, shared browser logic, the report browser script, PHP backend handlers, the `/API/v1` PHP router, database configuration, a PHP sample-data seeder, static assets, and the root/API README files. The named database directory existed but contained no SQL export or migrations in this checkout. The README refers to `nardeth_catering.sql`, a backup, and multiple migrations that are absent here.

All HTML pages and the interactive JavaScript entry points were checked for forms, actions, data loading, and handler calls. The CSS and image assets are presentation-only and do not introduce persistent data entities. PHP database reads/writes, authentication/configuration, reporting, API routes, and sample-seeding fields were compared against the generated schema.

## Architecture finding

The project currently runs as a **PHP/MySQL XAMPP application**, not FastAPI. There are no Python files, FastAPI app, SQLAlchemy models, or Pydantic schemas. Website JavaScript calls `backend/*.php`; `/API/v1` is also PHP and delegates to those same handlers. The existing database connection is PDO in `backend/config/database.php` and resolves `NARDETH_DB_HOST`, `NARDETH_DB_NAME`, `NARDETH_DB_USER`, and `NARDETH_DB_PASS`, with the checked-in fallback `127.0.0.1`, `nardeth_catering_db`, `root`, and an empty password. No `.env` file is present in the project inventory. The generated SQL targets the confirmed database name and the schema those PHP handlers query.

No Python backend files were changed or created. A future FastAPI service can use this relational schema, but there is no FastAPI integration in this repository to validate or update.

## Feature and implementation status

| Module | Observed behavior | Status and persistence |
|---|---|---|
| Public home and package pages | Static overview, package cards, asset images; JS loads active packages, prices, and package inclusions from MySQL | Partly static, partly database-driven; `packages`, `package_services`, `services` |
| Customer registration/login/logout | Registration creates a user and customer profile, sends admin notifications, and starts a PHP session; login verifies PHP password hashes and updates last login | Implemented; `users`, `customers`, `notifications` |
| Admin login/bootstrap | Role-based login; first admin can be created by CLI script; no public admin registration | Implemented; `users`; initial admin is intentionally not seeded |
| Google Sign-In/OAuth | No Google/OAuth implementation found | Missing; no OAuth tables required by current code |
| Session security | PHP session, session regeneration, CSRF token for writes; same-site cookie controls | Implemented in PHP; sessions/CSRF tokens are PHP-managed rather than application tables |
| REST API authentication | Optional bearer tokens are random opaque values; SHA-256 hash, expiry and revocation are stored; session cookie also works for same-site use | Implemented; `api_tokens`, `users` |
| Customer/admin profiles | Profile read/update, customer address/phone, admin position, uploaded JPG/PNG/WebP picture path, password change | Implemented; `users`, `customers`; image bytes are stored on disk, path in `users.profile_picture` |
| Booking submission | Customer selects event type, date, venue, guests, setup, services, optional wedding package and package-offer/custom mode; server rechecks active/selectable catalog and calculates current prices in a transaction | Implemented; `bookings`, `booking_services`, `customers`, `packages`, `services`, `notifications` |
| Booking review | Admin changes pending/approved/declined/completed/cancelled status, due date, and decline reason; customer sees status; booking delete is admin-only and constrained by related payments | Implemented; `bookings`, `notifications` |
| Package management | Fixed Basic, Standard, Premium rows can be edited/deactivated; their inclusions can be reassigned. No package create/delete endpoint was found | Partly implemented; `packages`, `package_services`; three catalog rows seeded from the visible site cards |
| Service management | Admin add/edit/delete, category, price, active flag, customer-selectable flag; active catalog used by booking forms; service delete removes current package joins | Implemented; `services`, `package_services`; historical service snapshots remain in `booking_services` |
| Customer management | Admin customer list with booking counts/value; list is read-only | Implemented read-only; `customers`, `users`, `bookings` |
| Payments | Admin manually records cash or GCash, can correct/move a record and mark it refunded; no payment delete action; customer reads own payment history | Implemented; `payments`, `bookings`, `users`, `customers`; no gateway or automatic verification |
| Payment balances | App sums completed transactions, rejects overpayment under a locked booking transaction, then updates booking payment status. Overdue is derived from due date and remaining balance | Implemented in PHP; `payments`, `bookings`; aggregate rule is app-level across rows |
| Appointments | Customer submits a future consultation date/time, purpose, in-person/online mode, guest estimate and message; admin approves/declines/completes/adds remarks; customer may cancel pending request; approved time conflicts are checked under a MySQL advisory lock | Implemented; `appointments`, `customers`, `notifications` |
| Notifications | User-scoped booking, appointment, registration events; read/unread, mark-all-read, and delete | Implemented; `notifications`; schema includes optional payment reference, but current payment handlers do not create payment notifications |
| Dashboard | Actual booking totals/statuses, customer count, paid totals, completed payments, balances, overdue amount, recent bookings, seven-day chart, popular services | Implemented and query-driven; `bookings`, `customers`, `users`, `payments`, `booking_services`, `services` |
| Reports | Booking, payment, customer reports; date/status/method/event filters; database rows and summaries; print, XLSX, PDF output | Implemented; queries use booking/customer/payment/service records in `backend/reports/report_data.php` |
| File uploads | Profile picture validation and local upload path; booking attachment upload not found | Implemented only for profile images; filesystem plus `users.profile_picture` |
| Activity/audit log | No generic activity-log table or write path found; payment corrections are visible only as current payment row state and `updated_at` | Not implemented |
| Automated due reminders | Due dates and overdue reports exist; no scheduled payment reminder worker found | Not implemented as an automated scheduler; notifications are written during actions |

## Workflows and data transactions

### Account creation and authentication

1. Registration validates the name/email/password, starts a transaction, inserts `users` with role `customer` and a PHP password hash, and inserts its one-to-one `customers` row. The customer name is stored in the customer profile; the `users.full_name` column is reserved for admin profiles.
2. Active administrators receive `customer_registered` notifications before commit. Registration starts a customer session afterward.
3. Login reads `users` and optionally `customers`, verifies the stored hash, blocks inactive/sample users, updates `last_login`, and creates a session. API token issuance similarly stores only the token hash in `api_tokens`.

### Booking submission

1. A customer selects event details and at least one custom service, or chooses a wedding package offer. Non-wedding events do not receive a package ID.
2. The PHP handler starts a transaction, locks the selected package when present, validates current active catalog rows, calculates the agreed amount, and inserts `bookings` with package/total snapshots.
3. It inserts one `booking_services` snapshot per selected/included service. The selected service name, description, inclusion, quantity and unit price survive later catalog edits or deletion.
4. It creates notifications for active admins and commits. The current database cannot recreate booking snapshots by joining the current catalog; the snapshot rows are intentional history.

### Booking decisions and appointments

Booking decisions update booking status, payment due date, decline reason, and create a customer notification within a transaction. Consultation appointments have their own status and are not bookings. Appointment submission and approval use a named MySQL advisory lock and check for an already approved appointment at the same date/time; statuses and remarks are saved separately from bookings.

### Manual payment recording

1. An admin chooses a booking and records a positive cash/GCash amount plus optional reference note.
2. The PHP handler locks the booking row, sums completed payments, prevents the new completed amount from exceeding the balance, inserts the payment with its admin user ID, derives `unpaid`/`partial`/`paid`, updates the booking, and commits.
3. A correction uses a transaction and locks the payment and affected bookings, then recomputes payment status for both bookings. A refunded payment no longer contributes to collected totals. No automatic processor or verification is involved.

### Notifications, dashboards, and reports

Notifications are inserted by the action that causes them and can point optionally to a booking, appointment, or payment. Current handlers create booking/appointment/account notifications; payment notifications are not emitted yet. Dashboards and reports aggregate actual rows; overdue is a query result based on due date and computed remaining balance. There are no seeded transaction examples or hardcoded report rows.

## Database requirements inferred from actual code

- Persistent identity and profile data; user/customer one-to-one relationship; role and active/sample flags.
- Package/service catalog plus package/service many-to-many inclusions.
- Bookings with optional package, event data, independent booking/payment statuses, payment due date, agreed totals, and historical catalog snapshots.
- Multiple manual payment rows per booking, including recording user and correction/refund state.
- Independent appointments with generated reference, consultation mode/purpose, schedule, decisions, and admin remarks.
- Per-user notifications with read state and optional booking/appointment references.
- Optional payment references on notifications for payment-related messages; the current payment handlers do not use this link yet.
- Hashed bearer token storage for the PHP REST API.
- Indexes supporting login uniqueness, owner lists, statuses/dates, payments/balances, unread notices, catalog filters, and report date ranges.

## Gaps and limits to keep in view

1. FastAPI was specified but is absent from the checked-in project. This schema is validated against the actual PHP/PDO implementation. A FastAPI model/endpoint compatibility claim cannot be made from this source tree.
2. Package tiers are fixed in code. Package create/delete operations requested in the prompt are not present; current admin handling updates the three named catalog rows and package-service links.
3. Payment overpayment and `bookings.payment_status` consistency depend on the PHP transaction/locking logic. Cross-row aggregate sums cannot be enforced by the provided row-level CHECK constraints alone; direct SQL writes bypass this safeguard.
4. A booking's payment status is stored for compatibility with existing handlers but is derived from completed payment records. The report code recalculates in several views. Payment changes should continue using the transactional PHP handlers.
5. Appointment “one approved meeting per slot” is enforced with application advisory-lock logic, not a conditional unique constraint.
6. No password reset, email verification, Google login, automated reminder scheduler, activity log, or customer booking-edit flow was found.
7. The project README describes SQL backups/migrations that are not present in this checkout. The generated SQL is a fresh-schema bootstrap, not an in-place migration for an unknown existing database.

## Database safety

No database was imported into or modified as part of the source analysis. The SQL bootstrap contains no destructive statements. The existing database folder was empty; no SQL export was deleted or overwritten.

