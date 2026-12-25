<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$total = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM instruments"));
$ready = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM instruments WHERE current_status='Ready'"));
$urgent = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM instruments WHERE is_urgent='Yes' AND current_status != 'Collected'"));
$damaged = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM damage_records"));
$collections = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM collection_records"));

$by_department = mysqli_query($conn, "
    SELECT departments.department_name, COUNT(instruments.instrument_id) AS total
    FROM departments
    LEFT JOIN instruments ON departments.department_id = instruments.department_id
    GROUP BY departments.department_id
");

$urgent_items = mysqli_query($conn, "
    SELECT instruments.*, departments.department_name
    FROM instruments
    JOIN departments ON instruments.department_id = departments.department_id
    WHERE instruments.is_urgent='Yes'
    AND instruments.current_status != 'Collected'
    ORDER BY instruments.created_at ASC
");

$collection_records = mysqli_query($conn, "
    SELECT 
        collection_records.collection_id,
        instruments.instrument_name,
        instruments.item_type,
        departments.department_name,
        collector.full_name AS collected_by_name,
        cssd.full_name AS handed_over_by_name,
        collection_records.collected_at
    FROM collection_records
    JOIN instruments ON collection_records.instrument_id = instruments.instrument_id
    JOIN departments ON instruments.department_id = departments.department_id
    JOIN users AS collector ON collection_records.collected_by = collector.user_id
    JOIN users AS cssd ON collection_records.handed_over_by = cssd.user_id
    ORDER BY collection_records.collected_at DESC
");
?>

<!DOCTYPE html>
<html>
<head>
    <title>CSSD PDF Report</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        @media print {
            .no-print {
                display: none;
            }
        }
    </style>
</head>

<body>

<div class="container mt-4">

    <div class="text-center mb-4">
        <h2>CSSD Tracking System Report</h2>
        <p>Generated on: <?php echo date("Y-m-d H:i:s"); ?></p>
    </div>

    <hr>

    <h4>Summary</h4>

    <table class="table table-bordered">
        <tr>
            <th>Total Instruments / Sets</th>
            <td><?php echo $total["total"]; ?></td>
        </tr>

        <tr>
            <th>Ready Items</th>
            <td><?php echo $ready["total"]; ?></td>
        </tr>

        <tr>
            <th>Active Urgent Items</th>
            <td><?php echo $urgent["total"]; ?></td>
        </tr>

        <tr>
            <th>Damage Reports</th>
            <td><?php echo $damaged["total"]; ?></td>
        </tr>

        <tr>
            <th>Total Collections</th>
            <td><?php echo $collections["total"]; ?></td>
        </tr>
    </table>

    <h4>Instruments / Sets by Department</h4>

    <table class="table table-bordered">
        <tr>
            <th>Department</th>
            <th>Total Items</th>
        </tr>

        <?php while ($row = mysqli_fetch_assoc($by_department)) { ?>
            <tr>
                <td><?php echo $row["department_name"]; ?></td>
                <td><?php echo $row["total"]; ?></td>
            </tr>
        <?php } ?>
    </table>

    <h4>Active Urgent Items</h4>

    <table class="table table-bordered">
        <tr>
            <th>Item Name</th>
            <th>Type</th>
            <th>Department</th>
            <th>Status</th>
        </tr>

        <?php while ($row = mysqli_fetch_assoc($urgent_items)) { ?>
            <tr>
                <td><?php echo $row["instrument_name"]; ?></td>
                <td><?php echo $row["item_type"]; ?></td>
                <td><?php echo $row["department_name"]; ?></td>
                <td><?php echo $row["current_status"]; ?></td>
            </tr>
        <?php } ?>
    </table>

    <h4>Collection Accountability Log</h4>

    <table class="table table-bordered">
        <tr>
            <th>ID</th>
            <th>Item Name</th>
            <th>Type</th>
            <th>Department</th>
            <th>Collected By</th>
            <th>Handed Over By</th>
            <th>Collected At</th>
        </tr>

        <?php while ($row = mysqli_fetch_assoc($collection_records)) { ?>
            <tr>
                <td><?php echo $row["collection_id"]; ?></td>
                <td><?php echo $row["instrument_name"]; ?></td>
                <td><?php echo $row["item_type"]; ?></td>
                <td><?php echo $row["department_name"]; ?></td>
                <td><?php echo $row["collected_by_name"]; ?></td>
                <td><?php echo $row["handed_over_by_name"]; ?></td>
                <td><?php echo $row["collected_at"]; ?></td>
            </tr>
        <?php } ?>
    </table>

    <br>

    <button onclick="window.print()" class="btn btn-primary no-print">
        Download / Print PDF
    </button>

    <a href="reports.php" class="btn btn-secondary no-print">
        Back
    </a>

</div>

</body>
</html>