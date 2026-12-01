<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/handlers.php';

// Route table:  "HTTP-METHOD route-name" => handler function
$routes = [
    'POST auth.register'  => 'h_register',
    'POST auth.login'     => 'h_login',
    'POST auth.logout'    => 'h_logout',
    'GET auth.me'         => 'h_me',

    'GET dashboard'       => 'h_dashboard',

    'GET courses'         => 'h_courses',
    'POST courses'        => 'h_course_create',   // instructor / admin
    'DELETE courses'      => 'h_course_delete',   // owner instructor / admin
    'POST enroll'         => 'h_enroll',          // student
    'POST progress'       => 'h_progress',        // student

    'GET tasks'           => 'h_tasks',
    'POST tasks'          => 'h_task_create',     // instructor / admin
    'POST submit'         => 'h_submit',          // student (quiz attempt or .zip upload)

    'GET books'           => 'h_books',
    'GET book'            => 'h_book_file',

    'GET certificates'    => 'h_certificates',
    'GET certificate'     => 'h_certificate_view',

    'GET mentors'         => 'h_mentors',
    'POST mentors.follow' => 'h_mentor_follow',
];

$key = $_SERVER['REQUEST_METHOD'] . ' ' . ($_GET['r'] ?? '');
if (!isset($routes[$key])) throw new HttpError('Not found', 404);
$routes[$key]();
