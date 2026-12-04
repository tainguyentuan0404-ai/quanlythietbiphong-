<?php

namespace Tests;

use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;

class RegistrationTest extends TestCase
{
    private bool $transactionStarted = false;
    private ?string $raceCleanupLogin = null;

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
        if ($this->raceCleanupLogin !== null) {
            DB::connection('mysql_race')->table('users')->where('login', $this->raceCleanupLogin)->delete();
            DB::purge('mysql_race');
            $this->raceCleanupLogin = null;
        }
        parent::tearDown();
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

    public static function emailExamples(): array
    {
        return [['DHSV52200844@gmail.com'], ['DHGVGV001@example.edu.vn']];
    }

    #[DataProvider('emailExamples')]
    public function test_public_registration_and_login_using_either_identifier(string $email): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee(route('register'), false)
            ->assertSee('Tên đăng nhập hoặc email');
        $this->get('/register')
            ->assertOk()
            ->assertSee('Tạo tài khoản')
            ->assertSee('Nhập lại mật khẩu')
            ->assertSee('data-password-toggle', false);

        $fields = $this->fields($email);
        $this->post('/register', $fields + ['role_id' => 1, 'role' => 'staff', 'is_active' => 0])
            ->assertRedirect('/login')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $user = User::where('email', strtolower($email))->firstOrFail();
        self::assertSame($fields['full_name'], $user->full_name);
        self::assertTrue((bool) $user->is_active);
        self::assertTrue(Hash::check($fields['password'], $user->password_hash));
        self::assertTrue($user->canAccessBorrowing());
        self::assertFalse($user->canManageEquipment());

        foreach ([$fields['login'], $email, strtoupper($email)] as $identifier) {
            $this->post('/login', ['login' => $identifier, 'password' => $fields['password']])
                ->assertRedirect('/equipment');
            $this->assertAuthenticatedAs($user);
            $this->get('/register')->assertRedirect('/equipment');
            $this->get('/')->assertRedirect('/equipment');
            $this->get('/equipment')
                ->assertOk()
                ->assertDontSee('Thêm loại thiết bị')
                ->assertDontSee('/inventory-sessions');
            $this->get('/equipment/create')->assertForbidden();
            $this->get('/inventory-sessions')->assertForbidden();
            $this->post('/logout')->assertRedirect('/login');
        }
    }

    public function test_validation_preserves_old_non_password_inputs_and_blocks_duplicates(): void
    {
        $this->from('/register')
            ->post('/register', [])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['full_name', 'login', 'email', 'password', 'password_confirmation']);

        $data = $this->fields('DHSV52200844@gmail.com', 'sv52200844');
        foreach (['sv52200844@gmail.com', 'DHSV@gmail.com', 'DHSV52200844@gmail'] as $badEmail) {
            $invalid = array_replace($data, [
                'email' => $badEmail,
                'password' => 'ngan',
                'password_confirmation' => 'khac',
            ]);
            $response = $this->from('/register')->post('/register', $invalid);
            $response->assertRedirect('/register')->assertSessionHasErrors(['email', 'password']);
            $this->followRedirects($response)
                ->assertSee($data['full_name'])
                ->assertSee($data['login'])
                ->assertSee(strtolower($badEmail))
                ->assertDontSee('value="ngan"', false)
                ->assertDontSee('value="khac"', false);
        }
        $this->assertDatabaseMissing('users', ['login' => $data['login']]);

        $this->from('/register')->post('/register', $data)->assertSessionHasNoErrors();
        $this->from('/register')->post('/register', $data)->assertSessionHasErrors(['email', 'login']);

        $caseVariant = array_replace($data, [
            'login' => 'SV52200844',
            'email' => 'dhsv52200844@GMAIL.COM',
        ]);
        $this->from('/register')->post('/register', $caseVariant)->assertSessionHasErrors(['login', 'email']);
        self::assertSame(1, User::where('email', 'dhsv52200844@gmail.com')->count());
    }

    public function test_concurrent_unique_collision_returns_validation_error_with_single_row(): void
    {
        config(['database.connections.mysql_race' => config('database.connections.mysql')]);
        $raceLogin = 'race.sv52200999';
        $raceEmail = 'dhsv52200999@gmail.com';
        $fired = false;

        $this->raceCleanupLogin = $raceLogin;
        DB::connection('mysql_race')->table('roles')->insertOrIgnore(['code' => 'borrower', 'name' => 'Người mượn']);
        $borrowerRoleId = DB::connection('mysql_race')->table('roles')->where('code', 'borrower')->value('id');
        DB::listen(function (QueryExecuted $query) use (&$fired, $raceLogin, $raceEmail, $borrowerRoleId): void {
            if ($fired || !str_contains(strtolower($query->sql), 'insert ignore into') || !str_contains(strtolower($query->sql), 'roles')) {
                return;
            }
            $fired = true;
            DB::connection('mysql_race')->table('users')->insert([
                'role_id' => $borrowerRoleId,
                'login' => $raceLogin,
                'email' => $raceEmail,
                'full_name' => 'Tài khoản đến trước',
                'password_hash' => Hash::make('mat-khau-dung-cho-test'),
                'is_active' => true,
            ]);
        });

        $payload = $this->fields('DHSV52200999@gmail.com', $raceLogin);
        $response = $this->from('/register')->post('/register', $payload);
        $response->assertRedirect('/register');
        $response->assertSessionHasErrors();
        self::assertTrue($fired);
        self::assertSame(1, DB::connection('mysql_race')->table('users')->where('login', $raceLogin)->count());
    }

    public function test_locked_account_is_blocked_and_legacy_accounts_work(): void
    {
        $borrowerFields = $this->fields('DHSV52200777@gmail.com', 'sv52200777');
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
            ->assertRedirect('/equipment');
        $this->actingAs($legacyStaff)->get('/register')->assertRedirect('/equipment');
        $this->get('/')->assertRedirect('/equipment');
        $this->post('/logout')->assertRedirect('/login');

        $emailShapedLogin = 'DHGVold@example.com';
        DB::table('users')->insert([
            'role_id' => $staffRoleId,
            'login' => $emailShapedLogin,
            'email' => null,
            'full_name' => 'Nhân viên cũ',
            'password_hash' => Hash::make('mat-khau-dung-cho-test'),
            'is_active' => true,
        ]);
        $this->from('/register')
            ->post('/register', $this->fields($emailShapedLogin, 'other.login'))
            ->assertSessionHasErrors(['email']);
        $this->post('/login', ['login' => $emailShapedLogin, 'password' => 'mat-khau-dung-cho-test'])
            ->assertRedirect('/equipment');
    }
}
