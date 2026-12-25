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
if ($is_admin || $is_cssd) {

    $scope_sql = "";

} else {

    $scope_sql =
        "AND phcc_requests.submitted_by = $user_id";
}

/*
|--------------------------------------------------------------------------
| PHCC notifications from status history
|--------------------------------------------------------------------------
*/
$result = mysqli_query($conn, "
    SELECT
        phcc_status_history.history_id,
        phcc_status_history.request_id,
        phcc_status_history.status_name,
        phcc_status_history.changed_at,

        phcc_requests.submitted_name,
        phcc_requests.clinic_number,
        phcc_requests.is_urgent,

        phcc_centers.center_name,

        users.full_name AS changed_by_name

    FROM phcc_status_history

    JOIN phcc_requests
        ON phcc_status_history.request_id =
           phcc_requests.request_id

    JOIN phcc_centers
        ON phcc_requests.center_id =
           phcc_centers.center_id

    JOIN users
        ON phcc_status_history.changed_by =
           users.user_id

    WHERE 1 = 1
    $scope_sql

    ORDER BY
        phcc_status_history.changed_at DESC
");

if (!$result) {
    die(
        "PHCC notifications error: "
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

    <title>PHCC Notifications</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container-fluid px-4 mt-4 mb-5">

    <div class="card shadow">

        <div class="card-header bg-info">

            <h3 class="mb-0">
                PHCC Notifications
            </h3>

        </div>

        <div class="card-body">

            <?php if (mysqli_num_rows($result) > 0) { ?>

                <div class="list-group">

                    <?php while ($row = mysqli_fetch_assoc($result)) { ?>

                        <a href="phcc_request_details.php?id=<?php
                        echo (int) $row["request_id"];
                        ?>"
                           class="list-group-item list-group-item-action">

                            <div class="d-flex justify-content-between">

                                <h5 class="mb-1">

                                    Request #<?php
                                    echo (int) $row["request_id"];
                                    ?>

                                    —

                                    <?php
                                    echo htmlspecialchars(
                                        $row["center_name"]
                                    );
                                    ?>

                                </h5>

                                <small>

                                    <?php
                                    echo htmlspecialchars(
                                        $row["changed_at"]
                                    );
                                    ?>

                                </small>

                            </div>

                            <p class="mb-1">

                                Status changed to:

                                <strong>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["status_name"]
                                    );
                                    ?>
                                </strong>

                            </p>

                            <small>

                                DA / Nurse:

                                <?php
                                echo htmlspecialchars(
                                    $row["submitted_name"]
                                );
                                ?>

                                |

                                Clinic:

                                <?php
                                echo htmlspecialchars(
                                    $row["clinic_number"]
                                );
                                ?>

                                |

                                Updated by:

                                <?php
                                echo htmlspecialchars(
                                    $row["changed_by_name"]
                                );
                                ?>

                            </small>

                            <?php if ($row["is_urgent"] === "Yes") { ?>

                                <span class="badge bg-danger ms-2">
                                    URGENT
                                </span>

                            <?php } ?>

                        </a>

                    <?php } ?>

                </div>

            <?php } else { ?>

                <div class="alert alert-secondary mb-0">
                    No PHCC notifications were found.
                </div>

            <?php } ?>

            <a href="phcc_dashboard.php"
               class="btn btn-secondary mt-3">

                Back to PHCC Dashboard

            </a>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>