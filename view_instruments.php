<?php

session_start();

include "config.php";


/*
|--------------------------------------------------------------------------
| Check login
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user_id"])) {

    header("Location: login.php");

    exit();
}


$user_id = (int) ($_SESSION["user_id"] ?? 0);
$role_id = (int) ($_SESSION["role_id"] ?? 0);
$department_id = (int) ($_SESSION["department_id"] ?? 0);

// Read the role name from the database instead of assuming fixed role IDs.
$role_name = "";
$role_stmt = $conn->prepare("SELECT r.role_name FROM users u LEFT JOIN roles r ON u.role_id = r.role_id WHERE u.user_id = ? LIMIT 1");
if ($role_stmt) {
    $role_stmt->bind_param("i", $user_id);
    $role_stmt->execute();
    $role_row = $role_stmt->get_result()->fetch_assoc();
    $role_name = strtolower(trim((string) ($role_row["role_name"] ?? "")));
    $role_stmt->close();
}

$is_admin = ($role_id === 1 || $role_name === "admin" || str_contains($role_name, "administrator"));
$is_cssd = ($role_id === 2 || str_contains($role_name, "cssd") || str_contains($role_name, "sterile"));
$is_department_user = (!$is_admin && !$is_cssd && $department_id > 0);


/*
|--------------------------------------------------------------------------
| Find PHCC department
|--------------------------------------------------------------------------
*/

$phcc_department_id = 0;


$phcc_department_query = mysqli_query(
    $conn,
    "
    SELECT department_id
    FROM departments
    WHERE department_name = 'PHCC'
    LIMIT 1
    "
);


if ($phcc_department_query) {

    $phcc_department = mysqli_fetch_assoc(
        $phcc_department_query
    );


    if ($phcc_department) {

        $phcc_department_id =
            (int) $phcc_department["department_id"];
    }
}


/*
|--------------------------------------------------------------------------
| Detect PHCC user
|--------------------------------------------------------------------------
*/

$is_phcc_user = (

    $is_department_user &&

    $department_id === $phcc_department_id

);


/*
|--------------------------------------------------------------------------
| PHCC users use the PHCC request page
|--------------------------------------------------------------------------
*/

if ($is_phcc_user) {

    header("Location: view_phcc_requests.php");

    exit();
}


/*
|--------------------------------------------------------------------------
| Search and filter
|--------------------------------------------------------------------------
*/

$search = trim(
    $_GET["search"] ?? ""
);


$filter = $_GET["filter"] ?? "active";


$allowed_filters = [

    "active",

    "collected",

    "all"

];


if (!in_array($filter, $allowed_filters, true)) {

    $filter = "active";
}


$safe_search = mysqli_real_escape_string(

    $conn,

    $search

);


$status_filter = "";


if ($filter === "active") {

    $status_filter =
        "AND instruments.current_status != 'Collected'";


} elseif ($filter === "collected") {

    $status_filter =
        "AND instruments.current_status = 'Collected'";
}


/*
|--------------------------------------------------------------------------
| Instrument query
|--------------------------------------------------------------------------
| Admin and CSSD:
| See all hospital department instruments.
|
| Department users:
| See only instruments belonging to their own department.
|--------------------------------------------------------------------------
*/

if ($is_department_user) {

    $sql = "
        SELECT
            instruments.*,
            departments.department_name

        FROM instruments

        JOIN departments
            ON instruments.department_id =
               departments.department_id

        WHERE instruments.department_id = $department_id

        $status_filter

        AND (

            instruments.instrument_name
                LIKE '%$safe_search%'

            OR instruments.current_status
                LIKE '%$safe_search%'

            OR departments.department_name
                LIKE '%$safe_search%'

            OR instruments.item_type
                LIKE '%$safe_search%'

            OR instruments.item_category
                LIKE '%$safe_search%'

            OR instruments.is_urgent
                LIKE '%$safe_search%'

        )

        ORDER BY instruments.created_at DESC
    ";


} else {

    $sql = "
        SELECT
            instruments.*,
            departments.department_name

        FROM instruments

        JOIN departments
            ON instruments.department_id =
               departments.department_id

        WHERE 1 = 1

        $status_filter

        AND (

            instruments.instrument_name
                LIKE '%$safe_search%'

            OR instruments.current_status
                LIKE '%$safe_search%'

            OR departments.department_name
                LIKE '%$safe_search%'

            OR instruments.item_type
                LIKE '%$safe_search%'

            OR instruments.item_category
                LIKE '%$safe_search%'

            OR instruments.is_urgent
                LIKE '%$safe_search%'

        )

        ORDER BY instruments.created_at DESC
    ";
}


$result = mysqli_query(
    $conn,
    $sql
);


if (!$result) {

    die(

        "Instrument records error: "

        . mysqli_error($conn)

    );
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Instrument Records
    </title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

</head>

<body class="bg-light">

<?php include "navbar.php"; ?>


<div class="container-fluid px-4 mt-4 mb-5">

    <div class="card shadow">

        <div class="card-header bg-primary text-white">

            <h3 class="mb-0">

                Hospital Instrument / Set Requests

            </h3>

        </div>


        <div class="card-body">

            <?php if (isset($_GET["collection_success"])) { ?>
                <div class="alert alert-success">Collection confirmed successfully.</div>
            <?php } ?>


            <!-- Request type buttons -->

            <?php if ($is_admin || $is_cssd) { ?>

                <div class="mb-4">

                    <a
                        href="view_instruments.php"
                        class="btn btn-primary"
                    >

                        Hospital Requests

                    </a>


                    <a
                        href="view_phcc_requests.php"
                        class="btn btn-outline-primary"
                    >

                        PHCC Requests

                    </a>

                </div>

            <?php } ?>


            <!-- Status filters -->

            <div class="mb-3">

                <a
                    href="view_instruments.php?filter=active"
                    class="btn <?php

                    echo $filter === "active"
                        ? "btn-success"
                        : "btn-outline-success";

                    ?>"
                >

                    Active Items

                </a>


                <a
                    href="view_instruments.php?filter=collected"
                    class="btn <?php

                    echo $filter === "collected"
                        ? "btn-dark"
                        : "btn-outline-dark";

                    ?>"
                >

                    Collected Items

                </a>


                <a
                    href="view_instruments.php?filter=all"
                    class="btn <?php

                    echo $filter === "all"
                        ? "btn-secondary"
                        : "btn-outline-secondary";

                    ?>"
                >

                    All Items

                </a>

            </div>


            <!-- Search form -->

            <form
                method="GET"
                class="mb-4"
            >

                <input
                    type="hidden"
                    name="filter"
                    value="<?php

                    echo htmlspecialchars(
                        $filter
                    );

                    ?>"
                >


                <div class="input-group">

                    <input
                        type="text"
                        name="search"
                        class="form-control"
                        placeholder="Search name, type, category, status, department, or urgent"
                        value="<?php

                        echo htmlspecialchars(
                            $search
                        );

                        ?>"
                    >


                    <button
                        type="submit"
                        class="btn btn-primary"
                    >

                        Search

                    </button>


                    <?php if ($search !== "") { ?>

                        <a
                            href="view_instruments.php?filter=<?php

                            echo urlencode(
                                $filter
                            );

                            ?>"
                            class="btn btn-outline-secondary"
                        >

                            Clear

                        </a>

                    <?php } ?>

                </div>

            </form>


            <div class="table-responsive">


                <table class="table table-bordered table-striped align-middle">


                    <thead class="table-dark">

                        <tr>

                            <th>ID</th>

                            <th>Item Name</th>

                            <th>Item Type</th>

                            <th>Category</th>

                            <th>Department</th>

                            <th>Status</th>

                            <th>Urgent</th>

                            <th>Remarks</th>

                            <th>Action</th>

                        </tr>

                    </thead>


                    <tbody>


                    <?php if (mysqli_num_rows($result) > 0) { ?>


                        <?php while ($row = mysqli_fetch_assoc($result)) { ?>


                            <tr>


                                <td>

                                    <?php

                                    echo (int) $row["instrument_id"];

                                    ?>

                                </td>


                                <td>

                                    <?php

                                    echo htmlspecialchars(
                                        $row["instrument_name"]
                                    );

                                    ?>


                                    <?php

                                    if (

                                        $row["is_urgent"] === "Yes" &&

                                        $row["current_status"] !== "Collected"

                                    ) {

                                    ?>

                                        <span class="badge bg-danger">

                                            URGENT

                                        </span>

                                    <?php } ?>

                                </td>


                                <td>

                                    <?php

                                    echo htmlspecialchars(
                                        $row["item_type"] ?? ""
                                    );

                                    ?>

                                </td>


                                <td>

                                    <?php

                                    echo htmlspecialchars(
                                        $row["item_category"] ?? ""
                                    );

                                    ?>

                                </td>


                                <td>

                                    <?php

                                    echo htmlspecialchars(
                                        $row["department_name"]
                                    );

                                    ?>

                                </td>
                                                                <td>

                                    <?php

                                    echo htmlspecialchars(
                                        $row["current_status"]
                                    );

                                    ?>

                                </td>


                                <td>

                                    <?php if ($row["is_urgent"] === "Yes") { ?>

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

                                    echo nl2br(
                                        htmlspecialchars(
                                            $row["remarks"] ?? ""
                                        )
                                    );

                                    ?>

                                </td>


                                <td>

                                    <?php

                                    /*
                                    -------------------------------------------------------
                                    CSSD / ADMIN ACTIONS
                                    -------------------------------------------------------
                                    */

                                    if (

                                        ($is_admin || $is_cssd)

                                        &&

                                        $row["current_status"] !== "Collected"

                                        &&

                                        $row["current_status"] !== "Ready"

                                    ) {

                                    ?>

                                        <a
                                            class="btn btn-sm btn-warning mb-1"
                                            href="update_status.php?id=<?php
                                            echo (int)$row["instrument_id"];
                                            ?>"
                                        >

                                            Update

                                        </a>


                                        <a
                                            class="btn btn-sm btn-danger mb-1"
                                            href="damage_report.php?id=<?php
                                            echo (int)$row["instrument_id"];
                                            ?>"
                                        >

                                            Damage

                                        </a>

                                        <br>

                                    <?php } ?>


                                    <a
                                        class="btn btn-sm btn-info mb-1"
                                        href="instrument_history.php?id=<?php
                                        echo (int)$row["instrument_id"];
                                        ?>"
                                    >

                                        History

                                    </a>


                                    <a
                                        class="btn btn-sm btn-primary mb-1"
                                        href="instrument_details.php?id=<?php
                                        echo (int)$row["instrument_id"];
                                        ?>"
                                    >

                                        Details

                                    </a>


                                    <?php

                                    /*
                                    -------------------------------------------------------
                                    DEPARTMENT USER
                                    -------------------------------------------------------
                                    Only the department that owns the request
                                    can confirm collection.
                                    -------------------------------------------------------
                                    */

                                    $can_confirm_collection = (
                                        !$is_admin
                                        && !$is_cssd
                                        && $department_id > 0
                                        && (int) $row["department_id"] === $department_id
                                        && in_array(strtolower(trim((string) $row["current_status"])), ["ready", "ready for collection"], true)
                                    );

                                    if ($can_confirm_collection) {

                                    ?>

                                        <br>

                                        <a
                                            class="btn btn-sm btn-success mb-1"
                                            href="collect_instrument.php?id=<?php
                                            echo (int)$row["instrument_id"];
                                            ?>"
                                        >

                                            Confirm Collection

                                        </a>

                                    <?php } ?>

                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>

                            <td
                                colspan="9"
                                class="text-center text-muted"
                            >

                                No instrument or set records were found.

                            </td>

                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>
                        <a
                href="dashboard.php"
                class="btn btn-secondary"
            >

                Back to Dashboard

            </a>

        </div>

    </div>

</div>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

</body>

</html>

                        