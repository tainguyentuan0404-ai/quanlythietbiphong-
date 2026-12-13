<?php

namespace Tests;

use App\Mail\OtpCodeMail;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

class RegistrationTest extends TestCase
{
    private const NOT_INVITED = 'Gmail này chưa có trong danh sách trường cấp.';
    private const ALREADY_USED = 'Gmail này đã đăng ký. Nếu tài khoản này không phải của bạn, hãy liên hệ nhân viên phụ trách.';

    private bool $transactionStarted = false;
    private array $raceCleanup = [];
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->transactionStarted = true;
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        if ($this->transactionStarted) {
            DB::rollBack();
        }
        foreach ($this->raceCleanup as [$email, $login]) {
            $race = DB::connection('mysql_race');
            $race->table('registration_invitations')->where('email', $email)->update(['user_id' => null]);
            $race->table('users')->where('login', $login)->delete();
            $race->table('registration_invitations')->where('email', $email)->delete();
        }
        if ($this->raceCleanup !== []) {
            DB::purge('mysql_race');
            $this->raceCleanup = [];
        }
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    private function staff(string $login = 'staff.thuhoi'): void
    {
        DB::table('roles')->insertOrIgnore(['code' => 'staff', 'name' => 'Người phụ trách']);
        DB::table('users')->insert([
            'role_id' => DB::table('roles')->where('code', 'staff')->value('id'),
            'login' => $login,
            'full_name' => 'Nhân viên thu hồi',
            'password_hash' => Hash::make('mat-khau-dung-cho-test'),
            'is_active' => true,
        ]);
    }

    private function invite(string $email, string $schoolCode, string $type = 'student'): void
    {
        DB::table('registration_invitations')->insert([
            'school_code' => $schoolCode,
            'email' => strtolower($email),
            'account_type' => $type,
        ]);
    }

    private function fields(string $email, string $login = 'kiemthu.dangky'): array
    {
        return [
            'full_name' => 'Người dùng thử',
            'login' => $login,
            'email' => $email,
            'password' => 'mat-khau-dung-cho-test',
            'password_confirmation' => 'mat-khau-dung-cho-test',
        ];
    }

    private function registerAndVerify(array $fields): TestResponse
    {
        Mail::fake();
        $step1 = $this->from('/register')->post('/register', $fields + ['role_id' => 1, 'role' => 'staff', 'is_active' => 0]);
        $step1->assertRedirect('/register')->assertSessionHasNoErrors();

        $normalized = strtolower(trim((string) $fields['email']));
        $sent = Mail::sent(OtpCodeMail::class, fn (OtpCodeMail $mail): bool => $mail->hasTo($normalized));
        self::assertNotEmpty($sent);
        $code = $sent->last()->code;

        return $this->from('/register')->post('/otp/register/ma', ['code' => $code]);
    }

    private function tempPath(string $name): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'lvtn-'.bin2hex(random_bytes(6)).'-'.$name;
        $this->tempFiles[] = $path;
        return $path;
    }

    public static function invitationExamples(): array
    {
        return [
            'gmail sinh vien' => ['sinhvien.thu@gmail.com', 'DHSV90000001', 'student'],
            'gmail giang vien' => ['GiangVien.Thu@gmail.com', 'DHGV9000001', 'lecturer'],
        ];
    }

    #[DataProvider('invitationExamples')]
    public function test_invited_gmail_registers_once_without_code_and_logs_in_with_either_identifier(string $email, string $schoolCode, string $type): void
    {
        $this->invite($email, $schoolCode, $type);
        $this->get('/login')
            ->assertOk()
            ->assertSee(route('register'), false)
            ->assertSee('Tên đăng nhập hoặc email');
        $this->get('/register')
            ->assertOk()
            ->assertSee('Gmail')
            ->assertDontSee('activation_code')
            ->assertDontSee('Mã kích hoạt')
            ->assertSee('Nhập lại mật khẩu')
            ->assertSee('data-password-toggle', false)
            ->assertSee('class="login-backdrop login-backdrop-solo"', false)
            ->assertSee('class="login-solo"', false)
            ->assertDontSee('login-hero', false);

        $usersBefore = DB::table('users')->count();
        $fields = $this->fields('  '.strtoupper($email).' ');
        $this->registerAndVerify($fields)
            ->assertRedirect('/login')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        self::assertSame($usersBefore + 1, DB::table('users')->count());
        $user = User::where('email', strtolower($email))->firstOrFail();
        self::assertSame($fields['full_name'], $user->full_name);
        self::assertTrue((bool) $user->is_active);
        self::assertTrue(Hash::check($fields['password'], $user->password_hash));
        self::assertTrue($user->canAccessBorrowing());
        self::assertFalse($user->canManageEquipment());
        $invitation = DB::table('registration_invitations')->where('email', strtolower($email))->first();
        self::assertSame((int) $user->id, (int) $invitation->user_id);
        self::assertNotNull($invitation->used_at);

        foreach ([$fields['login'], $email, strtoupper($email)] as $identifier) {
            $this->post('/login', ['login' => $identifier, 'password' => $fields['password']])
                ->assertRedirect('/muon-thiet-bi');
            $this->assertAuthenticatedAs($user);
            $this->get('/register')->assertRedirect('/muon-thiet-bi');
            $this->get('/muon-thiet-bi')->assertOk()->assertDontSee('/inventory-sessions');
            $this->get('/equipment')->assertForbidden();
            $this->get('/inventory-sessions')->assertForbidden();
            $this->post('/logout')->assertRedirect('/login');
        }

        $this->from('/register')
            ->post('/register', $this->fields($email, 'nguoi.khac'))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['email' => self::ALREADY_USED]);
        self::assertSame($usersBefore + 1, DB::table('users')->count());
        self::assertSame(1, User::where('email', strtolower($email))->count());
    }

    public function test_gmail_outside_list_and_invalid_form_create_no_account(): void
    {
        Mail::fake();
        $this->invite('DHSV90000003@gmail.com', 'DHSV90000003');
        $usersBefore = DB::table('users')->count();

        $this->from('/register')
            ->post('/register', [])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['full_name', 'login', 'email', 'password', 'password_confirmation'])
            ->assertSessionDoesntHaveErrors(['activation_code'])
            ->assertSessionMissing('otp_flow');

        $response = $this->from('/register')->post('/register', $this->fields('DHSV90000099@gmail.com', 'sv.ngoai.danh.sach'));
        $response->assertRedirect('/register')
            ->assertSessionHasErrors(['email' => self::NOT_INVITED])
            ->assertSessionMissing('otp_flow');
        self::assertSame('sv.ngoai.danh.sach', session()->getOldInput('login'));
        $this->followRedirects($response)
            ->assertSee('sv.ngoai.danh.sach')
            ->assertSee(self::NOT_INVITED)
            ->assertDontSee('mat-khau-dung-cho-test');

        Mail::assertNothingSent();
        self::assertSame($usersBefore, DB::table('users')->count());
        self::assertNull(DB::table('registration_invitations')->where('email', 'dhsv90000003@gmail.com')->value('user_id'));
    }

    public function test_password_needs_at_least_six_characters(): void
    {
        $this->invite('dhsv90000077@gmail.com', 'DHSV90000077');
        $fields = $this->fields('dhsv90000077@gmail.com', 'sv.mk.ngan');

        $this->from('/register')->post('/register', ['password' => '12345', 'password_confirmation' => '12345'] + $fields)
            ->assertSessionHasErrors('password');
        $this->flushSession();
        $this->from('/register')->post('/register', ['password' => '123456', 'password_confirmation' => '123456'] + $fields)
            ->assertSessionHasNoErrors();
    }

    public function test_concurrent_registration_of_same_gmail_creates_single_account(): void
    {
        Mail::fake();
        config(['database.connections.mysql_race' => config('database.connections.mysql')]);
        $email = 'dhsv90000005@gmail.com';
        $raceLogin = 'race.sv90000005';
        $this->raceCleanup[] = [$email, $raceLogin];
        $race = DB::connection('mysql_race');
        $race->table('roles')->insertOrIgnore(['code' => 'borrower', 'name' => 'Người mượn']);
        $race->table('registration_invitations')->insert([
            'school_code' => 'DHSV90000005',
            'email' => $email,
            'account_type' => 'student',
        ]);

        $this->from('/register')
            ->post('/register', $this->fields($email, 'race.sv.thu.hai'))
            ->assertRedirect('/register')
            ->assertSessionHasNoErrors();

        self::assertFalse($race->table('users')->where('email', $email)->exists());
        $sent = Mail::sent(OtpCodeMail::class, fn (OtpCodeMail $mail): bool => $mail->hasTo($email));
        self::assertNotEmpty($sent);
        $code = $sent->last()->code;

        $fired = false;
        DB::listen(function (QueryExecuted $query) use (&$fired, $race, $email, $raceLogin): void {
            if ($fired || !str_contains(strtolower($query->sql), 'update `email_otps` set `verified_at`')) {
                return;
            }
            $fired = true;
            $race->transaction(function () use ($race, $email, $raceLogin) {
                $invitation = $race->table('registration_invitations')->where('email', $email)->lockForUpdate()->first();
                $userId = $race->table('users')->insertGetId([
                    'role_id' => $race->table('roles')->where('code', 'borrower')->value('id'),
                    'login' => $raceLogin,
                    'email' => $email,
                    'full_name' => 'Yêu cầu đến trước',
                    'password_hash' => Hash::make('mat-khau-dung-cho-test'),
                    'is_active' => true,
                ]);
                $race->table('registration_invitations')->where('id', $invitation->id)->update(['user_id' => $userId, 'used_at' => now()]);
            });
        });

        $this->from('/register')
            ->post('/otp/register/ma', ['code' => $code])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['email' => self::ALREADY_USED]);
        self::assertTrue($fired);
        self::assertSame(1, $race->table('users')->where('email', $email)->count());
        self::assertFalse($race->table('users')->where('login', 'race.sv.thu.hai')->exists());
    }

    public function test_issue_command_imports_list_without_codes_and_keeps_used_slots(): void
    {
        $list = $this->tempPath('danh-sach.csv');
        $rows = ["nhom,ma,email"];
        for ($i = 1; $i <= 10; $i++) {
            $rows[] = sprintf('sv,DHSV9100%04d,DHSV9100%04d@gmail.com', $i, $i);
        }
        for ($i = 1; $i <= 5; $i++) {
            $rows[] = sprintf('gv,DHGV910%04d,giangvien%d.thu@gmail.com', $i, $i);
        }
        file_put_contents($list, "\xEF\xBB\xBF".implode("\n", $rows)."\n");

        $before = DB::table('registration_invitations')->count();
        self::assertSame(1, Artisan::call('registration:issue', ['file' => $list, '--sv' => 11, '--gv' => 5]));
        self::assertSame($before, DB::table('registration_invitations')->count());

        self::assertSame(0, Artisan::call('registration:issue', ['file' => $list, '--sv' => 10, '--gv' => 5]));
        self::assertSame($before + 15, DB::table('registration_invitations')->count());
        self::assertSame(10, DB::table('registration_invitations')->where('school_code', 'like', 'DHSV9100%')->where('account_type', 'student')->whereNull('activation_hash')->count());
        self::assertSame(5, DB::table('registration_invitations')->where('school_code', 'like', 'DHGV910%')->where('account_type', 'lecturer')->whereNull('activation_hash')->count());

        $this->registerAndVerify($this->fields('giangvien1.thu@gmail.com', 'gv.tu.lenh'))->assertRedirect('/login')->assertSessionHasNoErrors();
        $used = DB::table('registration_invitations')->where('school_code', 'DHGV9100001')->first();
        self::assertNotNull($used->user_id);

        self::assertSame(0, Artisan::call('registration:issue', ['file' => $list, '--sv' => 10, '--gv' => 5]));
        self::assertSame($before + 15, DB::table('registration_invitations')->count());
        self::assertEquals($used, DB::table('registration_invitations')->where('school_code', 'DHGV9100001')->first());
    }

    public function test_issue_command_rejects_duplicates_bad_rows_and_existing_accounts(): void
    {
        DB::table('roles')->insertOrIgnore(['code' => 'borrower', 'name' => 'Người mượn']);
        DB::table('users')->insert([
            'role_id' => DB::table('roles')->where('code', 'borrower')->value('id'),
            'login' => 'da.co.tai.khoan',
            'email' => 'dhsv92000003@gmail.com',
            'full_name' => 'Tài khoản cũ',
            'password_hash' => Hash::make('mat-khau-dung-cho-test'),
            'is_active' => true,
        ]);
        $this->invite('khac@gmail.com', 'DHSV92000004');

        $before = DB::table('registration_invitations')->count();
        $cases = [
            "sv,DHSV92000001,a1@gmail.com\nsv,DHSV92000001,a2@gmail.com",
            "sv,DHSV92000001,a1@gmail.com\nsv,DHSV92000002,A1@gmail.com",
            "sv,DHSV92000003,dhsv92000003@gmail.com",
            "sv,DHSV92000004,moi@gmail.com",
            "gv,DHSV92000005,gv@gmail.com",
            "xx,DHSV92000006,x@gmail.com",
            "sv,DHSV92000007,khong-phai-email",
        ];
        foreach ($cases as $index => $content) {
            $list = $this->tempPath("loi-{$index}.csv");
            file_put_contents($list, "nhom,ma,email\n".$content."\n");
            self::assertSame(1, Artisan::call('registration:issue', ['file' => $list]));
        }
        self::assertSame($before, DB::table('registration_invitations')->count());
    }

    public function test_locked_account_is_blocked_and_legacy_accounts_work(): void
    {
        $this->invite('DHSV90000007@gmail.com', 'DHSV90000007');
        $borrowerFields = $this->fields('DHSV90000007@gmail.com', 'sv90000007');
        $this->registerAndVerify($borrowerFields)->assertRedirect('/login');
        User::where('login', $borrowerFields['login'])->update(['is_active' => false]);

        foreach ([$borrowerFields['login'], $borrowerFields['email']] as $identifier) {
            $this->from('/login')
                ->post('/login', ['login' => $identifier, 'password' => $borrowerFields['password']])
                ->assertRedirect('/login')
                ->assertSessionHasErrors(['login']);
            $this->assertGuest();
        }

        DB::table('roles')->insertOrIgnore(['code' => 'staff', 'name' => 'Người phụ trách']);
        $staffRoleId = DB::table('roles')->where('code', 'staff')->value('id');

        DB::table('users')->insert([
            'role_id' => $staffRoleId,
            'login' => 'staff.legacy',
            'email' => null,
            'full_name' => 'Nhân viên không email',
            'password_hash' => Hash::make('mat-khau-dung-cho-test'),
            'is_active' => true,
        ]);
        $legacyStaff = User::where('login', 'staff.legacy')->firstOrFail();
        $this->post('/login', ['login' => 'staff.legacy', 'password' => 'mat-khau-dung-cho-test'])
            ->assertRedirect('/dashboard');
        $this->actingAs($legacyStaff)->get('/register')->assertRedirect('/dashboard');
        $this->get('/')->assertRedirect('/dashboard');
        $this->post('/logout')->assertRedirect('/login');

        $emailShapedLogin = 'dhgvold@example.com';
        DB::table('users')->insert([
            'role_id' => $staffRoleId,
            'login' => $emailShapedLogin,
            'email' => null,
            'full_name' => 'Nhân viên cũ',
            'password_hash' => Hash::make('mat-khau-dung-cho-test'),
            'is_active' => true,
        ]);
        $this->invite($emailShapedLogin, 'DHGV9000008', 'lecturer');
        $this->from('/register')
            ->post('/register', $this->fields($emailShapedLogin, 'other.login'))
            ->assertSessionHasErrors(['email' => self::ALREADY_USED]);
        $this->assertDatabaseMissing('users', ['login' => 'other.login']);
        $this->post('/login', ['login' => $emailShapedLogin, 'password' => 'mat-khau-dung-cho-test'])
            ->assertRedirect('/dashboard');
    }

    public function test_staff_revokes_account_without_history_and_owner_registers_again(): void
    {
        $this->staff();
        $email = 'dhsv93000001@gmail.com';
        $this->invite($email, 'DHSV93000001');
        $intruder = $this->fields($email, 'nguoi.dang.ky.nham');
        $this->registerAndVerify($intruder)->assertRedirect('/login');
        $intruderId = (int) User::where('login', 'nguoi.dang.ky.nham')->value('id');
        $this->post('/login', ['login' => $intruder['login'], 'password' => $intruder['password']])->assertRedirect('/muon-thiet-bi');

        self::assertSame(1, Artisan::call('registration:revoke', ['email' => $email, '--staff' => 'staff.thuhoi', '--no-interaction' => true]));
        self::assertTrue(User::whereKey($intruderId)->exists());

        self::assertSame(0, Artisan::call('registration:revoke', ['email' => strtoupper($email), '--staff' => 'staff.thuhoi', '--yes' => true]));
        self::assertFalse(User::whereKey($intruderId)->exists());
        $invitation = DB::table('registration_invitations')->where('email', $email)->first();
        self::assertNull($invitation->user_id);
        self::assertNull($invitation->used_at);
        $log = DB::table('activity_logs')->where('subject_type', 'user')->where('subject_id', $intruderId)->first();
        self::assertSame('registration_delete', $log->action);
        self::assertSame((int) User::where('login', 'staff.thuhoi')->value('id'), (int) $log->actor_id);
        self::assertNotNull($log->happened_at);

        Auth::forgetGuards();
        $this->get('/muon-thiet-bi')->assertRedirect('/login');
        $this->assertGuest();

        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addSeconds(61));
        $this->registerAndVerify($this->fields($email, 'chu.gmail.that'))->assertRedirect('/login')->assertSessionHasNoErrors();
        self::assertSame((int) User::where('login', 'chu.gmail.that')->value('id'), (int) DB::table('registration_invitations')->where('email', $email)->value('user_id'));
        self::assertSame(1, Artisan::call('registration:revoke', ['email' => 'chua-cap@gmail.com', '--staff' => 'staff.thuhoi', '--yes' => true]));
    }

    public function test_staff_locks_account_with_history_keeps_requests_and_borrower_cannot_revoke(): void
    {
        $this->staff();
        $email = 'dhsv93000002@gmail.com';
        $this->invite($email, 'DHSV93000002');
        $intruder = $this->fields($email, 'nguoi.co.phieu');
        $this->registerAndVerify($intruder)->assertRedirect('/login');
        $intruderId = (int) User::where('login', 'nguoi.co.phieu')->value('id');
        $requestId = DB::table('borrow_requests')->insertGetId([
            'borrower_id' => $intruderId,
            'pickup_at' => now()->addDay(),
            'due_at' => now()->addDays(2),
            'purpose' => 'practice',
            'purpose_confirmed_at' => now(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
        $this->post('/login', ['login' => $intruder['login'], 'password' => $intruder['password']])->assertRedirect('/muon-thiet-bi');

        self::assertSame(1, Artisan::call('registration:revoke', ['email' => $email, '--staff' => 'nguoi.co.phieu', '--yes' => true]));
        self::assertSame(1, Artisan::call('registration:revoke', ['email' => $email, '--yes' => true]));
        self::assertSame($intruderId, (int) DB::table('registration_invitations')->where('email', $email)->value('user_id'));

        self::assertSame(0, Artisan::call('registration:revoke', ['email' => $email, '--staff' => 'staff.thuhoi', '--yes' => true]));
        self::assertStringContainsString('1 phiếu chưa kết thúc', Artisan::output());
        $old = User::findOrFail($intruderId);
        self::assertFalse((bool) $old->is_active);
        self::assertNull($old->email);
        self::assertSame($intruderId, (int) DB::table('borrow_requests')->where('id', $requestId)->value('borrower_id'));
        self::assertNull(DB::table('registration_invitations')->where('email', $email)->value('user_id'));
        $log = DB::table('activity_logs')->where('subject_type', 'user')->where('subject_id', $intruderId)->first();
        self::assertSame('registration_lock', $log->action);
        self::assertSame(1, json_decode($log->details_json, true)['open_borrowings']);

        Auth::forgetGuards();
        $this->get('/muon-thiet-bi')->assertRedirect('/login');
        $this->assertGuest();
        $this->from('/login')->post('/login', ['login' => $intruder['login'], 'password' => $intruder['password']])->assertSessionHasErrors(['login']);

        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addSeconds(61));
        $owner = $this->fields($email, 'chu.gmail.co.phieu');
        $this->registerAndVerify($owner)->assertRedirect('/login')->assertSessionHasNoErrors();
        $ownerId = (int) User::where('login', 'chu.gmail.co.phieu')->value('id');
        self::assertNotSame($intruderId, $ownerId);
        self::assertSame($ownerId, (int) DB::table('registration_invitations')->where('email', $email)->value('user_id'));
        self::assertSame(0, DB::table('borrow_requests')->where('borrower_id', $ownerId)->count());
        $this->post('/login', ['login' => $email, 'password' => $owner['password']])->assertRedirect('/muon-thiet-bi');
        $this->assertAuthenticatedAs(User::findOrFail($ownerId));
    }

    public function test_registration_defers_account_creation_until_otp_verified_and_hashes_password(): void
    {
        Mail::fake();
        $email = 'dhsv94000001@gmail.com';
        $this->invite($email, 'DHSV94000001');
        $fields = $this->fields($email, 'sv94000001');

        $this->from('/register')
            ->post('/register', $fields)
            ->assertRedirect('/register')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('users', ['email' => $email]);
        $pending = session('registration.pending');
        self::assertIsArray($pending);
        self::assertArrayNotHasKey('password', $pending);
        self::assertTrue(Hash::check($fields['password'], $pending['password_hash']));
        self::assertSame('register', session('otp_flow.purpose'));
        self::assertSame('code', session('otp_flow.step'));

        $this->get('/register')
            ->assertOk()
            ->assertSee('id="otp-dialog"', false)
            ->assertSee('Đã gửi tới', false)
            ->assertSee('d****@gmail.com')
            ->assertSee('aria-label="Mã xác nhận"', false)
            ->assertDontSee('equipment-modal-close', false)
            ->assertDontSee('có hiệu lực')
            ->assertDontSee('>Mã OTP<', false);

        $sent = Mail::sent(OtpCodeMail::class, fn (OtpCodeMail $mail): bool => $mail->hasTo($email));
        self::assertCount(1, $sent);

        $this->from('/register')
            ->post('/otp/register/ma', ['code' => $sent->first()->code])
            ->assertRedirect('/login')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => $email, 'login' => 'sv94000001']);
    }

    public function test_canceling_otp_dialog_allows_restarting_registration_cleanly(): void
    {
        Mail::fake();
        $email = 'dhsv94000002@gmail.com';
        $this->invite($email, 'DHSV94000002');
        $fields = $this->fields($email, 'sv94000002');

        $this->from('/register')->post('/register', $fields)->assertRedirect('/register');
        $this->post('/otp/register/huy')
            ->assertRedirect('/register')
            ->assertSessionMissing('otp_flow')
            ->assertSessionMissing('registration.pending');

        $this->assertDatabaseMissing('users', ['email' => $email]);

        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addSeconds(61));
        $this->registerAndVerify($fields)->assertRedirect('/login')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => $email, 'login' => 'sv94000002']);
    }

    public function test_registration_creates_account_immediately_when_otp_not_required(): void
    {
        Mail::fake();
        config(['otp.required' => false]);
        $email = 'dhsv94000003@gmail.com';
        $this->invite($email, 'DHSV94000003');
        $fields = $this->fields($email, 'sv94000003');

        $this->from('/register')
            ->post('/register', $fields)
            ->assertRedirect('/login')
            ->assertSessionHasNoErrors();

        Mail::assertNothingSent();
        $this->assertDatabaseHas('users', ['email' => $email, 'login' => 'sv94000003']);
        $this->get('/register')->assertOk()->assertDontSee('otp-dialog.js', false);
    }
}
