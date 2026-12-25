<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) ($_SESSION["user_id"] ?? 0);
$role_id = (int) ($_SESSION["role_id"] ?? 0);
$department_id = (int) ($_SESSION["department_id"] ?? 0);

$role_name = "";
$role_stmt = $conn->prepare("SELECT r.role_name FROM users u LEFT JOIN roles r ON u.role_id = r.role_id WHERE u.user_id = ? LIMIT 1");
if ($role_stmt) {
    $role_stmt->bind_param("i", $user_id);
    $role_stmt->execute();
    $role_row = $role_stmt->get_result()->fetch_assoc();
    $role_name = strtolower(trim((string) ($role_row["role_name"] ?? "")));
    $role_stmt->close();
}
$is_admin = ($role_id === 1 || $role_name === "admin" || str_contains($role_name, "administrator"));
$is_cssd = ($role_id === 2 || str_contains($role_name, "cssd") || str_contains($role_name, "sterile"));

if ($is_admin || $is_cssd || $department_id <= 0) {
    die("Access denied. Only a user from the requesting department can confirm collection.");
}

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    die("Invalid instrument ID.");
}

$instrument_id = (int) $_GET["id"];
$message = "";
$message_type = "";

$instrument_statement = $conn->prepare(
    "SELECT i.*, d.department_name
     FROM instruments i
     JOIN departments d ON i.department_id = d.department_id
     WHERE i.instrument_id = ?
     LIMIT 1"
);

if (!$instrument_statement) {
    die("Instrument query error: " . $conn->error);
}

$instrument_statement->bind_param("i", $instrument_id);
$instrument_statement->execute();
$instrument = $instrument_statement->get_result()->fetch_assoc();
$instrument_statement->close();

if (!$instrument) {
    die("Instrument was not found.");
}

if ((int) $instrument["department_id"] !== $department_id) {
    die("Access denied. You can only confirm collection for your own department.");
}

if (!in_array(strtolower(trim((string) $instrument["current_status"])), ["ready", "ready for collection"], true)) {
    die("This instrument is not ready for collection.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    mysqli_begin_transaction($conn);

    try {
        $existing_statement = $conn->prepare(
            "SELECT collection_id FROM collection_records WHERE instrument_id = ? LIMIT 1"
        );
        $existing_statement->bind_param("i", $instrument_id);
        $existing_statement->execute();
        $already_collected = $existing_statement->get_result()->fetch_assoc();
        $existing_statement->close();

        if ($already_collected) {
            throw new Exception("Collection has already been confirmed.");
        }

        $handover_statement = $conn->prepare(
            "SELECT updated_by
             FROM statuses
             WHERE instrument_id = ? AND status_name = 'Ready'
             ORDER BY status_id DESC
             LIMIT 1"
        );
        $handover_statement->bind_param("i", $instrument_id);
        $handover_statement->execute();
        $handover_record = $handover_statement->get_result()->fetch_assoc();
        $handover_statement->close();

        $handed_over_by = (int) ($handover_record["updated_by"] ?? 0);

        if ($handed_over_by <= 0) {
            throw new Exception("CSSD handover information is missing. Ask CSSD to mark the request Ready again.");
        }

        $collection_statement = $conn->prepare(
            "INSERT INTO collection_records (instrument_id, collected_by, handed_over_by)
             VALUES (?, ?, ?)"
        );
        $collection_statement->bind_param("iii", $instrument_id, $user_id, $handed_over_by);

        if (!$collection_statement->execute()) {
            throw new Exception("Could not save the collection record: " . $collection_statement->error);
        }
        $collection_statement->close();

        $update_statement = $conn->prepare(
            "UPDATE instruments SET current_status = 'Collected'
             WHERE instrument_id = ? AND LOWER(TRIM(current_status)) IN ('ready', 'ready for collection')"
        );
        $update_statement->bind_param("i", $instrument_id);

        if (!$update_statement->execute() || $update_statement->affected_rows !== 1) {
            throw new Exception("Could not complete collection. The request status may have changed.");
        }
        $update_statement->close();

        $collected_status = "Collected";
        $history_statement = $conn->prepare(
            "INSERT INTO statuses (instrument_id, status_name, updated_by)
             VALUES (?, ?, ?)"
        );
        $history_statement->bind_param("isi", $instrument_id, $collected_status, $user_id);

        if (!$history_statement->execute()) {
            throw new Exception("Could not save collection history: " . $history_statement->error);
        }
        $history_statement->close();

        mysqli_commit($conn);
        header("Location: view_instruments.php?filter=active&collection_success=1");
        exit();
    } catch (Throwable $exception) {
        mysqli_rollback($conn);
        $message = $exception->getMessage();
        $message_type = "danger";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirm Collection</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php include "navbar.php"; ?>
<div class="container mt-5 mb-5" style="max-width:760px;">
    <div class="card shadow border-success">
        <div class="card-header bg-success text-white">
            <h3 class="mb-0">Confirm Collection</h3>
        </div>
        <div class="card-body">
            <?php if ($message !== "") { ?>
                <div class="alert alert-<?php echo htmlspecialchars($message_type); ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php } ?>

            <div class="alert alert-light border">
                <p class="mb-2"><strong>Instrument / Set:</strong> <?php echo htmlspecialchars($instrument["instrument_name"]); ?></p>
                <p class="mb-2"><strong>Department:</strong> <?php echo htmlspecialchars($instrument["department_name"]); ?></p>
                <p class="mb-0"><strong>Status:</strong> Ready</p>
            </div>

            <div class="alert alert-info">
                By confirming, the system automatically records your logged-in account as the collector. No name entry is needed.
            </div>

            <form method="POST">
                <button type="submit" class="btn btn-success">Confirm Collection</button>
                <a href="view_instruments.php" class="btn btn-secondary">Cancel</a>
            </form>
        </div>
    </div>
</div>
</body>
</html>
