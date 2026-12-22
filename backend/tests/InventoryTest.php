<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require_once __DIR__.'/CreatesCategories.php';

class InventoryTest extends TestCase
{
    use CreatesCategories;

    private User $staff;
    private int $roomId;
    private int $locationA;
    private int $locationB;
    private int $emptyLocation;
    private bool $inTransaction = false;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->inTransaction = true;
        $this->staff = $this->user('staff');
        $this->roomId = DB::table('rooms')->insertGetId(['code' => 'R-'.Str::ulid(), 'name' => 'Phòng kiểm kê']);
        $this->locationA = DB::table('locations')->insertGetId(['room_id' => $this->roomId, 'code' => 'TU-A', 'name' => 'Tủ A']);
        $this->locationB = DB::table('locations')->insertGetId(['room_id' => $this->roomId, 'code' => 'TU-B', 'name' => 'Tủ B']);
        $this->emptyLocation = DB::table('locations')->insertGetId(['room_id' => $this->roomId, 'code' => 'TU-RONG', 'name' => 'Tủ trống']);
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
            'login' => (string) Str::ulid(),
            'full_name' => 'Nhân viên kiểm kê',
            'password_hash' => Hash::make('mat-khau-chi-danh-cho-test'),
            'role_id' => DB::table('roles')->where('code', $role)->value('id'),
        ]);
        return User::findOrFail($id);
    }

    private function createTypeWithBalances(): int
    {
        $code = 'TB-'.strtoupper((string) Str::ulid());
        $typeId = DB::table('equipment_types')->insertGetId([
            'code' => $code,
            'name' => 'Micro kiểm kê',
            'category_id' => $this->categoryId('Âm thanh'),
            'qr_code' => $code,
        ]);
        DB::table('stock_balances')->insert([
            ['equipment_type_id' => $typeId, 'location_id' => $this->locationA, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 4],
            ['equipment_type_id' => $typeId, 'location_id' => $this->locationA, 'physical_condition' => 'damaged', 'use_state' => 'blocked', 'quantity' => 1],
            ['equipment_type_id' => $typeId, 'location_id' => $this->locationA, 'physical_condition' => 'damaged', 'use_state' => 'maintenance', 'quantity' => 2],
            ['equipment_type_id' => $typeId, 'location_id' => $this->locationB, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 3],
        ]);
        return $typeId;
    }

    private function sessionInput(int $locationId, ?string $token = null): array
    {
        return [
            'token' => $token ?? (string) Str::ulid(),
            'location_id' => $locationId,
        ];
    }

    private function itemRevisionFromShow(int $sessionId, int $itemId): string
    {
        $show = $this->get('/inventory-sessions/'.$sessionId)->assertOk();
        $item = $show->viewData('items')->firstWhere('id', $itemId);
        self::assertNotNull($item);
        return $item->revision;
    }

    public function test_staff_can_create_count_zero_clear_close_and_keep_stock_unchanged(): void
    {
        $typeId = $this->createTypeWithBalances();

        $index = $this->actingAs($this->staff)->get('/inventory-sessions')->assertOk()->assertSee('Tủ A');
        $formToken = $index->viewData('token');
        self::assertIsString($formToken);

        $response = $this->post('/inventory-sessions', $this->sessionInput($this->locationA, $formToken));
        $sessionId = (int) DB::table('inventory_sessions')->where('location_id', $this->locationA)->value('id');
        self::assertGreaterThan(0, $sessionId);
        $response->assertRedirect('/inventory-sessions/'.$sessionId);

        $this->post('/inventory-sessions', $this->sessionInput($this->locationA, $formToken))
            ->assertRedirect('/inventory-sessions/'.$sessionId);
        self::assertSame(1, DB::table('inventory_sessions')->where('location_id', $this->locationA)->count());

        $this->post('/inventory-sessions', $this->sessionInput($this->locationB, $formToken))
            ->assertRedirect('/inventory-sessions')
            ->assertSessionHasErrors('token')
            ->assertSessionMissing('status');
        self::assertSame(0, DB::table('inventory_sessions')->where('location_id', $this->locationB)->count());

        $reloadedIndex = $this->get('/inventory-sessions')->assertOk();
        self::assertNotSame($formToken, $reloadedIndex->viewData('token'));

        $this->post('/inventory-sessions', $this->sessionInput($this->locationA))
            ->assertSessionHasErrors('location_id');
        self::assertSame(1, DB::table('inventory_sessions')->where('location_id', $this->locationA)->count());

        $items = DB::table('inventory_items')->where('session_id', $sessionId)->orderBy('physical_condition')->get();
        self::assertCount(2, $items);
        $damagedItem = $items->firstWhere('physical_condition', 'damaged');
        $goodItem = $items->firstWhere('physical_condition', 'good');
        self::assertSame(1, (int) $damagedItem->expected_quantity);
        self::assertSame(4, (int) $goodItem->expected_quantity);

        $this->post('/inventory-sessions/'.$sessionId.'/close')->assertSessionHasErrors('session');

        $this->patch('/inventory-sessions/'.$sessionId.'/items/'.$damagedItem->id, [
            'counted_quantity' => 0,
            'revision' => $this->itemRevisionFromShow($sessionId, $damagedItem->id),
        ])->assertRedirect('/inventory-sessions/'.$sessionId);
        $this->assertDatabaseHas('inventory_items', [
            'id' => $damagedItem->id,
            'counted_quantity' => 0,
            'resolution_status' => 'discrepancy',
        ]);

        $this->patch('/inventory-sessions/'.$sessionId.'/items/'.$goodItem->id, [
            'counted_quantity' => 3,
            'revision' => $this->itemRevisionFromShow($sessionId, $goodItem->id),
        ])->assertRedirect('/inventory-sessions/'.$sessionId);
        $this->patch('/inventory-sessions/'.$sessionId.'/items/'.$goodItem->id, [
            'counted_quantity' => '',
            'revision' => $this->itemRevisionFromShow($sessionId, $goodItem->id),
        ])->assertRedirect('/inventory-sessions/'.$sessionId);
        $this->assertDatabaseHas('inventory_items', [
            'id' => $goodItem->id,
            'counted_quantity' => null,
            'counted_by' => null,
            'counted_at' => null,
            'resolution_status' => 'pending',
        ]);

        $this->patch('/inventory-sessions/'.$sessionId.'/items/'.$goodItem->id, [
            'counted_quantity' => 3,
            'revision' => $this->itemRevisionFromShow($sessionId, $goodItem->id),
        ])->assertRedirect('/inventory-sessions/'.$sessionId);

        $this->post('/inventory-sessions/'.$sessionId.'/close')->assertRedirect('/inventory-sessions/'.$sessionId);
        $this->post('/inventory-sessions/'.$sessionId.'/close')->assertRedirect('/inventory-sessions/'.$sessionId);

        $this->post('/inventory-sessions', $this->sessionInput($this->locationA, $formToken))
            ->assertRedirect('/inventory-sessions/'.$sessionId);
        self::assertSame(1, DB::table('inventory_sessions')->where('location_id', $this->locationA)->count());

        self::assertSame('closed', DB::table('inventory_sessions')->where('id', $sessionId)->value('status'));
        self::assertSame(1, DB::table('activity_logs')
            ->where('subject_type', 'inventory_session')
            ->where('subject_id', $sessionId)
            ->where('action', 'close')
            ->count());

        $this->get('/inventory-sessions/'.$sessionId)->assertOk()->assertSee('-1')->assertSee('Thiếu 1')->assertSee('Đã hoàn tất');

        self::assertSame(4, (int) DB::table('stock_balances')
            ->where('equipment_type_id', $typeId)
            ->where('location_id', $this->locationA)
            ->where('physical_condition', 'good')
            ->where('use_state', 'ready')
            ->value('quantity'));
        self::assertSame(1, (int) DB::table('stock_balances')
            ->where('equipment_type_id', $typeId)
            ->where('location_id', $this->locationA)
            ->where('physical_condition', 'damaged')
            ->where('use_state', 'blocked')
            ->value('quantity'));
    }

    public function test_closed_session_cross_session_item_stale_or_missing_revision_and_borrower_are_blocked(): void
    {
        $this->createTypeWithBalances();

        $this->actingAs($this->staff)->post('/inventory-sessions', ['location_id' => $this->locationA])->assertSessionHasErrors('token');

        $this->post('/inventory-sessions', $this->sessionInput($this->locationA))->assertRedirect();
        $sessionA = (int) DB::table('inventory_sessions')->where('location_id', $this->locationA)->value('id');
        $this->post('/inventory-sessions', $this->sessionInput($this->locationB))->assertRedirect();
        $sessionB = (int) DB::table('inventory_sessions')->where('location_id', $this->locationB)->value('id');

        $itemB = DB::table('inventory_items')->where('session_id', $sessionB)->first();
        $this->patch('/inventory-sessions/'.$sessionA.'/items/'.$itemB->id, ['counted_quantity' => 1])->assertNotFound();

        $this->patch('/inventory-sessions/'.$sessionB.'/items/'.$itemB->id, [
            'counted_quantity' => 2,
        ])->assertSessionHasErrors('revision');
        $this->assertDatabaseHas('inventory_items', [
            'id' => $itemB->id,
            'counted_quantity' => null,
        ]);

        $showB = $this->get('/inventory-sessions/'.$sessionB)->assertOk();
        $initialRevision = $showB->viewData('items')->first()->revision;
        $this->patch('/inventory-sessions/'.$sessionB.'/items/'.$itemB->id, [
            'counted_quantity' => 3,
            'revision' => $initialRevision,
        ])->assertRedirect('/inventory-sessions/'.$sessionB);
        $this->patch('/inventory-sessions/'.$sessionB.'/items/'.$itemB->id, [
            'counted_quantity' => 2,
            'revision' => $initialRevision,
        ])->assertSessionHasErrors('revision');
        $this->assertDatabaseHas('inventory_items', [
            'id' => $itemB->id,
            'counted_quantity' => 3,
        ]);

        $this->post('/inventory-sessions/'.$sessionB.'/close')->assertRedirect('/inventory-sessions/'.$sessionB);
        $this->patch('/inventory-sessions/'.$sessionB.'/items/'.$itemB->id, ['counted_quantity' => 1])
            ->assertSessionHasErrors('counted_quantity');

        $borrower = $this->user('borrower');
        $this->actingAs($borrower)->get('/inventory-sessions')->assertForbidden();
        $this->get('/inventory-sessions/'.$sessionB)->assertForbidden();
        $this->get('/qr?code=ANY')->assertForbidden();
        $this->post('/inventory-sessions', $this->sessionInput($this->locationA))->assertForbidden();
        $this->patch('/inventory-sessions/'.$sessionA.'/items/'.$itemB->id, ['counted_quantity' => 1])->assertForbidden();
        $this->post('/inventory-sessions/'.$sessionA.'/close')->assertForbidden();
    }

    public function test_empty_location_movement_visibility_and_qr_lookup(): void
    {
        $typeId = $this->createTypeWithBalances();
        $type = DB::table('equipment_types')->find($typeId);

        $this->actingAs($this->staff)
            ->post('/inventory-sessions', $this->sessionInput($this->emptyLocation))
            ->assertSessionHasErrors('location_id');
        self::assertSame(0, DB::table('inventory_sessions')->where('location_id', $this->emptyLocation)->count());

        $this->post('/inventory-sessions', $this->sessionInput($this->locationA))->assertRedirect();
        $sessionId = (int) DB::table('inventory_sessions')->where('location_id', $this->locationA)->value('id');

        $balanceId = DB::table('stock_balances')
            ->where('equipment_type_id', $typeId)
            ->where('location_id', $this->locationA)
            ->where('use_state', 'ready')
            ->value('id');
        DB::table('stock_movements')->insert([
            'from_balance_id' => $balanceId,
            'quantity' => 1,
            'event_kind' => 'handover',
            'actor_id' => $this->staff->id,
            'idempotency_key' => 'test-move-'.Str::ulid(),
            'happened_at' => now('UTC')->addSecond(),
        ]);

        $this->get('/inventory-sessions/'.$sessionId)
            ->assertOk()
            ->assertSee('Biến động kho tại vị trí trong thời gian kiểm kê');

        $this->get('/qr?code='.$type->qr_code)->assertRedirect('/equipment/'.$typeId);
        $this->get('/qr?code='.$type->qr_code.'&session_id='.$sessionId)
            ->assertRedirect('/inventory-sessions/'.$sessionId.'?highlight='.$typeId);
        $this->assertDatabaseHas('inventory_items', [
            'session_id' => $sessionId,
            'equipment_type_id' => $typeId,
            'physical_condition' => 'good',
            'counted_quantity' => null,
        ]);

        $this->get('/qr?code=KHONG-TON-TAI')->assertSessionHasErrors('code');
    }

    public function test_five_microphones_counted_four_shows_shortage_one_and_keeps_catalog_stock_five(): void
    {
        $cabinet = DB::table('locations')->insertGetId([
            'room_id' => $this->roomId,
            'code' => 'TU-MICRO',
            'name' => 'Tủ Micro',
        ]);
        $code = 'TB-'.strtoupper((string) Str::ulid());
        $microId = DB::table('equipment_types')->insertGetId([
            'code' => $code,
            'name' => 'Micro báo cáo tuần 4',
            'category_id' => $this->categoryId('Thiết bị âm thanh'),
            'qr_code' => $code,
        ]);
        DB::table('stock_balances')->insert([
            'equipment_type_id' => $microId,
            'location_id' => $cabinet,
            'physical_condition' => 'good',
            'use_state' => 'ready',
            'quantity' => 5,
        ]);

        $index = $this->actingAs($this->staff)->get('/inventory-sessions')->assertOk();
        $token = $index->viewData('token');

        $this->post('/inventory-sessions', ['token' => $token, 'location_id' => $cabinet])->assertRedirect();
        $sessionId = (int) DB::table('inventory_sessions')->where('location_id', $cabinet)->value('id');

        $item = DB::table('inventory_items')->where('session_id', $sessionId)->where('equipment_type_id', $microId)->first();
        self::assertNotNull($item);
        self::assertSame(5, (int) $item->expected_quantity);

        $revision = $this->itemRevisionFromShow($sessionId, $item->id);
        $this->patch('/inventory-sessions/'.$sessionId.'/items/'.$item->id, [
            'counted_quantity' => 4,
            'revision' => $revision,
        ])->assertRedirect('/inventory-sessions/'.$sessionId);

        $this->post('/inventory-sessions/'.$sessionId.'/close')->assertRedirect('/inventory-sessions/'.$sessionId);

        $this->get('/inventory-sessions/'.$sessionId)
            ->assertOk()
            ->assertSee('Micro báo cáo tuần 4')
            ->assertSee('-1')
            ->assertSee('Thiếu 1')
            ->assertSee('Đã hoàn tất');

        self::assertSame(5, (int) DB::table('stock_balances')
            ->where('equipment_type_id', $microId)
            ->where('location_id', $cabinet)
            ->value('quantity'));
        $this->get('/equipment?q='.urlencode('Micro báo cáo tuần 4'))
            ->assertOk()
            ->assertSee('Micro báo cáo tuần 4')
            ->assertSee('5');
    }

    public function test_qr_scanner_markup_multi_condition_selection_and_idempotent_lookup(): void
    {
        $typeId = $this->createTypeWithBalances();
        $qrCode = (string) DB::table('equipment_types')->where('id', $typeId)->value('qr_code');

        $this->actingAs($this->staff)
            ->get('/inventory-sessions')
            ->assertOk()
            ->assertSee('data-qr-open', false)
            ->assertSee('data-qr-box', false)
            ->assertSee('/jsqr.min.js', false)
            ->assertSee('/qr-scanner.js', false);

        $index = $this->get('/inventory-sessions')->assertOk();
        $this->post('/inventory-sessions', $this->sessionInput($this->locationA, $index->viewData('token')))->assertRedirect();
        $sessionId = (int) DB::table('inventory_sessions')->where('location_id', $this->locationA)->value('id');

        $items = DB::table('inventory_items')->where('session_id', $sessionId)->get();
        $goodItem = $items->firstWhere('physical_condition', 'good');
        $damagedItem = $items->firstWhere('physical_condition', 'damaged');

        $this->get('/inventory-sessions/'.$sessionId)
            ->assertOk()
            ->assertSee('data-qr-open', false)
            ->assertSee('data-qr-box', false)
            ->assertSee('/jsqr.min.js', false)
            ->assertSee('/qr-scanner.js', false)
            ->assertSee('id="item-row-'.$goodItem->id.'"', false)
            ->assertSee('id="item-row-'.$damagedItem->id.'"', false);

        $this->get('/qr?code='.$qrCode.'&session_id='.$sessionId)
            ->assertRedirect('/inventory-sessions/'.$sessionId.'?highlight='.$typeId);

        $this->get('/inventory-sessions/'.$sessionId.'?highlight='.$typeId)
            ->assertOk()
            ->assertSee('data-pick-item="item-row-'.$goodItem->id.'"', false)
            ->assertSee('data-pick-item="item-row-'.$damagedItem->id.'"', false);

        $this->patch('/inventory-sessions/'.$sessionId.'/items/'.$goodItem->id, [
            'counted_quantity' => 3,
            'revision' => $this->itemRevisionFromShow($sessionId, $goodItem->id),
        ])->assertRedirect('/inventory-sessions/'.$sessionId);

        $this->get('/qr?code='.$qrCode.'&session_id='.$sessionId)
            ->assertRedirect('/inventory-sessions/'.$sessionId.'?highlight='.$typeId);
        $this->get('/qr?code='.$qrCode.'&session_id='.$sessionId)
            ->assertRedirect('/inventory-sessions/'.$sessionId.'?highlight='.$typeId);

        $this->assertDatabaseHas('inventory_items', [
            'id' => $goodItem->id,
            'counted_quantity' => 3,
        ]);

        $this->patch('/inventory-sessions/'.$sessionId.'/items/'.$damagedItem->id, [
            'counted_quantity' => 1,
            'revision' => $this->itemRevisionFromShow($sessionId, $damagedItem->id),
        ])->assertRedirect('/inventory-sessions/'.$sessionId);

        $this->post('/inventory-sessions/'.$sessionId.'/close')->assertRedirect('/inventory-sessions/'.$sessionId);

        $this->get('/qr?code='.$qrCode.'&session_id='.$sessionId)
            ->assertRedirect('/inventory-sessions/'.$sessionId.'?highlight='.$typeId);
        $this->get('/inventory-sessions/'.$sessionId.'?highlight='.$typeId)
            ->assertOk()
            ->assertSee('Đã hoàn tất (chỉ xem)')
            ->assertDontSee('name="counted_quantity"', false);
    }

    public function test_closed_session_offers_printable_report_with_signature(): void
    {
        $this->createTypeWithBalances();
        $this->actingAs($this->staff)->post('/inventory-sessions', $this->sessionInput($this->locationB))->assertRedirect();
        $sessionId = (int) DB::table('inventory_sessions')->where('location_id', $this->locationB)->value('id');
        $this->get('/inventory-sessions/'.$sessionId)->assertOk()
            ->assertSee('class="panel no-print"', false)
            ->assertDontSee('In biên bản kiểm kê');
        $item = DB::table('inventory_items')->where('session_id', $sessionId)->first();
        $this->patch('/inventory-sessions/'.$sessionId.'/items/'.$item->id, [
            'counted_quantity' => 3,
            'revision' => $this->itemRevisionFromShow($sessionId, $item->id),
        ])->assertRedirect();
        $this->post('/inventory-sessions/'.$sessionId.'/close')->assertSessionHasNoErrors();
        $this->get('/inventory-sessions/'.$sessionId)->assertOk()
            ->assertSee('data-print-report', false)
            ->assertSee('In biên bản kiểm kê')
            ->assertDontSee('class="panel no-print"', false)
            ->assertSee('Người lập biên bản')
            ->assertSee('Nhân viên kiểm kê')
            ->assertSeeInOrder(['Tổng dòng', 'Đã đếm', 'Khớp hồ sơ', 'Chênh lệch'])
            ->assertSee('class="meta-strip"', false)
            ->assertDontSee('Phạm vi đếm')
            ->assertDontSee('·');
    }

    public function test_qr_lookup_without_code_returns_vietnamese_error(): void
    {
        $this->actingAs($this->staff)
            ->from('/inventory-sessions')
            ->get('/qr')
            ->assertRedirect('/inventory-sessions')
            ->assertSessionHasErrors(['code' => 'Vui lòng nhập mã thiết bị.']);
    }

    public function test_closed_inventory_session_hides_qr_lookup_panel(): void
    {
        $this->createTypeWithBalances();
        $this->actingAs($this->staff)->post('/inventory-sessions', $this->sessionInput($this->locationB))->assertRedirect();
        $sessionId = (int) DB::table('inventory_sessions')->where('location_id', $this->locationB)->value('id');

        $this->get('/inventory-sessions/'.$sessionId)->assertOk()
            ->assertSee('Quét QR')
            ->assertSee('Tra nhanh loại thiết bị trong đợt');

        $item = DB::table('inventory_items')->where('session_id', $sessionId)->first();
        $this->patch('/inventory-sessions/'.$sessionId.'/items/'.$item->id, [
            'counted_quantity' => 3,
            'revision' => $this->itemRevisionFromShow($sessionId, $item->id),
        ])->assertRedirect();
        $this->post('/inventory-sessions/'.$sessionId.'/close')->assertSessionHasNoErrors();

        $this->get('/inventory-sessions/'.$sessionId)->assertOk()
            ->assertDontSee('Quét QR')
            ->assertDontSee('Tra nhanh loại thiết bị trong đợt');
    }
}
