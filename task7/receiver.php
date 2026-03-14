<?php

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($method === 'POST' && $path === '/webhook-receiver') {

    $payload = file_get_contents('php://input');

    file_put_contents(
        'var/webhook.log',
        $payload . PHP_EOL,
        FILE_APPEND
    );

    http_response_code(200);
    echo json_encode(["received" => true]);
    exit;
}

http_response_code(404);
echo json_encode(["error" => "Not found"]);