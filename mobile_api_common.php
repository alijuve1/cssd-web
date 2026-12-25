<?php

function mobile_json(array $payload, int $code = 200): never
{
    http_response_code($code);

    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('ngrok-skip-browser-warning: 69420');

    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit();
}


function mobile_data(): array
{
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        mobile_json([
            'status' => 'success'
        ]);
    }

    $data = json_decode(
        file_get_contents('php://input') ?: '',
        true
    );

    return is_array($data)
        ? $data
        : $_POST;
}


function mobile_user(mysqli $conn, int $userId): array
{
    $stmt = $conn->prepare(
        "
        SELECT
            u.user_id,
            u.full_name,
            u.username,
            u.role_id,
            u.department_id,
            u.account_status,
            r.role_name,
            d.department_name
        FROM users u
        JOIN roles r
            ON u.role_id = r.role_id
        LEFT JOIN departments d
            ON u.department_id = d.department_id
        WHERE u.user_id = ?
        LIMIT 1
        "
    );

    if (!$stmt) {
        mobile_json(
            [
                'status' => 'error',
                'message' => 'Could not prepare user lookup.'
            ],
            500
        );
    }

    $stmt->bind_param('i', $userId);
    $stmt->execute();

    $user = $stmt
        ->get_result()
        ->fetch_assoc();

    if (
        !$user ||
        strtolower((string) $user['account_status']) !== 'active'
    ) {
        mobile_json(
            [
                'status' => 'error',
                'message' => 'Invalid or inactive user.'
            ],
            401
        );
    }

    $user['user_id'] = (int) $user['user_id'];
    $user['role_id'] = (int) $user['role_id'];
    $user['department_id'] =
        (int) ($user['department_id'] ?? 0);

    return $user;
}


function mobile_phcc_department_id(mysqli $conn): int
{
    $result = $conn->query(
        "
        SELECT department_id
        FROM departments
        WHERE department_name = 'PHCC'
        LIMIT 1
        "
    );

    $row = $result
        ? $result->fetch_assoc()
        : null;

    return (int) ($row['department_id'] ?? 0);
}


function mobile_can_process(array $user): bool
{
    return in_array(
        (int) $user['role_id'],
        [1, 2],
        true
    );
}


function mobile_is_phcc(
    mysqli $conn,
    array $user
): bool {
    return (
        (int) $user['role_id'] === 3 &&
        (int) $user['department_id'] ===
        mobile_phcc_department_id($conn)
    );
}


function mobile_next_status(string $status): ?string
{
    return [
        'Received' => 'In the Washer',
        'In the Washer' => 'Packing',
        'Packing' => 'In the Steam',
        'In the Steam' => 'Ready',
        'Ready' => 'Collected'
    ][$status] ?? null;
}


/*
|--------------------------------------------------------------------------
| Create one notification for one user
|--------------------------------------------------------------------------
*/

function mobile_create_notification(
    mysqli $conn,
    ?int $instrumentId,
    ?int $departmentId,
    int $recipientUserId,
    string $requestType,
    int $requestId,
    string $message
): void {
    if ($recipientUserId <= 0) {
        return;
    }

    $stmt = $conn->prepare(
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
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            'unread',
            NOW()
        )
        "
    );

    if (!$stmt) {
        throw new Exception(
            'Could not prepare notification insert: ' .
            $conn->error
        );
    }

    $stmt->bind_param(
        'iiisis',
        $instrumentId,
        $departmentId,
        $recipientUserId,
        $requestType,
        $requestId,
        $message
    );

    if (!$stmt->execute()) {
        throw new Exception(
            'Could not create notification: ' .
            $stmt->error
        );
    }
}


/*
|--------------------------------------------------------------------------
| Notify every active Admin and CSSD user
|--------------------------------------------------------------------------
*/

function mobile_notify_admin_and_cssd(
    mysqli $conn,
    ?int $instrumentId,
    ?int $departmentId,
    string $requestType,
    int $requestId,
    string $message
): void {
    $result = $conn->query(
        "
        SELECT user_id
        FROM users
        WHERE role_id IN (1, 2)
          AND LOWER(account_status) = 'active'
        "
    );

    if (!$result) {
        throw new Exception(
            'Could not load Admin and CSSD users: ' .
            $conn->error
        );
    }

    while ($user = $result->fetch_assoc()) {
        mobile_create_notification(
            $conn,
            $instrumentId,
            $departmentId,
            (int) $user['user_id'],
            $requestType,
            $requestId,
            $message
        );
    }
}


/*
|--------------------------------------------------------------------------
| Notify all active users in one normal hospital department
|--------------------------------------------------------------------------
*/

function mobile_notify_department_users(
    mysqli $conn,
    int $instrumentId,
    int $departmentId,
    string $message
): void {
    if ($departmentId <= 0) {
        return;
    }

    $stmt = $conn->prepare(
        "
        SELECT user_id
        FROM users
        WHERE department_id = ?
          AND role_id NOT IN (1, 2)
          AND LOWER(account_status) = 'active'
        "
    );

    if (!$stmt) {
        throw new Exception(
            'Could not prepare department user lookup: ' .
            $conn->error
        );
    }

    $stmt->bind_param('i', $departmentId);

    if (!$stmt->execute()) {
        throw new Exception(
            'Could not load department users: ' .
            $stmt->error
        );
    }

    $users = $stmt->get_result();

    while ($user = $users->fetch_assoc()) {
        mobile_create_notification(
            $conn,
            $instrumentId,
            $departmentId,
            (int) $user['user_id'],
            'hospital',
            $instrumentId,
            $message
        );
    }
}


/*
|--------------------------------------------------------------------------
| Notify only the PHCC user who created the request
|--------------------------------------------------------------------------
*/

function mobile_notify_phcc_creator(
    mysqli $conn,
    int $requestId,
    int $creatorUserId,
    int $phccDepartmentId,
    string $message
): void {
    mobile_create_notification(
        $conn,
        null,
        $phccDepartmentId,
        $creatorUserId,
        'phcc',
        $requestId,
        $message
    );
}

?>