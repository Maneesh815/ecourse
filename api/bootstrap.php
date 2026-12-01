<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

class HttpError extends Exception {
    public int $status;
    public function __construct(string $message, int $status = 400) {
        parent::__construct($message);
        $this->status = $status;
    }
}

function out($data, int $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

set_exception_handler(function (Throwable $e) {
    if ($e instanceof HttpError) {
        out(['error' => $e->getMessage()], $e->status);
    }
    error_log((string)$e);
    out(['error' => 'Server error'] + (DEBUG ? ['detail' => $e->getMessage()] : []), 500);
});

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

// Session cookie: HttpOnly + SameSite so other sites can't ride on the login.
session_name('ecms_sid');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'httponly' => true,
    'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']),
]);
session_start();

// Extra CSRF guard: every state-changing request must carry this custom header
// (browsers won't let another origin add it without a CORS preflight, which we never allow).
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)
    && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'ecms') {
    throw new HttpError('Bad request', 400);
}

/* ---------- helpers ---------- */

function body(): array {
    $ct = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ct, 'application/json') !== false) {
        $d = json_decode(file_get_contents('php://input'), true);
        if (!is_array($d)) throw new HttpError('Invalid JSON body');
        return $d;
    }
    return $_POST;
}

function field(array $b, string $key, int $min = 1, int $max = 255): string {
    $v = $b[$key] ?? '';
    $v = is_scalar($v) ? trim((string)$v) : '';
    $len = mb_strlen($v);
    if ($len < $min || $len > $max) throw new HttpError("Invalid or missing '$key'", 422);
    return $v;
}

function user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = qry('SELECT id, name, email, role FROM users WHERE id = ?', [$_SESSION['uid']])->fetch() ?: null;
        }
    }
    return $u;
}

function require_login(): array {
    $u = user();
    if (!$u) throw new HttpError('Please sign in', 401);
    return $u;
}

function require_role(string ...$roles): array {
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) throw new HttpError('You do not have permission to do that', 403);
    return $u;
}

function add_activity(int $uid, int $points): void {
    qry('INSERT INTO activity (user_id, activity_date, points) VALUES (:u, :d, :p)
         ON DUPLICATE KEY UPDATE points = points + :p2',
        ['u' => $uid, 'd' => date('Y-m-d'), 'p' => $points, 'p2' => $points]);
}

function storage_path(string $sub): string {
    $dir = STORAGE_DIR . '/' . $sub;
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) throw new RuntimeException('Cannot create storage dir');
    return $dir;
}
