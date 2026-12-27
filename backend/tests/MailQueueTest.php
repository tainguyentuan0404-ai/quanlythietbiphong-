<?php

namespace Tests;

use App\Mail\OtpCodeMail;
use App\Support\MailQueue;
use App\Support\Otp\OtpMailer;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

class MailQueueTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        Mail::fake();
        Route::post('/thu-gui-ma', function () {
            OtpMailer::dispatchAfterResponse('sinhvien@example.com', '428613', 'register');

            return 'ok';
        });
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function work(): void
    {
        Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'mail', '--once' => true, '--sleep' => 0]);
    }

    public function test_mail_waits_in_the_queue_while_the_worker_is_running(): void
    {
        MailQueue::beat();

        $this->post('/thu-gui-ma')->assertOk();

        Mail::assertNothingSent();
        $payload = DB::table('jobs')->where('queue', 'mail')->sole()->payload;
        self::assertStringNotContainsString('428613', $payload);
        self::assertStringNotContainsString('sinhvien@example.com', $payload);

        $this->work();

        Mail::assertSent(OtpCodeMail::class, fn (OtpCodeMail $mail) => $mail->hasTo('sinhvien@example.com') && $mail->code === '428613');
        self::assertSame(0, DB::table('jobs')->count());
    }

    public function test_mail_is_sent_after_the_response_when_no_worker_is_running(): void
    {
        $this->post('/thu-gui-ma')->assertOk();
        $this->post('/thu-gui-ma')->assertOk();

        Mail::assertSent(OtpCodeMail::class, 2);
        self::assertSame(0, DB::table('jobs')->count());
    }

    public function test_worker_events_switch_the_queue_on_and_off(): void
    {
        self::assertFalse(MailQueue::alive());
        event(new Looping('database', 'mail'));
        self::assertTrue(MailQueue::alive());
        event(new WorkerStopping());
        self::assertFalse(MailQueue::alive());

        event(new Looping('database', 'mail'));
        $this->travel(21)->seconds();
        self::assertFalse(MailQueue::alive());
    }

    public function test_expired_code_is_not_sent(): void
    {
        MailQueue::beat();
        $this->post('/thu-gui-ma')->assertOk();

        $this->travel((int) config('otp.ttl_minutes') + 1)->minutes();
        $this->work();

        Mail::assertNothingSent();
        self::assertSame(0, DB::table('jobs')->count());
    }

    public function test_failed_mail_is_reported_and_leaves_the_queue(): void
    {
        MailQueue::beat();
        $this->post('/thu-gui-ma')->assertOk();
        Mail::swap(new class {
            public function to(string $email): never
            {
                throw new \RuntimeException('smtp');
            }
        });

        $this->work();

        self::assertSame(0, DB::table('jobs')->count());
        self::assertSame(0, DB::table('failed_jobs')->count());
    }
}
