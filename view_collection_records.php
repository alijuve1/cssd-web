<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$role_id = (int) ($_SESSION["role_id"] ?? 0);
$department_id = (int) ($_SESSION["department_id"] ?? 0);

$is_admin = ($role_id === 1);
$is_cssd = ($role_id === 2);
$is_department_user = ($role_id === 3);

/*
|--------------------------------------------------------------------------
| Detect PHCC user
|--------------------------------------------------------------------------
*/
$phcc_department_id = 0;

$phcc_department_query = mysqli_query($conn, "
    SELECT department_id
    FROM departments
    WHERE department_name = 'PHCC'
    LIMIT 1
");

if ($phcc_department_query) {

    $phcc_department =
        mysqli_fetch_assoc($phcc_department_query);

    if ($phcc_department) {
        $phcc_department_id =
            (int) $phcc_department["department_id"];
    }
}

$is_phcc_user = (
    $is_department_user &&
    $department_id === $phcc_department_id
);

if ($is_phcc_user) {
    header("Location: view_phcc_collection_records.php");
    exit();
}

/*
|--------------------------------------------------------------------------
| Collection records
|--------------------------------------------------------------------------
*/
if ($is_admin || $is_cssd) {

    $sql = "
        SELECT
            collection_records.collection_id,
            collection_records.instrument_id,
            collection_records.collected_at,

            instruments.instrument_name,

            departments.department_name,

            collector.full_name
                AS collected_by_name,

            cssd_user.full_name
                AS handed_over_by_name

        FROM collection_records

        JOIN instruments
            ON collection_records.instrument_id =
               instruments.instrument_id

        JOIN departments
            ON instruments.department_id =
               departments.department_id

        LEFT JOIN users AS collector
            ON collection_records.collected_by =
               collector.user_id

        JOIN users AS cssd_user
            ON collection_records.handed_over_by =
               cssd_user.user_id

        WHERE departments.department_name != 'PHCC'

        ORDER BY
            collection_records.collected_at DESC
    ";

} else {

    $sql = "
        SELECT
            collection_records.collection_id,
            collection_records.instrument_id,
            collection_records.collected_at,

            instruments.instrument_name,

            departments.department_name,

            collector.full_name
                AS collected_by_name,

            cssd_user.full_name
                AS handed_over_by_name

        FROM collection_records

        JOIN instruments
            ON collection_records.instrument_id =
               instruments.instrument_id

        JOIN departments
            ON instruments.department_id =
               departments.department_id

        LEFT JOIN users AS collector
            ON collection_records.collected_by =
               collector.user_id

        JOIN users AS cssd_user
            ON collection_records.handed_over_by =
               cssd_user.user_id

        WHERE instruments.department_id = $department_id

        ORDER BY
            collection_records.collected_at DESC
    ";
}

$result = mysqli_query($conn, $sql);

if (!$result) {
    die(
        "Collection records error: "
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

    <title>Hospital Collection Records</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container-fluid px-4 mt-4 mb-5">

    <div class="card shadow">

        <div class="card-header bg-success text-white">

            <h3 class="mb-0">
                Hospital Collection Records
            </h3>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-striped align-middle">

                    <thead class="table-dark">

                    <tr>
                        <th>Collection ID</th>
                        <th>Item Name</th>
                        <th>Collected Date and Time</th>
                        <th>Collected By</th>
                        <th>Handed Over By</th>
                        <th>Action</th>
                    </tr>

                    </thead>

                    <tbody>

                    <?php if (mysqli_num_rows($result) > 0) { ?>

                        <?php while ($row = mysqli_fetch_assoc($result)) { ?>

                            <tr>

                                <td>
                                    <?php
                                    echo (int) $row["collection_id"];
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $row["instrument_name"]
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
                                    echo htmlspecialchars(
                                        $row["collected_by_name"]
                                        ?? "Unknown department user"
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

                                    <a class="btn btn-sm btn-primary"
                                       href="instrument_details.php?id=<?php
                                       echo (int) $row["instrument_id"];
                                       ?>">

                                        Details

                                    </a>

                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>

                            <td colspan="6"
                                class="text-center text-muted">

                                No hospital collection records were found.

                            </td>

                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

            <a href="dashboard.php"
               class="btn btn-secondary">

                Back to Hospital Dashboard

            </a>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>