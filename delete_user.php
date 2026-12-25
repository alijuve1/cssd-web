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

$user_id = $_GET["id"];

if ($user_id == $_SESSION["user_id"]) {
    die("You cannot delete your own account.");
}

$sql = "DELETE FROM users WHERE user_id='$user_id'";

mysqli_query($conn, $sql);

header("Location: view_users.php");
exit();
?>