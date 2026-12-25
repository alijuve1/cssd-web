<?php

include 'config.php';
include 'mobile_api_common.php';
require_once 'notification_helper.php';

$data = mobile_data();

$userId = (int) ($data['user_id'] ?? 0);

$user = mobile_user($conn, $userId);


/*
|--------------------------------------------------------------------------
| Permission check
|--------------------------------------------------------------------------
| Only PHCC users with role_id = 3 can create PHCC requests.
|--------------------------------------------------------------------------
*/

if (
    (int) $user['role_id'] !== 3 ||
    !mobile_is_phcc($conn, $user)
) {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'Only PHCC users can submit this request.'
        ],
        403
    );
}


/*
|--------------------------------------------------------------------------
| Read submitted data
|--------------------------------------------------------------------------
*/

$centerId = (int) ($data['center_id'] ?? 0);

$clinicNumber = trim(
    (string) ($data['clinic_number'] ?? '')
);

$items = is_array($data['items'] ?? null)
    ? $data['items']
    : [];

$isUrgent = !empty($data['is_urgent'])
    ? 'Yes'
    : 'No';

$remarks = trim(
    (string) ($data['remarks'] ?? '')
);


/*
|--------------------------------------------------------------------------
| Clean instrument rows
|--------------------------------------------------------------------------
*/

$cleanItems = [];

foreach ($items as $item) {
    $instrumentName = trim(
        (string) ($item['instrument_name'] ?? '')
    );

    $quantity = (int) ($item['quantity'] ?? 0);

    $itemNotes = trim(
        (string) ($item['item_notes'] ?? '')
    );

    if ($instrumentName === '') {
        continue;
    }

    if ($quantity < 1) {
        mobile_json(
            [
                'status' => 'error',
                'message' => 'Every instrument must have a valid quantity.'
            ],
            422
        );
    }

    $cleanItems[] = [
        'instrument_name' => $instrumentName,
        'quantity' => $quantity,
        'item_notes' => $itemNotes
    ];
}


/*
|--------------------------------------------------------------------------
| Validation
|--------------------------------------------------------------------------
*/

if ($centerId <= 0) {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'Please select a PHCC center.'
        ],
        422
    );
}

if ($clinicNumber === '') {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'Please enter the clinic number.'
        ],
        422
    );
}

if (empty($cleanItems)) {
    mobile_json(
        [
            'status' => 'error',
            'message' => 'Please add at least one instrument.'
        ],
        422
    );
}


/*
|--------------------------------------------------------------------------
| Save request
|--------------------------------------------------------------------------
*/

mysqli_begin_transaction($conn);

try {
    $submittedName = $user['full_name'];


    /*
    |--------------------------------------------------------------------------
    | Verify that the PHCC center exists
    |--------------------------------------------------------------------------
    */

    $centerStatement = $conn->prepare(
        "
        SELECT center_name
        FROM phcc_centers
        WHERE center_id = ?
        LIMIT 1
        "
    );

    if (!$centerStatement) {
        throw new Exception(
            'Could not prepare PHCC center lookup: ' .
            $conn->error
        );
    }

    $centerStatement->bind_param(
        'i',
        $centerId
    );

    if (!$centerStatement->execute()) {
        throw new Exception(
            'Could not load PHCC center: ' .
            $centerStatement->error
        );
    }

    $center = $centerStatement
        ->get_result()
        ->fetch_assoc();

    if (!$center) {
        throw new Exception(
            'The selected PHCC center was not found.'
        );
    }

    $centerName = trim(
        (string) $center['center_name']
    );


    /*
    |--------------------------------------------------------------------------
    | Insert main PHCC request
    |--------------------------------------------------------------------------
    */

    $requestStatement = $conn->prepare(
        "
        INSERT INTO phcc_requests
        (
            center_id,
            submitted_by,
            submitted_name,
            clinic_number,
            is_urgent,
            remarks,
            request_status
        )
        VALUES
        (
            ?,
            ?,
            ?,
            ?,
            ?,
            ?,
            'Received'
        )
        "
    );

    if (!$requestStatement) {
        throw new Exception(
            'Could not prepare PHCC request: ' .
            $conn->error
        );
    }

    $requestStatement->bind_param(
        'iissss',
        $centerId,
        $userId,
        $submittedName,
        $clinicNumber,
        $isUrgent,
        $remarks
    );

    if (!$requestStatement->execute()) {
        throw new Exception(
            'Could not save PHCC request: ' .
            $requestStatement->error
        );
    }

    $requestId = (int) $conn->insert_id;


    /*
    |--------------------------------------------------------------------------
    | Insert request instruments
    |--------------------------------------------------------------------------
    */

    $itemStatement = $conn->prepare(
        "
        INSERT INTO phcc_request_items
        (
            request_id,
            row_number,
            instrument_name,
            quantity,
            item_notes
        )
        VALUES
        (
            ?,
            ?,
            ?,
            ?,
            ?
        )
        "
    );

    if (!$itemStatement) {
        throw new Exception(
            'Could not prepare request items: ' .
            $conn->error
        );
    }

    foreach ($cleanItems as $index => $item) {
        $rowNumber = $index + 1;

        $instrumentName = $item['instrument_name'];
        $quantity = $item['quantity'];
        $itemNotes = $item['item_notes'];

        $itemStatement->bind_param(
            'iisis',
            $requestId,
            $rowNumber,
            $instrumentName,
            $quantity,
            $itemNotes
        );

        if (!$itemStatement->execute()) {
            throw new Exception(
                'Could not save request instrument: ' .
                $itemStatement->error
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Insert initial status history
    |--------------------------------------------------------------------------
    */

    $statusName = 'Received';

    $historyStatement = $conn->prepare(
        "
        INSERT INTO phcc_status_history
        (
            request_id,
            status_name,
            changed_by
        )
        VALUES
        (
            ?,
            ?,
            ?
        )
        "
    );

    if (!$historyStatement) {
        throw new Exception(
            'Could not prepare status history: ' .
            $conn->error
        );
    }

    $historyStatement->bind_param(
        'isi',
        $requestId,
        $statusName,
        $userId
    );

    if (!$historyStatement->execute()) {
        throw new Exception(
            'Could not save status history: ' .
            $historyStatement->error
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Notify every active Admin and CSSD user
    |--------------------------------------------------------------------------
    */

    $phccDepartmentId = mobile_phcc_department_id($conn);

    $urgencyText = $isUrgent === 'Yes'
        ? 'Urgent '
        : '';

    $notificationMessage =
        'New ' .
        $urgencyText .
        'PHCC request #' .
        $requestId .
        ' from ' .
        $centerName .
        ', clinic ' .
        $clinicNumber .
        ', submitted by ' .
        $submittedName .
        '.';

    $pushRecipients = createAdminAndCssdNotifications(
        $conn,
        'phcc',
        $requestId,
        $notificationMessage,
        null,
        $phccDepartmentId
    );


    /*
    |--------------------------------------------------------------------------
    | Commit transaction
    |--------------------------------------------------------------------------
    */

    mysqli_commit($conn);

    pushNotificationToUsers(
        $pushRecipients,
        '🔔 New PHCC Request',
        $notificationMessage,
        [
            'screen' => 'RequestDetails',
            'requestType' => 'phcc',
            'requestId' => $requestId
        ]
    );

    mobile_json([
        'status' => 'success',
        'message' => 'PHCC request submitted successfully.',
        'request_type' => 'phcc',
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

?>