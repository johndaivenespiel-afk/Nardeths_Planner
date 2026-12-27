<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
$user = require_user();
$requestedId = null;
if (array_key_exists('id', $_GET)) {
    $requestedId = positive_int($_GET['id']);
    if (!$requestedId) json_response(['error' => 'Provide a valid booking ID.'], 422);
}
$sql = "SELECT b.booking_id, b.customer_id, c.full_name AS customer_name, u.email, c.phone, b.event_name, b.event_type, CASE WHEN b.event_type='others' AND LOCATE('Other event type: ', b.special_requests)>0 THEN CONCAT('Other: ', SUBSTRING_INDEX(SUBSTRING_INDEX(b.special_requests, 'Other event type: ', -1), CHAR(10), 1)) ELSE NULL END AS other_event_type, b.special_requests, b.event_date, b.event_location, b.guest_count, b.total_amount, b.status, b.is_sample, b.decline_reason, b.created_at, b.payment_status, b.payment_due_date, CASE WHEN b.event_type='wedding' THEN b.package_name_snapshot ELSE 'No Package Required' END AS package_name, COALESCE((SELECT GROUP_CONCAT(CONCAT(bs.service_name_snapshot, IF(bs.quantity>1,CONCAT(' ×',bs.quantity),''), IFNULL(CONCAT(' — ',bs.inclusion_details_snapshot),'')) ORDER BY bs.is_package_inclusion DESC,bs.service_name_snapshot SEPARATOR '||') FROM booking_services bs WHERE bs.booking_id=b.booking_id),'') AS services_csv, COALESCE((SELECT SUM(pay.amount) FROM payments pay WHERE pay.booking_id=b.booking_id AND pay.payment_status='completed'),0) AS amount_paid FROM bookings b JOIN customers c ON c.customer_id=b.customer_id JOIN users u ON u.id=c.user_id LEFT JOIN packages p ON p.package_id=b.package_id";
if ($user['role'] === 'admin') {
    if ($requestedId) {
        $stmt = db()->prepare($sql . ' WHERE b.booking_id=? ORDER BY b.created_at DESC');
        $stmt->execute([$requestedId]);
        $rows = $stmt->fetchAll();
    } else {
        $rows = db()->query($sql . ' ORDER BY b.created_at DESC')->fetchAll();
    }
} else {
    $where = ' WHERE b.customer_id=? AND b.is_sample=0';
    $params = [(int) $user['customer_id']];
    if ($requestedId) {
        $where .= ' AND b.booking_id=?';
        $params[] = $requestedId;
    }
    $stmt = db()->prepare($sql . $where . ' ORDER BY b.created_at DESC');
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
}
if ($requestedId && !$rows) json_response(['error' => 'Booking was not found.'], 404);
if ($rows) {
    $bookingIds = array_map('intval', array_column($rows, 'booking_id'));
    $placeholders = implode(',', array_fill(0, count($bookingIds), '?'));
    $serviceStatement = db()->prepare(
        "SELECT bs.booking_id,COALESCE(NULLIF(s.category,''),'Other') AS service_category,
                bs.service_name_snapshot,bs.quantity,bs.inclusion_details_snapshot,bs.is_package_inclusion
         FROM booking_services bs
         LEFT JOIN services s ON s.service_id=bs.service_id
         WHERE bs.booking_id IN ($placeholders)
         ORDER BY service_category,bs.is_package_inclusion DESC,bs.service_name_snapshot"
    );
    $serviceStatement->execute($bookingIds);
    $groupedServices = [];
    foreach ($serviceStatement->fetchAll() as $service) {
        $bookingId = (int)$service['booking_id'];
        $category = (string)$service['service_category'];
        $groupedServices[$bookingId][$category][] = [
            'name' => $service['service_name_snapshot'],
            'quantity' => (int)$service['quantity'],
            'inclusion_details' => $service['inclusion_details_snapshot'],
            'is_package_inclusion' => (int)$service['is_package_inclusion'],
        ];
    }
    foreach ($rows as &$booking) {
        $booking['service_groups'] = [];
        foreach ($groupedServices[(int)$booking['booking_id']] ?? [] as $category => $items) {
            $booking['service_groups'][] = [
                'category' => (string)$category,
                'items' => $items,
            ];
        }
    }
    unset($booking);
}
if ($requestedId) json_response(['booking' => $rows[0]]);
json_response(['bookings' => $rows]);
