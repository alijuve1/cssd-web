<?php

function sendExpoPushNotification(
    $userId,
    $title,
    $body,
    $data = []
) {
    global $conn;

    $stmt = $conn->prepare(
        "
        SELECT expo_push_token
        FROM mobile_push_tokens
        WHERE user_id = ?
          AND is_active = 1
        LIMIT 1
        "
    );

    if (!$stmt) {
        error_log("Push token query error: " . $conn->error);
        return false;
    }

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        $stmt->close();
        return false;
    }

    $token = $result->fetch_assoc()["expo_push_token"];
    $stmt->close();

    $message = [
        "to" => $token,
        "sound" => "default",
        "title" => $title,
        "body" => $body,
        "priority" => "high",
        "channelId" => "default",
        "data" => $data
    ];

    $ch = curl_init(
        "https://exp.host/--/api/v2/push/send"
    );

    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Accept: application/json",
        "Content-Type: application/json"
    ]);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt(
        $ch,
        CURLOPT_POSTFIELDS,
        json_encode($message)
    );

    $response = curl_exec($ch);

    if ($response === false) {
        error_log("Expo push cURL error: " . curl_error($ch));
    }

    curl_close($ch);

    return $response;
}
