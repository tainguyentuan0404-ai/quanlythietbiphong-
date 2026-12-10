<?php

require __DIR__.'/inbox.php';

$env = otp_inbox_env(dirname(__DIR__).'/backend/.env');
$pdo = null;

if (otp_inbox_allowed($env, $_SERVER)) {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? '127.0.0.1', $env['DB_PORT'] ?? '3306', $env['DB_DATABASE'] ?? ''),
        $env['DB_USERNAME'] ?? '',
        $env['DB_PASSWORD'] ?? '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
}

[$status, $html] = otp_inbox_page($pdo, $env, $_SERVER);
http_response_code($status);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
echo $html;
