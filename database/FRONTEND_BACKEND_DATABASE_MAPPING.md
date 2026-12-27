# Frontend → Backend → Database Mapping

The website calls same-origin PHP handlers through `js/backend.js` and `js/reports.js`. The optional `/API/v1` router maps JSON requests to the same handlers. No FastAPI routes exist in this checkout.

| Frontend feature/page | Current endpoint(s) | Tables and operation |
|---|---|---|
| Home/package cards and Basic/Standard/Premium detail pages | `GET backend/packages/read.php`; `GET backend/services/read.php` for booking form catalog | Read active `packages`, `package_services`, `services`; display current prices/inclusions |
| Sign-up | `POST backend/auth/register.php` | Insert `users`, `customers`; insert `notifications` for active admins; transaction |
| Login/logout/session state | `POST backend/auth/login.php`, `POST backend/auth/logout.php`, `GET backend/auth/session.php` | Read/update `users`; sessions are PHP-managed, not a DB session table |
| Create first admin | CLI `backend/auth/create_admin.php <email>` | Insert one admin `users` row with PHP password hash; no default admin is seeded |
| Customer profile and admin profile | `GET backend/profile/read.php`, `POST backend/profile/update.php`, `POST backend/profile/password.php` | Read/update `users`, `customers`; update password hash; profile image path in `users.profile_picture`, bytes on disk |
| Customer booking form | `GET backend/services/read.php`, `GET backend/packages/read.php`, `POST backend/bookings/create.php` | Read catalog; insert `bookings`, `booking_services`, admin/customer `notifications`; optionally update `customers.phone`; transaction |
| Customer bookings and admin booking list | `GET backend/bookings/read.php` | Read `bookings`, `customers`, `users`, `packages`, `booking_services`, `payments`; customer ownership/sample filtering or admin list |
| Admin booking approve/decline/status/due date | `POST backend/bookings/update.php` | Lock/update `bookings`; insert customer `notifications`; transaction |
| Admin booking delete | `POST backend/bookings/delete.php` | Delete `bookings` only when related FK rules permit; booking service rows cascade, notification references become NULL, payment-bearing bookings are restricted |
| Admin customer listing | `GET backend/customers/read.php` | Read `customers`, `users`, aggregate non-sample `bookings`; no write UI |
| Admin service catalog | `GET backend/services/manage.php`, `POST backend/services/save.php`, `POST backend/services/delete.php` | Read/insert/update/delete `services`; delete current `package_services` links; booking snapshots remain with nullable service FK |
| Admin package/inclusion editor | `GET backend/packages/manage.php`, `POST backend/packages/save.php` | Read/update fixed `packages`; replace `package_services` assignments; read `services`; transaction |
| Admin payment recording and correction | `POST backend/payments/create.php`, `POST backend/payments/update.php` | Lock booking/payment rows; insert/update `payments`; recompute `bookings.payment_status`; transaction. Current handlers do not create a payment notification |
| Customer/admin payment history | `GET backend/payments/read.php` | Read `payments`, `bookings`, `customers`, `packages`; calculate remaining balance from completed payments |
| Customer consultation form | `POST backend/appointments/create.php` | Update `customers.phone`; insert `appointments`; insert admin and customer `notifications`; advisory lock + transaction |
| Customer/admin appointment lists | `GET backend/appointments/read.php` | Read `appointments`, customer/user details; owner/sample filtering |
| Appointment decisions/cancel/remarks | `POST backend/appointments/action.php` | Lock/update `appointments`; insert relevant `notifications`; approval uses advisory lock and conflict check |
| Customer/admin notification center | `GET backend/notifications/read.php`, `POST backend/notifications/update.php`, `POST backend/notifications/delete.php` | Read/update/delete recipient-scoped `notifications` |
| Admin dashboard | `GET backend/dashboard/stats.php` | Aggregate actual `bookings`, `payments`, `customers`, `users`, `booking_services`, `services` |
| Admin booking/payment/customer reports | `GET backend/reports/data.php`; browser `js/reports.js` | Read/filter/aggregate `bookings`, `payments`, `customers`, `users`, `booking_services`, `services`; no fabricated report records |
| Report exports | `GET backend/reports/export.php?format=xlsx|pdf` | Reuses `report_data.php`; exports current query results; print stays in browser |
| REST API token and identity | `POST /api/v1/auth/token`, `GET /api/v1/auth/me`, `DELETE /api/v1/auth/token` | Read `users`/`customers`; insert/update `api_tokens`; store hash only |

## API aliases

The JSON router in `API/routes.php` maps `/api/v1` routes to those same PHP handlers. Implemented examples include:

| JSON route | Existing handler/resource |
|---|---|
| `GET /services`, `GET /packages` | Service/package reads |
| `GET/POST /bookings`, `GET /bookings/{id}`, `PATCH /bookings/{id}/status`, `DELETE /admin/bookings/{id}` | Booking reads/create/update/delete |
| `GET/POST /appointments`, `PATCH /appointments/{id}` | Appointment read/create/action |
| `GET/POST /payments`, `PATCH /payments/{id}` | Payment read/create/update |
| `GET /notifications`, `PATCH /notifications/read`, `PATCH /notifications/{id}/read`, `DELETE /notifications/{id}` | Notification read/update/delete |
| `GET/PATCH /profile`, `PATCH /profile/password` | Profile/password operations |
| `GET/POST/PATCH/DELETE /admin/services...`, `GET/PATCH /admin/packages...` | Catalog operations |
| `GET /admin/dashboard`, `GET /admin/reports` | Dashboard/report reads |

The route definitions and exact request behavior remain in `API/routes.php` and `API/README.md`.

## Important data-flow constraints

- Booking total and service/package prices are decided server-side from the current catalog at submission time, then snapshotted.
- Booking `status` and `payment_status` are independent state machines.
- A payment's composite booking/customer foreign key prevents attaching a payment to a different customer than the booking owner.
- Overpayment prevention and aggregate payment-status updates happen inside existing PHP transactions; callers should not write `payments` directly.
- Notifications are created in the transaction that changes the relevant booking/appointment/account state.
- Customer ownership and administrator permissions are checked by PHP session/API middleware. Foreign keys ensure existence and relationships, while not replacing authorization.

