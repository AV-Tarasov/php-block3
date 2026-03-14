<?php

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

header('Content-type: application/json');

if ($method === 'GET' && $path === '/health') {
    http_response_code(200);
    echo json_encode(['status' => 'OK']);

    exit;
}

if ($method === 'POST' && $path === '/echo') {
    $body = file_get_contents('php://input');
    $data = json_decode($body, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON']);
        exit;
    }
    http_response_code(200);
    echo json_encode($data);
    exit;
}

if ($method === 'GET' && $path === '/headers') {
    $headers = [
        "User-Ageng" => $_SERVER['HTTP_USER_AGENG'],
        "Accept" => $_SERVER['HTTP_ACCEPT'],
        "Authorization" => $_SERVER['HTTP_AUTHORIZATION'],
    ];
    http_response_code(200);
    echo json_encode($headers);
    exit;
}

http_response_code(404);
echo json_encode(['error' => 'Not Found']);