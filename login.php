<?php
require_once __DIR__ . '/account_security.php';
cssd_session();
require __DIR__ . '/config.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cssd_csrf_check();
    $username = trim(cssd_text($_POST, 'username'));
    $password = cssd_text($_POST, 'password');
    $error = 'Invalid username or password, or inactive account.';
    try {
        $stmt = $conn->prepare('SELECT * FROM users WHERE username = ? LIMIT 2');
        $stmt->bind_param('s', $username); $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->num_rows === 1 ? $result->fetch_assoc() : null;
        if ($username !== '' && $password !== '' && $user &&
            strtolower((string) $user['account_status']) === 'active' &&
            cssd_verified($password, (string) $user['password'])) {
            session_regenerate_id(true);
            $_SESSION = [
                'user_id' => (int) $user['user_id'], 'full_name' => $user['full_name'],
                'role_id' => (int) $user['role_id'], 'department_id' => $user['department_id'],
                'account_csrf' => bin2hex(random_bytes(32))
            ];
            header('Location: dashboard.php'); exit;
        }
    } catch (mysqli_sql_exception $e) {
        error_log('CSSD login database failure, code ' . $e->getCode());
        $error = 'Sign-in is temporarily unavailable.';
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>CSSD Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-4">

            <div class="card shadow">
                <div class="card-header bg-primary text-white text-center">
                    <h3>CSSD Login</h3>
                </div>

                <div class="card-body">

                    <?php
                    if (isset($error)) {
                        echo "<div class='alert alert-danger'>" . cssd_h($error) . "</div>";
                    }
                    ?>

                    <form method="POST" action="login.php">
                        <input type="hidden" name="account_csrf" value="<?php echo cssd_h($_SESSION['account_csrf']); ?>">
                        <div class="mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" name="username" class="form-control" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            Login
                        </button>
                    </form>

                </div>
            </div>

        </div>
    </div>
</div>

</body>
</html>