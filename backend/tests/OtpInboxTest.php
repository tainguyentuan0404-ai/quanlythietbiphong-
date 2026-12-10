<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;

class OtpInboxTest extends TestCase
{
    private const SERVER = ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => '127.0.0.1:8090'];

    private const ON = ['OTP_SANDBOX_ENABLED' => 'true'];

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        require_once dirname(__DIR__, 2).'/otp-inbox/inbox.php';
        DB::beginTransaction();
        DB::table('otp_sandbox_messages')->delete();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function message(string $email, string $code, int $minutesAgo): void
    {
        DB::table('otp_sandbox_messages')->insert([
            'email' => $email,
            'purpose' => 'register',
            'code' => $code,
            'created_at' => gmdate('Y-m-d H:i:s', time() - $minutesAgo * 60),
        ]);
    }

    public function test_shows_only_recent_codes_and_escapes_values(): void
    {
        $this->message('dhsv96000001@gmail.com', '482915', 1);
        $this->message('dhsv96000002@gmail.com', '771204', 11);
        $this->message('<b>x</b>@gmail.com', '115599', 1);

        [$status, $html] = otp_inbox_page(DB::getPdo(), self::ON, self::SERVER);

        self::assertSame(200, $status);
        self::assertStringContainsString('482915', $html);
        self::assertStringContainsString('Đăng ký', $html);
        self::assertStringNotContainsString('771204', $html);
        self::assertStringNotContainsString('<b>x</b>', $html);
    }

    public function test_is_not_found_when_disabled_or_not_local(): void
    {
        $this->message('dhsv96000001@gmail.com', '482915', 1);
        $cases = [
            [['OTP_SANDBOX_ENABLED' => 'false'], self::SERVER],
            [[], self::SERVER],
            [self::ON, ['REMOTE_ADDR' => '192.168.1.20', 'HTTP_HOST' => '127.0.0.1:8090']],
            [self::ON, ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'vi-du.test:8090']],
        ];

        foreach ($cases as [$env, $server]) {
            [$status, $html] = otp_inbox_page(DB::getPdo(), $env, $server);
            self::assertSame(404, $status);
            self::assertStringNotContainsString('482915', $html);
        }
    }
}
