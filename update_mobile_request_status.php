<?php

require_once 'config.php';
require_once 'mobile_api_common.php';
require_once 'notification_helper.php';

$data = mobile_data();

$userId = (int) ($data['user_id'] ?? 0);
$requestType = trim((string) ($data['request_type'] ?? ''));
$requestId = (int) ($data['request_id'] ?? 0);
$action = trim((string) ($data['action'] ?? 'next'));
$phccCenterId = (int) ($data['phcc_center_id'] ?? 0);
$clinicNumber = trim((string) ($data['clinic_number'] ?? ''));

$user = mobile_user($conn, $userId);

if (!in_array($requestType, ['hospital', 'phcc'], true) || $requestId <= 0) {
    mobile_json([
        'status' => 'error',
        'message' => 'Invalid request.'
    ], 422);
}

if (!in_array($action, ['next', 'ready', 'collect'], true)) {
    mobile_json([
        'status' => 'error',
        'message' => 'Invalid action.'
    ], 422);
}

$isProcessor = mobile_can_process($user);
$isDepartmentUser = !$isProcessor && (int) $user['department_id'] > 0;

if (in_array($action, ['next', 'ready'], true) && !$isProcessor) {
    mobile_json([
        'status' => 'error',
        'message' => 'Only Admin or CSSD can update sterilization stages.'
    ], 403);
}

if ($action === 'collect' && !$isDepartmentUser) {
    mobile_json([
        'status' => 'error',
        'message' => 'Collection must be confirmed by the receiving department or PHCC user.'
    ], 403);
}

$pushRecipients = [];
$pushTitle = '';
$pushBody = '';
$pushData = [];
$newStatus = '';

mysqli_begin_transaction($conn);

try {
    if ($requestType === 'hospital') {
        $stmt = $conn->prepare(
            "SELECT instrument_id, instrument_name, department_id, current_status,
                    received_by, is_deleted
             FROM instruments
             WHERE instrument_id = ?
             LIMIT 1"
        );

        if (!$stmt) {
            throw new Exception('Could not prepare hospital request lookup: ' . $conn->error);
        }

        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        $request = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$request) {
            throw new Exception('Hospital request not found.');
        }

        if ((int) ($request['is_deleted'] ?? 0) === 1) {
            throw new Exception('Deleted requests cannot be updated.');
        }

        $currentStatus = (string) $request['current_status'];
        $departmentId = (int) $request['department_id'];
        $instrumentName = (string) $request['instrument_name'];

        if ($action === 'collect') {
            if ($currentStatus !== 'Ready') {
                throw new Exception('This request is not ready for collection.');
            }

            if ((int) $user['department_id'] !== $departmentId) {
                throw new Exception('You can only confirm collection for your own department.');
            }

            $existingStmt = $conn->prepare(
                'SELECT collection_id FROM collection_records WHERE instrument_id = ? LIMIT 1'
            );
            $existingStmt->bind_param('i', $requestId);
            $existingStmt->execute();
            $alreadyCollected = $existingStmt->get_result()->fetch_assoc();
            $existingStmt->close();

            if ($alreadyCollected) {
                throw new Exception('Collection has already been confirmed.');
            }

            $readyByStmt = $conn->prepare(
                "SELECT updated_by
                 FROM statuses
                 WHERE instrument_id = ? AND status_name = 'Ready'
                 ORDER BY updated_at DESC
                 LIMIT 1"
            );
            $readyByStmt->bind_param('i', $requestId);
            $readyByStmt->execute();
            $readyHistory = $readyByStmt->get_result()->fetch_assoc();
            $readyByStmt->close();

            $handedOverBy = (int) ($readyHistory['updated_by'] ?? 0);

            if ($handedOverBy <= 0) {
                throw new Exception('CSSD handover information is missing. Please ask CSSD to mark the request Ready again.');
            }

            $collectionStmt = $conn->prepare(
                'INSERT INTO collection_records (instrument_id, collected_by, handed_over_by)
                 VALUES (?, ?, ?)'
            );
            $collectionStmt->bind_param('iii', $requestId, $userId, $handedOverBy);
            $collectionStmt->execute();
            $collectionStmt->close();

            $newStatus = 'Collected';
        } else {
            if (in_array($currentStatus, ['Ready', 'Collected'], true)) {
                throw new Exception(
                    $currentStatus === 'Ready'
                        ? 'This request is already Ready. The receiving department must confirm collection.'
                        : 'This request has already been collected.'
                );
            }

            $newStatus = $action === 'ready'
                ? 'Ready'
                : mobile_next_status($currentStatus);

            if (!$newStatus || $newStatus === 'Collected') {
                throw new Exception('No sterilization step is available.');
            }
        }

        $updateStmt = $conn->prepare(
            'UPDATE instruments SET current_status = ? WHERE instrument_id = ? AND is_deleted = 0'
        );
        $updateStmt->bind_param('si', $newStatus, $requestId);
        $updateStmt->execute();
        $updateStmt->close();

        $historyStmt = $conn->prepare(
            'INSERT INTO statuses (instrument_id, status_name, updated_by)
             VALUES (?, ?, ?)'
        );
        $historyStmt->bind_param('isi', $requestId, $newStatus, $userId);
        $historyStmt->execute();
        $historyStmt->close();

        if ($newStatus === 'Ready') {
            $recipientStmt = $conn->prepare(
                "SELECT user_id
                 FROM users
                 WHERE department_id = ?
                   AND role_id NOT IN (1, 2)
                   AND LOWER(account_status) = 'active'"
            );
            $recipientStmt->bind_param('i', $departmentId);
            $recipientStmt->execute();
            $recipientResult = $recipientStmt->get_result();

            $message = $instrumentName . ' is ready for collection.';

            while ($recipient = $recipientResult->fetch_assoc()) {
                $recipientId = (int) $recipient['user_id'];
                $pushRecipients[] = $recipientId;

                createUserNotification(
                    $conn,
                    $recipientId,
                    'hospital',
                    $requestId,
                    $message,
                    $requestId,
                    $departmentId
                );
            }
            $recipientStmt->close();

            $pushTitle = '🟢 Instrument Ready';
            $pushBody = $message;
            $pushData = [
                'screen' => 'RequestDetails',
                'requestType' => 'hospital',
                'requestId' => $requestId
            ];
        }
    } else {
        $stmt = $conn->prepare(
            "SELECT pr.request_id, pr.request_status, pr.submitted_by,
                    pr.submitted_name, pr.is_deleted, pr.center_id,
                    pr.clinic_number, pc.center_name
             FROM phcc_requests pr
             JOIN phcc_centers pc ON pr.center_id = pc.center_id
             WHERE pr.request_id = ?
             LIMIT 1"
        );

        if (!$stmt) {
            throw new Exception('Could not prepare PHCC request lookup: ' . $conn->error);
        }

        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        $request = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$request) {
            throw new Exception('PHCC request not found.');
        }

        if ((int) ($request['is_deleted'] ?? 0) === 1) {
            throw new Exception('Deleted requests cannot be updated.');
        }

        $currentStatus = (string) $request['request_status'];
        $submittedBy = (int) $request['submitted_by'];
        $submittedName = (string) $request['submitted_name'];
        $centerName = (string) $request['center_name'];

        if ($action === 'collect') {
            if ($currentStatus !== 'Ready') {
                throw new Exception('This request is not ready for collection.');
            }

            $matchesPhccContext =
                $phccCenterId > 0
                && $clinicNumber !== ''
                && (int) $request['center_id'] === $phccCenterId
                && strcasecmp(trim((string) $request['clinic_number']), $clinicNumber) === 0;

            if (!$matchesPhccContext) {
                throw new Exception(
                    'Select the PHCC center and clinic that belong to this request before confirming collection.'
                );
            }

            $existingStmt = $conn->prepare(
                'SELECT phcc_collection_id FROM phcc_collection_records WHERE request_id = ? LIMIT 1'
            );
            $existingStmt->bind_param('i', $requestId);
            $existingStmt->execute();
            $alreadyCollected = $existingStmt->get_result()->fetch_assoc();
            $existingStmt->close();

            if ($alreadyCollected) {
                throw new Exception('Collection has already been confirmed.');
            }

            $readyByStmt = $conn->prepare(
                "SELECT h.changed_by
                 FROM phcc_status_history h
                 JOIN users u ON u.user_id = h.changed_by
                 LEFT JOIN roles r ON r.role_id = u.role_id
                 WHERE h.request_id = ?
                   AND (
                        u.role_id IN (1, 2)
                        OR LOWER(COALESCE(r.role_name, '')) LIKE '%admin%'
                        OR LOWER(COALESCE(r.role_name, '')) LIKE '%cssd%'
                        OR LOWER(COALESCE(r.role_name, '')) LIKE '%sterile%'
                   )
                 ORDER BY h.history_id DESC
                 LIMIT 1"
            );
            $readyByStmt->bind_param('i', $requestId);
            $readyByStmt->execute();
            $readyHistory = $readyByStmt->get_result()->fetch_assoc();
            $readyByStmt->close();

            $handedOverBy = (int) ($readyHistory['changed_by'] ?? 0);

            if ($handedOverBy <= 0) {
                $fallbackStmt = $conn->prepare(
                    "SELECT u.user_id
                     FROM users u
                     LEFT JOIN roles r ON r.role_id = u.role_id
                     WHERE u.role_id IN (1, 2)
                        OR LOWER(COALESCE(r.role_name, '')) LIKE '%admin%'
                        OR LOWER(COALESCE(r.role_name, '')) LIKE '%cssd%'
                        OR LOWER(COALESCE(r.role_name, '')) LIKE '%sterile%'
                     ORDER BY CASE WHEN u.role_id = 2 THEN 0 ELSE 1 END, u.user_id ASC
                     LIMIT 1"
                );
                $fallbackStmt->execute();
                $fallbackUser = $fallbackStmt->get_result()->fetch_assoc();
                $fallbackStmt->close();
                $handedOverBy = (int) ($fallbackUser['user_id'] ?? 0);
            }

            if ($handedOverBy <= 0) {
                throw new Exception('No CSSD or Admin account exists to complete this collection record.');
            }

            $collectionStmt = $conn->prepare(
                'INSERT INTO phcc_collection_records
                 (request_id, collected_by_name, handed_over_by)
                 VALUES (?, ?, ?)'
            );
            $collectionStmt->bind_param('isi', $requestId, $submittedName, $handedOverBy);
            $collectionStmt->execute();
            $collectionStmt->close();

            $newStatus = 'Collected';
        } else {
            if (in_array($currentStatus, ['Ready', 'Collected'], true)) {
                throw new Exception(
                    $currentStatus === 'Ready'
                        ? 'This request is already Ready. The PHCC user must confirm collection.'
                        : 'This request has already been collected.'
                );
            }

            $newStatus = $action === 'ready'
                ? 'Ready'
                : mobile_next_status($currentStatus);

            if (!$newStatus || $newStatus === 'Collected') {
                throw new Exception('No sterilization step is available.');
            }
        }

        $updateStmt = $conn->prepare(
            'UPDATE phcc_requests SET request_status = ? WHERE request_id = ? AND is_deleted = 0'
        );
        $updateStmt->bind_param('si', $newStatus, $requestId);
        $updateStmt->execute();
        $updateStmt->close();

        $historyStmt = $conn->prepare(
            'INSERT INTO phcc_status_history (request_id, status_name, changed_by)
             VALUES (?, ?, ?)'
        );
        $historyStmt->bind_param('isi', $requestId, $newStatus, $userId);
        $historyStmt->execute();
        $historyStmt->close();

        if ($newStatus === 'Ready') {
            $message = 'Your PHCC sterilization request #' . $requestId .
                ' from ' . $centerName . ' is ready for collection.';

            createUserNotification(
                $conn,
                $submittedBy,
                'phcc',
                $requestId,
                $message
            );

            $pushRecipients[] = $submittedBy;
            $pushTitle = '🟢 PHCC Request Ready';
            $pushBody = $message;
            $pushData = [
                'screen' => 'RequestDetails',
                'requestType' => 'phcc',
                'requestId' => $requestId
            ];
        }
    }

    mysqli_commit($conn);

    if ($pushRecipients && $pushTitle !== '') {
        pushNotificationToUsers(
            $pushRecipients,
            $pushTitle,
            $pushBody,
            $pushData
        );
    }

    mobile_json([
        'status' => 'success',
        'request_type' => $requestType,
        'request_id' => $requestId,
        'new_status' => $newStatus,
        'message' => $newStatus === 'Collected'
            ? 'Collection confirmed successfully.'
            : 'Status changed to ' . $newStatus . '.',
        'collection_pdf_available' => ($newStatus === 'Collected')
    ]);
} catch (Throwable $error) {
    mysqli_rollback($conn);

    mobile_json([
        'status' => 'error',
        'message' => $error->getMessage()
    ], 400);
}