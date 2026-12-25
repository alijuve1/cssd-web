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

$sql = "SELECT * FROM departments ORDER BY department_name ASC";
$result = mysqli_query($conn, $sql);
?>

<!DOCTYPE html>
<html>
<head>
    <title>View Departments</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container mt-5">

    <div class="card shadow">

        <div class="card-header bg-primary text-white">
            <h3>Hospital Departments</h3>
        </div>

        <div class="card-body">

            <a href="create_department.php" class="btn btn-success mb-3">
                Add New Department
            </a>

            <table class="table table-bordered table-striped">

                <tr>
                    <th>ID</th>
                    <th>Department Name</th>
                    <th>Contact Email</th>
                    <th>Action</th>
                </tr>

                <?php while ($row = mysqli_fetch_assoc($result)) { ?>

                    <tr>
                        <td><?php echo $row["department_id"]; ?></td>

                        <td><?php echo $row["department_name"]; ?></td>

                        <td><?php echo $row["contact_email"]; ?></td>

                        <td>
                            <a class="btn btn-sm btn-warning"
                               href="edit_department.php?id=<?php echo $row["department_id"]; ?>">
                                Edit
                            </a>

                            <a class="btn btn-sm btn-danger"
                               href="delete_department.php?id=<?php echo $row["department_id"]; ?>"
                               onclick="return confirm('Are you sure you want to delete this department?');">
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