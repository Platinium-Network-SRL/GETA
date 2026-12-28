<?php
declare(strict_types=1);

require __DIR__ . '/helpers.php';
foreach (['Db', 'Audit', 'Totp', 'Auth', 'Ldap', 'Search', 'Docs', 'Contracts', 'Gdpr', 'Files', 'Text', 'Preview', 'Notify', 'Mailer', 'Xlsx'] as $c) require __DIR__ . "/$c.php";

date_default_timezone_set((string) (cfg('timezone') ?: 'Europe/Bucharest'));
mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', cfg('storage') . '/logs/app-' . (PHP_SAPI === 'cli' ? 'cli' : 'web') . '.log');
set_error_handler(function (int $no, string $msg, string $file, int $line) {
    if (error_reporting() & $no) throw new ErrorException($msg, 0, $no, $file, $line);
    return false;
});
