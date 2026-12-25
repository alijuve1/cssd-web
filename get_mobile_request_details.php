<?php
require_once 'config.php';
require_once 'mobile_api_common.php';

$userId = (int) ($_GET['user_id'] ?? 0);
$type = trim((string) ($_GET['request_type'] ?? ''));
$id = (int) ($_GET['request_id'] ?? 0);
$phccCenterId = (int) ($_GET['phcc_center_id'] ?? 0);
$clinicNumber = trim((string) ($_GET['clinic_number'] ?? ''));
$user = mobile_user($conn, $userId);
$canProcess = mobile_can_process($user);

if ($type === 'hospital') {
    $stmt = $conn->prepare(
        "SELECT i.*, d.department_name, us.full_name AS submitted_by_name
         FROM instruments i
         JOIN departments d ON i.department_id = d.department_id
         JOIN users us ON i.received_by = us.user_id
         WHERE i.instrument_id = ?
         LIMIT 1"
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $request = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $ownsRequest = $request && (int) $request['department_id'] === (int) $user['department_id'];
    if (!$request || (!$canProcess && !$ownsRequest)) {
        mobile_json(['status' => 'error', 'message' => 'Not found or access denied.'], 404);
    }

    $historyStmt = $conn->prepare(
        "SELECT st.status_name AS status, st.updated_at AS changed_at, us.full_name AS changed_by
         FROM statuses st
         JOIN users us ON st.updated_by = us.user_id
         WHERE st.instrument_id = ?
         ORDER BY st.updated_at"
    );
    $historyStmt->bind_param('i', $id);
    $historyStmt->execute();
    $history = $historyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $historyStmt->close();

    $issueStmt = $conn->prepare(
        "SELECT dr.report_type AS issue_type, dr.damage_comment AS description,
                dr.recorded_at, us.full_name AS recorded_by
         FROM damage_records dr
         JOIN users us ON dr.recorded_by = us.user_id
         WHERE dr.instrument_id = ?
         ORDER BY dr.recorded_at DESC"
    );
    $issueStmt->bind_param('i', $id);
    $issueStmt->execute();
    $issues = $issueStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $issueStmt->close();

    $collectionStmt = $conn->prepare(
        "SELECT cr.collection_id, cr.collected_at,
                co.full_name AS collected_by, cssd.full_name AS handed_over_by
         FROM collection_records cr
         LEFT JOIN users co ON cr.collected_by = co.user_id
         JOIN users cssd ON cr.handed_over_by = cssd.user_id
         WHERE cr.instrument_id = ?
         ORDER BY cr.collected_at DESC
         LIMIT 1"
    );
    $collectionStmt->bind_param('i', $id);
    $collectionStmt->execute();
    $collection = $collectionStmt->get_result()->fetch_assoc();
    $collectionStmt->close();

    $currentStatus = trim((string) $request['current_status']);
    $canConfirmCollection = !$canProcess
        && $matchesPhccContext
        && strcasecmp($currentStatus, 'Ready') === 0
        && !$collection;

    mobile_json([
        'status' => 'success',
        'request' => [
            'request_type' => 'hospital',
            'request_id' => (int) $request['instrument_id'],
            'title' => $request['instrument_name'],
            'location_name' => $request['department_name'],
            'clinic_number' => null,
            'current_status' => $currentStatus,
            'is_urgent' => $request['is_urgent'] === 'Yes',
            'submitted_by_name' => $request['submitted_by_name'],
            'created_at' => $request['created_at'],
            'remarks' => $request['remarks'] ?? '',
            'items' => [[
                'instrument_name' => $request['instrument_name'],
                'quantity' => 1,
                'item_notes' => $request['remarks'] ?? ''
            ]],
            'history' => $history,
            'issues' => $issues,
            'collection' => $collection,
            'can_confirm_collection' => $canConfirmCollection
        ]
    ]);
}

if ($type === 'phcc') {
    $stmt = $conn->prepare(
        "SELECT pr.*, pc.center_name
         FROM phcc_requests pr
         JOIN phcc_centers pc ON pr.center_id = pc.center_id
         WHERE pr.request_id = ?
         LIMIT 1"
    );
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $request = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $ownsRequest = $request && (int) $request['submitted_by'] === $userId;
    $matchesPhccContext = $request
        && $phccCenterId > 0
        && $clinicNumber !== ''
        && (int) $request['center_id'] === $phccCenterId
        && strcasecmp(trim((string) $request['clinic_number']), $clinicNumber) === 0;

    if (!$request || (!$canProcess && !$matchesPhccContext)) {
        mobile_json(['status' => 'error', 'message' => 'Select the PHCC center and clinic that belong to this request first.'], 403);
    }

    $itemStmt = $conn->prepare(
        "SELECT instrument_name, quantity, item_notes
         FROM phcc_request_items
         WHERE request_id = ?
         ORDER BY row_number"
    );
    $itemStmt->bind_param('i', $id);
    $itemStmt->execute();
    $items = $itemStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itemStmt->close();

    $historyStmt = $conn->prepare(
        "SELECT ph.status_name AS status, ph.changed_at, us.full_name AS changed_by
         FROM phcc_status_history ph
         JOIN users us ON ph.changed_by = us.user_id
         WHERE ph.request_id = ?
         ORDER BY ph.changed_at"
    );
    $historyStmt->bind_param('i', $id);
    $historyStmt->execute();
    $history = $historyStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $historyStmt->close();

    $issueStmt = $conn->prepare(
        "SELECT ir.report_type AS issue_type, ir.issue_comment AS description,
                ir.recorded_at, us.full_name AS recorded_by
         FROM phcc_issue_reports ir
         JOIN users us ON ir.recorded_by = us.user_id
         WHERE ir.request_id = ?
         ORDER BY ir.recorded_at DESC"
    );
    $issueStmt->bind_param('i', $id);
    $issueStmt->execute();
    $issues = $issueStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $issueStmt->close();

    $collectionStmt = $conn->prepare(
        "SELECT pcr.phcc_collection_id AS collection_id, pcr.collected_at,
                pcr.collected_by_name AS collected_by, us.full_name AS handed_over_by
         FROM phcc_collection_records pcr
         JOIN users us ON pcr.handed_over_by = us.user_id
         WHERE pcr.request_id = ?
         ORDER BY pcr.collected_at DESC
         LIMIT 1"
    );
    $collectionStmt->bind_param('i', $id);
    $collectionStmt->execute();
    $collection = $collectionStmt->get_result()->fetch_assoc();
    $collectionStmt->close();

    $currentStatus = trim((string) $request['request_status']);
    $canConfirmCollection = !$canProcess
        && $ownsRequest
        && strcasecmp($currentStatus, 'Ready') === 0
        && !$collection;

    mobile_json([
        'status' => 'success',
        'request' => [
            'request_type' => 'phcc',
            'request_id' => (int) $request['request_id'],
            'title' => 'PHCC Request #' . (int) $request['request_id'],
            'location_name' => $request['center_name'],
            'clinic_number' => $request['clinic_number'],
            'current_status' => $currentStatus,
            'is_urgent' => $request['is_urgent'] === 'Yes',
            'submitted_by_name' => $request['submitted_name'],
            'created_at' => $request['created_at'],
            'remarks' => $request['remarks'] ?? '',
            'items' => $items,
            'history' => $history,
            'issues' => $issues,
            'collection' => $collection,
            'can_confirm_collection' => $canConfirmCollection
        ]
    ]);
}

mobile_json(['status' => 'error', 'message' => 'Invalid request type.'], 422);
