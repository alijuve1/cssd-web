<?php
session_start();

include "config.php";
require_once "notification_helper.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$role_id = (int) ($_SESSION["role_id"] ?? 0);
$updated_by = (int) ($_SESSION["user_id"] ?? 0);

if (!in_array($role_id, [1, 2], true)) {
    die("Access denied. Only CSSD staff or Admin can update sterilization status.");
}

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    die("Invalid instrument ID.");
}

$instrument_id = (int) $_GET["id"];

$instrument_statement = $conn->prepare(
    "SELECT i.*, d.department_name
     FROM instruments i
     JOIN departments d ON i.department_id = d.department_id
     WHERE i.instrument_id = ?
     LIMIT 1"
);

if (!$instrument_statement) {
    die("Instrument error: " . $conn->error);
}

$instrument_statement->bind_param("i", $instrument_id);
$instrument_statement->execute();
$instrument = $instrument_statement->get_result()->fetch_assoc();
$instrument_statement->close();

if (!$instrument) {
    die("Instrument was not found.");
}

if ($instrument["current_status"] === "Collected") {
    die("This request has already been collected and cannot be updated.");
}

$allowed_statuses = [
    "Received",
    "In the Washer",
    "Packing",
    "In the Steam",
    "Ready"
];

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $new_status = trim($_POST["status"] ?? "");

    if (!in_array($new_status, $allowed_statuses, true)) {
        $message = "Please select a valid status.";
        $message_type = "danger";
    } elseif ($new_status === $instrument["current_status"]) {
        $message = "The instrument is already in this status.";
        $message_type = "warning";
    } elseif ($instrument["current_status"] === "Ready") {
        $message = "This request is already Ready. The department user must confirm collection.";
        $message_type = "warning";
    } else {
        $ready_recipient_ids = [];
        mysqli_begin_transaction($conn);

        try {
            $update_statement = $conn->prepare(
                "UPDATE instruments SET current_status = ? WHERE instrument_id = ?"
            );

            if (!$update_statement) {
                throw new Exception("Could not prepare status update: " . $conn->error);
            }

            $update_statement->bind_param("si", $new_status, $instrument_id);

            if (!$update_statement->execute()) {
                throw new Exception("Could not update status: " . $update_statement->error);
            }

            $update_statement->close();

            $history_statement = $conn->prepare(
                "INSERT INTO statuses (instrument_id, status_name, updated_by)
                 VALUES (?, ?, ?)"
            );

            if (!$history_statement) {
                throw new Exception("Could not prepare status history: " . $conn->error);
            }

            $history_statement->bind_param("isi", $instrument_id, $new_status, $updated_by);

            if (!$history_statement->execute()) {
                throw new Exception("Could not save status history: " . $history_statement->error);
            }

            $history_statement->close();

            if ($new_status === "Ready") {
                $notification_message = $instrument["instrument_name"] . " is ready for collection.";
                $instrument_department_id = (int) $instrument["department_id"];

                $users_statement = $conn->prepare(
                    "SELECT user_id
                     FROM users
                     WHERE department_id = ?
                       AND role_id NOT IN (1, 2)
                       AND LOWER(account_status) = 'active'"
                );

                if (!$users_statement) {
                    throw new Exception("Could not prepare department user query: " . $conn->error);
                }

                $users_statement->bind_param("i", $instrument_department_id);

                if (!$users_statement->execute()) {
                    throw new Exception("Could not load department users: " . $users_statement->error);
                }

                $users_result = $users_statement->get_result();

                while ($department_user = $users_result->fetch_assoc()) {
                    $department_user_id = (int) $department_user["user_id"];
                    $ready_recipient_ids[] = $department_user_id;

                    createUserNotification(
                        $conn,
                        $department_user_id,
                        "hospital",
                        $instrument_id,
                        $notification_message,
                        $instrument_id,
                        $instrument_department_id
                    );
                }

                $users_statement->close();
            }

            mysqli_commit($conn);

            if ($new_status === "Ready" && !empty($ready_recipient_ids)) {
                pushNotificationToUsers(
                    $ready_recipient_ids,
                    "Ready for Collection",
                    $instrument["instrument_name"] . " is ready for collection.",
                    [
                        "screen" => "RequestDetails",
                        "request_type" => "hospital",
                        "request_id" => $instrument_id,
                        "requestType" => "hospital",
                        "requestId" => $instrument_id,
                        "instrument_id" => $instrument_id
                    ]
                );
            }

            header("Location: view_instruments.php?filter=active&status_updated=1");
            exit();
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            $message = "Error: " . $exception->getMessage();
            $message_type = "danger";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Status</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php include "navbar.php"; ?>
<div class="container mt-5 mb-5" style="max-width: 800px;">
    <div class="card shadow">
        <div class="card-header bg-primary text-white">
            <h3 class="mb-0">Update Sterilization Status</h3>
        </div>
        <div class="card-body">
            <?php if ($message !== "") { ?>
                <div class="alert alert-<?php echo htmlspecialchars($message_type); ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php } ?>

            <div class="alert alert-light border">
                <p class="mb-1"><strong>Instrument / Set:</strong> <?php echo htmlspecialchars($instrument["instrument_name"]); ?></p>
                <p class="mb-1"><strong>Department:</strong> <?php echo htmlspecialchars($instrument["department_name"]); ?></p>
                <p class="mb-0"><strong>Current Status:</strong> <?php echo htmlspecialchars($instrument["current_status"]); ?></p>
            </div>

            <?php if ($instrument["current_status"] === "Ready") { ?>
                <div class="alert alert-success">
                    This request is Ready. CSSD must now wait for a department user to confirm collection.
                </div>
                <a href="view_instruments.php" class="btn btn-secondary">Back</a>
            <?php } else { ?>
                <form method="POST">
                    <div class="mb-3">
                        <label for="status" class="form-label">New Status</label>
                        <select name="status" id="status" class="form-select" required>
                            <option value="">Select status</option>
                            <?php foreach ($allowed_statuses as $status) { ?>
                                <option value="<?php echo htmlspecialchars($status); ?>" <?php echo $instrument["current_status"] === $status ? "selected" : ""; ?>>
                                    <?php echo htmlspecialchars($status); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Update Status</button>
                    <a href="view_instruments.php" class="btn btn-secondary">Cancel</a>
                </form>
            <?php } ?>
        </div>
    </div>
</div>
</body>
</html>
