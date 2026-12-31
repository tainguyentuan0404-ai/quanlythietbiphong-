<?php

namespace Tests;

use App\EquipmentStock;
use App\Models\User;
use App\Support\BorrowActivityFormatter;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require_once __DIR__.'/CreatesCategories.php';

class BorrowingMaintenanceTest extends TestCase
{
    use CreatesCategories;

    private User $staff;
    private User $borrower;
    private int $equipmentTypeId;
    private int $locationId;
    private int $roomId;
    private int $balanceId;
    private bool $inTransaction = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-22 09:00', 'Asia/Ho_Chi_Minh'));
        self::assertTrue(app()->environment('testing'));
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->inTransaction = true;

        $this->staff = $this->user('staff');
        $this->borrower = $this->user('borrower');
        $this->roomId = $roomId = DB::table('rooms')->insertGetId([
            'code' => (string) Str::ulid(),
            'name' => 'Phòng thử nghiệm',
        ]);
        $this->locationId = DB::table('locations')->insertGetId([
            'room_id' => $roomId,
            'code' => 'A',
            'name' => 'Tủ thử nghiệm',
        ]);
        $this->equipmentTypeId = DB::table('equipment_types')->insertGetId([
            'code' => 'TB-'.strtr(strtoupper((string) Str::ulid()), '0123456789', 'ABCDEFGHIJ'),
            'name' => 'Thiết bị kiểm thử',
            'qr_code' => (string) Str::ulid(),
        ]);
        $this->balanceId = DB::table('stock_balances')->insertGetId([
            'equipment_type_id' => $this->equipmentTypeId,
            'location_id' => $this->locationId,
            'physical_condition' => 'good',
            'use_state' => 'ready',
            'quantity' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->inTransaction) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function user(string $role): User
    {
        DB::table('roles')->insertOrIgnore(['code' => $role, 'name' => $role]);
        $id = DB::table('users')->insertGetId([
            'role_id' => DB::table('roles')->where('code', $role)->value('id'),
            'login' => (string) Str::ulid(),
            'full_name' => 'Người dùng '.$role,
            'password_hash' => Hash::make('mat-khau-chi-danh-cho-test'),
            'is_active' => true,
        ]);

        return User::findOrFail($id);
    }

    private function createBorrowRequest(
        int $borrowerId,
        ?Carbon $submittedAt = null,
        string $status = 'submitted',
        ?Carbon $dueAt = null,
        ?Carbon $pickupAt = null,
        int $quantity = 1
    ): int
    {
        $now = now('UTC');
        $dueAt = $dueAt ?? $now->copy()->addHours(4);
        $pickupAt = $pickupAt ?? $dueAt->copy()->subHours(3);
        $reviewed = in_array($status, ['approved', 'handed_over'], true);
        $requestId = DB::table('borrow_requests')->insertGetId([
            'borrower_id' => $borrowerId,
            'pickup_at' => $pickupAt,
            'due_at' => $dueAt,
            'purpose' => 'practice',
            'purpose_confirmed_at' => $now,
            'status' => $status,
            'submitted_at' => $submittedAt ?? $now,
            'reviewed_by' => $reviewed ? $this->staff->id : null,
            'reviewed_at' => $reviewed ? $now : null,
        ]);
        DB::table('borrow_request_items')->insert([
            'request_id' => $requestId,
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => $quantity,
        ]);

        return $requestId;
    }

    private function createHandover(int $requestId, int $borrowerId): int
    {
        return DB::table('handovers')->insertGetId([
            'request_id' => $requestId,
            'handed_by' => $this->staff->id,
            'received_by' => $borrowerId,
            'handed_at' => now('UTC'),
            'status' => 'handed_over',
        ]);
    }

    private function createHandoverItem(
        int $handoverId,
        int $requestId,
        string $condition = 'Tốt, đầy đủ phụ kiện',
        int $quantity = 1
    ): int
    {
        $requestItemId = DB::table('borrow_request_items')
            ->where('request_id', $requestId)
            ->value('id');

        return DB::table('handover_items')->insertGetId([
            'handover_id' => $handoverId,
            'request_item_id' => $requestItemId,
            'source_balance_id' => $this->balanceId,
            'quantity' => $quantity,
            'condition_at_handover' => $condition,
        ]);
    }

    private function createReturnRequest(int $handoverId, ?int $requesterId = null): int
    {
        return DB::table('return_records')->insertGetId([
            'handover_id' => $handoverId,
            'requested_by' => $requesterId ?? $this->borrower->id,
            'requested_at' => now('UTC'),
            'status' => 'requested',
        ]);
    }

    private function createConfirmedMissingReturn(int $quantity): array
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: $quantity);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: $quantity);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $returnRecordId = $this->createReturnRequest($handoverId);
        $this->actingAs($this->staff)
            ->post(route('borrowing.return.receive.store', $requestId), [
                'items' => [[
                    'handover_item_id' => $handoverItemId,
                    'good_quantity' => 0,
                    'damaged_quantity' => 0,
                    'missing_quantity' => $quantity,
                ]],
                'debt_due_date' => '2026-12-29',
                'commitment_note' => 'Mua trả đúng loại.',
            ])
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');
        $returnItemId = (int) DB::table('return_items')
            ->where('return_record_id', $returnRecordId)
            ->value('id');
        $lossCaseId = (int) DB::table('loss_cases')
            ->where('return_item_id', $returnItemId)
            ->value('id');

        return [
            'request_id' => $requestId,
            'return_record_id' => $returnRecordId,
            'return_item_id' => $returnItemId,
            'loss_case_id' => $lossCaseId,
        ];
    }

    private function borrowingPayload(array $items): array
    {
        $pickupAt = now('Asia/Ho_Chi_Minh')->addDay()->startOfMinute();

        return [
            'token' => (string) Str::ulid(),
            'pickup_at' => $pickupAt->format('Y-m-d\TH:i'),
            'due_at' => $pickupAt->copy()->addHours(2)->format('Y-m-d\TH:i'),
            'purpose' => 'practice',
            'purpose_confirmed' => '1',
            'usage_room_id' => $this->roomId,
            'session_start_at' => $pickupAt->copy()->addMinutes(30)->format('Y-m-d\TH:i'),
            'session_end_at' => $pickupAt->copy()->addMinutes(90)->format('Y-m-d\TH:i'),
            'items' => $items,
        ];
    }

    public function test_borrower_sees_only_own_requests_and_empty_state(): void
    {
        $this->actingAs($this->borrower)
            ->get('/borrowing')
            ->assertOk()
            ->assertSee('Chưa có phiếu mượn phù hợp');

        $otherBorrower = $this->user('borrower');
        $ownRequestId = $this->createBorrowRequest($this->borrower->id);
        $otherRequestId = $this->createBorrowRequest($otherBorrower->id);

        $this->actingAs($this->borrower)
            ->get('/borrowing')
            ->assertOk()
            ->assertViewHas('requests', function ($requests) use ($ownRequestId, $otherRequestId) {
                return $requests->pluck('id')->all() === [$ownRequestId]
                    && !$requests->pluck('id')->contains($otherRequestId);
            });
    }

    public function test_searches_by_request_id_borrower_and_equipment_and_filters_submission_dates(): void
    {
        $from = now('Asia/Ho_Chi_Minh')->subDays(3)->startOfDay()->utc();
        $to = now('Asia/Ho_Chi_Minh')->subDay()->endOfDay()->utc();
        $firstId = $this->createBorrowRequest($this->borrower->id, $from->copy());
        $lastId = $this->createBorrowRequest($this->borrower->id, $to->copy());
        $outsideId = $this->createBorrowRequest($this->borrower->id, $from->copy()->subSecond());

        $this->actingAs($this->borrower)
            ->get('/borrowing?q='.rawurlencode('Thiết bị kiểm thử'))
            ->assertOk()
            ->assertViewHas('requests', function ($requests) use ($firstId, $lastId, $outsideId) {
                return $requests->total() === 3
                    && $requests->getCollection()->pluck('id')->contains($firstId)
                    && $requests->getCollection()->pluck('id')->contains($lastId)
                    && $requests->getCollection()->pluck('id')->contains($outsideId);
            });

        $this->get('/borrowing?q='.rawurlencode((string) $firstId))
            ->assertOk()
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 1
                && (int) $requests->getCollection()->first()->id === $firstId);

        $this->get('/borrowing?q='.rawurlencode('Người dùng borrower'))
            ->assertOk()
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 3);

        $fromDate = $from->copy()->tz('Asia/Ho_Chi_Minh')->toDateString();
        $toDate = $to->copy()->tz('Asia/Ho_Chi_Minh')->toDateString();
        $this->get('/borrowing?from='.$fromDate.'&to='.$toDate)
            ->assertOk()
            ->assertViewHas('requests', function ($requests) use ($firstId, $lastId, $outsideId) {
                $ids = $requests->getCollection()->pluck('id');
                return $requests->total() === 2
                    && $ids->contains($firstId)
                    && $ids->contains($lastId)
                    && !$ids->contains($outsideId);
            });
    }

    public function test_status_counts_and_returned_filter_use_confirmed_return_records(): void
    {
        $this->createBorrowRequest($this->borrower->id);
        $this->createBorrowRequest($this->borrower->id, status: 'approved');

        $activeId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $activeHandoverId = $this->createHandover($activeId, $this->borrower->id);
        DB::table('return_records')->insert([
            'handover_id' => $activeHandoverId,
            'requested_by' => $this->borrower->id,
            'requested_at' => now('UTC'),
            'received_by' => null,
            'received_at' => null,
            'status' => 'requested',
        ]);

        $overdueId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'handed_over',
            dueAt: now('UTC')->subHour()
        );
        $this->createHandover($overdueId, $this->borrower->id);

        $returnedId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $returnedHandoverId = $this->createHandover($returnedId, $this->borrower->id);
        DB::table('return_records')->insert([
            'handover_id' => $returnedHandoverId,
            'requested_by' => $this->borrower->id,
            'requested_at' => now('UTC')->subMinute(),
            'received_by' => $this->staff->id,
            'received_at' => now('UTC'),
            'status' => 'confirmed',
        ]);

        $this->actingAs($this->borrower)
            ->get('/borrowing?status=returned')
            ->assertOk()
            ->assertSee('Đã trả')
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 1
                && (int) $requests->getCollection()->first()->id === $returnedId)
            ->assertViewHas('pendingCount', 1)
            ->assertViewHas('approvedCount', 1)
            ->assertViewHas('activeCount', 1)
            ->assertViewHas('returnedCount', 1)
            ->assertViewHas('overdueCount', 1);

        $this->get('/borrowing?status=handed_over')
            ->assertOk()
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 1
                && (int) $requests->getCollection()->first()->id === $activeId);

        $this->get('/borrowing?status=overdue')
            ->assertOk()
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 1
                && (int) $requests->getCollection()->first()->id === $overdueId);
    }

    public function test_overdue_filter_respects_on_time_return_requests_and_confirmation(): void
    {
        $now = now('UTC');
        $unrequestedOverdueId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'handed_over',
            dueAt: $now->copy()->subHours(3)
        );
        $this->createHandover($unrequestedOverdueId, $this->borrower->id);

        $onTimePendingId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'handed_over',
            dueAt: $now->copy()->subHours(2)
        );
        $onTimeHandoverId = $this->createHandover($onTimePendingId, $this->borrower->id);
        $onTimeReturnId = $this->createReturnRequest($onTimeHandoverId);
        DB::table('return_records')->where('id', $onTimeReturnId)->update([
            'requested_at' => $now->copy()->subHours(2)->subMinute(),
        ]);

        $latePendingId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'handed_over',
            dueAt: $now->copy()->subHours(2)
        );
        $lateHandoverId = $this->createHandover($latePendingId, $this->borrower->id);
        $lateReturnId = $this->createReturnRequest($lateHandoverId);
        DB::table('return_records')->where('id', $lateReturnId)->update([
            'requested_at' => $now->copy()->subHours(2)->addMinute(),
        ]);

        $confirmedOverdueId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'handed_over',
            dueAt: $now->copy()->subHours(4)
        );
        $confirmedHandoverId = $this->createHandover($confirmedOverdueId, $this->borrower->id);
        $confirmedReturnId = $this->createReturnRequest($confirmedHandoverId);
        DB::table('return_records')->where('id', $confirmedReturnId)->update([
            'received_by' => $this->staff->id,
            'received_at' => $now,
            'status' => 'confirmed',
        ]);

        $this->actingAs($this->staff)
            ->get('/borrowing?status=overdue')
            ->assertOk()
            ->assertViewHas('overdueCount', 2)
            ->assertViewHas('onTimePendingReturnCount', 1)
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 2
                && $requests->getCollection()->pluck('id')->contains($unrequestedOverdueId)
                && $requests->getCollection()->pluck('id')->contains($latePendingId)
                && !$requests->getCollection()->pluck('id')->contains($onTimePendingId)
                && !$requests->getCollection()->pluck('id')->contains($confirmedOverdueId))
            ->assertSee('Quá hạn')
            ->assertSee(route('borrowing.show', $latePendingId));

        $this->get(route('borrowing.show', $onTimePendingId))
            ->assertOk()
            ->assertSee('Yêu cầu trả đã gửi đúng hạn')
            ->assertSee('chưa tính quá hạn');
    }

    public function test_borrowing_list_is_paginated_and_keeps_search_filters(): void
    {
        $from = now('UTC')->subYear()->toDateString();
        for ($i = 0; $i < 16; $i++) {
            $this->createBorrowRequest($this->borrower->id, now('UTC')->addSeconds($i));
        }

        $this->actingAs($this->borrower)
            ->get('/borrowing?q=borrower&from='.$from.'&page=1')
            ->assertOk()
            ->assertViewHas('requests', function ($requests) use ($from) {
                $nextPageUrl = $requests->url(2);
                return $requests->total() === 16
                    && $requests->count() === 15
                    && $requests->currentPage() === 1
                    && str_contains($nextPageUrl, 'q=borrower')
                    && str_contains($nextPageUrl, 'from='.$from);
            });

        $this->get('/borrowing?q=borrower&from='.$from.'&page=2')
            ->assertOk()
            ->assertViewHas('requests', fn ($requests) => $requests->total() === 16
                && $requests->count() === 1
                && $requests->currentPage() === 2);
    }

    public function test_borrower_detail_url_is_scoped_but_staff_can_view_other_borrowers(): void
    {
        $ownRequestId = $this->createBorrowRequest($this->borrower->id);
        $otherBorrower = $this->user('borrower');
        $otherRequestId = $this->createBorrowRequest($otherBorrower->id);

        $this->actingAs($this->borrower)
            ->get('/borrowing/'.$ownRequestId)
            ->assertRedirect(route('personal.borrowing.show', $ownRequestId));

        $this->get(route('personal.borrowing.show', $ownRequestId))
            ->assertOk()
            ->assertSee('Chi tiết phiếu mượn')
            ->assertSee('Thiết bị kiểm thử')
            ->assertSee('Phòng thử nghiệm / Tủ thử nghiệm');

        $this->get('/borrowing/'.$otherRequestId)->assertNotFound();
        $this->get(route('personal.borrowing.show', $otherRequestId))->assertNotFound();
        $this->actingAs($this->staff)->get('/borrowing/'.$otherRequestId)->assertOk();
    }

    public function test_detail_displays_handover_return_and_request_activity_history(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $requestItemId = DB::table('borrow_request_items')
            ->where('request_id', $requestId)
            ->value('id');
        $handoverItemId = DB::table('handover_items')->insertGetId([
            'handover_id' => $handoverId,
            'request_item_id' => $requestItemId,
            'source_balance_id' => $this->balanceId,
            'quantity' => 1,
            'condition_at_handover' => 'Tốt, đầy đủ phụ kiện',
        ]);
        $returnRecordId = DB::table('return_records')->insertGetId([
            'handover_id' => $handoverId,
            'requested_by' => $this->borrower->id,
            'requested_at' => now('UTC')->subMinutes(5),
            'received_by' => $this->staff->id,
            'received_at' => now('UTC'),
            'status' => 'confirmed',
        ]);
        DB::table('return_items')->insert([
            'return_record_id' => $returnRecordId,
            'handover_item_id' => $handoverItemId,
            'good_quantity' => 1,
            'damaged_quantity' => 0,
            'missing_quantity' => 0,
            'destination_location_id' => $this->locationId,
        ]);
        DB::table('activity_logs')->insert([
            [
                'actor_id' => $this->borrower->id,
                'subject_type' => 'borrow_request',
                'subject_id' => $requestId,
                'action' => 'submit',
                'details_json' => json_encode(['purpose' => 'practice'], JSON_THROW_ON_ERROR),
                'happened_at' => now('UTC')->subMinutes(10),
            ],
            [
                'actor_id' => $this->staff->id,
                'subject_type' => 'handover',
                'subject_id' => $handoverId,
                'action' => 'handover',
                'details_json' => null,
                'happened_at' => now('UTC')->subMinutes(5),
            ],
            [
                'actor_id' => $this->staff->id,
                'subject_type' => 'return_record',
                'subject_id' => $returnRecordId,
                'action' => 'return',
                'details_json' => null,
                'happened_at' => now('UTC'),
            ],
        ]);

        $this->actingAs($this->borrower)
            ->get('/borrowing/'.$requestId)
            ->assertRedirect(route('personal.borrowing.show', $requestId));

        $this->get(route('personal.borrowing.show', $requestId))
            ->assertOk()
            ->assertSee('Thiết bị kiểm thử')
            ->assertSee('Đã trả')
            ->assertSee('Tốt, đầy đủ phụ kiện')
            ->assertSee('Đã xác nhận trả')
            ->assertSee('Người dùng staff')
            ->assertSee('Vị trí nhập lại')
            ->assertSee('Gửi phiếu')
            ->assertSee('Bàn giao thiết bị')
            ->assertSee('Xử lý trả thiết bị')
            ->assertSee('Thực hành')
            ->assertSee('Mục đích mượn: Thực hành')
            ->assertSee('class="activity-kv-list"', false)
            ->assertDontSee('purpose: practice')
            ->assertDontSee('·');
    }

    public function test_borrower_can_submit_multi_item_request_without_stock_decrement(): void
    {
        $secondEquipmentId = DB::table('equipment_types')->insertGetId([
            'code' => 'TB-'.strtoupper((string) Str::ulid()),
            'name' => 'Thiết bị thứ hai',
            'qr_code' => (string) Str::ulid(),
        ]);
        DB::table('stock_balances')->insert([
            'equipment_type_id' => $secondEquipmentId,
            'location_id' => $this->locationId,
            'physical_condition' => 'good',
            'use_state' => 'ready',
            'quantity' => 3,
        ]);

        $this->actingAs($this->borrower)
            ->get('/borrowing/create')
            ->assertOk()
            ->assertSee('Đăng ký mượn thiết bị')
            ->assertViewHas('availability', fn ($availability) => $availability[$this->equipmentTypeId.':'.$this->locationId] === 1
                && $availability[$secondEquipmentId.':'.$this->locationId] === 3);

        $payload = $this->borrowingPayload([
            [
                'equipment_type_id' => $this->equipmentTypeId,
                'source_location_id' => $this->locationId,
                'quantity' => 1,
            ],
            [
                'equipment_type_id' => $secondEquipmentId,
                'source_location_id' => $this->locationId,
                'quantity' => 2,
            ],
        ]);
        $payload['purpose'] = 'teaching';
        $payload['borrower_id'] = $this->staff->id;

        $this->post('/borrowing', $payload)
            ->assertRedirect(route('borrowing.index'))
            ->assertSessionHas('status', 'Đã gửi phiếu đăng ký mượn thiết bị.');

        $borrowRequest = DB::table('borrow_requests')->where('borrower_id', $this->borrower->id)->first();
        $this->assertNotNull($borrowRequest);
        $this->assertSame('submitted', $borrowRequest->status);
        $this->assertSame('teaching', $borrowRequest->purpose);
        $this->assertNotNull($borrowRequest->purpose_confirmed_at);
        $this->assertSame(
            $payload['pickup_at'],
            Carbon::parse($borrowRequest->pickup_at, 'UTC')->tz('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i')
        );
        $this->assertSame($this->borrower->id, (int) $borrowRequest->borrower_id);
        $this->assertEqualsCanonicalizing(
            [
                $this->equipmentTypeId.':'.$this->locationId.':1',
                $secondEquipmentId.':'.$this->locationId.':2',
            ],
            DB::table('borrow_request_items')
                ->where('request_id', $borrowRequest->id)
                ->get()
                ->map(fn ($item) => $item->equipment_type_id.':'.$item->source_location_id.':'.$item->quantity)
                ->all()
        );
        $this->assertSame(1, (int) DB::table('stock_balances')
            ->where('equipment_type_id', $this->equipmentTypeId)
            ->where('location_id', $this->locationId)
            ->value('quantity'));
        $this->assertSame(3, (int) DB::table('stock_balances')
            ->where('equipment_type_id', $secondEquipmentId)
            ->where('location_id', $this->locationId)
            ->value('quantity'));
    }

    public function test_borrowing_form_issues_token_and_validation_retry_keeps_it(): void
    {
        $this->actingAs($this->staff)->get('/borrowing/create')->assertOk()->assertSee('class="page-narrow"', false);
        $form = $this->actingAs($this->borrower)->get('/borrowing/create')->assertOk()->assertSee('class="page-narrow"', false);
        $token = $form->viewData('token');
        self::assertTrue(Str::isUlid($token));
        $nextForm = $this->get('/borrowing/create')->assertOk();
        self::assertNotSame($token, $nextForm->viewData('token'));

        $payload = $this->borrowingPayload([[
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 2,
        ]]);
        $payload['token'] = $token;

        $this->from('/borrowing/create')
            ->post('/borrowing', $payload)
            ->assertRedirect('/borrowing/create')
            ->assertSessionHasErrors('items.0.quantity');
        $this->get('/borrowing/create')
            ->assertOk()
            ->assertViewHas('token', $token);

        $payload['items'][0]['quantity'] = 1;
        $this->post('/borrowing', $payload)
            ->assertRedirect(route('borrowing.index'))
            ->assertSessionHas('status', 'Đã gửi phiếu đăng ký mượn thiết bị.');

        self::assertSame(1, DB::table('borrow_requests')->where('borrower_id', $this->borrower->id)->count());
        self::assertSame(1, DB::table('borrow_request_items')->count());
    }

    public function test_replaying_same_borrow_submission_token_creates_one_request_and_item(): void
    {
        $payload = $this->borrowingPayload([[
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 1,
        ]]);
        $this->actingAs($this->borrower)
            ->post('/borrowing', $payload)
            ->assertRedirect(route('borrowing.index'));

        $requestId = (int) DB::table('activity_logs')
            ->where('actor_id', $this->borrower->id)
            ->where('subject_type', 'borrow_request')
            ->where('action', 'submit')
            ->where('details_json->token', strtoupper($payload['token']))
            ->value('subject_id');
        self::assertGreaterThan(0, $requestId);

        $this->post('/borrowing', $payload)
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status', 'Yêu cầu này đã được ghi nhận trước đó.');

        self::assertSame(1, DB::table('borrow_requests')->where('borrower_id', $this->borrower->id)->count());
        self::assertSame(1, DB::table('borrow_request_items')->where('request_id', $requestId)->count());
        self::assertSame(1, DB::table('activity_logs')
            ->where('actor_id', $this->borrower->id)
            ->where('subject_type', 'borrow_request')
            ->where('action', 'submit')
            ->where('details_json->token', strtoupper($payload['token']))
            ->count());
    }

    public function test_borrow_submission_uses_user_row_lock_and_repeated_post_remains_idempotent(): void
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });

        $payload = $this->borrowingPayload([[
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 1,
        ]]);
        $this->actingAs($this->borrower)
            ->post('/borrowing', $payload)
            ->assertRedirect(route('borrowing.index'));
        $this->post('/borrowing', $payload)->assertRedirect();

        self::assertTrue(collect($queries)->contains(fn ($sql) =>
            str_contains($sql, 'from `users`') && str_contains($sql, 'for update')
        ), 'Submission must lock the borrower row to serialize concurrent requests using the same token.');
        self::assertSame(1, DB::table('borrow_requests')->where('borrower_id', $this->borrower->id)->count());
        self::assertSame(1, DB::table('borrow_request_items')->count());
    }

    public function test_same_borrow_token_with_changed_payload_is_rejected_without_overwriting_request(): void
    {
        $payload = $this->borrowingPayload([[
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 1,
        ]]);
        $this->actingAs($this->borrower)
            ->post('/borrowing', $payload)
            ->assertRedirect(route('borrowing.index'));
        $originalRequest = DB::table('borrow_requests')->first();

        $modifiedPayload = $payload;
        $modifiedPayload['purpose'] = 'teaching';
        $this->post('/borrowing', $modifiedPayload)
            ->assertRedirect(route('borrowing.create'))
            ->assertSessionHasErrors('token');

        $freshForm = $this->get('/borrowing/create')->assertOk();
        self::assertNotSame($payload['token'], $freshForm->viewData('token'));
        self::assertSame(1, DB::table('borrow_requests')->count());
        self::assertSame('practice', DB::table('borrow_requests')->where('id', $originalRequest->id)->value('purpose'));
        self::assertSame(1, DB::table('borrow_request_items')->count());
    }

    public function test_independent_borrow_submissions_with_distinct_tokens_create_distinct_requests(): void
    {
        $payload = $this->borrowingPayload([[
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 1,
        ]]);
        $secondPayload = $payload;
        $secondPayload['token'] = (string) Str::ulid();

        $this->actingAs($this->borrower)
            ->post('/borrowing', $payload)
            ->assertRedirect(route('borrowing.index'));
        $this->post('/borrowing', $secondPayload)
            ->assertRedirect(route('borrowing.index'));

        self::assertSame(2, DB::table('borrow_requests')->where('borrower_id', $this->borrower->id)->count());
        self::assertSame(2, DB::table('borrow_request_items')->count());
        self::assertSame(2, DB::table('activity_logs')
            ->where('actor_id', $this->borrower->id)
            ->where('subject_type', 'borrow_request')
            ->where('action', 'submit')
            ->count());
    }

    public function test_store_rejects_duplicate_rows_and_requests_over_available_stock(): void
    {
        DB::table('stock_balances')->insert([
            'equipment_type_id' => $this->equipmentTypeId,
            'location_id' => $this->locationId,
            'physical_condition' => 'damaged',
            'use_state' => 'blocked',
            'quantity' => 5,
        ]);
        $line = [
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 1,
        ];
        $this->actingAs($this->borrower)
            ->get('/borrowing/create')
            ->assertViewHas('availability', fn ($availability) => $availability[$this->equipmentTypeId.':'.$this->locationId] === 1);

        $duplicatePayload = $this->borrowingPayload([$line, $line]);
        $this->post('/borrowing', $duplicatePayload)
            ->assertSessionHasErrors('items.1.source_location_id');

        $excessPayload = $this->borrowingPayload([array_replace($line, ['quantity' => 2])]);
        $this->post('/borrowing', $excessPayload)
            ->assertSessionHasErrors('items.0.quantity');

        $invalidPayload = $this->borrowingPayload([$line]);
        $invalidPayload['purpose'] = 'other';
        $invalidPayload['due_at'] = $invalidPayload['pickup_at'];
        $this->post('/borrowing', $invalidPayload)
            ->assertSessionHasErrors(['purpose', 'due_at']);

        DB::table('equipment_types')->where('id', $this->equipmentTypeId)->update(['is_active' => false]);
        $this->post('/borrowing', $this->borrowingPayload([$line]))
            ->assertSessionHasErrors('items');
        DB::table('equipment_types')->where('id', $this->equipmentTypeId)->update(['is_active' => true]);
        DB::table('locations')->where('id', $this->locationId)->update(['is_active' => false]);
        $this->post('/borrowing', $this->borrowingPayload([$line]))
            ->assertSessionHasErrors('items');

        $this->assertSame(0, DB::table('borrow_requests')
            ->where('borrower_id', $this->borrower->id)
            ->count());
    }

    public function test_staff_can_approve_submitted_request_and_audit_without_changing_stock(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id);
        $initialQuantity = (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity');

        $this->actingAs($this->staff)
            ->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.approve', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');

        $borrowRequest = DB::table('borrow_requests')->where('id', $requestId)->first();
        $this->assertSame('approved', $borrowRequest->status);
        $this->assertSame($this->staff->id, (int) $borrowRequest->reviewed_by);
        $this->assertNotNull($borrowRequest->reviewed_at);
        $this->assertSame($initialQuantity, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $this->staff->id,
            'subject_type' => 'borrow_request',
            'subject_id' => $requestId,
            'action' => 'approve',
        ]);

        $this->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.approve', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHasErrors('request');
        $this->assertSame(1, DB::table('activity_logs')
            ->where('subject_type', 'borrow_request')
            ->where('subject_id', $requestId)
            ->where('action', 'approve')
            ->count());
    }

    public function test_approval_rejects_overlapping_demand_beyond_peak_ready_stock(): void
    {
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 2]);
        $pickupAt = now('UTC')->addDay()->startOfHour();
        $this->createBorrowRequest(
            $this->borrower->id,
            status: 'approved',
            dueAt: $pickupAt->copy()->addHours(2),
            pickupAt: $pickupAt
        );
        $this->createBorrowRequest(
            $this->borrower->id,
            status: 'approved',
            dueAt: $pickupAt->copy()->addHours(2),
            pickupAt: $pickupAt
        );
        $requestId = $this->createBorrowRequest(
            $this->borrower->id,
            dueAt: $pickupAt->copy()->addHours(2),
            pickupAt: $pickupAt
        );

        $this->actingAs($this->staff)
            ->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.approve', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHasErrors('request');

        $this->assertSame('submitted', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
        $this->assertSame(0, DB::table('activity_logs')
            ->where('subject_type', 'borrow_request')
            ->where('subject_id', $requestId)
            ->count());
    }

    public function test_approval_uses_peak_overlap_and_allows_touching_time_intervals(): void
    {
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 2]);
        $pickupAt = now('UTC')->addDay()->startOfHour();
        $this->createBorrowRequest(
            $this->borrower->id,
            status: 'approved',
            dueAt: $pickupAt->copy()->addHour(),
            pickupAt: $pickupAt
        );
        $this->createBorrowRequest(
            $this->borrower->id,
            status: 'approved',
            dueAt: $pickupAt->copy()->addHours(2),
            pickupAt: $pickupAt->copy()->addHour()
        );
        $requestId = $this->createBorrowRequest(
            $this->borrower->id,
            dueAt: $pickupAt->copy()->addHours(2),
            pickupAt: $pickupAt
        );

        $this->actingAs($this->staff)
            ->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.approve', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');

        $this->assertSame('approved', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
    }

    public function test_availability_subtracts_only_approved_loans_in_the_chosen_window(): void
    {
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 4]);
        $pickupAt = now('UTC')->addDay()->startOfHour();
        $approved = $this->createBorrowRequest($this->borrower->id, status: 'approved', dueAt: $pickupAt->copy()->addHours(2), pickupAt: $pickupAt, quantity: 3);
        $this->createBorrowRequest($this->borrower->id, dueAt: $pickupAt->copy()->addHours(2), pickupAt: $pickupAt);
        $key = $this->equipmentTypeId.':'.$this->locationId;
        $local = fn (Carbon $time) => $time->copy()->tz('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i');
        $url = fn (Carbon $from, Carbon $to, array $more = []) => route('borrowing.availability', ['pickup_at' => $local($from), 'due_at' => $local($to)] + $more);

        $this->actingAs($this->borrower);
        $this->getJson($url($pickupAt, $pickupAt->copy()->addHours(2)))->assertOk()->assertJsonPath($key, 1);
        $this->getJson($url($pickupAt->copy()->addHours(2), $pickupAt->copy()->addHours(4)))->assertJsonPath($key, 4);
        $this->getJson($url($pickupAt, $pickupAt->copy()->addHours(2), ['exclude' => $approved]))->assertJsonPath($key, 4);
        $this->getJson($url($pickupAt->copy()->addHours(2), $pickupAt))->assertStatus(422);
    }

    public function test_availability_requires_login(): void
    {
        $this->get(route('borrowing.availability'))->assertRedirect('/login');
    }

    public function test_overlap_refusal_names_the_equipment_and_the_other_requests(): void
    {
        $pickupAt = now('UTC')->addDay()->startOfHour();
        $other = $this->createBorrowRequest($this->borrower->id, status: 'approved', dueAt: $pickupAt->copy()->addHours(2), pickupAt: $pickupAt);
        $requestId = $this->createBorrowRequest($this->borrower->id, dueAt: $pickupAt->copy()->addHours(2), pickupAt: $pickupAt);

        $this->actingAs($this->staff)->post(route('borrowing.approve', $requestId))->assertSessionHasErrors('request');

        $message = session('errors')->first('request');
        $this->assertStringStartsWith('Không đủ thiết bị sẵn sàng trong khoảng thời gian mượn.', $message);
        $this->assertStringContainsString('Thiết bị kiểm thử ở Phòng thử nghiệm / Tủ thử nghiệm còn 1, đã hẹn 1 (phiếu #'.$other.'), phiếu này cần 1.', $message);
    }

    public function test_rejection_requires_a_reason_and_records_review_and_activity(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id);

        $this->actingAs($this->staff)
            ->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.reject', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHasErrors('rejection_reason');

        $this->post(route('borrowing.reject', $requestId), ['rejection_reason' => 'Thiết bị không còn phù hợp.'])
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');

        $borrowRequest = DB::table('borrow_requests')->where('id', $requestId)->first();
        $this->assertSame('rejected', $borrowRequest->status);
        $this->assertSame('Thiết bị không còn phù hợp.', $borrowRequest->rejection_reason);
        $this->assertSame($this->staff->id, (int) $borrowRequest->reviewed_by);
        $this->assertNotNull($borrowRequest->reviewed_at);
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $this->staff->id,
            'subject_type' => 'borrow_request',
            'subject_id' => $requestId,
            'action' => 'reject',
        ]);

        $this->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.reject', $requestId), ['rejection_reason' => 'Lý do khác.'])
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHasErrors('request');
    }

    public function test_cancellation_obeys_owner_staff_and_handover_rules(): void
    {
        $ownRequestId = $this->createBorrowRequest($this->borrower->id);
        $this->actingAs($this->borrower)
            ->from(route('borrowing.show', $ownRequestId))
            ->post(route('borrowing.cancel', $ownRequestId))
            ->assertRedirect(route('borrowing.show', $ownRequestId))
            ->assertSessionHas('status');
        $this->assertSame('cancelled', DB::table('borrow_requests')->where('id', $ownRequestId)->value('status'));
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $this->borrower->id,
            'subject_type' => 'borrow_request',
            'subject_id' => $ownRequestId,
            'action' => 'cancel',
        ]);
        $this->from(route('borrowing.show', $ownRequestId))
            ->post(route('borrowing.cancel', $ownRequestId))
            ->assertRedirect(route('borrowing.show', $ownRequestId))
            ->assertSessionHasErrors('request');

        $approvedRequestId = $this->createBorrowRequest($this->borrower->id, status: 'approved');
        $this->actingAs($this->borrower)
            ->from(route('borrowing.show', $approvedRequestId))
            ->post(route('borrowing.cancel', $approvedRequestId))
            ->assertRedirect(route('borrowing.show', $approvedRequestId))
            ->assertSessionHasErrors('request');
        $this->assertSame('approved', DB::table('borrow_requests')->where('id', $approvedRequestId)->value('status'));

        $this->actingAs($this->staff)
            ->from(route('borrowing.show', $approvedRequestId))
            ->post(route('borrowing.cancel', $approvedRequestId))
            ->assertRedirect(route('borrowing.show', $approvedRequestId))
            ->assertSessionHas('status');
        $this->assertSame('cancelled', DB::table('borrow_requests')->where('id', $approvedRequestId)->value('status'));

        $otherBorrower = $this->user('borrower');
        $otherRequestId = $this->createBorrowRequest($otherBorrower->id);
        $this->actingAs($this->borrower)
            ->post(route('borrowing.cancel', $otherRequestId))
            ->assertNotFound();

        $handedOverRequestId = $this->createBorrowRequest($this->borrower->id, status: 'approved');
        $this->createHandover($handedOverRequestId, $this->borrower->id);
        $this->actingAs($this->staff)
            ->from(route('borrowing.show', $handedOverRequestId))
            ->post(route('borrowing.cancel', $handedOverRequestId))
            ->assertRedirect(route('borrowing.show', $handedOverRequestId))
            ->assertSessionHasErrors('request');
        $this->assertSame('approved', DB::table('borrow_requests')->where('id', $handedOverRequestId)->value('status'));
    }

    public function test_staff_handover_updates_request_stock_movement_and_equipment_stock(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'approved');
        $requestItem = DB::table('borrow_request_items')->where('request_id', $requestId)->first();
        $payload = [
            'items' => [[
                'request_item_id' => $requestItem->id,
                'condition_at_handover' => 'Tốt, đầy đủ phụ kiện.',
            ]],
        ];

        $this->actingAs($this->staff)
            ->get(route('borrowing.handover.create', $requestId))
            ->assertOk()
            ->assertSee($this->borrower->full_name)
            ->assertSee('Tồn tốt, sẵn sàng hiện tại');

        $this->post(route('borrowing.handover.store', $requestId), $payload)
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');

        $handover = DB::table('handovers')->where('request_id', $requestId)->first();
        $this->assertNotNull($handover);
        $this->assertSame($this->staff->id, (int) $handover->handed_by);
        $this->assertSame($this->borrower->id, (int) $handover->received_by);
        $this->assertSame('handed_over', $handover->status);
        $this->assertNotNull($handover->handed_at);

        $handoverItem = DB::table('handover_items')->where('handover_id', $handover->id)->first();
        $this->assertSame((int) $requestItem->id, (int) $handoverItem->request_item_id);
        $this->assertSame($this->balanceId, (int) $handoverItem->source_balance_id);
        $this->assertSame(1, (int) $handoverItem->quantity);
        $this->assertSame('Tốt, đầy đủ phụ kiện.', $handoverItem->condition_at_handover);
        $this->assertSame('handed_over', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
        $this->assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));

        $this->assertDatabaseHas('stock_movements', [
            'from_balance_id' => $this->balanceId,
            'to_balance_id' => null,
            'quantity' => 1,
            'event_kind' => 'handover',
            'handover_item_id' => $handoverItem->id,
            'actor_id' => $this->staff->id,
            'idempotency_key' => 'handover-'.$handoverItem->id,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $this->staff->id,
            'subject_type' => 'handover',
            'subject_id' => $handover->id,
            'action' => 'handover',
        ]);

        $equipmentStock = EquipmentStock::byLocation()
            ->where('e.id', $this->equipmentTypeId)
            ->where('l.id', $this->locationId)
            ->first();
        $this->assertSame(0, (int) $equipmentStock->on_site);
        $this->assertSame(0, (int) $equipmentStock->ready);
        $this->assertSame(1, (int) $equipmentStock->loaned);
    }

    public function test_approval_rechecks_equipment_location_and_room_activity(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id);
        DB::table('equipment_types')->where('id', $this->equipmentTypeId)->update(['is_active' => false]);
        $this->actingAs($this->staff)
            ->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.approve', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHasErrors('items');
        self::assertSame('submitted', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
        DB::table('equipment_types')->where('id', $this->equipmentTypeId)->update(['is_active' => true]);

        $requestId = $this->createBorrowRequest($this->borrower->id);
        DB::table('locations')->where('id', $this->locationId)->update(['is_active' => false]);
        $this->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.approve', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHasErrors('items');
        self::assertSame('submitted', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
        DB::table('locations')->where('id', $this->locationId)->update(['is_active' => true]);

        $roomId = DB::table('locations')->where('id', $this->locationId)->value('room_id');
        $requestId = $this->createBorrowRequest($this->borrower->id);
        DB::table('rooms')->where('id', $roomId)->update(['is_active' => false]);
        $this->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.approve', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHasErrors('items');
        self::assertSame('submitted', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
        self::assertSame(0, DB::table('activity_logs')
            ->where('subject_type', 'borrow_request')
            ->where('action', 'approve')
            ->count());
    }

    public function test_handover_rechecks_active_equipment_location_and_room_after_approval(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id);
        $this->actingAs($this->staff)
            ->post(route('borrowing.approve', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');
        self::assertSame('approved', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
        self::assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));

        $requestItem = DB::table('borrow_request_items')->where('request_id', $requestId)->first();
        $payload = ['items' => [[
            'request_item_id' => $requestItem->id,
            'condition_at_handover' => 'Tốt.',
        ]]];

        DB::table('equipment_types')->where('id', $this->equipmentTypeId)->update(['is_active' => false]);
        $this->assertHandoverRejectedWithoutChanges($requestId, $payload, 'đã ngừng hoạt động');
        DB::table('equipment_types')->where('id', $this->equipmentTypeId)->update(['is_active' => true]);

        DB::table('locations')->where('id', $this->locationId)->update(['is_active' => false]);
        $this->assertHandoverRejectedWithoutChanges($requestId, $payload, 'Vị trí');
        DB::table('locations')->where('id', $this->locationId)->update(['is_active' => true]);

        $roomId = DB::table('locations')->where('id', $this->locationId)->value('room_id');
        DB::table('rooms')->where('id', $roomId)->update(['is_active' => false]);
        $this->assertHandoverRejectedWithoutChanges($requestId, $payload, 'Phòng');
    }

    public function test_handover_rechecks_ready_stock_condition_and_quantity_after_approval(): void
    {
        $cases = [
            ['physical_condition' => 'damaged', 'use_state' => 'blocked', 'quantity' => 1, 'message' => 'trạng thái tốt và sẵn sàng'],
            ['physical_condition' => 'damaged', 'use_state' => 'maintenance', 'quantity' => 1, 'message' => 'trạng thái tốt và sẵn sàng'],
            ['physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 0, 'message' => 'hiện còn: 0'],
        ];

        foreach ($cases as $case) {
            $requestId = $this->createBorrowRequest($this->borrower->id, status: 'approved');
            $requestItem = DB::table('borrow_request_items')->where('request_id', $requestId)->first();
            $payload = ['items' => [[
                'request_item_id' => $requestItem->id,
                'condition_at_handover' => 'Tốt.',
            ]]];
            DB::table('stock_balances')->where('id', $this->balanceId)->update([
                'physical_condition' => $case['physical_condition'],
                'use_state' => $case['use_state'],
                'quantity' => $case['quantity'],
            ]);

            $this->assertHandoverRejectedWithoutChanges($requestId, $payload, $case['message']);

            DB::table('stock_balances')->where('id', $this->balanceId)->update([
                'physical_condition' => 'good',
                'use_state' => 'ready',
                'quantity' => 1,
            ]);
        }
    }

    public function test_handover_is_atomic_when_one_of_multiple_equipment_types_is_inactive(): void
    {
        $secondEquipmentId = DB::table('equipment_types')->insertGetId([
            'code' => 'TB-'.strtoupper((string) Str::ulid()),
            'name' => 'Thiết bị thứ hai',
            'qr_code' => (string) Str::ulid(),
        ]);
        $secondBalanceId = DB::table('stock_balances')->insertGetId([
            'equipment_type_id' => $secondEquipmentId,
            'location_id' => $this->locationId,
            'physical_condition' => 'good',
            'use_state' => 'ready',
            'quantity' => 2,
        ]);
        $requestId = $this->createBorrowRequest($this->borrower->id);
        $secondRequestItemId = DB::table('borrow_request_items')->insertGetId([
            'request_id' => $requestId,
            'equipment_type_id' => $secondEquipmentId,
            'source_location_id' => $this->locationId,
            'quantity' => 1,
        ]);
        $requestItems = DB::table('borrow_request_items')->where('request_id', $requestId)->orderBy('id')->get();
        $payload = ['items' => $requestItems->map(fn ($item) => [
            'request_item_id' => $item->id,
            'condition_at_handover' => 'Tốt.',
        ])->all()];
        $this->actingAs($this->staff)
            ->post(route('borrowing.approve', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');
        self::assertSame('approved', DB::table('borrow_requests')->where('id', $requestId)->value('status'));

        DB::table('equipment_types')->where('id', $secondEquipmentId)->update(['is_active' => false]);
        $this->assertHandoverRejectedWithoutChanges($requestId, $payload, 'Thiết bị thứ hai');

        self::assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        self::assertSame(2, (int) DB::table('stock_balances')->where('id', $secondBalanceId)->value('quantity'));
        self::assertSame(2, DB::table('borrow_request_items')->where('request_id', $requestId)->count());
        self::assertGreaterThan(0, $secondRequestItemId);
    }

    public function test_handover_rejects_insufficient_or_not_ready_stock_without_partial_changes(): void
    {
        $insufficientRequestId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'approved',
            quantity: 2
        );
        $insufficientItemId = DB::table('borrow_request_items')
            ->where('request_id', $insufficientRequestId)
            ->value('id');

        $this->actingAs($this->staff)
            ->from(route('borrowing.handover.create', $insufficientRequestId))
            ->post(route('borrowing.handover.store', $insufficientRequestId), [
                'items' => [[
                    'request_item_id' => $insufficientItemId,
                    'condition_at_handover' => 'Tốt.',
                ]],
            ])
            ->assertRedirect(route('borrowing.handover.create', $insufficientRequestId))
            ->assertSessionHasErrors('items');

        $this->assertSame('approved', DB::table('borrow_requests')->where('id', $insufficientRequestId)->value('status'));
        $this->assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        $this->assertSame(0, DB::table('handovers')->where('request_id', $insufficientRequestId)->count());
        $this->assertSame(0, DB::table('stock_movements')->where('event_kind', 'handover')->count());

        DB::table('stock_balances')->where('id', $this->balanceId)->update(['use_state' => 'blocked']);
        $notReadyRequestId = $this->createBorrowRequest($this->borrower->id, status: 'approved');
        $notReadyItemId = DB::table('borrow_request_items')
            ->where('request_id', $notReadyRequestId)
            ->value('id');

        $this->from(route('borrowing.handover.create', $notReadyRequestId))
            ->post(route('borrowing.handover.store', $notReadyRequestId), [
                'items' => [[
                    'request_item_id' => $notReadyItemId,
                    'condition_at_handover' => 'Tốt.',
                ]],
            ])
            ->assertRedirect(route('borrowing.handover.create', $notReadyRequestId))
            ->assertSessionHasErrors('items');

        $this->assertSame('approved', DB::table('borrow_requests')->where('id', $notReadyRequestId)->value('status'));
        $this->assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        $this->assertSame(0, DB::table('handovers')->count());
        $this->assertSame(0, DB::table('stock_movements')->where('event_kind', 'handover')->count());
    }

    public function test_handover_cannot_be_repeated_or_requested_by_borrower(): void
    {
        $submittedRequestId = $this->createBorrowRequest($this->borrower->id);
        $submittedItemId = DB::table('borrow_request_items')
            ->where('request_id', $submittedRequestId)
            ->value('id');
        $this->actingAs($this->staff)
            ->from(route('borrowing.show', $submittedRequestId))
            ->post(route('borrowing.handover.store', $submittedRequestId), [
                'items' => [[
                    'request_item_id' => $submittedItemId,
                    'condition_at_handover' => 'Tốt.',
                ]],
            ])
            ->assertRedirect(route('borrowing.show', $submittedRequestId))
            ->assertSessionHasErrors('request');
        $this->assertSame('submitted', DB::table('borrow_requests')->where('id', $submittedRequestId)->value('status'));
        $this->assertSame(0, DB::table('handovers')->where('request_id', $submittedRequestId)->count());

        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'approved');
        $requestItemId = DB::table('borrow_request_items')->where('request_id', $requestId)->value('id');
        $payload = [
            'items' => [[
                'request_item_id' => $requestItemId,
                'condition_at_handover' => 'Tốt.',
            ]],
        ];

        $this->actingAs($this->borrower)
            ->get(route('borrowing.handover.create', $requestId))
            ->assertForbidden();
        $this->post(route('borrowing.handover.store', $requestId), $payload)
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->post(route('borrowing.handover.store', $requestId), $payload)
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');
        $this->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.handover.store', $requestId), $payload)
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHasErrors('request');

        $this->assertSame(1, DB::table('handovers')->where('request_id', $requestId)->count());
        $this->assertSame(1, DB::table('stock_movements')->where('event_kind', 'handover')->count());
        $this->assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
    }

    private function assertHandoverRejectedWithoutChanges(int $requestId, array $payload, string $expectedMessage): void
    {
        $balancesBefore = DB::table('stock_balances')
            ->orderBy('id')
            ->get(['id', 'quantity'])
            ->map(fn ($balance) => [(int) $balance->id, (int) $balance->quantity])
            ->all();
        $handoverCountBefore = DB::table('handovers')->count();
        $handoverItemCountBefore = DB::table('handover_items')->count();
        $movementCountBefore = DB::table('stock_movements')->where('event_kind', 'handover')->count();
        $activityCountBefore = DB::table('activity_logs')
            ->where('subject_type', 'handover')
            ->where('action', 'handover')
            ->count();

        $this->actingAs($this->staff)
            ->from(route('borrowing.handover.create', $requestId))
            ->post(route('borrowing.handover.store', $requestId), $payload)
            ->assertRedirect(route('borrowing.handover.create', $requestId))
            ->assertSessionHasErrors('items');

        $errors = session('errors')->getBag('default')->get('items');
        self::assertStringContainsString($expectedMessage, implode(' ', $errors));
        self::assertSame('approved', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
        self::assertSame($balancesBefore, DB::table('stock_balances')
            ->orderBy('id')
            ->get(['id', 'quantity'])
            ->map(fn ($balance) => [(int) $balance->id, (int) $balance->quantity])
            ->all());
        self::assertSame($handoverCountBefore, DB::table('handovers')->count());
        self::assertSame($handoverItemCountBefore, DB::table('handover_items')->count());
        self::assertSame($movementCountBefore, DB::table('stock_movements')->where('event_kind', 'handover')->count());
        self::assertSame($activityCountBefore, DB::table('activity_logs')
            ->where('subject_type', 'handover')
            ->where('action', 'handover')
            ->count());
    }

    public function test_borrower_can_request_return_without_stock_change_and_staff_sees_queue(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId);
        $initialQuantity = (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity');
        $expectedDueAt = Carbon::parse((string) DB::table('borrow_requests')->where('id', $requestId)->value('due_at'), 'UTC')
            ->tz('Asia/Ho_Chi_Minh')
            ->format('d/m/Y H:i');

        $this->actingAs($this->borrower)
            ->get(route('personal.borrowing.show', $requestId))
            ->assertOk()
            ->assertSee('action="'.route('personal.borrowing.return.store', $requestId).'"', false)
            ->assertSee('Yêu cầu trả thiết bị');
        $this->get(route('borrower.home'))
            ->assertSee('action="'.route('personal.borrowing.return.store', $requestId).'"', false);

        $this->post(route('borrowing.return.store', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');

        $returnRecord = DB::table('return_records')->where('handover_id', $handoverId)->first();
        $this->assertNotNull($returnRecord);
        $this->assertSame($this->borrower->id, (int) $returnRecord->requested_by);
        $this->assertNotNull($returnRecord->requested_at);
        $this->assertSame('requested', $returnRecord->status);
        $this->assertNull($returnRecord->received_by);
        $this->assertNull($returnRecord->received_at);
        $this->assertSame('handed_over', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
        $this->assertSame($initialQuantity, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $this->borrower->id,
            'subject_type' => 'return_record',
            'subject_id' => $returnRecord->id,
            'action' => 'return',
        ]);

        $this->get(route('borrowing.show', $requestId))
            ->assertRedirect(route('personal.borrowing.show', $requestId));
        $this->get(route('personal.borrowing.show', $requestId))
            ->assertOk()
            ->assertSee('Chờ tiếp nhận trả thiết bị')
            ->assertSee('Yêu cầu trả đã gửi đúng hạn')
            ->assertSee($expectedDueAt)
            ->assertDontSee('Yêu cầu trả thiết bị');
        $this->actingAs($this->staff)
            ->get(route('borrowing.index'))
            ->assertOk()
            ->assertSee('Yêu cầu trả chờ tiếp nhận')
            ->assertSee('Thiết bị kiểm thử')
            ->assertSee($this->borrower->full_name);
        $this->actingAs($this->borrower)
            ->get(route('borrowing.index'))
            ->assertOk()
            ->assertDontSee('Yêu cầu trả chờ tiếp nhận');

        $this->actingAs($this->staff)
            ->post(route('borrowing.return.receive.store', $requestId), [
                'items' => [[
                    'handover_item_id' => $handoverItemId,
                    'good_quantity' => 1,
                    'damaged_quantity' => 0,
                    'missing_quantity' => 0,
                    'destination_location_id' => $this->locationId,
                ]],
            ])
            ->assertRedirect(route('borrowing.show', $requestId));

        $this->assertSame($initialQuantity + 1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        $this->assertSame('confirmed', DB::table('return_records')->where('id', $returnRecord->id)->value('status'));
    }

    public function test_staff_can_request_return_on_behalf_of_the_borrower(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $this->createHandoverItem($handoverId, $requestId);

        $this->actingAs($this->staff)
            ->post(route('borrowing.return.store', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('return_records', [
            'handover_id' => $handoverId,
            'requested_by' => $this->staff->id,
            'status' => 'requested',
        ]);
    }

    public function test_staff_receive_now_goes_straight_to_return_check_with_handover_location(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $this->createHandoverItem($handoverId, $requestId);

        $this->actingAs($this->staff)
            ->get(route('borrowing.show', $requestId))
            ->assertOk()
            ->assertSee('Nhận trả')
            ->assertSee('name="then" value="receive"', false);

        $this->post(route('borrowing.return.store', $requestId), ['then' => 'receive'])
            ->assertRedirect(route('borrowing.return.receive.create', $requestId));
        $this->assertDatabaseHas('return_records', [
            'handover_id' => $handoverId,
            'requested_by' => $this->staff->id,
            'status' => 'requested',
        ]);

        $this->get(route('borrowing.return.receive.create', $requestId))
            ->assertOk()
            ->assertSee('<option value="'.$this->locationId.'" selected>', false);
    }

    public function test_receive_page_is_compact_and_shows_damage_note_only_when_needed(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 2);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: 2);
        $this->createReturnRequest($handoverId);
        $url = route('borrowing.return.receive.create', $requestId);

        $html = $this->actingAs($this->staff)->get($url)->assertOk()
            ->assertDontSee('Người gửi yêu cầu')
            ->assertDontSee('bắt buộc nếu')
            ->assertSee('<label for="damage-description-0" data-damage-note hidden>', false)
            ->assertSee('<optgroup label="Phòng thử nghiệm">', false)
            ->assertSee('<div class="borrowing-form-actions">', false)
            ->getContent();
        $this->assertMatchesRegularExpression('#<option value="'.$this->locationId.'" selected>\s*Tủ thử nghiệm\s*</option>#', $html);

        $this->from($url)->followingRedirects()
            ->post(route('borrowing.return.receive.store', $requestId), ['items' => [[
                'handover_item_id' => $handoverItemId,
                'good_quantity' => 1,
                'damaged_quantity' => 1,
                'missing_quantity' => 0,
                'destination_location_id' => $this->locationId,
            ]]])
            ->assertOk()
            ->assertSee('<label for="damage-description-0" data-damage-note>', false);
    }

    public function test_handover_puts_confirm_before_back(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'approved');
        $html = $this->actingAs($this->staff)->get(route('borrowing.handover.create', $requestId))->assertOk()->getContent();

        $this->assertLessThan(strpos($html, '>Quay lại phiếu</a>'), strpos($html, '>Xác nhận bàn giao</button>'));
    }

    public function test_borrow_form_groups_cabinets_by_room(): void
    {
        $this->actingAs($this->borrower)->get(route('personal.borrowing.create'))->assertOk()
            ->assertSee('<optgroup label="Phòng thử nghiệm">', false)
            ->assertSee('data-label="Tủ thử nghiệm"', false)
            ->assertDontSee('data-label="Phòng thử nghiệm / Tủ thử nghiệm"', false);
    }

    public function test_borrower_then_receive_still_returns_to_request_page(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $this->createHandoverItem($handoverId, $requestId);

        $this->actingAs($this->borrower)
            ->get(route('personal.borrowing.show', $requestId))
            ->assertOk()
            ->assertDontSee('name="then" value="receive"', false);
        $this->post(route('personal.borrowing.return.store', $requestId), ['then' => 'receive'])
            ->assertRedirect(route('personal.borrowing.show', $requestId));

        $submittedRequestId = $this->createBorrowRequest($this->borrower->id);
        $this->actingAs($this->staff)
            ->post(route('borrowing.return.store', $submittedRequestId), ['then' => 'receive'])
            ->assertRedirect(route('borrowing.show', $submittedRequestId))
            ->assertSessionHasErrors('request');
    }

    public function test_return_request_checks_owner_and_handover_state(): void
    {
        $otherBorrower = $this->user('borrower');
        $otherRequestId = $this->createBorrowRequest($otherBorrower->id, status: 'handed_over');
        $otherHandoverId = $this->createHandover($otherRequestId, $otherBorrower->id);
        $this->createHandoverItem($otherHandoverId, $otherRequestId);

        $this->actingAs($this->borrower)
            ->post(route('personal.borrowing.return.store', $otherRequestId))
            ->assertNotFound();
        $this->post(route('borrowing.return.store', $otherRequestId))
            ->assertNotFound();
        $this->assertSame(0, DB::table('return_records')->where('handover_id', $otherHandoverId)->count());

        $submittedRequestId = $this->createBorrowRequest($this->borrower->id);
        $this->post(route('personal.borrowing.return.store', $submittedRequestId))
            ->assertRedirect(route('personal.borrowing.show', $submittedRequestId))
            ->assertSessionHasErrors('request');
        $this->post(route('borrowing.return.store', $submittedRequestId))
            ->assertRedirect(route('borrowing.show', $submittedRequestId))
            ->assertSessionHasErrors('request');
        $this->assertSame(0, DB::table('return_records')->count());
    }

    public function test_return_request_cannot_be_duplicated_for_one_handover(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $this->createHandoverItem($handoverId, $requestId);

        $this->actingAs($this->borrower)
            ->post(route('borrowing.return.store', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');
        $this->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.return.store', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHasErrors('request');

        $this->assertSame(1, DB::table('return_records')->where('handover_id', $handoverId)->count());
        $this->assertSame(1, DB::table('activity_logs')
            ->where('subject_type', 'return_record')
            ->where('subject_id', DB::table('return_records')->where('handover_id', $handoverId)->value('id'))
            ->where('action', 'return')
            ->count());
    }

    public function test_failed_return_activity_log_rolls_back_return_record(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $this->createHandoverItem($handoverId, $requestId);
        $shouldFail = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$shouldFail) {
            if ($shouldFail && str_contains($query, 'insert into `activity_logs`')) {
                $shouldFail = false;
                throw new \RuntimeException('Simulated return activity log failure');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->borrower)->post(route('borrowing.return.store', $requestId), [
                'confirm_return' => '1',
            ]);
            self::fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Simulated return activity log failure', $exception->getMessage());
        }

        $this->assertSame(0, DB::table('return_records')->where('handover_id', $handoverId)->count());
        $this->assertSame(0, DB::table('activity_logs')
            ->where('subject_type', 'return_record')
            ->where('details_json->request_id', $requestId)
            ->count());
    }

    public function test_staff_confirms_good_return_and_updates_stock_and_equipment_totals(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 2);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: 2);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $returnRecordId = $this->createReturnRequest($handoverId);
        $payload = [
            'items' => [[
                'handover_item_id' => $handoverItemId,
                'good_quantity' => 2,
                'damaged_quantity' => 0,
                'missing_quantity' => 0,
                'destination_location_id' => $this->locationId,
            ]],
        ];

        $this->actingAs($this->staff)
            ->get(route('borrowing.return.receive.create', $requestId))
            ->assertOk()
            ->assertSee('Số lượng đã bàn giao')
            ->assertSee('Tiếp nhận trả');
        $this->post(route('borrowing.return.receive.store', $requestId), $payload)
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('return_records', [
            'id' => $returnRecordId,
            'status' => 'confirmed',
            'received_by' => $this->staff->id,
        ]);
        self::assertNotNull(DB::table('return_records')->where('id', $returnRecordId)->value('received_at'));
        $returnItem = DB::table('return_items')->where('return_record_id', $returnRecordId)->first();
        self::assertSame($handoverItemId, (int) $returnItem->handover_item_id);
        self::assertSame(2, (int) $returnItem->good_quantity);
        self::assertSame(0, (int) $returnItem->damaged_quantity);
        self::assertSame(0, (int) $returnItem->missing_quantity);
        self::assertSame($this->locationId, (int) $returnItem->destination_location_id);
        self::assertSame(2, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        $this->assertDatabaseHas('stock_movements', [
            'from_balance_id' => null,
            'to_balance_id' => $this->balanceId,
            'quantity' => 2,
            'event_kind' => 'return',
            'return_item_id' => $returnItem->id,
            'actor_id' => $this->staff->id,
            'idempotency_key' => 'return-'.$returnItem->id.'-good',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $this->staff->id,
            'subject_type' => 'return_record',
            'subject_id' => $returnRecordId,
            'action' => 'return_confirm',
        ]);
        self::assertSame('handed_over', DB::table('borrow_requests')->where('id', $requestId)->value('status'));

        $equipmentStock = EquipmentStock::byLocation()
            ->where('e.id', $this->equipmentTypeId)
            ->where('l.id', $this->locationId)
            ->first();
        self::assertSame(2, (int) $equipmentStock->on_site);
        self::assertSame(2, (int) $equipmentStock->ready);
        self::assertSame(0, (int) $equipmentStock->loaned);
    }

    public function test_staff_can_confirm_return_after_equipment_type_is_deactivated(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $returnRecordId = $this->createReturnRequest($handoverId);
        DB::table('equipment_types')->where('id', $this->equipmentTypeId)->update(['is_active' => false]);

        $this->actingAs($this->staff)
            ->post(route('borrowing.return.receive.store', $requestId), [
                'items' => [[
                    'handover_item_id' => $handoverItemId,
                    'good_quantity' => 1,
                    'damaged_quantity' => 0,
                    'missing_quantity' => 0,
                    'destination_location_id' => $this->locationId,
                ]],
            ])
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');

        self::assertSame('confirmed', DB::table('return_records')->where('id', $returnRecordId)->value('status'));
        self::assertSame(1, DB::table('return_items')->where('return_record_id', $returnRecordId)->count());
        self::assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        self::assertSame(1, DB::table('stock_movements')
            ->where('event_kind', 'return')
            ->where('return_item_id', DB::table('return_items')->where('return_record_id', $returnRecordId)->value('id'))
            ->count());
        self::assertSame('handed_over', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
    }

    public function test_return_with_damaged_and_missing_equipment_uses_blocked_bucket_and_excludes_lost_stock(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 4);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: 4);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $returnRecordId = $this->createReturnRequest($handoverId);

        $confirmationPayload = [
            'items' => [[
                'handover_item_id' => $handoverItemId,
                'good_quantity' => 1,
                'damaged_quantity' => 1,
                'missing_quantity' => 2,
                'destination_location_id' => $this->locationId,
                'damage_description' => 'Vỏ thiết bị bị nứt.',
            ]],
            'debt_due_date' => '2026-12-29',
            'commitment_note' => 'Mua trả đúng loại.',
        ];
        $this->actingAs($this->staff)
            ->post(route('borrowing.return.receive.store', $requestId), $confirmationPayload)
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');

        $damagedBalance = DB::table('stock_balances')
            ->where('equipment_type_id', $this->equipmentTypeId)
            ->where('location_id', $this->locationId)
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'blocked')
            ->first();
        self::assertNotNull($damagedBalance);
        self::assertSame(1, (int) $damagedBalance->quantity);
        self::assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        self::assertSame(2, DB::table('stock_movements')->where('event_kind', 'return')->count());
        $returnItem = DB::table('return_items')->where('return_record_id', $returnRecordId)->first();
        self::assertSame(2, (int) $returnItem->missing_quantity);
        self::assertSame(1, (int) $returnItem->good_quantity);
        self::assertSame(1, (int) $returnItem->damaged_quantity);
        $damageReport = DB::table('damage_reports')->where('return_item_id', $returnItem->id)->first();
        self::assertNotNull($damageReport);
        self::assertSame($this->equipmentTypeId, (int) $damageReport->equipment_type_id);
        self::assertSame(1, (int) $damageReport->quantity);
        self::assertSame((int) $damagedBalance->id, (int) $damageReport->source_balance_id);
        self::assertSame($this->staff->id, (int) $damageReport->reporter_id);
        self::assertSame('Vỏ thiết bị bị nứt.', $damageReport->description);
        self::assertSame('open', $damageReport->status);
        self::assertNotNull($damageReport->reported_at);
        $this->assertDatabaseHas('stock_movements', [
            'return_item_id' => $returnItem->id,
            'damage_report_id' => $damageReport->id,
            'event_kind' => 'return',
        ]);
        $lossCase = DB::table('loss_cases')->where('return_item_id', $returnItem->id)->first();
        self::assertNotNull($lossCase);
        self::assertSame(2, (int) $lossCase->quantity);
        self::assertSame('open', $lossCase->status);
        self::assertSame(0, (int) $lossCase->recovered_quantity);
        self::assertSame(0, (int) $lossCase->written_off_quantity);
        self::assertNull($lossCase->resolved_by);
        self::assertNull($lossCase->resolved_at);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'damage_report',
            'subject_id' => $damageReport->id,
            'action' => 'report',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'loss_case',
            'subject_id' => $lossCase->id,
            'action' => 'open',
        ]);

        $this->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.return.receive.store', $requestId), $confirmationPayload)
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHasErrors('request');
        self::assertSame(1, DB::table('damage_reports')->where('return_item_id', $returnItem->id)->count());
        self::assertSame(1, DB::table('loss_cases')->where('return_item_id', $returnItem->id)->count());
        self::assertSame(1, DB::table('return_items')->where('return_record_id', $returnRecordId)->count());
        self::assertSame(2, DB::table('stock_movements')->where('event_kind', 'return')->count());
        $this->get(route('borrowing.show', $requestId))
            ->assertOk()
            ->assertSee('Vỏ thiết bị bị nứt.')
            ->assertSee('Thiết bị bị mất')
            ->assertSee(route('maintenance.loss-cases.show', $lossCase->id));

        $equipmentStock = EquipmentStock::byLocation()
            ->where('e.id', $this->equipmentTypeId)
            ->where('l.id', $this->locationId)
            ->first();
        self::assertSame(2, (int) $equipmentStock->on_site);
        self::assertSame(1, (int) $equipmentStock->ready);
        self::assertSame(0, (int) $equipmentStock->loaned);
    }

    public function test_all_missing_return_does_not_require_a_location_or_add_stock(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 2);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: 2);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $returnRecordId = $this->createReturnRequest($handoverId);

        $this->actingAs($this->staff)->post(route('borrowing.return.receive.store', $requestId), [
            'items' => [[
                'handover_item_id' => $handoverItemId,
                'good_quantity' => 0,
                'damaged_quantity' => 0,
                'missing_quantity' => 2,
            ]],
            'debt_due_date' => '2026-12-29',
            'commitment_note' => 'Mua trả đúng loại.',
        ])->assertRedirect(route('borrowing.show', $requestId))->assertSessionHas('status');

        $returnItem = DB::table('return_items')->where('return_record_id', $returnRecordId)->first();
        self::assertNull($returnItem->destination_location_id);
        self::assertSame(2, (int) $returnItem->missing_quantity);
        $lossCase = DB::table('loss_cases')->where('return_item_id', $returnItem->id)->first();
        self::assertNotNull($lossCase);
        self::assertSame(2, (int) $lossCase->quantity);
        self::assertSame('open', $lossCase->status);
        self::assertNull($lossCase->resolved_at);
        self::assertSame(0, DB::table('stock_movements')->where('event_kind', 'return')->count());
        self::assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));

        $equipmentStock = EquipmentStock::byLocation()
            ->where('e.id', $this->equipmentTypeId)
            ->where('l.id', $this->locationId)
            ->first();
        self::assertSame(0, (int) $equipmentStock->on_site);
        self::assertSame(0, (int) $equipmentStock->loaned);
    }

    public function test_return_confirmation_rejects_negative_totals_missing_or_inactive_destination(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 3);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: 3);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $returnRecordId = $this->createReturnRequest($handoverId);
        $url = route('borrowing.return.receive.store', $requestId);

        $this->actingAs($this->staff)->from(route('borrowing.return.receive.create', $requestId))
            ->post($url, ['items' => [[
                'handover_item_id' => $handoverItemId,
                'good_quantity' => -1,
                'damaged_quantity' => 0,
                'missing_quantity' => 4,
            ]]])->assertRedirect(route('borrowing.return.receive.create', $requestId))
            ->assertSessionHasErrors('items.0.good_quantity');

        $this->from(route('borrowing.return.receive.create', $requestId))
            ->post($url, ['items' => [[
                'handover_item_id' => $handoverItemId,
                'good_quantity' => 1,
                'damaged_quantity' => 0,
                'missing_quantity' => 0,
            ]]])->assertRedirect(route('borrowing.return.receive.create', $requestId))
            ->assertSessionHasErrors('items.0.good_quantity');

        $this->from(route('borrowing.return.receive.create', $requestId))
            ->post($url, ['items' => [[
                'handover_item_id' => $handoverItemId,
                'good_quantity' => 0,
                'damaged_quantity' => 1,
                'missing_quantity' => 2,
                'destination_location_id' => $this->locationId,
            ]], 'debt_due_date' => '2026-12-29', 'commitment_note' => 'Mua trả.'])->assertRedirect(route('borrowing.return.receive.create', $requestId))
            ->assertSessionHasErrors('items.0.damage_description');

        DB::table('locations')->where('id', $this->locationId)->update(['is_active' => false]);
        $this->from(route('borrowing.return.receive.create', $requestId))
            ->post($url, ['items' => [[
                'handover_item_id' => $handoverItemId,
                'good_quantity' => 1,
                'damaged_quantity' => 0,
                'missing_quantity' => 2,
                'destination_location_id' => $this->locationId,
            ]], 'debt_due_date' => '2026-12-29', 'commitment_note' => 'Mua trả.'])->assertRedirect(route('borrowing.return.receive.create', $requestId))
            ->assertSessionHasErrors('items');

        self::assertSame('requested', DB::table('return_records')->where('id', $returnRecordId)->value('status'));
        self::assertSame(0, DB::table('return_items')->where('return_record_id', $returnRecordId)->count());
        self::assertSame(0, DB::table('stock_movements')->where('event_kind', 'return')->count());
        self::assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
    }

    public function test_return_confirmation_is_authorized_and_cannot_be_repeated(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $returnRecordId = $this->createReturnRequest($handoverId);
        $payload = ['items' => [[
            'handover_item_id' => $handoverItemId,
            'good_quantity' => 1,
            'damaged_quantity' => 0,
            'missing_quantity' => 0,
            'destination_location_id' => $this->locationId,
        ]]];

        $this->actingAs($this->borrower)
            ->get(route('borrowing.return.receive.create', $requestId))
            ->assertForbidden();
        $this->post(route('borrowing.return.receive.store', $requestId), $payload)->assertForbidden();

        $this->actingAs($this->staff)
            ->post(route('borrowing.return.receive.store', $requestId), $payload)
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');
        $this->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.return.receive.store', $requestId), $payload)
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHasErrors('request');

        self::assertSame('confirmed', DB::table('return_records')->where('id', $returnRecordId)->value('status'));
        self::assertSame(1, DB::table('return_items')->where('return_record_id', $returnRecordId)->count());
        self::assertSame(1, DB::table('stock_movements')->where('event_kind', 'return')->count());
        self::assertSame(1, DB::table('activity_logs')
            ->where('subject_type', 'return_record')
            ->where('subject_id', $returnRecordId)
            ->where('action', 'return_confirm')
            ->count());
        self::assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
    }

    public function test_failed_return_stock_movement_rolls_back_every_confirmation_change(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $returnRecordId = $this->createReturnRequest($handoverId);
        $shouldFail = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$shouldFail) {
            if ($shouldFail && str_contains($query, 'insert into `stock_movements`')) {
                $shouldFail = false;
                throw new \RuntimeException('Simulated return stock movement failure');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->staff)->post(route('borrowing.return.receive.store', $requestId), [
                'items' => [[
                    'handover_item_id' => $handoverItemId,
                    'good_quantity' => 0,
                    'damaged_quantity' => 1,
                    'missing_quantity' => 0,
                    'destination_location_id' => $this->locationId,
                    'damage_description' => 'Vỏ thiết bị bị nứt.',
                ]],
                'debt_due_date' => '2026-12-29',
                'commitment_note' => 'Mua trả đúng loại.',
            ]);
            self::fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Simulated return stock movement failure', $exception->getMessage());
        }

        self::assertSame('requested', DB::table('return_records')->where('id', $returnRecordId)->value('status'));
        self::assertSame(0, DB::table('return_items')->where('return_record_id', $returnRecordId)->count());
        self::assertSame(0, DB::table('stock_movements')->where('event_kind', 'return')->count());
        self::assertSame(0, DB::table('activity_logs')
            ->where('subject_type', 'return_record')
            ->where('subject_id', $returnRecordId)
            ->where('action', 'return_confirm')
            ->count());
        self::assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        self::assertSame(0, DB::table('stock_balances')
            ->where('equipment_type_id', $this->equipmentTypeId)
            ->where('location_id', $this->locationId)
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'blocked')
            ->count());
    }

    public function test_staff_can_track_loss_cases_but_borrowers_cannot_open_management_pages(): void
    {
        $context = $this->createConfirmedMissingReturn(2);

        $this->actingAs($this->staff)
            ->get(route('maintenance.loss-cases.index'))
            ->assertOk()
            ->assertSee('Thiết bị bị mất')
            ->assertSee('Thiết bị kiểm thử')
            ->assertSee('#'.$context['loss_case_id']);
        $this->get(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertOk()
            ->assertSee('Số lượng mất')
            ->assertSee('2');

        $this->actingAs($this->borrower)
            ->get(route('maintenance.loss-cases.index'))
            ->assertForbidden();
        $this->get(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertForbidden();
        $this->post(route('maintenance.loss-cases.resolve', $context['loss_case_id']), [
            'recovered_seen' => 0,
            'written_off_seen' => 0,
            'recovered_now' => 1,
            'written_off_now' => 0,
            'destination_location_id' => $this->locationId,
            'physical_condition' => 'good',
        ])->assertForbidden();
    }

    public function test_loss_case_cumulative_resolution_is_idempotent_and_closes_only_when_complete(): void
    {
        $context = $this->createConfirmedMissingReturn(3);
        $resolveUrl = route('maintenance.loss-cases.resolve', $context['loss_case_id']);
        $partial = [
            'recovered_seen' => 0,
            'written_off_seen' => 0,
            'recovered_now' => 1,
            'written_off_now' => 0,
            'destination_location_id' => $this->locationId,
            'physical_condition' => 'good',
        ];

        $this->actingAs($this->staff)->post($resolveUrl, $partial)
            ->assertRedirect(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertSessionHas('status');
        $this->assertDatabaseHas('loss_cases', [
            'id' => $context['loss_case_id'],
            'status' => 'open',
            'recovered_quantity' => 1,
            'written_off_quantity' => 0,
            'resolved_by' => null,
            'resolved_at' => null,
        ]);
        self::assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        self::assertSame(1, DB::table('stock_movements')->where('event_kind', 'loss_recovery')->count());

        $this->from(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->post($resolveUrl, $partial)
            ->assertRedirect(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertSessionHas('status');
        self::assertSame(1, DB::table('stock_movements')->where('event_kind', 'loss_recovery')->count());
        self::assertSame(1, DB::table('activity_logs')
            ->where('subject_type', 'loss_case')
            ->where('subject_id', $context['loss_case_id'])
            ->where('action', 'recover')
            ->count());

        $this->post($resolveUrl, [
            'recovered_seen' => 1,
            'written_off_seen' => 0,
            'recovered_now' => 0,
            'written_off_now' => 2,
        ])->assertRedirect(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertSessionHas('status');
        $closed = DB::table('loss_cases')->where('id', $context['loss_case_id'])->first();
        self::assertSame('closed', $closed->status);
        self::assertSame(1, (int) $closed->recovered_quantity);
        self::assertSame(2, (int) $closed->written_off_quantity);
        self::assertSame($this->staff->id, (int) $closed->resolved_by);
        self::assertNotNull($closed->resolved_at);
        self::assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        self::assertSame(1, DB::table('stock_movements')->where('event_kind', 'loss_recovery')->count());
        self::assertSame(1, DB::table('activity_logs')
            ->where('subject_type', 'loss_case')
            ->where('subject_id', $context['loss_case_id'])
            ->where('action', 'close')
            ->count());

        $this->from(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->post($resolveUrl, [
                'recovered_seen' => 1,
                'written_off_seen' => 0,
                'recovered_now' => 0,
                'written_off_now' => 2,
            ])->assertRedirect(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertSessionHasErrors('loss_case');
        self::assertSame(1, DB::table('stock_movements')->where('event_kind', 'loss_recovery')->count());
    }

    public function test_damaged_recovery_adds_blocked_stock_and_creates_report_once(): void
    {
        $context = $this->createConfirmedMissingReturn(2);
        $payload = [
            'recovered_seen' => 0,
            'written_off_seen' => 0,
            'recovered_now' => 1,
            'written_off_now' => 0,
            'destination_location_id' => $this->locationId,
            'physical_condition' => 'damaged',
            'damage_description' => 'Thiết bị bị mất được tìm lại nhưng vỏ đã nứt.',
        ];

        $this->actingAs($this->staff)
            ->post(route('maintenance.loss-cases.resolve', $context['loss_case_id']), $payload)
            ->assertRedirect(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertSessionHas('status');

        $damagedBalance = DB::table('stock_balances')
            ->where('equipment_type_id', $this->equipmentTypeId)
            ->where('location_id', $this->locationId)
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'blocked')
            ->first();
        self::assertNotNull($damagedBalance);
        self::assertSame(1, (int) $damagedBalance->quantity);
        self::assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        $damageReport = DB::table('damage_reports')->where('return_item_id', $context['return_item_id'])->first();
        self::assertNotNull($damageReport);
        self::assertSame(1, (int) $damageReport->quantity);
        self::assertSame($this->staff->id, (int) $damageReport->reporter_id);
        self::assertSame((int) $damagedBalance->id, (int) $damageReport->source_balance_id);
        self::assertSame('Thiết bị bị mất được tìm lại nhưng vỏ đã nứt.', $damageReport->description);
        self::assertDatabaseHas('stock_movements', [
            'to_balance_id' => $damagedBalance->id,
            'return_item_id' => $context['return_item_id'],
            'quantity' => 1,
            'event_kind' => 'loss_recovery',
            'idempotency_key' => 'loss-recovery-'.$context['loss_case_id'].'-1',
        ]);

        $this->from(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->post(route('maintenance.loss-cases.resolve', $context['loss_case_id']), $payload)
            ->assertRedirect(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertSessionHas('status');
        self::assertSame(1, DB::table('damage_reports')->where('return_item_id', $context['return_item_id'])->count());
        self::assertSame(1, DB::table('stock_movements')->where('event_kind', 'loss_recovery')->count());
        self::assertSame(1, (int) DB::table('stock_balances')->where('id', $damagedBalance->id)->value('quantity'));
    }

    public function test_damaged_loss_recovery_can_be_scheduled_at_its_recovery_location(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 2);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: 2);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $returnRecordId = $this->createReturnRequest($handoverId);
        $this->actingAs($this->staff)
            ->post(route('borrowing.return.receive.store', $requestId), [
                'items' => [[
                    'handover_item_id' => $handoverItemId,
                    'good_quantity' => 1,
                    'damaged_quantity' => 0,
                    'missing_quantity' => 1,
                    'destination_location_id' => $this->locationId,
                ]],
                'debt_due_date' => '2026-12-29',
                'commitment_note' => 'Mua trả đúng loại.',
            ])
            ->assertRedirect(route('borrowing.show', $requestId));
        $returnItemId = (int) DB::table('return_items')
            ->where('return_record_id', $returnRecordId)
            ->value('id');
        $lossCaseId = (int) DB::table('loss_cases')
            ->where('return_item_id', $returnItemId)
            ->value('id');

        $recoveryRoomId = DB::table('rooms')->insertGetId([
            'code' => (string) Str::ulid(),
            'name' => 'Phòng tìm lại thử nghiệm',
        ]);
        $recoveryLocationId = DB::table('locations')->insertGetId([
            'room_id' => $recoveryRoomId,
            'code' => 'B',
            'name' => 'Tủ tìm lại thử nghiệm',
        ]);
        $this->post(route('maintenance.loss-cases.resolve', $lossCaseId), [
            'recovered_seen' => 0,
            'written_off_seen' => 0,
            'recovered_now' => 1,
            'written_off_now' => 0,
            'destination_location_id' => $recoveryLocationId,
            'physical_condition' => 'damaged',
            'damage_description' => 'Thiết bị tìm lại bị nứt.',
        ])->assertRedirect(route('maintenance.loss-cases.show', $lossCaseId));

        $damageReport = DB::table('damage_reports')
            ->where('return_item_id', $returnItemId)
            ->first();
        self::assertNotNull($damageReport);
        $this->post(route('maintenance.jobs.store', $damageReport->id), [
            'quantity' => 1,
            'technician_id' => $this->staff->id,
            'planned_at' => null,
            'submission_token' => (string) Str::ulid(),
        ])->assertRedirect();
        $job = DB::table('maintenance_jobs')
            ->where('damage_report_id', $damageReport->id)
            ->first();
        self::assertNotNull($job);
        self::assertSame($recoveryLocationId, (int) DB::table('stock_balances')
            ->where('id', $job->source_balance_id)
            ->value('location_id'));

        $this->post(route('maintenance.jobs.start', $job->id))
            ->assertRedirect(route('maintenance.jobs.show', $job->id))
            ->assertSessionHas('status', 'Đã bắt đầu bảo trì và chuyển thiết bị sang trạng thái đang bảo trì.');
        self::assertSame(1, (int) DB::table('stock_balances')
            ->where('location_id', $recoveryLocationId)
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'maintenance')
            ->value('quantity'));
    }

    public function test_loss_case_rejects_invalid_totals_and_requires_recovery_details(): void
    {
        $context = $this->createConfirmedMissingReturn(2);
        $resolveUrl = route('maintenance.loss-cases.resolve', $context['loss_case_id']);

        $this->actingAs($this->staff)->from(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->post($resolveUrl, [
                'recovered_seen' => 0,
                'written_off_seen' => 0,
                'recovered_now' => 1,
                'written_off_now' => 0,
            ])->assertRedirect(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertSessionHasErrors('destination_location_id');

        $this->from(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->post($resolveUrl, [
                'recovered_seen' => 0,
                'written_off_seen' => 0,
                'recovered_now' => 1,
                'written_off_now' => 0,
                'destination_location_id' => $this->locationId,
                'physical_condition' => 'good',
            ])->assertRedirect(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertSessionHas('status');

        $this->from(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->post($resolveUrl, [
                'recovered_seen' => 1,
                'written_off_seen' => 0,
                'recovered_now' => -1,
                'written_off_now' => 0,
            ])->assertRedirect(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertSessionHasErrors('recovered_now');
        $this->get(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertOk()
            ->assertSee('Số lượng tìm lại không được âm.');

        $this->from(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->post($resolveUrl, [
                'recovered_seen' => 1,
                'written_off_seen' => 0,
                'recovered_now' => 0,
                'written_off_now' => 2,
            ])->assertRedirect(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertSessionHasErrors('loss_case');
        $this->get(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertOk()
            ->assertSee('Tổng số lượng tìm lại và mất hẳn không được vượt số lượng mất.');

        $lossCase = DB::table('loss_cases')->where('id', $context['loss_case_id'])->first();
        self::assertSame('open', $lossCase->status);
        self::assertSame(1, (int) $lossCase->recovered_quantity);
        self::assertSame(0, (int) $lossCase->written_off_quantity);
        self::assertSame(1, DB::table('stock_movements')->where('event_kind', 'loss_recovery')->count());

        $stockBeforeWriteOffCheck = (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity');
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 3]);
        $secondContext = $this->createConfirmedMissingReturn(3);
        $secondResolveUrl = route('maintenance.loss-cases.resolve', $secondContext['loss_case_id']);
        $this->from(route('maintenance.loss-cases.show', $secondContext['loss_case_id']))
            ->post($secondResolveUrl, [
                'recovered_seen' => 0,
                'written_off_seen' => 0,
                'recovered_now' => 0,
                'written_off_now' => 1,
            ])->assertRedirect(route('maintenance.loss-cases.show', $secondContext['loss_case_id']))
            ->assertSessionHas('status');
        $this->from(route('maintenance.loss-cases.show', $secondContext['loss_case_id']))
            ->post($secondResolveUrl, [
                'recovered_seen' => 0,
                'written_off_seen' => 0,
                'recovered_now' => 1,
                'written_off_now' => 0,
            ])->assertRedirect(route('maintenance.loss-cases.show', $secondContext['loss_case_id']))
            ->assertSessionHasErrors('loss_case');
        $this->get(route('maintenance.loss-cases.show', $secondContext['loss_case_id']))
            ->assertOk()
            ->assertSee('Số liệu vừa được người khác cập nhật. Vui lòng kiểm tra lại rồi nhập.');
        $secondLossCase = DB::table('loss_cases')->where('id', $secondContext['loss_case_id'])->first();
        self::assertSame(0, (int) $secondLossCase->recovered_quantity);
        self::assertSame(1, (int) $secondLossCase->written_off_quantity);
        self::assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => $stockBeforeWriteOffCheck]);
    }

    public function test_write_off_only_closes_loss_case_without_creating_stock(): void
    {
        $context = $this->createConfirmedMissingReturn(1);

        $this->actingAs($this->staff)->post(route('maintenance.loss-cases.resolve', $context['loss_case_id']), [
            'recovered_seen' => 0,
            'written_off_seen' => 0,
            'recovered_now' => 0,
            'written_off_now' => 1,
        ])->assertRedirect(route('maintenance.loss-cases.show', $context['loss_case_id']))
            ->assertSessionHas('status');

        $lossCase = DB::table('loss_cases')->where('id', $context['loss_case_id'])->first();
        self::assertSame('closed', $lossCase->status);
        self::assertSame(0, (int) $lossCase->recovered_quantity);
        self::assertSame(1, (int) $lossCase->written_off_quantity);
        self::assertSame($this->staff->id, (int) $lossCase->resolved_by);
        self::assertNotNull($lossCase->resolved_at);
        self::assertSame(0, DB::table('stock_movements')->where('event_kind', 'loss_recovery')->count());
        self::assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
    }

    public function test_failed_loss_case_insert_rolls_back_damage_return_and_stock_changes(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 2);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: 2);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $returnRecordId = $this->createReturnRequest($handoverId);
        $shouldFail = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$shouldFail) {
            if ($shouldFail && str_contains($query, 'insert into `loss_cases`')) {
                $shouldFail = false;
                throw new \RuntimeException('Simulated loss case insert failure');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->staff)->post(route('borrowing.return.receive.store', $requestId), [
                'items' => [[
                    'handover_item_id' => $handoverItemId,
                    'good_quantity' => 0,
                    'damaged_quantity' => 1,
                    'missing_quantity' => 1,
                    'destination_location_id' => $this->locationId,
                    'damage_description' => 'Thân thiết bị bị nứt.',
                ]],
                'debt_due_date' => '2026-12-29',
                'commitment_note' => 'Mua trả đúng loại.',
            ]);
            self::fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Simulated loss case insert failure', $exception->getMessage());
        }

        self::assertSame('requested', DB::table('return_records')->where('id', $returnRecordId)->value('status'));
        self::assertSame(0, DB::table('return_items')->where('return_record_id', $returnRecordId)->count());
        self::assertSame(0, DB::table('damage_reports')->count());
        self::assertSame(0, DB::table('loss_cases')->count());
        self::assertSame(0, DB::table('stock_movements')->where('event_kind', 'return')->count());
        self::assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        self::assertSame(0, DB::table('stock_balances')
            ->where('equipment_type_id', $this->equipmentTypeId)
            ->where('location_id', $this->locationId)
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'blocked')
            ->count());
    }

    public function test_failed_loss_recovery_movement_rolls_back_case_and_stock(): void
    {
        $context = $this->createConfirmedMissingReturn(1);
        $shouldFail = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$shouldFail) {
            if ($shouldFail && str_contains($query, 'insert into `stock_movements`')) {
                $shouldFail = false;
                throw new \RuntimeException('Simulated loss recovery movement failure');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->staff)->post(route('maintenance.loss-cases.resolve', $context['loss_case_id']), [
                'recovered_seen' => 0,
                'written_off_seen' => 0,
                'recovered_now' => 1,
                'written_off_now' => 0,
                'destination_location_id' => $this->locationId,
                'physical_condition' => 'good',
            ]);
            self::fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Simulated loss recovery movement failure', $exception->getMessage());
        }

        $lossCase = DB::table('loss_cases')->where('id', $context['loss_case_id'])->first();
        self::assertSame('open', $lossCase->status);
        self::assertSame(0, (int) $lossCase->recovered_quantity);
        self::assertSame(0, (int) $lossCase->written_off_quantity);
        self::assertSame(0, DB::table('stock_movements')->where('event_kind', 'loss_recovery')->count());
        self::assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        self::assertSame(0, DB::table('activity_logs')
            ->where('subject_type', 'loss_case')
            ->where('subject_id', $context['loss_case_id'])
            ->where('action', 'recover')
            ->count());
    }

    public function test_failed_handover_activity_log_rolls_back_all_changes(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'approved');
        $requestItemId = DB::table('borrow_request_items')->where('request_id', $requestId)->value('id');
        $payload = [
            'items' => [[
                'request_item_id' => $requestItemId,
                'condition_at_handover' => 'Tốt.',
            ]],
        ];
        $shouldFail = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$shouldFail) {
            if ($shouldFail && str_contains($query, 'insert into `activity_logs`')) {
                $shouldFail = false;
                throw new \RuntimeException('Simulated handover activity log failure');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->staff)->post(route('borrowing.handover.store', $requestId), $payload);
            self::fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Simulated handover activity log failure', $exception->getMessage());
        }

        $this->assertSame('approved', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
        $this->assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        $this->assertSame(0, DB::table('handovers')->where('request_id', $requestId)->count());
        $this->assertSame(0, DB::table('handover_items')->count());
        $this->assertSame(0, DB::table('stock_movements')->where('event_kind', 'handover')->count());
    }

    public function test_staff_cannot_review_own_request_and_borrower_cannot_review(): void
    {
        $staffRequestId = $this->createBorrowRequest($this->staff->id);
        $this->actingAs($this->staff)
            ->get(route('borrowing.show', $staffRequestId))
            ->assertOk()
            ->assertDontSee('Duyệt phiếu')
            ->assertDontSee('Từ chối phiếu');
        $this->post(route('borrowing.approve', $staffRequestId))
            ->assertForbidden();
        $this->post(route('borrowing.reject', $staffRequestId), ['rejection_reason' => 'Không phù hợp.'])
            ->assertForbidden();
        self::assertSame('submitted', DB::table('borrow_requests')->where('id', $staffRequestId)->value('status'));

        $borrowerRequestId = $this->createBorrowRequest($this->borrower->id);
        $otherBorrower = $this->user('borrower');
        $otherBorrowerRequestId = $this->createBorrowRequest($otherBorrower->id);

        $this->get(route('borrowing.show', $borrowerRequestId))
            ->assertOk()
            ->assertSee('Duyệt phiếu')
            ->assertSee('Từ chối phiếu');

        $this->actingAs($this->borrower)
            ->get(route('borrowing.show', $borrowerRequestId))
            ->assertRedirect(route('personal.borrowing.show', $borrowerRequestId));
        $this->get(route('personal.borrowing.show', $borrowerRequestId))
            ->assertOk()
            ->assertDontSee('Duyệt phiếu')
            ->assertDontSee('Từ chối phiếu');
        $this->post(route('borrowing.approve', $borrowerRequestId))
            ->assertForbidden();
        $this->post(route('borrowing.reject', $borrowerRequestId), ['rejection_reason' => 'Không phù hợp.'])
            ->assertForbidden();

        $this->actingAs($otherBorrower)
            ->get(route('borrowing.show', $borrowerRequestId))
            ->assertNotFound();
        $this->get(route('personal.borrowing.show', $borrowerRequestId))
            ->assertNotFound();
        $this->post(route('borrowing.approve', $borrowerRequestId))
            ->assertForbidden();
        $this->post(route('borrowing.reject', $borrowerRequestId), ['rejection_reason' => 'Không phù hợp.'])
            ->assertForbidden();
        $this->actingAs($this->borrower)
            ->post(route('borrowing.approve', $otherBorrowerRequestId))
            ->assertForbidden();

        self::assertSame('submitted', DB::table('borrow_requests')->where('id', $borrowerRequestId)->value('status'));
        self::assertSame('submitted', DB::table('borrow_requests')->where('id', $otherBorrowerRequestId)->value('status'));
    }

    public function test_borrower_can_view_own_damage_reports_while_staff_can_view_all(): void
    {
        $this->createBorrowRequest($this->borrower->id);
        $this->actingAs($this->staff)->get('/borrowing')->assertOk()->assertSee('Người dùng borrower');
        $this->actingAs($this->borrower)->get('/maintenance')->assertOk();
        $this->actingAs($this->staff)->get('/maintenance')->assertOk()->assertSee('Chưa có báo cáo hỏng hoặc bảo trì phù hợp');

        $reportId = DB::table('damage_reports')->insertGetId([
            'equipment_type_id' => $this->equipmentTypeId,
            'quantity' => 1,
            'source_balance_id' => $this->balanceId,
            'reporter_id' => $this->borrower->id,
            'description' => 'Sự cố thiết bị kiểm thử',
            'status' => 'open',
            'reported_at' => now('UTC'),
        ]);
        DB::table('maintenance_jobs')->insert([
            'damage_report_id' => $reportId,
            'equipment_type_id' => $this->equipmentTypeId,
            'source_balance_id' => $this->balanceId,
            'quantity' => 1,
            'technician_id' => $this->staff->id,
            'started_at' => now('UTC'),
            'accepted_at' => now('UTC'),
            'status' => 'accepted',
            'repaired_quantity' => 1,
            'damaged_quantity' => 0,
            'retired_quantity' => 0,
        ]);

        $this->actingAs($this->staff)
            ->get('/maintenance')
            ->assertOk()
            ->assertSee('Sự cố thiết bị kiểm thử')
            ->assertSee('Đã sửa xong')
            ->assertDontSee('accepted')
            ->assertDontSee('·')
            ->assertSee('Thiết bị kiểm thử');

        $this->actingAs($this->borrower)
            ->get('/maintenance')
            ->assertOk()
            ->assertSee('Sự cố thiết bị kiểm thử');
        $otherBorrower = $this->user('borrower');
        $this->actingAs($otherBorrower)
            ->get(route('maintenance.reports.show', $reportId))
            ->assertNotFound();
    }

    public function test_request_status_note_is_spaced_from_the_panel_below(): void
    {
        $overdueId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', dueAt: now('UTC')->subHours(2));
        $this->createHandover($overdueId, $this->borrower->id);
        $returnedOnTimeId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', dueAt: now('UTC')->addHours(2));
        $this->createReturnRequest($this->createHandover($returnedOnTimeId, $this->borrower->id));
        DB::table('borrow_requests')->where('id', $returnedOnTimeId)->update(['due_at' => now('UTC')->addMinute()]);

        $this->actingAs($this->staff);
        $this->get(route('borrowing.show', $overdueId))->assertOk()->assertSee('Chưa có xác nhận trả.')->assertSee('<p class="meta-strip request-status-note">', false);
        $this->travel(5)->minutes();
        $this->get(route('borrowing.show', $returnedOnTimeId))->assertOk()->assertSee('Yêu cầu trả đã gửi đúng hạn')->assertSee('<p class="meta-strip request-status-note">', false);
    }

    public function test_staff_wording_and_centered_damage_form(): void
    {
        $note = 'Các thông tin trên do trường quản lý.';

        $this->actingAs($this->staff);
        $this->get('/borrowing')->assertOk()->assertSee('<span>Chờ bàn giao</span>', false)->assertDontSee('<span>Chờ nhận</span>', false);
        $this->get('/tai-khoan')->assertOk()->assertDontSee($note);
        $this->get(route('maintenance.reports.create'))->assertOk()->assertSee('<div class="page-narrow">', false);

        $this->actingAs($this->borrower);
        $this->get('/tai-khoan')->assertOk()->assertSee($note);
        $this->get(route('personal.maintenance.reports.create'))->assertOk()->assertSee('<div class="page-narrow">', false);
    }

    public function test_damage_form_hides_its_fields_when_there_is_nothing_to_report(): void
    {
        $hidden = ['<div class="damage-report-row" hidden>', '<div class="damage-description-field" hidden>', '<button class="primary" type="submit" hidden disabled>Gửi báo hỏng</button>'];
        $shown = ['<div class="damage-report-row">', '<div class="damage-description-field">', '<button class="primary" type="submit">Gửi báo hỏng</button>'];
        $message = 'Hiện không có thiết bị thuộc phạm vi của bạn để chọn báo hỏng.';

        $this->actingAs($this->borrower);
        $page = $this->get(route('personal.maintenance.reports.create'))->assertOk()->assertSee($message)->assertSee('>Hủy</a>', false);
        $html = preg_replace(['/\s+/', '/ >/'], [' ', '>'], $page->getContent());
        foreach ($hidden as $part) {
            $this->assertStringContainsString($part, $html);
        }

        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $this->createHandoverItem($this->createHandover($requestId, $this->borrower->id), $requestId);
        $page = $this->get(route('personal.maintenance.reports.create'))->assertOk()->assertDontSee($message);
        $html = preg_replace(['/\s+/', '/ >/'], [' ', '>'], $page->getContent());
        foreach ($shown as $part) {
            $this->assertStringContainsString($part, $html);
        }
    }

    public function test_personal_damage_reports_link_to_a_request_the_staff_can_open(): void
    {
        $reports = [];
        foreach ([$this->borrower, $this->staff] as $owner) {
            foreach (['handover_item_id', 'return_item_id'] as $source) {
                $requestId = $this->createBorrowRequest($owner->id, status: 'handed_over');
                $handoverId = $this->createHandover($requestId, $owner->id);
                $sourceId = $this->createHandoverItem($handoverId, $requestId);
                if ($source === 'return_item_id') {
                    $sourceId = DB::table('return_items')->insertGetId([
                        'return_record_id' => $this->createReturnRequest($handoverId, $owner->id),
                        'handover_item_id' => $sourceId,
                        'good_quantity' => 0,
                        'damaged_quantity' => 1,
                        'missing_quantity' => 0,
                        'destination_location_id' => $this->locationId,
                    ]);
                }
                $reportId = DB::table('damage_reports')->insertGetId([
                    'equipment_type_id' => $this->equipmentTypeId,
                    'quantity' => 1,
                    $source => $sourceId,
                    'reporter_id' => $this->staff->id,
                    'description' => 'Không lên nguồn',
                    'status' => 'open',
                    'reported_at' => now('UTC'),
                ]);
                $reports[$reportId] = route($owner->is($this->staff) ? 'personal.borrowing.show' : 'borrowing.show', $requestId);
            }
        }

        $this->actingAs($this->staff);
        foreach ($reports as $reportId => $url) {
            $this->get(route('personal.maintenance.index'))->assertOk()->assertSee('href="'.$url.'"', false);
            $this->get(route('personal.maintenance.reports.show', $reportId))->assertOk()->assertSee('href="'.$url.'"', false);
            $this->get($url)->assertOk();
        }
    }

    public function test_staff_can_report_warehouse_damage_and_retry_without_double_counting(): void
    {
        $token = (string) Str::ulid();
        $payload = [
            'source' => 'stock:'.$this->balanceId,
            'quantity' => 1,
            'description' => 'Nứt vỏ khi kiểm tra tại tủ.',
            'submission_token' => $token,
        ];

        $this->actingAs($this->staff)
            ->get(route('maintenance.reports.create'))
            ->assertOk()
            ->assertSee('Thiết bị kiểm thử')
            ->assertSee('Gửi báo cáo');
        $this->post(route('maintenance.reports.store'), $payload)
            ->assertRedirect();

        $report = DB::table('damage_reports')->first();
        self::assertNotNull($report);
        self::assertSame($this->equipmentTypeId, (int) $report->equipment_type_id);
        self::assertSame(1, (int) $report->quantity);
        self::assertSame($this->balanceId, (int) $report->source_balance_id);
        self::assertNull($report->handover_item_id);
        self::assertNull($report->return_item_id);
        self::assertSame($this->staff->id, (int) $report->reporter_id);
        self::assertSame('open', $report->status);
        self::assertSame('Nứt vỏ khi kiểm tra tại tủ.', $report->description);
        self::assertNotNull($report->reported_at);
        self::assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));

        $damagedBalance = DB::table('stock_balances')
            ->where('equipment_type_id', $this->equipmentTypeId)
            ->where('location_id', $this->locationId)
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'blocked')
            ->first();
        self::assertNotNull($damagedBalance);
        self::assertSame(1, (int) $damagedBalance->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'from_balance_id' => $this->balanceId,
            'to_balance_id' => $damagedBalance->id,
            'quantity' => 1,
            'event_kind' => 'damage_report',
            'damage_report_id' => $report->id,
            'idempotency_key' => 'damage-report-'.$report->id,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'damage_report',
            'subject_id' => $report->id,
            'actor_id' => $this->staff->id,
            'action' => 'report',
        ]);

        $this->post(route('maintenance.reports.store'), $payload)
            ->assertRedirect(route('maintenance.reports.show', $report->id));
        self::assertSame(1, DB::table('damage_reports')->count());
        self::assertSame(1, DB::table('stock_movements')->where('event_kind', 'damage_report')->count());
        self::assertSame(1, (int) DB::table('stock_balances')->where('id', $damagedBalance->id)->value('quantity'));

        $this->from(route('maintenance.reports.create'))
            ->post(route('maintenance.reports.store'), [
                ...$payload,
                'description' => 'Mô tả khác nhưng dùng lại mã gửi cũ.',
            ])
            ->assertRedirect(route('maintenance.reports.create'))
            ->assertSessionHasErrors('submission_token');
        self::assertSame(1, DB::table('damage_reports')->count());
        self::assertSame(1, DB::table('stock_movements')->where('event_kind', 'damage_report')->count());
        self::assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        self::assertSame(1, (int) DB::table('stock_balances')->where('id', $damagedBalance->id)->value('quantity'));

        $this->actingAs($this->borrower)
            ->get(route('maintenance.reports.show', $report->id))
            ->assertNotFound();
        $this->post(route('maintenance.reports.store'), [
            ...$payload,
            'submission_token' => (string) Str::ulid(),
        ])->assertForbidden();
    }

    public function test_borrowed_damage_reports_are_scoped_capped_and_do_not_change_stock(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 2);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: 2);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);

        $otherBorrower = $this->user('borrower');
        $otherRequestId = $this->createBorrowRequest($otherBorrower->id, status: 'handed_over', quantity: 1);
        $otherHandoverId = $this->createHandover($otherRequestId, $otherBorrower->id);
        $otherHandoverItemId = $this->createHandoverItem($otherHandoverId, $otherRequestId);

        $payload = [
            'source' => 'handover:'.$handoverItemId,
            'quantity' => 2,
            'description' => 'Thiết bị phát tiếng lạ khi đang sử dụng.',
            'submission_token' => (string) Str::ulid(),
        ];
        $this->actingAs($this->borrower)
            ->post(route('maintenance.reports.store'), $payload)
            ->assertRedirect();
        $report = DB::table('damage_reports')->where('handover_item_id', $handoverItemId)->first();
        self::assertNotNull($report);
        self::assertSame(2, (int) $report->quantity);
        self::assertNull($report->source_balance_id);
        self::assertSame($this->borrower->id, (int) $report->reporter_id);
        self::assertSame(0, DB::table('stock_movements')->count());
        self::assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));

        $this->from(route('maintenance.reports.create'))
            ->post(route('maintenance.reports.store'), [
                'source' => 'handover:'.$handoverItemId,
                'quantity' => 2,
                'description' => 'Thiết bị phát tiếng lạ khi đang sử dụng.',
                'submission_token' => (string) Str::ulid(),
            ])
            ->assertRedirect(route('maintenance.reports.create'))
            ->assertSessionHasErrors('source');
        $this->from(route('maintenance.reports.create'))
            ->post(route('maintenance.reports.store'), [
                'source' => 'handover:'.$handoverItemId,
                'quantity' => 1,
                'description' => 'Một lỗi phát sinh khác.',
                'submission_token' => (string) Str::ulid(),
            ])
            ->assertRedirect(route('maintenance.reports.create'))
            ->assertSessionHasErrors('quantity');
        $this->from(route('maintenance.reports.create'))
            ->actingAs($this->borrower)
            ->post(route('maintenance.reports.store'), [
                'source' => 'handover:'.$otherHandoverItemId,
                'quantity' => 1,
                'description' => 'Báo thiết bị của người khác.',
                'submission_token' => (string) Str::ulid(),
            ])
            ->assertRedirect(route('maintenance.reports.create'))
            ->assertSessionHasErrors('source');
        self::assertSame(1, DB::table('damage_reports')->count());
    }

    public function test_returned_damage_report_uses_return_item_without_changing_stock(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId);
        $returnRecordId = DB::table('return_records')->insertGetId([
            'handover_id' => $handoverId,
            'requested_by' => $this->borrower->id,
            'requested_at' => now('UTC'),
            'received_by' => $this->staff->id,
            'received_at' => now('UTC'),
            'status' => 'confirmed',
        ]);
        $returnItemId = DB::table('return_items')->insertGetId([
            'return_record_id' => $returnRecordId,
            'handover_item_id' => $handoverItemId,
            'good_quantity' => 0,
            'damaged_quantity' => 1,
            'missing_quantity' => 0,
            'destination_location_id' => $this->locationId,
        ]);
        $payload = [
            'source' => 'return:'.$returnItemId,
            'quantity' => 1,
            'description' => 'Mô tả bổ sung sau khi tiếp nhận trả.',
            'submission_token' => (string) Str::ulid(),
        ];

        $this->actingAs($this->staff)
            ->post(route('maintenance.reports.store'), $payload)
            ->assertRedirect();
        $report = DB::table('damage_reports')->where('return_item_id', $returnItemId)->first();
        self::assertNotNull($report);
        self::assertSame(1, (int) $report->quantity);
        self::assertNull($report->source_balance_id);
        self::assertNull($report->handover_item_id);
        self::assertSame($this->staff->id, (int) $report->reporter_id);
        self::assertSame(0, DB::table('stock_movements')->count());
        self::assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
    }

    public function test_borrowed_damage_report_is_reused_when_return_confirms_the_same_damage(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 2);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: 2);
        $existingReportId = DB::table('damage_reports')->insertGetId([
            'equipment_type_id' => $this->equipmentTypeId,
            'quantity' => 1,
            'source_balance_id' => null,
            'handover_item_id' => $handoverItemId,
            'return_item_id' => null,
            'reporter_id' => $this->borrower->id,
            'description' => 'Một thiết bị có tiếng lạ khi đang sử dụng.',
            'status' => 'open',
            'reported_at' => now('UTC')->subHour(),
        ]);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $returnRecordId = $this->createReturnRequest($handoverId);

        $this->actingAs($this->staff)
            ->post(route('borrowing.return.receive.store', $requestId), [
                'items' => [[
                    'handover_item_id' => $handoverItemId,
                    'good_quantity' => 0,
                    'damaged_quantity' => 2,
                    'missing_quantity' => 0,
                    'destination_location_id' => $this->locationId,
                    'damage_description' => 'Thiết bị phát tiếng lạ và vỏ bị nứt.',
                ]],
                'debt_due_date' => '2026-12-29',
                'commitment_note' => 'Mua trả đúng loại.',
            ])
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');

        $returnItem = DB::table('return_items')->where('return_record_id', $returnRecordId)->first();
        $reports = DB::table('damage_reports')
            ->where('return_item_id', $returnItem->id)
            ->orderBy('id')
            ->get();
        self::assertCount(2, $reports);
        self::assertSame(2, (int) $reports->sum('quantity'));
        self::assertSame($handoverItemId, (int) $reports->first()->handover_item_id);
        self::assertSame($returnItem->id, (int) $reports->first()->return_item_id);
        self::assertSame(1, (int) $reports->last()->quantity);
        self::assertNull($reports->last()->handover_item_id);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'damage_report',
            'subject_id' => $existingReportId,
            'action' => 'verify_return',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'return_item_id' => $returnItem->id,
            'damage_report_id' => $reports->last()->id,
            'quantity' => 2,
            'event_kind' => 'return',
        ]);
    }

    public function test_borrowed_damage_report_is_linked_and_discrepancy_logged_when_return_confirms_good(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 2);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: 2);
        $reportId = DB::table('damage_reports')->insertGetId([
            'equipment_type_id' => $this->equipmentTypeId,
            'quantity' => 1,
            'source_balance_id' => null,
            'handover_item_id' => $handoverItemId,
            'return_item_id' => null,
            'reporter_id' => $this->borrower->id,
            'description' => 'Thiết bị phát tiếng lạ khi đang sử dụng.',
            'status' => 'open',
            'reported_at' => now('UTC')->subHour(),
        ]);
        $returnRecordId = $this->createReturnRequest($handoverId);

        $this->actingAs($this->staff)
            ->post(route('borrowing.return.receive.store', $requestId), [
                'items' => [[
                    'handover_item_id' => $handoverItemId,
                    'good_quantity' => 2,
                    'damaged_quantity' => 0,
                    'missing_quantity' => 0,
                    'destination_location_id' => $this->locationId,
                ]],
            ])
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHas('status');

        $returnItem = DB::table('return_items')->where('return_record_id', $returnRecordId)->first();
        $this->assertDatabaseHas('damage_reports', [
            'id' => $reportId,
            'return_item_id' => $returnItem->id,
        ]);
        $verification = DB::table('activity_logs')
            ->where('subject_type', 'damage_report')
            ->where('subject_id', $reportId)
            ->where('action', 'verify_return')
            ->first();
        self::assertNotNull($verification);
        self::assertSame(0, json_decode($verification->details_json, true)['confirmed_damaged_quantity']);
        self::assertSame(1, DB::table('damage_reports')->count());
    }

    public function test_maintenance_jobs_allocate_report_quantity_and_move_stock_only_when_started(): void
    {
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 3]);
        $this->actingAs($this->staff)
            ->post(route('maintenance.reports.store'), [
                'source' => 'stock:'.$this->balanceId,
                'quantity' => 3,
                'description' => 'Ba thiết bị cần kiểm tra và sửa chữa.',
                'submission_token' => (string) Str::ulid(),
            ])
            ->assertRedirect();
        $report = DB::table('damage_reports')->first();
        self::assertNotNull($report);

        $firstToken = (string) Str::ulid();
        $firstJobPayload = [
            'quantity' => 2,
            'technician_id' => $this->staff->id,
            'planned_at' => now('Asia/Ho_Chi_Minh')->addDay()->format('Y-m-d\TH:i'),
            'submission_token' => $firstToken,
        ];
        $this->post(route('maintenance.jobs.store', $report->id), $firstJobPayload)
            ->assertRedirect();
        $firstJob = DB::table('maintenance_jobs')->first();
        self::assertNotNull($firstJob);
        self::assertSame('scheduled', $firstJob->status);
        self::assertSame('in_progress', DB::table('damage_reports')->where('id', $report->id)->value('status'));
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'damage_report',
            'subject_id' => $report->id,
            'action' => 'accept',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'maintenance_job',
            'subject_id' => $firstJob->id,
            'action' => 'schedule',
        ]);

        $this->post(route('maintenance.jobs.store', $report->id), $firstJobPayload)
            ->assertRedirect(route('maintenance.jobs.show', $firstJob->id));
        self::assertSame(1, DB::table('maintenance_jobs')->count());

        $this->from(route('maintenance.jobs.create', $report->id))
            ->post(route('maintenance.jobs.store', $report->id), [
                ...$firstJobPayload,
                'quantity' => 1,
            ])
            ->assertRedirect(route('maintenance.jobs.create', $report->id))
            ->assertSessionHasErrors('submission_token');
        self::assertSame(1, DB::table('maintenance_jobs')->count());
        self::assertSame(0, DB::table('stock_movements')->where('event_kind', 'maintenance')->count());

        $this->from(route('maintenance.jobs.create', $report->id))
            ->post(route('maintenance.jobs.store', $report->id), [
                ...$firstJobPayload,
                'quantity' => 2,
                'submission_token' => (string) Str::ulid(),
            ])
            ->assertRedirect(route('maintenance.jobs.create', $report->id))
            ->assertSessionHasErrors('quantity');

        $secondJobPayload = [
            'quantity' => 1,
            'technician_id' => $this->staff->id,
            'planned_at' => null,
            'submission_token' => (string) Str::ulid(),
        ];
        $this->post(route('maintenance.jobs.store', $report->id), $secondJobPayload)
            ->assertRedirect();
        $secondJob = DB::table('maintenance_jobs')->where('id', '<>', $firstJob->id)->first();
        self::assertNotNull($secondJob);
        self::assertSame(3, (int) DB::table('stock_balances')
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'blocked')
            ->value('quantity'));
        self::assertSame(0, DB::table('stock_balances')
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'maintenance')
            ->count());

        $this->actingAs($this->staff)
            ->post(route('maintenance.jobs.start', $firstJob->id))
            ->assertRedirect(route('maintenance.jobs.show', $firstJob->id))
            ->assertSessionHas('status');
        $this->post(route('maintenance.jobs.start', $secondJob->id))
            ->assertRedirect(route('maintenance.jobs.show', $secondJob->id))
            ->assertSessionHas('status');

        self::assertSame(0, (int) DB::table('stock_balances')
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'blocked')
            ->value('quantity'));
        $maintenanceBalance = DB::table('stock_balances')
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'maintenance')
            ->first();
        self::assertNotNull($maintenanceBalance);
        self::assertSame(3, (int) $maintenanceBalance->quantity);
        self::assertSame(2, DB::table('stock_movements')->where('event_kind', 'maintenance')->count());
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'maintenance_job',
            'subject_id' => $firstJob->id,
            'action' => 'start',
        ]);
        $this->actingAs($this->staff)
            ->get(route('maintenance.jobs.show', $firstJob->id))
            ->assertOk()
            ->assertSee('Công việc bảo trì #'.$firstJob->id);
        $this->get(route('maintenance.jobs.index'))
            ->assertOk()
            ->assertSee('Lịch công việc bảo trì');
        $stockSummary = EquipmentStock::byLocation()
            ->where('e.id', $this->equipmentTypeId)
            ->first();
        self::assertSame(0, (int) $stockSummary->ready);
        self::assertSame(3, (int) $stockSummary->maintenance);
    }

    public function test_job_for_borrowed_damage_waits_for_return_before_stock_can_enter_maintenance(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId);
        $this->actingAs($this->borrower)
            ->post(route('maintenance.reports.store'), [
                'source' => 'handover:'.$handoverItemId,
                'quantity' => 1,
                'description' => 'Thiết bị bị hỏng khi đang sử dụng.',
                'submission_token' => (string) Str::ulid(),
            ])
            ->assertRedirect();
        $report = DB::table('damage_reports')->first();
        self::assertNotNull($report);

        $this->actingAs($this->staff)
            ->post(route('maintenance.jobs.store', $report->id), [
                'quantity' => 1,
                'technician_id' => $this->staff->id,
                'planned_at' => null,
                'submission_token' => (string) Str::ulid(),
            ])
            ->assertRedirect();
        $job = DB::table('maintenance_jobs')->first();
        self::assertNotNull($job);
        self::assertNull($job->source_balance_id);
        self::assertSame(0, DB::table('stock_movements')->count());

        $otherTechnician = $this->user('staff');
        $this->actingAs($otherTechnician)
            ->post(route('maintenance.jobs.start', $job->id))
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->from(route('maintenance.jobs.show', $job->id))
            ->post(route('maintenance.jobs.start', $job->id))
            ->assertRedirect(route('maintenance.jobs.show', $job->id))
            ->assertSessionHasErrors('job');
        self::assertSame('scheduled', DB::table('maintenance_jobs')->where('id', $job->id)->value('status'));
        self::assertSame(0, DB::table('stock_movements')->count());

        $this->from(route('maintenance.jobs.show', $job->id))
            ->get(route('maintenance.jobs.show', $job->id))
            ->assertOk();
        $returnRecordId = $this->createReturnRequest($handoverId);
        $this->post(route('borrowing.return.receive.store', $requestId), [
            'items' => [[
                'handover_item_id' => $handoverItemId,
                'good_quantity' => 0,
                'damaged_quantity' => 1,
                'missing_quantity' => 0,
                'destination_location_id' => $this->locationId,
                'damage_description' => 'Thiết bị chưa sửa được khi trả.',
            ]],
            'debt_due_date' => '2026-12-29',
            'commitment_note' => 'Mua trả đúng loại.',
        ])->assertRedirect(route('borrowing.show', $requestId));
        self::assertSame(1, DB::table('damage_reports')->count());
        self::assertNotNull(DB::table('damage_reports')->where('id', $report->id)->value('return_item_id'));

        $this->post(route('maintenance.jobs.start', $job->id))
            ->assertRedirect(route('maintenance.jobs.show', $job->id))
            ->assertSessionHas('status', 'Đã bắt đầu bảo trì và chuyển thiết bị sang trạng thái đang bảo trì.');
        $updatedJob = DB::table('maintenance_jobs')->where('id', $job->id)->first();
        self::assertSame('in_progress', $updatedJob->status);
        self::assertNotNull($updatedJob->source_balance_id);
        $this->assertDatabaseHas('stock_movements', [
            'maintenance_job_id' => $job->id,
            'return_item_id' => DB::table('return_items')->where('return_record_id', $returnRecordId)->value('id'),
            'event_kind' => 'maintenance',
            'quantity' => 1,
        ]);
    }

    public function test_maintenance_schedule_requires_active_staff_technician(): void
    {
        $this->actingAs($this->staff)
            ->post(route('maintenance.reports.store'), [
                'source' => 'stock:'.$this->balanceId,
                'quantity' => 1,
                'description' => 'Thiết bị cần sửa.',
                'submission_token' => (string) Str::ulid(),
            ])
            ->assertRedirect();
        $report = DB::table('damage_reports')->first();
        $borrower = $this->user('borrower');

        $this->from(route('maintenance.jobs.create', $report->id))
            ->post(route('maintenance.jobs.store', $report->id), [
                'quantity' => 1,
                'technician_id' => $borrower->id,
                'planned_at' => null,
                'submission_token' => (string) Str::ulid(),
            ])
            ->assertRedirect(route('maintenance.jobs.create', $report->id))
            ->assertSessionHasErrors('technician_id');
        self::assertSame(0, DB::table('maintenance_jobs')->count());
    }

    public function test_assigned_technician_updates_progress_with_bounded_results_and_cost(): void
    {
        $jobId = $this->createMaintenanceJobForProgress(5, $this->staff->id);
        $payload = [
            'repaired_quantity' => 2,
            'damaged_quantity' => 1,
            'retired_quantity' => 1,
            'cost_amount' => '1250.50',
        ];

        $this->actingAs($this->staff)
            ->post(route('maintenance.jobs.progress', $jobId), $payload)
            ->assertRedirect(route('maintenance.jobs.show', $jobId))
            ->assertSessionHas('status');

        $job = DB::table('maintenance_jobs')->where('id', $jobId)->first();
        self::assertSame('in_progress', $job->status);
        self::assertSame(2, (int) $job->repaired_quantity);
        self::assertSame(1, (int) $job->damaged_quantity);
        self::assertSame(1, (int) $job->retired_quantity);
        self::assertSame('1250.50', $job->cost_amount);
        self::assertNull($job->accepted_at);
        self::assertSame(0, DB::table('stock_movements')->count());
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'maintenance_job',
            'subject_id' => $jobId,
            'action' => 'progress',
        ]);

        $otherTechnician = $this->user('staff');
        $this->actingAs($otherTechnician)
            ->post(route('maintenance.jobs.progress', $jobId), $payload)
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->from(route('maintenance.jobs.show', $jobId))
            ->post(route('maintenance.jobs.progress', $jobId), [
                ...$payload,
                'repaired_quantity' => 3,
                'damaged_quantity' => 2,
                'retired_quantity' => 1,
            ])
            ->assertRedirect(route('maintenance.jobs.show', $jobId))
            ->assertSessionHasErrors('repaired_quantity');

        $this->post(route('maintenance.jobs.progress', $jobId), [
            ...$payload,
            'cost_amount' => '-1',
        ])->assertSessionHasErrors('cost_amount');
        self::assertSame(1, DB::table('activity_logs')
            ->where('subject_type', 'maintenance_job')
            ->where('subject_id', $jobId)
            ->where('action', 'progress')
            ->count());
    }

    public function test_save_and_accept_in_one_step(): void
    {
        $jobId = $this->createMaintenanceJobForProgress(5, $this->staff->id);

        $this->actingAs($this->staff)
            ->get(route('maintenance.jobs.show', $jobId))
            ->assertOk()
            ->assertSee('Lưu và xác nhận sửa xong');

        $this->from(route('maintenance.jobs.show', $jobId))
            ->post(route('maintenance.jobs.progress', $jobId), [
                'repaired_quantity' => 2,
                'damaged_quantity' => 1,
                'retired_quantity' => 1,
                'accept' => '1',
            ])
            ->assertRedirect(route('maintenance.jobs.show', $jobId))
            ->assertSessionHasErrors('job');
        $job = DB::table('maintenance_jobs')->where('id', $jobId)->first();
        self::assertSame('in_progress', $job->status);
        self::assertSame(2, (int) $job->repaired_quantity);
        self::assertSame(0, DB::table('stock_movements')->count());

        $this->actingAs($this->user('staff'))
            ->post(route('maintenance.jobs.progress', $jobId), [
                'repaired_quantity' => 3,
                'damaged_quantity' => 1,
                'retired_quantity' => 1,
                'accept' => '1',
            ])
            ->assertForbidden();
        self::assertSame('in_progress', DB::table('maintenance_jobs')->where('id', $jobId)->value('status'));

        $this->actingAs($this->staff)
            ->post(route('maintenance.jobs.progress', $jobId), [
                'repaired_quantity' => 3,
                'damaged_quantity' => 1,
                'retired_quantity' => 1,
                'accept' => '1',
            ])
            ->assertRedirect(route('maintenance.jobs.show', $jobId))
            ->assertSessionHasNoErrors();
        self::assertSame('accepted', DB::table('maintenance_jobs')->where('id', $jobId)->value('status'));
        self::assertSame(3, (int) DB::table('stock_balances')
            ->where('physical_condition', 'good')
            ->where('use_state', 'ready')
            ->value('quantity'));
    }

    public function test_maintenance_acceptance_waits_for_complete_results_then_updates_stock_once(): void
    {
        $jobId = $this->createMaintenanceJobForProgress(5, $this->staff->id);
        $this->actingAs($this->staff)
            ->post(route('maintenance.jobs.progress', $jobId), [
                'repaired_quantity' => 2,
                'damaged_quantity' => 1,
                'retired_quantity' => 1,
                'cost_amount' => '25.00',
            ])
            ->assertRedirect(route('maintenance.jobs.show', $jobId));

        $this->from(route('maintenance.jobs.show', $jobId))
            ->post(route('maintenance.jobs.accept', $jobId))
            ->assertRedirect(route('maintenance.jobs.show', $jobId))
            ->assertSessionHasErrors('job');
        $this->post(route('maintenance.jobs.accept', $jobId))
            ->assertRedirect(route('maintenance.jobs.show', $jobId))
            ->assertSessionHasErrors('job');
        self::assertSame(0, DB::table('stock_movements')->count());
        self::assertSame('in_progress', DB::table('maintenance_jobs')->where('id', $jobId)->value('status'));
        self::assertSame(5, (int) DB::table('stock_balances')
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'maintenance')
            ->value('quantity'));

        $this->post(route('maintenance.jobs.progress', $jobId), [
            'repaired_quantity' => 2,
            'damaged_quantity' => 2,
            'retired_quantity' => 1,
            'cost_amount' => '25.00',
        ])->assertRedirect(route('maintenance.jobs.show', $jobId));
        $this->post(route('maintenance.jobs.accept', $jobId))
            ->assertRedirect(route('maintenance.jobs.show', $jobId))
            ->assertSessionHas('status');

        $job = DB::table('maintenance_jobs')->where('id', $jobId)->first();
        self::assertSame('accepted', $job->status);
        self::assertNotNull($job->accepted_at);
        self::assertSame(0, (int) DB::table('stock_balances')
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'maintenance')
            ->value('quantity'));
        self::assertSame(2, (int) DB::table('stock_balances')
            ->where('physical_condition', 'good')
            ->where('use_state', 'ready')
            ->value('quantity'));
        self::assertSame(2, (int) DB::table('stock_balances')
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'blocked')
            ->value('quantity'));
        self::assertSame(1, (int) DB::table('stock_balances')
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'retired')
            ->value('quantity'));
        self::assertSame(3, DB::table('stock_movements')
            ->where('maintenance_job_id', $jobId)
            ->where('event_kind', 'maintenance')
            ->count());
        self::assertSame(2, (int) EquipmentStock::byLocation()
            ->where('e.id', $this->equipmentTypeId)
            ->first()->ready);
        self::assertSame(0, (int) EquipmentStock::byLocation()
            ->where('e.id', $this->equipmentTypeId)
            ->first()->maintenance);
        self::assertSame('closed', DB::table('damage_reports')
            ->where('id', $job->damage_report_id)
            ->value('status'));

        $this->from(route('maintenance.jobs.show', $jobId))
            ->post(route('maintenance.jobs.accept', $jobId))
            ->assertRedirect(route('maintenance.jobs.show', $jobId))
            ->assertSessionHasErrors('job');
        $this->post(route('maintenance.jobs.accept', $jobId))
            ->assertRedirect(route('maintenance.jobs.show', $jobId))
            ->assertSessionHasErrors('job');
        $this->post(route('maintenance.jobs.progress', $jobId), [
            'repaired_quantity' => 5,
            'damaged_quantity' => 0,
            'retired_quantity' => 0,
            'cost_amount' => '25.00',
        ])->assertRedirect(route('maintenance.jobs.show', $jobId))
            ->assertSessionHasErrors('job');
        self::assertSame(3, DB::table('stock_movements')
            ->where('maintenance_job_id', $jobId)
            ->where('event_kind', 'maintenance')
            ->count());
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'maintenance_job',
            'subject_id' => $jobId,
            'action' => 'accept',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'damage_report',
            'subject_id' => $job->damage_report_id,
            'action' => 'close',
        ]);
    }

    public function test_all_repaired_quantity_returns_to_ready_stock_and_closes_report(): void
    {
        $jobId = $this->createMaintenanceJobForProgress(4, $this->staff->id);
        $job = DB::table('maintenance_jobs')->where('id', $jobId)->first();
        $totalBefore = (int) DB::table('stock_balances')
            ->where('equipment_type_id', $this->equipmentTypeId)
            ->sum('quantity');

        $this->actingAs($this->staff)
            ->post(route('maintenance.jobs.progress', $jobId), [
                'repaired_quantity' => 4,
                'damaged_quantity' => 0,
                'retired_quantity' => 0,
                'cost_amount' => null,
            ])
            ->assertRedirect(route('maintenance.jobs.show', $jobId));
        $this->post(route('maintenance.jobs.accept', $jobId))
            ->assertRedirect(route('maintenance.jobs.show', $jobId))
            ->assertSessionHas('status');

        self::assertSame(4, (int) DB::table('stock_balances')
            ->where('equipment_type_id', $this->equipmentTypeId)
            ->where('physical_condition', 'good')
            ->where('use_state', 'ready')
            ->value('quantity'));
        self::assertSame(0, (int) DB::table('stock_balances')
            ->where('equipment_type_id', $this->equipmentTypeId)
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'maintenance')
            ->value('quantity'));
        self::assertSame($totalBefore, (int) DB::table('stock_balances')
            ->where('equipment_type_id', $this->equipmentTypeId)
            ->sum('quantity'));
        self::assertSame('closed', DB::table('damage_reports')
            ->where('id', $job->damage_report_id)
            ->value('status'));
        self::assertSame(1, DB::table('stock_movements')
            ->where('maintenance_job_id', $jobId)
            ->count());
    }

    public function test_damage_report_remains_in_progress_until_its_full_quantity_is_processed(): void
    {
        $jobId = $this->createMaintenanceJobForProgress(3, $this->staff->id, 5);
        $job = DB::table('maintenance_jobs')->where('id', $jobId)->first();
        $this->actingAs($this->staff)
            ->post(route('maintenance.jobs.progress', $jobId), [
                'repaired_quantity' => 3,
                'damaged_quantity' => 0,
                'retired_quantity' => 0,
                'cost_amount' => null,
            ])
            ->assertRedirect(route('maintenance.jobs.show', $jobId));
        $this->post(route('maintenance.jobs.accept', $jobId))
            ->assertRedirect(route('maintenance.jobs.show', $jobId))
            ->assertSessionHas('status');

        self::assertSame('in_progress', DB::table('damage_reports')
            ->where('id', $job->damage_report_id)
            ->value('status'));
    }

    public function test_history_keeps_return_request_after_confirmation_and_scopes_borrower_rows(): void
    {
        DB::table('damage_reports')->insert([
            'equipment_type_id' => $this->equipmentTypeId,
            'quantity' => 1,
            'source_balance_id' => $this->balanceId,
            'handover_item_id' => null,
            'return_item_id' => null,
            'reporter_id' => $this->borrower->id,
            'description' => 'Báo hỏng đã được xử lý.',
            'status' => 'closed',
            'reported_at' => now('UTC')->subDay(),
        ]);

        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId);
        $this->actingAs($this->borrower)
            ->post(route('borrowing.return.store', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId));

        $this->actingAs($this->staff)
            ->post(route('borrowing.return.receive.store', $requestId), [
                'items' => [[
                    'handover_item_id' => $handoverItemId,
                    'good_quantity' => 1,
                    'damaged_quantity' => 0,
                    'missing_quantity' => 0,
                    'destination_location_id' => $this->locationId,
                ]],
            ])
            ->assertRedirect(route('borrowing.show', $requestId));

        $otherBorrower = $this->user('borrower');
        DB::table('users')->where('id', $otherBorrower->id)->update(['full_name' => 'Người dùng ngoài phạm vi']);
        $this->createBorrowRequest($otherBorrower->id);

        $pastDue = now('UTC')->subDay();
        $overdueRequestId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'handed_over',
            dueAt: $pastDue
        );
        $overdueHandoverId = $this->createHandover($overdueRequestId, $this->borrower->id);
        $this->createHandoverItem($overdueHandoverId, $overdueRequestId);
        $timelyRequestId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'handed_over',
            dueAt: $pastDue
        );
        $timelyHandoverId = $this->createHandover($timelyRequestId, $this->borrower->id);
        $timelyReturnId = $this->createReturnRequest($timelyHandoverId);
        DB::table('return_records')->where('id', $timelyReturnId)->update([
            'requested_at' => $pastDue->copy()->subMinute(),
        ]);

        $this->actingAs($this->borrower)
            ->get(route('history.index'))
            ->assertOk()
            ->assertSee('Đăng ký mượn')
            ->assertSee('Bàn giao thiết bị')
            ->assertSee('Yêu cầu trả')
            ->assertSee('Xác nhận trả')
            ->assertSee('Đã xử lý')
            ->assertDontSee('Người dùng ngoài phạm vi');
        $this->get(route('history.index', ['status' => 'overdue']))
            ->assertOk()
            ->assertSee(route('borrowing.show', $overdueRequestId))
            ->assertDontSee(route('borrowing.show', $timelyRequestId));

        $this->actingAs($this->staff)
            ->get(route('history.export'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    private function createMaintenanceJobForProgress(
        int $quantity,
        int $technicianId,
        ?int $reportQuantity = null
    ): int
    {
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $sourceBalanceId = DB::table('stock_balances')->insertGetId([
            'equipment_type_id' => $this->equipmentTypeId,
            'location_id' => $this->locationId,
            'physical_condition' => 'damaged',
            'use_state' => 'blocked',
            'quantity' => 0,
        ]);
        DB::table('stock_balances')->insert([
            'equipment_type_id' => $this->equipmentTypeId,
            'location_id' => $this->locationId,
            'physical_condition' => 'damaged',
            'use_state' => 'maintenance',
            'quantity' => $quantity,
        ]);
        $reportId = DB::table('damage_reports')->insertGetId([
            'equipment_type_id' => $this->equipmentTypeId,
            'quantity' => $reportQuantity ?? $quantity,
            'source_balance_id' => $sourceBalanceId,
            'reporter_id' => $this->staff->id,
            'description' => 'Thiết bị đang chờ bảo trì trong kiểm thử.',
            'status' => 'in_progress',
            'reported_at' => now('UTC'),
        ]);

        return DB::table('maintenance_jobs')->insertGetId([
            'damage_report_id' => $reportId,
            'equipment_type_id' => $this->equipmentTypeId,
            'source_balance_id' => $sourceBalanceId,
            'quantity' => $quantity,
            'technician_id' => $technicianId,
            'planned_at' => now('UTC')->subHour(),
            'started_at' => now('UTC')->subMinutes(30),
            'accepted_at' => null,
            'status' => 'in_progress',
            'repaired_quantity' => 0,
            'damaged_quantity' => 0,
            'retired_quantity' => 0,
            'cost_amount' => null,
        ]);
    }

    public function test_reporter_is_notified_once_when_damage_report_is_closed(): void
    {
        foreach ([[$this->borrower->id, 1], [$this->staff->id, 0]] as [$reporterId, $expected]) {
            DB::table('stock_balances')->where('equipment_type_id', $this->equipmentTypeId)->where('id', '<>', $this->balanceId)->update(['location_id' => DB::table('locations')->insertGetId(['room_id' => $this->roomId, 'code' => (string) Str::ulid(), 'name' => 'Tủ cũ'])]);
            $jobId = $this->createMaintenanceJobForProgress(1, $this->staff->id);
            $reportId = (int) DB::table('maintenance_jobs')->where('id', $jobId)->value('damage_report_id');
            DB::table('damage_reports')->where('id', $reportId)->update(['reporter_id' => $reporterId]);
            DB::table('maintenance_jobs')->where('id', $jobId)->update(['repaired_quantity' => 1]);

            $this->actingAs($this->staff)->post(route('maintenance.jobs.accept', $jobId))->assertSessionHasNoErrors();
            $notices = DB::table('notifications')->where('user_id', $reporterId)->where('kind', 'damage_closed')->get();
            self::assertCount($expected, $notices);
            if ($expected === 1) {
                self::assertSame("Báo hỏng #{$reportId} đã xử lý xong", $notices[0]->title);
                $this->actingAs($this->borrower)->get('/thong-bao/'.$notices[0]->id)->assertRedirect("/muon-thiet-bi/bao-hong/{$reportId}");
                $this->get("/muon-thiet-bi/bao-hong/{$reportId}")->assertOk();
            }
        }
    }

    public function test_borrower_portal_banner_has_no_stats(): void
    {
        $this->actingAs($this->borrower)->get(route('borrower.home'))->assertOk()
            ->assertSee('class="bp-banner"', false)
            ->assertDontSee('bp-banner-stats', false);
    }

    public function test_borrower_portal_filters_category_and_ready_stock_and_shows_due_alerts(): void
    {
        DB::table('equipment_types')->where('id', $this->equipmentTypeId)->update(['category_id' => $this->categoryId('Máy đo')]);
        $emptyTypeId = DB::table('equipment_types')->insertGetId([
            'code' => 'TB-'.strtoupper((string) Str::ulid()),
            'name' => 'Cảm biến hết hàng',
            'category_id' => $this->categoryId('Cảm biến'),
            'qr_code' => (string) Str::ulid(),
        ]);

        $this->actingAs($this->borrower)
            ->get(route('borrower.home', ['category' => $this->categoryId('Máy đo')]))
            ->assertOk()
            ->assertSee('>Cảm biến</option>', false)
            ->assertViewHas('equipmentTypes', fn ($types) => $types->pluck('id')->all() === [$this->equipmentTypeId]);
        $this->get(route('borrower.home', ['only_ready' => '1']))
            ->assertOk()
            ->assertViewHas('equipmentTypes', fn ($types) => $types->pluck('id')->contains($this->equipmentTypeId)
                && !$types->pluck('id')->contains($emptyTypeId));
        $this->get(route('borrower.home', ['only_ready' => '2']))->assertSessionHasErrors('only_ready');
        $this->get(route('borrower.home'))->assertOk()->assertDontSee('bp-due-alerts', false);

        $now = now('UTC');
        $soonId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', dueAt: $now->copy()->addHours(3));
        $this->createHandover($soonId, $this->borrower->id);
        $lateId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', dueAt: $now->copy()->subHours(2));
        $this->createHandover($lateId, $this->borrower->id);
        $returningId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', dueAt: $now->copy()->subHour());
        $this->createReturnRequest($this->createHandover($returningId, $this->borrower->id));
        $laterId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', dueAt: $now->copy()->addDays(3));
        $this->createHandover($laterId, $this->borrower->id);
        $otherBorrower = $this->user('borrower');
        $otherId = $this->createBorrowRequest($otherBorrower->id, status: 'handed_over', dueAt: $now->copy()->subHour());
        $this->createHandover($otherId, $otherBorrower->id);

        $this->get(route('borrower.home'))
            ->assertOk()
            ->assertSee('bp-due-alerts', false)
            ->assertSeeInOrder(['Quá hạn trả', '>Phiếu #'.$lateId.'<', 'Sắp đến hạn trả', '>Phiếu #'.$soonId.'<'], false)
            ->assertViewHas('dueAlerts', fn ($alerts) => collect($alerts)->pluck('id')->sort()->values()->all() === collect([$soonId, $lateId])->sort()->values()->all());
    }

    public function test_borrower_equipment_detail_shows_specification_and_ready_stock_by_location(): void
    {
        DB::table('equipment_types')->where('id', $this->equipmentTypeId)->update(['category_id' => $this->categoryId('Máy đo'), 'specification' => "Dải đo 0–20 V\nSai số 1%"]);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 4]);
        $closedLocationId = DB::table('locations')->insertGetId(['room_id' => $this->roomId, 'code' => 'B', 'name' => 'Tủ đã khóa', 'is_active' => false]);
        DB::table('stock_balances')->insert(['equipment_type_id' => $this->equipmentTypeId, 'location_id' => $closedLocationId, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 9]);

        $url = route('borrower.equipment.show', $this->equipmentTypeId);
        $this->actingAs($this->borrower)
            ->get(route('borrower.home'))
            ->assertSee('data-equipment-preview-link', false)
            ->assertSee($url, false);
        $this->get($url)
            ->assertOk()
            ->assertSee('<html', false)
            ->assertSee('class="page-narrow"', false)
            ->assertSee('Dải đo 0–20 V')
            ->assertSee('Phòng thử nghiệm / Tủ thử nghiệm')
            ->assertDontSee('Tủ đã khóa')
            ->assertViewHas('locations', fn ($rows) => $rows->count() === 1 && (int) $rows->first()->quantity === 4);
        $this->get($url, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertDontSee('<html', false)
            ->assertDontSee('page-narrow')
            ->assertSee('Dải đo 0–20 V');

        DB::table('equipment_types')->where('id', $this->equipmentTypeId)->update(['is_active' => false]);
        $this->get($url)->assertNotFound();
    }

    public function test_repeat_request_prefills_room_and_active_items_but_not_dates(): void
    {
        $oldId = $this->createBorrowRequest($this->borrower->id, status: 'cancelled', quantity: 1);
        $oldRequest = DB::table('borrow_requests')->where('id', $oldId)->first();
        DB::table('borrow_requests')->where('id', $oldId)->update(['usage_room_id' => $this->roomId, 'session_start_at' => $oldRequest->pickup_at, 'session_end_at' => $oldRequest->due_at, 'purpose' => 'teaching']);
        $retiredTypeId = DB::table('equipment_types')->insertGetId([
            'code' => 'TB-'.strtoupper((string) Str::ulid()),
            'name' => 'Máy cũ đã ngừng',
            'qr_code' => (string) Str::ulid(),
            'is_active' => false,
        ]);
        DB::table('borrow_request_items')->insert(['request_id' => $oldId, 'equipment_type_id' => $retiredTypeId, 'source_location_id' => $this->locationId, 'quantity' => 2]);

        $this->actingAs($this->borrower)
            ->get(route('personal.borrowing.show', $oldId))
            ->assertOk()
            ->assertSee(route('personal.borrowing.create', ['from_request_id' => $oldId]), false)
            ->assertSee('Mượn lại từ phiếu này')
            ->assertSee('In phiếu')
            ->assertDontSee('Sửa phiếu');

        $this->get(route('personal.borrowing.create', ['from_request_id' => $oldId]))
            ->assertOk()
            ->assertSee('Máy cũ đã ngừng')
            ->assertSee('name="pickup_at" value=""', false)
            ->assertDontSee('name="purpose_confirmed" value="1" checked', false)
            ->assertViewHas('defaults', fn ($defaults) => (int) $defaults['usage_room_id'] === $this->roomId
                && $defaults['purpose'] === 'teaching'
                && !isset($defaults['pickup_at']))
            ->assertViewHas('initialItems', fn ($items) => $items === [[
                'equipment_type_id' => $this->equipmentTypeId,
                'source_location_id' => $this->locationId,
                'quantity' => 1,
            ]]);

        $otherId = $this->createBorrowRequest($this->user('borrower')->id, status: 'cancelled');
        $this->get(route('personal.borrowing.create', ['from_request_id' => $otherId]))
            ->assertOk()
            ->assertViewHas('defaults', fn ($defaults) => $defaults === [])
            ->assertViewHas('repeatWarning', null);
    }

    public function test_owner_edits_submitted_request_with_audit_and_blocks_others_or_reviewed(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 3]);
        $editUrl = route('personal.borrowing.edit', $requestId);

        $this->actingAs($this->borrower)
            ->get(route('personal.borrowing.show', $requestId))
            ->assertOk()
            ->assertSee($editUrl, false)
            ->assertSee('Sửa phiếu');
        $this->get($editUrl)
            ->assertOk()
            ->assertSee('Sửa phiếu mượn #'.$requestId)
            ->assertSee('name="_method" value="PATCH"', false)
            ->assertViewHas('initialItems', fn ($items) => count($items) === 1 && (int) $items[0]['equipment_type_id'] === $this->equipmentTypeId);

        $payload = $this->borrowingPayload([['equipment_type_id' => $this->equipmentTypeId, 'source_location_id' => $this->locationId, 'quantity' => 3]]);
        $payload['purpose'] = 'teaching';
        unset($payload['token']);
        $this->patch(route('personal.borrowing.update', $requestId), $payload)
            ->assertRedirect(route('personal.borrowing.show', $requestId))
            ->assertSessionHas('status', 'Đã cập nhật phiếu mượn.');
        $this->assertSame('teaching', DB::table('borrow_requests')->where('id', $requestId)->value('purpose'));
        $this->assertSame('submitted', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
        $this->assertSame(3, (int) DB::table('borrow_request_items')->where('request_id', $requestId)->sum('quantity'));
        $this->assertSame(1, DB::table('borrow_request_items')->where('request_id', $requestId)->count());
        $this->assertSame(3, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        $this->assertTrue(DB::table('activity_logs')->where('subject_type', 'borrow_request')->where('subject_id', $requestId)->where('action', 'update')->where('actor_id', $this->borrower->id)->exists());
        $this->get(route('personal.borrowing.show', $requestId))->assertSee('Cập nhật phiếu');

        $tooMany = $payload;
        $tooMany['items'][0]['quantity'] = 4;
        $this->patch(route('personal.borrowing.update', $requestId), $tooMany)->assertSessionHasErrors('items.0.quantity');
        $this->assertSame(3, (int) DB::table('borrow_request_items')->where('request_id', $requestId)->sum('quantity'));

        $this->actingAs($this->user('borrower'))->get($editUrl)->assertNotFound();
        $this->actingAs($this->staff)->get(route('borrowing.edit', $requestId))->assertNotFound();
        $this->actingAs($this->staff)->patch(route('borrowing.update', $requestId), $payload)->assertNotFound();

        DB::table('borrow_requests')->where('id', $requestId)->update(['status' => 'approved', 'reviewed_by' => $this->staff->id, 'reviewed_at' => now('UTC')]);
        $this->actingAs($this->borrower)->get($editUrl)->assertRedirect(route('personal.borrowing.show', $requestId));
        $payload['purpose'] = 'practice';
        $this->patch(route('personal.borrowing.update', $requestId), $payload)
            ->assertRedirect(route('personal.borrowing.show', $requestId))
            ->assertSessionHasErrors('status');
        $this->assertSame('teaching', DB::table('borrow_requests')->where('id', $requestId)->value('purpose'));
    }

    public function test_borrowing_list_shows_return_receiver_and_searches_by_hash_id_and_equipment_code(): void
    {
        $receiver = $this->user('staff');
        DB::table('users')->where('id', $receiver->id)->update(['full_name' => 'Nhân Viên Nhận Trả']);
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $returnId = $this->createReturnRequest($handoverId);
        DB::table('return_records')->where('id', $returnId)->update([
            'status' => 'confirmed',
            'received_by' => $receiver->id,
            'received_at' => now('UTC'),
        ]);
        $otherId = $this->createBorrowRequest($this->borrower->id);
        DB::table('borrow_request_items')->where('request_id', $otherId)->delete();
        $code = DB::table('equipment_types')->where('id', $this->equipmentTypeId)->value('code');

        $html = $this->actingAs($this->staff)
            ->get(route('borrowing.index'))
            ->assertOk()
            ->assertSee('class="borrowing-list-table table-cards"', false)
            ->assertSee('<td data-label="Trạng thái" class="col-nowrap">', false)
            ->assertSee('Nhận trả: Nhân Viên Nhận Trả')
            ->getContent();
        preg_match('#<table class="borrowing-list-table table-cards">\s*<thead>(.*?)</thead>#su', $html, $head);
        self::assertMatchesRegularExpression('#Mã phiếu</th>\s*<th class="col-nowrap">Trạng thái</th>.*?Người mượn</th>#su', $head[1] ?? '');

        $this->get(route('borrowing.index', ['q' => '#'.$requestId]))
            ->assertOk()
            ->assertViewHas('requests', fn ($requests) => collect($requests->items())->pluck('id')->contains($requestId));
        $this->get(route('borrowing.index', ['q' => $code]))
            ->assertOk()
            ->assertViewHas('requests', fn ($requests) => collect($requests->items())->pluck('id')->contains($requestId)
                && !collect($requests->items())->pluck('id')->contains($otherId));
    }

    public function test_maintenance_progress_errors_are_vietnamese_and_marked_on_fields(): void
    {
        $jobId = $this->createMaintenanceJobForProgress(5, $this->staff->id);

        $this->actingAs($this->staff)
            ->followingRedirects()
            ->from(route('maintenance.jobs.show', $jobId))
            ->post(route('maintenance.jobs.progress', $jobId), [
                'repaired_quantity' => -1,
                'damaged_quantity' => 0,
                'retired_quantity' => 0,
            ])
            ->assertOk()
            ->assertSee('Số lượng sửa được không được âm.')
            ->assertSee('<small class="field-error" role="alert">', false)
            ->assertSee('name="repaired_quantity" aria-invalid="true"', false)
            ->assertDontSee('The repaired quantity')
            ->assertDontSee('class="error"', false);
    }

    public function test_maintenance_histories_show_labels_instead_of_raw_json(): void
    {
        $jobId = $this->createMaintenanceJobForProgress(5, $this->staff->id);
        $reportId = (int) DB::table('maintenance_jobs')->where('id', $jobId)->value('damage_report_id');
        DB::table('activity_logs')->insert([
            'actor_id' => $this->staff->id,
            'subject_type' => 'damage_report',
            'subject_id' => $reportId,
            'action' => 'report',
            'details_json' => json_encode(['source_type' => 'stock', 'source_balance_id' => $this->balanceId, 'quantity' => 5, 'submission_token' => (string) Str::ulid()]),
            'happened_at' => now('UTC'),
        ]);
        $this->actingAs($this->staff)
            ->post(route('maintenance.jobs.progress', $jobId), [
                'repaired_quantity' => 2,
                'damaged_quantity' => 1,
                'retired_quantity' => 1,
                'cost_amount' => '150000.00',
            ])
            ->assertRedirect(route('maintenance.jobs.show', $jobId));

        $this->get(route('maintenance.reports.show', $reportId))
            ->assertOk()
            ->assertSee('Nguồn: Tồn kho')
            ->assertSee('Số lượng: 5')
            ->assertDontSee('submission_token')
            ->assertDontSee('source_balance_id')
            ->assertDontSee('<pre>', false);
        $this->get(route('maintenance.jobs.show', $jobId))
            ->assertOk()
            ->assertSee('Sửa được: 2')
            ->assertSee('Chi phí: 150.000 đ')
            ->assertDontSee('150.000,00 đ')
            ->assertDontSee('"current"', false)
            ->assertDontSee('<pre>', false);

        $lossCaseId = $this->createConfirmedMissingReturn(1)['loss_case_id'];
        $this->get(route('maintenance.loss-cases.show', $lossCaseId))
            ->assertOk()
            ->assertSee('Số lượng: 1')
            ->assertDontSee('return item id')
            ->assertDontSee('loss case id');
    }

    public function test_borrow_form_puts_equipment_before_times_and_fills_session_times(): void
    {
        $html = $this->actingAs($this->borrower)->get(route('personal.borrowing.create'))->assertOk()
            ->assertSee('function fillSession()', false)
            ->getContent();

        $this->assertLessThan(strpos($html, 'name="pickup_at"'), strpos($html, '<h2>Thiết bị cần mượn</h2>'));
    }

    public function test_borrow_form_can_remove_added_equipment_rows(): void
    {
        $this->actingAs($this->borrower)->get(route('personal.borrowing.create'))->assertOk()
            ->assertSee('class="button-cancel borrowing-item-remove"', false)
            ->assertSee('aria-label="Xóa thiết bị khỏi phiếu"', false);

        $payload = $this->borrowingPayload([[
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 2,
        ]]);
        $payload['items'] = [2 => $payload['items'][0]];

        $this->from(route('personal.borrowing.create'))
            ->post(route('personal.borrowing.store'), $payload)
            ->assertSessionHasErrors('items.2.quantity');

        $payload['items'][2]['quantity'] = 1;
        $this->post(route('personal.borrowing.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('borrow_request_items')->where('equipment_type_id', $this->equipmentTypeId)->count());
    }

    public function test_my_requests_page_is_compact_for_borrowers_only(): void
    {
        $this->createBorrowRequest($this->borrower->id);

        $this->actingAs($this->borrower)->get(route('personal.borrowing.index'))->assertOk()
            ->assertDontSee('class="summary-strip', false)
            ->assertSee('<details class="borrowing-filter-toggle">', false)
            ->assertSee('<summary>Lọc</summary>', false);
        $this->get(route('personal.borrowing.index', ['status' => 'submitted']))->assertOk()
            ->assertSee('<details class="borrowing-filter-toggle" open>', false);

        $this->actingAs($this->staff)->get(route('borrowing.index'))->assertOk()
            ->assertSee('class="summary-strip is-seven is-odd-count"', false)
            ->assertDontSee('<details class="borrowing-filter-toggle"', false);
    }

    public function test_empty_borrowing_form_marks_invalid_fields(): void
    {
        $this->actingAs($this->staff)
            ->followingRedirects()
            ->from(route('borrowing.create'))
            ->post(route('borrowing.store'), ['token' => (string) Str::ulid()])
            ->assertOk()
            ->assertSee('name="pickup_at" aria-invalid="true"', false)
            ->assertSee('name="purpose" aria-invalid="true"', false)
            ->assertSee('name="usage_room_id" aria-invalid="true"', false)
            ->assertSee('name="purpose_confirmed" aria-invalid="true"', false)
            ->assertSee('<span class="field-error" role="alert">', false);
    }

    public function test_tier_two_borrowing_screens_use_short_labels_and_prefill_return_form(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 3);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $this->createHandoverItem($handoverId, $requestId, quantity: 3);
        $this->createReturnRequest($handoverId);
        $receiveUrl = route('borrowing.return.receive.create', $requestId);

        $this->actingAs($this->staff)->get(route('borrowing.index'))
            ->assertOk()
            ->assertSee('Tạo phiếu mượn')
            ->assertSee('class="summary-strip is-seven is-odd-count"', false)
            ->assertSee('<th>Thao tác</th>', false)
            ->assertSee('<td><a class="button" href="'.$receiveUrl.'">', false)
            ->assertDontSee('Đăng ký mượn mới')
            ->assertDontSee('Chờ xét duyệt')
            ->assertDontSee('Đã hoàn trả');

        $this->get($receiveUrl)->assertOk()
            ->assertSee('name="items[0][good_quantity]" min="0" max="3" step="1" value="3"', false)
            ->assertSee('name="items[0][damaged_quantity]" min="0" max="3" step="1" value="0"', false)
            ->assertSee('name="items[0][missing_quantity]" min="0" max="3" step="1" value="0"', false);
        $handoverItemId = DB::table('handover_items')->where('handover_id', $handoverId)->value('id');
        $this->from($receiveUrl)->followingRedirects()
            ->post(route('borrowing.return.receive.store', $requestId), [
                'token' => (string) Str::ulid(),
                'items' => [['handover_item_id' => $handoverItemId, 'good_quantity' => 1, 'damaged_quantity' => 0, 'missing_quantity' => 0]],
            ])
            ->assertOk()
            ->assertSee('name="items[0][good_quantity]" min="0" max="3" step="1" value="1"', false);

        $this->get(route('borrowing.show', $requestId))->assertOk()
            ->assertSee('PHIẾU MƯỢN TRẢ THIẾT BỊ')
            ->assertSee('Phiếu #'.$requestId)
            ->assertDontSee('Giảng dạy')
            ->assertDontSee('Chờ xét duyệt');
    }

    public function test_tier_two_maintenance_screens_hide_internal_line_ids(): void
    {
        $jobId = $this->createMaintenanceJobForProgress(2, $this->staff->id, 3);
        $reportId = (int) DB::table('maintenance_jobs')->where('id', $jobId)->value('damage_report_id');
        DB::table('maintenance_jobs')->where('id', $jobId)->update(['status' => 'scheduled', 'started_at' => null]);

        $this->actingAs($this->staff)->get(route('maintenance.reports.show', $reportId))->assertOk()
            ->assertDontSee('Balance #')
            ->assertSee('<div class="heading-actions">', false);
        $this->get(route('maintenance.jobs.show', $jobId))->assertOk()
            ->assertSee('name="repaired_quantity"', false)
            ->assertDontSee('Bắt đầu bảo trì')
            ->assertDontSee('tồn kho maintenance');
        $this->get(route('maintenance.index'))->assertOk()->assertSee('<div class="heading-actions">', false);

        $lossCaseId = $this->createConfirmedMissingReturn(1)['loss_case_id'];
        $this->get(route('maintenance.loss-cases.index'))->assertOk()->assertDontSee('Dòng trả #');
        $this->get(route('maintenance.loss-cases.show', $lossCaseId))->assertOk()->assertDontSee('Dòng bàn giao');

        $loanId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $loanItemId = $this->createHandoverItem($this->createHandover($loanId, $this->borrower->id), $loanId);
        DB::table('damage_reports')->insert([
            'equipment_type_id' => $this->equipmentTypeId,
            'quantity' => 1,
            'handover_item_id' => $loanItemId,
            'reporter_id' => $this->borrower->id,
            'description' => 'Hỏng khi đang mượn.',
            'status' => 'open',
            'reported_at' => now('UTC'),
        ]);
        $this->get(route('maintenance.index'))->assertOk()
            ->assertSee('Thiết bị đang mượn')
            ->assertSee('Phiếu #'.$loanId)
            ->assertDontSee('công việc bảo trì</p>', false)
            ->assertDontSee('Dòng trả #')
            ->assertDontSee('Dòng bàn giao #');
        $this->get(route('maintenance.jobs.create', $reportId))->assertOk()
            ->assertSee('Nguồn')
            ->assertDontSee('Dòng trả #')
            ->assertDontSee('Dòng bàn giao #')
            ->assertDontSee('Tồn kho #');
    }

    public function test_tier_three_lists_use_strip_pending_tags_and_no_nested_panels(): void
    {
        $jobId = $this->createMaintenanceJobForProgress(2, $this->staff->id);
        $reportId = (int) DB::table('maintenance_jobs')->where('id', $jobId)->value('damage_report_id');

        $this->actingAs($this->staff)->get(route('borrowing.index'))->assertOk()
            ->assertSee('class="summary-strip is-seven is-odd-count"', false)
            ->assertDontSee('Danh sách phiếu mượn thiết bị')
            ->assertSee('<th class="col-nowrap">Trạng thái</th>', false);
        $this->get(route('maintenance.index'))->assertOk()
            ->assertSee('class="summary-strip" style="--kpi-cols: 4"', false)
            ->assertDontSee('Danh sách báo hỏng &amp; công việc bảo trì', false)
            ->assertSee('<span class="tag status-tag tag-pending">Đang xử lý</span>', false)
            ->assertDontSee('tag-warn', false);
        $this->get(route('maintenance.reports.show', $reportId))->assertOk()
            ->assertSee('<div class="heading-title">', false)
            ->assertSee('class="tag tag-pending"', false);

        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 2);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $this->createHandoverItem($handoverId, $requestId, quantity: 2);
        $this->createReturnRequest($handoverId);
        $show = $this->get(route('borrowing.show', $requestId))->assertOk()
            ->assertSee('<h2>Thông tin phiếu</h2>', false)
            ->assertSee('<h3>Người mượn</h3>', false)
            ->assertSee('<h3>Xét duyệt</h3>', false)
            ->assertDontSee('<h2>Người mượn</h2>', false)
            ->getContent();
        self::assertStringContainsString('<div class="heading-title">', $show);
        $this->get(route('borrowing.return.receive.create', $requestId))->assertOk()
            ->assertSee('<div class="borrowing-item-row">', false)
            ->assertDontSee('panel borrowing-item-row', false);
        $this->get(route('borrowing.create'))->assertOk()->assertDontSee('panel borrowing-item-row', false);
    }

    public function test_history_status_filter_matches_row_labels(): void
    {
        $this->createConfirmedMissingReturn(1);
        $jobId = $this->createMaintenanceJobForProgress(2, $this->staff->id);
        $this->actingAs($this->staff)->post(route('maintenance.jobs.progress', $jobId), [
            'repaired_quantity' => 1, 'damaged_quantity' => 0, 'retired_quantity' => 0,
        ])->assertSessionHasNoErrors();

        foreach (['in_progress' => 'Đang xử lý', 'repairing' => 'Đang bảo trì'] as $value => $label) {
            $this->get(route('history.index', ['status' => $value]))->assertOk()
                ->assertViewHas('events', fn ($events) => $events->total() > 0
                    && collect($events->items())->every(fn ($event) => $event->status_label === $label));
        }
        $this->get(route('history.index', ['status' => 'open']))->assertOk()
            ->assertViewHas('events', fn ($events) => collect($events->items())
                ->every(fn ($event) => $event->status_label === 'Chờ tiếp nhận'));
        $this->get(route('history.index'))->assertOk()
            ->assertViewHas('statuses', fn ($statuses) => !$statuses->contains('loss_open') && $statuses->contains('in_progress'));
        $csv = $this->get(route('history.export', ['status' => 'in_progress']))->assertOk()->streamedContent();
        $lines = preg_split('/\r?\n/', trim(preg_replace('/^\xEF\xBB\xBF/', '', $csv)));
        $statusIndex = array_search('Trạng thái', str_getcsv($lines[0]), true);
        $rows = array_map('str_getcsv', array_slice($lines, 1));
        self::assertNotFalse($statusIndex);
        self::assertNotEmpty($rows);
        self::assertSame(['Đang xử lý'], array_values(array_unique(array_column($rows, $statusIndex))));
    }

    public function test_maintenance_and_history_search_accept_hash_ids(): void
    {
        $lossCaseId = $this->createConfirmedMissingReturn(1)['loss_case_id'];
        $lossRequestId = (int) DB::table('loss_cases as lc')
            ->join('return_items as ri', 'ri.id', '=', 'lc.return_item_id')
            ->join('return_records as rr', 'rr.id', '=', 'ri.return_record_id')
            ->join('handovers as h', 'h.id', '=', 'rr.handover_id')
            ->where('lc.id', $lossCaseId)
            ->value('h.request_id');
        $jobId = $this->createMaintenanceJobForProgress(2, $this->staff->id);
        $reportId = (int) DB::table('maintenance_jobs')->where('id', $jobId)->value('damage_report_id');

        $this->actingAs($this->staff)->get(route('maintenance.index', ['q' => '#'.$reportId]))->assertOk()
            ->assertViewHas('reports', fn ($rows) => in_array($reportId, collect($rows->items())->pluck('id')->map(fn ($id) => (int) $id)->all(), true));
        $this->get(route('maintenance.jobs.index', ['q' => '#'.$jobId]))->assertOk()
            ->assertViewHas('jobs', fn ($rows) => in_array($jobId, collect($rows->items())->pluck('id')->map(fn ($id) => (int) $id)->all(), true));
        $this->get(route('maintenance.loss-cases.index', ['q' => '#'.$lossCaseId]))->assertOk()
            ->assertViewHas('lossCases', fn ($rows) => in_array($lossCaseId, collect($rows->items())->pluck('id')->map(fn ($id) => (int) $id)->all(), true));
        $this->get(route('history.index', ['q' => '#'.$lossRequestId]))->assertOk()
            ->assertViewHas('events', fn ($events) => in_array($lossRequestId, collect($events->items())->pluck('request_id')->map(fn ($id) => (int) $id)->all(), true));
    }

    public function test_maintenance_activity_request_id_has_no_zero_padding(): void
    {
        self::assertSame(['Phiếu mượn: #7'], \App\Support\MaintenanceActivityFormatter::items(['request_id' => 7]));
    }

    public function test_borrower_my_requests_tab_is_active_on_personal_routes(): void
    {
        $this->actingAs($this->borrower)
            ->get(route('personal.borrowing.index'))
            ->assertOk()
            ->assertSee('<a class="active" href="'.route('personal.borrowing.index').'">', false);
        $this->get(route('borrower.home'))
            ->assertOk()
            ->assertDontSee('<a class="active" href="'.route('personal.borrowing.index').'">', false);
        $this->actingAs($this->staff)
            ->get(route('personal.borrowing.index'))
            ->assertOk()
            ->assertSee('<a class="active" href="'.route('personal.borrowing.index').'">', false);
    }

    public function test_borrow_form_highlights_borrow_tab(): void
    {
        $this->actingAs($this->borrower)
            ->get(route('personal.borrowing.create'))
            ->assertOk()
            ->assertSee('<a class="active" href="'.route('borrower.home').'">', false)
            ->assertDontSee('<a class="active" href="'.route('personal.borrowing.index').'">', false);
    }

    public function test_repeat_button_only_on_finished_requests(): void
    {
        $this->actingAs($this->borrower);
        foreach (['submitted' => false, 'handed_over' => false, 'cancelled' => true, 'rejected' => true] as $status => $visible) {
            $requestId = $this->createBorrowRequest($this->borrower->id, status: $status === 'rejected' ? 'approved' : $status);
            if ($status === 'rejected') {
                DB::table('borrow_requests')->where('id', $requestId)->update(['status' => 'rejected', 'rejection_reason' => 'Trùng lịch.']);
            }
            $response = $this->get(route('personal.borrowing.show', $requestId))->assertOk();
            $visible ? $response->assertSee('Mượn lại từ phiếu này') : $response->assertDontSee('Mượn lại từ phiếu này');
        }
    }

    public function test_borrow_form_pairs_schedule_fields(): void
    {
        $html = $this->actingAs($this->borrower)->get(route('personal.borrowing.create'))->assertOk()->getContent();

        $this->assertLessThan(strpos($html, 'name="usage_room_id"'), strpos($html, 'name="session_start_at"'));
        $this->assertLessThan(strpos($html, 'name="purpose"'), strpos($html, 'name="session_end_at"'));
    }

    public function test_active_request_status_has_own_tone(): void
    {
        $activeId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $pendingId = $this->createBorrowRequest($this->borrower->id);

        $this->actingAs($this->staff)->get(route('borrowing.index'))->assertOk()
            ->assertSee('class="tag status-tag tag-active"', false);
        $this->get(route('borrowing.show', $activeId))->assertOk()
            ->assertSee('class="tag status-tag tag-active"', false);
        $this->get(route('borrowing.show', $pendingId))->assertOk()
            ->assertDontSee('tag-active', false);
    }

    public function test_borrower_reports_damage_from_request_detail(): void
    {
        $requestA = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 2);
        $handoverA = $this->createHandover($requestA, $this->borrower->id);
        $handoverItemA = $this->createHandoverItem($handoverA, $requestA, quantity: 2);

        $requestB = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 1);
        $handoverB = $this->createHandover($requestB, $this->borrower->id);
        $handoverItemB = $this->createHandoverItem($handoverB, $requestB, quantity: 1);

        $this->createReturnRequest($handoverA);

        $this->actingAs($this->borrower)
            ->get(route('personal.borrowing.show', $requestA))
            ->assertOk()
            ->assertSee('data-damage-toggle', false)
            ->assertSee('data-damage-report-form', false)
            ->assertSee('value="handover:'.$handoverItemA.'"', false)
            ->assertSee('selected>', false)
            ->assertDontSee('value="handover:'.$handoverItemB.'"', false);

        $secondTypeId = DB::table('equipment_types')->insertGetId([
            'code' => 'TB-'.strtoupper((string) Str::ulid()),
            'name' => 'Thiết bị thứ hai',
            'qr_code' => (string) Str::ulid(),
        ]);
        $secondBalanceId = DB::table('stock_balances')->insertGetId([
            'equipment_type_id' => $secondTypeId,
            'location_id' => $this->locationId,
            'physical_condition' => 'good',
            'use_state' => 'ready',
            'quantity' => 2,
        ]);
        $multiReqId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 1);
        $multiReqItem2 = DB::table('borrow_request_items')->insertGetId([
            'request_id' => $multiReqId,
            'equipment_type_id' => $secondTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 1,
        ]);
        $multiHandoverId = $this->createHandover($multiReqId, $this->borrower->id);
        $multiHandoverItem1 = $this->createHandoverItem($multiHandoverId, $multiReqId, quantity: 1);
        $multiHandoverItem2 = DB::table('handover_items')->insertGetId([
            'handover_id' => $multiHandoverId,
            'request_item_id' => $multiReqItem2,
            'source_balance_id' => $secondBalanceId,
            'quantity' => 1,
            'condition_at_handover' => 'Tốt',
        ]);

        $multiHtml = $this->get(route('personal.borrowing.show', $multiReqId))
            ->assertOk()
            ->assertSee('value="handover:'.$multiHandoverItem1.'"', false)
            ->assertSee('value="handover:'.$multiHandoverItem2.'"', false)
            ->getContent();
        preg_match('/<select[^>]*data-damage-source[^>]*>(.*?)<\/select>/su', $multiHtml, $selectMatch);
        self::assertNotEmpty($selectMatch[1] ?? '');
        self::assertStringNotContainsString('selected', $selectMatch[1]);

        $staffReqId = $this->createBorrowRequest($this->staff->id, status: 'handed_over', quantity: 1);
        $staffHandoverId = $this->createHandover($staffReqId, $this->staff->id);
        $staffHandoverItemId = $this->createHandoverItem($staffHandoverId, $staffReqId, quantity: 1);

        $this->actingAs($this->staff)
            ->get(route('personal.borrowing.show', $staffReqId))
            ->assertOk()
            ->assertSee('data-damage-toggle', false)
            ->assertSee('value="handover:'.$staffHandoverItemId.'"', false)
            ->assertDontSee('value="handover:'.$handoverItemA.'"', false);
    }

    public function test_request_detail_hides_damage_report_when_nothing_left(): void
    {
        $reportedReqId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 2);
        $reportedHandoverId = $this->createHandover($reportedReqId, $this->borrower->id);
        $reportedHandoverItemId = $this->createHandoverItem($reportedHandoverId, $reportedReqId, quantity: 2);
        DB::table('damage_reports')->insert([
            'equipment_type_id' => $this->equipmentTypeId,
            'quantity' => 2,
            'handover_item_id' => $reportedHandoverItemId,
            'reporter_id' => $this->borrower->id,
            'description' => 'Đã báo hỏng toàn bộ.',
            'status' => 'open',
            'reported_at' => now('UTC'),
        ]);

        $this->actingAs($this->borrower)
            ->get(route('personal.borrowing.show', $reportedReqId))
            ->assertOk()
            ->assertDontSee('data-damage-toggle', false);

        $returnedReqId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 1);
        $returnedHandoverId = $this->createHandover($returnedReqId, $this->borrower->id);
        $this->createHandoverItem($returnedHandoverId, $returnedReqId, quantity: 1);
        DB::table('return_records')->insert([
            'handover_id' => $returnedHandoverId,
            'requested_by' => $this->borrower->id,
            'requested_at' => now('UTC'),
            'received_by' => $this->staff->id,
            'received_at' => now('UTC'),
            'status' => 'confirmed',
        ]);

        $this->get(route('personal.borrowing.show', $returnedReqId))
            ->assertOk()
            ->assertDontSee('data-damage-toggle', false);
    }

    public function test_request_detail_reopens_damage_panel_after_error(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 2);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: 2);

        $this->actingAs($this->borrower)
            ->from(route('personal.borrowing.show', $requestId))
            ->post(route('personal.maintenance.reports.store'), [
                'source' => 'handover:'.$handoverItemId,
                'quantity' => 3,
                'description' => 'Báo vượt số lượng.',
                'submission_token' => (string) Str::ulid(),
            ])
            ->assertRedirect(route('personal.borrowing.show', $requestId))
            ->assertSessionHasErrors('quantity');

        $this->actingAs($this->borrower)
            ->from(route('personal.borrowing.show', $requestId))
            ->followingRedirects()
            ->post(route('personal.maintenance.reports.store'), [
                'source' => 'handover:'.$handoverItemId,
                'quantity' => 3,
                'description' => 'Báo vượt số lượng.',
                'submission_token' => (string) Str::ulid(),
            ])
            ->assertOk()
            ->assertSee('Tổng số lượng báo hỏng vượt số thiết bị đã bàn giao.')
            ->assertSee('<div id="damage-report-panel" class="reject-panel" data-damage-panel>', false)
            ->assertSee('aria-expanded="true"', false);
    }

    public function test_borrower_damage_list_is_compact(): void
    {
        $this->actingAs($this->borrower)
            ->get(route('personal.maintenance.index'))
            ->assertOk()
            ->assertSee('Báo hỏng của tôi')
            ->assertSee('Bạn chưa báo hỏng thiết bị nào')
            ->assertDontSee('summary-strip', false)
            ->assertDontSee('class="filters"', false)
            ->assertDontSee('<table', false);

        $this->actingAs($this->staff)
            ->get(route('maintenance.index'))
            ->assertOk()
            ->assertSee('summary-strip', false)
            ->assertSee('class="filters"', false);

        $this->actingAs($this->staff)
            ->get(route('personal.maintenance.index'))
            ->assertOk()
            ->assertSee('Báo hỏng của tôi')
            ->assertDontSee('summary-strip', false);
    }

    public function test_damage_report_history_is_not_labelled_as_loss_case(): void
    {
        $now = now('UTC');
        $activities = collect([
            (object) [
                'subject_type' => 'damage_report',
                'action' => 'accept',
                'details_json' => json_encode(['maintenance_job_id' => 1, 'quantity' => 1], JSON_THROW_ON_ERROR),
                'happened_at' => $now,
                'actor_name' => $this->staff->full_name,
            ],
            (object) [
                'subject_type' => 'damage_report',
                'action' => 'close',
                'details_json' => json_encode(['maintenance_job_id' => 1, 'processed_quantity' => 1, 'report_quantity' => 1], JSON_THROW_ON_ERROR),
                'happened_at' => $now,
                'actor_name' => $this->staff->full_name,
            ],
            (object) [
                'subject_type' => 'loss_case',
                'action' => 'close',
                'details_json' => json_encode(['recovered_quantity' => 1, 'written_off_quantity' => 0], JSON_THROW_ON_ERROR),
                'happened_at' => $now,
                'actor_name' => $this->staff->full_name,
            ],
        ]);

        $formatted = BorrowActivityFormatter::formatCollection(
            $activities,
            (object) ['borrower_id' => $this->borrower->id, 'borrower_name' => $this->borrower->full_name],
            collect(),
            collect(),
            collect()
        );

        $this->assertSame('Tiếp nhận báo hỏng', $formatted[0]->action_label);
        $this->assertSame([], $formatted[0]->summary_lines);
        $this->assertSame('Đã xử lý xong báo hỏng', $formatted[1]->action_label);
        $this->assertSame([], $formatted[1]->summary_lines);
        $this->assertSame('Xử lý xong thiết bị bị mất', $formatted[2]->action_label);

        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId);
        $returnRecordId = DB::table('return_records')->insertGetId([
            'handover_id' => $handoverId,
            'requested_by' => $this->borrower->id,
            'requested_at' => $now,
            'received_by' => $this->staff->id,
            'received_at' => $now,
            'status' => 'confirmed',
        ]);
        $returnItemId = DB::table('return_items')->insertGetId([
            'return_record_id' => $returnRecordId,
            'handover_item_id' => $handoverItemId,
            'good_quantity' => 0,
            'damaged_quantity' => 1,
            'missing_quantity' => 0,
            'destination_location_id' => $this->locationId,
        ]);
        $reportId = DB::table('damage_reports')->insertGetId([
            'equipment_type_id' => $this->equipmentTypeId,
            'quantity' => 1,
            'source_balance_id' => $this->balanceId,
            'handover_item_id' => null,
            'return_item_id' => $returnItemId,
            'reporter_id' => $this->staff->id,
            'description' => 'Hư hỏng trong quá trình sử dụng.',
            'status' => 'closed',
            'reported_at' => $now,
        ]);
        DB::table('activity_logs')->insert([
            [
                'actor_id' => $this->staff->id,
                'subject_type' => 'damage_report',
                'subject_id' => $reportId,
                'action' => 'accept',
                'details_json' => json_encode(['maintenance_job_id' => 1, 'quantity' => 1], JSON_THROW_ON_ERROR),
                'happened_at' => $now,
            ],
            [
                'actor_id' => $this->staff->id,
                'subject_type' => 'damage_report',
                'subject_id' => $reportId,
                'action' => 'close',
                'details_json' => json_encode(['maintenance_job_id' => 1, 'processed_quantity' => 1, 'report_quantity' => 1], JSON_THROW_ON_ERROR),
                'happened_at' => $now->copy()->addMinute(),
            ],
        ]);

        $this->actingAs($this->staff)
            ->get(route('borrowing.show', $requestId))
            ->assertOk()
            ->assertSee('Tiếp nhận báo hỏng')
            ->assertSee('Đã xử lý xong báo hỏng')
            ->assertDontSee('Xử lý xong thiết bị bị mất')
            ->assertDontSee('<strong>accept</strong>', false);
    }

    public function test_request_with_past_pickup_is_refused(): void
    {
        $line = [[
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 1,
        ]];

        $pastPickup = now('Asia/Ho_Chi_Minh')->subDay()->startOfMinute();
        $pastPayload = $this->borrowingPayload($line);
        $pastPayload['pickup_at'] = $pastPickup->format('Y-m-d\TH:i');
        $pastPayload['due_at'] = $pastPickup->copy()->addHours(2)->format('Y-m-d\TH:i');
        $pastPayload['session_start_at'] = $pastPickup->copy()->addMinutes(30)->format('Y-m-d\TH:i');
        $pastPayload['session_end_at'] = $pastPickup->copy()->addMinutes(90)->format('Y-m-d\TH:i');

        $this->actingAs($this->borrower)
            ->from('/borrowing/create')
            ->post('/borrowing', $pastPayload)
            ->assertRedirect('/borrowing/create')
            ->assertSessionHasErrors('pickup_at');
        $this->assertStringContainsString('Thời gian nhận không được ở quá khứ.', session('errors')->first('pickup_at'));
        $this->assertSame(0, DB::table('borrow_requests')->where('borrower_id', $this->borrower->id)->count());

        $recentPickup = now('Asia/Ho_Chi_Minh')->subMinutes(5)->startOfMinute();
        $recentPayload = $this->borrowingPayload($line);
        $recentPayload['pickup_at'] = $recentPickup->format('Y-m-d\TH:i');
        $recentPayload['due_at'] = $recentPickup->copy()->addHours(2)->format('Y-m-d\TH:i');
        $recentPayload['session_start_at'] = $recentPickup->copy()->addMinutes(30)->format('Y-m-d\TH:i');
        $recentPayload['session_end_at'] = $recentPickup->copy()->addMinutes(90)->format('Y-m-d\TH:i');

        $this->actingAs($this->borrower)
            ->post('/borrowing', $recentPayload)
            ->assertRedirect('/borrowing')
            ->assertSessionHas('status');

        $createdId = (int) DB::table('borrow_requests')->where('borrower_id', $this->borrower->id)->value('id');
        $this->assertGreaterThan(0, $createdId);

        unset($pastPayload['token']);
        $this->actingAs($this->borrower)
            ->from(route('borrowing.edit', $createdId))
            ->patch(route('borrowing.update', $createdId), $pastPayload)
            ->assertRedirect(route('borrowing.edit', $createdId))
            ->assertSessionHasErrors('pickup_at');
    }

    public function test_expired_request_cannot_be_approved(): void
    {
        $now = now('UTC');
        $requestId = $this->createBorrowRequest(
            $this->borrower->id,
            dueAt: $now->copy()->subHour(),
            pickupAt: $now->copy()->subHours(4)
        );

        $this->actingAs($this->staff)
            ->from(route('borrowing.show', $requestId))
            ->post(route('borrowing.approve', $requestId))
            ->assertRedirect(route('borrowing.show', $requestId))
            ->assertSessionHasErrors('request');

        $this->assertStringContainsString(
            'Phiếu đã qua hạn trả nên không duyệt được. Hãy từ chối phiếu.',
            session('errors')->first('request')
        );
        $this->assertSame('submitted', DB::table('borrow_requests')->where('id', $requestId)->value('status'));
    }

    public function test_handover_is_limited_to_the_pickup_window(): void
    {
        $now = now('UTC');
        $tooEarlyId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'approved',
            dueAt: $now->copy()->addHours(52),
            pickupAt: $now->copy()->addHours(48)
        );
        $tooEarlyItemId = DB::table('borrow_request_items')->where('request_id', $tooEarlyId)->value('id');

        $expiredId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'approved',
            dueAt: $now->copy()->subHour(),
            pickupAt: $now->copy()->subHours(4)
        );
        $expiredItemId = DB::table('borrow_request_items')->where('request_id', $expiredId)->value('id');

        $validId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'approved',
            dueAt: $now->copy()->addHours(5),
            pickupAt: $now->copy()->addHours(2)
        );
        $validItemId = DB::table('borrow_request_items')->where('request_id', $validId)->value('id');

        $this->actingAs($this->staff)
            ->get(route('borrowing.show', $tooEarlyId))
            ->assertOk()
            ->assertViewHas('canHandover', false);
        $this->get(route('borrowing.handover.create', $tooEarlyId))
            ->assertRedirect(route('borrowing.show', $tooEarlyId))
            ->assertSessionHasErrors('request');
        $this->assertStringContainsString('Chỉ bàn giao được trong vòng 24 giờ trước giờ hẹn nhận.', session('errors')->first('request'));

        $this->from(route('borrowing.show', $tooEarlyId))
            ->post(route('borrowing.handover.store', $tooEarlyId), [
                'items' => [['request_item_id' => $tooEarlyItemId, 'condition_at_handover' => 'Tốt.']],
            ])
            ->assertRedirect(route('borrowing.show', $tooEarlyId))
            ->assertSessionHasErrors('request');
        $this->assertSame('approved', DB::table('borrow_requests')->where('id', $tooEarlyId)->value('status'));
        $this->assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        $this->assertSame(0, DB::table('handovers')->count());

        $this->get(route('borrowing.show', $expiredId))
            ->assertOk()
            ->assertViewHas('canHandover', false)
            ->assertViewHas('canCancel', true);
        $this->get(route('borrowing.handover.create', $expiredId))
            ->assertRedirect(route('borrowing.show', $expiredId))
            ->assertSessionHasErrors('request');
        $this->assertStringContainsString('Phiếu đã qua hạn trả nên không bàn giao được. Hãy hủy phiếu.', session('errors')->first('request'));

        $this->from(route('borrowing.show', $expiredId))
            ->post(route('borrowing.handover.store', $expiredId), [
                'items' => [['request_item_id' => $expiredItemId, 'condition_at_handover' => 'Tốt.']],
            ])
            ->assertRedirect(route('borrowing.show', $expiredId))
            ->assertSessionHasErrors('request');
        $this->assertSame('approved', DB::table('borrow_requests')->where('id', $expiredId)->value('status'));
        $this->assertSame(1, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
        $this->assertSame(0, DB::table('handovers')->count());

        $this->get(route('borrowing.show', $validId))
            ->assertOk()
            ->assertViewHas('canHandover', true);
        $this->get(route('borrowing.handover.create', $validId))
            ->assertOk();
        $this->from(route('borrowing.handover.create', $validId))
            ->post(route('borrowing.handover.store', $validId), [
                'items' => [['request_item_id' => $validItemId, 'condition_at_handover' => 'Tốt.']],
            ])
            ->assertRedirect(route('borrowing.show', $validId))
            ->assertSessionHas('status');
        $this->assertSame('handed_over', DB::table('borrow_requests')->where('id', $validId)->value('status'));
        $this->assertSame(0, (int) DB::table('stock_balances')->where('id', $this->balanceId)->value('quantity'));
    }

    public function test_lent_units_due_back_can_be_booked_later(): void
    {
        $now = now('UTC');
        $activeRequestId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'handed_over',
            dueAt: $now->copy()->addHours(4),
            pickupAt: $now->copy()->subHour(),
            quantity: 1
        );
        $handoverId = $this->createHandover($activeRequestId, $this->borrower->id);
        $this->createHandoverItem($handoverId, $activeRequestId, quantity: 1);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);

        $key = $this->equipmentTypeId.':'.$this->locationId;
        $line = [[
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 1,
        ]];

        $laterPickup = now('Asia/Ho_Chi_Minh')->addDays(7)->startOfMinute();
        $laterDue = $laterPickup->copy()->addHours(2);
        $this->actingAs($this->borrower)
            ->getJson(route('borrowing.availability', [
                'pickup_at' => $laterPickup->format('Y-m-d\TH:i'),
                'due_at' => $laterDue->format('Y-m-d\TH:i'),
            ]))
            ->assertOk()
            ->assertJsonPath($key, 1);

        $laterPayload = $this->borrowingPayload($line);
        $laterPayload['pickup_at'] = $laterPickup->format('Y-m-d\TH:i');
        $laterPayload['due_at'] = $laterDue->format('Y-m-d\TH:i');
        $laterPayload['session_start_at'] = $laterPickup->copy()->addMinutes(30)->format('Y-m-d\TH:i');
        $laterPayload['session_end_at'] = $laterPickup->copy()->addMinutes(90)->format('Y-m-d\TH:i');

        $this->actingAs($this->borrower)
            ->post('/borrowing', $laterPayload)
            ->assertRedirect('/borrowing')
            ->assertSessionHas('status');

        $laterRequestId = (int) DB::table('borrow_requests')
            ->where('id', '<>', $activeRequestId)
            ->value('id');
        $this->assertGreaterThan(0, $laterRequestId);

        $this->actingAs($this->staff)
            ->from(route('borrowing.show', $laterRequestId))
            ->post(route('borrowing.approve', $laterRequestId))
            ->assertRedirect(route('borrowing.show', $laterRequestId))
            ->assertSessionHas('status');
        $this->assertSame('approved', DB::table('borrow_requests')->where('id', $laterRequestId)->value('status'));

        $earlyPickup = now('Asia/Ho_Chi_Minh')->addHour()->startOfMinute();
        $earlyDue = $earlyPickup->copy()->addHours(2);
        $this->actingAs($this->borrower)
            ->getJson(route('borrowing.availability', [
                'pickup_at' => $earlyPickup->format('Y-m-d\TH:i'),
                'due_at' => $earlyDue->format('Y-m-d\TH:i'),
            ]))
            ->assertOk()
            ->assertJsonPath($key, 0);

        $earlyPayload = $this->borrowingPayload($line);
        $earlyPayload['pickup_at'] = $earlyPickup->format('Y-m-d\TH:i');
        $earlyPayload['due_at'] = $earlyDue->format('Y-m-d\TH:i');
        $earlyPayload['session_start_at'] = $earlyPickup->copy()->addMinutes(30)->format('Y-m-d\TH:i');
        $earlyPayload['session_end_at'] = $earlyPickup->copy()->addMinutes(90)->format('Y-m-d\TH:i');

        $this->actingAs($this->borrower)
            ->from('/borrowing/create')
            ->post('/borrowing', $earlyPayload)
            ->assertRedirect('/borrowing/create')
            ->assertSessionHasErrors('items.0.quantity');

        $this->actingAs($this->borrower)
            ->get(route('borrower.home'))
            ->assertOk()
            ->assertSee('Tạm hết sẵn sàng');
    }

    public function test_overdue_units_are_not_counted_as_coming_back(): void
    {
        $now = now('UTC');
        $overdueRequestId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'handed_over',
            dueAt: $now->copy()->subHour(),
            pickupAt: $now->copy()->subHours(4),
            quantity: 1
        );
        $handoverId = $this->createHandover($overdueRequestId, $this->borrower->id);
        $this->createHandoverItem($handoverId, $overdueRequestId, quantity: 1);
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);

        $key = $this->equipmentTypeId.':'.$this->locationId;
        $laterPickup = now('Asia/Ho_Chi_Minh')->addDays(7)->startOfMinute();
        $laterDue = $laterPickup->copy()->addHours(2);

        $this->actingAs($this->borrower)
            ->getJson(route('borrowing.availability', [
                'pickup_at' => $laterPickup->format('Y-m-d\TH:i'),
                'due_at' => $laterDue->format('Y-m-d\TH:i'),
            ]))
            ->assertOk()
            ->assertJsonPath($key, 0);

        $line = [[
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 1,
        ]];
        $laterPayload = $this->borrowingPayload($line);
        $laterPayload['pickup_at'] = $laterPickup->format('Y-m-d\TH:i');
        $laterPayload['due_at'] = $laterDue->format('Y-m-d\TH:i');
        $laterPayload['session_start_at'] = $laterPickup->copy()->addMinutes(30)->format('Y-m-d\TH:i');
        $laterPayload['session_end_at'] = $laterPickup->copy()->addMinutes(90)->format('Y-m-d\TH:i');

        $this->actingAs($this->borrower)
            ->from('/borrowing/create')
            ->post('/borrowing', $laterPayload)
            ->assertRedirect('/borrowing/create')
            ->assertSessionHasErrors('items.0.quantity');

        $submittedId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'submitted',
            dueAt: $laterDue->copy()->utc(),
            pickupAt: $laterPickup->copy()->utc(),
            quantity: 1
        );
        $this->actingAs($this->staff)
            ->from(route('borrowing.show', $submittedId))
            ->post(route('borrowing.approve', $submittedId))
            ->assertRedirect(route('borrowing.show', $submittedId))
            ->assertSessionHasErrors('request');
        $this->assertSame('submitted', DB::table('borrow_requests')->where('id', $submittedId)->value('status'));
    }

    public function test_damaged_lent_units_are_not_counted_as_coming_back(): void
    {
        $now = now('UTC');
        DB::table('stock_balances')->where('id', $this->balanceId)->update(['quantity' => 0]);
        $activeRequestId = $this->createBorrowRequest(
            $this->borrower->id,
            status: 'handed_over',
            dueAt: $now->copy()->addHours(4),
            pickupAt: $now->copy()->subHour(),
            quantity: 2
        );
        $handoverId = $this->createHandover($activeRequestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $activeRequestId, quantity: 2);
        DB::table('damage_reports')->insert([
            'equipment_type_id' => $this->equipmentTypeId,
            'quantity' => 1,
            'source_balance_id' => $this->balanceId,
            'handover_item_id' => $handoverItemId,
            'return_item_id' => null,
            'reporter_id' => $this->borrower->id,
            'description' => 'Hỏng 1 chiếc khi đang mượn.',
            'status' => 'open',
            'reported_at' => $now,
        ]);

        $key = $this->equipmentTypeId.':'.$this->locationId;
        $laterPickup = now('Asia/Ho_Chi_Minh')->addDays(7)->startOfMinute();
        $laterDue = $laterPickup->copy()->addHours(2);

        $this->actingAs($this->borrower)
            ->getJson(route('borrowing.availability', [
                'pickup_at' => $laterPickup->format('Y-m-d\TH:i'),
                'due_at' => $laterDue->format('Y-m-d\TH:i'),
            ]))
            ->assertOk()
            ->assertJsonPath($key, 1);

        $twoPayload = $this->borrowingPayload([[
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 2,
        ]]);
        $twoPayload['pickup_at'] = $laterPickup->format('Y-m-d\TH:i');
        $twoPayload['due_at'] = $laterDue->format('Y-m-d\TH:i');
        $twoPayload['session_start_at'] = $laterPickup->copy()->addMinutes(30)->format('Y-m-d\TH:i');
        $twoPayload['session_end_at'] = $laterPickup->copy()->addMinutes(90)->format('Y-m-d\TH:i');

        $this->actingAs($this->borrower)
            ->from('/borrowing/create')
            ->post('/borrowing', $twoPayload)
            ->assertRedirect('/borrowing/create')
            ->assertSessionHasErrors('items.0.quantity');

        $onePayload = $this->borrowingPayload([[
            'equipment_type_id' => $this->equipmentTypeId,
            'source_location_id' => $this->locationId,
            'quantity' => 1,
        ]]);
        $onePayload['pickup_at'] = $laterPickup->format('Y-m-d\TH:i');
        $onePayload['due_at'] = $laterDue->format('Y-m-d\TH:i');
        $onePayload['session_start_at'] = $laterPickup->copy()->addMinutes(30)->format('Y-m-d\TH:i');
        $onePayload['session_end_at'] = $laterPickup->copy()->addMinutes(90)->format('Y-m-d\TH:i');

        $this->actingAs($this->borrower)
            ->post('/borrowing', $onePayload)
            ->assertRedirect('/borrowing')
            ->assertSessionHas('status');

        $newId = (int) DB::table('borrow_requests')->where('id', '<>', $activeRequestId)->value('id');
        $this->actingAs($this->staff)
            ->from(route('borrowing.show', $newId))
            ->post(route('borrowing.approve', $newId))
            ->assertRedirect(route('borrowing.show', $newId))
            ->assertSessionHas('status');
    }

    public function test_requests_cannot_start_or_end_on_sunday(): void
    {
        $items = [['equipment_type_id' => $this->equipmentTypeId, 'source_location_id' => $this->locationId, 'quantity' => 1]];
        $times = fn (string $pickup, string $start, string $end, string $due) => [
            'pickup_at' => $pickup, 'session_start_at' => $start, 'session_end_at' => $end, 'due_at' => $due,
        ];
        $message = 'Không nhận mượn vào Chủ nhật. Chọn từ Thứ Hai đến Thứ Bảy.';
        $this->actingAs($this->borrower);

        $sunday = $times('2026-12-27T08:00', '2026-12-27T08:30', '2026-12-27T09:30', '2026-12-27T10:00');
        $this->post('/borrowing', array_replace($this->borrowingPayload($items), $sunday))
            ->assertSessionHasErrors(array_fill_keys(array_keys($sunday), $message));
        $this->post('/borrowing', array_replace($this->borrowingPayload($items), $times('2026-12-26T08:00', '2026-12-26T08:30', '2026-12-26T09:30', '2026-12-27T00:00')))
            ->assertSessionHasErrors(['due_at' => $message]);
        self::assertSame(0, DB::table('borrow_requests')->count());

        $this->post('/borrowing', array_replace($this->borrowingPayload($items), $times('2026-12-26T08:00', '2026-12-26T08:30', '2026-12-26T09:30', '2026-12-28T08:00')))
            ->assertSessionHasNoErrors();
        $id = (int) DB::table('borrow_requests')->value('id');
        $this->patch("/borrowing/{$id}", array_replace($this->borrowingPayload($items), $sunday))->assertSessionHasErrors('pickup_at');
        self::assertSame('2026-12-26 01:00:00', DB::table('borrow_requests')->where('id', $id)->value('pickup_at'));
    }

    public function test_rejection_reason_is_limited_to_one_thousand_characters(): void
    {
        $id = $this->createBorrowRequest($this->borrower->id);
        $this->actingAs($this->staff)->from("/borrowing/{$id}")
            ->post("/borrowing/{$id}/reject", ['rejection_reason' => str_repeat('ạ', 1001)])
            ->assertRedirect("/borrowing/{$id}")
            ->assertSessionHasErrors(['rejection_reason' => 'Lý do từ chối tối đa 1000 ký tự.']);
        self::assertSame('submitted', DB::table('borrow_requests')->where('id', $id)->value('status'));
        $this->get("/borrowing/{$id}")->assertOk()->assertSee('maxlength="1000"', false);
        $this->post("/borrowing/{$id}/reject", ['rejection_reason' => str_repeat('ạ', 1000)])->assertSessionHasNoErrors();
        self::assertSame('rejected', DB::table('borrow_requests')->where('id', $id)->value('status'));
    }

    public function test_borrower_pages_link_only_to_the_portal_addresses(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id);
        $links = fn (string $html): array => preg_match_all('#(?:href|action)="(?:https?://[^/"]+)?(/(?:borrowing|maintenance)(?:[/?\#][^"]*)?)"#', $html, $found) ? $found[1] : [];

        $this->actingAs($this->borrower);
        foreach (['/muon-thiet-bi', '/borrowing', '/borrowing/create', '/muon-thiet-bi/phieu', "/muon-thiet-bi/phieu/{$requestId}", "/borrowing/{$requestId}/edit", '/maintenance', '/maintenance/reports/create', '/muon-thiet-bi/bao-hong', '/tai-khoan'] as $path) {
            self::assertSame([], $links($this->get($path)->assertOk()->getContent()), $path);
        }
        $this->get('/muon-thiet-bi')->assertSee(route('personal.borrowing.index'), false);

        $this->actingAs($this->staff);
        self::assertNotSame([], $links($this->get('/borrowing')->assertOk()->getContent()));
        self::assertSame([], $links($this->get('/muon-thiet-bi/phieu')->assertOk()->getContent()));
    }

    public function test_wide_tables_become_cards_on_small_screens(): void
    {
        foreach (glob(resource_path('views').'/*/*.blade.php') as $file) {
            if (basename(dirname($file)) === 'emails') {
                continue;
            }
            preg_match_all('/<table[^>]*>/', file_get_contents($file), $tables);
            foreach ($tables[0] as $table) {
                self::assertMatchesRegularExpression('/table-cards|stock-list-table/', $table, $file);
            }
        }
    }

    private function returnWithDebt(int $good, int $damaged, int $missing, array $extra = [])
    {
        $quantity = $good + $damaged + $missing;
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: $quantity);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $handoverItemId = $this->createHandoverItem($handoverId, $requestId, quantity: $quantity);
        $returnId = $this->createReturnRequest($handoverId);
        $this->actingAs($this->staff)
            ->from(route('borrowing.return.receive.create', $requestId))
            ->post(route('borrowing.return.receive.store', $requestId), $extra + [
                'items' => [[
                    'handover_item_id' => $handoverItemId,
                    'good_quantity' => $good,
                    'damaged_quantity' => $damaged,
                    'missing_quantity' => $missing,
                    'destination_location_id' => $good + $damaged > 0 ? $this->locationId : null,
                    'damage_description' => $damaged > 0 ? 'Gãy chân cắm.' : null,
                ]],
                'debt_due_date' => '2026-12-29',
                'commitment_note' => 'Tìm lại hoặc mua trả đúng loại.',
            ]);

        return [$requestId, $returnId];
    }

    private function debtOf(int $returnId): ?object
    {
        return DB::table('borrow_debts')->where('return_record_id', $returnId)->first();
    }

    public function test_short_or_damaged_return_needs_a_commitment(): void
    {
        foreach ([[1, 0, 1], [1, 1, 0]] as $counts) {
            [, $returnId] = $this->returnWithDebt(...[...$counts, ['debt_due_date' => '', 'commitment_note' => ' ']]);
            self::assertSame('requested', DB::table('return_records')->where('id', $returnId)->value('status'));
            self::assertSame(['debt_due_date', 'commitment_note'], session('errors')->keys());
            self::assertNull($this->debtOf($returnId));
        }

        [, $returnId] = $this->returnWithDebt(1, 0, 1, ['debt_due_date' => '2026-12-21']);
        self::assertSame(['debt_due_date'], session('errors')->keys());
        self::assertNull($this->debtOf($returnId));

        [, $returnId] = $this->returnWithDebt(1, 0, 1, ['debt_due_date' => '2026-12-22']);
        self::assertSame('2026-12-22', $this->debtOf($returnId)->due_date);
        self::assertSame('Tìm lại hoặc mua trả đúng loại.', $this->debtOf($returnId)->commitment_note);
        self::assertSame(1, DB::table('borrow_debts')->count());

        [$requestId, $returnId] = $this->returnWithDebt(2, 0, 0, ['debt_due_date' => '', 'commitment_note' => '']);
        self::assertSame('confirmed', DB::table('return_records')->where('id', $returnId)->value('status'));
        self::assertNull($this->debtOf($returnId));
        $this->get(route('borrowing.show', $requestId))->assertOk()->assertSee('Đã trả')->assertDontSee('Còn nợ thiết bị');
    }

    public function test_receive_form_counts_what_was_typed(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'handed_over', quantity: 3);
        $handoverId = $this->createHandover($requestId, $this->borrower->id);
        $this->createHandoverItem($handoverId, $requestId, quantity: 3);
        $this->createReturnRequest($handoverId);

        $this->actingAs($this->staff)->get(route('borrowing.return.receive.create', $requestId))->assertOk()
            ->assertSee('Số lượng trả')
            ->assertSee('Trả nhưng bị hỏng')
            ->assertSee('Số lượng thiếu')
            ->assertDontSee('Số lượng tốt')
            ->assertSee('data-return-total="3"', false)
            ->assertSee('Đã nhập 3/3')
            ->assertSee('data-debt-fields hidden disabled', false)
            ->assertSee('min="2026-12-22"', false);
    }

    public function test_request_stays_in_debt_until_it_is_settled(): void
    {
        [$requestId, $returnId] = $this->returnWithDebt(1, 0, 1);

        $this->get(route('borrowing.show', $requestId))->assertOk()
            ->assertSee('Còn nợ thiết bị')->assertSee('29/12/2026')->assertSee('Tìm lại hoặc mua trả đúng loại.')
            ->assertDontSee('Mượn lại từ phiếu này');
        $list = $this->get(route('borrowing.index', ['status' => 'debt']))->assertOk()->assertSee('Còn nợ thiết bị');
        self::assertSame([$requestId], collect($list->viewData('requests')->items())->pluck('id')->all());
        self::assertSame(1, $list->viewData('debtCount'));
        self::assertSame(0, $list->viewData('returnedCount'));
        self::assertSame(0, $this->get(route('borrowing.index', ['status' => 'returned']))->viewData('requests')->total());
        self::assertSame(0, $this->get(route('history.index'))->viewData('stats')['returned']);
        self::assertSame(1, \App\Support\RegistrationRevocation::usage($this->borrower->id)['open_borrowings']);

        $this->actingAs($this->borrower);
        foreach (['borrower.home', 'personal.borrowing.index', 'account.show'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('Còn nợ thiết bị');
        }
        $this->get(route('personal.borrowing.show', $requestId))->assertOk()
            ->assertSee('Còn nợ thiết bị')->assertDontSee('Hoàn tất nợ');

        $this->travelTo(Carbon::parse('2026-12-29 23:00', 'Asia/Ho_Chi_Minh'));
        $this->get(route('personal.borrowing.show', $requestId))->assertDontSee('Quá hạn nợ');
        $this->travelTo(Carbon::parse('2026-12-30 01:00', 'Asia/Ho_Chi_Minh'));
        foreach (['borrower.home', 'personal.borrowing.index', 'account.show'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('Quá hạn nợ');
        }

        DB::table('borrow_debts')->where('return_record_id', $returnId)->update(['settled_by' => $this->staff->id, 'settled_at' => now('UTC')]);
        foreach (['borrower.home', 'personal.borrowing.index', 'account.show'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('Đã trả')->assertDontSee('Quá hạn nợ');
        }
        $this->actingAs($this->staff);
        self::assertSame(1, $this->get(route('borrowing.index', ['status' => 'returned']))->viewData('requests')->total());
        self::assertSame(1, $this->get(route('history.index'))->viewData('stats')['returned']);
        self::assertSame(0, \App\Support\RegistrationRevocation::usage($this->borrower->id)['open_borrowings']);
    }

    public function test_old_return_without_a_debt_row_is_still_returned(): void
    {
        [$requestId, $returnId] = $this->returnWithDebt(1, 0, 1);
        DB::table('borrow_debts')->where('return_record_id', $returnId)->delete();

        $this->get(route('borrowing.show', $requestId))->assertOk()->assertSee('Đã trả')->assertDontSee('Còn nợ thiết bị');
    }

    public function test_debt_waits_for_the_missing_items_then_needs_the_money(): void
    {
        [$requestId, $returnId] = $this->returnWithDebt(0, 0, 2);
        $caseId = (int) DB::table('loss_cases')->value('id');
        $url = route('borrowing.debt.settle', $requestId);
        $page = route('borrowing.show', $requestId);

        $this->get($page)->assertSee(route('maintenance.loss-cases.show', $caseId))->assertDontSee('name="compensation_amount"', false);
        $this->from($page)->post($url, ['compensation_amount' => 50000])->assertRedirect($page)->assertSessionHasErrors('debt');
        self::assertNull($this->debtOf($returnId)->settled_at);

        $this->post(route('maintenance.loss-cases.resolve', $caseId), ['recovered_seen' => 0, 'written_off_seen' => 0, 'recovered_now' => 1, 'written_off_now' => 1, 'physical_condition' => 'good', 'destination_location_id' => $this->locationId])->assertSessionHasNoErrors();
        $this->get($page)->assertSee('name="compensation_amount"', false);
        $this->post($url, [])->assertSessionHasErrors('compensation_amount');
        $this->post($url, ['compensation_amount' => -1])->assertSessionHasErrors('compensation_amount');
        $this->post($url, ['compensation_amount' => 0])->assertSessionHasErrors('settle_note');
        self::assertNull($this->debtOf($returnId)->settled_at);

        $this->actingAs($this->borrower)->post($url, ['compensation_amount' => 50000])->assertForbidden();
        $this->actingAs($this->staff)->post($url, ['compensation_amount' => 150000, 'settle_note' => 'Đã nộp đủ.'])->assertRedirect($page)->assertSessionHasNoErrors();
        $debt = $this->debtOf($returnId);
        self::assertSame(150000.0, (float) $debt->compensation_amount);
        self::assertSame($this->staff->id, (int) $debt->settled_by);

        $this->post($url, ['compensation_amount' => 999])->assertRedirect($page);
        self::assertSame(150000.0, (float) $this->debtOf($returnId)->compensation_amount);
        self::assertSame(1, DB::table('activity_logs')->where('action', 'debt_settle')->count());
        $this->get($page)->assertSee('Đã trả')->assertSee('150.000 đ')->assertSee('Hoàn tất nợ thiết bị')->assertDontSee('name="compensation_amount"', false);
    }

    public function test_damaged_items_need_money_but_recovered_ones_do_not(): void
    {
        [$damagedId, $damagedReturn] = $this->returnWithDebt(0, 1, 0);
        $this->post(route('borrowing.debt.settle', $damagedId), [])->assertSessionHasErrors('compensation_amount');
        $this->post(route('borrowing.debt.settle', $damagedId), ['compensation_amount' => 0, 'settle_note' => 'Hỏng do hao mòn.'])->assertSessionHasNoErrors();
        self::assertNotNull($this->debtOf($damagedReturn)->settled_at);

        foreach (['good' => false, 'damaged' => true] as $condition => $needsMoney) {
            [$id, $returnId] = $this->returnWithDebt(0, 0, 1);
            $caseId = (int) DB::table('loss_cases')->max('id');
            $this->post(route('maintenance.loss-cases.resolve', $caseId), ['recovered_seen' => 0, 'written_off_seen' => 0, 'recovered_now' => 1, 'written_off_now' => 0, 'physical_condition' => $condition, 'damage_description' => 'Vỡ vỏ.', 'destination_location_id' => $this->locationId])->assertSessionHasNoErrors();
            $response = $this->post(route('borrowing.debt.settle', $id), []);
            $needsMoney ? $response->assertSessionHasErrors('compensation_amount') : $response->assertSessionHasNoErrors();
            self::assertSame($needsMoney, $this->debtOf($returnId)->settled_at === null);
        }
        $clean = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $this->post(route('borrowing.debt.settle', $clean), [])->assertNotFound();
    }

    public function test_commitment_can_be_printed_by_staff(): void
    {
        [$requestId] = $this->returnWithDebt(1, 1, 1);

        $this->get(route('borrowing.show', $requestId))->assertSee(route('borrowing.debt.print', $requestId));
        $this->get(route('borrowing.debt.print', $requestId))->assertOk()
            ->assertSee('GIẤY CAM KẾT TRẢ THIẾT BỊ')->assertSee('29/12/2026')->assertSee('Tìm lại hoặc mua trả đúng loại.')
            ->assertSee($this->borrower->full_name)->assertSee('Thiết bị kiểm thử')->assertSee('Ký và ghi rõ họ tên');
        $this->actingAs($this->borrower)->get(route('borrowing.debt.print', $requestId))->assertForbidden();
        $clean = $this->createBorrowRequest($this->borrower->id, status: 'handed_over');
        $this->actingAs($this->staff)->get(route('borrowing.debt.print', $clean))->assertNotFound();
    }

    public function test_handover_details_are_only_needed_for_unspecified_equipment(): void
    {
        $requestId = $this->createBorrowRequest($this->borrower->id, status: 'approved');
        $itemId = DB::table('borrow_request_items')->where('request_id', $requestId)->value('id');
        $form = route('borrowing.handover.create', $requestId);
        $payload = ['items' => [['request_item_id' => $itemId, 'condition_at_handover' => '']]];

        $this->actingAs($this->staff)->get($form)->assertOk()
            ->assertSee('Ví dụ: Micro có dây, hiệu Samsung, còn nguyên dạng')
            ->assertDontSee('Hoạt động bình thường')
            ->assertSee('maxlength="255" required', false);
        $this->from($form)->post(route('borrowing.handover.store', $requestId), $payload)->assertSessionHasErrors('items.0.condition_at_handover');
        self::assertSame(0, DB::table('handovers')->count());

        DB::table('equipment_types')->where('id', $this->equipmentTypeId)->update(['specification' => 'Mã hiệu ESP32-WROOM']);
        $this->get($form)->assertDontSee('maxlength="255" required', false)->assertDontSee('Micro có dây')->assertSee('placeholder="Đúng thiết bị yêu cầu"', false);
        $this->post(route('borrowing.handover.store', $requestId), $payload)->assertSessionHasNoErrors();
        self::assertSame('Đúng thiết bị yêu cầu', DB::table('handover_items')->value('condition_at_handover'));
    }

    public function test_repair_is_finished_without_a_separate_start_step(): void
    {
        $jobId = $this->createMaintenanceJobForProgress(2, $this->staff->id);
        $job = DB::table('maintenance_jobs')->where('id', $jobId)->first();
        $blocked = fn () => (int) DB::table('stock_balances')->where('id', $job->source_balance_id)->value('quantity');
        $inRepair = DB::table('stock_balances')->where('equipment_type_id', $job->equipment_type_id)->where('use_state', 'maintenance');
        DB::table('stock_movements')->where('maintenance_job_id', $jobId)->delete();
        DB::table('stock_balances')->where('id', $job->source_balance_id)->update(['quantity' => 2]);
        (clone $inRepair)->update(['quantity' => 0]);
        DB::table('maintenance_jobs')->where('id', $jobId)->update(['status' => 'scheduled', 'started_at' => null]);
        $url = route('maintenance.jobs.progress', $jobId);
        $result = ['repaired_quantity' => 2, 'damaged_quantity' => 0, 'retired_quantity' => 0, 'accept' => '1'];

        $this->actingAs($this->user('staff'))->post($url, $result)->assertForbidden();
        $this->actingAs($this->staff)->post($url, ['repaired_quantity' => 3] + $result)->assertSessionHasErrors('repaired_quantity');
        self::assertSame('scheduled', DB::table('maintenance_jobs')->where('id', $jobId)->value('status'));
        self::assertSame(2, $blocked());

        $this->post($url, $result)->assertSessionHasNoErrors();
        self::assertSame('accepted', DB::table('maintenance_jobs')->where('id', $jobId)->value('status'));
        self::assertSame(0, $blocked());
        self::assertSame(0, (int) (clone $inRepair)->sum('quantity'));
        self::assertSame(2, DB::table('stock_movements')->where('maintenance_job_id', $jobId)->count());
        $this->get(route('maintenance.jobs.show', $jobId))->assertOk()->assertSee('Đã sửa xong');
    }
}
