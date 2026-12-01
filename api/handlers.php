<?php
declare(strict_types=1);

/* =============================== AUTH =============================== */

function login_session(int $id): void {
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
}

function h_register(): void {
    $b = body();
    $name  = field($b, 'name', 2, 100);
    $email = strtolower(field($b, 'email', 3, 150));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new HttpError('Enter a valid email address', 422);
    $pw = is_string($b['password'] ?? null) ? $b['password'] : '';
    if (strlen($pw) < 6)  throw new HttpError('Password must be at least 6 characters', 422);
    if (strlen($pw) > 72) throw new HttpError('Password is too long (max 72 characters)', 422);

    try {
        // Self-registration always creates a STUDENT. Instructors/admins are created by an admin.
        qry('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, "student")',
            [$name, $email, password_hash($pw, PASSWORD_DEFAULT)]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') throw new HttpError('An account with this email already exists', 409);
        throw $e;
    }
    $id = (int)db()->lastInsertId();
    login_session($id);
    out(['user' => ['id' => $id, 'name' => $name, 'email' => $email, 'role' => 'student']], 201);
}

function h_login(): void {
    $b = body();
    $email = strtolower(trim((string)($b['email'] ?? '')));
    $pw    = is_string($b['password'] ?? null) ? $b['password'] : '';
    $role  = strtolower(trim((string)($b['role'] ?? '')));

    $u = qry('SELECT * FROM users WHERE email = ?', [$email])->fetch();
    // Always run a hash check so response time doesn't reveal whether the email exists.
    $ok = password_verify($pw, $u['password_hash'] ?? password_hash('dummy', PASSWORD_DEFAULT));
    if (!$u || !$ok) throw new HttpError('Incorrect email or password', 401);
    if ($role !== '' && $role !== $u['role']) throw new HttpError("This account is not registered as $role", 403);

    login_session((int)$u['id']);
    out(['user' => ['id' => (int)$u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']]]);
}

function h_logout(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    out(['ok' => true]);
}

function h_me(): void {
    out(['user' => require_login()]);
}

/* ============================= DASHBOARD ============================ */

function h_dashboard(): void {
    $u = require_login();
    $id = $u['id'];
    $enrolled  = (int)qry('SELECT COUNT(*) FROM enrollments WHERE user_id = ?', [$id])->fetchColumn();
    $submitted = (int)qry('SELECT COUNT(*) FROM submissions WHERE user_id = ?', [$id])->fetchColumn();
    $certs     = (int)qry('SELECT COUNT(*) FROM certificates WHERE user_id = ?', [$id])->fetchColumn();
    $avg       = (int)round((float)qry('SELECT COALESCE(AVG(progress), 0) FROM enrollments WHERE user_id = ?', [$id])->fetchColumn());

    $rows = qry('SELECT activity_date, points FROM activity WHERE user_id = ? AND activity_date >= ?',
                [$id, date('Y-m-d', strtotime('-6 days'))])->fetchAll(PDO::FETCH_KEY_PAIR);
    $weekly = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-$i days"));
        $weekly[] = ['date' => $d, 'points' => (int)($rows[$d] ?? 0)];
    }
    out(['stats' => ['enrolled' => $enrolled, 'submitted' => $submitted, 'certificates' => $certs, 'avg_progress' => $avg],
         'weekly' => $weekly]);
}

/* ============================== COURSES ============================= */

function h_courses(): void {
    $u = require_login();
    $q   = trim((string)($_GET['q'] ?? ''));
    $cat = trim((string)($_GET['category'] ?? ''));

    $where = []; $p = ['uid' => $u['id']];
    if ($cat !== '') { $where[] = 'c.category = :cat'; $p['cat'] = $cat; }
    if ($q !== '') {
        $where[] = '(c.title LIKE :q1 OR i.name LIKE :q2)';
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $p['q1'] = $like; $p['q2'] = $like;
    }
    $sql = 'SELECT c.id, c.title, c.category, c.icon, c.gradient,
                   COALESCE(i.name, "Unassigned") AS instructor,
                   (e.id IS NOT NULL) AS enrolled, COALESCE(e.progress, 0) AS progress
            FROM courses c
            LEFT JOIN users i ON i.id = c.instructor_id
            LEFT JOIN enrollments e ON e.course_id = c.id AND e.user_id = :uid'
         . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY c.id';

    $rows = qry($sql, $p)->fetchAll();
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['enrolled'] = (bool)$r['enrolled']; $r['progress'] = (int)$r['progress']; }
    out(['courses' => $rows]);
}

function h_course_create(): void {
    $u = require_role('instructor', 'admin');
    $b = body();
    $title = field($b, 'title', 3, 200);
    $cat   = field($b, 'category', 2, 40);
    $icon  = field($b, 'icon', 1, 4);
    $grad  = (string)($b['gradient'] ?? '#7c3aed,#4c1d95');
    if (!preg_match('/^#[0-9a-fA-F]{6},#[0-9a-fA-F]{6}$/', $grad)) throw new HttpError("Invalid 'gradient' (use '#rrggbb,#rrggbb')", 422);
    $inst = ($u['role'] === 'admin' && !empty($b['instructor_id'])) ? (int)$b['instructor_id'] : $u['id'];

    qry('INSERT INTO courses (title, category, icon, gradient, instructor_id) VALUES (?, ?, ?, ?, ?)',
        [$title, $cat, $icon, $grad, $inst]);
    out(['id' => (int)db()->lastInsertId()], 201);
}

function h_course_delete(): void {
    $u = require_role('instructor', 'admin');
    $id = (int)($_GET['id'] ?? 0);
    $c = qry('SELECT instructor_id FROM courses WHERE id = ?', [$id])->fetch();
    if (!$c) throw new HttpError('Course not found', 404);
    if ($u['role'] !== 'admin' && (int)$c['instructor_id'] !== $u['id']) throw new HttpError('You can only delete your own courses', 403);
    qry('DELETE FROM courses WHERE id = ?', [$id]);
    out(['ok' => true]);
}

function h_enroll(): void {
    $u = require_role('student');
    $cid = (int)(body()['course_id'] ?? 0);
    if (!qry('SELECT 1 FROM courses WHERE id = ?', [$cid])->fetchColumn()) throw new HttpError('Course not found', 404);
    $new = qry('INSERT IGNORE INTO enrollments (user_id, course_id) VALUES (?, ?)', [$u['id'], $cid])->rowCount() === 1;
    if ($new) add_activity($u['id'], 1);
    out(['enrolled' => true, 'new' => $new], $new ? 201 : 200);
}

function h_progress(): void {
    $u = require_role('student');
    $b = body();
    $cid = (int)($b['course_id'] ?? 0);
    $p = filter_var($b['progress'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
    if ($p === false || $p === null) throw new HttpError('progress must be a whole number from 0 to 100', 422);

    if (!qry('SELECT 1 FROM enrollments WHERE user_id = ? AND course_id = ?', [$u['id'], $cid])->fetchColumn())
        throw new HttpError('You are not enrolled in this course', 404);

    // Progress never goes backwards.
    qry('UPDATE enrollments SET progress = GREATEST(progress, ?) WHERE user_id = ? AND course_id = ?', [$p, $u['id'], $cid]);
    $final = (int)qry('SELECT progress FROM enrollments WHERE user_id = ? AND course_id = ?', [$u['id'], $cid])->fetchColumn();
    add_activity($u['id'], 5);

    $issued = false;
    if ($final === 100) {
        $code = 'ECMS-' . strtoupper(bin2hex(random_bytes(5)));
        $issued = qry('INSERT IGNORE INTO certificates (user_id, course_id, code) VALUES (?, ?, ?)', [$u['id'], $cid, $code])->rowCount() === 1;
    }
    out(['progress' => $final, 'certificate_issued' => $issued]);
}

/* ======================= QUIZZES & ASSIGNMENTS ====================== */

function h_tasks(): void {
    $u = require_login();
    $base = 'SELECT t.id, t.title, t.type, t.details, t.due_date, c.title AS course, c.category, ';
    if ($u['role'] === 'student') {
        $rows = qry($base . '(s.id IS NOT NULL) AS submitted
                    FROM tasks t JOIN courses c ON c.id = t.course_id
                    JOIN enrollments e ON e.course_id = t.course_id AND e.user_id = :u1
                    LEFT JOIN submissions s ON s.task_id = t.id AND s.user_id = :u2
                    ORDER BY t.due_date', ['u1' => $u['id'], 'u2' => $u['id']])->fetchAll();
    } else {
        $rows = qry($base . '0 AS submitted FROM tasks t JOIN courses c ON c.id = t.course_id
                    WHERE (:role = "admin" OR c.instructor_id = :u) ORDER BY t.due_date',
                    ['role' => $u['role'], 'u' => $u['id']])->fetchAll();
    }
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['submitted'] = (bool)$r['submitted']; }
    out(['tasks' => $rows]);
}

function h_task_create(): void {
    $u = require_role('instructor', 'admin');
    $b = body();
    $cid   = (int)($b['course_id'] ?? 0);
    $title = field($b, 'title', 3, 200);
    $type  = (string)($b['type'] ?? '');
    if (!in_array($type, ['quiz', 'assignment'], true)) throw new HttpError("type must be 'quiz' or 'assignment'", 422);
    $details = isset($b['details']) ? mb_substr(trim((string)$b['details']), 0, 200) : '';
    $due = (string)($b['due_date'] ?? '');
    $dt = DateTime::createFromFormat('Y-m-d', $due);
    if (!$dt || $dt->format('Y-m-d') !== $due) throw new HttpError('due_date must be YYYY-MM-DD', 422);

    $c = qry('SELECT instructor_id FROM courses WHERE id = ?', [$cid])->fetch();
    if (!$c) throw new HttpError('Course not found', 404);
    if ($u['role'] !== 'admin' && (int)$c['instructor_id'] !== $u['id']) throw new HttpError('You can only add tasks to your own courses', 403);

    qry('INSERT INTO tasks (course_id, title, type, details, due_date) VALUES (?, ?, ?, ?, ?)', [$cid, $title, $type, $details, $due]);
    out(['id' => (int)db()->lastInsertId()], 201);
}

function h_submit(): void {
    $u = require_role('student');
    $tid = (int)(body()['task_id'] ?? 0);

    $t = qry('SELECT t.* FROM tasks t JOIN enrollments e ON e.course_id = t.course_id AND e.user_id = ? WHERE t.id = ?',
             [$u['id'], $tid])->fetch();
    if (!$t) throw new HttpError('Task not found, or you are not enrolled in its course', 404);
    if (qry('SELECT 1 FROM submissions WHERE task_id = ? AND user_id = ?', [$tid, $u['id']])->fetchColumn())
        throw new HttpError('You have already submitted this', 409);

    $origName = null; $stored = null;
    if ($t['type'] === 'assignment') {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new HttpError('Attach your .zip file', 422);
        if ($f['size'] > MAX_UPLOAD_BYTES) throw new HttpError('File is too large (max 10 MB)', 413);
        $origName = basename(str_replace('\\', '/', (string)$f['name']));
        if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'zip') throw new HttpError('Only .zip files are accepted', 422);
        $fh = fopen($f['tmp_name'], 'rb'); $magic = fread($fh, 4); fclose($fh);
        if (!in_array($magic, ["PK\x03\x04", "PK\x05\x06"], true)) throw new HttpError('That file is not a valid .zip', 422);

        $origName = mb_substr(preg_replace('/[^\w.\- ]+/u', '_', $origName), 0, 150);
        $stored = bin2hex(random_bytes(16)) . '.zip';   // random name: never trust the uploaded one for disk paths
        if (!move_uploaded_file($f['tmp_name'], storage_path('submissions') . '/' . $stored)) throw new RuntimeException('Upload failed');
    }

    try {
        qry('INSERT INTO submissions (task_id, user_id, file_name, file_path) VALUES (?, ?, ?, ?)', [$tid, $u['id'], $origName, $stored]);
    } catch (PDOException $e) {
        if ($stored) @unlink(storage_path('submissions') . '/' . $stored);
        if ($e->getCode() === '23000') throw new HttpError('You have already submitted this', 409);
        throw $e;
    }
    add_activity($u['id'], 3);
    out(['submitted' => true], 201);
}

/* ============================== E-BOOKS ============================= */

function h_books(): void {
    require_login();
    $rows = qry('SELECT id, title, description, (file_path IS NOT NULL) AS has_file FROM books ORDER BY id')->fetchAll();
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['has_file'] = (bool)$r['has_file']; }
    out(['books' => $rows]);
}

function h_book_file(): void {
    $u = require_login();
    // "Free for enrolled students"
    if ($u['role'] === 'student' && !qry('SELECT 1 FROM enrollments WHERE user_id = ? LIMIT 1', [$u['id']])->fetchColumn())
        throw new HttpError('Enrol in a course to read e-textbooks', 403);

    $b = qry('SELECT title, file_path FROM books WHERE id = ?', [(int)($_GET['id'] ?? 0)])->fetch();
    if (!$b) throw new HttpError('Book not found', 404);
    $path = storage_path('books') . '/' . basename((string)$b['file_path']);   // basename() blocks ../ tricks
    if (!$b['file_path'] || !is_file($path)) throw new HttpError('This e-book has not been uploaded yet', 404);

    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . preg_replace('/[^\w\- ]+/', '', $b['title']) . '.pdf"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

/* ============================ CERTIFICATES ========================== */

function h_certificates(): void {
    $u = require_login();
    $rows = qry('SELECT ce.id, ce.code, ce.issued_at, c.title AS course
                 FROM certificates ce JOIN courses c ON c.id = ce.course_id
                 WHERE ce.user_id = ? ORDER BY ce.issued_at DESC', [$u['id']])->fetchAll();
    foreach ($rows as &$r) $r['id'] = (int)$r['id'];
    out(['certificates' => $rows]);
}

/** Printable certificate page (use the browser's Print → Save as PDF). */
function h_certificate_view(): void {
    $u = require_login();
    $c = qry('SELECT ce.code, ce.issued_at, ce.user_id, c.title AS course, s.name
              FROM certificates ce JOIN courses c ON c.id = ce.course_id JOIN users s ON s.id = ce.user_id
              WHERE ce.id = ?', [(int)($_GET['id'] ?? 0)])->fetch();
    if (!$c || ((int)$c['user_id'] !== $u['id'] && $u['role'] !== 'admin')) throw new HttpError('Certificate not found', 404);

    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Certificate – ' . $e($c['course']) . '</title>
<style>body{font-family:Georgia,serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#f6f5fb}
.cert{width:820px;max-width:94vw;background:#fff;border:10px double #7c3aed;padding:56px 40px;text-align:center}
h1{color:#5b21b6;font-size:38px;margin:0 0 6px}h2{font-size:30px;margin:18px 0}p{color:#555;margin:8px 0}
.code{margin-top:34px;font:12px monospace;color:#777}button{margin-top:22px;padding:10px 22px;border:0;border-radius:10px;background:#7c3aed;color:#fff;cursor:pointer}
@media print{button{display:none}body{background:#fff}}</style></head><body><div class="cert">
<h1>Certificate of Completion</h1><p>This is to certify that</p><h2>' . $e($c['name']) . '</h2>
<p>has successfully completed the course</p><h2 style="color:#5b21b6">' . $e($c['course']) . '</h2>
<p>Issued by RV University · E-Courses Management System</p><p>' . $e(date('d F Y', strtotime($c['issued_at']))) . '</p>
<div class="code">Certificate ID: ' . $e($c['code']) . '</div><button onclick="window.print()">Print / Save as PDF</button></div></body></html>';
    exit;
}

/* ============================== MENTORS ============================= */

function h_mentors(): void {
    $u = require_login();
    $rows = qry('SELECT m.id, m.name, m.title, (f.user_id IS NOT NULL) AS following
                 FROM mentors m LEFT JOIN mentor_follows f ON f.mentor_id = m.id AND f.user_id = ? ORDER BY m.id', [$u['id']])->fetchAll();
    foreach ($rows as &$r) { $r['id'] = (int)$r['id']; $r['following'] = (bool)$r['following']; }
    out(['mentors' => $rows]);
}

function h_mentor_follow(): void {
    $u = require_login();
    $mid = (int)(body()['mentor_id'] ?? 0);
    if (!qry('SELECT 1 FROM mentors WHERE id = ?', [$mid])->fetchColumn()) throw new HttpError('Mentor not found', 404);
    // Toggle: if a row was removed they were following → now unfollowed; otherwise add it.
    if (qry('DELETE FROM mentor_follows WHERE user_id = ? AND mentor_id = ?', [$u['id'], $mid])->rowCount() === 1) {
        out(['following' => false]);
    }
    qry('INSERT IGNORE INTO mentor_follows (user_id, mentor_id) VALUES (?, ?)', [$u['id'], $mid]);
    out(['following' => true]);
}
