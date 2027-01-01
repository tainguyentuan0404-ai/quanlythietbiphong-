<?php

namespace Tests;

use App\Mail\OtpCodeMail;
use App\Mail\TemporaryPasswordMail;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class StaffPasswordResetTest extends TestCase
{
    private const OLD = 'mat-khau-cu-cho-test';
    private const FRESH = 'mat-khau-moi-cho-test';

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        config(['otp.required' => true, 'otp.sandbox_enabled' => false]);
        $this->staff = $this->user('staff', 'phu.trach@example.com');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function user(string $role, ?string $email): User
    {
        DB::table('roles')->insertOrIgnore(['code' => $role, 'name' => $role]);
        $id = DB::table('users')->insertGetId([
            'role_id' => DB::table('roles')->where('code', $role)->value('id'),
            'login' => (string) Str::ulid(),
            'email' => $email,
            'full_name' => 'Lê Minh Thư',
            'password_hash' => Hash::make(self::OLD),
            'is_active' => true,
        ]);

        return User::findOrFail($id);
    }

    private function invitation(User $user): int
    {
        return DB::table('registration_invitations')->insertGetId([
            'school_code' => substr((string) Str::ulid(), -12),
            'email' => $user->email ?? Str::ulid().'@example.com',
            'account_type' => 'student',
            'user_id' => $user->id,
            'used_at' => now('UTC'),
        ]);
    }

    private function resetAndReadPassword(User $borrower, int $invitation): string
    {
        Mail::fake();
        $this->actingAs($this->staff)->post("/accounts/{$invitation}/password")
            ->assertRedirect(route('accounts.show', $invitation))
            ->assertSessionHasNoErrors();
        $sent = Mail::sent(TemporaryPasswordMail::class, fn ($mail) => $mail->hasTo($borrower->email));
        self::assertCount(1, $sent);

        return $sent->first()->password;
    }

    private function login(User $user, string $password)
    {
        Auth::logout();
        $this->flushSession();

        return $this->post('/login', ['login' => $user->login, 'password' => $password]);
    }

    public function test_only_staff_resets_and_only_for_borrowers(): void
    {
        Mail::fake();
        $borrower = $this->user('borrower', 'nguoi.muon@example.com');
        $invitation = $this->invitation($borrower);
        $this->actingAs($borrower)->post("/accounts/{$invitation}/password")->assertForbidden();

        $otherStaff = $this->invitation($this->user('staff', 'phu.trach.hai@example.com'));
        $own = $this->invitation($this->staff);
        $this->actingAs($this->staff)->post("/accounts/{$otherStaff}/password")->assertNotFound();
        $this->post("/accounts/{$own}/password")->assertNotFound();
        Mail::assertNothingSent();
        self::assertTrue(Hash::check(self::OLD, $borrower->fresh()->password_hash));
    }

    public function test_temporary_password_goes_only_to_the_mail(): void
    {
        $borrower = $this->user('borrower', 'nguoi.muon@example.com');
        $invitation = $this->invitation($borrower);
        $this->actingAs($this->staff)->get("/accounts/{$invitation}")->assertOk()->assertSee('Đặt lại mật khẩu');
        $temporary = $this->resetAndReadPassword($borrower, $invitation);

        self::assertMatchesRegularExpression('/\A[A-Za-z2-9]{12}\z/', $temporary);
        self::assertTrue(Hash::check($temporary, $borrower->fresh()->password_hash));
        self::assertSame(1, (int) $borrower->fresh()->must_change_password);
        self::assertStringContainsString($temporary, (new TemporaryPasswordMail($borrower->full_name, $borrower->login, $temporary))->render());
        self::assertStringNotContainsString($temporary, json_encode(session()->all()));
        $this->get("/accounts/{$invitation}")->assertOk()->assertDontSee($temporary);

        $log = DB::table('activity_logs')->where('subject_type', 'user')->where('subject_id', $borrower->id)->where('action', 'password_reset')->first();
        self::assertNotNull($log);
        self::assertSame($this->staff->id, (int) $log->actor_id);
        self::assertStringNotContainsString($temporary, (string) $log->details_json);
    }

    public function test_borrower_must_change_temporary_password_before_anything_else(): void
    {
        $borrower = $this->user('borrower', 'nguoi.muon@example.com');
        $temporary = $this->resetAndReadPassword($borrower, $this->invitation($borrower));

        $this->login($borrower, self::OLD)->assertSessionHasErrors('login');
        $this->login($borrower, $temporary)->assertRedirect('/muon-thiet-bi');
        foreach (['/muon-thiet-bi', '/muon-thiet-bi/phieu', '/tai-khoan', '/borrowing/create'] as $path) {
            $this->get($path)->assertRedirect(route('password.force'));
        }
        $this->post('/muon-thiet-bi/phieu', [])->assertRedirect(route('password.force'));
        $this->get('/doi-mat-khau')->assertOk()->assertSee('Đổi mật khẩu')->assertSee('Đăng xuất')->assertDontSee('app-sidebar');

        $form = ['password' => self::FRESH, 'password_confirmation' => self::FRESH];
        $this->from('/doi-mat-khau')->post('/tai-khoan/mat-khau', $form + ['current_password' => 'sai-mat-khau-tam'])
            ->assertRedirect('/doi-mat-khau')->assertSessionHasErrors('current_password');
        $this->post('/tai-khoan/mat-khau', ['current_password' => $temporary, 'password' => $temporary, 'password_confirmation' => $temporary])
            ->assertSessionHasErrors('password');
        self::assertSame(1, (int) $borrower->fresh()->must_change_password);

        $this->post('/tai-khoan/mat-khau', $form + ['current_password' => $temporary])
            ->assertRedirect('/muon-thiet-bi')->assertSessionHasNoErrors();
        self::assertSame(0, (int) $borrower->fresh()->must_change_password);
        $this->app['auth']->forgetGuards();
        $this->get('/muon-thiet-bi')->assertOk();
        $this->get('/doi-mat-khau')->assertRedirect(route('account.show'));
        $this->login($borrower, $temporary)->assertSessionHasErrors('login');
        $this->login($borrower, self::FRESH)->assertRedirect('/muon-thiet-bi');
    }

    public function test_old_session_cannot_take_over_without_temporary_password(): void
    {
        $borrower = $this->user('borrower', 'nguoi.muon@example.com');
        $this->resetAndReadPassword($borrower, $this->invitation($borrower));

        $this->actingAs($borrower->fresh())->get('/muon-thiet-bi')->assertRedirect(route('password.force'));
        $this->post('/tai-khoan/mat-khau', ['current_password' => self::OLD, 'password' => self::FRESH, 'password_confirmation' => self::FRESH])
            ->assertSessionHasErrors('current_password');
        self::assertFalse(Hash::check(self::FRESH, $borrower->fresh()->password_hash));
    }

    public function test_failed_mail_keeps_the_old_password(): void
    {
        $borrower = $this->user('borrower', 'nguoi.muon@example.com');
        $invitation = $this->invitation($borrower);
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $this->actingAs($this->staff)->post("/accounts/{$invitation}/password")
            ->assertRedirect(route('accounts.show', $invitation))
            ->assertSessionHasErrors(['password_reset' => 'Chưa gửi được thư nên mật khẩu cũ vẫn giữ nguyên. Thử lại sau.']);
        self::assertTrue(Hash::check(self::OLD, $borrower->fresh()->password_hash));
        self::assertSame(0, (int) $borrower->fresh()->must_change_password);
        self::assertFalse(DB::table('activity_logs')->where('subject_type', 'user')->where('subject_id', $borrower->id)->exists());
    }

    public function test_account_that_cannot_receive_mail_is_refused(): void
    {
        Mail::fake();
        $noMail = $this->user('borrower', null);
        $trial = $this->user('borrower', 'dhsv96000009@gmail.com');
        $locked = $this->user('borrower', 'bi.khoa@example.com');
        DB::table('users')->where('id', $locked->id)->update(['is_active' => false]);

        $this->actingAs($this->staff);
        foreach ([[$noMail, 'Tài khoản chưa có Gmail.'], [$trial, 'Gmail của tài khoản này không nhận được thư.'], [$locked, 'Mở khóa tài khoản trước khi đặt lại mật khẩu.']] as [$user, $message]) {
            $this->post('/accounts/'.$this->invitation($user).'/password', ['return_tab' => 'student'])
                ->assertRedirect(route('accounts.index', ['tab' => 'student']))
                ->assertSessionHasErrors(['password_reset' => $message]);
            self::assertTrue(Hash::check(self::OLD, $user->fresh()->password_hash));
        }
        Mail::assertNothingSent();
    }

    public function test_forgot_password_by_otp_also_clears_the_requirement(): void
    {
        $borrower = $this->user('borrower', 'nguoi.muon@example.com');
        $this->resetAndReadPassword($borrower, $this->invitation($borrower));
        Auth::logout();
        $this->flushSession();

        $this->post('/otp/forgot/gui', ['email' => $borrower->email])->assertRedirect(route('login'));
        $code = Mail::sent(OtpCodeMail::class)->last()->code;
        $this->post('/otp/forgot/ma', ['code' => $code])->assertRedirect(route('login'));
        $this->post('/quen-mat-khau/dat-lai', ['password' => self::FRESH, 'password_confirmation' => self::FRESH])->assertSessionHasNoErrors();
        self::assertSame(0, (int) $borrower->fresh()->must_change_password);
        $this->login($borrower, self::FRESH);
        $this->get('/muon-thiet-bi')->assertOk();
    }

    public function test_otp_and_temporary_password_mails_share_the_borrow_notice_frame(): void
    {
        $notice = (new \App\Mail\BorrowNoticeMail('rejected', (object) ['id' => 7, 'full_name' => 'Huỳnh Gia Huy', 'rejection_reason' => 'Hết thiết bị'], [(object) ['name' => 'Micro', 'quantity' => 2]]))->render();
        $otp = (new OtpCodeMail('428613', 'password_reset'))->render();
        $temporary = (new TemporaryPasswordMail('Huỳnh <b>Gia</b> Huy', 'huynhgiahuy', 'MauThu-99'))->render();
        $frame = substr($notice, 0, strpos($notice, '<h1'));

        self::assertStringContainsString('Quản Lý Thiết Bị', $frame);
        self::assertStringStartsWith($frame, $otp);
        self::assertStringStartsWith($frame, $temporary);
        self::assertStringContainsString('>428613<', $otp);
        self::assertStringContainsString('5 phút', $otp);
        self::assertStringContainsString('>MauThu-99<', $temporary);
        self::assertStringContainsString('>huynhgiahuy<', $temporary);
        self::assertStringNotContainsString('<b>Gia</b>', $temporary);
    }
}
