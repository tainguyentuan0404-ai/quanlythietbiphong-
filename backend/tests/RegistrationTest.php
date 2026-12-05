<?php

namespace Tests;

use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;

class RegistrationTest extends TestCase
{
    private const CODE = 'ABCD-EFGH-JK23';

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

    private function invite(string $email, string $schoolCode, string $type = 'student'): void
    {
        DB::table('registration_invitations')->insert([
            'school_code' => $schoolCode,
            'email' => strtolower($email),
            'account_type' => $type,
            'activation_hash' => Hash::make(str_replace('-', '', self::CODE)),
        ]);
    }

    private function fields(string $email, string $login = 'kiemthu.dangky', string $code = self::CODE): array
    {
        return [
            'full_name' => 'Người dùng thử',
            'login' => $login,
            'email' => $email,
            'activation_code' => $code,
            'password' => 'mat-khau-dung-cho-test',
            'password_confirmation' => 'mat-khau-dung-cho-test',
        ];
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
            'gmail sinh vien' => ['sinhvien.thu@gmail.com', 'DHSV90000001', 'student', 'abcd efgh jk23'],
            'gmail giang vien' => ['giangvien.thu@gmail.com', 'DHGV9000001', 'lecturer', self::CODE],
            'dia chi sinh theo mau' => ['DHSV90000002@gmail.com', 'DHSV90000002', 'student', 'ABCDEFGHJK23'],
        ];
    }

    #[DataProvider('invitationExamples')]
    public function test_invited_email_registers_once_and_logs_in_with_either_identifier(string $email, string $schoolCode, string $type, string $typedCode): void
    {
        $this->invite($email, $schoolCode, $type);
        $this->get('/login')
            ->assertOk()
            ->assertSee(route('register'), false)
            ->assertSee('Tên đăng nhập hoặc email');
        $this->get('/register')
            ->assertOk()
            ->assertSee('Email đã đăng ký với trường')
            ->assertSee('Mã kích hoạt do trường cấp')
            ->assertSee('Nhập lại mật khẩu')
            ->assertSee('data-password-toggle', false);

        $usersBefore = DB::table('users')->count();
        $fields = $this->fields($email, 'kiemthu.dangky', $typedCode);
        $this->post('/register', $fields + ['role_id' => 1, 'role' => 'staff', 'is_active' => 0])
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
            ->post('/register', $this->fields($email, 'nguoi.khac', $typedCode))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['activation_code']);
        self::assertSame($usersBefore + 1, DB::table('users')->count());
        self::assertSame(1, User::where('email', strtolower($email))->count());
    }

    public function test_uninvited_email_wrong_code_and_missing_code_create_no_account(): void
    {
        $this->invite('DHSV90000003@gmail.com', 'DHSV90000003');
        $usersBefore = DB::table('users')->count();

        $this->from('/register')
            ->post('/register', [])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['full_name', 'login', 'email', 'activation_code', 'password', 'password_confirmation']);

        $response = $this->from('/register')->post('/register', $this->fields('DHSV90000099@gmail.com', 'sv.ngoai.danh.sach'));
        $response->assertRedirect('/register')->assertSessionHasErrors(['activation_code']);
        $outside = session('errors')->first('activation_code');

        $wrong = $this->fields('DHSV90000003@gmail.com', 'sv.sai.ma', 'ZZZZ-ZZZZ-ZZ22');
        $response = $this->from('/register')->post('/register', $wrong);
        $response->assertRedirect('/register')->assertSessionHasErrors(['activation_code']);
        self::assertSame($outside, session('errors')->first('activation_code'));
        self::assertNull(session()->getOldInput('activation_code'));
        self::assertSame('sv.sai.ma', session()->getOldInput('login'));
        $this->followRedirects($response)
            ->assertSee('sv.sai.ma')
            ->assertDontSee('ZZZZ-ZZZZ-ZZ22')
            ->assertDontSee('mat-khau-dung-cho-test');

        $this->from('/register')
            ->post('/register', array_replace($this->fields('DHSV90000003@gmail.com', 'sv.thieu.ma'), ['activation_code' => '']))
            ->assertSessionHasErrors(['activation_code']);

        self::assertSame($usersBefore, DB::table('users')->count());
        self::assertNull(DB::table('registration_invitations')->where('email', 'dhsv90000003@gmail.com')->value('user_id'));

        $this->from('/register')
            ->post('/register', $this->fields('dhsv90000003@GMAIL.com', 'sv.dung.ma'))
            ->assertRedirect('/login')
            ->assertSessionHasNoErrors();
        self::assertSame($usersBefore + 1, DB::table('users')->count());
    }

    public function test_repeated_wrong_codes_are_rate_limited(): void
    {
        $this->invite('DHSV90000004@gmail.com', 'DHSV90000004');
        RateLimiter::clear('registration-invitation:'.sha1('dhsv90000004@gmail.com'));

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from('/register')
                ->post('/register', $this->fields('DHSV90000004@gmail.com', 'sv.gioi.han', 'ZZZZ-ZZZZ-ZZ2'.$attempt))
                ->assertSessionHasErrors(['activation_code']);
        }
        $this->from('/register')
            ->post('/register', $this->fields('DHSV90000004@gmail.com', 'sv.gioi.han'))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['activation_code']);
        self::assertStringContainsString('quá nhiều lần', session('errors')->first('activation_code'));
        $this->assertDatabaseMissing('users', ['login' => 'sv.gioi.han']);
        RateLimiter::clear('registration-invitation:'.sha1('dhsv90000004@gmail.com'));
    }

    public function test_concurrent_activation_of_same_invitation_creates_single_account(): void
    {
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
            'activation_hash' => Hash::make(str_replace('-', '', self::CODE)),
        ]);

        $fired = false;
        DB::listen(function (QueryExecuted $query) use (&$fired, $race, $email, $raceLogin): void {
            if ($fired || !str_contains(strtolower($query->sql), 'from `users` where `login`')) {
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
            ->post('/register', $this->fields($email, 'race.sv.thu.hai'))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['activation_code']);
        self::assertTrue($fired);
        self::assertSame(1, $race->table('users')->where('email', $email)->count());
        self::assertFalse($race->table('users')->where('login', 'race.sv.thu.hai')->exists());
    }

    public function test_issue_command_validates_list_writes_codes_and_is_idempotent(): void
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
        self::assertSame(1, Artisan::call('registration:issue', ['file' => $list, '--sv' => 10, '--gv' => 5]));
        self::assertSame($before, DB::table('registration_invitations')->count());

        $out = $this->tempPath('ma.csv');
        self::assertSame(0, Artisan::call('registration:issue', ['file' => $list, '--out' => $out, '--sv' => 10, '--gv' => 5]));
        self::assertSame($before + 15, DB::table('registration_invitations')->count());
        self::assertSame(10, DB::table('registration_invitations')->where('school_code', 'like', 'DHSV9100%')->where('account_type', 'student')->count());
        self::assertSame(5, DB::table('registration_invitations')->where('school_code', 'like', 'DHGV910%')->where('account_type', 'lecturer')->count());

        $issued = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), array_slice(file($out, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1));
        self::assertCount(15, $issued);
        foreach ($issued as [$group, $code, $email, $plain]) {
            self::assertMatchesRegularExpression('/\A[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}\z/', $plain);
            $hash = DB::table('registration_invitations')->where('school_code', $code)->value('activation_hash');
            self::assertTrue(Hash::check(str_replace('-', '', $plain), $hash));
            self::assertStringNotContainsString($plain, $hash);
        }
        $hashes = DB::table('registration_invitations')->where('school_code', 'like', 'DHSV9100%')->orderBy('id')->pluck('activation_hash')->all();

        $again = $this->tempPath('ma-lan-hai.csv');
        self::assertSame(0, Artisan::call('registration:issue', ['file' => $list, '--out' => $again, '--sv' => 10, '--gv' => 5]));
        self::assertFileDoesNotExist($again);
        self::assertSame($before + 15, DB::table('registration_invitations')->count());
        self::assertSame($hashes, DB::table('registration_invitations')->where('school_code', 'like', 'DHSV9100%')->orderBy('id')->pluck('activation_hash')->all());

        [$group, $code, $email, $plain] = $issued[0];
        $this->post('/register', $this->fields($email, 'sv.tu.lenh', $plain))->assertRedirect('/login')->assertSessionHasNoErrors();
        self::assertNotNull(DB::table('registration_invitations')->where('school_code', $code)->value('user_id'));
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
            $out = $this->tempPath("ma-loi-{$index}.csv");
            self::assertSame(1, Artisan::call('registration:issue', ['file' => $list, '--out' => $out]));
            self::assertFileDoesNotExist($out);
        }
        self::assertSame($before, DB::table('registration_invitations')->count());

        $existingOut = $this->tempPath('da-co.csv');
        file_put_contents($existingOut, 'giu nguyen');
        $list = $this->tempPath('hop-le.csv');
        file_put_contents($list, "nhom,ma,email\nsv,DHSV92000008,hople@gmail.com\n");
        self::assertSame(1, Artisan::call('registration:issue', ['file' => $list, '--out' => $existingOut]));
        self::assertSame('giu nguyen', file_get_contents($existingOut));
        self::assertSame($before, DB::table('registration_invitations')->count());
    }

    public function test_locked_account_is_blocked_and_legacy_accounts_work(): void
    {
        $this->invite('DHSV90000007@gmail.com', 'DHSV90000007');
        $borrowerFields = $this->fields('DHSV90000007@gmail.com', 'sv90000007');
        $this->post('/register', $borrowerFields)->assertRedirect('/login');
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
            ->assertSessionHasErrors(['activation_code']);
        $this->assertDatabaseMissing('users', ['login' => 'other.login']);
        $this->post('/login', ['login' => $emailShapedLogin, 'password' => 'mat-khau-dung-cho-test'])
            ->assertRedirect('/dashboard');
    }
}
