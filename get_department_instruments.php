<?php
require_once "config.php";
require_once "mobile_api_common.php";

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Content-Type: application/json; charset=utf-8");
header("ngrok-skip-browser-warning: 69420");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    echo json_encode(["status" => "success"]);
    exit();
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$input = $_SERVER["REQUEST_METHOD"] === "POST"
    ? mobile_data()
    : $_GET;

$department_id = (int) ($input["department_id"] ?? 0);
$user_id = (int) ($input["user_id"] ?? 0);

if ($department_id <= 0 && $user_id > 0) {
    $user = mobile_user($conn, $user_id);
    $department_id = (int) $user["department_id"];
}

if ($department_id <= 0 && isset($_SESSION["department_id"])) {
    $department_id = (int) $_SESSION["department_id"];
}

if ($department_id <= 0) {
    mobile_json([
        "status" => "error",
        "message" => "A valid department_id or user_id is required.",
        "instruments" => []
    ], 422);
}

$table_check = $conn->query("SHOW TABLES LIKE 'department_instrument_catalog'");
if (!$table_check || $table_check->num_rows === 0) {
    mobile_json([
        "status" => "error",
        "message" => "The instrument catalog has not been set up yet.",
        "instruments" => []
    ], 503);
}

$department_stmt = $conn->prepare(
    "SELECT department_name
     FROM departments
     WHERE department_id = ?
     LIMIT 1"
);
$department_stmt->bind_param("i", $department_id);
$department_stmt->execute();
$department = $department_stmt->get_result()->fetch_assoc();

if (!$department) {
    mobile_json([
        "status" => "error",
        "message" => "Department not found.",
        "instruments" => []
    ], 404);
}

$stmt = $conn->prepare(
    "SELECT catalog_id, instrument_name
     FROM department_instrument_catalog
     WHERE department_id = ? AND is_active = 1
     ORDER BY instrument_name ASC"
);
$stmt->bind_param("i", $department_id);
$stmt->execute();
$result = $stmt->get_result();

$instruments = [];
while ($row = $result->fetch_assoc()) {
    $instruments[] = [
        "id" => (int) $row["catalog_id"],
        "name" => $row["instrument_name"],
        "instrument_name" => $row["instrument_name"]
    ];
}

mobile_json([
    "status" => "success",
    "department_id" => $department_id,
    "department_name" => $department["department_name"],
    "count" => count($instruments),
    "instruments" => $instruments
]);
