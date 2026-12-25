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
$full_name = trim((string) ($_SESSION["full_name"] ?? ""));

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

$phcc_department_query = mysqli_query($conn, "
    SELECT department_id
    FROM departments
    WHERE department_name = 'PHCC'
    LIMIT 1
");

if (!$phcc_department_query) {
    die("PHCC department error: " . mysqli_error($conn));
}

$phcc_department = mysqli_fetch_assoc($phcc_department_query);
$phcc_department_id = (int) ($phcc_department["department_id"] ?? 0);
$is_phcc_user = (!$is_admin && !$is_cssd && $department_id === $phcc_department_id);

if (!$is_phcc_user) {
    die("Access denied. Only a PHCC department user can confirm collection.");
}

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    die("Invalid PHCC request ID.");
}

$request_id = (int) $_GET["id"];
$message = "";
$message_type = "";

$request_statement = $conn->prepare(
    "SELECT pr.request_id, pr.submitted_by, pr.submitted_name, pr.clinic_number,
            pr.request_status, pr.center_id, pc.center_name
     FROM phcc_requests pr
     JOIN phcc_centers pc ON pr.center_id = pc.center_id
     WHERE pr.request_id = ?
     LIMIT 1"
);

if (!$request_statement) {
    die("PHCC request query error: " . $conn->error);
}

$request_statement->bind_param("i", $request_id);
$request_statement->execute();
$request = $request_statement->get_result()->fetch_assoc();
$request_statement->close();

if (!$request) {
    die("PHCC request was not found.");
}

if (!in_array(strtolower(trim((string) $request["request_status"])), ["ready", "ready for collection"], true)) {
    die("This PHCC request is not ready for collection.");
}

if ($full_name === "") {
    $full_name = trim((string) $request["submitted_name"]);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    mysqli_begin_transaction($conn);

    try {
        $existing_statement = $conn->prepare(
            "SELECT phcc_collection_id
             FROM phcc_collection_records
             WHERE request_id = ?
             LIMIT 1"
        );
        $existing_statement->bind_param("i", $request_id);
        $existing_statement->execute();
        $already_collected = $existing_statement->get_result()->fetch_assoc();
        $existing_statement->close();

        if ($already_collected) {
            throw new Exception("Collection has already been confirmed.");
        }

        /*
         * Use the latest CSSD/Admin user who updated this request.
         * Do not require an exact old-style "Ready" history row, because
         * existing requests may have been marked Ready before that history
         * rule was added or may use "Ready for collection" as the label.
         */
        $handover_statement = $conn->prepare(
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
        $handover_statement->bind_param("i", $request_id);
        $handover_statement->execute();
        $handover_record = $handover_statement->get_result()->fetch_assoc();
        $handover_statement->close();

        $handed_over_by = (int) ($handover_record["changed_by"] ?? 0);

        /*
         * Final fallback for older records: use any Admin/CSSD account.
         * This field is retained only because the existing database table
         * requires handed_over_by; no user has to enter a name.
         */
        if ($handed_over_by <= 0) {
            $fallback_statement = $conn->prepare(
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
            $fallback_statement->execute();
            $fallback_record = $fallback_statement->get_result()->fetch_assoc();
            $fallback_statement->close();
            $handed_over_by = (int) ($fallback_record["user_id"] ?? 0);
        }

        if ($handed_over_by <= 0) {
            throw new Exception("No CSSD or Admin account exists to complete this collection record.");
        }

        $collection_statement = $conn->prepare(
            "INSERT INTO phcc_collection_records
             (request_id, collected_by_name, handed_over_by)
             VALUES (?, ?, ?)"
        );
        $collection_statement->bind_param("isi", $request_id, $full_name, $handed_over_by);

        if (!$collection_statement->execute()) {
            throw new Exception("Could not save the PHCC collection record: " . $collection_statement->error);
        }
        $collection_statement->close();

        $update_statement = $conn->prepare(
            "UPDATE phcc_requests
             SET request_status = 'Collected'
             WHERE request_id = ? AND LOWER(TRIM(request_status)) IN ('ready', 'ready for collection')"
        );
        $update_statement->bind_param("i", $request_id);

        if (!$update_statement->execute() || $update_statement->affected_rows !== 1) {
            throw new Exception("Could not complete collection. The request status may have changed.");
        }
        $update_statement->close();

        $collected_status = "Collected";
        $history_statement = $conn->prepare(
            "INSERT INTO phcc_status_history (request_id, status_name, changed_by)
             VALUES (?, ?, ?)"
        );
        $history_statement->bind_param("isi", $request_id, $collected_status, $user_id);

        if (!$history_statement->execute()) {
            throw new Exception("Could not save PHCC collection history: " . $history_statement->error);
        }
        $history_statement->close();

        mysqli_commit($conn);
        header("Location: view_phcc_requests.php?collection_success=1");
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
    <title>Confirm PHCC Collection</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php include "navbar.php"; ?>
<div class="container mt-5 mb-5" style="max-width:760px;">
    <div class="card shadow border-success">
        <div class="card-header bg-success text-white">
            <h3 class="mb-0">Confirm PHCC Collection</h3>
        </div>
        <div class="card-body">
            <?php if ($message !== "") { ?>
                <div class="alert alert-<?php echo htmlspecialchars($message_type); ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php } ?>

            <div class="alert alert-light border">
                <p class="mb-2"><strong>Request ID:</strong> <?php echo $request_id; ?></p>
                <p class="mb-2"><strong>PHCC Center:</strong> <?php echo htmlspecialchars($request["center_name"]); ?></p>
                <p class="mb-2"><strong>DA / Nurse:</strong> <?php echo htmlspecialchars($request["submitted_name"]); ?></p>
                <p class="mb-2"><strong>Clinic Number:</strong> <?php echo htmlspecialchars($request["clinic_number"]); ?></p>
                <p class="mb-0"><strong>Status:</strong> Ready</p>
            </div>

            <div class="alert alert-info">
                The system will automatically record your logged-in account as the collector. No name entry is needed.
            </div>

            <form method="POST">
                <button type="submit" class="btn btn-success">Confirm Collection</button>
                <a href="view_phcc_requests.php" class="btn btn-secondary">Cancel</a>
            </form>
        </div>
    </div>
</div>
</body>
</html>
