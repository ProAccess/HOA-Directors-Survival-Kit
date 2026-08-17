<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (json_last_error() === JSON_ERROR_NONE) {
        $filePath = '../docs_factory/config.json';
        if (file_put_contents($filePath, json_encode($data, JSON_PRETTY_PRINT))) {
            http_response_code(200);
            echo json_encode(['message' => 'Form fields saved successfully.']);
        } else {
            http_response_code(500);
            echo json_encode(['message' => 'Error saving form fields.']);
        }
    } else {
        http_response_code(400);
        echo json_encode(['message' => 'Invalid JSON data.']);
    }
} else {
    http_response_code(405);
    echo json_encode(['message' => 'Method not allowed.']);
}
