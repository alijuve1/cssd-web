<?php

require_once __DIR__ . "/send_expo_push_notification.php";

/**
 * Save one notification in MySQL for one exact user.
 */
function createUserNotification(
    mysqli $conn,
    int $recipientUserId,
    string $requestType,
    int $requestId,
    string $message,
    ?int $instrumentId = null,
    ?int $departmentId = null
): int {
    if ($recipientUserId <= 0) {
        return 0;
    }

    $statement = $conn->prepare(
        "
        INSERT INTO notifications
        (
            instrument_id,
            department_id,
            recipient_user_id,
            request_type,
            request_id,
            message,
            notification_status,
            sent_at
        )
        VALUES
        (
            ?, ?, ?, ?, ?, ?, 'unread', NOW()
        )
        "
    );

    if (!$statement) {
        throw new Exception("Could not prepare notification: " . $conn->error);
    }

    $statement->bind_param(
        "iiisis",
        $instrumentId,
        $departmentId,
        $recipientUserId,
        $requestType,
        $requestId,
        $message
    );

    if (!$statement->execute()) {
        throw new Exception("Could not save notification: " . $statement->error);
    }

    $notificationId = (int) $conn->insert_id;
    $statement->close();

    return $notificationId;
}

/**
 * Send a phone push to one exact user.
 * The $data array is included in the Expo payload so tapping the push can
 * open the exact hospital or PHCC request.
 */
function pushUserNotification(
    int $recipientUserId,
    string $title,
    string $body,
    array $data = []
): bool {
    if ($recipientUserId <= 0) {
        return false;
    }

    try {
        $response = sendExpoPushNotification(
            $recipientUserId,
            $title,
            $body,
            $data
        );

        if ($response === false) {
            error_log("No active Expo token for user ID " . $recipientUserId);
            return false;
        }

        error_log(
            "Expo push response for user ID " .
            $recipientUserId .
            ": " .
            $response
        );

        return true;
    } catch (Throwable $exception) {
        error_log(
            "Push notification error for user ID " .
            $recipientUserId .
            ": " .
            $exception->getMessage()
        );

        return false;
    }
}

/**
 * Return all active Admin and CSSD user IDs.
 */
function getActiveAdminAndCssdUserIds(mysqli $conn): array
{
    $result = $conn->query(
        "
        SELECT user_id
        FROM users
        WHERE role_id IN (1, 2)
          AND LOWER(account_status) = 'active'
        "
    );

    if (!$result) {
        throw new Exception("Could not load Admin/CSSD users: " . $conn->error);
    }

    $userIds = [];

    while ($row = $result->fetch_assoc()) {
        $userIds[] = (int) $row["user_id"];
    }

    return $userIds;
}

/**
 * Save the same notification for every active Admin and CSSD user.
 * Returns their user IDs so pushes can be sent after COMMIT.
 */
function createAdminAndCssdNotifications(
    mysqli $conn,
    string $requestType,
    int $requestId,
    string $message,
    ?int $instrumentId = null,
    ?int $departmentId = null
): array {
    $recipientIds = getActiveAdminAndCssdUserIds($conn);

    foreach ($recipientIds as $recipientId) {
        createUserNotification(
            $conn,
            $recipientId,
            $requestType,
            $requestId,
            $message,
            $instrumentId,
            $departmentId
        );
    }

    return $recipientIds;
}

/**
 * Push the same message to several users after the transaction commits.
 */
function pushNotificationToUsers(
    array $recipientIds,
    string $title,
    string $body,
    array $data = []
): void {
    foreach (array_unique($recipientIds) as $recipientId) {
        pushUserNotification(
            (int) $recipientId,
            $title,
            $body,
            $data
        );
    }
}