# Nardeth's Planner REST API

The API is an additional JSON interface for the existing PHP/MySQL application. It shares the database connection and delegates booking, payment, appointment, notification, and catalog operations to the existing `backend/` handlers. The existing website continues to call those handlers directly.

## Local setup

1. Start Apache and MySQL in XAMPP.
2. Confirm `backend/config/database.php` points to the same database used by the website.
3. For a fresh install, import [`../database/nardeth_catering_db.sql`](../database/nardeth_catering_db.sql), which includes the `api_tokens` table and the tables used by the website. This is a clean-install bootstrap, not a migration for an existing database; compare existing tables with [`../database/DATABASE_SCHEMA_DOCUMENTATION.md`](../database/DATABASE_SCHEMA_DOCUMENTATION.md) before making schema changes.
4. Open the API base URL: `http://localhost/Nardeth%27s%20Planner/api/v1`.

The folder is named `API` in the Windows project directory. Apache URLs are case-insensitive on the intended XAMPP setup; `/API/v1` and `/api/v1` resolve to the same router.

## Authentication

Request a bearer token with an existing, active customer or admin account:

```http
POST /api/v1/auth/token
Content-Type: application/json

{"email":"customer@example.com","password":"your-password"}
```

Example response (`201 Created`):

```json
{
  "access_token": "<returned-once>",
  "token_type": "Bearer",
  "expires_at": "<UTC timestamp>",
  "user": {
    "id": 12,
    "customer_id": 7,
    "email": "customer@example.com",
    "role": "customer",
    "name": "Sample Customer"
  }
}
```

Use the value as `Authorization: Bearer <access_token>` on protected requests. The API stores only its SHA-256 hash. Tokens expire after 30 days by default; set `NARDETH_API_TOKEN_TTL_DAYS` to a value from 1 to 90 to change this. `DELETE /api/v1/auth/token` revokes the current bearer token. Disabling an account also prevents its tokens from authenticating.

The API also accepts the existing PHP session cookie for same-site use. Session-authenticated writes must include the existing `X-CSRF-Token` from `GET /backend/auth/session.php`. Bearer-authenticated requests do not use cookies or CSRF tokens. Token authentication is separate from, and does not replace, website sessions.

For `PATCH /profile`, editable fields are `full_name`, `email`, `username`, `phone`, and `address` for customers; admins may also update `position`. The password route uses `current_password` and `new_password`.

## Endpoints

All request and response bodies use JSON. `{id}` is a positive numeric database ID. Existing handler validation, role checks, customer ownership checks, transaction rules, and response fields apply.

| Method | Path | Access and behavior |
| --- | --- | --- |
| `POST` | `/auth/token` | Public; exchange an existing account's email/password for a bearer token. |
| `GET` | `/auth/me` | Authenticated; current user identity. |
| `DELETE` | `/auth/token` | Bearer token; revoke the current token. |
| `GET` | `/services` | Public active customer-selectable services. |
| `GET` | `/packages` | Public active packages and inclusions. |
| `GET` | `/bookings` | Customer's bookings or all bookings for an admin. |
| `GET` | `/bookings/{id}` | One booking; customer ownership is enforced. |
| `POST` | `/bookings` | Customer creates a booking; existing pricing and notification logic runs. |
| `PATCH`, `PUT` | `/bookings/{id}/status` | Admin changes status and payment due date. `PATCH` preserves the current due date if omitted. |
| `DELETE` | `/admin/bookings/{id}` | Admin deletes a booking only when database constraints allow it; bookings with payments are retained. |
| `GET` | `/appointments` | Customer's appointments or all appointments for an admin. |
| `GET` | `/appointments/{id}` | One appointment; customer ownership is enforced. |
| `POST` | `/appointments` | Customer submits an appointment request. |
| `PATCH`, `PUT` | `/appointments/{id}` | Run an existing action using `{"action":"approve"}`, `decline`, `complete`, `remarks`, or customer `cancel`; include `admin_message` when needed. |
| `GET` | `/payments` | Customer's payments or all non-sample payments for an admin. |
| `POST` | `/payments` | Admin records a payment. Existing handler currently accepts `cash` and `gcash`. |
| `PATCH`, `PUT` | `/payments/{id}` | Admin corrects a payment; `PATCH` merges omitted fields from the current record. |
| `GET` | `/notifications` | Current user's notifications. |
| `PATCH` | `/notifications/read` | Mark all current user's notifications as read. |
| `PATCH`, `PUT` | `/notifications/{id}/read` | Mark one of the current user's notifications as read. |
| `DELETE` | `/notifications/{id}` | Delete one of the current user's notifications. |
| `GET` | `/profile` | Current user's profile. |
| `PATCH`, `PUT` | `/profile` | Update the current user's profile. `PATCH` preserves omitted editable fields. Profile image upload is not supported by this JSON route. |
| `PATCH`, `PUT` | `/profile/password` | Change password using `current_password` and `new_password`. |
| `GET` | `/admin/customers` | Admin customer list. |
| `GET` | `/admin/services` | Admin service management list. |
| `POST` | `/admin/services` | Admin creates a service. |
| `PATCH`, `PUT` | `/admin/services/{id}` | Admin updates a service; `PATCH` preserves omitted fields. |
| `DELETE` | `/admin/services/{id}` | Admin removes a service through the existing handler. |
| `GET` | `/admin/packages` | Admin package and inclusion list. |
| `PATCH`, `PUT` | `/admin/packages/{id}` | Admin updates package details and service inclusions; `PATCH` preserves omitted fields. |
| `GET` | `/admin/dashboard` | Admin dashboard totals and summaries. |
| `GET` | `/admin/reports` | Admin report data; accepts `report`, `period`, `from`, `to`, `status`, `method`, and `event_type` query parameters. |
| `GET` | `/admin/calendar/activities?from=YYYY-MM-DD&to=YYYY-MM-DD` | Admin manual activities, live booking events, and existing customer appointments for the requested date range, plus categories and upcoming records. Responses omit customer contact details. |
| `GET` | `/admin/calendar/bookings` | Admin booking choices for linking a manual calendar activity. |
| `GET` | `/admin/calendar/categories` | Admin activity categories. |
| `POST` | `/admin/calendar/activities` | Admin creates a manual calendar activity. |
| `PATCH`, `PUT` | `/admin/calendar/activities/{id}` | Admin updates a manual calendar activity, including its independent status. `PATCH` keeps omitted fields. |
| `DELETE` | `/admin/calendar/activities/{id}` | Admin deletes a manual activity. A linked booking is retained. |
| `POST` | `/admin/calendar/categories` | Admin creates a category. |
| `PATCH`, `PUT` | `/admin/calendar/categories/{id}` | Admin updates a category. `PATCH` keeps omitted fields. |
| `DELETE` | `/admin/calendar/categories/{id}` | Admin removes an unused category. |

Calendar schema is an additive migration at `database/migrations/20261212_calendar_activities.sql`. Execute it against `nardeth_catering_db` before opening the calendar page. Existing bookings remain in `bookings` and are read live; they are not copied to `calendar_activities`.

`GET /api/v1` is a small health response. Unsupported paths return `404`; known paths with unsupported methods return `405` and an `Allow` header. Validation, authorization, conflict, and missing-record responses use the current handler's HTTP status codes.

Examples of successful JSON responses:

```json
{"ok":true,"booking_id":84,"total_amount":250000,"status":"pending"}
```

```json
{"ok":true,"status":"approved","status_changed":true}
```

```json
{
  "ok": true,
  "payment_id": 31,
  "payment_status": "partial",
  "booking_payment_status": "partial",
  "payment": {
    "payment_id": 31,
    "booking_id": 84,
    "amount": 5000,
    "payment_method": "gcash",
    "payment_status": "completed"
  }
}
```

## Postman walkthrough

1. Create a collection variable named `baseUrl` with value `http://localhost/Nardeth%27s%20Planner/api/v1`.
2. Add `POST {{baseUrl}}/auth/token`, set **Body → raw → JSON**, and send:

   ```json
   {"email":"customer@example.com","password":"your-password"}
   ```

3. Save `access_token` from the response as a collection variable named `token`.
4. For protected requests, choose **Authorization → Bearer Token** and set the token value to `{{token}}`.
5. Send `GET {{baseUrl}}/bookings` or `GET {{baseUrl}}/packages`.
6. To submit a booking as a customer, first get a current package or service ID, then send `POST {{baseUrl}}/bookings`:

   ```json
   {
     "event_name": "Sample wedding",
     "event_type": "wedding",
     "event_date": "2030-01-20",
     "event_location": "Quezon City",
     "guest_count": 100,
     "package_id": 1,
     "service_selection_mode": "package_offer",
     "service_ids": [],
     "needs_setup": false
   }
   ```

   Use an active package ID from your own database. Other event types need at least one active service ID instead.
7. To approve a booking, use an admin token and send `PATCH {{baseUrl}}/bookings/{id}/status` with:

   ```json
   {"status":"approved","payment_due_date":"2030-02-15"}
   ```

## CORS and deployment

Same-origin requests work without CORS configuration. To permit a browser app hosted on another origin, set `NARDETH_API_ALLOWED_ORIGINS` to a comma-separated list of exact origins, such as `https://planner.example.com,https://admin.example.com`. Wildcards, paths, and credentials in origin values are not accepted. Keep this setting empty unless cross-origin browser access is needed. Use HTTPS when exposing the API beyond local development.

The REST API does not alter frontend scripts or switch the website to token authentication. It uses the same MySQL records and existing backend rules, so website-created bookings, payments, status changes, notifications, and catalog updates are visible through the API and vice versa.
