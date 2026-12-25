<?php
session_start();
include "config.php";

/*
|--------------------------------------------------------------------------
| 1. Login protection
|--------------------------------------------------------------------------
| If the user is not logged in, return them to login.php.
*/
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

/*
|--------------------------------------------------------------------------
| 2. Logged-in user information
|--------------------------------------------------------------------------
*/
$user_id = (int) $_SESSION["user_id"];
$role_id = (int) $_SESSION["role_id"];
$department_id = (int) $_SESSION["department_id"];

/*
| Role IDs:
| 1 = Admin
| 2 = CSSD Staff
| 3 = Department User
*/
$is_admin = ($role_id === 1);
$is_cssd = ($role_id === 2);
$is_department_user = ($role_id === 3);


/*
|--------------------------------------------------------------------------
| Redirect PHCC users to the PHCC dashboard
|--------------------------------------------------------------------------
*/
if ($is_department_user) {
    $phcc_department_result = mysqli_query($conn, "
        SELECT department_id
        FROM departments
        WHERE department_name = 'PHCC'
        LIMIT 1
    ");

    if ($phcc_department_result) {
        $phcc_department = mysqli_fetch_assoc($phcc_department_result);

        if (
            $phcc_department &&
            $department_id === (int) $phcc_department["department_id"]
        ) {
            header("Location: phcc_dashboard.php");
            exit();
        }
    }
}

/*
|--------------------------------------------------------------------------
| 3. Get logged-in user's name, role and department
|--------------------------------------------------------------------------
*/
$user_info_query = mysqli_query($conn, "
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

if (!$user_info_query) {
    die("User information error: " . mysqli_error($conn));
}

$user_info = mysqli_fetch_assoc($user_info_query);

if (!$user_info) {
    die("User account could not be found.");
}

/*
|--------------------------------------------------------------------------
| 4. Dashboard statistics (EXCLUDES PHCC FOR ADMIN/CSSD)
|--------------------------------------------------------------------------
| Admin and CSSD see hospital-wide information (excluding PHCC).
| Department users see only their own department.
*/
if ($is_admin || $is_cssd) {

    // Exclude PHCC instruments from total count
    $total_instruments = mysqli_fetch_assoc(
        mysqli_query($conn, "
            SELECT COUNT(*) AS total
            FROM instruments
            LEFT JOIN departments ON instruments.department_id = departments.department_id
            WHERE departments.department_name != 'PHCC' OR departments.department_name IS NULL
        ")
    );

    // Exclude PHCC instruments from ready count
    $ready_instruments = mysqli_fetch_assoc(
        mysqli_query($conn, "
            SELECT COUNT(*) AS total
            FROM instruments
            LEFT JOIN departments ON instruments.department_id = departments.department_id
            WHERE instruments.current_status = 'Ready'
            AND (departments.department_name != 'PHCC' OR departments.department_name IS NULL)
        ")
    );

    // Exclude PHCC instruments from urgent count
    $urgent_count = mysqli_fetch_assoc(
        mysqli_query($conn, "
            SELECT COUNT(*) AS total
            FROM instruments
            LEFT JOIN departments ON instruments.department_id = departments.department_id
            WHERE instruments.is_urgent = 'Yes'
            AND instruments.current_status != 'Collected'
            AND (departments.department_name != 'PHCC' OR departments.department_name IS NULL)
        ")
    );

    // Exclude PHCC records from damage count
    $damaged_instruments = mysqli_fetch_assoc(
        mysqli_query($conn, "
            SELECT COUNT(damage_records.damage_id) AS total
            FROM damage_records
            JOIN instruments ON damage_records.instrument_id = instruments.instrument_id
            LEFT JOIN departments ON instruments.department_id = departments.department_id
            WHERE departments.department_name != 'PHCC' OR departments.department_name IS NULL
        ")
    );

    // Exclude PHCC records from collections count
    $total_collections = mysqli_fetch_assoc(
        mysqli_query($conn, "
            SELECT COUNT(collection_records.collection_id) AS total
            FROM collection_records
            JOIN instruments ON collection_records.instrument_id = instruments.instrument_id
            LEFT JOIN departments ON instruments.department_id = departments.department_id
            WHERE departments.department_name != 'PHCC' OR departments.department_name IS NULL
        ")
    );

} else {

    $total_instruments = mysqli_fetch_assoc(
        mysqli_query($conn, "
            SELECT COUNT(*) AS total
            FROM instruments
            WHERE department_id = $department_id
        ")
    );

    $ready_instruments = mysqli_fetch_assoc(
        mysqli_query($conn, "
            SELECT COUNT(*) AS total
            FROM instruments
            WHERE department_id = $department_id
            AND current_status = 'Ready'
        ")
    );

    $urgent_count = mysqli_fetch_assoc(
        mysqli_query($conn, "
            SELECT COUNT(*) AS total
            FROM instruments
            WHERE department_id = $department_id
            AND is_urgent = 'Yes'
            AND current_status != 'Collected'
        ")
    );

    $damaged_instruments = mysqli_fetch_assoc(
        mysqli_query($conn, "
            SELECT COUNT(*) AS total
            FROM damage_records
            JOIN instruments
                ON damage_records.instrument_id = instruments.instrument_id
            WHERE instruments.department_id = $department_id
        ")
    );

    $total_collections = mysqli_fetch_assoc(
        mysqli_query($conn, "
            SELECT COUNT(*) AS total
            FROM collection_records
            JOIN instruments
                ON collection_records.instrument_id = instruments.instrument_id
            WHERE instruments.department_id = $department_id
        ")
    );
}

/*
|--------------------------------------------------------------------------
| 5. Admin management statistics
|--------------------------------------------------------------------------
| Only Admin needs hospital-wide department and user counts.
| Excludes the PHCC department entry from counts.
*/
$total_departments = ["total" => 0];
$total_users = ["total" => 0];

if ($is_admin) {
    $total_departments = mysqli_fetch_assoc(
        mysqli_query($conn, "
            SELECT COUNT(*) AS total
            FROM departments
            WHERE department_name != 'PHCC'
        ")
    );

    $total_users = mysqli_fetch_assoc(
        mysqli_query($conn, "
            SELECT COUNT(*) AS total
            FROM users
            LEFT JOIN departments ON users.department_id = departments.department_id
            WHERE departments.department_name != 'PHCC' OR departments.department_name IS NULL
        ")
    );
}

/*
|--------------------------------------------------------------------------
| 6. Active hospital requests (EXCLUDES PHCC)
|--------------------------------------------------------------------------
| Every request that is not Collected appears here.
| Urgent requests appear first, then normal requests.
| Department users see only their own department.
*/
if ($is_admin || $is_cssd) {

    $active_items = mysqli_query($conn, "
        SELECT
            instruments.*,
            departments.department_name
        FROM instruments
        JOIN departments
            ON instruments.department_id = departments.department_id
        WHERE instruments.current_status != 'Collected'
        AND departments.department_name != 'PHCC'
        ORDER BY
            CASE
                WHEN instruments.is_urgent = 'Yes' THEN 0
                ELSE 1
            END,
            instruments.created_at ASC
    ");

} else {

    $active_items = mysqli_query($conn, "
        SELECT
            instruments.*,
            departments.department_name
        FROM instruments
        JOIN departments
            ON instruments.department_id = departments.department_id
        WHERE instruments.current_status != 'Collected'
        AND instruments.department_id = $department_id
        ORDER BY
            CASE
                WHEN instruments.is_urgent = 'Yes' THEN 0
                ELSE 1
            END,
            instruments.created_at ASC
    ");
}

if (!$active_items) {
    die("Active requests error: " . mysqli_error($conn));
}

/*
|--------------------------------------------------------------------------
| 7. Recent activity (EXCLUDES PHCC)
|--------------------------------------------------------------------------
*/
if ($is_admin || $is_cssd) {

    $recent_activity = mysqli_query($conn, "
        SELECT
            statuses.status_name,
            statuses.updated_at,
            instruments.instrument_name,
            departments.department_name,
            users.full_name
        FROM statuses
        JOIN instruments
            ON statuses.instrument_id = instruments.instrument_id
        JOIN departments
            ON instruments.department_id = departments.department_id
        JOIN users
            ON statuses.updated_by = users.user_id
        WHERE departments.department_name != 'PHCC'
        ORDER BY statuses.updated_at DESC
        LIMIT 5
    ");

} else {

    $recent_activity = mysqli_query($conn, "
        SELECT
            statuses.status_name,
            statuses.updated_at,
            instruments.instrument_name,
            departments.department_name,
            users.full_name
        FROM statuses
        JOIN instruments
            ON statuses.instrument_id = instruments.instrument_id
        JOIN departments
            ON instruments.department_id = departments.department_id
        JOIN users
            ON statuses.updated_by = users.user_id
        WHERE instruments.department_id = $department_id
        ORDER BY statuses.updated_at DESC
        LIMIT 5
    ");
}

if (!$recent_activity) {
    die("Recent activity error: " . mysqli_error($conn));
}

/*
|--------------------------------------------------------------------------
| 8. Instruments / sets by department chart (EXCLUDES PHCC)
|--------------------------------------------------------------------------
*/
$department_names = [];
$department_totals = [];

if ($is_admin || $is_cssd) {

    $dept_query = mysqli_query($conn, "
        SELECT
            departments.department_name,
            COUNT(instruments.instrument_id) AS total
        FROM departments
        LEFT JOIN instruments
            ON departments.department_id = instruments.department_id
        WHERE departments.department_name != 'PHCC'
        GROUP BY
            departments.department_id,
            departments.department_name
        ORDER BY departments.department_name ASC
    ");

} else {

    $dept_query = mysqli_query($conn, "
        SELECT
            departments.department_name,
            COUNT(instruments.instrument_id) AS total
        FROM departments
        LEFT JOIN instruments
            ON departments.department_id = instruments.department_id
        WHERE departments.department_id = $department_id
        GROUP BY
            departments.department_id,
            departments.department_name
    ");
}

if (!$dept_query) {
    die("Department chart error: " . mysqli_error($conn));
}

while ($row = mysqli_fetch_assoc($dept_query)) {
    $department_names[] = $row["department_name"];
    $department_totals[] = (int) $row["total"];
}

/*
|--------------------------------------------------------------------------
| 9. Status distribution chart (EXCLUDES PHCC)
|--------------------------------------------------------------------------
*/
$status_names = [];
$status_totals = [];

if ($is_admin || $is_cssd) {

    $status_query = mysqli_query($conn, "
        SELECT
            instruments.current_status,
            COUNT(*) AS total
        FROM instruments
        LEFT JOIN departments ON instruments.department_id = departments.department_id
        WHERE departments.department_name != 'PHCC' OR departments.department_name IS NULL
        GROUP BY instruments.current_status
        ORDER BY instruments.current_status ASC
    ");

} else {

    $status_query = mysqli_query($conn, "
        SELECT
            current_status,
            COUNT(*) AS total
        FROM instruments
        WHERE department_id = $department_id
        GROUP BY current_status
        ORDER BY current_status ASC
    ");
}

if (!$status_query) {
    die("Status chart error: " . mysqli_error($conn));
}

while ($row = mysqli_fetch_assoc($status_query)) {
    $status_names[] = $row["current_status"];
    $status_totals[] = (int) $row["total"];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>CSSD Dashboard</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container mt-4 mb-5">

    <!-- System header -->
    <div class="card shadow mb-4">

        <div class="card-header bg-primary text-white">

            <h2>
                Central Sterile Services Department (CSSD)
            </h2>

            <h5>
                Instrument Tracking and Sterilization Management System
            </h5>

        </div>

        <div class="card-body">

            <div class="row">

                <div class="col-md-3 mb-2">
                    <strong>Logged-in user:</strong><br>

                    <?php
                    echo htmlspecialchars(
                        $user_info["full_name"]
                    );
                    ?>
                </div>

                <div class="col-md-3 mb-2">
                    <strong>Role:</strong><br>

                    <?php
                    echo htmlspecialchars(
                        $user_info["role_name"]
                    );
                    ?>
                </div>

                <div class="col-md-3 mb-2">
                    <strong>Department:</strong><br>

                    <?php
                    echo htmlspecialchars(
                        $user_info["department_name"] ?? "Not assigned"
                    );
                    ?>
                </div>

                <div class="col-md-3 mb-2">
                    <strong>Date:</strong><br>

                    <?php echo date("Y-m-d"); ?>
                </div>

            </div>

        </div>

    </div>

    <!-- Hospital module toolbar -->
    <div class="card shadow-sm mb-4">

        <div class="card-body">

            <div class="d-flex flex-wrap gap-2">

                <a href="add_instrument.php"
                   class="btn btn-primary">
                    Add Instrument / Set
                </a>

                <a href="view_instruments.php"
                   class="btn btn-outline-primary">
                    View Requests
                </a>

                <a href="notifications.php"
                   class="btn btn-outline-info">
                    Notifications
                </a>

                <a href="view_collection_records.php"
                   class="btn btn-outline-dark">
                    Collection Records
                </a>

                <a href="view_damage_reports.php"
                   class="btn btn-outline-danger">
                    Damage / Missing Reports
                </a>

                <?php if ($is_admin || $is_cssd) { ?>

                    <a href="reports.php"
                       class="btn btn-outline-secondary">
                        Reports
                    </a>

                <?php } ?>

            </div>

        </div>

    </div>

    <!-- Main statistics -->
    <div class="row mb-4">

        <div class="col-md-3 mb-3">

            <div class="card text-center bg-primary text-white h-100">

                <div class="card-body">

                    <h5>Total Items</h5>

                    <h2>
                        <?php echo (int) $total_instruments["total"]; ?>
                    </h2>

                </div>

            </div>

        </div>

        <div class="col-md-3 mb-3">

            <div class="card text-center bg-success text-white h-100">

                <div class="card-body">

                    <h5>Ready</h5>

                    <h2>
                        <?php echo (int) $ready_instruments["total"]; ?>
                    </h2>

                </div>

            </div>

        </div>

        <div class="col-md-3 mb-3">

            <div class="card text-center bg-danger text-white h-100">

                <div class="card-body">

                    <h5>Urgent Requests</h5>

                    <h2>
                        <?php echo (int) $urgent_count["total"]; ?>
                    </h2>

                </div>

            </div>

        </div>

        <div class="col-md-3 mb-3">

            <div class="card text-center bg-dark text-white h-100">

                <div class="card-body">

                    <h5>Collections</h5>

                    <h2>
                        <?php echo (int) $total_collections["total"]; ?>
                    </h2>

                </div>

            </div>

        </div>

    </div>

    <!-- Centered damage report card -->
    <div class="row justify-content-center mb-4">

        <div class="col-md-4 mb-3">

            <div class="card text-center bg-warning h-100">

                <div class="card-body">

                    <h5>Damage / Missing Reports</h5>

                    <h2>
                        <?php echo (int) $damaged_instruments["total"]; ?>
                    </h2>

                </div>

            </div>

        </div>

    </div>

    <?php if ($is_admin) { ?>

        <!-- Admin statistics -->
        <div class="row justify-content-center mb-4">

            <div class="col-md-4 mb-3">

                <div class="card text-center bg-info h-100">

                    <div class="card-body">

                        <h5>Departments</h5>

                        <h2>
                            <?php echo (int) $total_departments["total"]; ?>
                        </h2>

                    </div>

                </div>

            </div>

            <div class="col-md-4 mb-3">

                <div class="card text-center bg-secondary text-white h-100">

                    <div class="card-body">

                        <h5>Users</h5>

                        <h2>
                            <?php echo (int) $total_users["total"]; ?>
                        </h2>

                    </div>

                </div>

            </div>

        </div>

    <?php } ?>

    <?php if ($is_admin) { ?>

        <div class="row justify-content-center mb-4">
            <div class="col-md-6">
                <div class="card shadow-sm border-success h-100">
                    <div class="card-body text-center">
                        <h4 class="card-title">Department Instrument Lists</h4>
                        <p class="card-text text-muted">
                            Add, edit, and delete dropdown instrument names for every hospital department and PHCC.
                        </p>
                        <a href="manage_department_instruments.php"
                           class="btn btn-success">
                            Manage Instrument Lists
                        </a>
                    </div>
                </div>
            </div>
        </div>

    <?php } ?>

    <!-- Active hospital requests -->
    <div class="card mb-4 border-primary">

        <div class="card-header bg-primary text-white">

            <h4 class="mb-0">
                Active Hospital Sterilization Requests
            </h4>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-striped align-middle">

                    <thead class="table-dark">

                    <tr>
                        <th>Item Name</th>
                        <th>Type</th>
                        <th>Department</th>
                        <th>Status</th>
                        <th>Urgent</th>
                        <th>Action</th>
                    </tr>

                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($active_items) > 0) { ?>

                        <?php while ($item = mysqli_fetch_assoc($active_items)) { ?>

                            <tr <?php
                            if ($item["is_urgent"] === "Yes") {
                                echo 'class="table-danger"';
                            }
                            ?>>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $item["instrument_name"]
                                    );
                                    ?>

                                    <?php if ($item["is_urgent"] === "Yes") { ?>

                                        <span class="badge bg-danger">
                                            URGENT
                                        </span>

                                    <?php } ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $item["item_type"] ?? ""
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $item["department_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $item["current_status"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php if ($item["is_urgent"] === "Yes") { ?>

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

                                    <a href="instrument_details.php?id=<?php
                                    echo (int) $item["instrument_id"];
                                    ?>"
                                       class="btn btn-sm btn-primary mb-1">
                                        Details
                                    </a>

                                    <a href="instrument_history.php?id=<?php
                                    echo (int) $item["instrument_id"];
                                    ?>"
                                       class="btn btn-sm btn-info mb-1">
                                        History
                                    </a>

                                    <?php if ($is_admin || $is_cssd) { ?>

                                        <a href="update_status.php?id=<?php
                                        echo (int) $item["instrument_id"];
                                        ?>"
                                           class="btn btn-sm btn-warning mb-1">
                                            Update Status
                                        </a>

                                        <a href="damage_report.php?id=<?php
                                        echo (int) $item["instrument_id"];
                                        ?>"
                                           class="btn btn-sm btn-danger mb-1">
                                            Damage / Missing
                                        </a>


                                    <?php } ?>

                                    <?php
                                    $normalized_status = strtolower(trim((string) $item["current_status"]));
                                    $can_confirm_collection = (
                                        $is_department_user
                                        && $department_id > 0
                                        && (int) $item["department_id"] === $department_id
                                        && in_array($normalized_status, ["ready", "ready for collection"], true)
                                    );
                                    if ($can_confirm_collection) {
                                    ?>
                                        <a href="collect_instrument.php?id=<?php echo (int) $item["instrument_id"]; ?>"
                                           class="btn btn-sm btn-success mb-1">
                                            Confirm Collection
                                        </a>
                                    <?php } ?>

                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>

                            <td colspan="6"
                                class="text-center text-muted">
                                No active hospital requests were found.
                            </td>

                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

    <!-- CSSD workflow -->
    <div class="card shadow-sm mb-4">

        <div class="card-header bg-dark text-white">

            <h4 class="mb-0">
                CSSD Workflow
            </h4>

        </div>

        <div class="card-body text-center">

            <span class="badge bg-secondary p-3 mb-2">
                Received
            </span>

            <span class="mx-2">→</span>

            <span class="badge bg-primary p-3 mb-2">
                In the Washer
            </span>

            <span class="mx-2">→</span>

            <span class="badge bg-warning text-dark p-3 mb-2">
                Packing
            </span>

            <span class="mx-2">→</span>

            <span class="badge bg-info text-dark p-3 mb-2">
                In the Steam
            </span>

            <span class="mx-2">→</span>

            <span class="badge bg-success p-3 mb-2">
                Ready
            </span>

            <span class="mx-2">→</span>

            <span class="badge bg-dark p-3 mb-2">
                Collected
            </span>

        </div>

    </div>

    <!-- Recent activity -->
    <div class="card shadow-sm mb-4">

        <div class="card-header bg-secondary text-white">

            <h4 class="mb-0">
                Recent Activity
            </h4>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-striped align-middle">

                    <thead>

                    <tr>
                        <th>Item</th>
                        <th>Department</th>
                        <th>Status</th>
                        <th>Updated By</th>
                        <th>Time</th>
                    </tr>

                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($recent_activity) > 0) { ?>

                        <?php while ($activity = mysqli_fetch_assoc($recent_activity)) { ?>

                            <tr>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $activity["instrument_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $activity["department_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $activity["status_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $activity["full_name"]
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $activity["updated_at"]
                                    );
                                    ?>
                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>

                            <td colspan="5"
                                class="text-center text-muted">

                                No recent activity was found.

                            </td>

                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

    <!-- Charts -->
    <div class="row mb-4">

        <div class="col-md-6 mb-3">

            <div class="card shadow-sm h-100">

                <div class="card-header">

                    <?php if ($is_department_user) { ?>
                        Items in Your Department
                    <?php } else { ?>
                        Instruments / Sets by Department
                    <?php } ?>

                </div>

                <div class="card-body">
                    <canvas id="departmentChart"></canvas>
                </div>

            </div>

        </div>

        <div class="col-md-6 mb-3">

            <div class="card shadow-sm h-100">

                <div class="card-header">

                    Status Distribution

                </div>

                <div class="card-body">
                    <canvas id="statusChart"></canvas>
                </div>

            </div>

        </div>

    </div>


</div>

<script>
const departmentLabels =
    <?php echo json_encode($department_names); ?>;

const departmentData =
    <?php echo json_encode($department_totals); ?>;

new Chart(
    document.getElementById("departmentChart"),
    {
        type: "bar",

        data: {
            labels: departmentLabels,

            datasets: [{
                label: "Total Instruments / Sets",
                data: departmentData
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
                label: "Status Distribution",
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

</body>
</html>