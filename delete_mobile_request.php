<?php

include 'config.php';
include 'mobile_api_common.php';

$data = mobile_data();

$userId = (int) ($data['user_id'] ?? 0);
$requestId = (int) ($data['request_id'] ?? 0);
$requestType = strtolower(trim((string) ($data['request_type'] ?? '')));
$deletionReason = trim((string) ($data['deletion_reason'] ?? ''));

$user = mobile_user($conn, $userId);

/*
|--------------------------------------------------------------------------
| Permissions
|--------------------------------------------------------------------------
| Only Admin and CSSD users can mark requests as deleted.
|--------------------------------------------------------------------------
*/

if (!mobile_can_process($user)) {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'Only Admin and CSSD staff can delete requests.'
        ],
        403
    );
}


/*
|--------------------------------------------------------------------------
| Validation
|--------------------------------------------------------------------------
*/

if ($requestId <= 0) {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'Invalid request ID.'
        ],
        422
    );
}

if (!in_array($requestType, ['hospital', 'phcc'], true)) {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'Invalid request type.'
        ],
        422
    );
}

if ($deletionReason === '') {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'A deletion reason is required.'
        ],
        422
    );
}

if (strlen($deletionReason) < 3) {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'Please enter a clearer deletion reason.'
        ],
        422
    );
}


/*
|--------------------------------------------------------------------------
| Soft delete request
|--------------------------------------------------------------------------
| The request is not physically removed.
|
| The system saves:
| - previous status
| - deleted user
| - deletion date and time
| - deletion reason
|--------------------------------------------------------------------------
*/

mysqli_begin_transaction($conn);

try {
    if ($requestType === 'hospital') {
        $statement = $conn->prepare(
            "
            UPDATE instruments
            SET
                status_before_deletion = current_status,
                current_status = 'Deleted',
                is_deleted = 1,
                deleted_by = ?,
                deleted_at = NOW(),
                deletion_reason = ?
            WHERE instrument_id = ?
              AND is_deleted = 0
            "
        );

        if (!$statement) {
            throw new Exception(
                'Could not prepare hospital deletion: ' . $conn->error
            );
        }

        $statement->bind_param(
            'isi',
            $userId,
            $deletionReason,
            $requestId
        );
    } else {
        $statement = $conn->prepare(
            "
            UPDATE phcc_requests
            SET
                status_before_deletion = request_status,
                request_status = 'Deleted',
                is_deleted = 1,
                deleted_by = ?,
                deleted_at = NOW(),
                deletion_reason = ?
            WHERE request_id = ?
              AND is_deleted = 0
            "
        );

        if (!$statement) {
            throw new Exception(
                'Could not prepare PHCC deletion: ' . $conn->error
            );
        }

        $statement->bind_param(
            'isi',
            $userId,
            $deletionReason,
            $requestId
        );
    }

    if (!$statement->execute()) {
        throw new Exception(
            'Could not delete request: ' . $statement->error
        );
    }

    if ($statement->affected_rows === 0) {
        throw new Exception(
            'The request was not found or has already been deleted.'
        );
    }

    mysqli_commit($conn);

    mobile_json([
        'status' => 'success',
        'message' => 'The request was marked as deleted.',
        'request_type' => $requestType,
        'request_id' => $requestId
    ]);

} catch (Throwable $error) {
    mysqli_rollback($conn);

    mobile_json(
        [
            'status' => 'error',
            'message' => $error->getMessage()
        ],
        400
    );
}