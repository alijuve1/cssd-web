<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$role_id = (int) $_SESSION["role_id"];
$department_id = (int) ($_SESSION["department_id"] ?? 0);

$is_admin = ($role_id === 1);
$is_cssd = ($role_id === 2);

if ($is_admin || $is_cssd) {

    $scope_sql = "";

} else {

    $scope_sql =
        "WHERE instruments.department_id = $department_id";
}

$result = mysqli_query($conn, "
    SELECT
        damage_records.damage_id,
        damage_records.instrument_id,
        damage_records.report_type,
        damage_records.damage_comment,
        damage_records.recorded_at,

        instruments.instrument_name,
        departments.department_name,

        users.full_name AS recorded_by_name

    FROM damage_records

    JOIN instruments
        ON damage_records.instrument_id =
           instruments.instrument_id

    JOIN departments
        ON instruments.department_id =
           departments.department_id

    JOIN users
        ON damage_records.recorded_by =
           users.user_id

    $scope_sql

    ORDER BY damage_records.recorded_at DESC
");

if (!$result) {
    die(
        "Damage / missing report error: "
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

    <title>Damage / Missing Reports</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

</head>

<body class="bg-light">

<?php include "navbar.php"; ?>

<div class="container-fluid px-4 mt-4 mb-5">

    <div class="card shadow">

        <div class="card-header bg-warning">

            <h3 class="mb-0">
                Hospital Damage / Missing Reports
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
                        <th>Report Type</th>
                        <th>Item Name</th>
                        <th>Department</th>
                        <th>Report Details</th>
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
                                    <?php echo (int) $row["damage_id"]; ?>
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
                                    <?php
                                    echo htmlspecialchars(
                                        $row["instrument_name"]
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
                                    echo nl2br(
                                        htmlspecialchars(
                                            $row["damage_comment"]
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

                                    <a href="instrument_details.php?id=<?php
                                    echo (int) $row["instrument_id"];
                                    ?>"
                                       class="btn btn-sm btn-primary">

                                        Details

                                    </a>

                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>

                            <td colspan="8"
                                class="text-center text-muted">

                                No damage or missing reports were found.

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