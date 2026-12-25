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

$changes = [];
$errors = [];

function column_exists(mysqli $conn, string $table, string $column): bool
{
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND COLUMN_NAME = ?"
    );
    $stmt->bind_param("ss", $table, $column);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return (int) ($row["total"] ?? 0) > 0;
}

$alterations = [
    "request_batch_id" => "ALTER TABLE instruments ADD COLUMN request_batch_id VARCHAR(64) NULL AFTER instrument_id",
    "quantity" => "ALTER TABLE instruments ADD COLUMN quantity INT NOT NULL DEFAULT 1 AFTER instrument_name",
    "item_notes" => "ALTER TABLE instruments ADD COLUMN item_notes TEXT NULL AFTER quantity"
];

foreach ($alterations as $column => $sql) {
    if (column_exists($conn, "instruments", $column)) {
        $changes[] = "Column instruments.$column already exists.";
        continue;
    }

    if ($conn->query($sql)) {
        $changes[] = "Added instruments.$column.";
    } else {
        $errors[] = "Could not add instruments.$column: " . $conn->error;
    }
}

if (!$errors) {
    $index_check = $conn->query("SHOW INDEX FROM instruments WHERE Key_name = 'idx_request_batch_id'");
    if ($index_check && $index_check->num_rows === 0) {
        if ($conn->query("ALTER TABLE instruments ADD INDEX idx_request_batch_id (request_batch_id)")) {
            $changes[] = "Added request batch index.";
        } else {
            $errors[] = "Could not add request batch index: " . $conn->error;
        }
    } else {
        $changes[] = "Request batch index already exists.";
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hospital Request Setup</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<?php include "navbar.php"; ?>
<div class="container py-5">
    <div class="card shadow-sm">
        <div class="card-header bg-primary text-white">
            <h3 class="mb-0">Hospital Multi-item Request Setup</h3>
        </div>
        <div class="card-body">
            <?php if ($errors) { ?>
                <div class="alert alert-danger">
                    <strong>Setup did not finish:</strong>
                    <ul class="mb-0 mt-2">
                        <?php foreach ($errors as $error) { ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php } ?>
                    </ul>
                </div>
            <?php } else { ?>
                <div class="alert alert-success">Hospital multi-item request support is ready.</div>
            <?php } ?>

            <ul>
                <?php foreach ($changes as $change) { ?>
                    <li><?php echo htmlspecialchars($change); ?></li>
                <?php } ?>
            </ul>

            <?php if (!$errors) { ?>
                <a href="add_instrument.php" class="btn btn-success">Open New Hospital Request</a>
            <?php } ?>
            <a href="dashboard.php" class="btn btn-secondary">Dashboard</a>
        </div>
    </div>
</div>
</body>
</html>
