<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION["role_id"] != 1) {
    die("Access denied. Admin only.");
}

$sql = "SELECT users.*, roles.role_name, departments.department_name
        FROM users
        JOIN roles ON users.role_id = roles.role_id
        LEFT JOIN departments ON users.department_id = departments.department_id
        ORDER BY users.user_id DESC";

$result = mysqli_query($conn, $sql);
?>

<!DOCTYPE html>
<html>
<head>
    <title>View Users</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container mt-5">

    <div class="card shadow">

        <div class="card-header bg-primary text-white">
            <h3>System Users</h3>
        </div>

        <div class="card-body">

            <table class="table table-bordered table-striped">
                <tr>
                    <th>ID</th>
                    <th>Full Name</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Department</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>

                <?php while ($row = mysqli_fetch_assoc($result)) { ?>
                    <tr>
                        <td><?php echo $row["user_id"]; ?></td>
                        <td><?php echo $row["full_name"]; ?></td>
                        <td><?php echo $row["username"]; ?></td>
                        <td><?php echo $row["email"]; ?></td>
                        <td><?php echo $row["role_name"]; ?></td>
                        <td><?php echo $row["department_name"]; ?></td>
                        <td><?php echo $row["account_status"]; ?></td>

                        <td>

                            <a class="btn btn-sm btn-warning"
                            href="edit_user.php?id=<?php echo $row["user_id"]; ?>">
                            Edit
                             </a>

                            <a class="btn btn-sm btn-danger"
                            href="delete_user.php?id=<?php echo $row["user_id"]; ?>"
                            onclick="return confirm('Are you sure you want to delete this user?');">
                            Delete
                            </a>

                        </td>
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