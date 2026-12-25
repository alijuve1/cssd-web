<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION["user_id"];
$role_id = (int) $_SESSION["role_id"];
$department_id = (int) ($_SESSION["department_id"] ?? 0);

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    die("Invalid PHCC request ID.");
}

$request_id = (int) $_GET["id"];

$is_admin = ($role_id === 1);
$is_cssd = ($role_id === 2);

$phcc_department_query = mysqli_query($conn, "
    SELECT department_id
    FROM departments
    WHERE department_name = 'PHCC'
    LIMIT 1
");

$phcc_department =
    mysqli_fetch_assoc($phcc_department_query);

$phcc_department_id =
    (int) ($phcc_department["department_id"] ?? 0);

$is_phcc_user = (
    $role_id === 3 &&
    $department_id === $phcc_department_id
);

if (!$is_admin && !$is_cssd && !$is_phcc_user) {
    die("Access denied.");
}

$scope_sql = "";

if ($is_phcc_user) {
    $scope_sql =
        "AND phcc_requests.submitted_by = $user_id";
}

$request_query = mysqli_query($conn, "
    SELECT
        phcc_requests.request_id,
        phcc_requests.submitted_name,
        phcc_requests.clinic_number,
        phcc_centers.center_name

    FROM phcc_requests

    JOIN phcc_centers
        ON phcc_requests.center_id =
           phcc_centers.center_id

    WHERE phcc_requests.request_id = $request_id

    $scope_sql

    LIMIT 1
");

$request = mysqli_fetch_assoc($request_query);

if (!$request) {
    die(
        "PHCC request was not found or you do not "
        . "have permission to view it."
    );
}

$history = mysqli_query($conn, "
    SELECT
        phcc_status_history.status_name,
        phcc_status_history.changed_at,
        users.full_name AS changed_by_name

    FROM phcc_status_history

    JOIN users
        ON phcc_status_history.changed_by =
           users.user_id

    WHERE phcc_status_history.request_id =
          $request_id

    ORDER BY phcc_status_history.changed_at ASC
");

if (!$history) {
    die(
        "PHCC history error: "
        . mysqli_error($conn)
    );
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>PHCC Request History</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container mt-5 mb-5">

    <div class="card shadow">

        <div class="card-header bg-info">

            <h3 class="mb-0">
                PHCC Request History
            </h3>

        </div>

        <div class="card-body">

            <div class="mb-4">

                <p>
                    <strong>Request ID:</strong>
                    <?php echo $request_id; ?>
                </p>

                <p>
                    <strong>PHCC Center:</strong>
                    <?php echo htmlspecialchars($request["center_name"]); ?>
                </p>

                <p>
                    <strong>DA / Nurse:</strong>
                    <?php echo htmlspecialchars($request["submitted_name"]); ?>
                </p>

                <p>
                    <strong>Clinic:</strong>
                    <?php echo htmlspecialchars($request["clinic_number"]); ?>
                </p>

            </div>

            <div class="table-responsive">

                <table class="table table-bordered table-striped">

                    <thead class="table-dark">

                    <tr>
                        <th>Status</th>
                        <th>Changed By</th>
                        <th>Date and Time</th>
                    </tr>

                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($history) > 0) { ?>

                        <?php while ($row = mysqli_fetch_assoc($history)) { ?>

                            <tr>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["status_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["changed_by_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["changed_at"]
                                    );
                                    ?>
                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>

                            <td colspan="3"
                                class="text-center text-muted">

                                No history records were found.

                            </td>

                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

            <a href="phcc_dashboard.php"
               class="btn btn-secondary">

                Back to PHCC Dashboard

            </a>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>