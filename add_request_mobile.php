<?php
ob_start();

// Enable error reporting to prevent silent 500 crashes
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include "config.php"; 

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");

$json_input = file_get_contents("php://input");
$data = json_decode($json_input, true);

if (empty($data)) {
    $data = $_POST;
}

// 1. Resolve User ID (Fallback to User ID 1 if missing)
$user_id = isset($data['user_id']) ? (int)$data['user_id'] : 0;
if ($user_id <= 0) {
    $fallback_user_query = mysqli_query($conn, "SELECT user_id FROM users ORDER BY user_id ASC LIMIT 1");
    if ($fallback_user_query && mysqli_num_rows($fallback_user_query) > 0) {
        $fallback_user = mysqli_fetch_assoc($fallback_user_query);
        $user_id = (int)$fallback_user['user_id'];
    } else {
        $user_id = 1;
    }
}

// 2. Resolve Center ID (Fallback to Center ID 1 if missing)
$center_id = isset($data['center_id']) ? (int)$data['center_id'] : 0;
if ($center_id <= 0) {
    $dept_or_center_name = isset($data['department_name']) ? trim($data['department_name']) : '';
    if (!empty($dept_or_center_name)) {
        $safe_name = mysqli_real_escape_string($conn, $dept_or_center_name);
        $center_lookup = mysqli_query($conn, "SELECT center_id FROM phcc_centers WHERE center_name LIKE '%$safe_name%' LIMIT 1");
        if ($center_lookup && mysqli_num_rows($center_lookup) > 0) {
            $row = mysqli_fetch_assoc($center_lookup);
            $center_id = (int)$row['center_id'];
        }
    }
    if ($center_id <= 0) {
        $first_center_query = mysqli_query($conn, "SELECT center_id FROM phcc_centers ORDER BY center_id ASC LIMIT 1");
        if ($first_center_query && mysqli_num_rows($first_center_query) > 0) {
            $first_center = mysqli_fetch_assoc($first_center_query);
            $center_id = (int)$first_center['center_id'];
        } else {
            $center_id = 1;
        }
    }
}

// 3. Resolve Clinic Number
$clinic_number = isset($data['clinic_number']) ? trim($data['clinic_number']) : '';
if (empty($clinic_number)) {
    $clinic_number = "Mobile Clinic 1";
}

// 4. Resolve Urgency Level
$is_urgent = 'No';
if (isset($data['is_urgent']) && $data['is_urgent'] === 'Yes') {
    $is_urgent = 'Yes';
} elseif (isset($data['urgency']) && (strtolower($data['urgency']) === 'urgent' || strtolower($data['urgency']) === 'high')) {
    $is_urgent = 'Yes';
}

// 5. Resolve Instrument Items Array
$items = isset($data['items']) ? $data['items'] : [];
$remarks = isset($data['remarks']) ? trim($data['remarks']) : '';

if (empty($items) && isset($data['instrument_name']) && !empty(trim($data['instrument_name']))) {
    $items = [
        [
            "instrument_name" => trim($data['instrument_name']),
            "quantity" => 1,
            "item_notes" => ""
        ]
    ];
}

if (empty($items)) {
    echo json_encode(["status" => "error", "message" => "At least one instrument name is required to save a request."]);
    exit();
}

$user_query = mysqli_query($conn, "SELECT full_name FROM users WHERE user_id = $user_id LIMIT 1");
if ($user_query && mysqli_num_rows($user_query) > 0) {
    $user_row = mysqli_fetch_assoc($user_query);
    $submitted_name = $user_row['full_name'];
} else {
    $submitted_name = "Mobile App User";
}

mysqli_begin_transaction($conn);

try {
    $safe_submitted_name = mysqli_real_escape_string($conn, $submitted_name);
    $safe_clinic_number  = mysqli_real_escape_string($conn, $clinic_number);
    $safe_is_urgent      = mysqli_real_escape_string($conn, $is_urgent);
    $safe_remarks        = mysqli_real_escape_string($conn, $remarks);

    // A. Insert main Request row
    $request_sql = "INSERT INTO phcc_requests 
                    (center_id, submitted_by, submitted_name, clinic_number, is_urgent, remarks, request_status) 
                    VALUES 
                    ($center_id, $user_id, '$safe_submitted_name', '$safe_clinic_number', '$safe_is_urgent', '$safe_remarks', 'Received')";
    
    if (!mysqli_query($conn, $request_sql)) {
        throw new Exception("Error saving request parent row: " . mysqli_error($conn));
    }
    
    $request_id = mysqli_insert_id($conn);

    // B. Log initial history (No 'notes' column exists here, so we only insert request_id, status_name, and changed_by)
    $history_sql = "INSERT INTO phcc_status_history (request_id, status_name, changed_by) 
                    VALUES ($request_id, 'Received', $user_id)";
    
    if (!mysqli_query($conn, $history_sql)) {
        throw new Exception("Error writing status tracker: " . mysqli_error($conn));
    }

    // C. Insert items
    $row_count = 1;
    foreach ($items as $item) {
        $instrument_name = isset($item['instrument_name']) ? trim($item['instrument_name']) : '';
        $quantity        = isset($item['quantity']) ? (int)$item['quantity'] : 1;
        $item_notes      = isset($item['item_notes']) ? trim($item['item_notes']) : '';

        if (empty($instrument_name)) {
            continue;
        }

        if ($quantity <= 0) {
            $quantity = 1;
        }

        $safe_instrument_name = mysqli_real_escape_string($conn, $instrument_name);
        $safe_item_notes      = mysqli_real_escape_string($conn, $item_notes);

        $item_sql = "INSERT INTO phcc_request_items (request_id, row_number, instrument_name, quantity, item_notes) 
                     VALUES ($request_id, $row_count, '$safe_instrument_name', $quantity, '$safe_item_notes')";
        
        if (!mysqli_query($conn, $item_sql)) {
            throw new Exception("Error saving item #$row_count: " . mysqli_error($conn));
        }
        
        $row_count++;
    }

    mysqli_commit($conn);

    echo json_encode([
        "status" => "success",
        "message" => "Sterilization request successfully saved!",
        "request_id" => $request_id
    ]);

} catch (Exception $e) {
    mysqli_rollback($conn);
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}

ob_end_flush();
exit();
?>