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

if ($is_admin || $is_cssd) {

    $scope_sql = "";

} else {

    $scope_sql =
        "AND phcc_requests.submitted_by = $user_id";
}

$request_query = mysqli_query($conn, "
    SELECT
        phcc_requests.request_id,
        phcc_requests.submitted_name,
        phcc_requests.clinic_number,
        phcc_requests.request_status,
        phcc_centers.center_name

    FROM phcc_requests

    JOIN phcc_centers
        ON phcc_requests.center_id =
           phcc_centers.center_id

    WHERE phcc_requests.request_id = $request_id

    $scope_sql

    LIMIT 1
");

if (!$request_query) {
    die("PHCC request error: " . mysqli_error($conn));
}

$request = mysqli_fetch_assoc($request_query);

if (!$request) {
    die(
        "PHCC request was not found or you do not "
        . "have permission to report it."
    );
}

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $report_type = trim($_POST["report_type"] ?? "");
    $issue_comment = trim($_POST["issue_comment"] ?? "");

    if (
        $report_type !== "Damage" &&
        $report_type !== "Missing"
    ) {

        $message = "Please select Damage or Missing.";
        $message_type = "danger";

    } elseif ($issue_comment === "") {

        $message = "Please enter the report details.";
        $message_type = "danger";

    } else {

        $safe_type = mysqli_real_escape_string(
            $conn,
            $report_type
        );

        $safe_comment = mysqli_real_escape_string(
            $conn,
            $issue_comment
        );

        $insert = mysqli_query($conn, "
            INSERT INTO phcc_issue_reports
            (
                request_id,
                report_type,
                issue_comment,
                recorded_by
            )
            VALUES
            (
                $request_id,
                '$safe_type',
                '$safe_comment',
                $user_id
            )
        ");

        if ($insert) {

            header("Location: phcc_issue_reports.php");
            exit();

        } else {

            $message =
                "Error: " . mysqli_error($conn);

            $message_type = "danger";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>PHCC Damage / Missing Report</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container mt-5 mb-5"
     style="max-width: 750px;">

    <div class="card shadow border-danger">

        <div class="card-header bg-danger text-white">

            <h3 class="mb-0">
                PHCC Damage / Missing Report
            </h3>

        </div>

        <div class="card-body">

            <?php if ($message !== "") { ?>

                <div class="alert alert-<?php
                echo htmlspecialchars($message_type);
                ?>">

                    <?php echo htmlspecialchars($message); ?>

                </div>

            <?php } ?>

            <div class="alert alert-light border">

                <p class="mb-1">

                    <strong>Request ID:</strong>

                    <?php echo $request_id; ?>

                </p>

                <p class="mb-1">

                    <strong>PHCC Center:</strong>

                    <?php
                    echo htmlspecialchars(
                        $request["center_name"]
                    );
                    ?>

                </p>

                <p class="mb-1">

                    <strong>DA / Nurse:</strong>

                    <?php
                    echo htmlspecialchars(
                        $request["submitted_name"]
                    );
                    ?>

                </p>

                <p class="mb-0">

                    <strong>Clinic Number:</strong>

                    <?php
                    echo htmlspecialchars(
                        $request["clinic_number"]
                    );
                    ?>

                </p>

            </div>

            <form method="POST">

                <div class="mb-3">

                    <label class="form-label fw-bold">
                        Report Type
                    </label>

                    <select name="report_type"
                            class="form-select"
                            required>

                        <option value="">
                            Select report type
                        </option>

                        <option value="Damage">
                            Damage
                        </option>

                        <option value="Missing">
                            Missing
                        </option>

                    </select>

                </div>

                <div class="mb-4">

                    <label class="form-label fw-bold">
                        Report Details
                    </label>

                    <textarea name="issue_comment"
                              class="form-control"
                              rows="5"
                              placeholder="Describe the damage or missing instruments"
                              required></textarea>

                </div>

                <button type="submit"
                        class="btn btn-danger">

                    Save Report

                </button>

                <a href="phcc_dashboard.php"
                   class="btn btn-secondary">

                    Cancel

                </a>

            </form>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>