<?php
require_once __DIR__ . '/account_security.php';
cssd_session();
require __DIR__ . '/config.php';
cssd_current_user($conn, true);
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cssd_csrf_check();
    try {
        [$full_name, $username, $email, $role_id, $department_id] = cssd_account_fields($conn, $_POST);
        $password = cssd_text($_POST, 'password');
        if (!cssd_password_valid($password)) { throw new InvalidArgumentException('Use a password of 12 to 72 bytes, without null characters.'); }
        if (cssd_username_taken($conn, $username)) { throw new InvalidArgumentException('Username is already in use.'); }
        $hash = cssd_hash($password);
        $stmt = $conn->prepare("INSERT INTO users (full_name, username, password, email, role_id, department_id, account_status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
        $stmt->bind_param('ssssii', $full_name, $username, $hash, $email, $role_id, $department_id);
        $stmt->execute();
        $message = 'User created successfully.';
    } catch (InvalidArgumentException $e) { $message = $e->getMessage();
    } catch (mysqli_sql_exception $e) { error_log('CSSD create user database failure, code ' . $e->getCode()); $message = 'Could not create user. Check the details and try again.'; }
}
$roles = $conn->query('SELECT * FROM roles ORDER BY role_name ASC');
$departments = $conn->query('SELECT * FROM departments ORDER BY department_name ASC');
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
                    <?php echo cssd_h($message); ?>
                </div>
            <?php } ?>

            <form method="POST">
                        <input type="hidden" name="account_csrf" value="<?php echo cssd_h($_SESSION['account_csrf']); ?>">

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
                    <input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" class="form-control" required>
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
                            <option value="<?php echo cssd_h($role["role_id"]); ?>">
                                <?php echo cssd_h($role["role_name"]); ?>
                            </option>
                        <?php } ?>

                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Department</label>
                    <select name="department_id" class="form-control" required>
                        <option value="">Select Department</option>

                        <?php while ($dept = mysqli_fetch_assoc($departments)) { ?>
                            <option value="<?php echo cssd_h($dept["department_id"]); ?>">
                                <?php echo cssd_h($dept["department_name"]); ?>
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