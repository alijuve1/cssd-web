<?php

include 'config.php';
include 'mobile_api_common.php';

$userId = (int) ($_GET['user_id'] ?? 0);

$user = mobile_user($conn, $userId);

$canProcess = mobile_can_process($user);
$isPhccUser = mobile_is_phcc($conn, $user);

$requests = [];


/*
|--------------------------------------------------------------------------
| Hospital requests
|--------------------------------------------------------------------------
*/

if (!$isPhccUser) {
    if ($canProcess) {
        /*
        |--------------------------------------------------------------------------
        | Admin and CSSD see all hospital requests, including deleted requests.
        |--------------------------------------------------------------------------
        */

        $statement = $conn->prepare(
            "
            SELECT
                i.instrument_id,
                i.instrument_name,
                i.current_status,
                i.is_urgent,
                i.remarks,
                i.created_at,
                i.is_deleted,
                i.deleted_at,
                i.deletion_reason,
                i.status_before_deletion,
                d.department_name,
                submitted_user.full_name AS submitted_by_name,
                deleted_user.full_name AS deleted_by_name
            FROM instruments i
            JOIN departments d
                ON i.department_id = d.department_id
            JOIN users submitted_user
                ON i.received_by = submitted_user.user_id
            LEFT JOIN users deleted_user
                ON i.deleted_by = deleted_user.user_id
            WHERE d.department_name != 'PHCC'
            ORDER BY i.created_at DESC
            "
        );
    } else {
        /*
        |--------------------------------------------------------------------------
        | Hospital department users see only their own department's non-deleted
        | requests.
        |--------------------------------------------------------------------------
        */

        $statement = $conn->prepare(
            "
            SELECT
                i.instrument_id,
                i.instrument_name,
                i.current_status,
                i.is_urgent,
                i.remarks,
                i.created_at,
                i.is_deleted,
                i.deleted_at,
                i.deletion_reason,
                i.status_before_deletion,
                d.department_name,
                submitted_user.full_name AS submitted_by_name,
                deleted_user.full_name AS deleted_by_name
            FROM instruments i
            JOIN departments d
                ON i.department_id = d.department_id
            JOIN users submitted_user
                ON i.received_by = submitted_user.user_id
            LEFT JOIN users deleted_user
                ON i.deleted_by = deleted_user.user_id
            WHERE i.department_id = ?
              AND i.is_deleted = 0
            ORDER BY i.created_at DESC
            "
        );

        $departmentId = (int) $user['department_id'];

        $statement->bind_param(
            'i',
            $departmentId
        );
    }

    if (!$statement) {
        mobile_json(
            [
                'status' => 'error',
                'message' => 'Could not prepare hospital request list: ' . $conn->error
            ],
            400
        );
    }

    $statement->execute();

    $result = $statement->get_result();

    while ($row = $result->fetch_assoc()) {
        $isDeleted = (int) ($row['is_deleted'] ?? 0) === 1;

        $requests[] = [
            'request_type' => 'hospital',
            'request_id' => (int) $row['instrument_id'],
            'title' => $row['instrument_name'],
            'location_name' => $row['department_name'],
            'clinic_number' => null,
            'status' => $isDeleted
                ? 'Deleted'
                : $row['current_status'],
            'is_deleted' => $isDeleted,
            'is_urgent' => $row['is_urgent'] === 'Yes',
            'total_items' => 1,
            'total_quantity' => 1,
            'submitted_by_name' => $row['submitted_by_name'],
            'created_at' => $row['created_at'],
            'remarks' => $row['remarks'] ?? '',
            'deleted_by_name' => $row['deleted_by_name'] ?? '',
            'deleted_at' => $row['deleted_at'] ?? null,
            'deletion_reason' => $row['deletion_reason'] ?? '',
            'status_before_deletion' => $row['status_before_deletion'] ?? '',
            'next_status' => $isDeleted
                ? null
                : mobile_next_status($row['current_status'])
        ];
    }
}


/*
|--------------------------------------------------------------------------
| PHCC requests
|--------------------------------------------------------------------------
*/

if ($canProcess || $isPhccUser) {
    if ($canProcess) {
        /*
        |--------------------------------------------------------------------------
        | Admin and CSSD see all PHCC requests, including deleted requests.
        |--------------------------------------------------------------------------
        */

        $statement = $conn->prepare(
            "
            SELECT
                pr.request_id,
                pr.submitted_name,
                pr.clinic_number,
                pr.request_status,
                pr.is_urgent,
                pr.remarks,
                pr.created_at,
                pr.is_deleted,
                pr.deleted_at,
                pr.deletion_reason,
                pr.status_before_deletion,
                pc.center_name,
                deleted_user.full_name AS deleted_by_name,
                COUNT(pri.request_item_id) AS total_items,
                COALESCE(SUM(pri.quantity), 0) AS total_quantity
            FROM phcc_requests pr
            JOIN phcc_centers pc
                ON pr.center_id = pc.center_id
            LEFT JOIN phcc_request_items pri
                ON pr.request_id = pri.request_id
            LEFT JOIN users deleted_user
                ON pr.deleted_by = deleted_user.user_id
            GROUP BY
                pr.request_id,
                pr.submitted_name,
                pr.clinic_number,
                pr.request_status,
                pr.is_urgent,
                pr.remarks,
                pr.created_at,
                pr.is_deleted,
                pr.deleted_at,
                pr.deletion_reason,
                pr.status_before_deletion,
                pc.center_name,
                deleted_user.full_name
            ORDER BY pr.created_at DESC
            "
        );
    } else {
        /*
        |--------------------------------------------------------------------------
        | PHCC users see requests for the selected PHCC center and clinic.
        |--------------------------------------------------------------------------
        */

        $selectedCenterId = (int) ($_GET['phcc_center_id'] ?? 0);
        $selectedClinicNumber = trim((string) ($_GET['clinic_number'] ?? ''));

        if ($selectedCenterId <= 0 || $selectedClinicNumber === '') {
            mobile_json([
                'status' => 'success',
                'can_process' => $canProcess,
                'is_phcc_user' => $isPhccUser,
                'requests' => []
            ]);
        }

        $statement = $conn->prepare(
            "
            SELECT
                pr.request_id,
                pr.submitted_name,
                pr.clinic_number,
                pr.request_status,
                pr.is_urgent,
                pr.remarks,
                pr.created_at,
                pr.is_deleted,
                pr.deleted_at,
                pr.deletion_reason,
                pr.status_before_deletion,
                pc.center_name,
                deleted_user.full_name AS deleted_by_name,
                COUNT(pri.request_item_id) AS total_items,
                COALESCE(SUM(pri.quantity), 0) AS total_quantity
            FROM phcc_requests pr
            JOIN phcc_centers pc
                ON pr.center_id = pc.center_id
            LEFT JOIN phcc_request_items pri
                ON pr.request_id = pri.request_id
            LEFT JOIN users deleted_user
                ON pr.deleted_by = deleted_user.user_id
            WHERE pr.center_id = ?
              AND TRIM(pr.clinic_number) = ?
              AND pr.is_deleted = 0
            GROUP BY
                pr.request_id,
                pr.submitted_name,
                pr.clinic_number,
                pr.request_status,
                pr.is_urgent,
                pr.remarks,
                pr.created_at,
                pr.is_deleted,
                pr.deleted_at,
                pr.deletion_reason,
                pr.status_before_deletion,
                pc.center_name,
                deleted_user.full_name
            ORDER BY pr.created_at DESC
            "
        );

        $statement->bind_param(
            'is',
            $selectedCenterId,
            $selectedClinicNumber
        );
    }

    if (!$statement) {
        mobile_json(
            [
                'status' => 'error',
                'message' => 'Could not prepare PHCC request list: ' . $conn->error
            ],
            400
        );
    }

    $statement->execute();

    $result = $statement->get_result();

    while ($row = $result->fetch_assoc()) {
        $isDeleted = (int) ($row['is_deleted'] ?? 0) === 1;

        $requests[] = [
            'request_type' => 'phcc',
            'request_id' => (int) $row['request_id'],
            'title' => 'PHCC Request #' . (int) $row['request_id'],
            'location_name' => $row['center_name'],
            'clinic_number' => $row['clinic_number'],
            'status' => $isDeleted
                ? 'Deleted'
                : $row['request_status'],
            'is_deleted' => $isDeleted,
            'is_urgent' => $row['is_urgent'] === 'Yes',
            'total_items' => (int) $row['total_items'],
            'total_quantity' => (int) $row['total_quantity'],
            'submitted_by_name' => $row['submitted_name'],
            'created_at' => $row['created_at'],
            'remarks' => $row['remarks'] ?? '',
            'deleted_by_name' => $row['deleted_by_name'] ?? '',
            'deleted_at' => $row['deleted_at'] ?? null,
            'deletion_reason' => $row['deletion_reason'] ?? '',
            'status_before_deletion' => $row['status_before_deletion'] ?? '',
            'next_status' => $isDeleted
                ? null
                : mobile_next_status($row['request_status'])
        ];
    }
}


/*
|--------------------------------------------------------------------------
| Sort urgent requests first, then newest requests
|--------------------------------------------------------------------------
*/

usort(
    $requests,
    function ($first, $second) {
        if ($first['is_deleted'] !== $second['is_deleted']) {
            return $first['is_deleted'] ? 1 : -1;
        }

        if ($first['is_urgent'] !== $second['is_urgent']) {
            return $first['is_urgent'] ? -1 : 1;
        }

        return strcmp(
            $second['created_at'],
            $first['created_at']
        );
    }
);


mobile_json([
    'status' => 'success',
    'can_process' => $canProcess,
    'is_phcc_user' => $isPhccUser,
    'requests' => $requests
]);