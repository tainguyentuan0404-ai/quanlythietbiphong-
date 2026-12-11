<?php

namespace Tests;

use App\Mail\BorrowNoticeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class BorrowNoticeTest extends TestCase
{
    private User $staff;
    private int $typeId;
    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        config(['notice.enabled' => true]);
        Mail::fake();

        $this->staff = $this->user('staff', null);
        $roomId = DB::table('rooms')->insertGetId(['code' => (string) Str::ulid(), 'name' => 'Phòng thử']);
        $this->locationId = DB::table('locations')->insertGetId(['room_id' => $roomId, 'code' => 'A', 'name' => 'Tủ thử']);
        $this->typeId = DB::table('equipment_types')->insertGetId([
            'code' => 'TB-'.Str::ulid(),
            'name' => 'Micro kiểm thử',
            'qr_code' => (string) Str::ulid(),
        ]);
        DB::table('stock_balances')->insert([
            'equipment_type_id' => $this->typeId,
            'location_id' => $this->locationId,
            'physical_condition' => 'good',
            'use_state' => 'ready',
            'quantity' => 5,
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function user(string $role, ?string $email, bool $active = true): User
    {
        DB::table('roles')->insertOrIgnore(['code' => $role, 'name' => $role]);
        $id = DB::table('users')->insertGetId([
            'role_id' => DB::table('roles')->where('code', $role)->value('id'),
            'login' => (string) Str::ulid(),
            'email' => $email,
            'full_name' => 'Người dùng thử',
            'password_hash' => Hash::make('mat-khau-chi-danh-cho-test'),
            'is_active' => $active,
        ]);

        return User::findOrFail($id);
    }

    private function request(User $borrower, string $status, int $dueInHours = 48, int $quantity = 1): int
    {
        $due = now('UTC')->addHours($dueInHours);
        $reviewed = $status !== 'submitted';
        $id = DB::table('borrow_requests')->insertGetId([
            'borrower_id' => $borrower->id,
            'pickup_at' => $due->copy()->subHours(3),
            'due_at' => $due,
            'purpose' => 'practice',
            'purpose_confirmed_at' => now('UTC'),
            'status' => $status,
            'submitted_at' => now('UTC'),
            'reviewed_by' => $reviewed ? $this->staff->id : null,
            'reviewed_at' => $reviewed ? now('UTC') : null,
        ]);
        DB::table('borrow_request_items')->insert([
            'request_id' => $id,
            'equipment_type_id' => $this->typeId,
            'source_location_id' => $this->locationId,
            'quantity' => $quantity,
        ]);

        return $id;
    }

    public function test_approve_and_reject_send_notice_to_borrower(): void
    {
        $borrower = $this->user('borrower', 'nguoi.muon@example.com');
        $approved = $this->request($borrower, 'submitted');
        $rejected = $this->request($borrower, 'submitted');

        $this->actingAs($this->staff)->post("/borrowing/{$approved}/approve")->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->post("/borrowing/{$rejected}/reject", ['rejection_reason' => 'Trùng lịch phòng'])->assertSessionHasNoErrors();

        Mail::assertSent(BorrowNoticeMail::class, 2);
        Mail::assertSent(BorrowNoticeMail::class, fn (BorrowNoticeMail $mail) => $mail->kind === 'approved' && $mail->hasTo('nguoi.muon@example.com'));
        Mail::assertSent(BorrowNoticeMail::class, fn (BorrowNoticeMail $mail) => $mail->kind === 'rejected' && str_contains($mail->render(), 'Trùng lịch phòng'));
    }

    public function test_failed_approval_sends_nothing(): void
    {
        $id = $this->request($this->user('borrower', 'nguoi.muon@example.com'), 'submitted', 48, 99);

        $this->actingAs($this->staff)->post("/borrowing/{$id}/approve")->assertSessionHasErrors('request');

        Mail::assertNothingSent();
    }

    public function test_sample_locked_missing_email_and_disabled_receive_nothing(): void
    {
        $borrowers = [
            $this->user('borrower', 'dhsv96000001@gmail.com'),
            $this->user('borrower', 'bi.khoa@example.com', false),
            $this->user('borrower', null),
        ];
        foreach ($borrowers as $borrower) {
            $id = $this->request($borrower, 'submitted');
            $this->actingAs($this->staff)->post("/borrowing/{$id}/approve")->assertSessionHasNoErrors();
        }

        config(['notice.enabled' => false]);
        $id = $this->request($this->user('borrower', 'nguoi.muon@example.com'), 'submitted');
        $this->actingAs($this->staff)->post("/borrowing/{$id}/approve")->assertSessionHasNoErrors();

        Mail::assertNothingSent();
    }

    private function loan(User $borrower, int $dueInHours, bool $returnRequested = false): int
    {
        $id = $this->request($borrower, 'handed_over', $dueInHours);
        $handoverId = DB::table('handovers')->insertGetId([
            'request_id' => $id,
            'handed_by' => $this->staff->id,
            'received_by' => $borrower->id,
            'handed_at' => now('UTC'),
            'status' => 'handed_over',
        ]);
        if ($returnRequested) {
            DB::table('return_records')->insert([
                'handover_id' => $handoverId,
                'requested_by' => $borrower->id,
                'requested_at' => now('UTC'),
                'status' => 'requested',
            ]);
        }

        return $id;
    }

    public function test_reminds_each_open_loan_once_per_kind(): void
    {
        $borrower = $this->user('borrower', 'nguoi.muon@example.com');
        $soon = $this->loan($borrower, 5);
        $late = $this->loan($borrower, -5);
        $this->loan($borrower, 72);
        $this->loan($borrower, -5, true);

        self::assertSame(0, Artisan::call('borrowing:remind'));
        self::assertSame(0, Artisan::call('borrowing:remind'));

        Mail::assertSent(BorrowNoticeMail::class, 2);
        Mail::assertSent(BorrowNoticeMail::class, fn (BorrowNoticeMail $mail) => $mail->kind === 'due_soon' && $mail->borrowRequest->id === $soon);
        Mail::assertSent(BorrowNoticeMail::class, fn (BorrowNoticeMail $mail) => $mail->kind === 'overdue' && $mail->borrowRequest->id === $late);
    }

    public function test_failed_reminder_is_retried_on_next_run(): void
    {
        $this->loan($this->user('borrower', 'nguoi.muon@example.com'), -5);
        Mail::swap(new class {
            public function to(string $email): never
            {
                throw new \RuntimeException('smtp');
            }
        });

        self::assertSame(0, Artisan::call('borrowing:remind'));

        self::assertSame(0, DB::table('borrow_reminders')->count());
    }
}
