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

Artisan::command('registration:issue {file} {--sv=} {--gv=}', function () {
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
        $this->info('Tất cả suất trong danh sách đã được cấp trước đó.');
        return 0;
    }

    DB::transaction(function () use ($newRows) {
        foreach ($newRows as $row) {
            DB::table('registration_invitations')->insert([
                'school_code' => $row['code'],
                'email' => $row['email'],
                'account_type' => $row['type'],
            ]);
        }
    });

    $this->info('Đã cấp '.count($newRows).' suất mới.');
    return 0;
});

Artisan::command('registration:revoke {email} {--staff=} {--yes}', function () {
    $email = strtolower(trim((string) $this->argument('email')));
    $staff = DB::table('users as u')
        ->join('roles as r', 'r.id', '=', 'u.role_id')
        ->where('u.login', (string) $this->option('staff'))
        ->where('u.is_active', true)
        ->where('r.code', 'staff')
        ->select('u.id', 'u.login')
        ->first();
    if (!$staff) {
        $this->error('Cần --staff là tên đăng nhập của nhân viên phụ trách đang hoạt động.');
        return 1;
    }

    $invitation = DB::table('registration_invitations')->where('email', $email)->first();
    if (!$invitation || $invitation->user_id === null) {
        $this->error('Gmail này không có suất đã được sử dụng.');
        return 1;
    }
    $user = DB::table('users')->where('id', $invitation->user_id)->first();
    $this->line("Suất {$invitation->school_code} ({$email}) đang gắn tài khoản {$user->login} - {$user->full_name}.");
    if (!$this->option('yes') && !$this->confirm('Thu hồi tài khoản này và mở lại suất Gmail?')) {
        $this->info('Đã hủy, chưa thay đổi gì.');
        return 1;
    }

    $references = DB::select(
        "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.KEY_COLUMN_USAGE
         WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'users' AND TABLE_NAME <> 'registration_invitations'"
    );
    $result = DB::transaction(function () use ($invitation, $references, $staff, $email) {
        $locked = DB::table('registration_invitations')->where('id', $invitation->id)->lockForUpdate()->first();
        if ((int) $locked->user_id !== (int) $invitation->user_id) {
            return null;
        }
        $user = DB::table('users')->where('id', $locked->user_id)->lockForUpdate()->first();
        $hasHistory = false;
        foreach ($references as $reference) {
            if (DB::table($reference->t)->where($reference->c, $user->id)->exists()) {
                $hasHistory = true;
                break;
            }
        }
        $openBorrowings = DB::table('borrow_requests as br')
            ->where('br.borrower_id', $user->id)
            ->where(function ($query) {
                $query->whereIn('br.status', ['submitted', 'approved'])
                    ->orWhere(function ($handedOver) {
                        $handedOver->where('br.status', 'handed_over')
                            ->whereNotExists(function ($returned) {
                                $returned->from('handovers as h')
                                    ->join('return_records as rr', 'rr.handover_id', '=', 'h.id')
                                    ->whereColumn('h.request_id', 'br.id')
                                    ->where('rr.status', 'confirmed');
                            });
                    });
            })
            ->count();

        DB::table('registration_invitations')->where('id', $locked->id)->update(['user_id' => null, 'used_at' => null]);
        if ($hasHistory) {
            DB::table('users')->where('id', $user->id)->update(['is_active' => false, 'email' => null]);
        } else {
            DB::table('users')->where('id', $user->id)->delete();
        }
        DB::table('activity_logs')->insert([
            'actor_id' => $staff->id,
            'subject_type' => 'user',
            'subject_id' => $user->id,
            'action' => $hasHistory ? 'registration_lock' : 'registration_delete',
            'details_json' => json_encode([
                'email' => $email,
                'school_code' => $locked->school_code,
                'login' => $user->login,
                'open_borrowings' => $openBorrowings,
            ], JSON_UNESCAPED_UNICODE),
            'happened_at' => now(),
        ]);

        return [$hasHistory, $user->login, $openBorrowings];
    });

    if ($result === null) {
        $this->error('Suất vừa thay đổi bởi thao tác khác. Kiểm tra lại rồi chạy lại.');
        return 1;
    }
    [$hasHistory, $login, $openBorrowings] = $result;
    if ($hasHistory) {
        $this->info("Đã khóa tài khoản {$login}, giữ lịch sử phiếu và mở lại suất {$email}.");
        if ($openBorrowings > 0) {
            $this->warn("Tài khoản cũ còn {$openBorrowings} phiếu chưa kết thúc, cần đối soát riêng.");
        }
    } else {
        $this->info("Đã xóa tài khoản {$login} chưa có lịch sử và mở lại suất {$email}.");
    }
    $this->info("Người xử lý: {$staff->login}.");
    return 0;
});
