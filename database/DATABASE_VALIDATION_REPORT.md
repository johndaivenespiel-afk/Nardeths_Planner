# Database Validation Report

## Validation target

`database/nardeth_catering_db.sql` against the current XAMPP PHP/PDO code and the PHP `/API/v1` wrapper. No FastAPI/SQLAlchemy/Pydantic source exists in this checkout, so FastAPI model/query validation is not applicable.

## Static schema checks

| Check | Result |
|---|---|
| Database name | Pass: creates/selects `nardeth_catering_db` |
| Engine and encoding | Pass: every table uses InnoDB and `utf8mb4` |
| Creation order | Pass: parent tables precede dependents; no circular FK dependency |
| Primary keys | Pass: every table has a primary key (join table has a composite key) |
| Foreign keys | Pass: user/customer, package/service, booking, payment, appointment, notification, and token references are declared |
| Money columns | Pass: monetary data uses `DECIMAL(12,2)` |
| History preservation | Pass: booking/package/service names, descriptions and prices are snapshotted; catalog links can be nulled on delete |
| Payment integrity | Pass for row constraints and relationships: positive amount, booking/customer composite FK, recording-user FK, manual method/status enums. Aggregate overpayment rule is enforced by existing transaction logic, not by a cross-row SQL constraint |
| Status separation | Pass: booking lifecycle and payment state are separate columns; overdue is derived |
| Indexes | Pass: owner lists, status/date filters, due dates, catalog lookup, payment aggregation, unread notifications and API token lookup are indexed |
| Static DDL inventory | Pass: 11 tables, 15 foreign-key references, no duplicate table names, and every referenced target table exists |
| Destructive statements | Pass: no `DROP`, `TRUNCATE`, or destructive table replacement |
| Backend syntax | Pass: PHP lint reported no syntax errors in all 43 PHP files under `backend/`, `API/`, and the root redirect |
| Initial data | Pass: only three package catalog rows explicitly shown in the current public UI; no customer accounts, bookings, appointments, payments, or fake admin are inserted |
| Legacy migration compatibility | Not established: the referenced old SQL/migrations are absent, and the bootstrap does not alter an existing table definition |

## Backend compatibility review

- PHP PDO config resolves the required database name and credentials through existing environment variables. Its fallback database name is `nardeth_catering_db`.
- Column names used by account, profile, booking, package, service, payment, appointment, notification, report, dashboard, sample-data, and API-token handlers are represented in the new schema.
- The schema includes `api_tokens`, so the optional JSON API's token handlers have their required table without a separate migration on a fresh install.
- The optional sample seeder was aligned with the schema: it now creates wedding package-offer samples, and overdue status is represented through an unpaid balance plus a past due date. PHP lint passed; the seeder was not run.
- PHP password hashes fit in `VARCHAR(255)`.
- Customer names/phones live in the `customers` profile; admin profile fields remain in `users`. Login and API identity queries return the customer profile name without duplicating it in the credentials row.
- Booking/payment and appointment conflict logic depends on application transactions and row/advisory locks. The existing app must remain the write path for these workflows.
- No FastAPI backend, Python dependency manifest, SQLAlchemy model, or Pydantic schema was found; compatibility with a future FastAPI implementation remains unverified.

## Runtime import test

**Not performed.** A read-only PDO connection probe using the configured database host was refused (`SQLSTATE[HY000] [2002]`, connection refused). No temporary database was created, and no command connected to or changed `nardeth_catering_db`. Static DDL review is not a substitute for a successful MySQL import. Re-run the import test in a uniquely named temporary database after the XAMPP MySQL server is listening.

## Remaining application-level limitations

1. Aggregate payment totals cannot be validated with a row-level CHECK constraint. Use the PHP payment handlers, which lock the booking and validate the remaining balance.
2. Appointment uniqueness applies only to approved rows and relies on the current advisory-lock conflict check.
3. The SQL is a clean-install bootstrap. It cannot safely guess migrations for an unknown existing schema; do not treat `IF NOT EXISTS` as an upgrade mechanism.
4. Existing package CRUD is fixed to Basic, Standard, and Premium; there is no endpoint to add or delete package tiers.

