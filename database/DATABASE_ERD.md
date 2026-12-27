# Entity Relationship Diagram

```mermaid
erDiagram
    USERS ||--o| CUSTOMERS : "has customer profile"
    CUSTOMERS ||--o{ BOOKINGS : "creates"
    CUSTOMERS ||--o{ APPOINTMENTS : "requests"
    PACKAGES o|--o{ BOOKINGS : "current package; nullable"
    PACKAGES ||--o{ PACKAGE_SERVICES : "contains"
    SERVICES ||--o{ PACKAGE_SERVICES : "included in"
    BOOKINGS ||--|{ BOOKING_SERVICES : "snapshots selected services"
    SERVICES o|--o{ BOOKING_SERVICES : "optional current catalog link"
    BOOKINGS ||--o{ PAYMENTS : "has transactions"
    CUSTOMERS ||--o{ PAYMENTS : "payment customer; must match booking"
    USERS ||--o{ PAYMENTS : "records payment"
    USERS ||--o{ NOTIFICATIONS : "receives"
    BOOKINGS o|--o{ NOTIFICATIONS : "optional reference"
    APPOINTMENTS o|--o{ NOTIFICATIONS : "optional reference"
    PAYMENTS o|--o{ NOTIFICATIONS : "optional reference"
    USERS ||--o{ API_TOKENS : "owns hashed tokens"

    USERS {
        bigint id PK
        varchar email UK
        varchar username UK
        varchar password_hash
        enum role
        varchar full_name
        tinyint is_active
    }
    CUSTOMERS {
        bigint customer_id PK
        bigint user_id FK_UK
        varchar full_name
        varchar phone
        varchar address
    }
    PACKAGES {
        bigint package_id PK
        varchar name UK
        decimal price
        tinyint is_active
    }
    SERVICES {
        bigint service_id PK
        varchar name UK
        varchar category
        decimal price
        tinyint is_active
        tinyint is_customer_selectable
    }
    PACKAGE_SERVICES {
        bigint package_id PK_FK
        bigint service_id PK_FK
        int quantity
        varchar inclusion_details
    }
    BOOKINGS {
        bigint booking_id PK
        bigint customer_id FK
        bigint package_id FK_NULL
        varchar package_name_snapshot
        decimal package_price_snapshot
        enum service_selection_mode
        varchar event_name
        enum event_type
        date event_date
        decimal total_amount
        enum status
        enum payment_status
        date payment_due_date
    }
    BOOKING_SERVICES {
        bigint booking_service_id PK
        bigint booking_id FK
        bigint service_id FK_NULL
        varchar service_name_snapshot
        int quantity
        decimal price_at_booking
        tinyint is_package_inclusion
    }
    PAYMENTS {
        bigint payment_id PK
        bigint booking_id FK
        bigint customer_id FK
        decimal amount
        enum payment_method
        datetime payment_date
        enum payment_status
        bigint recorded_by FK
    }
    APPOINTMENTS {
        bigint appointment_id PK
        bigint customer_id FK
        varchar reference_number UK
        enum appointment_purpose
        date appointment_date
        time appointment_time
        enum appointment_type
        enum status
    }
    NOTIFICATIONS {
        bigint notification_id PK
        bigint recipient_user_id FK
        bigint booking_id FK_NULL
        bigint appointment_id FK_NULL
        bigint payment_id FK_NULL
        varchar notification_type
        tinyint is_read
    }
    API_TOKENS {
        bigint token_id PK
        bigint user_id FK
        char token_hash UK
        datetime expires_at
        datetime revoked_at
    }
```

`PAYMENTS` uses the composite foreign key `(booking_id, customer_id) -> BOOKINGS(booking_id, customer_id)`, ensuring the payment's customer is the booking's customer. `BOOKING_SERVICES.service_id` and `BOOKINGS.package_id` are nullable historical catalog links; snapshots remain after catalog removal.

