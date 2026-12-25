<?php
require_once __DIR__ . '/account_security.php';
require __DIR__ . '/config.php';
require_once __DIR__ . '/mobile_api_common.php';
$d = mobile_data();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    mobile_json(['status' => 'error', 'message' => 'POST required.'], 405);
}
$username = trim(cssd_text($d, 'username'));
$password = cssd_text($d, 'password');
if ($username === '' || $password === '') {
    mobile_json(['status' => 'error', 'message' => 'Username and password are required.'], 422);
}
try {
    $stmt = $conn->prepare('SELECT u.user_id,u.role_id,u.department_id,u.username,u.password,u.full_name,u.account_status,r.role_name,d.department_name FROM users u JOIN roles r ON u.role_id=r.role_id LEFT JOIN departments d ON u.department_id=d.department_id WHERE u.username=? LIMIT 2');
    $stmt->bind_param('s', $username); $stmt->execute();
    $result = $stmt->get_result();
    $u = $result->num_rows === 1 ? $result->fetch_assoc() : null;
    if (!$u || !cssd_verified($password, (string) $u['password'])) {
        mobile_json(['status' => 'error', 'message' => 'Invalid username or password.'], 401);
    }
    if (strtolower((string) $u['account_status']) !== 'active') {
        mobile_json(['status' => 'error', 'message' => 'This account is inactive.'], 403);
    }
    // Retain the existing response contract. This does not add API session authentication.
    mobile_json(['status' => 'success', 'user' => [
        'user_id' => (int) $u['user_id'], 'role_id' => (int) $u['role_id'],
        'department_id' => (int) ($u['department_id'] ?? 0), 'username' => $u['username'],
        'full_name' => $u['full_name'], 'role_name' => $u['role_name'],
        'department_name' => $u['department_name'] ?? 'Not assigned'
    ]]);
} catch (mysqli_sql_exception $e) {
    error_log('CSSD mobile login database failure, code ' . $e->getCode());
    mobile_json(['status' => 'error', 'message' => 'Sign-in is temporarily unavailable.'], 500);
}
