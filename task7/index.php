<?php

require 'config.php';

header('Content-Type: application/json');

header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, Idempotency-Key');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$tasks = json_decode(file_get_contents('tasks.json'), true) ?? [];
$queue = json_decode(file_get_contents('webhook_queue.json'), true) ?? [];

function checkAuth() {
    if (!isset($_SERVER['HTTP_AUTHORIZATION'])) {
        header('WWW-Authenticate: Bearer');
        http_response_code(401);
        echo json_encode(["error" => "Authorization required"]);
        exit;
    }

    $auth = $_SERVER['HTTP_AUTHORIZATION'];
    if (!str_starts_with($auth, 'Bearer ')) {
        http_response_code(401);
        echo json_encode(["error" => "Invalid auth format"]);
        exit;
    }

    $token = substr($auth, 7);
    if ($token !== API_TOKEN) {
        http_response_code(403);
        echo json_encode(["error" => "Invalid token"]);
        exit;
    }
}

function sendWebhook($payload) {
    $ch = curl_init(WEBHOOK_URL);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $status >= 200 && $status < 300;
}

function addToQueue($payload) {
    $queue = json_decode(file_get_contents('webhook_queue.json'), true) ?? [];
    $queue[] = [
        "payload" => $payload,
        "retries" => 0,
        "nextTry" => time() + 5
    ];
    file_put_contents('webhook_queue.json', json_encode($queue, JSON_PRETTY_PRINT));
}

function processQueue() {
    $queue = json_decode(file_get_contents('webhook_queue.json'), true) ?? [];
    $newQueue = [];
    foreach ($queue as $item) {
        if (time() < $item["nextTry"]) {
            $newQueue[] = $item;
            continue;
        }
        $ok = sendWebhook($item["payload"]);
        if (!$ok && $item["retries"] < 3) {
            $item["retries"] += 1;
            $item["nextTry"] = time() + 5;
            $newQueue[] = $item;
        }
    }
    file_put_contents('webhook_queue.json', json_encode($newQueue, JSON_PRETTY_PRINT));
}

processQueue();

if ($method === 'POST' && $path === '/tasks') {

    checkAuth();

    $body = json_decode(file_get_contents('php://input'), true);
    if (!isset($body['title']) || empty($body['title'])) {
        http_response_code(422);
        echo json_encode(["error" => "Title required"]);
        exit;
    }

    $idempotencyKey = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null;
    $idempotencyStore = json_decode(file_get_contents('idempotency.json'), true) ?? [];

    if ($idempotencyKey && isset($idempotencyStore[$idempotencyKey])) {
        $saved = $idempotencyStore[$idempotencyKey];
        if ($saved["body"] !== $body) {
            http_response_code(409);
            echo json_encode(["error" => "Idempotency key reused with different request body"]);
            exit;
        }
        echo json_encode($saved['response']);
        exit;
    }

    $id = count($tasks) + 1;
    $task = [
        "id" => $id,
        "title" => $body["title"],
        "status" => "new",
        "createdAt" => date(DATE_ATOM)
    ];
    $tasks[] = $task;
    file_put_contents('tasks.json', json_encode($tasks, JSON_PRETTY_PRINT));

    if ($idempotencyKey) {
        $idempotencyStore[$idempotencyKey] = [
            'body' => $body,
            'response' => $task
        ];
        file_put_contents('idempotency.json', json_encode($idempotencyStore, JSON_PRETTY_PRINT));
    }

    http_response_code(201);
    echo json_encode($task);
    exit;
}

if ($method === 'PATCH' && preg_match('#^/tasks/(\d+)$#', $path, $m)) {

    checkAuth();

    $id = (int)$m[1];
    $body = json_decode(file_get_contents('php://input'), true);

    foreach ($tasks as &$task) {
        if ($task['id'] === $id) {

            if (isset($body['status'])) {
                $task['status'] = $body['status'];

                if ($body['status'] === 'done') {
                    $payload = [
                        "taskId" => $task['id'],
                        "status" => "done",
                        "occurredAt" => date(DATE_ATOM)
                    ];

                    $ok = sendWebhook($payload);
                    if (!$ok) {
                        addToQueue($payload);
                    }
                }
            }

            file_put_contents('tasks.json', json_encode($tasks, JSON_PRETTY_PRINT));
            echo json_encode($task);
            exit;
        }
    }

    http_response_code(404);
    echo json_encode(["error" => "Task not found"]);
    exit;
}

if ($method === 'POST' && $path === '/webhook-receiver') {

    $payload = file_get_contents('php://input');

    if (!is_dir('var')) {
        mkdir('var', 0777, true);
    }

    file_put_contents('var/webhook.log', $payload . PHP_EOL, FILE_APPEND);

    http_response_code(200);
    echo json_encode(["received" => true]);
    exit;
}

http_response_code(404);
echo json_encode(["error" => "Route not found"]);