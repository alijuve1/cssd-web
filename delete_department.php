<?php
session_start();
include "config.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

if ($_SESSION["role_id"] != 1) {
    die("Access denied. Admin only.");
}

$department_id = $_GET["id"];

$users_check = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE department_id='$department_id'");
$users_count = mysqli_fetch_assoc($users_check);

$instruments_check = mysqli_query($conn, "SELECT COUNT(*) AS total FROM instruments WHERE department_id='$department_id'");
$instruments_count = mysqli_fetch_assoc($instruments_check);

if ($users_count["total"] > 0 || $instruments_count["total"] > 0) {
    die("Cannot delete this department because it has users or instruments linked to it.");
}

mysqli_query($conn, "DELETE FROM departments WHERE department_id='$department_id'");

header("Location: view_departments.php");
exit();
?>