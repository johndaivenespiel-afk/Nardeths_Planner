<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';

require_method('POST');
$user = require_user('customer');
require_csrf();

$data = request_data();
$guestCount = positive_int($data['guest_count'] ?? null);
$eventName = trim((string) ($data['event_name'] ?? ''));
$eventType = trim((string) ($data['event_type'] ?? ''));
$isWeddingReception = $eventType === 'wedding';
$packageId = $isWeddingReception ? positive_int($data['package_id'] ?? null) : null;
$selectionMode = $isWeddingReception && $packageId
    ? (string) ($data['service_selection_mode'] ?? '')
    : 'custom';
$otherEventType = trim((string) ($data['other_event_type'] ?? ''));
$eventDate = (string) ($data['event_date'] ?? '');
$location = trim((string) ($data['event_location'] ?? ''));
$submittedServices = $data['service_ids'] ?? [];

if (!is_array($submittedServices)) {
    json_response(['error' => 'Invalid service selection.'], 422);
}
$serviceIds = array_values(array_unique(array_filter(array_map('positive_int', $submittedServices))));
$eventDateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $eventDate);

if (!in_array($eventType, ['birthday', 'debut', 'wedding', 'fiesta', 'others'], true)) {
    json_response(['error' => 'Choose an event type.'], 422);
}
if ($isWeddingReception && $packageId && !in_array($selectionMode, ['custom', 'package_offer'], true)) {
    json_response(['error' => 'Choose how you want to select wedding services.'], 422);
}
if ($selectionMode === 'package_offer' && $serviceIds) {
    json_response(['error' => 'Package offer selections cannot include custom services.'], 422);
}
if ($selectionMode !== 'package_offer' && !$serviceIds) {
    json_response(['error' => 'Select at least one service for your event.'], 422);
}
if ($eventType === 'others' && ($otherEventType === '' || mb_strlen($otherEventType) > 80)) {
    json_response(['error' => 'Specify your event using no more than 80 characters.'], 422);
}
if (
    !$guestCount
    || $guestCount > 500
    || strlen($eventName) < 2
    || strlen($eventName) > 160
    || strlen($location) < 2
    || strlen($location) > 255
    || !$eventDateObject
    || $eventDateObject->format('Y-m-d') !== $eventDate
    || $eventDate < date('Y-m-d')
) {
    json_response(['error' => 'Please provide valid event, date, venue, and guest details.'], 422);
}

try {
    $pdo = db();
    $pdo->beginTransaction();

    $packageName = 'No Package Required';
    $packagePrice = 0.0;
    $amount = 0.0;
    $services = [];
    $packageInclusions = [];

    if ($isWeddingReception && $packageId) {
        $statement = $pdo->prepare('SELECT package_id, name, price FROM packages WHERE package_id = ? AND is_active = 1 FOR UPDATE');
        $statement->execute([$packageId]);
        $package = $statement->fetch();
        if (!$package) {
            $pdo->rollBack();
            json_response(['error' => 'Please choose an available wedding package.'], 422);
        }

        $packageTier = strtolower(trim((string) preg_replace('/\s+package$/i', '', $package['name'])));
        if (!in_array($packageTier, ['basic', 'standard', 'premium'], true)) {
            $pdo->rollBack();
            json_response(['error' => 'Choose a Basic, Standard, or Premium wedding package.'], 422);
        }

        $packageName = (string) $package['name'];
        $packagePrice = (float) $package['price'];
        $amount = $selectionMode === 'package_offer' ? $packagePrice : 0.0;

        if ($selectionMode === 'package_offer') {
            $statement = $pdo->prepare(
                'SELECT s.service_id, s.name, s.description, ps.quantity, ps.inclusion_details
                 FROM package_services ps
                 JOIN services s ON s.service_id = ps.service_id
                 WHERE ps.package_id = ? AND s.is_active = 1 AND s.is_sample = 0
                 ORDER BY s.category, s.name'
            );
            $statement->execute([$packageId]);
            $packageInclusions = $statement->fetchAll();
            if (!$packageInclusions) {
                $pdo->rollBack();
                json_response(['error' => 'This package has no available included services. Choose your own services instead.'], 422);
            }
        }
    }

    if ($selectionMode !== 'package_offer') {
        $marks = implode(',', array_fill(0, count($serviceIds), '?'));
        $statement = $pdo->prepare(
            "SELECT service_id, name, description, price
             FROM services
             WHERE is_active = 1 AND is_customer_selectable = 1 AND is_sample = 0
               AND service_id IN ($marks)"
        );
        $statement->execute($serviceIds);
        $services = $statement->fetchAll();
        if (count($services) !== count($serviceIds)) {
            $pdo->rollBack();
            json_response(['error' => 'One or more selected services are unavailable.'], 422);
        }
        foreach ($services as $service) {
            $amount += (float) $service['price'];
        }
    }

    $requests = trim((string) ($data['special_requests'] ?? ''));
    if ($eventType === 'others') {
        $requests .= ($requests ? "\n" : '') . 'Other event type: ' . $otherEventType;
    }

    $statement = $pdo->prepare(
        'INSERT INTO bookings
         (customer_id, package_id, package_name_snapshot, package_price_snapshot, service_selection_mode,
          event_name, event_type, event_date, event_location, guest_count, needs_early_setup,
          total_amount, special_requests)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([
        $user['customer_id'],
        $packageId,
        $packageName,
        $packagePrice,
        $selectionMode,
        $eventName,
        $eventType,
        $eventDate,
        $location,
        $guestCount,
        !empty($data['needs_setup']) ? 1 : 0,
        $amount,
        $requests ?: null,
    ]);
    $bookingId = (int) $pdo->lastInsertId();

    $phone = trim((string) ($data['phone'] ?? ''));
    if ($phone !== '') {
        $pdo->prepare('UPDATE customers SET phone = ? WHERE customer_id = ?')
            ->execute([$phone, $user['customer_id']]);
    }

    if ($selectionMode === 'package_offer') {
        $statement = $pdo->prepare(
            'INSERT INTO booking_services
             (booking_id, service_id, service_name_snapshot, description_snapshot, quantity,
              inclusion_details_snapshot, is_package_inclusion, price_at_booking)
             VALUES (?, ?, ?, ?, ?, ?, 1, 0)'
        );
        foreach ($packageInclusions as $service) {
            $statement->execute([
                $bookingId,
                $service['service_id'],
                $service['name'],
                $service['description'],
                $service['quantity'],
                $service['inclusion_details'],
            ]);
        }
    } else {
        $statement = $pdo->prepare(
            'INSERT INTO booking_services
             (booking_id, service_id, service_name_snapshot, description_snapshot, quantity,
              price_at_booking, is_package_inclusion)
             VALUES (?, ?, ?, ?, 1, ?, 0)'
        );
        foreach ($services as $service) {
            $statement->execute([
                $bookingId,
                $service['service_id'],
                $service['name'],
                $service['description'],
                $service['price'],
            ]);
        }
    }

    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1")
        ->fetchAll(PDO::FETCH_COLUMN);
    $notice = $pdo->prepare(
        "INSERT INTO notifications (recipient_user_id, booking_id, title, message, notification_type)
         VALUES (?, ?, 'New booking submitted', ?, 'booking_submitted')"
    );
    foreach ($admins as $adminId) {
        $notice->execute([(int) $adminId, $bookingId, 'A customer submitted booking #' . $bookingId . ' for ' . $eventName . '.']);
    }

    $pdo->commit();
    json_response(['ok' => true, 'booking_id' => $bookingId, 'total_amount' => $amount, 'status' => 'pending'], 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    json_response(['error' => 'Booking could not be saved. Please try again.'], 500);
}
