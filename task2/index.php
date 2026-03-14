<?php

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$tasks = json_decode(file_get_contents('tasks.json'), true) ?? [];

if ($method === 'POST' && $path === '/tasks') {

    $body = json_decode(file_get_contents('php://input'), true);

    if (!isset($body['title']) || trim($body['title']) === '') {
        http_response_code(422);
        echo json_encode(["error" => "Title is required"]);
        exit;
    }

    $allowed = ['new', 'in_progress', 'done'];

    if (isset($body['status']) && !in_array($body['status'], $allowed)) {
        http_response_code(422);
        echo json_encode(["error" => "Invalid status"]);
        exit;
    }

    $id = count($tasks) + 1;

    $task = [
        "id" => $id,
        "title" => $body['title'],
        "description" => $body['description'] ?? null,
        "status" => $body['status'] ?? "new",
        "createdAt" => date(DATE_ATOM)
    ];

    $tasks[] = $task;

    file_put_contents('tasks.json', json_encode($tasks));

    header("Location: /tasks/$id");
    http_response_code(201);

    echo json_encode($task);

    exit;
}

if ($method === 'GET' && $path === '/tasks') {

    $items = $tasks;

    if (isset($_GET['status'])) {
        $status = $_GET['status'];

        $items = array_filter($items, function ($task) use ($status) {
            return $task['status'] === $status;
        });
    }

    $limit = $_GET['limit'] ?? 10;
    $limit = min(max((int)$limit, 1), 100);

    $items = array_slice($items, 0, $limit);

    echo json_encode([
        "items" => array_values($items),
        "nextCursor" => null
    ]);

    exit;
}

if ($method === 'GET' && preg_match('#^/tasks/(\d+)$#', $path, $matches)) {

    $id = (int)$matches[1];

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

if ($method === 'PATCH' && preg_match('#^/tasks/(\d+)$#', $path, $matches)) {

    $id = (int)$matches[1];
    $body = json_decode(file_get_contents('php://input'), true);

    foreach ($tasks as &$task) {

        if ($task['id'] === $id) {

            if (isset($body['title'])) {

                if (trim($body['title']) === '') {
                    http_response_code(422);
                    echo json_encode(["error" => "Title cannot be empty"]);
                    exit;
                }

                $task['title'] = $body['title'];
            }

            if (isset($body['status'])) {

                $allowed = ['new', 'in_progress', 'done'];

                if (!in_array($body['status'], $allowed)) {
                    http_response_code(422);
                    echo json_encode(["error" => "Invalid status"]);
                    exit;
                }

                $task['status'] = $body['status'];
            }

            if (isset($body['description'])) {
                $task['description'] = $body['description'];
            }

            file_put_contents('tasks.json', json_encode($tasks));

            echo json_encode($task);
            exit;
        }
    }

    http_response_code(404);
    echo json_encode(["error" => "Task not found"]);
    exit;
}

if ($method === 'DELETE' && preg_match('#^/tasks/(\d+)$#', $path, $matches)) {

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
    echo json_encode(["error" => "Task not found"]);
    exit;
}

http_response_code(404);
echo json_encode(["error" => "Route not found"]);