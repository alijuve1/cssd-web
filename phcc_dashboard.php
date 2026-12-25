<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = (int) $_SESSION["user_id"];
$role_id = (int) $_SESSION["role_id"];

/*
|--------------------------------------------------------------------------
| Access control
|--------------------------------------------------------------------------
| Only Admin and CSSD staff can open the full PHCC dashboard.
|
| Role 1 = Admin
| Role 2 = CSSD Staff
*/
$department_id = (int) ($_SESSION["department_id"] ?? 0);

$is_admin = ($role_id === 1);
$is_cssd = ($role_id === 2);
$is_department_user = ($role_id === 3);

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
| PHCC center / clinic working context (PHCC users only)
|--------------------------------------------------------------------------
*/
$phcc_centers = [];
$context_center_id = 0;
$context_center_name = "";
$context_clinic_number = "";
$context_error = "";

if ($is_phcc_user) {
    $centers_query = mysqli_query($conn, "
        SELECT center_id, center_name
        FROM phcc_centers
        ORDER BY center_name ASC
    ");

    if (!$centers_query) {
        die("PHCC centers error: " . mysqli_error($conn));
    }

    while ($center = mysqli_fetch_assoc($centers_query)) {
        $phcc_centers[] = $center;
    }

    if (isset($_POST["select_phcc_context"])) {
        $selected_center_id = (int) ($_POST["phcc_center_id"] ?? 0);
        $selected_clinic = trim($_POST["clinic_number"] ?? "");

        $valid_center = false;
        foreach ($phcc_centers as $center) {
            if ((int) $center["center_id"] === $selected_center_id) {
                $valid_center = true;
                break;
            }
        }

        if (!$valid_center) {
            $context_error = "Please select a valid PHCC center.";
        } elseif ($selected_clinic === "") {
            $context_error = "Please enter the clinic number.";
        } else {
            $_SESSION["phcc_context_center_id"] = $selected_center_id;
            $_SESSION["phcc_context_clinic_number"] = $selected_clinic;
            header("Location: phcc_dashboard.php");
            exit();
        }
    }

    if (isset($_POST["clear_phcc_context"])) {
        unset($_SESSION["phcc_context_center_id"], $_SESSION["phcc_context_clinic_number"]);
        header("Location: phcc_dashboard.php");
        exit();
    }

    $context_center_id = (int) ($_SESSION["phcc_context_center_id"] ?? 0);
    $context_clinic_number = trim($_SESSION["phcc_context_clinic_number"] ?? "");

    foreach ($phcc_centers as $center) {
        if ((int) $center["center_id"] === $context_center_id) {
            $context_center_name = $center["center_name"];
            break;
        }
    }
}

if ($is_phcc_user && $context_center_id > 0 && $context_clinic_number !== "") {
    $safe_clinic_number = mysqli_real_escape_string($conn, $context_clinic_number);
    $scope_sql = "AND phcc_requests.center_id = $context_center_id
                  AND phcc_requests.clinic_number = '$safe_clinic_number'";
} else {
    // PHCC users must select a center and clinic before any request data is shown.
    $scope_sql = $is_phcc_user
        ? "AND 1 = 0"
        : "";
}

/*
|--------------------------------------------------------------------------
| Logged-in user information
|--------------------------------------------------------------------------
*/
$user_query = mysqli_query($conn, "
    SELECT
        users.full_name,
        roles.role_name,
        departments.department_name
    FROM users
    JOIN roles
        ON users.role_id = roles.role_id
    LEFT JOIN departments
        ON users.department_id = departments.department_id
    WHERE users.user_id = $user_id
    LIMIT 1
");

if (!$user_query) {
    die("User information error: " . mysqli_error($conn));
}

$user_info = mysqli_fetch_assoc($user_query);

if (!$user_info) {
    die("User account was not found.");
}

/*
|--------------------------------------------------------------------------
| PHCC dashboard counters
|--------------------------------------------------------------------------
*/

/* Total PHCC requests */
$total_requests_query = mysqli_query($conn, "
    SELECT COUNT(*) AS total
    FROM phcc_requests
    WHERE 1=1
    $scope_sql
");

if (!$total_requests_query) {
    die("Total requests error: " . mysqli_error($conn));
}

$total_requests = mysqli_fetch_assoc($total_requests_query);

/* Ready PHCC requests */
$ready_requests_query = mysqli_query($conn, "
    SELECT COUNT(*) AS total
    FROM phcc_requests
    WHERE request_status = 'Ready'
    $scope_sql
");

if (!$ready_requests_query) {
    die("Ready requests error: " . mysqli_error($conn));
}

$ready_requests = mysqli_fetch_assoc($ready_requests_query);

/* Active urgent PHCC requests */
$urgent_requests_query = mysqli_query($conn, "
    SELECT COUNT(*) AS total
    FROM phcc_requests
    WHERE is_urgent = 'Yes'
    AND request_status != 'Collected'
    $scope_sql
");

if (!$urgent_requests_query) {
    die("Urgent requests error: " . mysqli_error($conn));
}

$urgent_requests = mysqli_fetch_assoc($urgent_requests_query);

/* Collected PHCC requests */
$collected_requests_query = mysqli_query($conn, "
    SELECT COUNT(*) AS total
    FROM phcc_requests
    WHERE request_status = 'Collected'
    $scope_sql
");

if (!$collected_requests_query) {
    die("Collected requests error: " . mysqli_error($conn));
}

$collected_requests = mysqli_fetch_assoc($collected_requests_query);

/* Total instrument rows in all PHCC requests */
$total_instrument_rows_query = mysqli_query($conn, "
    SELECT COUNT(*) AS total
    FROM phcc_request_items
    JOIN phcc_requests
        ON phcc_request_items.request_id =
           phcc_requests.request_id
    WHERE 1 = 1
    $scope_sql
");

if (!$total_instrument_rows_query) {
    die("Instrument rows error: " . mysqli_error($conn));
}

$total_instrument_rows =
    mysqli_fetch_assoc($total_instrument_rows_query);

/* Total instrument quantity in all PHCC requests */
$total_quantity_query = mysqli_query($conn, "
    SELECT COALESCE(SUM(phcc_request_items.quantity), 0) AS total
    FROM phcc_request_items
    JOIN phcc_requests
        ON phcc_request_items.request_id =
           phcc_requests.request_id
    WHERE 1 = 1
    $scope_sql
");

if (!$total_quantity_query) {
    die("Total quantity error: " . mysqli_error($conn));
}

$total_quantity = mysqli_fetch_assoc($total_quantity_query);

/*
|--------------------------------------------------------------------------
| Active PHCC requests
|--------------------------------------------------------------------------
*/
$active_requests = mysqli_query($conn, "
    SELECT
        phcc_requests.request_id,
        phcc_requests.submitted_name,
        phcc_requests.clinic_number,
        phcc_requests.request_status,
        phcc_requests.created_at,
        phcc_requests.is_urgent,
        phcc_centers.center_name,
        COUNT(phcc_request_items.request_item_id) AS total_items,
        COALESCE(SUM(phcc_request_items.quantity), 0) AS total_quantity
    FROM phcc_requests
    JOIN phcc_centers
        ON phcc_requests.center_id = phcc_centers.center_id
    LEFT JOIN phcc_request_items
        ON phcc_requests.request_id = phcc_request_items.request_id
    WHERE phcc_requests.request_status != 'Collected'
    $scope_sql
    GROUP BY
        phcc_requests.request_id,
        phcc_requests.submitted_name,
        phcc_requests.clinic_number,
        phcc_requests.request_status,
        phcc_requests.created_at,
        phcc_requests.is_urgent,
        phcc_centers.center_name
    ORDER BY
        CASE
            WHEN phcc_requests.is_urgent = 'Yes' THEN 0
            ELSE 1
        END,
        phcc_requests.created_at ASC
");

if (!$active_requests) {
    die("Active PHCC requests error: " . mysqli_error($conn));
}

/*
|--------------------------------------------------------------------------
| Recent PHCC activity
|--------------------------------------------------------------------------
| At this stage, recent activity shows the most recently created or updated
| PHCC requests using the data currently available in phcc_requests.
|--------------------------------------------------------------------------
*/
$recent_activity = mysqli_query($conn, "
    SELECT
        phcc_requests.request_id,
        phcc_requests.submitted_name,
        phcc_requests.clinic_number,
        phcc_requests.request_status,
        phcc_requests.is_urgent,
        phcc_requests.created_at,
        phcc_centers.center_name,
        COUNT(phcc_request_items.request_item_id) AS total_items,
        COALESCE(SUM(phcc_request_items.quantity), 0) AS total_quantity
    FROM phcc_requests
    JOIN phcc_centers
        ON phcc_requests.center_id = phcc_centers.center_id
    LEFT JOIN phcc_request_items
        ON phcc_requests.request_id =
           phcc_request_items.request_id
    WHERE 1 = 1
    $scope_sql
    GROUP BY
        phcc_requests.request_id,
        phcc_requests.submitted_name,
        phcc_requests.clinic_number,
        phcc_requests.request_status,
        phcc_requests.is_urgent,
        phcc_requests.created_at,
        phcc_centers.center_name
    ORDER BY phcc_requests.created_at DESC
    LIMIT 5
");

if (!$recent_activity) {
    die("Recent activity error: " . mysqli_error($conn));
}

/*
|--------------------------------------------------------------------------
| Requests by PHCC center chart
|--------------------------------------------------------------------------
*/
$center_names = [];
$center_totals = [];

$center_chart_query = mysqli_query($conn, "
    SELECT
        phcc_centers.center_name,
        COUNT(phcc_requests.request_id) AS total
    FROM phcc_centers
    LEFT JOIN phcc_requests
        ON phcc_centers.center_id = phcc_requests.center_id
    WHERE 1 = 1
    $scope_sql
    GROUP BY
        phcc_centers.center_id,
        phcc_centers.center_name
    ORDER BY phcc_centers.center_name ASC
");

if (!$center_chart_query) {
    die("PHCC center chart error: " . mysqli_error($conn));
}

while ($row = mysqli_fetch_assoc($center_chart_query)) {
    $center_names[] = $row["center_name"];
    $center_totals[] = (int) $row["total"];
}

/*
|--------------------------------------------------------------------------
| PHCC request status chart
|--------------------------------------------------------------------------
*/
$status_names = [];
$status_totals = [];

$status_chart_query = mysqli_query($conn, "
    SELECT
        request_status,
        COUNT(*) AS total
    FROM phcc_requests
    WHERE 1 = 1
    $scope_sql
    GROUP BY request_status
    ORDER BY request_status ASC
");

if (!$status_chart_query) {
    die("PHCC status chart error: " . mysqli_error($conn));
}

while ($row = mysqli_fetch_assoc($status_chart_query)) {
    $status_names[] = $row["request_status"];
    $status_totals[] = (int) $row["total"];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>PHCC Dashboard</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container mt-4 mb-5">

    <!-- PHCC system header -->
    <div class="card shadow mb-4">

        <div class="card-header bg-primary text-white">

            <h2>
                Primary Health Care Centers — CSSD Services
            </h2>

            <h5>
                PHCC Instrument Sterilization Request Management
            </h5>

        </div>

        <div class="card-body">

            <div class="row">

                <div class="col-md-4 mb-2">

                    <strong>Logged-in user:</strong><br>

                    <?php
                    echo htmlspecialchars(
                        $user_info["full_name"]
                    );
                    ?>

                </div>

                <div class="col-md-4 mb-2">

                    <strong>Role:</strong><br>

                    <?php
                    echo htmlspecialchars(
                        $user_info["role_name"]
                    );
                    ?>

                </div>

                <div class="col-md-4 mb-2">

                    <strong>Date:</strong><br>

                    <?php echo date("Y-m-d"); ?>

                </div>

            </div>

        </div>

    </div>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2">

                <a href="create_phcc_request.php"
                   class="btn btn-primary">
                    Add Instrument / Set
                </a>

                <a href="view_phcc_requests.php"
                   class="btn btn-outline-primary">
                    View Requests
                </a>

                <a href="phcc_notifications.php"
                   class="btn btn-outline-info">
                    Notifications
                </a>


                <?php if ($is_phcc_user) { ?>
                    <button type="button"
                            class="btn btn-outline-primary"
                            data-bs-toggle="modal"
                            data-bs-target="#phccContextModal">
                        ⇄ Select Center / Clinic
                    </button>
                <?php } ?>

                <a href="view_phcc_collection_records.php"
                   class="btn btn-outline-dark">
                    Collection Records
                </a>

                <a href="phcc_issue_reports.php"
                   class="btn btn-outline-danger">
                    Damage / Missing Reports
                </a>

                <a href="phcc_reports.php"
                   class="btn btn-outline-success">
                    PHCC Reports
                </a>

                <?php if ($is_admin) { ?>
                    <a href="view_phcc_centers.php"
                       class="btn btn-outline-secondary">
                        Manage PHCC Centers
                    </a>
                <?php } ?>

            </div>
        </div>
    </div>

    <?php if ($is_phcc_user && $context_center_id > 0 && $context_clinic_number !== "") { ?>
        <div class="alert alert-primary d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <strong><?php echo htmlspecialchars($context_center_name); ?></strong>
                &nbsp;•&nbsp;
                Clinic <?php echo htmlspecialchars($context_clinic_number); ?>
            </div>
            <form method="post" class="m-0">
                <button type="submit"
                        name="clear_phcc_context"
                        class="btn btn-sm btn-outline-primary">
                    Clear Selection
                </button>
            </form>
        </div>
    <?php } ?>

    <!-- PHCC statistics -->
    <div class="row mb-4">

        <div class="col-md-4 col-lg-2 mb-3">

            <div class="card text-center bg-primary text-white h-100">

                <div class="card-body">

                    <h6>Total Requests</h6>

                    <h2>
                        <?php echo (int) $total_requests["total"]; ?>
                    </h2>

                </div>

            </div>

        </div>

        <div class="col-md-4 col-lg-2 mb-3">

            <div class="card text-center bg-success text-white h-100">

                <div class="card-body">

                    <h6>Ready</h6>

                    <h2>
                        <?php echo (int) $ready_requests["total"]; ?>
                    </h2>

                </div>

            </div>

        </div>

        <div class="col-md-4 col-lg-2 mb-3">

            <div class="card text-center bg-danger text-white h-100">

                <div class="card-body">

                    <h6>Urgent</h6>

                    <h2>
                        <?php echo (int) $urgent_requests["total"]; ?>
                    </h2>

                </div>

            </div>

        </div>

        <div class="col-md-4 col-lg-2 mb-3">

            <div class="card text-center bg-dark text-white h-100">

                <div class="card-body">

                    <h6>Collected</h6>

                    <h2>
                        <?php echo (int) $collected_requests["total"]; ?>
                    </h2>

                </div>

            </div>

        </div>

        <div class="col-md-4 col-lg-2 mb-3">

            <div class="card text-center bg-warning h-100">

                <div class="card-body">

                    <h6>Instrument Rows</h6>

                    <h2>
                        <?php echo (int) $total_instrument_rows["total"]; ?>
                    </h2>

                </div>

            </div>

        </div>

        <div class="col-md-4 col-lg-2 mb-3">

            <div class="card text-center bg-info h-100">

                <div class="card-body">

                    <h6>Total Quantity</h6>

                    <h2>
                        <?php echo (int) $total_quantity["total"]; ?>
                    </h2>

                </div>

            </div>

        </div>

    </div>

    <!-- Active PHCC requests -->
    <div class="card border-primary shadow-sm mb-4">

        <div class="card-header bg-primary text-white">
            <h4 class="mb-0">
                Active PHCC Sterilization Requests
            </h4>
        </div>

        <div class="card-body">
            <div class="table-responsive">

                <table class="table table-bordered table-striped align-middle">

                    <thead class="table-dark">
                    <tr>
                        <th>Request ID</th>
                        <th>PHCC Center</th>
                        <th>DA / Nurse</th>
                        <th>Clinic</th>
                        <th>Items</th>
                        <th>Total Quantity</th>
                        <th>Status</th>
                        <th>Urgent</th>
                        <th>Action</th>
                    </tr>
                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($active_requests) > 0) { ?>

                        <?php while ($request = mysqli_fetch_assoc($active_requests)) { ?>

                            <tr <?php
                            if ($request["is_urgent"] === "Yes") {
                                echo 'class="table-danger"';
                            }
                            ?>>

                                <td><?php echo (int) $request["request_id"]; ?></td>
                                <td><?php echo htmlspecialchars($request["center_name"]); ?></td>
                                <td><?php echo htmlspecialchars($request["submitted_name"]); ?></td>
                                <td><?php echo htmlspecialchars($request["clinic_number"]); ?></td>
                                <td><?php echo (int) $request["total_items"]; ?></td>
                                <td><?php echo (int) $request["total_quantity"]; ?></td>

                                <td>
                                    <span class="badge bg-primary">
                                        <?php echo htmlspecialchars($request["request_status"]); ?>
                                    </span>
                                </td>

                                <td>
                                    <?php if ($request["is_urgent"] === "Yes") { ?>
                                        <span class="badge bg-danger">URGENT</span>
                                    <?php } else { ?>
                                        <span class="badge bg-secondary">No</span>
                                    <?php } ?>
                                </td>

                                <td>

                                    <a href="phcc_request_details.php?id=<?php
                                    echo (int) $request["request_id"];
                                    ?>"
                                       class="btn btn-sm btn-primary mb-1">
                                        Details
                                    </a>

                                    <a href="phcc_request_history.php?id=<?php
                                    echo (int) $request["request_id"];
                                    ?>"
                                       class="btn btn-sm btn-info mb-1">
                                        History
                                    </a>

                                    <?php if ($is_admin || $is_cssd) { ?>

                                        <a href="update_phcc_status.php?id=<?php
                                        echo (int) $request["request_id"];
                                        ?>"
                                           class="btn btn-sm btn-warning mb-1">
                                            Update Status
                                        </a>

                                    <?php } ?>

                                    <?php
                                    $normalized_phcc_status = strtolower(trim((string) $request["request_status"]));
                                    if (
                                        $is_phcc_user
                                        && in_array($normalized_phcc_status, ["ready", "ready for collection"], true)
                                    ) {
                                    ?>
                                        <a href="collect_phcc_request.php?id=<?php echo (int) $request["request_id"]; ?>"
                                           class="btn btn-sm btn-success mb-1">
                                            Confirm Collection
                                        </a>
                                    <?php } ?>

                                    <a href="phcc_issue_report.php?id=<?php
                                    echo (int) $request["request_id"];
                                    ?>"
                                       class="btn btn-sm btn-danger mb-1">
                                        Damage / Missing
                                    </a>

                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>
                            <td colspan="9"
                                class="text-center text-muted">
                                No active PHCC requests were found.
                            </td>
                        </tr>

                    <?php } ?>

                    </tbody>
                </table>

            </div>
        </div>
    </div>

    <!-- Recent PHCC activity -->
    <div class="card shadow-sm mb-4">

        <div class="card-header bg-secondary text-white">

            <h4 class="mb-0">
                Recent PHCC Activity
            </h4>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-striped align-middle">

                    <thead>

                    <tr>
                        <th>Request</th>
                        <th>PHCC Center</th>
                        <th>DA / Nurse</th>
                        <th>Clinic</th>
                        <th>Items</th>
                        <th>Total Quantity</th>
                        <th>Status</th>
                        <th>Urgent</th>
                        <th>Date</th>
                    </tr>

                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($recent_activity) > 0) { ?>

                        <?php while ($activity = mysqli_fetch_assoc($recent_activity)) { ?>

                            <tr>

                                <td>
                                    #<?php echo (int) $activity["request_id"]; ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $activity["center_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $activity["submitted_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $activity["clinic_number"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php echo (int) $activity["total_items"]; ?>
                                </td>

                                <td>
                                    <?php echo (int) $activity["total_quantity"]; ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $activity["request_status"]
                                    );
                                    ?>
                                </td>

                                <td>

                                    <?php if ($activity["is_urgent"] === "Yes") { ?>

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
                                    <?php
                                    echo htmlspecialchars(
                                        $activity["created_at"]
                                    );
                                    ?>
                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>

                            <td colspan="9"
                                class="text-center text-muted">

                                No PHCC activity was found.

                            </td>

                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

    <!-- PHCC charts -->
    <div class="row mb-4">

        <div class="col-md-6 mb-3">

            <div class="card shadow-sm h-100">

                <div class="card-header">
                    Requests by PHCC Center
                </div>

                <div class="card-body">

                    <canvas id="centerChart"></canvas>

                </div>

            </div>

        </div>

        <div class="col-md-6 mb-3">

            <div class="card shadow-sm h-100">

                <div class="card-header">
                    PHCC Request Status Distribution
                </div>

                <div class="card-body">

                    <canvas id="statusChart"></canvas>

                </div>

            </div>

        </div>

    </div>

</div>

<script>
const centerLabels =
    <?php echo json_encode($center_names); ?>;

const centerData =
    <?php echo json_encode($center_totals); ?>;

new Chart(
    document.getElementById("centerChart"),
    {
        type: "bar",

        data: {
            labels: centerLabels,

            datasets: [{
                label: "Total PHCC Requests",
                data: centerData
            }]
        },

        options: {
            responsive: true,

            scales: {
                y: {
                    beginAtZero: true,

                    ticks: {
                        precision: 0
                    }
                }
            }
        }
    }
);

const statusLabels =
    <?php echo json_encode($status_names); ?>;

const statusData =
    <?php echo json_encode($status_totals); ?>;

new Chart(
    document.getElementById("statusChart"),
    {
        type: "pie",

        data: {
            labels: statusLabels,

            datasets: [{
                label: "PHCC Request Status",
                data: statusData
            }]
        },

        options: {
            responsive: true
        }
    }
);
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


<?php if ($is_phcc_user) { ?>
<div class="modal fade"
     id="phccContextModal"
     tabindex="-1"
     aria-labelledby="phccContextModalLabel"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="phccContextModalLabel">
                        Select PHCC Center and Clinic
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <?php if ($context_error !== "") { ?>
                        <div class="alert alert-danger">
                            <?php echo htmlspecialchars($context_error); ?>
                        </div>
                    <?php } ?>
                    <div class="mb-3">
                        <label for="phcc_center_id" class="form-label fw-bold">PHCC Center</label>
                        <select name="phcc_center_id" id="phcc_center_id" class="form-select" required>
                            <option value="">Select a center</option>
                            <?php foreach ($phcc_centers as $center) { ?>
                                <option value="<?php echo (int) $center["center_id"]; ?>"
                                    <?php echo ($context_center_id === (int) $center["center_id"]) ? "selected" : ""; ?>>
                                    <?php echo htmlspecialchars($center["center_name"]); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label for="clinic_number" class="form-label fw-bold">Clinic Number</label>
                        <input type="text"
                               name="clinic_number"
                               id="clinic_number"
                               class="form-control"
                               value="<?php echo htmlspecialchars($context_clinic_number); ?>"
                               placeholder="Enter clinic number"
                               required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="select_phcc_context" class="btn btn-primary">Select</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php } ?>

<?php if ($is_phcc_user && $context_error !== "") { ?>
<script>
document.addEventListener("DOMContentLoaded", function () {
    const modalElement = document.getElementById("phccContextModal");
    if (modalElement) {
        bootstrap.Modal.getOrCreateInstance(modalElement).show();
    }
});
</script>
<?php } ?>

</body>

</html>