<?php
// Shared only by the five updated account pages/endpoints.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function cssd_text(array $source, string $key): string {
    $value = $source[$key] ?? '';
    return is_string($value) ? $value : '';
}
function cssd_h($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function cssd_session(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start(['use_strict_mode' => 1, 'cookie_httponly' => true,
            'cookie_samesite' => 'Lax', 'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    }
    if (empty($_SESSION['account_csrf'])) {
        $_SESSION['account_csrf'] = bin2hex(random_bytes(32));
    }
}
function cssd_csrf_check(): void {
    $posted = cssd_text($_POST, 'account_csrf');
    if ($posted === '' || !hash_equals($_SESSION['account_csrf'], $posted)) {
        http_response_code(403);
        exit('Form expired or invalid. Reload the page and try again.');
    }
}
function cssd_current_user(mysqli $conn, bool $admin = false): array {
    $id = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) { header('Location: login.php'); exit; }
    $stmt = $conn->prepare('SELECT * FROM users WHERE user_id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    if (!$user || strtolower((string) $user['account_status']) !== 'active') {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php'); exit;
    }
    if ($admin && (int) $user['role_id'] !== 1) {
        http_response_code(403); exit('Access denied. Admin only.');
    }
    return $user;
}
function cssd_password_valid(string $password): bool {
    // bcrypt has a 72-byte limit; reject rather than silently truncate.
    return strlen($password) >= 12 && strlen($password) <= 72 && strpos($password, "\0") === false;
}
function cssd_hash(string $password): string {
    return password_hash($password, PASSWORD_BCRYPT);
}
function cssd_verified(string $password, string $hash): bool {
    return strlen($password) <= 72 && strpos($password, "\0") === false && password_verify($password, $hash);
}
function cssd_account_fields(mysqli $conn, array $data): array {
    $name = trim(cssd_text($data, 'full_name'));
    $username = trim(cssd_text($data, 'username'));
    $email = trim(cssd_text($data, 'email'));
    $role = filter_var(cssd_text($data, 'role_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $department = filter_var(cssd_text($data, 'department_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($name === '' || strlen($name) > 100 || $username === '' || strlen($username) > 50) {
        throw new InvalidArgumentException('Enter a name (up to 100 bytes) and username (up to 50 bytes).');
    }
    if (strlen($email) > 100 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
        throw new InvalidArgumentException('Enter a valid email address or leave it empty.');
    }
    if (!$role || !$department) { throw new InvalidArgumentException('Select a valid role and department.'); }
    $stmt = $conn->prepare('SELECT role_id FROM roles WHERE role_id = ?');
    $stmt->bind_param('i', $role); $stmt->execute();
    if (!$stmt->get_result()->fetch_assoc()) { throw new InvalidArgumentException('Select an existing role.'); }
    $stmt = $conn->prepare('SELECT department_id FROM departments WHERE department_id = ?');
    $stmt->bind_param('i', $department); $stmt->execute();
    if (!$stmt->get_result()->fetch_assoc()) { throw new InvalidArgumentException('Select an existing department.'); }
    return [$name, $username, $email, $role, $department];
}
function cssd_username_taken(mysqli $conn, string $username, int $except = 0): bool {
    $stmt = $conn->prepare('SELECT user_id FROM users WHERE username = ? AND user_id <> ? LIMIT 1');
    $stmt->bind_param('si', $username, $except); $stmt->execute();
    return (bool) $stmt->get_result()->fetch_assoc();
}
