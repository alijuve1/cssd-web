<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION["user_id"];
$role_id = (int) $_SESSION["role_id"];
$department_id = (int) $_SESSION["department_id"];

$is_admin = ($role_id === 1);
$is_cssd = ($role_id === 2);
$is_department_user = ($role_id === 3);

/*
|--------------------------------------------------------------------------
| Find the PHCC department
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

$phcc_department_id =
    (int) $phcc_department["department_id"];

$is_phcc_user = (
    $is_department_user &&
    $department_id === $phcc_department_id
);

/*
|--------------------------------------------------------------------------
| Access control
|--------------------------------------------------------------------------
| Admin and CSSD staff:
| See all PHCC collection records.
|
| PHCC users:
| See only collection records for requests they personally submitted.
|
| Other hospital department users:
| Cannot access this page.
*/
if (!$is_admin && !$is_cssd && !$is_phcc_user) {
    die("Access denied.");
}

/*
|--------------------------------------------------------------------------
| PHCC collection records query
|--------------------------------------------------------------------------
*/
if ($is_admin || $is_cssd) {

    $sql = "
        SELECT
            phcc_collection_records.phcc_collection_id,
            phcc_collection_records.request_id,
            phcc_collection_records.collected_by_name,
            phcc_collection_records.collected_at,

            phcc_requests.submitted_name,
            phcc_requests.clinic_number,
            phcc_requests.is_urgent,

            phcc_centers.center_name,

            handed_over_user.full_name
                AS handed_over_by_name,

            COUNT(
                phcc_request_items.request_item_id
            ) AS total_items,

            COALESCE(
                SUM(phcc_request_items.quantity),
                0
            ) AS total_quantity

        FROM phcc_collection_records

        JOIN phcc_requests
            ON phcc_collection_records.request_id =
               phcc_requests.request_id

        JOIN phcc_centers
            ON phcc_requests.center_id =
               phcc_centers.center_id

        JOIN users AS handed_over_user
            ON phcc_collection_records.handed_over_by =
               handed_over_user.user_id

        LEFT JOIN phcc_request_items
            ON phcc_requests.request_id =
               phcc_request_items.request_id

        GROUP BY
            phcc_collection_records.phcc_collection_id,
            phcc_collection_records.request_id,
            phcc_collection_records.collected_by_name,
            phcc_collection_records.collected_at,
            phcc_requests.submitted_name,
            phcc_requests.clinic_number,
            phcc_requests.is_urgent,
            phcc_centers.center_name,
            handed_over_user.full_name

        ORDER BY
            phcc_collection_records.collected_at DESC
    ";

} else {

    $sql = "
        SELECT
            phcc_collection_records.phcc_collection_id,
            phcc_collection_records.request_id,
            phcc_collection_records.collected_by_name,
            phcc_collection_records.collected_at,

            phcc_requests.submitted_name,
            phcc_requests.clinic_number,
            phcc_requests.is_urgent,

            phcc_centers.center_name,

            handed_over_user.full_name
                AS handed_over_by_name,

            COUNT(
                phcc_request_items.request_item_id
            ) AS total_items,

            COALESCE(
                SUM(phcc_request_items.quantity),
                0
            ) AS total_quantity

        FROM phcc_collection_records

        JOIN phcc_requests
            ON phcc_collection_records.request_id =
               phcc_requests.request_id

        JOIN phcc_centers
            ON phcc_requests.center_id =
               phcc_centers.center_id

        JOIN users AS handed_over_user
            ON phcc_collection_records.handed_over_by =
               handed_over_user.user_id

        LEFT JOIN phcc_request_items
            ON phcc_requests.request_id =
               phcc_request_items.request_id

        WHERE phcc_requests.submitted_by = $user_id

        GROUP BY
            phcc_collection_records.phcc_collection_id,
            phcc_collection_records.request_id,
            phcc_collection_records.collected_by_name,
            phcc_collection_records.collected_at,
            phcc_requests.submitted_name,
            phcc_requests.clinic_number,
            phcc_requests.is_urgent,
            phcc_centers.center_name,
            handed_over_user.full_name

        ORDER BY
            phcc_collection_records.collected_at DESC
    ";
}

$result = mysqli_query($conn, $sql);

if (!$result) {
    die(
        "PHCC collection records error: "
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

    <title>PHCC Collection Records</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container-fluid px-4 mt-4 mb-5">

    <div class="card shadow">

        <div class="card-header bg-success text-white">

            <h3 class="mb-0">
                PHCC Collection Records
            </h3>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-striped align-middle">

                    <thead class="table-dark">

                    <tr>
                        <th>Collection ID</th>
                        <th>Request ID</th>
                        <th>PHCC Center</th>
                        <th>DA / Nurse</th>
                        <th>Clinic</th>
                        <th>Instrument Rows</th>
                        <th>Total Quantity</th>
                        <th>Collected By</th>
                        <th>Handed Over By</th>
                        <th>Collected At</th>
                        <th>Urgent</th>
                        <th>Action</th>
                    </tr>

                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($result) > 0) { ?>

                        <?php while ($row = mysqli_fetch_assoc($result)) { ?>

                            <tr>

                                <td>
                                    <?php
                                    echo (int)
                                        $row["phcc_collection_id"];
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo (int) $row["request_id"];
                                    ?>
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
                                    echo (int) $row["total_items"];
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo (int) $row["total_quantity"];
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["collected_by_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["handed_over_by_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["collected_at"]
                                    );
                                    ?>
                                </td>

                                <td>

                                    <?php
                                    if ($row["is_urgent"] === "Yes") {
                                    ?>

                                        <span class="badge bg-danger">
                                            Yes
                                        </span>

                                    <?php } else { ?>

                                        <span class="badge bg-secondary">
                                            No
                                        </span>

                                    <?php } ?>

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

                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>

                            <td colspan="12"
                                class="text-center text-muted">

                                No PHCC collection records were found.

                            </td>

                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

            <?php if ($is_admin || $is_cssd) { ?>

                <a href="phcc_dashboard.php"
                   class="btn btn-secondary">

                    Back to PHCC Dashboard

                </a>

            <?php } else { ?>

                <a href="view_phcc_requests.php"
                   class="btn btn-secondary">

                    Back to My PHCC Requests

                </a>

            <?php } ?>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>