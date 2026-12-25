<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$instrument_id = $_GET["id"];

$instrument = mysqli_fetch_assoc(
    mysqli_query($conn,
    "SELECT * FROM instruments
     WHERE instrument_id='$instrument_id'")
);

$history = mysqli_query($conn,
"
SELECT
    statuses.status_name,
    statuses.updated_at,
    users.full_name
FROM statuses
JOIN users
ON statuses.updated_by = users.user_id
WHERE statuses.instrument_id='$instrument_id'
ORDER BY statuses.updated_at ASC
");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Instrument History</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<div class="container mt-5">

    <div class="card shadow">

        <div class="card-header bg-dark text-white">
            <h3>
                Instrument History
            </h3>
        </div>

        <div class="card-body">

            <h4>
                <?php echo $instrument["instrument_name"]; ?>
            </h4>

            <hr>

            <table class="table table-bordered">

                <tr>
                    <th>Status</th>
                    <th>Updated By</th>
                    <th>Date & Time</th>
                </tr>

                <?php while($row = mysqli_fetch_assoc($history)) { ?>

                    <tr>
                        <td><?php echo $row["status_name"]; ?></td>

                        <td><?php echo $row["full_name"]; ?></td>

                        <td><?php echo $row["updated_at"]; ?></td>
                    </tr>

                <?php } ?>

            </table>

            <a href="view_instruments.php"
               class="btn btn-secondary">
                Back
            </a>

        </div>

    </div>

</div>

</body>
</html>