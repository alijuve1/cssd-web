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

$is_admin = ($role_id === 1);
$is_cssd = ($role_id === 2);
$is_department_user = ($role_id === 3);

/*
|--------------------------------------------------------------------------
| Find PHCC department
|--------------------------------------------------------------------------
*/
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

$is_phcc_user = (
    $is_department_user &&
    $department_id === $phcc_department_id
);

if (!$is_admin && !$is_cssd && !$is_phcc_user) {
    die("Access denied.");
}

/*
|--------------------------------------------------------------------------
| Scope
|--------------------------------------------------------------------------
*/
$scope_sql = "";

if ($is_phcc_user) {
    $scope_sql =
        "AND phcc_requests.submitted_by = $user_id";
}

/*
|--------------------------------------------------------------------------
| Summary statistics
|--------------------------------------------------------------------------
*/
$total_query = mysqli_query($conn, "
    SELECT COUNT(*) AS total
    FROM phcc_requests
    WHERE 1 = 1
    $scope_sql
");

$active_query = mysqli_query($conn, "
    SELECT COUNT(*) AS total
    FROM phcc_requests
    WHERE request_status != 'Collected'
    $scope_sql
");

$urgent_query = mysqli_query($conn, "
    SELECT COUNT(*) AS total
    FROM phcc_requests
    WHERE is_urgent = 'Yes'
    AND request_status != 'Collected'
    $scope_sql
");

$ready_query = mysqli_query($conn, "
    SELECT COUNT(*) AS total
    FROM phcc_requests
    WHERE request_status = 'Ready'
    $scope_sql
");

if (
    !$total_query ||
    !$active_query ||
    !$urgent_query ||
    !$ready_query
) {
    die("PHCC report error: " . mysqli_error($conn));
}

$total = mysqli_fetch_assoc($total_query);
$active = mysqli_fetch_assoc($active_query);
$urgent = mysqli_fetch_assoc($urgent_query);
$ready = mysqli_fetch_assoc($ready_query);

/*
|--------------------------------------------------------------------------
| Requests by center
|--------------------------------------------------------------------------
*/
$center_report = mysqli_query($conn, "
    SELECT
        phcc_centers.center_name,
        COUNT(phcc_requests.request_id) AS total_requests,
        COALESCE(SUM(phcc_request_items.quantity), 0)
            AS total_quantity

    FROM phcc_centers

    LEFT JOIN phcc_requests
        ON phcc_centers.center_id =
           phcc_requests.center_id

    LEFT JOIN phcc_request_items
        ON phcc_requests.request_id =
           phcc_request_items.request_id

    WHERE 1 = 1
    $scope_sql

    GROUP BY
        phcc_centers.center_id,
        phcc_centers.center_name

    ORDER BY
        phcc_centers.center_name ASC
");

if (!$center_report) {
    die(
        "PHCC center report error: "
        . mysqli_error($conn)
    );
}

/*
|--------------------------------------------------------------------------
| Requests by status
|--------------------------------------------------------------------------
*/
$status_report = mysqli_query($conn, "
    SELECT
        request_status,
        COUNT(*) AS total

    FROM phcc_requests

    WHERE 1 = 1
    $scope_sql

    GROUP BY request_status

    ORDER BY request_status ASC
");

if (!$status_report) {
    die(
        "PHCC status report error: "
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

    <title>PHCC Reports</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <style>
        @media print {
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>

<body class="bg-light">

<div class="no-print">
    <?php include "navbar.php"; ?>
</div>

<div class="container-fluid px-4 mt-4 mb-5">

    <div class="card shadow">

        <div class="card-header bg-primary text-white">

            <h3 class="mb-0">
                PHCC Sterilization Report
            </h3>

        </div>

        <div class="card-body">

            <div class="row mb-4">

                <div class="col-md-3 mb-3">

                    <div class="card text-center bg-primary text-white">

                        <div class="card-body">

                            <h6>Total Requests</h6>

                            <h2>
                                <?php echo (int) $total["total"]; ?>
                            </h2>

                        </div>

                    </div>

                </div>

                <div class="col-md-3 mb-3">

                    <div class="card text-center bg-info">

                        <div class="card-body">

                            <h6>Active Requests</h6>

                            <h2>
                                <?php echo (int) $active["total"]; ?>
                            </h2>

                        </div>

                    </div>

                </div>

                <div class="col-md-3 mb-3">

                    <div class="card text-center bg-danger text-white">

                        <div class="card-body">

                            <h6>Urgent Requests</h6>

                            <h2>
                                <?php echo (int) $urgent["total"]; ?>
                            </h2>

                        </div>

                    </div>

                </div>

                <div class="col-md-3 mb-3">

                    <div class="card text-center bg-success text-white">

                        <div class="card-body">

                            <h6>Ready Requests</h6>

                            <h2>
                                <?php echo (int) $ready["total"]; ?>
                            </h2>

                        </div>

                    </div>

                </div>

            </div>

            <h4>Requests by PHCC Center</h4>

            <div class="table-responsive mb-4">

                <table class="table table-bordered table-striped">

                    <thead class="table-dark">

                    <tr>
                        <th>PHCC Center</th>
                        <th>Total Requests</th>
                        <th>Total Instrument Quantity</th>
                    </tr>

                    </thead>

                    <tbody>

                    <?php while ($row = mysqli_fetch_assoc($center_report)) { ?>

                        <tr>

                            <td>
                                <?php
                                echo htmlspecialchars(
                                    $row["center_name"]
                                );
                                ?>
                            </td>

                            <td>
                                <?php
                                echo (int)
                                    $row["total_requests"];
                                ?>
                            </td>

                            <td>
                                <?php
                                echo (int)
                                    $row["total_quantity"];
                                ?>
                            </td>

                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

            <h4>Requests by Status</h4>

            <div class="table-responsive">

                <table class="table table-bordered table-striped">

                    <thead class="table-dark">

                    <tr>
                        <th>Status</th>
                        <th>Total Requests</th>
                    </tr>

                    </thead>

                    <tbody>

                    <?php while ($row = mysqli_fetch_assoc($status_report)) { ?>

                        <tr>

                            <td>
                                <?php
                                echo htmlspecialchars(
                                    $row["request_status"]
                                );
                                ?>
                            </td>

                            <td>
                                <?php
                                echo (int) $row["total"];
                                ?>
                            </td>

                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

            <div class="mt-4 no-print">

                <button type="button"
                        class="btn btn-danger"
                        onclick="window.print()">

                    Print / Save as PDF

                </button>

                <a href="phcc_dashboard.php"
                   class="btn btn-secondary">

                    Back to PHCC Dashboard

                </a>

            </div>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>