<?php

ob_start();
include "config.php";

/*
|--------------------------------------------------------------------------
| API headers
|--------------------------------------------------------------------------
*/

header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("ngrok-skip-browser-warning: 69420");


/*
|--------------------------------------------------------------------------
| Handle preflight request
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit();
}


/*
|--------------------------------------------------------------------------
| Only allow POST requests
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    http_response_code(405);

    echo json_encode([
        "status" => "error",
        "message" => "Only POST requests are allowed."
    ]);

    exit();
}


/*
|--------------------------------------------------------------------------
| Read JSON or normal POST data
|--------------------------------------------------------------------------
*/

$json_input = file_get_contents("php://input");

$data = json_decode($json_input, true);

if (!is_array($data) || empty($data)) {
    $data = $_POST;
}


/*
|--------------------------------------------------------------------------
| Get submitted values
|--------------------------------------------------------------------------
*/

$request_id = 0;

if (isset($data["request_id"])) {

    $request_id = (int) $data["request_id"];

} elseif (isset($data["instrument_id"])) {

    $request_id = (int) $data["instrument_id"];
}

$requested_status = trim(
    $data["status"] ?? ""
);

$remarks = trim(
    $data["remarks"] ?? ""
);

$user_id = (int) (
    $data["user_id"] ?? 0
);

$role_id = (int) (
    $data["role_id"] ?? 0
);


/*
|--------------------------------------------------------------------------
| Expected cycle time
|--------------------------------------------------------------------------
*/

$expected_time = 0;

if (
    isset($data["expected_cycle_time"]) &&
    $data["expected_cycle_time"] !== null &&
    $data["expected_cycle_time"] !== ""
) {

    $expected_time = (int) preg_replace(
        "/[^0-9]/",
        "",
        (string) $data["expected_cycle_time"]
    );
}


/*
|--------------------------------------------------------------------------
| Validate request ID
|--------------------------------------------------------------------------
*/

if ($request_id <= 0) {

    http_response_code(400);

    echo json_encode([
        "status" => "error",
        "message" => "Missing or invalid request ID."
    ]);

    exit();
}


/*
|--------------------------------------------------------------------------
| Validate status
|--------------------------------------------------------------------------
*/

if ($requested_status === "") {

    http_response_code(400);

    echo json_encode([
        "status" => "error",
        "message" => "Missing status value."
    ]);

    exit();
}


/*
|--------------------------------------------------------------------------
| Validate user ID
|--------------------------------------------------------------------------
*/

if ($user_id <= 0) {

    http_response_code(400);

    echo json_encode([
        "status" => "error",
        "message" => "User ID is required to update the request."
    ]);

    exit();
}


/*
|--------------------------------------------------------------------------
| Load user and confirm Admin or CSSD role
|--------------------------------------------------------------------------
| We read the role from the database instead of trusting only the role_id
| sent by the mobile application.
|--------------------------------------------------------------------------
*/

$user_statement = $conn->prepare(
    "
    SELECT
        user_id,
        role_id,
        full_name
    FROM users
    WHERE user_id = ?
    LIMIT 1
    "
);

if (!$user_statement) {

    http_response_code(500);

    echo json_encode([
        "status" => "error",
        "message" => "Could not prepare user verification: "
            . $conn->error
    ]);

    exit();
}

$user_statement->bind_param(
    "i",
    $user_id
);

$user_statement->execute();

$user_result = $user_statement->get_result();

$user = $user_result->fetch_assoc();

if (!$user) {

    http_response_code(404);

    echo json_encode([
        "status" => "error",
        "message" => "The user account was not found."
    ]);

    exit();
}

$database_role_id = (int) $user["role_id"];

/*
| role_id 1 = Admin
| role_id 2 = CSSD staff
*/

if (
    $database_role_id !== 1 &&
    $database_role_id !== 2
) {

    http_response_code(403);

    echo json_encode([
        "status" => "error",
        "message" => "Only Admin or CSSD staff can update request statuses."
    ]);

    exit();
}


/*
|--------------------------------------------------------------------------
| Allowed statuses from the mobile application
|--------------------------------------------------------------------------
*/

$valid_statuses = [
    "Received",
    "Processing",
    "In the Washer",
    "Packing",
    "In the Steam",
    "Ready",
    "Collected",
    "Damaged"
];

if (!in_array(
    $requested_status,
    $valid_statuses,
    true
)) {

    http_response_code(400);

    echo json_encode([
        "status" => "error",
        "message" => "Invalid status value."
    ]);

    exit();
}


/*
|--------------------------------------------------------------------------
| Automatically complete requests marked Ready from the app
|--------------------------------------------------------------------------
| The user selects Ready in the app.
|
| The database saves Collected so the request disappears from website pages
| that hide collected requests.
|
| No collection record is created.
| No collector name is required.
|--------------------------------------------------------------------------
*/

$database_status = $requested_status;

$was_automatically_completed = false;

if ($requested_status === "Ready") {

    $database_status = "Collected";

    $was_automatically_completed = true;
}


/*
|--------------------------------------------------------------------------
| Confirm the PHCC request exists
|--------------------------------------------------------------------------
*/

$request_statement = $conn->prepare(
    "
    SELECT
        request_id,
        request_status
    FROM phcc_requests
    WHERE request_id = ?
      AND COALESCE(is_deleted, 0) = 0
    LIMIT 1
    "
);

if (!$request_statement) {

    http_response_code(500);

    echo json_encode([
        "status" => "error",
        "message" => "Could not prepare request verification: "
            . $conn->error
    ]);

    exit();
}

$request_statement->bind_param(
    "i",
    $request_id
);

$request_statement->execute();

$request_result = $request_statement->get_result();

$request = $request_result->fetch_assoc();

if (!$request) {

    http_response_code(404);

    echo json_encode([
        "status" => "error",
        "message" => "No matching active PHCC request was found."
    ]);

    exit();
}


/*
|--------------------------------------------------------------------------
| Begin transaction
|--------------------------------------------------------------------------
*/

mysqli_begin_transaction($conn);

try {

    /*
    |--------------------------------------------------------------------------
    | Update main request
    |--------------------------------------------------------------------------
    */

    $update_statement = $conn->prepare(
        "
        UPDATE phcc_requests
        SET
            request_status = ?,
            expected_cycle_time = ?,
            remarks = ?
        WHERE request_id = ?
          AND COALESCE(is_deleted, 0) = 0
        "
    );

    if (!$update_statement) {
        throw new Exception(
            "Could not prepare the request update: "
            . $conn->error
        );
    }

    $update_statement->bind_param(
        "sisi",
        $database_status,
        $expected_time,
        $remarks,
        $request_id
    );

    if (!$update_statement->execute()) {
        throw new Exception(
            "Could not update the PHCC request: "
            . $update_statement->error
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Save history
    |--------------------------------------------------------------------------
    | When Ready is selected, save both:
    |
    | 1. Ready
    | 2. Collected
    |
    | This preserves evidence that the app user marked it Ready before it was
    | automatically completed.
    |--------------------------------------------------------------------------
    */

    $history_statement = $conn->prepare(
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

    if (!$history_statement) {
        throw new Exception(
            "Could not prepare status history: "
            . $conn->error
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Add Ready history when Ready was selected
    |--------------------------------------------------------------------------
    */

    if ($was_automatically_completed) {

        $ready_status = "Ready";

        $history_statement->bind_param(
            "isi",
            $request_id,
            $ready_status,
            $user_id
        );

        if (!$history_statement->execute()) {
            throw new Exception(
                "Could not save the Ready history record: "
                . $history_statement->error
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Add automatic Collected history
        |--------------------------------------------------------------------------
        */

        $collected_status = "Collected";

        $history_statement->bind_param(
            "isi",
            $request_id,
            $collected_status,
            $user_id
        );

        if (!$history_statement->execute()) {
            throw new Exception(
                "Could not save the automatic completion history: "
                . $history_statement->error
            );
        }

    } else {

        /*
        |--------------------------------------------------------------------------
        | Normal history for all other statuses
        |--------------------------------------------------------------------------
        */

        $history_statement->bind_param(
            "isi",
            $request_id,
            $database_status,
            $user_id
        );

        if (!$history_statement->execute()) {
            throw new Exception(
                "Could not save status history: "
                . $history_statement->error
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Commit
    |--------------------------------------------------------------------------
    */

    mysqli_commit($conn);


    /*
    |--------------------------------------------------------------------------
    | Success response
    |--------------------------------------------------------------------------
    */

    if ($was_automatically_completed) {

        echo json_encode([
            "status" => "success",
            "message" =>
                "The request was marked Ready and automatically completed. "
                . "It will no longer appear on the active website dashboard.",
            "request_id" => $request_id,
            "selected_status" => "Ready",
            "saved_status" => "Collected",
            "automatically_completed" => true
        ]);

    } else {

        echo json_encode([
            "status" => "success",
            "message" => "The request status was updated successfully.",
            "request_id" => $request_id,
            "selected_status" => $requested_status,
            "saved_status" => $database_status,
            "automatically_completed" => false
        ]);
    }

} catch (Throwable $exception) {

    mysqli_rollback($conn);

    http_response_code(500);

    echo json_encode([
        "status" => "error",
        "message" => $exception->getMessage()
    ]);
}

ob_end_flush();
exit();

?>