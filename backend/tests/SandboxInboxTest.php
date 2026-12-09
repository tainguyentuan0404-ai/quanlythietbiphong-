<?php

namespace Tests;

use App\Models\User;
use App\Support\Otp\OtpMailer;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class SandboxInboxTest extends TestCase
{
    private bool $transactionStarted = false;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->transactionStarted = true;
        config(['otp.required' => true, 'otp.sandbox_enabled' => true, 'otp.sandbox_pattern' => '/^dh(sv|gv)\d+@gmail\.com$/']);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        if ($this->transactionStarted) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function user(string $role, string $login): User
    {
        DB::table('roles')->insertOrIgnore(['code' => $role, 'name' => $role === 'staff' ? 'Người phụ trách' : 'Người mượn']);
        $id = DB::table('users')->insertGetId([
            'role_id' => DB::table('roles')->where('code', $role)->value('id'),
            'login' => $login,
            'full_name' => 'Người dùng hộp thư',
            'password_hash' => Hash::make('mat-khau-dung-cho-test'),
            'is_active' => true,
        ]);

        return User::findOrFail($id);
    }

    public function test_staff_sees_sandbox_codes_and_borrower_is_forbidden(): void
    {
        OtpMailer::send('dhsv96000001@gmail.com', '482915', 'register');
        OtpMailer::send('that.nguoidung@gmail.com', '771204', 'password_reset');

        $this->actingAs($this->user('borrower', 'sv.hopthu'))->get('/hop-thu-thu-nghiem')->assertForbidden();

        $staff = $this->user('staff', 'staff.hopthu');
        $this->actingAs($staff)->get('/hop-thu-thu-nghiem')->assertOk()
            ->assertSee('Hộp thư thử nghiệm')
            ->assertSee('dhsv96000001@gmail.com')
            ->assertSee('482915')
            ->assertSee('Đăng ký')
            ->assertDontSee('that.nguoidung@gmail.com')
            ->assertDontSee('771204');
        $this->get('/dashboard')->assertSee(route('sandbox.inbox'), false);
    }

    public function test_inbox_is_not_found_when_sandbox_disabled(): void
    {
        config(['otp.sandbox_enabled' => false]);
        $staff = $this->user('staff', 'staff.hopthu.tat');

        $this->actingAs($staff)->get('/hop-thu-thu-nghiem')->assertNotFound();
        $this->get('/dashboard')->assertDontSee('Hộp thư thử nghiệm');
    }
}
