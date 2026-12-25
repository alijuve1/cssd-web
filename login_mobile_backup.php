<?php
// Clear any accidental output or warnings before this point
ob_start();

include "config.php";

// Allow mobile app requests and bypass ngrok warnings
header("ngrok-skip-browser-warning: 69420");
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Methods: POST");

// Grab the raw JSON data sent from the React Native app
$data = json_decode(file_get_contents("php://input"), true);

if (isset($data['username']) && isset($data['password'])) {
    // Basic cleaning to prevent database breaks
    $username = mysqli_real_escape_string($conn, $data['username']);
    $password = $data['password'];

    // Added u.full_name to the query to fetch the real name!
    $sql = "SELECT u.user_id, u.role_id, u.department_id, u.username, u.password, u.full_name, r.role_name, d.department_name 
            FROM users u
            LEFT JOIN departments d ON u.department_id = d.department_id
            LEFT JOIN roles r ON u.role_id = r.role_id
            WHERE u.username = '$username'";
            
    $result = mysqli_query($conn, $sql);

    if ($result && mysqli_num_rows($result) > 0) {
        $user = mysqli_fetch_assoc($result);
        
        // Handle both plain text or standard hashed password verification
        if ($password === $user['password'] || password_verify($password, $user['password'])) {
            
            // Now sending the full_name to the React Native app
            echo json_encode([
                "status" => "success",
                "message" => "Login successful",
                "username" => $user['username'],
                "name" => $user['full_name'] ?? $user['username'], // Real Name
                "department" => $user['department_name'] ?? 'General',
                "role" => $user['role_name'] ?? 'Staff'
            ]);
            
        } else {
            echo json_encode(["status" => "error", "message" => "Invalid password"]);
        }
    } else {
        echo json_encode(["status" => "error", "message" => "User not found"]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "Missing username or password"]);
}

// Flush output cleanly
ob_end_flush();
exit();
?>