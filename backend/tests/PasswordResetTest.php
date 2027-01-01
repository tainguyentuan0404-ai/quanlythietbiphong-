<?php

namespace Tests;

use App\Mail\OtpCodeMail;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class PasswordResetTest extends TestCase
{
    private const PASSWORD = 'mat-khau-dung-cho-test';

    private const NEW_PASSWORD = 'mat-khau-moi-quen-123';

    private bool $transactionStarted = false;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->transactionStarted = true;
        config(['otp.required' => true, 'otp.sandbox_enabled' => false]);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        if ($this->transactionStarted) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function user(string $login, ?string $email, bool $active = true): int
    {
        DB::table('roles')->insertOrIgnore(['code' => 'borrower', 'name' => 'Người mượn']);

        return DB::table('users')->insertGetId([
            'role_id' => DB::table('roles')->where('code', 'borrower')->value('id'),
            'login' => $login,
            'email' => $email,
            'full_name' => 'Người quên mật khẩu',
            'password_hash' => Hash::make(self::PASSWORD),
            'is_active' => $active,
        ]);
    }

    private function sendCode(string $email): string
    {
        $this->post('/otp/forgot/mo')->assertRedirect('/login');
        $this->post('/otp/forgot/gui', ['email' => $email])->assertRedirect('/login')->assertSessionHasNoErrors();
        $sent = Mail::sent(OtpCodeMail::class, fn (OtpCodeMail $mail): bool => $mail->hasTo($email));
        self::assertNotEmpty($sent);

        return $sent->last()->code;
    }

    public function test_full_flow_resets_password_and_allows_login(): void
    {
        $id = $this->user('sv.quenmk', 'dhsv95000001@gmail.com');
        $this->get('/login')->assertOk()->assertSee('Quên mật khẩu?');

        $code = $this->sendCode('dhsv95000001@gmail.com');
        $this->get('/login')->assertSee('Nhập mã xác nhận')->assertSee('d****@gmail.com');

        $this->post('/otp/forgot/ma', ['code' => $code])->assertRedirect('/login');
        self::assertSame('password', session('otp_flow.step'));
        $this->get('/login')->assertSee('Đặt mật khẩu mới');

        $this->post('/quen-mat-khau/dat-lai', ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Đã đặt lại mật khẩu.');
        self::assertNull(session('otp_flow'));
        self::assertTrue(Hash::check(self::NEW_PASSWORD, DB::table('users')->where('id', $id)->value('password_hash')));

        $this->post('/login', ['login' => 'sv.quenmk', 'password' => self::NEW_PASSWORD])->assertRedirect('/muon-thiet-bi');
    }

    public function test_unknown_and_inactive_accounts_get_same_response_without_mail(): void
    {
        $this->user('sv.khoa', 'dhsv95000002@gmail.com', false);
        $responses = [];
        foreach (['khongco95000003@gmail.com', 'dhsv95000002@gmail.com'] as $input) {
            $this->post('/otp/forgot/mo');
            $response = $this->post('/otp/forgot/gui', ['email' => $input]);
            $responses[] = [$response->getStatusCode(), $response->headers->get('Location'), session('otp_status'), session('otp_flow.step')];
            $this->post('/otp/forgot/huy');
        }

        self::assertSame($responses[0], $responses[1]);
        self::assertSame(302, $responses[0][0]);
        self::assertSame('Nếu Gmail hợp lệ thì mã xác nhận đã được gửi. Không thấy thì kiểm tra thư rác.', $responses[0][2]);
        self::assertSame('code', $responses[0][3]);
        Mail::assertNothingSent();
    }

    public function test_used_ticket_cannot_reset_again(): void
    {
        $id = $this->user('sv.vecu', 'dhsv95000004@gmail.com');
        $code = $this->sendCode('dhsv95000004@gmail.com');
        $this->post('/otp/forgot/ma', ['code' => $code]);
        $flow = session('otp_flow');

        $this->post('/quen-mat-khau/dat-lai', ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertSessionHasNoErrors();

        $this->withSession(['otp_flow' => $flow])
            ->post('/quen-mat-khau/dat-lai', ['password' => 'mat-khau-lan-hai-12345', 'password_confirmation' => 'mat-khau-lan-hai-12345'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['otp_code']);
        self::assertTrue(Hash::check(self::NEW_PASSWORD, DB::table('users')->where('id', $id)->value('password_hash')));
    }

    public function test_reset_without_verified_code_is_rejected(): void
    {
        $id = $this->user('sv.chuaxacnhan', 'dhsv95000005@gmail.com');
        $this->sendCode('dhsv95000005@gmail.com');

        $this->post('/quen-mat-khau/dat-lai', ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['otp_code']);
        self::assertTrue(Hash::check(self::PASSWORD, DB::table('users')->where('id', $id)->value('password_hash')));
    }

    public function test_invalid_new_password_keeps_password_step(): void
    {
        $id = $this->user('sv.matkhauyeu', 'dhsv95000006@gmail.com');
        $code = $this->sendCode('dhsv95000006@gmail.com');
        $this->post('/otp/forgot/ma', ['code' => $code]);

        $this->from('/login')->post('/quen-mat-khau/dat-lai', ['password' => 'ngan', 'password_confirmation' => 'ngan'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['password']);
        self::assertSame('password', session('otp_flow.step'));
        $html = $this->get('/login')->assertSee('Đặt mật khẩu mới')->getContent();
        self::assertSame(1, substr_count($html, 'Mật khẩu cần ít nhất 6 ký tự.'));

        $this->post('/quen-mat-khau/dat-lai', ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertSessionHasNoErrors();
        self::assertTrue(Hash::check(self::NEW_PASSWORD, DB::table('users')->where('id', $id)->value('password_hash')));
    }

    public function test_tab_moves_from_login_to_password_before_forgot_link(): void
    {
        $this->get('/login')->assertOk()->assertSeeInOrder(['id="login-input"', 'id="login-password"', 'Quên mật khẩu?'], false);
    }

    public function test_forgot_flow_is_hidden_when_otp_disabled(): void
    {
        config(['otp.required' => false]);

        $this->get('/login')->assertOk()->assertDontSee('Quên mật khẩu?');
        $this->post('/otp/forgot/gui', ['email' => 'dhsv95000007@gmail.com'])->assertNotFound();
        $this->post('/quen-mat-khau/dat-lai', ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])->assertNotFound();
    }
}
