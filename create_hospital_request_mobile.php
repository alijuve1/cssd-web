<?php

include 'config.php';
include 'mobile_api_common.php';
require_once 'notification_helper.php';

$data = mobile_data();
$userId = (int) ($data['user_id'] ?? 0);
$user = mobile_user($conn, $userId);

if (
    (int) $user['role_id'] !== 3 ||
    mobile_is_phcc($conn, $user)
) {
    mobile_json([
        'status' => 'error',
        'message' => 'Only hospital department users can submit this request.'
    ], 403);
}

$items = $data['items'] ?? [];

// Backward compatibility with the older one-instrument mobile form.
if (!is_array($items) || count($items) === 0) {
    $legacyName = trim((string) ($data['instrument_name'] ?? ''));
    if ($legacyName !== '') {
        $items = [[
            'instrument_name' => $legacyName,
            'quantity' => 1,
            'item_notes' => trim((string) ($data['remarks'] ?? ''))
        ]];
    }
}

$cleanItems = [];
foreach ($items as $item) {
    $name = trim((string) ($item['instrument_name'] ?? ''));
    if ($name === '') {
        continue;
    }

    $quantity = (int) ($item['quantity'] ?? 0);
    if ($quantity < 1) {
        mobile_json([
            'status' => 'error',
            'message' => 'Every selected instrument must have a quantity of at least 1.'
        ], 422);
    }

    $cleanItems[] = [
        'instrument_name' => $name,
        'quantity' => $quantity,
        'item_notes' => trim((string) ($item['item_notes'] ?? ''))
    ];
}

if (count($cleanItems) === 0) {
    mobile_json([
        'status' => 'error',
        'message' => 'Please select at least one instrument.'
    ], 422);
}

$isUrgent = !empty($data['is_urgent']) ? 'Yes' : 'No';
$remarks = trim((string) ($data['remarks'] ?? ''));
$departmentId = (int) $user['department_id'];
$requestBatchId = 'HOSP-' . date('YmdHis') . '-' . $userId . '-' . bin2hex(random_bytes(3));

// Ensure the multi-item columns are installed before attempting the insert.
$requiredColumns = ['request_batch_id', 'quantity', 'item_notes'];
foreach ($requiredColumns as $column) {
    $check = $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'instruments'
           AND COLUMN_NAME = ?"
    );
    $check->bind_param('s', $column);
    $check->execute();
    $exists = (int) (($check->get_result()->fetch_assoc()['total'] ?? 0));
    if ($exists === 0) {
        mobile_json([
            'status' => 'error',
            'message' => 'Hospital multi-item requests are not set up. Open setup_hospital_multi_item_requests.php once as Admin.'
        ], 503);
    }
}

mysqli_begin_transaction($conn);

try {
    $insertRequest = $conn->prepare(
        "INSERT INTO instruments
        (
            request_batch_id,
            instrument_name,
            quantity,
            item_notes,
            item_type,
            is_urgent,
            department_id,
            received_by,
            remarks,
            current_status
        )
        VALUES (?, ?, ?, ?, 'Single Instrument', ?, ?, ?, ?, 'Received')"
    );

    if (!$insertRequest) {
        throw new Exception('Could not prepare hospital request: ' . $conn->error);
    }

    $insertHistory = $conn->prepare(
        "INSERT INTO statuses (instrument_id, status_name, updated_by)
         VALUES (?, 'Received', ?)"
    );

    if (!$insertHistory) {
        throw new Exception('Could not prepare status history: ' . $conn->error);
    }

    $requestIds = [];

    foreach ($cleanItems as $item) {
        $name = $item['instrument_name'];
        $quantity = $item['quantity'];
        $itemNotes = $item['item_notes'];

        $insertRequest->bind_param(
            'ssissiis',
            $requestBatchId,
            $name,
            $quantity,
            $itemNotes,
            $isUrgent,
            $departmentId,
            $userId,
            $remarks
        );

        if (!$insertRequest->execute()) {
            throw new Exception('Could not create hospital request: ' . $insertRequest->error);
        }

        $instrumentId = (int) $conn->insert_id;
        $requestIds[] = $instrumentId;

        $insertHistory->bind_param('ii', $instrumentId, $userId);
        if (!$insertHistory->execute()) {
            throw new Exception('Could not save status history: ' . $insertHistory->error);
        }
    }

    $firstRequestId = $requestIds[0];
    $departmentName = trim((string) ($user['department_name'] ?? 'Hospital Department'));
    $urgencyText = $isUrgent === 'Yes' ? 'Urgent ' : '';
    $notificationMessage =
        'New ' . $urgencyText . 'hospital request from ' .
        $departmentName . ' containing ' . count($cleanItems) . ' instrument item(s).';

    $pushRecipients = createAdminAndCssdNotifications(
        $conn,
        'hospital',
        $firstRequestId,
        $notificationMessage,
        $firstRequestId,
        $departmentId
    );

    mysqli_commit($conn);

    pushNotificationToUsers(
        $pushRecipients,
        '🔔 New Hospital Request',
        $notificationMessage,
        [
            'screen' => 'RequestDetails',
            'requestType' => 'hospital',
            'requestId' => $firstRequestId
        ]
    );

    mobile_json([
        'status' => 'success',
        'message' => 'Hospital request created successfully.',
        'request_id' => $firstRequestId,
        'request_ids' => $requestIds,
        'request_batch_id' => $requestBatchId,
        'item_count' => count($cleanItems)
    ]);
} catch (Throwable $error) {
    mysqli_rollback($conn);

    mobile_json([
        'status' => 'error',
        'message' => $error->getMessage()
    ], 500);
}
