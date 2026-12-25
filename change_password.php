<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION["user_id"];
$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $current_password = $_POST["current_password"];
    $new_password = $_POST["new_password"];
    $confirm_password = $_POST["confirm_password"];

    $user = mysqli_fetch_assoc(mysqli_query($conn, "
        SELECT * FROM users WHERE user_id='$user_id'
    "));

    if ($current_password != $user["password"]) {
        $message = "Current password is incorrect.";
    } elseif ($new_password != $confirm_password) {
        $message = "New password and confirmation do not match.";
    } else {
        mysqli_query($conn, "
            UPDATE users 
            SET password='$new_password'
            WHERE user_id='$user_id'
        ");

        $message = "Password changed successfully.";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Change Password</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container mt-5">

    <div class="card shadow">

        <div class="card-header bg-primary text-white">
            <h3>Change Password</h3>
        </div>

        <div class="card-body">

            <?php if ($message != "") { ?>
                <div class="alert alert-info">
                    <?php echo $message; ?>
                </div>
            <?php } ?>

            <form method="POST">

                <div class="mb-3">
                    <label class="form-label">Current Password</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">New Password</label>
                    <input type="password" name="new_password" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Confirm New Password</label>
                    <input type="password" name="confirm_password" class="form-control" required>
                </div>

                <button type="submit" class="btn btn-primary">
                    Change Password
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