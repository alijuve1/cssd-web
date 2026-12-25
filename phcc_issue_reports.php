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
        "WHERE phcc_requests.submitted_by = $user_id";
}

$result = mysqli_query($conn, "
    SELECT
        phcc_issue_reports.issue_id,
        phcc_issue_reports.request_id,
        phcc_issue_reports.report_type,
        phcc_issue_reports.issue_comment,
        phcc_issue_reports.recorded_at,

        phcc_requests.submitted_name,
        phcc_requests.clinic_number,

        phcc_centers.center_name,

        users.full_name AS recorded_by_name

    FROM phcc_issue_reports

    JOIN phcc_requests
        ON phcc_issue_reports.request_id =
           phcc_requests.request_id

    JOIN phcc_centers
        ON phcc_requests.center_id =
           phcc_centers.center_id

    JOIN users
        ON phcc_issue_reports.recorded_by =
           users.user_id

    $scope_sql

    ORDER BY phcc_issue_reports.recorded_at DESC
");

if (!$result) {
    die(
        "PHCC issue report error: "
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

    <title>PHCC Damage / Missing Reports</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container-fluid px-4 mt-4 mb-5">

    <div class="card shadow">

        <div class="card-header bg-warning">

            <h3 class="mb-0">
                PHCC Damage / Missing Reports
            </h3>

        </div>

        <div class="card-body">

            <div class="mb-3">

                <span class="badge bg-danger p-2">
                    Damage
                </span>

                <span class="badge bg-warning text-dark p-2">
                    Missing
                </span>

            </div>

            <div class="table-responsive">

                <table class="table table-bordered table-striped align-middle">

                    <thead class="table-dark">

                    <tr>
                        <th>Report ID</th>
                        <th>Type</th>
                        <th>Request ID</th>
                        <th>PHCC Center</th>
                        <th>DA / Nurse</th>
                        <th>Clinic</th>
                        <th>Details</th>
                        <th>Reported By</th>
                        <th>Date and Time</th>
                        <th>Action</th>
                    </tr>

                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($result) > 0) { ?>

                        <?php while ($row = mysqli_fetch_assoc($result)) { ?>

                            <tr class="<?php
                            echo $row["report_type"] === "Damage"
                                ? "table-danger"
                                : "table-warning";
                            ?>">

                                <td>
                                    <?php echo (int) $row["issue_id"]; ?>
                                </td>

                                <td>

                                    <?php if (
                                        $row["report_type"] === "Damage"
                                    ) { ?>

                                        <span class="badge bg-danger">
                                            Damage
                                        </span>

                                    <?php } else { ?>

                                        <span class="badge bg-warning text-dark">
                                            Missing
                                        </span>

                                    <?php } ?>

                                </td>

                                <td>
                                    <?php echo (int) $row["request_id"]; ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["center_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["submitted_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["clinic_number"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo nl2br(
                                        htmlspecialchars(
                                            $row["issue_comment"]
                                        )
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["recorded_by_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["recorded_at"]
                                    );
                                    ?>
                                </td>

                                <td>

                                    <a href="phcc_request_details.php?id=<?php
                                    echo (int) $row["request_id"];
                                    ?>"
                                       class="btn btn-sm btn-primary">

                                        Details

                                    </a>

                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>

                            <td colspan="10"
                                class="text-center text-muted">

                                No PHCC damage or missing reports were found.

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