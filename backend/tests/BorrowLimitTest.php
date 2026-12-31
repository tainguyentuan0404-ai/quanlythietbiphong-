<?php

namespace Tests;

use App\Mail\BorrowLimitMail;
use App\Models\User;
use App\Support\BorrowLimit;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class BorrowLimitTest extends TestCase
{
    private User $staff;
    private User $borrower;
    private int $typeId;
    private int $roomId;
    private int $locationId;
    private int $invitationId;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        config(['notice.enabled' => true]);
        Mail::fake();
        $this->travelTo(Carbon::parse('2026-12-22 09:00', 'Asia/Ho_Chi_Minh'));
        $this->staff = $this->user('staff', 'phu.trach@example.com');
        $this->borrower = $this->user('borrower', 'nguoi.muon@example.com');
        $this->invitationId = DB::table('registration_invitations')->insertGetId(['school_code' => 'DHSV96000088', 'email' => 'nguoi.muon@example.com', 'account_type' => 'student', 'user_id' => $this->borrower->id, 'used_at' => now('UTC')]);
        $this->roomId = DB::table('rooms')->insertGetId(['code' => (string) Str::ulid(), 'name' => 'Phòng thử']);
        $this->locationId = DB::table('locations')->insertGetId(['room_id' => $this->roomId, 'code' => 'A', 'name' => 'Tủ thử']);
        $this->typeId = DB::table('equipment_types')->insertGetId(['code' => 'TB-'.Str::ulid(), 'name' => 'Micro kiểm thử', 'qr_code' => (string) Str::ulid()]);
        DB::table('stock_balances')->insert(['equipment_type_id' => $this->typeId, 'location_id' => $this->locationId, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 50]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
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
            'password_hash' => Hash::make('mat-khau-chi-danh-cho-test'),
            'is_active' => true,
        ]);

        return User::findOrFail($id);
    }

    private function request(string $status, Carbon $due, ?User $borrower = null): int
    {
        $reviewed = in_array($status, ['approved', 'rejected', 'handed_over'], true);
        $id = DB::table('borrow_requests')->insertGetId([
            'borrower_id' => ($borrower ?? $this->borrower)->id,
            'pickup_at' => $due->copy()->subHours(3),
            'due_at' => $due,
            'purpose' => 'practice',
            'purpose_confirmed_at' => $due->copy()->subDay(),
            'status' => $status,
            'submitted_at' => $due->copy()->subDay(),
            'reviewed_by' => $reviewed ? $this->staff->id : null,
            'reviewed_at' => $reviewed ? $due->copy()->subDay() : null,
            'rejection_reason' => $status === 'rejected' ? 'Trùng lịch.' : null,
        ]);
        DB::table('borrow_request_items')->insert(['request_id' => $id, 'equipment_type_id' => $this->typeId, 'source_location_id' => $this->locationId, 'quantity' => 1]);

        return $id;
    }

    private function loan(Carbon $due, ?float $returnedAfterHours = null, ?User $borrower = null): int
    {
        $borrower ??= $this->borrower;
        $id = $this->request('handed_over', $due, $borrower);
        $handoverId = DB::table('handovers')->insertGetId(['request_id' => $id, 'handed_by' => $this->staff->id, 'received_by' => $borrower->id, 'handed_at' => $due->copy()->subHours(3), 'status' => 'handed_over']);
        DB::table('handover_items')->insert(['handover_id' => $handoverId, 'request_item_id' => DB::table('borrow_request_items')->where('request_id', $id)->value('id'), 'source_balance_id' => DB::table('stock_balances')->where('equipment_type_id', $this->typeId)->value('id'), 'quantity' => 1, 'condition_at_handover' => 'Tốt.']);
        if ($returnedAfterHours !== null) {
            $at = $due->copy()->addMinutes((int) round($returnedAfterHours * 60));
            DB::table('return_records')->insert(['handover_id' => $handoverId, 'requested_by' => $borrower->id, 'requested_at' => $at, 'received_by' => $this->staff->id, 'received_at' => $at, 'status' => 'confirmed']);
        }

        return $id;
    }

    private function cancelLog(int $requestId, string $previous, Carbon $at): void
    {
        DB::table('activity_logs')->insert(['actor_id' => $this->staff->id, 'subject_type' => 'borrow_request', 'subject_id' => $requestId, 'action' => 'cancel', 'details_json' => json_encode(['previous_status' => $previous]), 'happened_at' => $at]);
    }

    private function violationCount(?User $user = null): int
    {
        return BorrowLimit::violations(($user ?? $this->borrower)->id, now('UTC'))->count();
    }

    private function daysAgo(int $days): Carbon
    {
        return now('UTC')->subDays($days);
    }

    private function violate(int $times, ?User $borrower = null): void
    {
        foreach (range(1, $times) as $n) {
            $this->loan($this->daysAgo(3 + $n), 30, $borrower);
        }
    }

    private function submit(?User $user = null, ?string $token = null)
    {
        $local = now('Asia/Ho_Chi_Minh');

        return $this->actingAs($user ?? $this->borrower)->post('/muon-thiet-bi/phieu', [
            'token' => $token ?? (string) Str::ulid(),
            'pickup_at' => $local->copy()->addDay()->format('Y-m-d\TH:i'),
            'due_at' => $local->copy()->addDay()->addHours(3)->format('Y-m-d\TH:i'),
            'purpose' => 'practice',
            'purpose_confirmed' => '1',
            'usage_room_id' => $this->roomId,
            'session_start_at' => $local->copy()->addDay()->format('Y-m-d\TH:i'),
            'session_end_at' => $local->copy()->addDay()->addHours(3)->format('Y-m-d\TH:i'),
            'items' => [['equipment_type_id' => $this->typeId, 'source_location_id' => $this->locationId, 'quantity' => 1]],
        ]);
    }

    public function test_only_serious_cases_are_counted(): void
    {
        $this->loan($this->daysAgo(5), -1);
        $this->loan($this->daysAgo(5), 23);
        $this->loan($this->daysAgo(5), 24);
        $this->loan(now('UTC')->subHours(23));
        $this->request('approved', now('UTC')->addHour());
        $this->request('submitted', $this->daysAgo(5));
        $this->request('rejected', $this->daysAgo(5));
        $this->cancelLog($this->request('cancelled', $this->daysAgo(5)), 'submitted', $this->daysAgo(2));
        $this->cancelLog($this->request('cancelled', $this->daysAgo(5)), 'approved', $this->daysAgo(6));
        self::assertSame(0, $this->violationCount());

        $late = $this->loan($this->daysAgo(9), 25);
        $kept = $this->loan(now('UTC')->subHours(25));
        $missed = $this->request('approved', $this->daysAgo(4));
        $cancelled = $this->request('cancelled', $this->daysAgo(6));
        $this->cancelLog($cancelled, 'approved', $this->daysAgo(5));
        $rows = BorrowLimit::violations($this->borrower->id, now('UTC'))->pluck('label', 'id')->all();
        ksort($rows);
        self::assertSame([$late => 'Trả quá hạn', $kept => 'Chưa trả', $missed => 'Không đến lấy', $cancelled => 'Không đến lấy'], $rows);
        self::assertSame(0, $this->violationCount($this->user('borrower', null)));
    }

    public function test_two_violations_can_still_borrow_and_the_third_blocks(): void
    {
        $this->violate(2);
        $this->submit()->assertSessionHasNoErrors();
        $before = DB::table('borrow_requests')->count();

        $this->loan($this->daysAgo(8), 40);
        $this->submit()->assertSessionHasErrors(['limit' => 'Bạn đã vi phạm hạn mượn 3 lần trong học kỳ này nên chưa tạo được phiếu mới.']);
        self::assertSame($before + 1, DB::table('borrow_requests')->count());
        $this->get('/muon-thiet-bi')->assertOk()->assertSee('Gửi đơn xin mở tài khoản');
        $this->get('/muon-thiet-bi/phieu/tao')->assertRedirect(route('appeals.create'));
        $this->get('/borrowing/create')->assertRedirect(route('appeals.create'));
        $this->get(route('appeals.create'))->assertOk()->assertSee('Trả quá hạn')->assertSee('Gửi đơn');
    }

    public function test_repeated_submission_of_an_accepted_form_is_not_refused(): void
    {
        $token = (string) Str::ulid();
        $this->submit(null, $token)->assertSessionHasNoErrors();
        $id = (int) DB::table('borrow_requests')->where('borrower_id', $this->borrower->id)->value('id');
        $this->violate(3);
        $this->submit(null, $token)->assertSessionHasNoErrors()->assertRedirect("/muon-thiet-bi/phieu/{$id}");
        $this->submit()->assertSessionHasErrors('limit');
    }

    public function test_blocked_borrower_can_still_edit_and_return(): void
    {
        $this->submit()->assertSessionHasNoErrors();
        $pending = (int) DB::table('borrow_requests')->where('borrower_id', $this->borrower->id)->value('id');
        $this->violate(2);
        $kept = $this->loan($this->daysAgo(6));
        self::assertSame(3, $this->violationCount());

        $this->get("/muon-thiet-bi/phieu/{$pending}/sua")->assertOk();
        $this->get("/muon-thiet-bi/phieu/{$kept}")->assertOk();
        $this->post("/muon-thiet-bi/phieu/{$kept}/tra")->assertSessionHasNoErrors();
        self::assertSame(1, DB::table('return_records')->where('requested_by', $this->borrower->id)->where('status', 'requested')->count());
        self::assertSame('submitted', DB::table('borrow_requests')->where('id', $pending)->value('status'));
        self::assertSame(3, $this->violationCount());
    }

    public function test_staff_is_never_blocked(): void
    {
        $this->violate(4, $this->staff);
        $this->submit($this->staff)->assertSessionHasNoErrors();
        $this->get(route('appeals.create'))->assertRedirect(route('borrower.home'));
    }

    public function test_term_lasts_until_the_next_start(): void
    {
        $this->loan(Carbon::parse('2026-09-04 10:00', 'Asia/Ho_Chi_Minh')->utc(), 48);
        $this->loan(Carbon::parse('2026-09-05 10:00', 'Asia/Ho_Chi_Minh')->utc(), 48);
        $this->loan(Carbon::parse('2026-12-10 10:00', 'Asia/Ho_Chi_Minh')->utc(), 48);
        foreach (['2026-09-10 08:00' => 1, '2026-12-22 08:00' => 2, '2027-01-26 08:00' => 2, '2027-02-28 23:59' => 2, '2027-03-01 00:00' => 0] as $at => $expected) {
            $this->travelTo(Carbon::parse($at, 'Asia/Ho_Chi_Minh'));
            self::assertSame($expected, $this->violationCount(), $at);
        }
        $this->travelTo(Carbon::parse('2026-09-04 23:00', 'Asia/Ho_Chi_Minh'));
        self::assertSame('2026-03-01', BorrowLimit::term(now('UTC'))[0]->tz('Asia/Ho_Chi_Minh')->toDateString());
        $this->travelTo(Carbon::parse('2027-02-01 08:00', 'Asia/Ho_Chi_Minh'));
        self::assertSame('2026-09-05', BorrowLimit::term(now('UTC'))[0]->tz('Asia/Ho_Chi_Minh')->toDateString());
    }

    public function test_borrower_sends_one_pending_appeal_only_when_blocked(): void
    {
        $this->violate(2);
        $this->actingAs($this->borrower)->post(route('appeals.store'), ['reason' => 'Em xin mở lại.'])->assertSessionHasErrors('reason');
        $this->violate(1);
        $this->post(route('appeals.store'), ['reason' => '  '])->assertSessionHasErrors('reason');
        $this->post(route('appeals.store'), ['reason' => str_repeat('a', 1001)])->assertSessionHasErrors('reason');
        $this->post(route('appeals.store'), ['reason' => 'Em bị ốm nên trả trễ.'])->assertSessionHasNoErrors();
        $this->post(route('appeals.store'), ['reason' => 'Gửi thêm.'])->assertSessionHasErrors('reason');
        self::assertSame(1, DB::table('borrow_appeals')->where('borrower_id', $this->borrower->id)->count());
        self::assertSame(1, DB::table('notifications')->where('user_id', $this->staff->id)->where('kind', 'appeal_submitted')->count());
        $this->get(route('appeals.create'))->assertOk()->assertSee('Đang chờ xử lý')->assertDontSee('name="reason"', false);
        $this->get('/muon-thiet-bi')->assertSee('Đơn xin mở tài khoản đang chờ xử lý');
    }

    private function appeal(): int
    {
        $this->violate(3);
        $this->actingAs($this->borrower)->post(route('appeals.store'), ['reason' => 'Em bị ốm nên trả trễ.'])->assertSessionHasNoErrors();

        return (int) DB::table('borrow_appeals')->where('borrower_id', $this->borrower->id)->value('id');
    }

    public function test_only_staff_sees_and_decides_appeals(): void
    {
        $id = $this->appeal();
        foreach ([$this->borrower, $this->user('borrower', null)] as $user) {
            $this->actingAs($user)->get('/borrowing/appeals')->assertForbidden();
            $this->post("/borrowing/appeals/{$id}", ['decision' => 'approved'])->assertForbidden();
            $this->post("/accounts/{$this->invitationId}/reopen")->assertForbidden();
        }
        $this->actingAs($this->user('borrower', null))->get(route('appeals.create'))->assertRedirect(route('borrower.home'));
        $this->actingAs($this->staff)->get('/borrowing/appeals')->assertOk()->assertSee('Em bị ốm nên trả trễ.')->assertSee('Trả quá hạn');
        $this->get('/borrowing')->assertOk()->assertSee('Đơn mở tài khoản (1)');
    }

    public function test_approval_resets_the_count_and_tells_the_borrower(): void
    {
        $id = $this->appeal();
        $this->actingAs($this->staff)->post("/borrowing/appeals/{$id}", ['decision' => 'approved'])->assertRedirect('/borrowing/appeals')->assertSessionHasNoErrors();
        $this->post("/borrowing/appeals/{$id}", ['decision' => 'rejected', 'note' => 'Đổi ý.'])->assertSessionHasErrors('appeal');
        self::assertSame(0, $this->violationCount());
        self::assertSame(1, DB::table('notifications')->where('user_id', $this->borrower->id)->where('kind', 'appeal_approved')->count());
        Mail::assertSent(BorrowLimitMail::class, fn (BorrowLimitMail $mail) => $mail->kind === 'appeal_approved' && $mail->hasTo('nguoi.muon@example.com') && $mail->render() !== '');
        $this->submit()->assertSessionHasNoErrors();

        $open = $this->loan(now('UTC')->subHours(5));
        self::assertSame(0, $this->violationCount());
        $this->travel(20)->hours();
        self::assertSame([$open], BorrowLimit::violations($this->borrower->id, now('UTC'))->pluck('id')->all());
    }

    public function test_rejection_needs_a_note_and_keeps_the_block(): void
    {
        $id = $this->appeal();
        $this->actingAs($this->staff)->post("/borrowing/appeals/{$id}", ['decision' => 'rejected'])->assertSessionHasErrors('note');
        $this->post("/borrowing/appeals/{$id}", ['decision' => 'rejected', 'note' => 'Cần trả đủ thiết bị trước.'])->assertSessionHasNoErrors();
        self::assertSame(3, $this->violationCount());
        self::assertStringContainsString('Cần trả đủ', DB::table('notifications')->where('user_id', $this->borrower->id)->where('kind', 'appeal_rejected')->value('body'));
        $this->submit()->assertSessionHasErrors('limit');
        $this->get(route('appeals.create'))->assertOk()->assertSee('Cần trả đủ thiết bị trước.')->assertSee('name="reason"', false);
    }

    public function test_staff_reopens_from_the_account_page_and_closes_the_pending_appeal(): void
    {
        $this->actingAs($this->staff)->get("/accounts/{$this->invitationId}")->assertOk()->assertSee('0/3')->assertDontSee('Mở lại quyền mượn');
        $this->post("/accounts/{$this->invitationId}/reopen")->assertSessionHasErrors('reopen');
        $id = $this->appeal();
        $this->actingAs($this->staff)->get("/accounts/{$this->invitationId}")->assertOk()->assertSee('3/3')->assertSee('Mở lại quyền mượn');
        $this->post("/accounts/{$this->invitationId}/reopen")->assertSessionHasNoErrors();
        self::assertSame(['approved'], DB::table('borrow_appeals')->where('borrower_id', $this->borrower->id)->pluck('status')->all());
        self::assertSame(0, $this->violationCount());

        $this->travel(1)->hours();
        foreach (range(1, 3) as $n) {
            $this->request('approved', now('UTC')->addHours($n));
        }
        $this->travel(5)->hours();
        $this->post("/accounts/{$this->invitationId}/reopen")->assertSessionHasNoErrors();
        self::assertSame('Quản lý mở lại', DB::table('borrow_appeals')->where('borrower_id', $this->borrower->id)->where('id', '<>', $id)->value('reason'));
        self::assertSame(0, $this->violationCount());
    }

    public function test_borrower_is_told_once_when_blocked(): void
    {
        $this->violate(2);
        self::assertSame(0, Artisan::call('borrowing:limits'));
        self::assertFalse(DB::table('notifications')->where('kind', 'borrow_blocked')->exists());
        $this->violate(1);
        Artisan::call('borrowing:limits');
        Artisan::call('borrowing:limits');
        self::assertSame(1, DB::table('notifications')->where('user_id', $this->borrower->id)->where('kind', 'borrow_blocked')->count());
        Mail::assertSentCount(1);
        Mail::assertSent(BorrowLimitMail::class, fn (BorrowLimitMail $mail) => $mail->kind === 'borrow_blocked' && str_contains($mail->render(), 'Lê Minh Thư'));
    }

    public function test_open_debt_blocks_new_requests_until_settled(): void
    {
        $loanId = $this->loan($this->daysAgo(2), -1);
        $returnId = DB::table('return_records')->value('id');
        DB::table('borrow_debts')->insert(['return_record_id' => $returnId, 'due_date' => '2026-12-29', 'commitment_note' => 'Mua trả.']);

        $this->submit()->assertSessionHasErrors(['limit' => "Bạn còn nợ thiết bị ở phiếu #{$loanId} nên chưa tạo được phiếu mới."]);
        $this->get(route('personal.borrowing.create'))->assertRedirect(route('personal.borrowing.show', $loanId))->assertSessionHasErrors('request');
        $this->get(route('borrower.home'))->assertOk()->assertSee('Bạn còn nợ thiết bị ở phiếu');
        self::assertSame(1, DB::table('borrow_requests')->count());

        DB::table('borrow_debts')->update(['settled_by' => $this->staff->id, 'settled_at' => now('UTC')]);
        $this->get(route('personal.borrowing.create'))->assertOk();
        $this->submit()->assertSessionHasNoErrors();
        self::assertSame(2, DB::table('borrow_requests')->count());
    }
}
