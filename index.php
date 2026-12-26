<?php
// Advanced PHP Task API - learning project (currently learning backend development).
// JWT (HS256) concept, validation, pagination/search, consistent error handling.
// Run: php -S localhost:8001 index.php -> http://localhost:8001/health
// Demo login: demo@example.com / demo1234
declare(strict_types=1);

function jwtSecret(): string { return getenv('JWT_SECRET') ?: 'dev-secret-change-me'; }
function b64url(string $data): string { return rtrim(strtr(base64_encode($data), '+/', '-_'), '='); }
function signJwt(string $email): string {
    $head = b64url(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $body = b64url(json_encode(['sub' => $email, 'role' => 'learner', 'exp' => time() + 3600]));
    $sig = b64url(hash_hmac('sha256', "$head.$body", jwtSecret(), true));
    return "$head.$body.$sig";
}
function verifyJwt(?string $token): bool {
    if (!$token) return false;
    $parts = explode('.', $token);
    if (count($parts) !== 3) return false;
    $expected = b64url(hash_hmac('sha256', $parts[0] . '.' . $parts[1], jwtSecret(), true));
    if (!hash_equals($expected, $parts[2])) return false;
    $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
    return is_array($payload) && ($payload['exp'] ?? 0) > time();
}
function validateTask(array $data, bool $partial = false): array {
    $errors = [];
    if (!$partial || array_key_exists('title', $data)) {
        $title = $data['title'] ?? null;
        if (!is_string($title) || strlen(trim($title)) < 3 || strlen(trim($title)) > 100) {
            $errors[] = 'title must be 3-100 characters';
        }
    }
    if (array_key_exists('done', $data) && !is_bool($data['done'])) $errors[] = 'done must be a boolean';
    if (array_key_exists('priority', $data) && !in_array($data['priority'], ['low', 'medium', 'high'], true)) {
        $errors[] = 'priority must be low, medium or high';
    }
    return $errors;
}
function storePath(): string { return sys_get_temp_dir() . '/php-task-api-tasks.json'; }
function loadTasks(): array {
    $path = storePath();
    if (file_exists($path)) {
        $data = json_decode((string) file_get_contents($path), true);
        if (is_array($data) && isset($data['tasks'], $data['nextId'])) return $data;
    }
    return ['nextId' => 3, 'tasks' => [
        ['id' => 1, 'title' => 'Learn PHP backend', 'done' => false, 'priority' => 'high'],
        ['id' => 2, 'title' => 'Practice JWT auth', 'done' => false, 'priority' => 'medium'],
    ]];
}
function saveTasks(array $store): void { file_put_contents(storePath(), json_encode($store), LOCK_EX); }
function sendJson(int $status, $data): void {
    http_response_code($status);
    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Access-Control-Allow-Methods: GET,POST,PUT,DELETE,OPTIONS');
    echo json_encode($data);
}
function sendError(int $status, string $code, string $message, $details = null): void {
    sendJson($status, ['error' => ['code' => $code, 'message' => $message, 'details' => $details]]);
}
function authorized(): bool {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    return str_starts_with($auth, 'Bearer ') && verifyJwt(substr($auth, 7));
}

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    $method = $_SERVER['REQUEST_METHOD'];
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($method === 'OPTIONS') { sendJson(204, new stdClass()); exit; }
    $input = json_decode((string) file_get_contents('php://input'), true);
    if ($path === '/health' && $method === 'GET') { sendJson(200, ['status' => 'UP', 'service' => 'php-task-api']); exit; }
    if ($path === '/api/auth/login' && $method === 'POST') {
        if (($input['email'] ?? '') === 'demo@example.com' && ($input['password'] ?? '') === 'demo1234') {
            sendJson(200, ['token' => signJwt($input['email'])]);
        } else sendError(401, 'INVALID_CREDENTIALS', 'Invalid email or password');
        exit;
    }
    $store = loadTasks();
    if ($path === '/api/tasks' && $method === 'GET') {
        $q = strtolower($_GET['q'] ?? '');
        $done = $_GET['done'] ?? null;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min(50, max(1, (int) ($_GET['limit'] ?? 10)));
        $items = array_values(array_filter($store['tasks'], function ($t) use ($q, $done) {
            return str_contains(strtolower($t['title']), $q)
                && ($done === null || ($t['done'] ? 'true' : 'false') === $done);
        }));
        $total = count($items);
        sendJson(200, [
            'data' => array_slice($items, ($page - 1) * $limit, $limit),
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => $total,
                             'pages' => max(1, (int) ceil($total / $limit))],
        ]);
        exit;
    }
    if ($path === '/api/tasks' && $method === 'POST') {
        if (!authorized()) { sendError(401, 'UNAUTHORIZED', 'Valid Bearer JWT required'); exit; }
        if (!is_array($input)) { sendError(400, 'BAD_JSON', 'Invalid JSON body'); exit; }
        $errors = validateTask($input);
        if ($errors) { sendError(422, 'VALIDATION_ERROR', 'Validation failed', $errors); exit; }
        $task = ['id' => $store['nextId']++, 'title' => trim($input['title']),
                 'done' => $input['done'] ?? false, 'priority' => $input['priority'] ?? 'medium'];
        $store['tasks'][] = $task;
        saveTasks($store);
        sendJson(201, $task);
        exit;
    }
    if (preg_match('#^/api/tasks/(\d+)$#', $path, $m)) {
        $id = (int) $m[1];
        $idx = null;
        foreach ($store['tasks'] as $i => $t) if ($t['id'] === $id) $idx = $i;
        if ($method === 'GET') {
            $idx === null ? sendError(404, 'NOT_FOUND', 'Task not found') : sendJson(200, $store['tasks'][$idx]);
            exit;
        }
        if (!authorized()) { sendError(401, 'UNAUTHORIZED', 'Valid Bearer JWT required'); exit; }
        if ($idx === null) { sendError(404, 'NOT_FOUND', 'Task not found'); exit; }
        if ($method === 'DELETE') {
            array_splice($store['tasks'], $idx, 1);
            saveTasks($store);
            sendJson(200, ['deleted' => true, 'id' => $id]);
        } elseif ($method === 'PUT') {
            if (!is_array($input)) { sendError(400, 'BAD_JSON', 'Invalid JSON body'); exit; }
            $errors = validateTask($input, true);
            if ($errors) { sendError(422, 'VALIDATION_ERROR', 'Validation failed', $errors); exit; }
            foreach (['title', 'done', 'priority'] as $key) {
                if (array_key_exists($key, $input)) {
                    $store['tasks'][$idx][$key] = $key === 'title' ? trim($input[$key]) : $input[$key];
                }
            }
            saveTasks($store);
            sendJson(200, $store['tasks'][$idx]);
        } else sendError(405, 'METHOD_NOT_ALLOWED', 'Method not allowed');
        exit;
    }
    sendError(404, 'NOT_FOUND', 'Route not found');
}
