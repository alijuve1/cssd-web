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

$user_id = $_GET["id"];

$user = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE user_id='$user_id'"));

$roles = mysqli_query($conn, "SELECT * FROM roles ORDER BY role_name ASC");
$departments = mysqli_query($conn, "SELECT * FROM departments ORDER BY department_name ASC");

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $full_name = $_POST["full_name"];
    $username = $_POST["username"];
    $email = $_POST["email"];
    $role_id = $_POST["role_id"];
    $department_id = $_POST["department_id"];
    $account_status = $_POST["account_status"];

    $sql = "UPDATE users SET
            full_name='$full_name',
            username='$username',
            email='$email',
            role_id='$role_id',
            department_id='$department_id',
            account_status='$account_status'
            WHERE user_id='$user_id'";

    mysqli_query($conn, $sql);

    header("Location: view_users.php");
    exit();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Edit User</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container mt-5">
    <div class="card shadow">
        <div class="card-header bg-warning">
            <h3>Edit User</h3>
        </div>

        <div class="card-body">
            <form method="POST">

                <div class="mb-3">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="full_name" class="form-control" value="<?php echo $user["full_name"]; ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Username</label>
                    <input type="text" name="username" class="form-control" value="<?php echo $user["username"]; ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?php echo $user["email"]; ?>">
                </div>

                <div class="mb-3">
                    <label class="form-label">Role</label>
                    <select name="role_id" class="form-control" required>
                        <?php while ($role = mysqli_fetch_assoc($roles)) { ?>
                            <option value="<?php echo $role["role_id"]; ?>"
                                <?php if ($role["role_id"] == $user["role_id"]) echo "selected"; ?>>
                                <?php echo $role["role_name"]; ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Department</label>
                    <select name="department_id" class="form-control" required>
                        <?php while ($dept = mysqli_fetch_assoc($departments)) { ?>
                            <option value="<?php echo $dept["department_id"]; ?>"
                                <?php if ($dept["department_id"] == $user["department_id"]) echo "selected"; ?>>
                                <?php echo $dept["department_name"]; ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Account Status</label>
                    <select name="account_status" class="form-control" required>
                        <option value="active" <?php if ($user["account_status"] == "active") echo "selected"; ?>>Active</option>
                        <option value="inactive" <?php if ($user["account_status"] == "inactive") echo "selected"; ?>>Inactive</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-warning">
                    Save Changes
                </button>

                <a href="view_users.php" class="btn btn-secondary">
                    Back
                </a>

            </form>
        </div>
    </div>
</div>

</body>
</html>