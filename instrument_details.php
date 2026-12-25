<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$instrument_id = $_GET["id"];

$instrument = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT instruments.*, departments.department_name, users.full_name AS received_by_name
    FROM instruments
    JOIN departments ON instruments.department_id = departments.department_id
    JOIN users ON instruments.received_by = users.user_id
    WHERE instruments.instrument_id='$instrument_id'
"));

$status_history = mysqli_query($conn, "
    SELECT statuses.*, users.full_name
    FROM statuses
    JOIN users ON statuses.updated_by = users.user_id
    WHERE statuses.instrument_id='$instrument_id'
    ORDER BY statuses.updated_at ASC
");

$damage_history = mysqli_query($conn, "
    SELECT damage_records.*, users.full_name
    FROM damage_records
    JOIN users ON damage_records.recorded_by = users.user_id
    WHERE damage_records.instrument_id='$instrument_id'
    ORDER BY damage_records.recorded_at DESC
");

$collection_history = mysqli_query($conn, "
    SELECT collection_records.*, 
           collector.full_name AS collected_by_name,
           cssd.full_name AS handed_over_by_name
    FROM collection_records
    JOIN users AS collector ON collection_records.collected_by = collector.user_id
    JOIN users AS cssd ON collection_records.handed_over_by = cssd.user_id
    WHERE collection_records.instrument_id='$instrument_id'
    ORDER BY collection_records.collected_at DESC
");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Instrument Details</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container mt-5">

    <div class="card shadow mb-4">
        <div class="card-header bg-primary text-white">
            <h3>Instrument / Set Details</h3>
        </div>

        <div class="card-body">
            <p><strong>Name:</strong> <?php echo $instrument["instrument_name"]; ?></p>
            <p><strong>Type:</strong> <?php echo $instrument["item_type"]; ?></p>
            <p><strong>Category:</strong> <?php echo $instrument["item_category"]; ?></p>
            <p><strong>Department:</strong> <?php echo $instrument["department_name"]; ?></p>
            <p><strong>Received By:</strong> <?php echo $instrument["received_by_name"]; ?></p>
            <p><strong>Current Status:</strong> <?php echo $instrument["current_status"]; ?></p>

            

            <p><strong>Urgent:</strong>
                <?php if ($instrument["is_urgent"] == "Yes") { ?>
                    <span class="badge bg-danger">URGENT</span>
                <?php } else { ?>
                    <span class="badge bg-secondary">No</span>
                <?php } ?>
            </p>

            <p><strong>Remarks:</strong> <?php echo $instrument["remarks"]; ?></p>
            <p><strong>Created At:</strong> <?php echo $instrument["created_at"]; ?></p>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header bg-dark text-white">
            <h4>Status Timeline</h4>
        </div>

        <div class="card-body">

            <?php while ($row = mysqli_fetch_assoc($status_history)) { ?>

                <div class="border-start border-4 border-primary ps-3 mb-4">

                    <h5>
                        <?php echo $row["status_name"]; ?>
                    </h5>

                    <p class="mb-1">
                        <strong>Updated By:</strong>
                        <?php echo $row["full_name"]; ?>
                    </p>

                    <p class="text-muted">
                        <strong>Date & Time:</strong>
                        <?php echo $row["updated_at"]; ?>
                    </p>

                </div>

            <?php } ?>

        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header bg-danger text-white">
            <h4>Damage History</h4>
        </div>

        <div class="card-body">
            <table class="table table-bordered table-striped">
                <tr>
                    <th>Damage Comment</th>
                    <th>Recorded By</th>
                    <th>Recorded At</th>
                </tr>

                <?php while ($row = mysqli_fetch_assoc($damage_history)) { ?>
                    <tr>
                        <td><?php echo $row["damage_comment"]; ?></td>
                        <td><?php echo $row["full_name"]; ?></td>
                        <td><?php echo $row["recorded_at"]; ?></td>
                    </tr>
                <?php } ?>
            </table>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header bg-success text-white">
            <h4>Collection History</h4>
        </div>

        <div class="card-body">
            <table class="table table-bordered table-striped">
                <tr>
                    <th>Collected By</th>
                    <th>Handed Over By</th>
                    <th>Collected At</th>
                </tr>

                <?php while ($row = mysqli_fetch_assoc($collection_history)) { ?>
                    <tr>
                        <td><?php echo $row["collected_by_name"]; ?></td>
                        <td><?php echo $row["handed_over_by_name"]; ?></td>
                        <td><?php echo $row["collected_at"]; ?></td>
                    </tr>
                <?php } ?>
            </table>
        </div>
    </div>

    <a href="view_instruments.php" class="btn btn-secondary">
        Back to Instruments
    </a>

</div>

</body>