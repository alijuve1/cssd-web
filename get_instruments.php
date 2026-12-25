<?php
ob_start();
include "config.php";

header("ngrok-skip-browser-warning: 69420");
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");

// Capture parameters from the mobile application request string
$user_dept = isset($_GET['department']) ? mysqli_real_escape_string($conn, $_GET['department']) : '';
$user_role = isset($_GET['role']) ? mysqli_real_escape_string($conn, $_GET['role']) : '';

// Base query matching your web portal columns
$sql = "SELECT i.*, d.department_name 
        FROM instruments i 
        LEFT JOIN departments d ON i.department_id = d.department_id";

// Enforce your access control security rules
if ($user_role !== 'Admin' && $user_dept !== 'CSSD') {
    // Standard department users can ONLY view items matching their assigned department name
    if (!empty($user_dept)) {
        $sql .= " WHERE d.department_name = '$user_dept'";
    } else {
        // If department configuration is unknown, return an empty array for safety
        echo json_encode([]);
        exit();
    }
}

$result = mysqli_query($conn, $sql);
$instruments = [];

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $instruments[] = $row;
    }
}

echo json_encode($instruments);
ob_end_flush();
exit();
?>