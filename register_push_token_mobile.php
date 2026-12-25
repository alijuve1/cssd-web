<?php

header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit();
}

require_once "config.php";

function sendJsonResponse($success, $message, $data = [], $statusCode = 200)
{
    http_response_code($statusCode);

    echo json_encode(
        array_merge(
            [
                "success" => $success,
                "message" => $message
            ],
            $data
        ),
        JSON_UNESCAPED_UNICODE
    );

    exit();
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    sendJsonResponse(
        false,
        "Only POST requests are allowed.",
        [],
        405
    );
}

$rawInput = file_get_contents("php://input");
$input = json_decode($rawInput, true);

if (!is_array($input)) {
    sendJsonResponse(
        false,
        "Invalid JSON request.",
        [],
        400
    );
}

$userId = isset($input["user_id"])
    ? (int) $input["user_id"]
    : 0;

$expoPushToken = isset($input["expo_push_token"])
    ? trim($input["expo_push_token"])
    : "";

$platform = isset($input["platform"])
    ? trim($input["platform"])
    : "android";

if ($userId <= 0) {
    sendJsonResponse(
        false,
        "A valid user ID is required.",
        [],
        422
    );
}

if ($expoPushToken === "") {
    sendJsonResponse(
        false,
        "Expo push token is required.",
        [],
        422
    );
}

if (
    strpos($expoPushToken, "ExponentPushToken[") !== 0 &&
    strpos($expoPushToken, "ExpoPushToken[") !== 0
) {
    sendJsonResponse(
        false,
        "The Expo push token format is invalid.",
        [],
        422
    );
}

$allowedPlatforms = ["android", "ios"];

if (!in_array($platform, $allowedPlatforms, true)) {
    $platform = "android";
}

try {
    $userCheck = $conn->prepare(
        "SELECT user_id
         FROM users
         WHERE user_id = ?
         LIMIT 1"
    );

    if (!$userCheck) {
        throw new Exception(
            "Could not prepare the user validation query."
        );
    }

    $userCheck->bind_param("i", $userId);
    $userCheck->execute();

    $userResult = $userCheck->get_result();

    if ($userResult->num_rows === 0) {
        $userCheck->close();

        sendJsonResponse(
            false,
            "User was not found.",
            [],
            404
        );
    }

    $userCheck->close();

    $statement = $conn->prepare(
        "INSERT INTO mobile_push_tokens
            (
                user_id,
                expo_push_token,
                platform,
                is_active
            )
         VALUES (?, ?, ?, 1)

         ON DUPLICATE KEY UPDATE
            user_id = VALUES(user_id),
            platform = VALUES(platform),
            is_active = 1,
            updated_at = CURRENT_TIMESTAMP"
    );

    if (!$statement) {
        throw new Exception(
            "Could not prepare the push-token query."
        );
    }

    $statement->bind_param(
        "iss",
        $userId,
        $expoPushToken,
        $platform
    );

    if (!$statement->execute()) {
        throw new Exception($statement->error);
    }

    $statement->close();

    sendJsonResponse(
        true,
        "Push token registered successfully.",
        [
            "user_id" => $userId,
            "expo_push_token" => $expoPushToken,
            "platform" => $platform
        ],
        200
    );
} catch (Throwable $error) {
    error_log(
        "Register push token error: " .
        $error->getMessage()
    );

    sendJsonResponse(
        false,
        "Could not register the push token.",
        [
            "error" => $error->getMessage()
        ],
        500
    );
}