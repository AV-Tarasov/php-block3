<?php

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$tasks = json_decode(file_get_contents('tasks.json'), true) ?? [];

$idempotencyStore = json_decode(file_get_contents('idempotency.json'), true) ?? [];

if ($method === 'POST' && $path === '/tasks') {
    $body = json_decode(file_get_contents('php://input'), true);
    $idempotencyKey = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null;

    if ($idempotencyKey && isset($idempotencyStore[$idempotencyKey])) {
        $saved = $idempotencyStore[$idempotencyKey];

        if ($saved["body"] !== $body) {
            http_response_code(409);
            echo json_encode([
                "error" => "Idempotency key reused with different request body"
            ]);
            exit;
        }
        echo json_encode($saved['response']);
        exit;
    }

    $id = count($tasks) + 1;
    $task = [
        'id' => $id,
        'title' => $body['title'],
        'createdAt' => date(DATE_ATOM)
    ];
    $tasks[] = $task;
    file_put_contents('tasks.json', json_encode($tasks));

    if ($idempotencyKey) {
        $idempotencyStore[$idempotencyKey] = [
            'body' => $body,
            'response' => $task
        ];
        file_put_contents('idempotency.json', json_encode($idempotencyStore));
    }
    http_response_code(201);
    echo json_encode($task);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Route not found']);