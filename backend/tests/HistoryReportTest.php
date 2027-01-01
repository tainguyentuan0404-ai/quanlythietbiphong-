<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class HistoryReportTest extends TestCase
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

    public function test_history_and_csv_list_return_condition_without_middle_dots(): void
    {
        $staff = $this->user('staff', 'Nhân Viên Lịch Sử');
        $borrower = $this->user('borrower', 'Người Mượn Lịch Sử');
        $roomId = DB::table('rooms')->insertGetId(['code' => (string) Str::ulid(), 'name' => 'Phòng lịch sử']);
        $locationId = DB::table('locations')->insertGetId(['room_id' => $roomId, 'code' => 'A', 'name' => 'Tủ lịch sử']);
        $code = 'TB-'.strtoupper((string) Str::ulid());
        $typeId = DB::table('equipment_types')->insertGetId(['code' => $code, 'name' => '=Máy đo lịch sử', 'qr_code' => $code]);
        $balanceId = DB::table('stock_balances')->insertGetId(['equipment_type_id' => $typeId, 'location_id' => $locationId, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 5]);
        $now = now('UTC');
        $requestId = DB::table('borrow_requests')->insertGetId([
            'borrower_id' => $borrower->id, 'pickup_at' => $now->copy()->subHours(4), 'due_at' => $now->copy()->subHour(),
            'purpose' => 'practice', 'purpose_confirmed_at' => $now, 'status' => 'handed_over', 'submitted_at' => $now->copy()->subDay(),
            'reviewed_by' => $staff->id, 'reviewed_at' => $now->copy()->subDay(),
        ]);
        $itemId = DB::table('borrow_request_items')->insertGetId(['request_id' => $requestId, 'equipment_type_id' => $typeId, 'source_location_id' => $locationId, 'quantity' => 3]);
        $handoverId = DB::table('handovers')->insertGetId(['request_id' => $requestId, 'handed_by' => $staff->id, 'received_by' => $borrower->id, 'handed_at' => $now->copy()->subHours(4), 'status' => 'handed_over']);
        $handoverItemId = DB::table('handover_items')->insertGetId(['handover_id' => $handoverId, 'request_item_id' => $itemId, 'source_balance_id' => $balanceId, 'quantity' => 3, 'condition_at_handover' => 'Tốt']);
        $returnId = DB::table('return_records')->insertGetId(['handover_id' => $handoverId, 'requested_by' => $borrower->id, 'requested_at' => $now->copy()->subHours(2), 'received_by' => $staff->id, 'received_at' => $now, 'status' => 'confirmed']);
        DB::table('return_items')->insert(['return_record_id' => $returnId, 'handover_item_id' => $handoverItemId, 'good_quantity' => 2, 'damaged_quantity' => 1, 'missing_quantity' => 0, 'destination_location_id' => $locationId]);

        $this->actingAs($staff)
            ->get(route('history.index'))
            ->assertOk()
            ->assertSee('Xác nhận trả')
            ->assertSee('Tốt: <strong>2</strong>', false)
            ->assertSee('Hỏng: <strong>1</strong>', false)
            ->assertSee('Mất: <strong>0</strong>', false)
            ->assertSee('<span class="code">'.$code.'</span>', false)
            ->assertSee($code.' - =Máy đo lịch sử')
            ->assertDontSee('Lịch sử mượn trả, báo hỏng, bảo trì và thiết bị bị mất từ dữ liệu nghiệp vụ.')
            ->assertDontSee('Thử thay đổi từ khóa hoặc bộ lọc.')
            ->assertDontSee('·');

        $csv = $this->get(route('history.export'))->assertOk()->streamedContent();
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        self::assertStringContainsString('"Tốt: 2, Hỏng: 1, Mất: 0"', $csv);
        self::assertStringContainsString($code.' =Máy đo lịch sử', $csv);
        self::assertStringNotContainsString('·', $csv);
    }

    public function test_history_labels_open_loss_case_and_formats_cost(): void
    {
        $present = new \ReflectionMethod(\App\Http\Controllers\HistoryReportController::class, 'presentEvent');
        $controller = app(\App\Http\Controllers\HistoryReportController::class);
        $base = ['borrower_id' => null, 'quantity' => 2, 'condition_summary' => null];

        $loss = $present->invoke($controller, (object) ($base + ['event_type' => 'loss_case_open', 'status' => 'loss_open', 'detail' => json_encode(['quantity' => 2])]));
        self::assertSame('Đang xử lý', $loss->status_label);

        $report = $present->invoke($controller, (object) ($base + ['event_type' => 'damage_report', 'status' => 'open', 'detail' => null]));
        self::assertSame('Chờ tiếp nhận', $report->status_label);

        $whole = $present->invoke($controller, (object) ($base + ['event_type' => 'maintenance_accept', 'status' => 'accepted', 'detail' => json_encode(['repaired_quantity' => 1, 'damaged_quantity' => 0, 'retired_quantity' => 0, 'cost_amount' => '150000.00'])]));
        self::assertStringContainsString('Chi phí: 150.000 đ', $whole->detail);

        $fraction = $present->invoke($controller, (object) ($base + ['event_type' => 'maintenance_accept', 'status' => 'accepted', 'detail' => json_encode(['repaired_quantity' => 1, 'damaged_quantity' => 0, 'retired_quantity' => 0, 'cost_amount' => '150000.50'])]));
        self::assertStringContainsString('Chi phí: 150.000,50 đ', $fraction->detail);
    }

    public function test_history_stock_cards_are_labelled_as_current(): void
    {
        $staff = $this->user('staff', 'Nhân Viên Lịch Sử');

        $this->actingAs($staff)
            ->get(route('history.index'))
            ->assertOk()
            ->assertSee('<span>Đang hỏng</span>', false)
            ->assertSee('<span>Đang bảo trì</span>', false)
            ->assertDontSee('Hỏng, chưa xử lý tại kho');
    }

    public function test_history_maintenance_in_progress_label_and_five_column_table(): void
    {
        $present = new \ReflectionMethod(\App\Http\Controllers\HistoryReportController::class, 'presentEvent');
        $controller = app(\App\Http\Controllers\HistoryReportController::class);
        $base = ['borrower_id' => null, 'quantity' => 1, 'condition_summary' => null, 'detail' => null];
        self::assertSame('Đang bảo trì', $present->invoke($controller, (object) ($base + ['event_type' => 'maintenance_start', 'status' => 'repairing']))->status_label);
        self::assertSame('Đang xử lý', $present->invoke($controller, (object) ($base + ['event_type' => 'damage_report', 'status' => 'in_progress']))->status_label);

        $html = $this->actingAs($this->user('staff', 'Nhân Viên Bảng Lịch Sử'))
            ->get(route('history.index'))
            ->assertOk()
            ->assertSee('class="summary-strip" style="--kpi-cols: 4"', false)
            ->assertDontSee('summary-groups', false)
            ->assertDontSee('·')
            ->getContent();
        self::assertMatchesRegularExpression('#<table class="history-list-table table-cards">\s*<thead>\s*<tr>(\s*<th>[^<]*</th>){5}\s*</tr>#u', $html);
        self::assertStringContainsString('<th>Thời điểm &amp; Sự kiện</th>', $html);
    }

    public function test_history_keeps_equipment_and_user_filters_under_more(): void
    {
        $staff = $this->user('staff', 'Nhân Viên Lọc Thêm');
        $html = $this->actingAs($staff)->get(route('history.index'))->assertOk()->getContent();
        self::assertSame(1, preg_match('#<details class="([^"]*filter-more[^"]*)">(.*?)</details>#s', $html, $more));
        self::assertStringContainsString('<summary>Lọc thêm</summary>', $more[2]);
        self::assertStringContainsString('name="equipment_type_id"', $more[2]);
        self::assertStringContainsString('name="user_id"', $more[2]);
        foreach (['name="q"', 'name="status"', 'name="from"', 'name="to"'] as $field) {
            self::assertStringNotContainsString($field, $more[2]);
        }

        $html = $this->get(route('history.index', ['user_id' => $staff->id]))->assertOk()->getContent();
        self::assertMatchesRegularExpression('#<details class="[^"]*filter-more[^"]*" open>#', $html);
        self::assertMatchesRegularExpression('#<option value="'.$staff->id.'"\s+selected#', $html);
    }

    public function test_history_uses_short_strip_labels_and_three_tag_levels(): void
    {
        $html = $this->actingAs($this->user('staff', 'Nhân Viên Ba Cấp'))->get(route('history.index'))->assertOk()->getContent();
        preg_match('#<div class="summary-strip"[^>]*>(.*?)\n</div>#s', $html, $strip);
        preg_match_all('#<span>([^<]+)</span></div>#u', $strip[1] ?? '', $labels);
        self::assertSame(['Phiếu mượn', 'Đang mượn', 'Đã trả', 'Quá hạn', 'Đang hỏng', 'Đang bảo trì', 'Đã sửa', 'Chi phí sửa'], $labels[1]);
        self::assertStringContainsString('class="filters filters-grid"', $html);
        self::assertStringNotContainsString('tag-ok', $html);
        self::assertStringNotContainsString('·', $html);
    }
}
