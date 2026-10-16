<?php
declare(strict_types=1);

$root = __DIR__;
return [
    'database' => getenv('SUPPORT_DATABASE_PATH') ?: $root . '/private/database/supportapp.sqlite',
    'uploads' => getenv('SUPPORT_UPLOAD_PATH') ?: $root . '/private/uploads',
    'sessions' => getenv('SUPPORT_SESSION_PATH') ?: $root . '/private/sessions',
    'logs' => getenv('SUPPORT_LOG_PATH') ?: $root . '/private/logs',
    // Enable on HTTPS hosting; do not trust arbitrary forwarding headers.
    'secure_cookies' => getenv('SUPPORT_SECURE_COOKIES') !== false
        ? getenv('SUPPORT_SECURE_COOKIES') === '1'
        : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'login_limit' => max(1, min(1000, (int) (getenv('SUPPORT_LOGIN_LIMIT') ?: 10))),
];
