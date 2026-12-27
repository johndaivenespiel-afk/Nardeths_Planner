<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

require_method('POST');
require_user('admin');
require_csrf();

$data = request_data();
$paymentId = positive_int($data['payment_id'] ?? null);
$bookingId = positive_int($data['booking_id'] ?? null);
$rawAmount = $data['amount'] ?? null;
$amount = is_numeric($rawAmount) ? (float) $rawAmount : false;
$method = $data['payment_method'] ?? '';
$status = $data['payment_status'] ?? 'completed';
$reference = trim((string) ($data['reference_note'] ?? ''));

$allowedMethods = ['cash', 'gcash'];
$allowedStatuses = ['completed', 'refunded'];

if (
    !$paymentId
    || !$bookingId
    || $amount === false
    || $amount <= 0
    || !in_array($method, $allowedMethods, true)
    || !in_array($status, $allowedStatuses, true)
    || strlen($reference) > 255
) {
    json_response(['error' => 'Enter valid payment details and choose a booking.'], 422);
}

try {
    $pdo = db();
    $pdo->beginTransaction();

    $statement = $pdo->prepare('SELECT booking_id FROM payments WHERE payment_id=? FOR UPDATE');
    $statement->execute([$paymentId]);
    $oldBookingId = $statement->fetchColumn();
    if ($oldBookingId === false) {
        $pdo->rollBack();
        json_response(['error' => 'Payment not found.'], 404);
    }
    $oldBookingId = (int) $oldBookingId;

    $bookingIds = array_values(array_unique([$oldBookingId, $bookingId]));
    sort($bookingIds, SORT_NUMERIC);
    $placeholders = implode(',', array_fill(0, count($bookingIds), '?'));
    $statement = $pdo->prepare(
        "SELECT booking_id,customer_id,total_amount,is_sample FROM bookings
         WHERE booking_id IN ($placeholders) ORDER BY booking_id FOR UPDATE"
    );
    $statement->execute($bookingIds);
    $lockedBookings = [];
    foreach ($statement->fetchAll() as $booking) {
        $lockedBookings[(int) $booking['booking_id']] = $booking;
    }

    if (!isset($lockedBookings[$oldBookingId])) {
        $pdo->rollBack();
        json_response(['error' => 'The payment’s current booking was not found.'], 404);
    }
    if (!isset($lockedBookings[$bookingId])) {
        $pdo->rollBack();
        json_response(['error' => 'The selected booking was not found.'], 404);
    }
    if ((int) $lockedBookings[$oldBookingId]['is_sample'] === 1 || (int) $lockedBookings[$bookingId]['is_sample'] === 1) {
        $pdo->rollBack();
        json_response(['error' => 'Payments cannot be moved to or from sample bookings.'], 422);
    }

    $statement = $pdo->prepare(
        "SELECT COALESCE(SUM(amount),0) FROM payments
         WHERE booking_id=? AND payment_id<>? AND payment_status='completed'"
    );
    $statement->execute([$bookingId, $paymentId]);
    $otherPaid = (float) $statement->fetchColumn();
    $targetTotal = (float) $lockedBookings[$bookingId]['total_amount'];

    if ($status === 'completed' && $amount + $otherPaid > $targetTotal + 0.001) {
        $pdo->rollBack();
        json_response(['error' => 'This payment would exceed the selected booking’s remaining balance.'], 422);
    }

    $pdo->prepare(
        'UPDATE payments SET booking_id=?,customer_id=?,amount=?,payment_method=?,payment_status=?,reference_note=? WHERE payment_id=?'
    )->execute([
        $bookingId,
        $lockedBookings[$bookingId]['customer_id'],
        $amount,
        $method,
        $status,
        $reference ?: null,
        $paymentId,
    ]);

    $sumStatement = $pdo->prepare(
        "SELECT COALESCE(SUM(amount),0) FROM payments WHERE booking_id=? AND payment_status='completed'"
    );
    $updateBooking = $pdo->prepare('UPDATE bookings SET payment_status=? WHERE booking_id=?');
    foreach ($bookingIds as $affectedBookingId) {
        $sumStatement->execute([$affectedBookingId]);
        $paid = (float) $sumStatement->fetchColumn();
        $total = (float) $lockedBookings[$affectedBookingId]['total_amount'];
        $paymentStatus = $paid <= 0
            ? 'unpaid'
            : ($paid + 0.001 >= $total ? 'paid' : 'partial');
        $updateBooking->execute([$paymentStatus, $affectedBookingId]);
    }

    $pdo->commit();
    json_response([
        'ok' => true,
        'payment' => [
            'payment_id' => $paymentId,
            'booking_id' => $bookingId,
            'amount' => $amount,
            'payment_method' => $method,
            'payment_status' => $status,
            'reference_note' => $reference ?: null,
        ],
    ]);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($error->getMessage());
    json_response(['error' => 'Payment could not be updated.'], 500);
}
