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

if (!$phcc_department) {
    die("PHCC department was not found.");
}

$phcc_department_id = (int) $phcc_department["department_id"];

$is_admin = ($role_id === 1 || $role_name === "admin" || str_contains($role_name, "administrator"));
$is_cssd = ($role_id === 2 || str_contains($role_name, "cssd") || str_contains($role_name, "sterile"));
$is_phcc_user = (
    !$is_admin &&
    !$is_cssd &&
    $department_id === $phcc_department_id
);

if (!$is_admin && !$is_cssd && !$is_phcc_user) {
    die("Access denied.");
}

if ($is_admin || $is_cssd) {
    $sql = "
        SELECT
            pr.request_id,
            pr.center_id,
            pr.submitted_by,
            pr.submitted_name,
            pr.clinic_number,
            pr.is_urgent,
            pr.request_status,
            pr.created_at,
            pc.center_name,
            COUNT(pri.request_item_id) AS total_items,
            COALESCE(SUM(pri.quantity), 0) AS total_quantity
        FROM phcc_requests AS pr
        JOIN phcc_centers AS pc
            ON pr.center_id = pc.center_id
        LEFT JOIN phcc_request_items AS pri
            ON pr.request_id = pri.request_id
        GROUP BY
            pr.request_id,
            pr.center_id,
            pr.submitted_by,
            pr.submitted_name,
            pr.clinic_number,
            pr.is_urgent,
            pr.request_status,
            pr.created_at,
            pc.center_name
        ORDER BY pr.created_at DESC
    ";
} else {
    $sql = "
        SELECT
            pr.request_id,
            pr.center_id,
            pr.submitted_by,
            pr.submitted_name,
            pr.clinic_number,
            pr.is_urgent,
            pr.request_status,
            pr.created_at,
            pc.center_name,
            COUNT(pri.request_item_id) AS total_items,
            COALESCE(SUM(pri.quantity), 0) AS total_quantity
        FROM phcc_requests AS pr
        JOIN phcc_centers AS pc
            ON pr.center_id = pc.center_id
        LEFT JOIN phcc_request_items AS pri
            ON pr.request_id = pri.request_id
        WHERE pr.submitted_by = $user_id
        GROUP BY
            pr.request_id,
            pr.center_id,
            pr.submitted_by,
            pr.submitted_name,
            pr.clinic_number,
            pr.is_urgent,
            pr.request_status,
            pr.created_at,
            pc.center_name
        ORDER BY pr.created_at DESC
    ";
}

$result = mysqli_query($conn, $sql);

if (!$result) {
    die("PHCC requests error: " . mysqli_error($conn));
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>PHCC Requests</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container-fluid px-4 mt-4 mb-5">

    <div class="card shadow">

        <div class="card-header bg-primary text-white">
            <h3 class="mb-0">
                <?php echo $is_phcc_user ? "My PHCC Requests" : "PHCC Requests"; ?>
            </h3>
        </div>

        <div class="card-body">

            <?php if (isset($_GET["collection_success"])) { ?>
                <div class="alert alert-success">PHCC collection confirmed successfully.</div>
            <?php } ?>

            <?php if ($is_phcc_user) { ?>
                <a href="create_phcc_request.php"
                   class="btn btn-success mb-3">
                    New PHCC Request
                </a>
            <?php } ?>

            <div class="table-responsive">

                <table class="table table-bordered table-striped align-middle">

                    <thead class="table-dark">
                    <tr>
                        <th>Request ID</th>
                        <th>PHCC Center</th>
                        <th>DA / Nurse Name</th>
                        <th>Clinic Number</th>
                        <th>Rows Used</th>
                        <th>Total Quantity</th>
                        <th>Status</th>
                        <th>Urgent</th>
                        <th>Created At</th>
                        <th>Action</th>
                    </tr>
                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($result) > 0) { ?>

                        <?php while ($row = mysqli_fetch_assoc($result)) { ?>

                            <tr>
                                <td><?php echo (int) $row["request_id"]; ?></td>

                                <td>
                                    <?php echo htmlspecialchars($row["center_name"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row["submitted_name"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row["clinic_number"]); ?>
                                </td>

                                <td>
                                    <?php echo (int) $row["total_items"]; ?>
                                </td>

                                <td>
                                    <?php echo (int) $row["total_quantity"]; ?>
                                </td>

                                <td>
                                    <span class="badge bg-primary">
                                        <?php echo htmlspecialchars($row["request_status"]); ?>
                                    </span>
                                </td>

                                <td>
                                    <?php if ($row["is_urgent"] === "Yes") { ?>
                                        <span class="badge bg-danger">Yes</span>
                                    <?php } else { ?>
                                        <span class="badge bg-secondary">No</span>
                                    <?php } ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($row["created_at"]); ?>
                                </td>

                                <td>
                                    <a href="phcc_request_details.php?id=<?php
                                    echo (int) $row["request_id"];
                                    ?>"
                                       class="btn btn-sm btn-primary mb-1">
                                        View
                                    </a>

                                    <a href="phcc_request_details.php?id=<?php
                                    echo (int) $row["request_id"];
                                    ?>&print=1"
                                       class="btn btn-sm btn-danger mb-1"
                                       target="_blank">
                                        PDF
                                    </a>

                                    <?php
                                    $can_confirm_phcc_collection = (
                                        $is_phcc_user
                                        && in_array(strtolower(trim((string) $row["request_status"])), ["ready", "ready for collection"], true)
                                    );

                                    if ($can_confirm_phcc_collection) {
                                    ?>
                                        <a href="collect_phcc_request.php?id=<?php
                                        echo (int) $row["request_id"];
                                        ?>"
                                           class="btn btn-sm btn-success mb-1">
                                            Confirm Collection
                                        </a>
                                    <?php } ?>
                                </td>
                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>
                            <td colspan="10"
                                class="text-center text-muted">
                                No PHCC requests were found.
                            </td>
                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

            <a href="dashboard.php"
               class="btn btn-secondary">
                Back to Dashboard
            </a>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>