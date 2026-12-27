# Database Schema Documentation

**Database:** `nardeth_catering_db`  
**Engine/encoding:** InnoDB, `utf8mb4`  
**Target application:** the PHP/MySQL XAMPP application in this checkout and its PHP JSON API.

This document describes [`nardeth_catering_db.sql`](nardeth_catering_db.sql). The schema is a safe bootstrap, not a migration runner: it uses `CREATE DATABASE IF NOT EXISTS`, `CREATE TABLE IF NOT EXISTS`, and `INSERT IGNORE`. It contains no `DROP` statements. An existing table is not altered by `CREATE TABLE IF NOT EXISTS`, so importing this into a database with an older or different schema does not upgrade that schema.

Money is stored as `DECIMAL(12,2)` in the application's PHP currency (PHP/Philippine peso). Boolean-style columns use `TINYINT(1) UNSIGNED` with checks. Statuses, roles, booking event types, appointment purposes/methods, and payment methods are enums because the current application has a fixed set for each; separate lookup tables would duplicate that source of truth.

## Tables

### `users`

Stores credentials and shared account/admin profile information. Customer profile details also have a normalized row in `customers`.

| Column | Type | Null/default | Key or rule |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | No; auto increment | PK |
| `email` | VARCHAR(254) | No | Unique; login identity |
| `username` | VARCHAR(80) | No | Unique |
| `password_hash` | VARCHAR(255) | No | PHP `password_hash()` compatible hash; never plaintext |
| `role` | ENUM(customer, admin) | No; `customer` | Role gate used by PHP handlers |
| `full_name` | VARCHAR(120) | Yes | Admin profile name; customer name is stored in `customers.full_name` |
| `phone` | VARCHAR(30) | Yes | Admin/shared profile phone |
| `position` | VARCHAR(120) | Yes | Admin profile position |
| `profile_picture` | VARCHAR(255) | Yes | Relative uploaded-file path |
| `is_active` | TINYINT(1) UNSIGNED | No; `1` | Check: 0 or 1; inactive accounts cannot authenticate |
| `is_sample` | TINYINT(1) UNSIGNED | No; `0` | Check: 0 or 1; sample accounts are excluded/blocked by app logic |
| `last_login` | DATETIME | Yes | Updated on successful login |
| `created_at` | TIMESTAMP | No; current timestamp | Creation time |
| `updated_at` | TIMESTAMP | No; current timestamp/on update | Last row update |

Indexes: unique `email`, unique `username`, `(role,is_active)`, and `is_sample`.

### `customers`

Customer-specific profile data. `user_id` is unique, making the account/profile relationship one-to-one.

| Column | Type | Null/default | Key or rule |
|---|---|---|---|
| `customer_id` | BIGINT UNSIGNED | No; auto increment | PK |
| `user_id` | BIGINT UNSIGNED | No | Unique FK to `users.id`; delete restricted |
| `full_name` | VARCHAR(120) | No | Customer-facing name |
| `phone` | VARCHAR(30) | Yes | Contact number |
| `address` | VARCHAR(255) | Yes | Profile address |
| `created_at` | TIMESTAMP | No; current timestamp | Registration time |
| `updated_at` | TIMESTAMP | No; current timestamp/on update | Last profile update |

Indexes: unique `user_id`, `full_name`, and `created_at`.

### `packages`

Current package catalog. The schema seeds the three package rows and prices shown by the existing public site. Package inclusions are stored separately in `package_services`.

| Column | Type | Null/default | Key or rule |
|---|---|---|---|
| `package_id` | BIGINT UNSIGNED | No; auto increment | PK |
| `name` | VARCHAR(80) | No | Unique; application permits Basic, Standard, Premium |
| `description` | TEXT | Yes | Editable public/admin description |
| `image_path` | VARCHAR(255) | Yes | Relative asset path |
| `price` | DECIMAL(12,2) UNSIGNED | No; `0.00` | Check: nonnegative |
| `is_active` | TINYINT(1) UNSIGNED | No; `1` | Check: 0 or 1; deactivation hides it from customers |
| `created_at` | TIMESTAMP | No; current timestamp | Creation time |
| `updated_at` | TIMESTAMP | No; current timestamp/on update | Last catalog update |

Indexes: unique `name`, `(is_active,price)`.

### `services`

Service catalog with a free-text category and a separate customer-selectable flag. Booking snapshots remain available after a catalog service is deleted.

| Column | Type | Null/default | Key or rule |
|---|---|---|---|
| `service_id` | BIGINT UNSIGNED | No; auto increment | PK |
| `name` | VARCHAR(120) | No | Unique catalog name |
| `description` | TEXT | Yes | Catalog description |
| `category` | VARCHAR(80) | Yes | Display/report grouping; no category CRUD is implemented |
| `price` | DECIMAL(12,2) UNSIGNED | No; `0.00` | Check: nonnegative |
| `is_active` | TINYINT(1) UNSIGNED | No; `1` | Check: 0 or 1 |
| `is_customer_selectable` | TINYINT(1) UNSIGNED | No; `1` | Check: 0 or 1; admin controls booking visibility |
| `is_sample` | TINYINT(1) UNSIGNED | No; `0` | Check: 0 or 1 |
| `image_path` | VARCHAR(255) | Yes | Relative asset path, if supplied |
| `created_at` | TIMESTAMP | No; current timestamp | Creation time |
| `updated_at` | TIMESTAMP | No; current timestamp/on update | Last catalog update |

Indexes: unique `name`, composite customer catalog filter `(is_active,is_customer_selectable,is_sample,category,name)`.

### `package_services`

Many-to-many package/service inclusions. `quantity` and inclusion text describe the current offer; booking submission copies these into historical snapshots.

| Column | Type | Null/default | Key or rule |
|---|---|---|---|
| `package_id` | BIGINT UNSIGNED | No | PK part; FK to `packages.package_id`; package deletion cascades |
| `service_id` | BIGINT UNSIGNED | No | PK part; FK to `services.service_id`; service deletion cascades |
| `quantity` | INT UNSIGNED | No; `1` | Check: greater than zero |
| `inclusion_details` | VARCHAR(500) | Yes | Optional inclusion detail |

Indexes: composite PK `(package_id,service_id)` and `service_id` for reverse lookup.

### `bookings`

Event reservations. `package_id` is nullable so non-wedding bookings do not need a wedding package. Package name/price and selected service details are snapshotted to preserve the accepted offer after catalog edits/deletions. The stored `total_amount` is the agreed booking total, not a live sum of the current catalog.

| Column | Type | Null/default | Key or rule |
|---|---|---|---|
| `booking_id` | BIGINT UNSIGNED | No; auto increment | PK |
| `customer_id` | BIGINT UNSIGNED | No | FK to `customers.customer_id`; delete restricted |
| `package_id` | BIGINT UNSIGNED | Yes | FK to current package; package deletion sets this to NULL |
| `package_name_snapshot` | VARCHAR(80) | No; `No Package Required` | Historical package label |
| `package_price_snapshot` | DECIMAL(12,2) UNSIGNED | No; `0.00` | Historical package price; nonnegative |
| `service_selection_mode` | ENUM(custom, package_offer) | No; `custom` | Distinguishes chosen services from accepted package offer |
| `event_name` | VARCHAR(160) | No | Customer's event title |
| `event_type` | ENUM(birthday, debut, wedding, fiesta, others) | No | Matches booking form/backend choices |
| `event_date` | DATE | No | Requested event date |
| `event_location` | VARCHAR(255) | No | Venue/location |
| `guest_count` | SMALLINT UNSIGNED | No | Check: 1–500, matching current validation |
| `needs_early_setup` | TINYINT(1) UNSIGNED | No; `0` | Check: 0 or 1 |
| `total_amount` | DECIMAL(12,2) UNSIGNED | No; `0.00` | Agreed total; nonnegative |
| `status` | ENUM(pending, approved, declined, completed, cancelled) | No; `pending` | Booking lifecycle; independent of payment status |
| `payment_status` | ENUM(unpaid, partial, paid) | No; `unpaid` | App-maintained aggregate state |
| `payment_due_date` | DATE | Yes | Admin-set due date; overdue is derived from due date and remaining balance |
| `decline_reason` | VARCHAR(500) | Yes | Admin reason when declined |
| `special_requests` | TEXT | Yes | Customer request and current “other event type” text |
| `is_sample` | TINYINT(1) UNSIGNED | No; `0` | Check: 0 or 1 |
| `created_at` | TIMESTAMP | No; current timestamp | Submission/report timestamp |
| `updated_at` | TIMESTAMP | No; current timestamp/on update | Last booking change |

Indexes: unique `(booking_id,customer_id)` supports payment/customer consistency; `(customer_id,created_at)`, `(status,event_date)`, `(is_sample,created_at)`, `(payment_due_date,payment_status)`, and `package_id`. Checks also prevent attaching a package to a non-wedding booking and require a selected package for `package_offer` mode; a wedding may still use custom services with no package.

### `booking_services`

One row per chosen/included service on a booking. The independent row ID lets `service_id` become NULL on catalog deletion while preserving the name, description, inclusion, quantity, and price snapshot.

| Column | Type | Null/default | Key or rule |
|---|---|---|---|
| `booking_service_id` | BIGINT UNSIGNED | No; auto increment | PK |
| `booking_id` | BIGINT UNSIGNED | No | FK to `bookings.booking_id`; booking deletion cascades |
| `service_id` | BIGINT UNSIGNED | Yes | FK to current service; deletion sets NULL |
| `service_name_snapshot` | VARCHAR(120) | No | Name at submission |
| `description_snapshot` | TEXT | Yes | Description at submission |
| `quantity` | INT UNSIGNED | No; `1` | Check: greater than zero |
| `inclusion_details_snapshot` | VARCHAR(500) | Yes | Package inclusion at submission |
| `is_package_inclusion` | TINYINT(1) UNSIGNED | No; `0` | Check: 0 or 1 |
| `price_at_booking` | DECIMAL(12,2) UNSIGNED | No; `0.00` | Historical unit price; package inclusions are currently stored at zero because covered by package price |
| `created_at` | TIMESTAMP | No; current timestamp | Snapshot creation time |

Indexes: unique `(booking_id,service_id)` for active service references, `service_id`, and `service_name_snapshot`.

### `payments`

Manual administrator-recorded payment transactions. Each row must reference the customer actually attached to the booking through a composite foreign key. No online payment verification or gateway is represented.

| Column | Type | Null/default | Key or rule |
|---|---|---|---|
| `payment_id` | BIGINT UNSIGNED | No; auto increment | PK |
| `booking_id` | BIGINT UNSIGNED | No | Composite FK with customer; booking deletion restricted |
| `customer_id` | BIGINT UNSIGNED | No | Composite FK guarantees this is the booking's customer |
| `amount` | DECIMAL(12,2) UNSIGNED | No | Check: greater than zero |
| `payment_method` | ENUM(cash, gcash) | No | Both are manually recorded by admin |
| `payment_date` | DATETIME | No; current timestamp | Payment entry date/time |
| `payment_status` | ENUM(completed, refunded) | No; `completed` | Transaction state; refunded rows are excluded from collected totals |
| `reference_note` | VARCHAR(255) | Yes | Optional manual transaction note/reference |
| `recorded_by` | BIGINT UNSIGNED | No | FK to `users.id`; account deletion restricted to preserve attribution |
| `created_at` | TIMESTAMP | No; current timestamp | Row creation time |
| `updated_at` | TIMESTAMP | No; current timestamp/on update | Last correction time |

Indexes: `(booking_id,payment_status)`, `(customer_id,payment_date)`, `(payment_status,payment_date)`, and `recorded_by`.

The database prevents invalid row amounts and mismatched booking/customer references. The app's transaction locks the booking and checks aggregate completed payments against the booking total before recording/correcting a payment, then updates `bookings.payment_status`. MySQL CHECK/FK constraints cannot validate a sum across payment rows. Direct SQL writes that bypass the PHP transaction could overpay or leave the aggregate status stale.

### `appointments`

Customer consultation/scheduling requests, separate from event bookings. The current handlers serialize schedule decisions with MySQL advisory locks and reject a time already approved.

| Column | Type | Null/default | Key or rule |
|---|---|---|---|
| `appointment_id` | BIGINT UNSIGNED | No; auto increment | PK |
| `customer_id` | BIGINT UNSIGNED | No | FK to `customers.customer_id`; delete restricted |
| `reference_number` | VARCHAR(32) | No | Unique generated `APT-...` reference |
| `appointment_purpose` | ENUM(wedding_consultation, catering_inquiry, decoration_consultation, package_inquiry, event_planning, other) | No | Current form choices |
| `appointment_purpose_custom` | VARCHAR(120) | Yes | Used when purpose is `other` |
| `contact_number` | VARCHAR(30) | No | Contact number copied from request |
| `appointment_date` | DATE | No | Requested consultation date |
| `appointment_time` | TIME | No | Requested local time |
| `appointment_type` | ENUM(in_person, online) | No | Consultation method |
| `event_type` | VARCHAR(40) | No; `other` | Existing handler currently writes `other` |
| `estimated_guests` | SMALLINT UNSIGNED | No | Check: 1–500 |
| `customer_message` | TEXT | Yes | Request text |
| `status` | ENUM(pending, approved, declined, completed, cancelled) | No; `pending` | Appointment lifecycle |
| `admin_message` | VARCHAR(1000) | Yes | Admin decision/remarks |
| `is_sample` | TINYINT(1) UNSIGNED | No; `0` | Check: 0 or 1 |
| `created_at` | TIMESTAMP | No; current timestamp | Request timestamp |
| `updated_at` | TIMESTAMP | No; current timestamp/on update | Last status/message update |

Indexes: unique `reference_number`, `(customer_id,created_at)`, `(appointment_date,appointment_time,status)`, and `(is_sample,created_at)`. A normal unique index cannot express “only one approved row per date/time”; the existing app enforces this with an advisory lock and a transactional conflict check.

### `notifications`

Per-user inbox records for registration, booking, appointment, and status updates. The `notification_type` string matches current handler values and can grow without adding enum migrations.

| Column | Type | Null/default | Key or rule |
|---|---|---|---|
| `notification_id` | BIGINT UNSIGNED | No; auto increment | PK |
| `recipient_user_id` | BIGINT UNSIGNED | No | FK to `users.id`; user deletion cascades |
| `booking_id` | BIGINT UNSIGNED | Yes | Optional FK; booking deletion sets NULL |
| `appointment_id` | BIGINT UNSIGNED | Yes | Optional FK; appointment deletion sets NULL |
| `payment_id` | BIGINT UNSIGNED | Yes | Optional FK; payment deletion sets NULL |
| `title` | VARCHAR(160) | No | Inbox heading |
| `message` | TEXT | No | Inbox body |
| `notification_type` | VARCHAR(64) | No | Examples include `booking_submitted`, `booking_approved`, `appointment_approved`, `customer_registered` |
| `is_read` | TINYINT(1) UNSIGNED | No; `0` | Check: 0 or 1 |
| `is_sample` | TINYINT(1) UNSIGNED | No; `0` | Check: 0 or 1 |
| `created_at` | TIMESTAMP | No; current timestamp | Inbox order |

Indexes: `(recipient_user_id,is_read,is_sample,created_at)`, `booking_id`, `appointment_id`, and `payment_id`.

### `api_tokens`

Opaque API bearer tokens. Only a fixed-length SHA-256 hash is persisted; the raw token is returned once at issuance.

| Column | Type | Null/default | Key or rule |
|---|---|---|---|
| `token_id` | BIGINT UNSIGNED | No; auto increment | PK |
| `user_id` | BIGINT UNSIGNED | No | FK to `users.id`; tokens cascade on user deletion |
| `token_hash` | CHAR(64), ASCII binary collation | No | Unique SHA-256 hex hash |
| `expires_at` | DATETIME | No | Expiration checked in UTC |
| `revoked_at` | DATETIME | Yes | Set on token revocation |
| `created_at` | TIMESTAMP | No; current timestamp | Issuance time |

Indexes: unique `token_hash`, `(user_id,expires_at,revoked_at)`.

## Relationship and business-rule summary

- One user has zero or one customer profile; customer accounts have exactly one profile in the current registration flow.
- One customer can have many bookings and appointments.
- One booking can reference zero or one current package and has many `booking_services` and payments.
- One package has many current package inclusions through `package_services`; services can belong to many packages.
- Booking and service price/name snapshots preserve the submitted agreement after catalog edits or deletion.
- One payment belongs to one booking and the booking's customer, and is attributed to one existing user account. PHP role checks require the recorder to be an admin.
- One user receives many notifications and can hold many API tokens.
- Notifications can optionally reference a payment; the current payment handlers do not yet emit payment notifications.
- Booking lifecycle and payment lifecycle are separate. Overdue is calculated from due date and unpaid balance, not stored as a booking/payment status.
- Package, service, booking, appointment, payment, and notification status fields are enums/text rather than lookup tables because the present implementation uses fixed values directly.

