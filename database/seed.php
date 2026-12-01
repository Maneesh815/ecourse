<?php
// Loads demo data (same content as the original static page).
// Run ONCE from a terminal after importing schema.sql:   php database/seed.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Run this from the command line.\n"); }
require __DIR__ . '/../api/db.php';

$pdo = db();
if ((int)$pdo->query('SELECT COUNT(*) FROM courses')->fetchColumn() > 0) exit("Already seeded.\n");

$addUser = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
$mk = function (string $name, string $email, string $pw, string $role) use ($addUser, $pdo): int {
    $addUser->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role]);
    return (int)$pdo->lastInsertId();
};

$admin   = $mk('Admin',                'admin@ecms.test',    'Admin@123',      'admin');
$student = $mk('Demo Student',         'student@ecms.test',  'Student@123',    'student');
$prashant= $mk('Prashant Kumar Singh', 'prashant@ecms.test', 'Instructor@123', 'instructor');
$kruthika= $mk('Dr. Kruthika S G',     'kruthika@ecms.test', 'Instructor@123', 'instructor');
$ravi    = $mk('Ravi Kumar',           'ravi@ecms.test',     'Instructor@123', 'instructor');
$anita   = $mk('Anita Rao',            'anita@ecms.test',    'Instructor@123', 'instructor');

$courses = [
  ["Beginner's Guide to Becoming a Frontend Developer", 'Frontend', '</>', '#7c3aed,#4c1d95', $prashant, 50],
  ['PHP & MySQL for Web Applications',                  'Backend',  'PHP', '#6366f1,#312e81', $kruthika, 25],
  ['Database Design with MySQL',                        'Database', 'DB',  '#0ea5e9,#075985', $ravi,     null],
  ['HTML, CSS & JavaScript Essentials',                 'Frontend', 'JS',  '#f59e0b,#b45309', $ravi,     80],
  ['Introduction to Machine Learning',                  'AI/ML',    'ML',  '#10b981,#065f46', $anita,    null],
  ['Programming in C',                                  'Backend',  'C',   '#ec4899,#831843', $anita,    100],
];
$addCourse = $pdo->prepare('INSERT INTO courses (title, category, icon, gradient, instructor_id) VALUES (?,?,?,?,?)');
$addEnrol  = $pdo->prepare('INSERT INTO enrollments (user_id, course_id, progress) VALUES (?,?,?)');
$ids = [];
foreach ($courses as $i => [$t, $cat, $ic, $g, $inst, $prog]) {
    $addCourse->execute([$t, $cat, $ic, $g, $inst]);
    $ids[$i + 1] = (int)$pdo->lastInsertId();
    if ($prog !== null) $addEnrol->execute([$student, $ids[$i + 1], $prog]);
}
$pdo->prepare('INSERT INTO certificates (user_id, course_id, code) VALUES (?,?,?)')->execute([$student, $ids[6], 'ECMS-DEMO000001']);

$addTask = $pdo->prepare('INSERT INTO tasks (course_id, title, type, details, due_date) VALUES (?,?,?,?,?)');
$addTask->execute([$ids[4], 'HTML Forms Quiz',      'quiz',       '10 questions', '2026-11-28']);
$addTask->execute([$ids[2], 'PHP Login Assignment', 'assignment', 'Upload .zip',  '2026-12-02']);
$addTask->execute([$ids[3], 'SQL Joins Quiz',       'quiz',       '15 questions', '2026-12-05']);

foreach (['Web Technologies – Black Book', 'Database System Concepts', 'Programming in ANSI C', 'Pattern Recognition and Machine Learning'] as $b)
    $pdo->prepare('INSERT INTO books (title) VALUES (?)')->execute([$b]);

foreach ([['Prashant Kumar Singh', 'Software Developer'], ['Ravi Kumar', 'Database Engineer'],
          ['Dr. Kruthika S G', 'Assistant Professor'], ['Anita Rao', 'ML Engineer']] as [$n, $t])
    $pdo->prepare('INSERT INTO mentors (name, title) VALUES (?,?)')->execute([$n, $t]);

echo "Seeded.\n  student@ecms.test / Student@123\n  admin@ecms.test / Admin@123\n  ravi@ecms.test (instructor) / Instructor@123\n";
