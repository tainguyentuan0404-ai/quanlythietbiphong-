<?php

namespace Tests;

use App\EquipmentStock;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DashboardTest extends TestCase
{
    private bool $inTransaction = false;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->inTransaction = true;
    }

    protected function tearDown(): void
    {
        if ($this->inTransaction) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function user(string $role, string $name): User
    {
        DB::table('roles')->insertOrIgnore(['code' => $role, 'name' => $role]);
        $id = DB::table('users')->insertGetId([
            'role_id' => DB::table('roles')->where('code', $role)->value('id'),
            'login' => (string) Str::ulid(),
            'full_name' => $name,
            'password_hash' => Hash::make('mat-khau-chi-danh-cho-test'),
            'is_active' => true,
        ]);

        return User::findOrFail($id);
    }

    private function type(string $name, int $locationId, array $balances): array
    {
        $code = 'TB-'.strtoupper((string) Str::ulid());
        $typeId = DB::table('equipment_types')->insertGetId(['code' => $code, 'name' => $name, 'qr_code' => $code]);
        $ids = [];
        foreach ($balances as [$condition, $state, $quantity]) {
            $ids[] = DB::table('stock_balances')->insertGetId([
                'equipment_type_id' => $typeId, 'location_id' => $locationId,
                'physical_condition' => $condition, 'use_state' => $state, 'quantity' => $quantity,
            ]);
        }

        return [$typeId, $ids];
    }

    private function request(User $borrower, string $status, $pickupAt, array $items, int $locationId): int
    {
        $now = now('UTC');
        $id = DB::table('borrow_requests')->insertGetId([
            'borrower_id' => $borrower->id, 'pickup_at' => $pickupAt, 'due_at' => $pickupAt->copy()->addDay(),
            'purpose' => 'practice', 'purpose_confirmed_at' => $now, 'status' => $status, 'submitted_at' => $now->copy()->subYears(5),
        ] + ($status === 'submitted' ? [] : ['reviewed_by' => $borrower->id, 'reviewed_at' => $now->copy()->subYears(5)]));
        foreach ($items as [$typeId, $quantity]) {
            DB::table('borrow_request_items')->insert(['request_id' => $id, 'equipment_type_id' => $typeId, 'source_location_id' => $locationId, 'quantity' => $quantity]);
        }

        return $id;
    }

    private function stockHealth(User $staff): array
    {
        return $this->actingAs($staff)->get('/dashboard')->assertOk()->viewData('stockHealth');
    }

    public function test_borrower_is_forbidden(): void
    {
        $this->actingAs($this->user('borrower', 'Người Mượn'))->get('/dashboard')->assertForbidden();
    }

    public function test_queue_shows_items_task_tone_and_past_due(): void
    {
        $staff = $this->user('staff', 'Nhân Viên Tổng Quan');
        $borrower = $this->user('borrower', 'Người Mượn Tổng Quan');
        $roomId = DB::table('rooms')->insertGetId(['code' => (string) Str::ulid(), 'name' => 'Phòng tổng quan']);
        $locationId = DB::table('locations')->insertGetId(['room_id' => $roomId, 'code' => 'A', 'name' => 'Tủ tổng quan']);
        [$scopeId] = $this->type('Máy hiện sóng tổng quan', $locationId, [['good', 'ready', 5]]);
        [$meterId] = $this->type('Đồng hồ đo tổng quan', $locationId, [['good', 'ready', 5]]);
        [$probeId] = $this->type('Đầu dò tổng quan', $locationId, [['good', 'ready', 5]]);
        $past = now('UTC')->subYears(4);
        $submittedId = $this->request($borrower, 'submitted', $past->copy()->addYear(), [[$scopeId, 2], [$meterId, 1], [$probeId, 1]], $locationId);
        $approvedId = $this->request($borrower, 'approved', $past, [[$meterId, 3]], $locationId);

        $response = $this->actingAs($staff)->get('/dashboard')->assertOk();
        $queue = $response->viewData('pendingQueue')->keyBy('request_id');
        self::assertSame('Máy hiện sóng tổng quan × 2 (+2 loại khác)', $queue[$submittedId]->items_summary);
        self::assertSame('approval', $queue[$submittedId]->task_tone);
        self::assertFalse($queue[$submittedId]->is_past_due);
        self::assertSame('Đồng hồ đo tổng quan × 3', $queue[$approvedId]->items_summary);
        self::assertSame('handover', $queue[$approvedId]->task_tone);
        self::assertTrue($queue[$approvedId]->is_past_due);

        $response->assertSee('Máy hiện sóng tổng quan × 2 (+2 loại khác)')
            ->assertSee('tag-task-handover', false)
            ->assertSee('is-past-due', false)
            ->assertSee('Người mượn &amp; thiết bị', false)
            ->assertSee(route('schedule.index'), false)
            ->assertSee('Tạo đợt kiểm kê')
            ->assertSee('Tình trạng kho hiện tại')
            ->assertDontSee('·');
    }

    public function test_stock_health_counts_four_groups_like_equipment_stock(): void
    {
        $staff = $this->user('staff', 'Nhân Viên Kho');
        $borrower = $this->user('borrower', 'Người Mượn Kho');
        $before = $this->stockHealth($staff);

        $roomId = DB::table('rooms')->insertGetId(['code' => (string) Str::ulid(), 'name' => 'Phòng kho']);
        $locationId = DB::table('locations')->insertGetId(['room_id' => $roomId, 'code' => 'A', 'name' => 'Tủ kho']);
        [$typeId, [$readyId]] = $this->type('Thiết bị kho', $locationId, [
            ['good', 'ready', 7], ['damaged', 'maintenance', 2], ['damaged', 'blocked', 1], ['good', 'retired', 4],
        ]);
        $requestId = $this->request($borrower, 'handed_over', now('UTC')->subHour(), [[$typeId, 3]], $locationId);
        $itemId = DB::table('borrow_request_items')->where('request_id', $requestId)->value('id');
        $handoverId = DB::table('handovers')->insertGetId(['request_id' => $requestId, 'handed_by' => $staff->id, 'received_by' => $borrower->id, 'handed_at' => now('UTC')->subHour(), 'status' => 'handed_over']);
        DB::table('handover_items')->insert(['handover_id' => $handoverId, 'request_item_id' => $itemId, 'source_balance_id' => $readyId, 'quantity' => 3, 'condition_at_handover' => 'Tốt']);

        $after = $this->stockHealth($staff);
        $delta = [];
        foreach ($after['segments'] as $i => $segment) {
            $delta[$segment['key']] = $segment['count'] - $before['segments'][$i]['count'];
        }
        self::assertSame(['ready' => 7, 'loaned' => 3, 'maintenance' => 2, 'damaged' => 1], $delta);
        self::assertSame(13, $after['total'] - $before['total']);
        self::assertSame($after['total'], array_sum(array_column($after['segments'], 'count')));

        $rows = EquipmentStock::byLocation()->get();
        self::assertSame((int) $rows->sum('ready'), $after['segments'][0]['count']);
        self::assertSame((int) $rows->sum('loaned'), $after['segments'][1]['count']);
        self::assertSame((int) $rows->sum('maintenance'), $after['segments'][2]['count']);
    }

    public function test_overdue_card_counts_late_loans_and_sidebar_links(): void
    {
        $staff = $this->user('staff', 'Nhân Viên Quá Hạn');
        $borrower = $this->user('borrower', 'Người Mượn Quá Hạn');
        $before = collect($this->actingAs($staff)->get('/dashboard')->viewData('cards'))->firstWhere('label', 'Quá hạn')['count'];

        $roomId = DB::table('rooms')->insertGetId(['code' => (string) Str::ulid(), 'name' => 'Phòng quá hạn']);
        $locationId = DB::table('locations')->insertGetId(['room_id' => $roomId, 'code' => 'A', 'name' => 'Tủ quá hạn']);
        [$typeId] = $this->type('Thiết bị quá hạn', $locationId, [['good', 'ready', 5]]);
        $pickup = now('UTC')->subDays(3);
        $lateId = $this->request($borrower, 'handed_over', $pickup, [[$typeId, 1]], $locationId);
        $timelyId = $this->request($borrower, 'handed_over', $pickup, [[$typeId, 1]], $locationId);
        foreach ([$lateId, $timelyId] as $requestId) {
            $handoverId = DB::table('handovers')->insertGetId(['request_id' => $requestId, 'handed_by' => $staff->id, 'received_by' => $borrower->id, 'handed_at' => $pickup, 'status' => 'handed_over']);
        }
        DB::table('return_records')->insert(['handover_id' => $handoverId, 'requested_by' => $borrower->id, 'requested_at' => $pickup->copy()->addHours(2), 'status' => 'requested']);

        $response = $this->actingAs($staff)->get('/dashboard')->assertOk();
        $cards = collect($response->viewData('cards'));
        self::assertCount(5, $cards);
        $overdue = $cards->firstWhere('label', 'Quá hạn');
        self::assertSame($before + 1, $overdue['count']);
        self::assertSame('warn', $overdue['tone']);
        self::assertSame(route('borrowing.index', ['status' => 'overdue']), $overdue['url']);
        $response->assertSee('Lịch phòng')
            ->assertSee('Cổng mượn cá nhân')
            ->assertSee('Tài khoản của tôi')
            ->assertSee('class="account-profile-link" href="'.route('account.show').'"', false)
            ->assertDontSee('Mượn thiết bị cho tôi');
    }

    public function test_dashboard_uses_unified_summary_strip_and_group_labels(): void
    {
        $staff = $this->user('staff', 'Nhân Viên Thẩm Mỹ');
        $response = $this->actingAs($staff)->get('/dashboard')->assertOk();
        self::assertSame(['Chờ duyệt', 'Chờ bàn giao', 'Chờ nhận trả', 'Quá hạn', 'Báo hỏng'], array_column($response->viewData('cards'), 'label'));
        $response->assertSee('class="summary-strip is-odd-count" style="--kpi-cols: 5"', false)
            ->assertSee('<p class="nav-group-label">Tổng hợp</p>', false)
            ->assertSee('<p class="nav-group-label">Hệ thống</p>', false)
            ->assertSee('aria-label="Tài khoản của tôi: Nhân Viên Thẩm Mỹ"', false)
            ->assertDontSee('dashboard-kpi-card', false)
            ->assertDontSee('Báo hỏng chờ xử lý')
            ->assertDontSee('·');
        self::assertSame(1, substr_count($response->getContent(), '<details'));
        $response->assertSee('<details class="notice-bell"', false);
    }
}
