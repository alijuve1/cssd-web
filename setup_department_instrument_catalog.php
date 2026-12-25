<?php
session_start();
require_once "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

if ((int) ($_SESSION["role_id"] ?? 0) !== 1) {
    http_response_code(403);
    die("Access denied. Admin only.");
}

$message = "";
$message_type = "info";

$sql = "
CREATE TABLE IF NOT EXISTS department_instrument_catalog (
    catalog_id INT NOT NULL AUTO_INCREMENT,
    department_id INT NOT NULL,
    instrument_name VARCHAR(255) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (catalog_id),
    UNIQUE KEY uq_department_instrument (department_id, instrument_name),
    KEY idx_catalog_department_active (department_id, is_active),
    CONSTRAINT fk_catalog_department
        FOREIGN KEY (department_id)
        REFERENCES departments(department_id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_catalog_created_by
        FOREIGN KEY (created_by)
        REFERENCES users(user_id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
";

if ($conn->query($sql)) {
    $message = "The department instrument catalog table is ready.";
    $message_type = "success";
} else {
    $message = "Database setup failed: " . $conn->error;
    $message_type = "danger";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instrument Catalog Setup</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php include "navbar.php"; ?>
<div class="container py-5">
    <div class="card shadow-sm">
        <div class="card-header bg-primary text-white">
            <h3 class="mb-0">Instrument Catalog Setup</h3>
        </div>
        <div class="card-body">
            <div class="alert alert-<?php echo htmlspecialchars($message_type); ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
            <a class="btn btn-success" href="manage_department_instruments.php">
                Open Instrument Catalog Manager
            </a>
            <a class="btn btn-secondary" href="dashboard.php">Dashboard</a>
        </div>
    </div>
</div>
</body>
</html>
