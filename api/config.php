<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');

// Database settings (XAMPP defaults). Override with environment variables if needed.
define('DB_HOST', getenv('ECMS_DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('ECMS_DB_NAME') ?: 'ecms');
define('DB_USER', getenv('ECMS_DB_USER') ?: 'root');
define('DB_PASS', getenv('ECMS_DB_PASS') ?: '');

define('DEBUG', false);                                // true = show error details in API responses
define('STORAGE_DIR', dirname(__DIR__) . '/storage');  // submissions + e-books (blocked from the web by .htaccess)
define('MAX_UPLOAD_BYTES', 10 * 1024 * 1024);          // 10 MB per assignment
