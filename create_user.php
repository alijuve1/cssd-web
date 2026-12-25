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

$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $full_name = $_POST["full_name"];
    $username = $_POST["username"];
    $password = $_POST["password"];
    $email = $_POST["email"];
    $role_id = $_POST["role_id"];
    $department_id = $_POST["department_id"];

    $sql = "INSERT INTO users
            (full_name, username, password, email, role_id, department_id)
            VALUES
            ('$full_name', '$username', '$password', '$email', '$role_id', '$department_id')";

    if (mysqli_query($conn, $sql)) {
        $message = "User created successfully.";
    } else {
        $message = "Error: " . mysqli_error($conn);
    }
}

$roles = mysqli_query($conn, "SELECT * FROM roles ORDER BY role_name ASC");
$departments = mysqli_query($conn, "SELECT * FROM departments ORDER BY department_name ASC");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Create User</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container mt-5">
    <div class="card shadow">

        <div class="card-header bg-primary text-white">
            <h3>Create User</h3>
        </div>

        <div class="card-body">

            <?php if ($message != "") { ?>
                <div class="alert alert-info">
                    <?php echo $message; ?>
                </div>
            <?php } ?>

            <form method="POST">

                <div class="mb-3">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="full_name" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Username</label>
                    <input type="text" name="username" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <input type="text" name="password" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control">
                </div>

                <div class="mb-3">
                    <label class="form-label">Role</label>
                    <select name="role_id" class="form-control" required>
                        <option value="">Select Role</option>

                        <?php while ($role = mysqli_fetch_assoc($roles)) { ?>
                            <option value="<?php echo $role["role_id"]; ?>">
                                <?php echo $role["role_name"]; ?>
                            </option>
                        <?php } ?>

                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Department</label>
                    <select name="department_id" class="form-control" required>
                        <option value="">Select Department</option>

                        <?php while ($dept = mysqli_fetch_assoc($departments)) { ?>
                            <option value="<?php echo $dept["department_id"]; ?>">
                                <?php echo $dept["department_name"]; ?>
                            </option>
                        <?php } ?>

                    </select>
                </div>

                <button type="submit" class="btn btn-primary">
                    Create User
                </button>

                <a href="dashboard.php" class="btn btn-secondary">
                    Back to Dashboard
                </a>

            </form>

        </div>
    </div>
</div>

</body>
</html>