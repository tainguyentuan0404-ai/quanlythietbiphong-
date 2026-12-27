<?php

use App\Support\BorrowLimit;
use App\Support\BorrowNotifier;
use App\Support\InvitationIssuer;
use App\Support\MailQueue;
use App\Support\RegistrationRevocation;
use App\Support\WebNotifier;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('equipment:create-staff {login} {name} {--password-stdin}', function () {
    if ($this->option('password-stdin')) {
        $password = rtrim((string) stream_get_contents(STDIN), "\r\n");
        $confirm = $password;
    } else {
        $password = (string) $this->secret('Mật khẩu mới (ít nhất 6 ký tự)');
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
        'password' => 'required|string|min:6|max:72',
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

    $lines = [];
    $lineNumber = 0;
    while (($cells = fgetcsv($handle, null, ',', '"', '')) !== false) {
        $lines[++$lineNumber] = $cells;
    }
    fclose($handle);
    [$rows, $problems] = InvitationIssuer::parse($lines);

    foreach (InvitationIssuer::TYPES as $option => $type) {
        $expected = $this->option($option);
        $actual = count(array_filter($rows, fn ($row) => $row['type'] === $type));
        if ($expected !== null && (int) $expected !== $actual) {
            $problems[] = "Nhóm {$option} cần {$expected} dòng hợp lệ, tệp có {$actual}.";
        }
    }

    [$newRows, $dbProblems] = InvitationIssuer::pending($rows);
    $problems = array_merge($problems, $dbProblems);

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

    InvitationIssuer::insert($newRows);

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

    $result = RegistrationRevocation::revoke((int) $invitation->id, (int) $invitation->user_id, (int) $staff->id);
    if ($result === null) {
        $this->error('Suất vừa thay đổi hoặc tài khoản không phải người mượn. Kiểm tra lại rồi chạy lại.');
        return 1;
    }
    if ($result['history']) {
        $this->info("Đã khóa tài khoản {$result['login']}, giữ lịch sử phiếu và mở lại suất {$email}.");
        if ($result['open_borrowings'] > 0) {
            $this->warn("Tài khoản cũ còn {$result['open_borrowings']} phiếu chưa kết thúc, cần đối soát riêng.");
        }
    } else {
        $this->info("Đã xóa tài khoản {$result['login']} chưa có lịch sử và mở lại suất {$email}.");
    }
    $this->info("Người xử lý: {$staff->login}.");
    return 0;
});

Artisan::command('borrowing:remind', function () {
    $this->info('Đã gửi '.BorrowNotifier::remind(now('UTC')).' thư nhắc hạn.');

    return 0;
});

Artisan::command('borrowing:limits', function () {
    $this->info('Đã báo '.BorrowLimit::notifyBlocked(now('UTC')).' tài khoản bị chặn mượn.');

    return 0;
});

Schedule::command('borrowing:limits')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('notifications:prune', function () {
    $this->info('Đã xóa '.WebNotifier::prune(now('UTC')).' thông báo cũ.');

    return 0;
});

Schedule::command('notifications:prune')->daily();
Schedule::command('borrowing:remind')->everyFifteenMinutes()->withoutOverlapping();

Event::listen(Looping::class, fn () => MailQueue::beat());
Event::listen(WorkerStopping::class, fn () => MailQueue::stop());
Schedule::command('queue:work database --queue='.MailQueue::QUEUE.' --sleep=1 --max-time=600')
    ->everyMinute()
    ->skip(fn () => MailQueue::alive())
    ->runInBackground();
