<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$total = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM instruments"));
$ready = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM instruments WHERE current_status='Ready'"));
$damaged = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM damage_records"));
$collections = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM collection_records"));

$by_department = mysqli_query($conn, "
    SELECT departments.department_name, COUNT(instruments.instrument_id) AS total
    FROM departments
    LEFT JOIN instruments 
    ON departments.department_id = instruments.department_id
    GROUP BY departments.department_id
");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Reports</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container mt-5">

    <div class="card shadow">

        <div class="card-header bg-primary text-white">
            <h3>Reports</h3>
        </div>

        <div class="card-body">

            <div class="row mb-4">

                <div class="col-md-3">
                    <div class="card bg-primary text-white text-center">
                        <div class="card-body">
                            <h5>Total Instruments</h5>
                            <h2><?php echo $total["total"]; ?></h2>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card bg-success text-white text-center">
                        <div class="card-body">
                            <h5>Ready</h5>
                            <h2><?php echo $ready["total"]; ?></h2>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card bg-danger text-white text-center">
                        <div class="card-body">
                            <h5>Damage Reports</h5>
                            <h2><?php echo $damaged["total"]; ?></h2>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="card bg-dark text-white text-center">
                        <div class="card-body">
                            <h5>Collections</h5>
                            <h2><?php echo $collections["total"]; ?></h2>
                        </div>
                    </div>
                </div>

            </div>

            <h4>Instruments by Department</h4>

            <table class="table table-bordered table-striped">
                <tr>
                    <th>Department</th>
                    <th>Total Instruments</th>
                </tr>

                <?php while ($row = mysqli_fetch_assoc($by_department)) { ?>
                    <tr>
                        <td><?php echo $row["department_name"]; ?></td>
                        <td><?php echo $row["total"]; ?></td>
                    </tr>
                <?php } ?>
            </table>

            <a href="pdf_report.php" class="btn btn-danger">
                Generate PDF Report
            </a>

            <a href="dashboard.php" class="btn btn-secondary">
                Back to Dashboard
            </a>

        </div>

    </div>

</div>

</body>
</html>