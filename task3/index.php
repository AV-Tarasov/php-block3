<?php
header('Content-Type: application/json');

$tasksFile = __DIR__ . '/tasks.json';
$idemFile = __DIR__ . '/idempotency.json';

if (!file_exists($tasksFile)) {
    file_put_contents($tasksFile, json_encode([]));
}

if (!file_exists($idemFile)) {
    file_put_contents($idemFile, json_encode([]));
}

function loadTasks($file) {
    return json_decode(file_get_contents($file), true) ?? [];
}

function saveTasks($tasks, $file) {
    file_put_contents($file, json_encode($tasks, JSON_PRETTY_PRINT));
}

function loadIdem($file) {
    return json_decode(file_get_contents($file), true) ?? [];
}

function saveIdem($data, $file) {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT));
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

$tasks = loadTasks($tasksFile);
$idemData = loadIdem($idemFile);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

$rawBody = file_get_contents("php://input");
$data = json_decode($rawBody, true);

$statuses = ['new','in_progress','done'];

if ($path === '/tasks' && $method === 'POST') {

    $headers = getallheaders();
    $headers = array_change_key_case($headers, CASE_LOWER);
    $idempotencyKey = $headers['idempotency-key'] ?? null;

    if ($idempotencyKey && isset($idemData[$idempotencyKey])) {
        $saved = $idemData[$idempotencyKey];
        
        http_response_code($saved['status']);
        header('Location: /tasks/' . $saved['response']['id']);
        echo json_encode($saved['response']);
        exit;
    }

    if (!isset($data['title']) || trim($data['title']) === '') {
        http_response_code(422);
        echo json_encode(['error' => 'Title is required']);
        exit;
    }

    $status = $data['status'] ?? 'new';
    if (!in_array($status, $statuses)) {
        http_response_code(422);
        echo json_encode(['error' => 'Invalid status']);
        exit;
    }

    $task = [
        'id' => uuidv4(),
        'title' => $data['title'],
        'description' => $data['description'] ?? '',
        'status' => $status,
        'createdAt' => date(DATE_ATOM)
    ];

    $tasks[$task['id']] = $task;
    saveTasks($tasks, $tasksFile);

    if ($idempotencyKey) {
        $idemData[$idempotencyKey] = [
            'status' => 201,
            'response' => $task
        ];
        saveIdem($idemData, $idemFile);
    }

    http_response_code(201);
    header('Location: /tasks/' . $task['id']);
    echo json_encode($task);
    exit;
}

if ($path === '/tasks' && $method === 'GET') {
    $query = [];
    parse_str($_SERVER['QUERY_STRING'] ?? '', $query);

    $filtered = array_values($tasks);

    if (isset($query['status']) && in_array($query['status'], $statuses)) {
        $filtered = array_filter($filtered, fn($t) => $t['status'] === $query['status']);
        $filtered = array_values($filtered);
    }

    $limit = min(max((int)($query['limit'] ?? 20),1),100);
    $items = array_slice($filtered, 0, $limit);

    $nextCursor = count($filtered) > $limit ? $items[$limit-1]['id'] : null;

    echo json_encode([
        'items' => $items,
        'nextCursor' => $nextCursor
    ]);
    exit;
}

if (preg_match('#^/tasks/([\w-]+)$#', $path, $m) && $method === 'GET') {
    $id = $m[1];

    if (!isset($tasks[$id])) {
        http_response_code(404);
        echo json_encode(['error'=>'Task not found']);
        exit;
    }

    echo json_encode($tasks[$id]);
    exit;
}

if (preg_match('#^/tasks/([\w-]+)$#', $path, $m) && $method === 'PATCH') {
    $id = $m[1];

    if (!isset($tasks[$id])) {
        http_response_code(404);
        echo json_encode(['error'=>'Task not found']);
        exit;
    }

    if (isset($data['title']) && trim($data['title']) === '') {
        http_response_code(422);
        echo json_encode(['error'=>'Title cannot be empty']);
        exit;
    }

    if (isset($data['status']) && !in_array($data['status'], $statuses)) {
        http_response_code(422);
        echo json_encode(['error'=>'Invalid status']);
        exit;
    }

    $tasks[$id] = array_merge($tasks[$id], $data);
    saveTasks($tasks, $tasksFile);

    echo json_encode($tasks[$id]);
    exit;
}

if (preg_match('#^/tasks/([\w-]+)$#', $path, $m) && $method === 'DELETE') {
    $id = $m[1];

    if (!isset($tasks[$id])) {
        http_response_code(404);
        echo json_encode(['error'=>'Task not found']);
        exit;
    }

    unset($tasks[$id]);
    saveTasks($tasks, $tasksFile);

    http_response_code(204);
    exit;
}

http_response_code(404);
echo json_encode(['error'=>'Not found']);