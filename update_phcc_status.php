<?php

session_start();

include "config.php";

require_once "notification_helper.php";


/*
|--------------------------------------------------------------------------
| Check login
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user_id"])) {

    header("Location: login.php");

    exit();
}


$user_id = (int) ($_SESSION["user_id"] ?? 0);

$role_id = (int) ($_SESSION["role_id"] ?? 0);


$is_admin = ($role_id === 1);

$is_cssd = ($role_id === 2);


/*
|--------------------------------------------------------------------------
| Only Admin and CSSD can update PHCC statuses
|--------------------------------------------------------------------------
*/

if (!$is_admin && !$is_cssd) {

    die(
        "Access denied. Only CSSD staff or Admin can update PHCC sterilization status."
    );
}


/*
|--------------------------------------------------------------------------
| Validate PHCC request ID
|--------------------------------------------------------------------------
*/

if (
    !isset($_GET["id"]) ||
    !is_numeric($_GET["id"])
) {

    die("Invalid PHCC request ID.");
}


$request_id = (int) $_GET["id"];


/*
|--------------------------------------------------------------------------
| Load PHCC request
|--------------------------------------------------------------------------
*/

$request_statement = $conn->prepare(
    "
    SELECT
        phcc_requests.request_id,
        phcc_requests.request_status,
        phcc_requests.is_urgent,
        phcc_requests.clinic_number,
        phcc_requests.remarks,
        phcc_requests.created_at,
        phcc_requests.submitted_by,
        phcc_requests.center_id,
        phcc_centers.center_name,
        departments.department_id AS phcc_department_id
    FROM phcc_requests
    JOIN phcc_centers
        ON phcc_requests.center_id = phcc_centers.center_id
    JOIN departments
        ON LOWER(departments.department_name) = 'phcc'
    WHERE phcc_requests.request_id = ?
    LIMIT 1
    "
);


if (!$request_statement) {

    die(
        "PHCC request preparation error: "
        . $conn->error
    );
}


$request_statement->bind_param(
    "i",
    $request_id
);


$request_statement->execute();


$request_result = $request_statement->get_result();


$request = $request_result->fetch_assoc();


if (!$request) {

    die("PHCC request was not found.");
}


/*
|--------------------------------------------------------------------------
| Allowed lifecycle statuses
|--------------------------------------------------------------------------
| CSSD can update the request only until Ready.
| CSSD cannot mark the request as Collected.
|--------------------------------------------------------------------------
*/

$allowed_statuses = [

    "Received",

    "In the Washer",

    "Packing",

    "In the Steam",

    "Ready"

];


$message = "";

$message_type = "";


/*
|--------------------------------------------------------------------------
| Process status update
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {


    $new_status = trim(
        $_POST["request_status"] ?? ""
    );


    /*
    |--------------------------------------------------------------------------
    | Validate selected status
    |--------------------------------------------------------------------------
    */

    if (
        !in_array(
            $new_status,
            $allowed_statuses,
            true
        )
    ) {

        $message = "Please select a valid status.";

        $message_type = "danger";


    } elseif (
        $new_status === $request["request_status"]
    ) {

        $message =
            "This request is already in the selected status.";

        $message_type = "warning";


    } elseif (
        $request["request_status"] === "Collected"
    ) {

        $message =
            "This request has already been collected and cannot be updated.";

        $message_type = "danger";


    } elseif (
        $request["request_status"] === "Ready"
    ) {

        $message =
            "This request is waiting for the PHCC user to confirm collection.";

        $message_type = "warning";


    } else {


        /*
        |--------------------------------------------------------------------------
        | Begin database transaction
        |--------------------------------------------------------------------------
        */

        mysqli_begin_transaction($conn);


        try {


            /*
            |--------------------------------------------------------------------------
            | Update current PHCC request status
            |--------------------------------------------------------------------------
            */

            $update_statement = $conn->prepare(
                "
                UPDATE phcc_requests
                SET request_status = ?
                WHERE request_id = ?
                "
            );


            if (!$update_statement) {

                throw new Exception(
                    "Could not prepare status update: "
                    . $conn->error
                );
            }


            $update_statement->bind_param(
                "si",
                $new_status,
                $request_id
            );


            if (!$update_statement->execute()) {

                throw new Exception(
                    "Could not update PHCC status: "
                    . $update_statement->error
                );
            }


            $update_statement->close();


            /*
            |--------------------------------------------------------------------------
            | Insert PHCC status history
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


            $history_statement->bind_param(
                "isi",
                $request_id,
                $new_status,
                $user_id
            );


            if (!$history_statement->execute()) {

                throw new Exception(
                    "Could not save status history: "
                    . $history_statement->error
                );
            }


            $history_statement->close();
                        /*
            |--------------------------------------------------------------------------
            | Notify PHCC users when request is Ready
            |--------------------------------------------------------------------------
            */

            $phcc_creator_id =
                (int) $request["submitted_by"];

            $phcc_department_id =
                (int) $request["phcc_department_id"];


            if ($new_status === "Ready") {

                $notification_message =
                    "Your PHCC sterilization request #"
                    . $request_id
                    . " from "
                    . $request["center_name"]
                    . " is ready for collection.";


                $phcc_user_ids = [];
                $phcc_users_statement = $conn->prepare(
                    "SELECT user_id FROM users
                     WHERE role_id = 3
                       AND department_id = ?
                       AND LOWER(account_status) = 'active'"
                );
                if (!$phcc_users_statement) {
                    throw new Exception("Could not load PHCC notification recipients: " . $conn->error);
                }
                $phcc_users_statement->bind_param("i", $phcc_department_id);
                $phcc_users_statement->execute();
                $phcc_users_result = $phcc_users_statement->get_result();

                while ($phcc_user_row = $phcc_users_result->fetch_assoc()) {
                    $recipient_id = (int) $phcc_user_row["user_id"];
                    $phcc_user_ids[] = $recipient_id;
                    createUserNotification(
                        $conn,
                        $recipient_id,
                        "phcc",
                        $request_id,
                        $notification_message,
                        null,
                        $phcc_department_id
                    );
                }
                $phcc_users_statement->close();
            }


            /*
            |--------------------------------------------------------------------------
            | Commit transaction
            |--------------------------------------------------------------------------
            */

            mysqli_commit($conn);


            /*
            |--------------------------------------------------------------------------
            | Send mobile push notification
            |--------------------------------------------------------------------------
            */

            if ($new_status === "Ready") {

                pushNotificationToUsers(
                    $phcc_user_ids,
                    "🟢 PHCC Request Ready",
                    $notification_message,
                    [
                        "screen" => "RequestDetails",
                        "requestType" => "phcc",
                        "requestId" => $request_id,
                        "phccCenterId" => (int) $request["center_id"],
                        "clinicNumber" => (string) $request["clinic_number"]
                    ]
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Redirect
            |--------------------------------------------------------------------------
            */

            header(

                "Location: phcc_request_details.php?id="
                . $request_id
                . "&update_success=1"

            );

            exit();


        } catch (Throwable $exception) {

            mysqli_rollback($conn);

            $message =
                "Database error: "
                . $exception->getMessage();

            $message_type = "danger";

        }

    }

}


/*
|--------------------------------------------------------------------------
| Load instruments in this request
|--------------------------------------------------------------------------
*/

$items_statement = $conn->prepare(

    "
    SELECT
        instrument_name,
        quantity,
        item_notes
    FROM phcc_request_items
    WHERE request_id = ?
    ORDER BY row_number ASC
    "

);


if (!$items_statement) {

    die(

        "PHCC instruments preparation error: "

        . $conn->error

    );

}


$items_statement->bind_param(

    "i",

    $request_id

);


$items_statement->execute();


$items_result = $items_statement->get_result();

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>

    Update PHCC Request Status

</title>

<link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
>

</head>

<body class="bg-light">

<?php include "navbar.php"; ?>


<div
    class="container mt-4 mb-5"
    style="max-width:900px;"
>

<div class="mb-3">

<a
    href="phcc_dashboard.php"
    class="btn btn-secondary"
>

← Back to PHCC Dashboard

</a>

</div>


<?php if ($message != "") { ?>

<div
    class="alert alert-<?php
    echo htmlspecialchars($message_type);
    ?>"
>

<?php
echo htmlspecialchars($message);
?>

</div>

<?php } ?>


<div class="card shadow border-warning mb-4">

<div class="card-header bg-warning text-dark">

<h3 class="mb-1">

Update Lifecycle Phase

</h3>

<span class="badge bg-dark">

Request #<?php echo $request_id; ?>

</span>

</div>

<div class="card-body">

<form method="POST">

<div class="mb-4">

<label
    for="requestStatus"
    class="form-label fw-bold"
>

Select New Status

</label>

<select
    id="requestStatus"
    name="request_status"
    class="form-select form-select-lg border-primary"
    required
>
<?php foreach ($allowed_statuses as $status_option) { ?>

<option
    value="<?php echo htmlspecialchars($status_option); ?>"
    <?php
    if ($request["request_status"] === $status_option) {
        echo "selected";
    }
    ?>
>
    <?php echo htmlspecialchars($status_option); ?>
</option>

<?php } ?>

</select>

<div class="form-text mt-2">

CSSD can update the request until it reaches
<strong>Ready</strong>.

After that, the PHCC user must confirm collection.

</div>

</div>


<div class="d-flex gap-2 flex-wrap">

<button
    type="submit"
    class="btn btn-warning btn-lg"
>

Update Status

</button>


<a
    href="phcc_request_details.php?id=<?php
    echo $request_id;
    ?>"
    class="btn btn-outline-secondary btn-lg"
>

Cancel

</a>

</div>

</form>

</div>

</div>


<div class="card shadow mb-4">

<div class="card-header bg-primary text-white">

<h4 class="mb-0">

Request Information

</h4>

</div>

<div class="card-body">

<div class="row">

<div class="col-md-6 mb-3">

<strong>PHCC Center:</strong>

<br>

<?php
echo htmlspecialchars(
    $request["center_name"]
);
?>

</div>


<div class="col-md-6 mb-3">

<strong>Clinic Number:</strong>

<br>

<?php
echo htmlspecialchars(
    $request["clinic_number"]
);
?>

</div>


<div class="col-md-6 mb-3">

<strong>Current Status:</strong>

<br>

<span class="badge bg-info text-dark">

<?php
echo htmlspecialchars(
    $request["request_status"]
);
?>

</span>

</div>


<div class="col-md-6 mb-3">

<strong>Urgent:</strong>

<br>

<?php if ($request["is_urgent"] === "Yes") { ?>

<span class="badge bg-danger">

Yes

</span>

<?php } else { ?>

<span class="badge bg-secondary">

No

</span>

<?php } ?>

</div>


<div class="col-md-6 mb-3">

<strong>Created At:</strong>

<br>

<?php
echo htmlspecialchars(
    $request["created_at"]
);
?>

</div>


<div class="col-md-6 mb-3">

<strong>Submitted By User ID:</strong>

<br>

<?php
echo (int) $request["submitted_by"];
?>

</div>


<div class="col-12 mb-3">

<strong>Remarks:</strong>

<br>

<?php

if (
    isset($request["remarks"]) &&
    trim($request["remarks"]) !== ""
) {

    echo nl2br(
        htmlspecialchars(
            $request["remarks"]
        )
    );

} else {

    echo '<span class="text-muted">No remarks</span>';

}

?>

</div>

</div>

</div>

</div>


<div class="card shadow">

<div class="card-header bg-dark text-white">

<h4 class="mb-0">

Requested Instruments

</h4>

</div>

<div class="card-body">

<div class="table-responsive">

<table class="table table-bordered table-striped align-middle">

<thead class="table-dark">

<tr>

<th style="width:70px;">

#

</th>

<th>

Instrument Name

</th>

<th style="width:120px;">

Quantity

</th>

<th>

Item Notes

</th>

</tr>

</thead>

<tbody>

<?php

$item_number = 1;

$has_items = false;

while ($item = $items_result->fetch_assoc()) {

    $has_items = true;

?>

<tr>

<td>

<?php echo $item_number; ?>

</td>

<td>

<?php
echo htmlspecialchars(
    $item["instrument_name"]
);
?>

</td>

<td>

<?php
echo (int) $item["quantity"];
?>

</td>

<td>

<?php

if (
    isset($item["item_notes"]) &&
    trim($item["item_notes"]) !== ""
) {

    echo nl2br(
        htmlspecialchars(
            $item["item_notes"]
        )
    );

} else {

    echo '<span class="text-muted">—</span>';

}

?>

</td>

</tr>

<?php

    $item_number++;

}

?>

<?php if (!$has_items) { ?>

<tr>

<td
    colspan="4"
    class="text-center text-muted py-4"
>

No instruments were found for this request.

</td>

</tr>

<?php } ?>

</tbody>

</table>

</div>

</div>

</div>
</div>

</div>

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

</body>

</html>