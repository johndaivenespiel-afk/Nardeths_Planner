<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/config/database.php';

$pdo = db();
$sampleCounts = [
    'users' => 'SELECT COUNT(*) FROM users WHERE is_sample=1',
    'services' => 'SELECT COUNT(*) FROM services WHERE is_sample=1',
    'bookings' => 'SELECT COUNT(*) FROM bookings WHERE is_sample=1',
    'appointments' => 'SELECT COUNT(*) FROM appointments WHERE is_sample=1',
    'notifications' => 'SELECT COUNT(*) FROM notifications WHERE is_sample=1',
];

try {
    foreach ($sampleCounts as $table => $query) {
        if ((int) $pdo->query($query)->fetchColumn() !== 0) {
            throw new RuntimeException("Sample records already exist in {$table}; refusing to seed duplicates.");
        }
    }

    $adminId = $pdo->query(
        "SELECT id FROM users WHERE role='admin' AND is_active=1 AND is_sample=0 ORDER BY id LIMIT 1"
    )->fetchColumn();
    if (!$adminId) {
        throw new RuntimeException('Create an active administrator before seeding sample notifications.');
    }

    $packageStatement = $pdo->prepare(
        'SELECT package_id,name,price FROM packages WHERE name=? LIMIT 1'
    );
    $packages = [];
    foreach (['Basic Package', 'Standard Package', 'Premium Package'] as $name) {
        $packageStatement->execute([$name]);
        $package = $packageStatement->fetch();
        if (!$package) {
            throw new RuntimeException("Required package '{$name}' was not found.");
        }
        $packages[] = $package;
    }

    $token = bin2hex(random_bytes(4));
    $customers = [
        ['Avery Santos', 'avery', '09170000001', '18 Example Lane, Manila'],
        ['Jordan Reyes', 'jordan', '09170000002', '27 Sample Street, Quezon City'],
        ['Casey Lim', 'casey', '09170000003', '42 Fiction Avenue, Pasig'],
        ['Morgan Cruz', 'morgan', '09170000004', '9 Demo Road, Makati'],
        ['Riley Navarro', 'riley', '09170000005', '61 Practice Drive, Taguig'],
    ];
    $statuses = ['pending', 'approved', 'declined', 'completed', 'cancelled'];
    // Overdue is derived from an unpaid balance and a past due date, not stored as a payment status.
    $paymentStatuses = ['unpaid', 'unpaid', 'unpaid', 'unpaid', 'unpaid'];
    $services = [];
    $userInsert = $pdo->prepare(
        'INSERT INTO users (email,username,password_hash,role,is_active,is_sample) VALUES (?,?,?,\'customer\',0,1)'
    );
    $customerInsert = $pdo->prepare(
        'INSERT INTO customers (user_id,full_name,phone,address) VALUES (?,?,?,?)'
    );
    $serviceInsert = $pdo->prepare(
        'INSERT INTO services (name,description,category,price,is_active,is_sample) VALUES (?,?,\'Sample\',0,0,1)'
    );
    $packageServiceInsert = $pdo->prepare(
        'INSERT INTO package_services (package_id,service_id,quantity,inclusion_details) VALUES (?,?,1,?)'
    );
    $bookingInsert = $pdo->prepare(
        'INSERT INTO bookings (customer_id,package_id,package_name_snapshot,package_price_snapshot,service_selection_mode,event_name,event_type,event_date,event_location,guest_count,total_amount,status,is_sample,payment_status,payment_due_date,special_requests) VALUES (?,?,?,?,?, ?,\'wedding\',?,?,?,?,?,1,?,?,?)'
    );
    $bookingServiceInsert = $pdo->prepare(
        'INSERT INTO booking_services (booking_id,service_id,service_name_snapshot,description_snapshot,quantity,inclusion_details_snapshot,is_package_inclusion,price_at_booking) VALUES (?,?,?, ?,1,?,1,0)'
    );
    $appointmentInsert = $pdo->prepare(
        "INSERT INTO appointments (customer_id,reference_number,appointment_purpose,contact_number,appointment_date,appointment_time,appointment_type,event_type,estimated_guests,customer_message,status,is_sample) VALUES (?,?,?,?,?,?,?, 'other',?,?,?,1)"
    );
    $notificationInsert = $pdo->prepare(
        'INSERT INTO notifications (recipient_user_id,appointment_id,title,message,notification_type,is_sample) VALUES (?, ?, ?, ?, ?, 1)'
    );

    $pdo->beginTransaction();
    foreach ($customers as $index => [$name, $username, $phone, $address]) {
        $number = $index + 1;
        $email = "sample-{$token}-{$number}@example.invalid";
        $userInsert->execute([
            $email,
            "sample_{$token}_{$username}",
            password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
        ]);
        $userId = (int) $pdo->lastInsertId();
        $customerInsert->execute([$userId, $name, $phone, $address]);
        $customerId = (int) $pdo->lastInsertId();

        $serviceName = "Sample Service {$token}-{$number}";
        $serviceInsert->execute([
            $serviceName,
            'Fictional inactive service for database testing; not a current offer.',
        ]);
        $serviceId = (int) $pdo->lastInsertId();
        $services[] = ['id' => $serviceId, 'name' => $serviceName];
        $package = $packages[$index % count($packages)];
        $packageServiceInsert->execute([
            (int) $package['package_id'],
            $serviceId,
            'Sample-only package link; inactive.',
        ]);

        $eventDate = (new DateTimeImmutable('today'))->modify('+' . (30 + $index) . ' days');
        $amount = (float) $package['price'];
        $dueDate = $index === 2
            ? (new DateTimeImmutable('yesterday'))->format('Y-m-d')
            : $eventDate->modify('-7 days')->format('Y-m-d');
        $bookingInsert->execute([
            $customerId,
            (int) $package['package_id'],
            $package['name'],
            $amount,
            'package_offer',
            "Sample Event {$token}-{$number}",
            $eventDate->format('Y-m-d'),
            "Sample Venue {$number}, Manila",
            40 + ($index * 10),
            $amount,
            $statuses[$index],
            $paymentStatuses[$index],
            $dueDate,
            'Fictional sample booking. No real transaction or payment.',
        ]);
        $bookingId = (int) $pdo->lastInsertId();
        $bookingServiceInsert->execute([
            $bookingId,
            $serviceId,
            $serviceName,
            'Fictional sample service; no charge.',
            'Sample package inclusion.',
        ]);

        $reference = 'SMP-' . strtoupper($token) . '-' . str_pad((string) $number, 2, '0', STR_PAD_LEFT);
        $appointmentDate = $eventDate->modify('-14 days');
        $appointmentInsert->execute([
            $customerId,
            $reference,
            ['wedding_consultation', 'catering_inquiry', 'decoration_consultation', 'package_inquiry', 'event_planning'][$index],
            $phone,
            $appointmentDate->format('Y-m-d'),
            '10:00:00',
            $index % 2 === 0 ? 'in_person' : 'online',
            40 + ($index * 10),
            'Fictional appointment sample; not a real customer request.',
            ['pending', 'approved', 'declined', 'completed', 'cancelled'][$index],
        ]);
        $appointmentId = (int) $pdo->lastInsertId();

        $notificationInsert->execute([
            (int) $adminId,
            $appointmentId,
            'Sample appointment notification',
            "Sample data only: {$reference}. No customer action is required.",
            'appointment_submitted',
        ]);
    }

    $expectedCounts = [
        'users' => 'SELECT COUNT(*) FROM users WHERE is_sample=1',
        'customers' => 'SELECT COUNT(*) FROM customers c JOIN users u ON u.id=c.user_id WHERE u.is_sample=1',
        'services' => 'SELECT COUNT(*) FROM services WHERE is_sample=1',
        'package_services' => 'SELECT COUNT(*) FROM package_services ps JOIN services s ON s.service_id=ps.service_id WHERE s.is_sample=1',
        'bookings' => 'SELECT COUNT(*) FROM bookings WHERE is_sample=1',
        'booking_services' => 'SELECT COUNT(*) FROM booking_services bs JOIN bookings b ON b.booking_id=bs.booking_id WHERE b.is_sample=1',
        'appointments' => 'SELECT COUNT(*) FROM appointments WHERE is_sample=1',
        'notifications' => 'SELECT COUNT(*) FROM notifications WHERE is_sample=1',
    ];
    foreach ($expectedCounts as $table => $query) {
        if ((int) $pdo->query($query)->fetchColumn() !== 5) {
            throw new RuntimeException("Seeding did not create exactly five sample rows for {$table}.");
        }
    }
    $pdo->commit();
    fwrite(STDOUT, "Inserted five clearly marked sample records in each of eight approved tables. No payments were created.\n");
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
