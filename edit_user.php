<?php
require_once __DIR__ . '/account_security.php';
cssd_session();
require __DIR__ . '/config.php';
cssd_current_user($conn, true);
$user_id = filter_var(cssd_text($_GET, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$user_id) { http_response_code(400); exit('Invalid user ID.'); }
$stmt = $conn->prepare('SELECT * FROM users WHERE user_id = ? LIMIT 1');
$stmt->bind_param('i', $user_id); $stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
if (!$user) { http_response_code(404); exit('User not found.'); }
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cssd_csrf_check();
    try {
        [$full_name, $username, $email, $role_id, $department_id] = cssd_account_fields($conn, $_POST);
        $account_status = cssd_text($_POST, 'account_status');
        if (!in_array($account_status, ['active', 'inactive'], true)) { throw new InvalidArgumentException('Select a valid account status.'); }
        if (cssd_username_taken($conn, $username, $user_id)) { throw new InvalidArgumentException('Username is already in use.'); }
        $stmt = $conn->prepare('UPDATE users SET full_name = ?, username = ?, email = ?, role_id = ?, department_id = ?, account_status = ? WHERE user_id = ?');
        $stmt->bind_param('sssiisi', $full_name, $username, $email, $role_id, $department_id, $account_status, $user_id);
        $stmt->execute();
        header('Location: view_users.php'); exit;
    } catch (InvalidArgumentException $e) { $message = $e->getMessage();
    } catch (mysqli_sql_exception $e) { error_log('CSSD edit user database failure, code ' . $e->getCode()); $message = 'Could not update user. Check the details and try again.'; }
}
$roles = $conn->query('SELECT * FROM roles ORDER BY role_name ASC');
$departments = $conn->query('SELECT * FROM departments ORDER BY department_name ASC');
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
            <?php if ($message !== "") { ?><div class="alert alert-info"><?php echo cssd_h($message); ?></div><?php } ?>
            <form method="POST">
                        <input type="hidden" name="account_csrf" value="<?php echo cssd_h($_SESSION['account_csrf']); ?>">

                <div class="mb-3">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="full_name" class="form-control" value="<?php echo cssd_h($user["full_name"]); ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Username</label>
                    <input type="text" name="username" class="form-control" value="<?php echo cssd_h($user["username"]); ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?php echo cssd_h($user["email"]); ?>">
                </div>

                <div class="mb-3">
                    <label class="form-label">Role</label>
                    <select name="role_id" class="form-control" required>
                        <?php while ($role = mysqli_fetch_assoc($roles)) { ?>
                            <option value="<?php echo cssd_h($role["role_id"]); ?>"
                                <?php if ($role["role_id"] == $user["role_id"]) echo "selected"; ?>>
                                <?php echo cssd_h($role["role_name"]); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Department</label>
                    <select name="department_id" class="form-control" required>
                        <?php while ($dept = mysqli_fetch_assoc($departments)) { ?>
                            <option value="<?php echo cssd_h($dept["department_id"]); ?>"
                                <?php if ($dept["department_id"] == $user["department_id"]) echo "selected"; ?>>
                                <?php echo cssd_h($dept["department_name"]); ?>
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