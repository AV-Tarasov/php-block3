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

$tasksFile = __DIR__ . '/tasks.json';
$idemFile = __DIR__ . '/idempotency.json';

if (!file_exists($tasksFile)) file_put_contents($tasksFile, json_encode([]));
if (!file_exists($idemFile)) file_put_contents($idemFile, json_encode([]));

$tasks = json_decode(file_get_contents($tasksFile), true) ?? [];
$idemData = json_decode(file_get_contents($idemFile), true) ?? [];

$statuses = ['new', 'in_progress', 'done'];

function saveTasks($tasks) {
    global $tasksFile;
    file_put_contents($tasksFile, json_encode(array_values($tasks), JSON_PRETTY_PRINT));
}

function saveIdem($data) {
    global $idemFile;
    file_put_contents($idemFile, json_encode($data, JSON_PRETTY_PRINT));
}

function uuidv4() {
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}

function checkAuth() {
    if (!isset($_SERVER['HTTP_AUTHORIZATION'])) {
        header('WWW-Authenticate: Bearer');
        http_response_code(401);
        echo json_encode(["error" => "Authorization header required"]);
        exit;
    }
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
    if (!str_starts_with($authHeader, 'Bearer ')) {
        http_response_code(401);
        echo json_encode(["error" => "Invalid authorization format"]);
        exit;
    }
    $token = substr($authHeader, 7);
    if ($token !== API_TOKEN) {
        http_response_code(403);
        echo json_encode(["error" => "Invalid token"]);
        exit;
    }
}

$rawBody = file_get_contents('php://input');
$data = json_decode($rawBody, true);

$headers = getallheaders();
$headers = array_change_key_case($headers, CASE_LOWER);
$idempotencyKey = $headers['idempotency-key'] ?? null;

if ($path === '/tasks' && $method === 'POST') {
    checkAuth();

    if ($idempotencyKey && isset($idemData[$idempotencyKey])) {
        $saved = $idemData[$idempotencyKey];
        http_response_code($saved['status']);
        header('Location: /tasks/' . $saved['response']['id']);
        echo json_encode($saved['response']);
        exit;
    }

    if (!$data || !isset($data['title']) || trim($data['title']) === '') {
        http_response_code(422);
        echo json_encode(["error" => "Title is required"]);
        exit;
    }

    $status = $data['status'] ?? 'new';
    if (!in_array($status, $statuses)) {
        http_response_code(422);
        echo json_encode(["error" => "Invalid status"]);
        exit;
    }

    $task = [
        'id' => uuidv4(),
        'title' => $data['title'],
        'description' => $data['description'] ?? '',
        'status' => $status,
        'createdAt' => date(DATE_ATOM)
    ];

    $tasks[] = $task;
    saveTasks($tasks);

    if ($idempotencyKey) {
        $idemData[$idempotencyKey] = [
            'status' => 201,
            'response' => $task
        ];
        saveIdem($idemData);
    }

    http_response_code(201);
    header('Location: /tasks/' . $task['id']);
    echo json_encode($task);
    exit;
}

if ($path === '/tasks' && $method === 'GET') {
    $query = [];
    parse_str($_SERVER['QUERY_STRING'] ?? '', $query);

    $filtered = $tasks;

    if (isset($query['status']) && in_array($query['status'], $statuses)) {
        $filtered = array_filter($filtered, fn($t) => $t['status'] === $query['status']);
    }

    $limit = min(max((int)($query['limit'] ?? 20), 1), 100);
    $cursor = $query['cursor'] ?? null;

    if ($cursor) {
        $index = array_search($cursor, array_column($filtered, 'id'));
        if ($index !== false) $filtered = array_slice($filtered, $index + 1);
    }

    $items = array_slice($filtered, 0, $limit);
    $nextCursor = count($filtered) > $limit ? $items[$limit - 1]['id'] : null;

    echo json_encode([
        'items' => array_values($items),
        'nextCursor' => $nextCursor
    ]);
    exit;
}

if (preg_match('#^/tasks/([\w-]+)$#', $path, $m) && $method === 'GET') {
    $id = $m[1];
    foreach ($tasks as $task) {
        if ($task['id'] === $id) {
            echo json_encode($task);
            exit;
        }
    }
    http_response_code(404);
    echo json_encode(["error" => "Task not found"]);
    exit;
}

if (preg_match('#^/tasks/([\w-]+)$#', $path, $m) && $method === 'PATCH') {
    checkAuth();
    $id = $m[1];

    foreach ($tasks as &$task) {
        if ($task['id'] === $id) {
            if (isset($data['title'])) {
                if (trim($data['title']) === '') {
                    http_response_code(422);
                    echo json_encode(["error" => "Title cannot be empty"]);
                    exit;
                }
                $task['title'] = $data['title'];
            }
            if (isset($data['status']) && in_array($data['status'], $statuses)) {
                $task['status'] = $data['status'];
            }
            if (isset($data['description'])) {
                $task['description'] = $data['description'];
            }
            saveTasks($tasks);
            echo json_encode($task);
            exit;
        }
    }

    http_response_code(404);
    echo json_encode(["error" => "Task not found"]);
    exit;
}

if (preg_match('#^/tasks/([\w-]+)$#', $path, $m) && $method === 'DELETE') {
    checkAuth();
    $id = $m[1];

    foreach ($tasks as $index => $task) {
        if ($task['id'] === $id) {
            unset($tasks[$index]);
            saveTasks($tasks);
            http_response_code(204);
            exit;
        }
    }

    http_response_code(404);
    echo json_encode(["error" => "Task not found"]);
    exit;
}

http_response_code(404);
echo json_encode(["error" => "Route not found"]);