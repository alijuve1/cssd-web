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
    die("Invalid instrument ID.");
}

$instrument_id = (int) $_GET["id"];

$is_admin = ($role_id === 1);
$is_cssd = ($role_id === 2);

/*
|--------------------------------------------------------------------------
| Get instrument with access control
|--------------------------------------------------------------------------
*/
if ($is_admin || $is_cssd) {

    $instrument_sql = "
        SELECT
            instruments.instrument_id,
            instruments.instrument_name,
            instruments.current_status,
            departments.department_name
        FROM instruments
        JOIN departments
            ON instruments.department_id =
               departments.department_id
        WHERE instruments.instrument_id = $instrument_id
        LIMIT 1
    ";

} else {

    $instrument_sql = "
        SELECT
            instruments.instrument_id,
            instruments.instrument_name,
            instruments.current_status,
            departments.department_name
        FROM instruments
        JOIN departments
            ON instruments.department_id =
               departments.department_id
        WHERE instruments.instrument_id = $instrument_id
        AND instruments.department_id = $department_id
        LIMIT 1
    ";
}

$instrument_query = mysqli_query($conn, $instrument_sql);

if (!$instrument_query) {
    die("Instrument error: " . mysqli_error($conn));
}

$instrument = mysqli_fetch_assoc($instrument_query);

if (!$instrument) {
    die(
        "Instrument was not found or you do not have "
        . "permission to report it."
    );
}

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $report_type = trim($_POST["report_type"] ?? "");
    $issue_comment = trim($_POST["issue_comment"] ?? "");

    $allowed_types = [
        "Damage",
        "Missing"
    ];

    if (!in_array($report_type, $allowed_types, true)) {

        $message = "Please select Damage or Missing.";
        $message_type = "danger";

    } elseif ($issue_comment === "") {

        $message = "Please enter the report details.";
        $message_type = "danger";

    } else {

        $safe_report_type = mysqli_real_escape_string(
            $conn,
            $report_type
        );

        $safe_comment = mysqli_real_escape_string(
            $conn,
            $issue_comment
        );

        $insert = mysqli_query($conn, "
            INSERT INTO damage_records
            (
                instrument_id,
                report_type,
                damage_comment,
                recorded_by
            )
            VALUES
            (
                $instrument_id,
                '$safe_report_type',
                '$safe_comment',
                $user_id
            )
        ");

        if ($insert) {

            header("Location: view_damage_reports.php");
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

    <title>Damage / Missing Report</title>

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
                Damage / Missing Report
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

                    <strong>Instrument / Set:</strong>

                    <?php
                    echo htmlspecialchars(
                        $instrument["instrument_name"]
                    );
                    ?>

                </p>

                <p class="mb-1">

                    <strong>Department:</strong>

                    <?php
                    echo htmlspecialchars(
                        $instrument["department_name"]
                    );
                    ?>

                </p>

                <p class="mb-0">

                    <strong>Current Status:</strong>

                    <?php
                    echo htmlspecialchars(
                        $instrument["current_status"]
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
                              placeholder="Describe the damaged or missing instrument"
                              required></textarea>

                </div>

                <button type="submit"
                        class="btn btn-danger">

                    Save Report

                </button>

                <a href="dashboard.php"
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