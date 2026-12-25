<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$role_id = $_SESSION["role_id"];
$department_id = $_SESSION["department_id"];

if ($role_id == 3) {

    $sql = "SELECT notifications.*, departments.department_name
            FROM notifications
            JOIN departments
            ON notifications.department_id = departments.department_id
            WHERE notifications.department_id = '$department_id'
            ORDER BY notifications.sent_at DESC";

} else {

    $sql = "SELECT notifications.*, departments.department_name
            FROM notifications
            JOIN departments
            ON notifications.department_id = departments.department_id
            ORDER BY notifications.sent_at DESC";
}

$result = mysqli_query($conn, $sql);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Notifications</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container mt-5">

    <div class="card shadow">

        <div class="card-header bg-primary text-white">
            <h3>Notifications</h3>
        </div>

        <div class="card-body">

            <table class="table table-bordered table-striped">
                <tr>
                    <th>ID</th>
                    <th>Department</th>
                    <th>Message</th>
                    <th>Status</th>
                    <th>Sent At</th>
                </tr>

                <?php while ($row = mysqli_fetch_assoc($result)) { ?>
                    <tr>
                        <td><?php echo $row["notification_id"]; ?></td>
                        <td><?php echo $row["department_name"]; ?></td>
                        <td><?php echo $row["message"]; ?></td>
                        <td><?php echo $row["notification_status"]; ?></td>
                        <td><?php echo $row["sent_at"]; ?></td>
                    </tr>
                <?php } ?>
            </table>

            <a href="dashboard.php" class="btn btn-secondary">
                Back to Dashboard
            </a>

        </div>

    </div>

</div>

</body>
</html>