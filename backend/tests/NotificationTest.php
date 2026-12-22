<?php

namespace Tests;

use App\Models\User;
use App\Support\WebNotifier;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class NotificationTest extends TestCase
{
    private User $staff;
    private User $borrower;
    private int $typeId;
    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        config(['notice.enabled' => false]);
        Mail::fake();
        $this->staff = $this->user('staff');
        $this->borrower = $this->user('borrower');
        $roomId = DB::table('rooms')->insertGetId(['code' => (string) Str::ulid(), 'name' => 'Phòng thử']);
        $this->locationId = DB::table('locations')->insertGetId(['room_id' => $roomId, 'code' => 'A', 'name' => 'Tủ thử']);
        $this->typeId = DB::table('equipment_types')->insertGetId(['code' => 'TB-'.Str::ulid(), 'name' => 'Micro kiểm thử', 'qr_code' => (string) Str::ulid()]);
        DB::table('stock_balances')->insert(['equipment_type_id' => $this->typeId, 'location_id' => $this->locationId, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 5]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        DB::table('roles')->insertOrIgnore(['code' => $role, 'name' => $role]);
        $id = DB::table('users')->insertGetId([
            'role_id' => DB::table('roles')->where('code', $role)->value('id'),
            'login' => (string) Str::ulid(),
            'full_name' => 'Người dùng thử',
            'password_hash' => Hash::make('mat-khau-chi-danh-cho-test'),
            'is_active' => true,
        ]);

        return User::findOrFail($id);
    }

    private function request(string $status, int $dueInHours = 48, int $quantity = 1): int
    {
        $due = now('UTC')->addHours($dueInHours);
        $reviewed = $status !== 'submitted';
        $id = DB::table('borrow_requests')->insertGetId([
            'borrower_id' => $this->borrower->id,
            'pickup_at' => $due->copy()->subHours(3),
            'due_at' => $due,
            'purpose' => 'practice',
            'purpose_confirmed_at' => now('UTC'),
            'status' => $status,
            'submitted_at' => now('UTC'),
            'reviewed_by' => $reviewed ? $this->staff->id : null,
            'reviewed_at' => $reviewed ? now('UTC') : null,
        ]);
        DB::table('borrow_request_items')->insert(['request_id' => $id, 'equipment_type_id' => $this->typeId, 'source_location_id' => $this->locationId, 'quantity' => $quantity]);

        return $id;
    }

    private function loan(int $dueInHours): int
    {
        $id = $this->request('handed_over', $dueInHours);
        DB::table('handovers')->insert(['request_id' => $id, 'handed_by' => $this->staff->id, 'received_by' => $this->borrower->id, 'handed_at' => now('UTC'), 'status' => 'handed_over']);

        return $id;
    }

    private function notices(?User $user = null): Collection
    {
        return DB::table('notifications')->where('user_id', ($user ?? $this->borrower)->id)->orderBy('id')->get();
    }

    public function test_approve_and_reject_each_create_one_notice_for_the_borrower(): void
    {
        $approved = $this->request('submitted');
        $rejected = $this->request('submitted');
        $this->actingAs($this->staff)->post("/borrowing/{$approved}/approve")->assertSessionHasNoErrors();
        $this->post("/borrowing/{$rejected}/reject", ['rejection_reason' => 'Trùng lịch phòng'])->assertSessionHasNoErrors();
        $this->post("/borrowing/{$approved}/approve")->assertSessionHasErrors('request');

        $notices = $this->notices();
        self::assertSame(['approved', 'rejected'], $notices->pluck('kind')->all());
        self::assertSame("Phiếu #{$approved} đã được duyệt", $notices[0]->title);
        self::assertStringContainsString('Hẹn nhận lúc', $notices[0]->body);
        self::assertSame("Phiếu #{$rejected} bị từ chối", $notices[1]->title);
        self::assertStringContainsString('Trùng lịch phòng', $notices[1]->body);
        self::assertSame("/muon-thiet-bi/phieu/{$approved}", $notices[0]->url);
        self::assertCount(0, $this->notices($this->staff));
    }

    public function test_failed_approval_creates_nothing_and_long_reason_does_not_break(): void
    {
        $id = $this->request('submitted', 48, 99);
        $this->actingAs($this->staff)->post("/borrowing/{$id}/approve")->assertSessionHasErrors('request');
        self::assertCount(0, $this->notices());

        $this->post("/borrowing/{$id}/reject", ['rejection_reason' => str_repeat('Rất dài. ', 50)])->assertSessionHasNoErrors();
        self::assertLessThanOrEqual(255, mb_strlen($this->notices()->first()->body));
    }

    public function test_reminders_create_one_notice_per_kind_even_without_email(): void
    {
        $soon = $this->loan(5);
        $late = $this->loan(-5);
        $this->loan(72);

        Artisan::call('borrowing:remind');
        Artisan::call('borrowing:remind');

        self::assertSame(["Phiếu #{$soon} sắp đến hạn trả", "Phiếu #{$late} đã quá hạn trả"], $this->notices()->pluck('title')->all());
        self::assertSame(0, DB::table('borrow_reminders')->count());
        Mail::assertNothingSent();

        config(['notice.enabled' => true]);
        DB::table('users')->where('id', $this->borrower->id)->update(['email' => 'nguoi.muon@example.com']);
        Artisan::call('borrowing:remind');
        self::assertCount(2, $this->notices());
        Mail::assertSentCount(2);
    }

    public function test_bell_shows_only_own_notices_and_unread_count(): void
    {
        foreach (range(1, 12) as $n) {
            WebNotifier::push($this->borrower->id, 'approved', "Tin số {$n}.", '/muon-thiet-bi');
        }
        $other = $this->user('borrower');
        WebNotifier::push($other->id, 'approved', 'Tin của người khác', '/muon-thiet-bi');

        $this->actingAs($this->borrower)->get('/muon-thiet-bi')->assertOk()
            ->assertSee('aria-label="Thông báo, 12 chưa đọc"', false)
            ->assertSeeInOrder(['Tin số 12.', 'Tin số 3.'])
            ->assertDontSee('Tin số 2.')
            ->assertDontSee('Tin của người khác');
        $this->actingAs($this->staff)->get('/dashboard')->assertOk()
            ->assertSee('aria-label="Thông báo"', false)
            ->assertSee('Chưa có thông báo')
            ->assertDontSee('Đọc hết');
    }

    public function test_opening_a_notice_marks_only_that_one_and_redirects(): void
    {
        WebNotifier::push($this->borrower->id, 'approved', 'Tin một', '/muon-thiet-bi/phieu');
        WebNotifier::push($this->borrower->id, 'approved', 'Tin hai', '/muon-thiet-bi');
        [$first, $second] = $this->notices()->pluck('id')->all();

        $this->actingAs($this->user('borrower'))->get("/thong-bao/{$first}")->assertNotFound();
        self::assertNull($this->notices()->first()->read_at);

        $this->actingAs($this->borrower)->get("/thong-bao/{$first}")->assertRedirect('/muon-thiet-bi/phieu');
        self::assertNotNull(DB::table('notifications')->where('id', $first)->value('read_at'));
        self::assertNull(DB::table('notifications')->where('id', $second)->value('read_at'));
    }

    public function test_read_all_affects_only_own_notices(): void
    {
        $other = $this->user('borrower');
        WebNotifier::push($this->borrower->id, 'approved', 'Tin một', '/muon-thiet-bi');
        WebNotifier::push($other->id, 'approved', 'Tin khác', '/muon-thiet-bi');

        $this->actingAs($this->borrower)->from('/muon-thiet-bi')->post('/thong-bao/doc-het')->assertRedirect('/muon-thiet-bi');
        self::assertNotNull($this->notices()->first()->read_at);
        self::assertNull($this->notices($other)->first()->read_at);
        $this->get('/muon-thiet-bi')->assertSee('aria-label="Thông báo"', false)->assertDontSee('Đọc hết');
    }

    public function test_prune_removes_only_notices_older_than_ninety_days(): void
    {
        WebNotifier::push($this->borrower->id, 'approved', 'Tin cũ', '/muon-thiet-bi');
        WebNotifier::push($this->borrower->id, 'approved', 'Tin còn hạn', '/muon-thiet-bi');
        [$old, $kept] = $this->notices()->pluck('id')->all();
        DB::table('notifications')->where('id', $old)->update(['created_at' => now('UTC')->subDays(91)]);
        DB::table('notifications')->where('id', $kept)->update(['created_at' => now('UTC')->subDays(89)]);

        self::assertSame(0, Artisan::call('notifications:prune'));
        self::assertSame([$kept], $this->notices()->pluck('id')->all());
    }

    public function test_notices_do_not_count_as_history_when_revoking(): void
    {
        $invitation = DB::table('registration_invitations')->insertGetId(['school_code' => 'DHSV96000077', 'email' => 'thu.hoi@example.com', 'account_type' => 'student', 'user_id' => $this->borrower->id, 'used_at' => now('UTC')]);
        WebNotifier::push($this->borrower->id, 'approved', 'Tin', '/muon-thiet-bi');

        $this->actingAs($this->staff)->post("/accounts/{$invitation}/revoke", ['user_id' => $this->borrower->id])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('users', ['id' => $this->borrower->id]);
        self::assertCount(0, $this->notices());
    }
}
