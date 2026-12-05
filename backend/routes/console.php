<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

Artisan::command('equipment:create-staff {login} {name} {--password-stdin}', function () {
    if ($this->option('password-stdin')) {
        $password = rtrim((string) stream_get_contents(STDIN), "\r\n");
        $confirm = $password;
    } else {
        $password = (string) $this->secret('Mật khẩu mới (ít nhất 12 ký tự)');
        if ($password === '') {
            $this->error('Không đọc được mật khẩu từ cửa sổ này. Dùng tùy chọn --password-stdin.');
            return 1;
        }
        $confirm = (string) $this->secret('Nhập lại mật khẩu');
    }

    $data = [
        'login' => $this->argument('login'),
        'full_name' => $this->argument('name'),
        'password' => $password,
    ];
    $validator = Validator::make($data, [
        'login' => 'required|string|max:64|unique:users,login|unique:users,email',
        'full_name' => 'required|string|max:255',
        'password' => 'required|string|min:12|max:72',
    ]);

    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $error) {
            $this->error($error);
        }
        return 1;
    }

    if ($password !== $confirm) {
        $this->error('Mật khẩu nhập lại không khớp.');
        return 1;
    }

    DB::transaction(function () use ($data) {
        DB::table('roles')->insertOrIgnore(['code' => 'staff', 'name' => 'Người phụ trách']);
        DB::table('users')->insert([
            'login' => $data['login'],
            'full_name' => $data['full_name'],
            'password_hash' => Hash::make($data['password']),
            'is_active' => true,
            'role_id' => DB::table('roles')->where('code', 'staff')->value('id'),
        ]);
    });

    $this->info('Đã tạo tài khoản phụ trách.');
    return 0;
});

Artisan::command('registration:issue {file} {--out=} {--sv=} {--gv=}', function () {
    $file = (string) $this->argument('file');
    if (!is_file($file) || ($handle = fopen($file, 'r')) === false) {
        $this->error("Không đọc được tệp danh sách: {$file}");
        return 1;
    }

    $types = ['sv' => 'student', 'gv' => 'lecturer'];
    $codePatterns = ['student' => '/\ADHSV\d{8}\z/', 'lecturer' => '/\ADHGV\d{7}\z/'];
    $rows = [];
    $problems = [];
    $lineNumber = 0;
    while (($cells = fgetcsv($handle, null, ',', '"', '')) !== false) {
        $lineNumber++;
        $first = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) ($cells[0] ?? ''))));
        if ($lineNumber === 1 && $first === 'nhom') {
            continue;
        }
        if (count(array_filter($cells, fn ($cell) => trim((string) $cell) !== '')) === 0) {
            continue;
        }
        $code = strtoupper(trim((string) ($cells[1] ?? '')));
        $email = strtolower(trim((string) ($cells[2] ?? '')));
        $type = $types[$first] ?? null;
        if ($type === null) {
            $problems[] = "Dòng {$lineNumber}: nhóm phải là sv hoặc gv.";
            continue;
        }
        if (preg_match($codePatterns[$type], $code) !== 1) {
            $problems[] = "Dòng {$lineNumber}: mã {$code} không đúng mẫu của nhóm {$first}.";
            continue;
        }
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $problems[] = "Dòng {$lineNumber}: email không hợp lệ.";
            continue;
        }
        $rows[] = ['line' => $lineNumber, 'type' => $type, 'code' => $code, 'email' => $email];
    }
    fclose($handle);

    foreach (['code' => 'mã', 'email' => 'email'] as $field => $label) {
        $seen = [];
        foreach ($rows as $row) {
            if (isset($seen[$row[$field]])) {
                $problems[] = "Dòng {$row['line']}: trùng {$label} với dòng {$seen[$row[$field]]}.";
            } else {
                $seen[$row[$field]] = $row['line'];
            }
        }
    }

    foreach ($types as $option => $type) {
        $expected = $this->option($option);
        $actual = count(array_filter($rows, fn ($row) => $row['type'] === $type));
        if ($expected !== null && (int) $expected !== $actual) {
            $problems[] = "Nhóm {$option} cần {$expected} dòng hợp lệ, tệp có {$actual}.";
        }
    }

    $newRows = [];
    foreach ($rows as $row) {
        $byCode = DB::table('registration_invitations')->where('school_code', $row['code'])->first();
        $byEmail = DB::table('registration_invitations')->where('email', $row['email'])->first();
        if ($byCode || $byEmail) {
            if ($byCode && $byEmail && (int) $byCode->id === (int) $byEmail->id && $byCode->account_type === $row['type']) {
                continue;
            }
            $problems[] = "Dòng {$row['line']}: mã hoặc email đã được cấp với thông tin khác.";
            continue;
        }
        if (DB::table('users')->where('email', $row['email'])->orWhere('login', $row['email'])->exists()) {
            $problems[] = "Dòng {$row['line']}: email đã thuộc một tài khoản hiện có.";
            continue;
        }
        $newRows[] = $row;
    }

    if ($problems !== []) {
        foreach ($problems as $problem) {
            $this->error($problem);
        }
        $this->error('Chưa ghi suất nào. Sửa các dòng trên rồi chạy lại.');
        return 1;
    }

    if ($newRows === []) {
        $this->info('Tất cả suất trong danh sách đã được cấp trước đó. Không sinh mã mới.');
        return 0;
    }

    $out = (string) $this->option('out');
    if ($out === '') {
        $this->error('Cần --out để lưu mã kích hoạt bàn giao.');
        return 1;
    }
    if (file_exists($out)) {
        $this->error("Tệp {$out} đã tồn tại. Chọn tệp mới để không ghi đè mã đã bàn giao.");
        return 1;
    }

    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $issued = [];
    try {
        DB::transaction(function () use ($newRows, $alphabet, $out, &$issued) {
            foreach ($newRows as $row) {
                $plain = '';
                for ($i = 0; $i < 12; $i++) {
                    $plain .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                }
                DB::table('registration_invitations')->insert([
                    'school_code' => $row['code'],
                    'email' => $row['email'],
                    'account_type' => $row['type'],
                    'activation_hash' => Hash::make($plain),
                ]);
                $issued[] = [$row['type'] === 'student' ? 'sv' : 'gv', $row['code'], $row['email'], implode('-', str_split($plain, 4))];
            }
            $output = fopen($out, 'x');
            if ($output === false) {
                throw new RuntimeException("Không tạo được tệp {$out}.");
            }
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['nhom', 'ma', 'email', 'ma_kich_hoat'], ',', '"', '');
            foreach ($issued as $line) {
                fputcsv($output, $line, ',', '"', '');
            }
            if (fclose($output) === false) {
                throw new RuntimeException("Không ghi xong tệp {$out}.");
            }
        });
    } catch (Throwable $error) {
        if (is_file($out)) {
            unlink($out);
        }
        $this->error('Không cấp được suất: '.$error->getMessage());
        return 1;
    }

    $this->info('Đã cấp '.count($issued).' suất mới. Mã kích hoạt lưu tại '.$out.'.');
    return 0;
});
