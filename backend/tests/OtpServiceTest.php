<?php

namespace Tests;

use App\Mail\OtpCodeMail;
use App\Support\Otp\OtpMailer;
use App\Support\Otp\OtpService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class OtpServiceTest extends TestCase
{
    private bool $transactionStarted = false;

    private array $committedOtpIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->transactionStarted = true;
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 08:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        if ($this->transactionStarted) {
            DB::rollBack();
        }
        if ($this->committedOtpIds !== []) {
            DB::connection('mysql')->table('email_otps')->whereIn('id', $this->committedOtpIds)->delete();
            $this->committedOtpIds = [];
        }
        parent::tearDown();
    }

    public function test_issue_generates_six_digit_code(): void
    {
        $service = app(OtpService::class);
        $code = $service->issue('sv01@gmail.com', 'register');

        self::assertNotNull($code);
        self::assertMatchesRegularExpression('/^\d{6}$/', $code);
        self::assertNotNull($service->nextResendAt('sv01@gmail.com', 'register'));
    }

    public function test_issuing_new_code_invalidates_previous_unverified_code(): void
    {
        $service = app(OtpService::class);
        $first = $service->issue('sv02@gmail.com', 'register');
        self::assertNotNull($first);

        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addSeconds(61));
        $second = $service->issue('sv02@gmail.com', 'register');
        self::assertNotNull($second);

        self::assertNull($service->verify('sv02@gmail.com', 'register', $first));
        self::assertIsInt($service->verify('sv02@gmail.com', 'register', $second));
    }

    public function test_issue_within_resend_cooldown_returns_null(): void
    {
        $service = app(OtpService::class);
        $first = $service->issue('sv03@gmail.com', 'register');
        self::assertNotNull($first);

        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addSeconds(30));
        self::assertNull($service->issue('sv03@gmail.com', 'register'));

        $resendAt = $service->nextResendAt('sv03@gmail.com', 'register');
        self::assertNotNull($resendAt);
        self::assertTrue($resendAt->greaterThan(CarbonImmutable::now('UTC')));
    }

    public function test_issue_exceeding_hourly_cap_returns_null(): void
    {
        $service = app(OtpService::class);
        for ($i = 0; $i < 5; $i++) {
            $code = $service->issue('sv04@gmail.com', 'register');
            self::assertNotNull($code);
            CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addSeconds(61));
        }

        self::assertNull($service->issue('sv04@gmail.com', 'register'));
    }

    public function test_wrong_verify_increments_attempts_even_if_outer_transaction_rolls_back(): void
    {
        $service = app(OtpService::class);
        $committedConn = $this->separateConnectionName();
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
        $hash = hash_hmac('sha256', '654321', (string) config('app.key'));

        $id = DB::connection($committedConn)->table('email_otps')->insertGetId([
            'email' => 'sv05@gmail.com',
            'purpose' => 'register',
            'code_hash' => $hash,
            'expires_at' => CarbonImmutable::now('UTC')->addMinutes(5)->format('Y-m-d H:i:s'),
            'attempts' => 0,
            'verified_at' => null,
            'used_at' => null,
            'created_at' => $now,
        ]);
        $this->committedOtpIds[] = $id;

        try {
            DB::transaction(function () use ($service) {
                $ticket = $service->verify('sv05@gmail.com', 'register', '000000');
                self::assertNull($ticket);
                throw new RuntimeException('Simulated outer failure');
            });
            self::fail('Expected RuntimeException');
        } catch (RuntimeException) {
        }

        $attempts = (int) DB::connection($committedConn)
            ->table('email_otps')
            ->where('id', $id)
            ->value('attempts');

        self::assertSame(1, $attempts);
    }

    public function test_fifth_wrong_attempt_locks_even_correct_code(): void
    {
        $service = app(OtpService::class);
        $code = $service->issue('sv06@gmail.com', 'register');
        self::assertNotNull($code);

        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            self::assertNull($service->verify('sv06@gmail.com', 'register', $wrong));
        }

        self::assertNull($service->verify('sv06@gmail.com', 'register', $code));
    }

    public function test_expired_code_is_rejected(): void
    {
        $service = app(OtpService::class);
        $code = $service->issue('sv07@gmail.com', 'register');
        self::assertNotNull($code);

        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addMinutes(5)->addSecond());
        self::assertNull($service->verify('sv07@gmail.com', 'register', $code));
    }

    public function test_verify_sets_verified_at_and_returns_ticket_id(): void
    {
        $service = app(OtpService::class);
        $code = $service->issue('sv08@gmail.com', 'password_reset');
        self::assertNotNull($code);

        $ticketId = $service->verify('sv08@gmail.com', 'password_reset', $code);
        self::assertIsInt($ticketId);

        $row = DB::table('email_otps')->where('id', $ticketId)->first();
        self::assertNotNull($row);
        self::assertNotNull($row->verified_at);
        self::assertNull($row->used_at);
    }

    public function test_consume_succeeds_once_and_fails_after_ticket_expiry(): void
    {
        $service = app(OtpService::class);
        $code = $service->issue('sv09@gmail.com', 'password_reset');
        self::assertNotNull($code);

        $ticketId = $service->verify('sv09@gmail.com', 'password_reset', $code);
        self::assertIsInt($ticketId);

        self::assertTrue($service->consume($ticketId, 'sv09@gmail.com', 'password_reset'));
        self::assertFalse($service->consume($ticketId, 'sv09@gmail.com', 'password_reset'));

        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addSeconds(61));
        $secondCode = $service->issue('sv09@gmail.com', 'password_reset');
        self::assertNotNull($secondCode);

        $secondTicketId = $service->verify('sv09@gmail.com', 'password_reset', $secondCode);
        self::assertIsInt($secondTicketId);

        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addMinutes(10)->addSecond());
        self::assertFalse($service->consume($secondTicketId, 'sv09@gmail.com', 'password_reset'));
    }

    public function test_code_for_one_purpose_cannot_be_used_for_another(): void
    {
        $service = app(OtpService::class);
        $code = $service->issue('sv10@gmail.com', 'register');
        self::assertNotNull($code);

        self::assertNull($service->verify('sv10@gmail.com', 'password_reset', $code));

        $ticketId = $service->verify('sv10@gmail.com', 'register', $code);
        self::assertIsInt($ticketId);
        self::assertFalse($service->consume($ticketId, 'sv10@gmail.com', 'password_reset'));
        self::assertTrue($service->consume($ticketId, 'sv10@gmail.com', 'register'));
    }

    public function test_mailer_sends_mail_for_regular_email_and_never_writes_sandbox(): void
    {
        Mail::fake();
        config(['otp.sandbox_enabled' => true]);

        OtpMailer::send('sinhvien@gmail.com', '123456', 'register');

        Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $mail): bool {
            return $mail->hasTo('sinhvien@gmail.com') && $mail->code === '123456' && $mail->purpose === 'register';
        });
        self::assertSame(0, DB::table('otp_sandbox_messages')->count());
    }

    public function test_mailer_writes_sandbox_only_when_enabled_and_email_matches_pattern(): void
    {
        Mail::fake();
        config([
            'otp.sandbox_enabled' => true,
            'otp.sandbox_pattern' => '/^dh(sv|gv)\d+@gmail\.com$/',
        ]);

        DB::table('otp_sandbox_messages')->insert([
            'email' => 'dhsv00@gmail.com',
            'purpose' => 'register',
            'code' => '000001',
            'created_at' => CarbonImmutable::now('UTC')->subMinutes(11)->format('Y-m-d H:i:s'),
        ]);

        OtpMailer::send('dhsv01@gmail.com', '654321', 'register');

        Mail::assertNothingSent();
        $rows = DB::table('otp_sandbox_messages')->get();
        self::assertCount(1, $rows);
        self::assertSame('dhsv01@gmail.com', $rows[0]->email);
        self::assertSame('654321', $rows[0]->code);
        self::assertSame('register', $rows[0]->purpose);
    }

    public function test_mailer_pushes_sandbox_code_to_inbox_url_when_configured(): void
    {
        Mail::fake();
        Http::fake(['otp.example.test/*' => Http::response(null, 204)]);
        config([
            'otp.sandbox_enabled' => true,
            'otp.push_url' => 'https://otp.example.test/api/push',
            'otp.push_token' => 'token-thu',
        ]);

        OtpMailer::send('dhsv03@gmail.com', '246810', 'password_change');

        Http::assertSent(function (HttpRequest $request): bool {
            return $request->url() === 'https://otp.example.test/api/push'
                && $request->hasHeader('Authorization', 'Bearer token-thu')
                && $request->data() === ['email' => 'dhsv03@gmail.com', 'purpose' => 'password_change', 'code' => '246810'];
        });
        self::assertSame(1, DB::table('otp_sandbox_messages')->where('code', '246810')->count());
    }

    public function test_mailer_keeps_sandbox_code_when_push_fails_or_is_not_configured(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response('', 500)]);
        config(['otp.sandbox_enabled' => true, 'otp.push_url' => '']);

        OtpMailer::send('dhsv04@gmail.com', '135790', 'register');
        Http::assertNothingSent();

        config(['otp.push_url' => 'https://otp.example.test/api/push', 'otp.push_token' => 'token-thu']);
        OtpMailer::send('dhsv05@gmail.com', '975310', 'register');

        Mail::assertNothingSent();
        self::assertSame(2, DB::table('otp_sandbox_messages')->whereIn('code', ['135790', '975310'])->count());
    }

    public function test_mailer_sends_mail_even_for_pattern_email_when_sandbox_disabled(): void
    {
        Mail::fake();
        config([
            'otp.sandbox_enabled' => false,
            'otp.sandbox_pattern' => '/^dh(sv|gv)\d+@gmail\.com$/',
        ]);

        OtpMailer::send('dhgv02@gmail.com', '987654', 'password_reset');

        Mail::assertSent(OtpCodeMail::class, function (OtpCodeMail $mail): bool {
            return $mail->hasTo('dhgv02@gmail.com') && $mail->code === '987654' && $mail->purpose === 'password_reset';
        });
        self::assertSame(0, DB::table('otp_sandbox_messages')->count());
    }

    public function test_unknown_otp_purpose_returns_not_found(): void
    {
        $this->post('/otp/unknown/ma', ['code' => '123456'])->assertNotFound();
        $this->post('/otp/unknown/gui-lai')->assertNotFound();
        $this->post('/otp/unknown/huy')->assertNotFound();
    }

    public function test_password_otp_route_redirects_guest_to_login(): void
    {
        $this->post('/otp/password/gui')->assertRedirect('/login');
        $this->post('/otp/password/gui-lai')->assertRedirect('/login');
        $this->post('/otp/password/ma', ['code' => '123456'])->assertRedirect('/login');
        $this->post('/otp/password/huy')->assertRedirect('/login');
    }

    public function test_resend_within_cooldown_does_not_issue_or_send_mail(): void
    {
        Mail::fake();
        $service = app(OtpService::class);
        $service->issue('sv11@gmail.com', 'register');

        $session = [
            'otp_flow' => [
                'purpose' => 'register',
                'email' => 'sv11@gmail.com',
                'step' => 'code',
                'ticket' => null,
            ],
            'registration' => [
                'pending' => [
                    'full_name' => 'Nguyễn Văn A',
                    'login' => 'sv11',
                    'email' => 'sv11@gmail.com',
                    'password_hash' => Hash::make('mat-khau-dung-cho-test'),
                ],
            ],
        ];

        $this->withSession($session)
            ->post('/otp/register/gui-lai')
            ->assertRedirect('/register');

        Mail::assertNothingSent();

        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addSeconds(61));

        $this->withSession($session)
            ->post('/otp/register/gui-lai')
            ->assertRedirect('/register');

        Mail::assertSent(OtpCodeMail::class, 1);
    }

    public function test_wrong_otp_code_redirects_back_with_errors_and_keeps_dialog_open(): void
    {
        $service = app(OtpService::class);
        $code = $service->issue('sv12@gmail.com', 'register');
        self::assertNotNull($code);
        $wrong = $code === '000000' ? '111111' : '000000';

        $response = $this->withSession([
            'otp_flow' => [
                'purpose' => 'register',
                'email' => 'sv12@gmail.com',
                'step' => 'code',
                'ticket' => null,
            ],
            'registration' => [
                'pending' => [
                    'full_name' => 'Nguyễn Văn B',
                    'login' => 'sv12',
                    'email' => 'sv12@gmail.com',
                    'password_hash' => Hash::make('mat-khau-dung-cho-test'),
                ],
            ],
        ])->post('/otp/register/ma', ['code' => $wrong]);

        $response->assertRedirect('/register')->assertSessionHasErrors('otp_code');
        self::assertSame('code', session('otp_flow.step'));
    }

    public function test_cancel_otp_clears_session_flow(): void
    {
        $response = $this->withSession([
            'otp_flow' => [
                'purpose' => 'register',
                'email' => 'sv13@gmail.com',
                'step' => 'code',
                'ticket' => null,
            ],
            'registration' => [
                'pending' => [
                    'full_name' => 'Nguyễn Văn C',
                    'login' => 'sv13',
                    'email' => 'sv13@gmail.com',
                    'password_hash' => Hash::make('mat-khau-dung-cho-test'),
                ],
            ],
        ])->post('/otp/register/huy');

        $response->assertRedirect('/register')
            ->assertSessionMissing('otp_flow')
            ->assertSessionMissing('registration.pending');
    }

    public function test_otp_routes_return_not_found_when_otp_disabled(): void
    {
        config(['otp.required' => false]);

        $this->post('/otp/forgot/mo')->assertNotFound();
        $this->post('/otp/forgot/gui', ['email' => 'sv14@gmail.com'])->assertNotFound();
        $this->post('/otp/register/ma', ['code' => '123456'])->assertNotFound();
        $this->post('/otp/register/gui-lai')->assertNotFound();
        $this->post('/otp/register/huy')->assertNotFound();
    }

    private function separateConnectionName(): string
    {
        $name = 'otp_test_outside';
        config(["database.connections.{$name}" => config('database.connections.mysql')]);
        DB::purge($name);

        return $name;
    }
}
