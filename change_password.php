<?php
require_once __DIR__ . '/account_security.php';
cssd_session();
require __DIR__ . '/config.php';
$current_user = cssd_current_user($conn);
$user_id = (int) $current_user['user_id'];
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cssd_csrf_check();
    $current_password = cssd_text($_POST, 'current_password');
    $new_password = cssd_text($_POST, 'new_password');
    $confirm_password = cssd_text($_POST, 'confirm_password');
    if (!cssd_verified($current_password, (string) $current_user['password'])) {
        $message = 'Current password is incorrect.';
    } elseif ($new_password !== $confirm_password) {
        $message = 'New password and confirmation do not match.';
    } elseif (!cssd_password_valid($new_password)) {
        $message = 'Use a password of 12 to 72 bytes, without null characters.';
    } else {
        try {
            $hash = cssd_hash($new_password);
            $previous = (string) $current_user['password'];
            $stmt = $conn->prepare('UPDATE users SET password = ? WHERE user_id = ? AND password = ?');
            $stmt->bind_param('sis', $hash, $user_id, $previous); $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                $message = 'Password changed in another request. Sign in again.';
            } else {
                session_regenerate_id(true);
                $_SESSION['account_csrf'] = bin2hex(random_bytes(32));
                $message = 'Password changed successfully.';
            }
        } catch (mysqli_sql_exception $e) {
            error_log('CSSD change password database failure, code ' . $e->getCode());
            $message = 'Could not change password. Try again.';
        }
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
                    <?php echo cssd_h($message); ?>
                </div>
            <?php } ?>

            <form method="POST">
                        <input type="hidden" name="account_csrf" value="<?php echo cssd_h($_SESSION['account_csrf']); ?>">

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