<?php

include 'config.php';
include 'mobile_api_common.php';

$data = mobile_data();

$userId = (int) ($data['user_id'] ?? 0);
$notificationId = (int) ($data['notification_id'] ?? 0);

if ($userId <= 0 || $notificationId <= 0) {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'A valid user ID and notification ID are required.'
        ],
        422
    );
}

// Confirms that the supplied user exists.
mobile_user($conn, $userId);

$statement = $conn->prepare(
    "
    UPDATE notifications
    SET notification_status = 'read'
    WHERE notification_id = ?
      AND recipient_user_id = ?
    LIMIT 1
    "
);

if (!$statement) {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'Could not prepare notification update: ' . $conn->error
        ],
        500
    );
}

$statement->bind_param('ii', $notificationId, $userId);

if (!$statement->execute()) {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'Could not mark notification as read: ' . $statement->error
        ],
        500
    );
}

$updated = $statement->affected_rows > 0;
$statement->close();

mobile_json([
    'status' => 'success',
    'message' => $updated
        ? 'Notification marked as read.'
        : 'Notification was already read or was not found.',
    'notification_id' => $notificationId,
    'is_read' => true
]);