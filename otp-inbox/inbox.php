<?php

function otp_inbox_env(string $path): array
{
    $env = [];
    foreach (is_file($path) ? file($path, FILE_IGNORE_NEW_LINES) : [] as $line) {
        if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*?)\s*$/', $line, $m)) {
            $env[$m[1]] = trim($m[2], "\"'");
        }
    }

    return $env;
}

function otp_inbox_allowed(array $env, array $server): bool
{
    return filter_var($env['OTP_SANDBOX_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN)
        && in_array($server['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && in_array($server['HTTP_HOST'] ?? '', ['127.0.0.1:8090', 'localhost:8090'], true);
}

function otp_inbox_page(?PDO $pdo, array $env, array $server): array
{
    if (!$pdo || !otp_inbox_allowed($env, $server)) {
        return [404, 'Not Found'];
    }

    $query = $pdo->prepare('SELECT email, purpose, code, created_at FROM otp_sandbox_messages WHERE created_at >= ? ORDER BY created_at DESC, id DESC LIMIT 20');
    $query->execute([gmdate('Y-m-d H:i:s', time() - 600)]);

    $labels = ['register' => 'Đăng ký', 'password_reset' => 'Quên mật khẩu', 'password_change' => 'Đổi mật khẩu'];
    $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $zone = new DateTimeZone('Asia/Ho_Chi_Minh');

    $items = '';
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $time = (new DateTimeImmutable($row['created_at'], new DateTimeZone('UTC')))->setTimezone($zone)->format('H:i:s');
        $items .= '<li><div><strong>'.$e($labels[$row['purpose']] ?? $row['purpose']).'</strong><time>'.$time.'</time></div>'
            .'<span>'.$e($row['email']).'</span><code>'.$e($row['code']).'</code></li>';
    }
    $list = $items === '' ? '<p>Chưa có mã nào.</p>' : '<ul>'.$items.'</ul>';

    $style = 'body{margin:0;font:15px/1.4 system-ui,sans-serif;background:#f1f3f4;color:#202124}'
        .'header{background:#fff;border-bottom:1px solid #dadce0;padding:14px 20px;font-size:18px;font-weight:600}'
        .'main{max-width:640px;margin:20px auto;padding:0 12px}ul{list-style:none;margin:0;padding:0}'
        .'li{background:#fff;border:1px solid #dadce0;border-radius:10px;padding:14px 16px;margin-bottom:10px}'
        .'li div{display:flex;justify-content:space-between}time,span{color:#5f6368}'
        .'code{display:block;margin-top:8px;font-size:28px;font-weight:700;letter-spacing:6px}';

    return [200, '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<meta http-equiv="refresh" content="5"><title>Hộp thư OTP</title><style>'.$style.'</style></head>'
        .'<body><header>Hộp thư OTP</header><main>'.$list.'</main></body></html>'];
}
