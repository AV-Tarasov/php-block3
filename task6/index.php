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

function checkAuth()
{
    if (!isset($_SERVER['HTTP_AUTHORIZATION'])) {

        header('WWW-Authenticate: Bearer');

        http_response_code(401);

        echo json_encode([
            "error" => "Authorization header required"
        ]);

        exit;
    }

    $authHeader = $_SERVER['HTTP_AUTHORIZATION'];

    if (!str_starts_with($authHeader, 'Bearer ')) {

        http_response_code(401);

        echo json_encode([
            "error" => "Invalid authorization format"
        ]);

        exit;
    }

    $token = substr($authHeader, 7);

    if ($token !== API_TOKEN) {

        http_response_code(403);

        echo json_encode([
            "error" => "Invalid token"
        ]);

        exit;
    }
}

if ($method === 'POST' && $path === '/tasks') {

    checkAuth();

    $body = json_decode(file_get_contents('php://input'), true);

    if (!$body || !isset($body['title'])) {

        http_response_code(422);

        echo json_encode([
            "error" => "Title is required"
        ]);

        exit;
    }

    $id = count($tasks) + 1;

    $task = [
        "id" => $id,
        "title" => $body["title"],
        "createdAt" => date(DATE_ATOM)
    ];

    $tasks[] = $task;

    file_put_contents('tasks.json', json_encode($tasks));

    http_response_code(201);

    echo json_encode($task);

    exit;
}

if ($method === 'PATCH' && preg_match('#^/tasks/(\d+)$#', $path, $matches)) {

    checkAuth();

    $id = (int)$matches[1];

    $body = json_decode(file_get_contents('php://input'), true);

    foreach ($tasks as &$task) {

        if ($task['id'] === $id) {

            if (isset($body['title'])) {
                $task['title'] = $body['title'];
            }

            file_put_contents('tasks.json', json_encode($tasks));

            echo json_encode($task);

            exit;
        }
    }

    http_response_code(404);

    echo json_encode([
        "error" => "Task not found"
    ]);

    exit;
}

if ($method === 'DELETE' && preg_match('#^/tasks/(\d+)$#', $path, $matches)) {

    checkAuth();

    $id = (int)$matches[1];

    foreach ($tasks as $index => $task) {

        if ($task['id'] === $id) {

            unset($tasks[$index]);

            file_put_contents('tasks.json', json_encode(array_values($tasks)));

            http_response_code(204);

            exit;
        }
    }

    http_response_code(404);

    echo json_encode([
        "error" => "Task not found"
    ]);

    exit;
}

http_response_code(404);

echo json_encode([
    "error" => "Route not found"
]);