<?php

include 'config.php';
include 'mobile_api_common.php';


/*
|--------------------------------------------------------------------------
| Read request data
|--------------------------------------------------------------------------
| The mobile app must send:
|
| {
|     "user_id": 1
| }
|--------------------------------------------------------------------------
*/

$data = mobile_data();

$userId = (int) ($data['user_id'] ?? 0);


/*
|--------------------------------------------------------------------------
| Validate the logged-in user
|--------------------------------------------------------------------------
*/

if ($userId <= 0) {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'A valid user ID is required.'
        ],
        422
    );
}

$user = mobile_user($conn, $userId);


/*
|--------------------------------------------------------------------------
| Optional result limit
|--------------------------------------------------------------------------
| The app may send:
|
| {
|     "user_id": 1,
|     "limit": 50
| }
|--------------------------------------------------------------------------
*/

$limit = (int) ($data['limit'] ?? 50);

if ($limit < 1) {
    $limit = 50;
}

if ($limit > 100) {
    $limit = 100;
}


/*
|--------------------------------------------------------------------------
| Get notifications belonging to this user
|--------------------------------------------------------------------------
*/

$notificationStatement = $conn->prepare(
    "
    SELECT
        n.notification_id,
        n.instrument_id,
        n.department_id,
        n.recipient_user_id,
        n.request_type,
        n.request_id,
        n.message,
        n.notification_status,
        n.sent_at,
        pr.center_id AS phcc_center_id,
        pr.clinic_number
    FROM notifications n
    LEFT JOIN phcc_requests pr
        ON n.request_type = 'phcc'
       AND n.request_id = pr.request_id
    WHERE n.recipient_user_id = ?
    ORDER BY n.sent_at DESC, n.notification_id DESC
    LIMIT ?
    "
);

if (!$notificationStatement) {
    mobile_json(
        [
            'status' => 'error',
            'message' =>
                'Could not prepare notifications query: ' .
                $conn->error
        ],
        500
    );
}

$notificationStatement->bind_param(
    'ii',
    $userId,
    $limit
);

if (!$notificationStatement->execute()) {
    mobile_json(
        [
            'status' => 'error',
            'message' =>
                'Could not load notifications: ' .
                $notificationStatement->error
        ],
        500
    );
}

$result = $notificationStatement->get_result();

$notifications = [];

while ($row = $result->fetch_assoc()) {
    $notifications[] = [
        'notification_id' =>
            (int) $row['notification_id'],

        'instrument_id' =>
            $row['instrument_id'] !== null
                ? (int) $row['instrument_id']
                : null,

        'department_id' =>
            $row['department_id'] !== null
                ? (int) $row['department_id']
                : null,

        'recipient_user_id' =>
            $row['recipient_user_id'] !== null
                ? (int) $row['recipient_user_id']
                : null,

        'request_type' =>
            $row['request_type'],

        'request_id' =>
            $row['request_id'] !== null
                ? (int) $row['request_id']
                : null,

        'phcc_center_id' =>
            $row['phcc_center_id'] !== null ? (int) $row['phcc_center_id'] : null,

        'clinic_number' =>
            $row['clinic_number'] !== null ? (string) $row['clinic_number'] : null,

        'message' =>
            (string) $row['message'],

        'notification_status' =>
            (string) $row['notification_status'],

        'is_read' =>
            strtolower(
                (string) $row['notification_status']
            ) === 'read',

        'sent_at' =>
            $row['sent_at']
    ];
}


/*
|--------------------------------------------------------------------------
| Count unread notifications
|--------------------------------------------------------------------------
*/

$unreadStatus = 'unread';

$unreadStatement = $conn->prepare(
    "
    SELECT COUNT(*) AS unread_count
    FROM notifications
    WHERE recipient_user_id = ?
      AND notification_status = ?
    "
);

if (!$unreadStatement) {
    mobile_json(
        [
            'status' => 'error',
            'message' =>
                'Could not prepare unread count query: ' .
                $conn->error
        ],
        500
    );
}

$unreadStatement->bind_param(
    'is',
    $userId,
    $unreadStatus
);

if (!$unreadStatement->execute()) {
    mobile_json(
        [
            'status' => 'error',
            'message' =>
                'Could not count unread notifications: ' .
                $unreadStatement->error
        ],
        500
    );
}

$unreadResult = $unreadStatement
    ->get_result()
    ->fetch_assoc();

$unreadCount = (int) (
    $unreadResult['unread_count'] ?? 0
);


/*
|--------------------------------------------------------------------------
| Return notifications to the mobile app
|--------------------------------------------------------------------------
*/

mobile_json([
    'status' => 'success',

    'user' => [
        'user_id' => $userId,
        'full_name' => $user['full_name'],
        'role_id' => (int) $user['role_id']
    ],

    'unread_count' => $unreadCount,

    'notification_count' =>
        count($notifications),

    'notifications' =>
        $notifications
]);