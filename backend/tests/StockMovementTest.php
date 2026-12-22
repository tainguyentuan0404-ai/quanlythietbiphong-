<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require_once __DIR__.'/CreatesCategories.php';

class StockMovementTest extends TestCase
{
    use CreatesCategories;

    private User $staff;
    private int $roomId;
    private int $locationA;
    private int $locationB;
    private int $typeId;
    private bool $inTransaction = false;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->inTransaction = true;
        $this->staff = $this->user('staff', 'Khang kiểm thử');
        $this->roomId = DB::table('rooms')->insertGetId(['code' => 'R-'.Str::ulid(), 'name' => 'Phòng thực hành mẫu']);
        $this->locationA = DB::table('locations')->insertGetId(['room_id' => $this->roomId, 'code' => 'TU-A', 'name' => 'Tủ A']);
        $this->locationB = DB::table('locations')->insertGetId(['room_id' => $this->roomId, 'code' => 'TU-B', 'name' => 'Tủ B']);
        $code = 'TB-'.strtoupper((string) Str::ulid());
        $this->typeId = DB::table('equipment_types')->insertGetId([
            'code' => $code,
            'name' => 'Micro không dây cầm tay',
            'category_id' => $this->categoryId('Âm thanh'),
            'qr_code' => $code,
        ]);
        DB::table('stock_balances')->insert([
            ['equipment_type_id' => $this->typeId, 'location_id' => $this->locationA, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 7],
            ['equipment_type_id' => $this->typeId, 'location_id' => $this->locationB, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 3],
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->inTransaction) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function user(string $role, string $name = 'Người dùng thử'): User
    {
        DB::table('roles')->insertOrIgnore(['code' => $role, 'name' => $role]);
        $id = DB::table('users')->insertGetId([
            'login' => (string) Str::ulid(),
            'full_name' => $name,
            'password_hash' => Hash::make('mat-khau-chi-danh-cho-test'),
            'role_id' => DB::table('roles')->where('code', $role)->value('id'),
        ]);
        return User::findOrFail($id);
    }

    private function balanceQuantity(int $locationId): ?int
    {
        $val = DB::table('stock_balances')
            ->where('equipment_type_id', $this->typeId)
            ->where('location_id', $locationId)
            ->where('physical_condition', 'good')
            ->where('use_state', 'ready')
            ->value('quantity');
        return $val === null ? null : (int) $val;
    }

    public function test_scenario_receipt_transfer_idempotency_mismatch_and_insufficient_stock(): void
    {
        $this->actingAs($this->staff);

        $receiptToken = (string) Str::ulid();
        $this->post('/equipment/'.$this->typeId.'/receipts', [
            'form_kind' => 'receipt',
            'token' => $receiptToken,
            'location_id' => $this->locationA,
            'quantity' => 2,
            'reason' => 'Mua bổ sung đầu kỳ',
        ])->assertRedirect('/equipment/'.$this->typeId)->assertSessionHas('status');

        self::assertSame(9, $this->balanceQuantity($this->locationA));
        self::assertSame(3, $this->balanceQuantity($this->locationB));
        $indexAfterReceipt = $this->get('/equipment')->assertOk();
        self::assertSame(['types' => 1, 'ready' => 12, 'loaned' => 0, 'maintenance' => 0], $indexAfterReceipt->viewData('summary'));

        $this->get('/equipment/'.$this->typeId)
            ->assertOk()
            ->assertSee('Nhập thêm')
            ->assertSee('2 chiếc')
            ->assertSee('Tủ A')
            ->assertSee('Mua bổ sung đầu kỳ');

        $transferToken = (string) Str::ulid();
        $transferPayload = [
            'form_kind' => 'transfer',
            'token' => $transferToken,
            'from_location_id' => $this->locationA,
            'to_location_id' => $this->locationB,
            'quantity' => 2,
            'reason' => 'Điều phối ca chiều',
        ];
        $this->post('/equipment/'.$this->typeId.'/transfers', $transferPayload)
            ->assertRedirect('/equipment/'.$this->typeId)
            ->assertSessionHas('status');

        self::assertSame(7, $this->balanceQuantity($this->locationA));
        self::assertSame(5, $this->balanceQuantity($this->locationB));

        $movementCountBefore = DB::table('stock_movements')->count();
        $logCountBefore = DB::table('activity_logs')->where('subject_type', 'equipment_type')->where('subject_id', $this->typeId)->count();

        $this->post('/equipment/'.$this->typeId.'/transfers', $transferPayload)
            ->assertRedirect('/equipment/'.$this->typeId)
            ->assertSessionHas('status', 'Yêu cầu này đã được ghi nhận trước đó.');

        self::assertSame(7, $this->balanceQuantity($this->locationA));
        self::assertSame(5, $this->balanceQuantity($this->locationB));
        self::assertSame($movementCountBefore, DB::table('stock_movements')->count());
        self::assertSame($logCountBefore, DB::table('activity_logs')->where('subject_type', 'equipment_type')->where('subject_id', $this->typeId)->count());

        $this->post('/equipment/'.$this->typeId.'/transfers', array_replace($transferPayload, ['quantity' => 1]))
            ->assertRedirect('/equipment/'.$this->typeId)
            ->assertSessionHasErrors('token')
            ->assertSessionMissing('status');

        $this->post('/equipment/'.$this->typeId.'/transfers', array_replace($transferPayload, ['reason' => 'Lý do khác']))
            ->assertRedirect('/equipment/'.$this->typeId)
            ->assertSessionHasErrors('token')
            ->assertSessionMissing('status');

        $this->post('/equipment/'.$this->typeId.'/receipts', [
            'form_kind' => 'receipt',
            'token' => $transferToken,
            'location_id' => $this->locationB,
            'quantity' => 2,
        ])->assertRedirect('/equipment/'.$this->typeId)->assertSessionHasErrors('token')->assertSessionMissing('status');

        $otherStaff = $this->user('staff', 'Nhân viên khác');
        $this->actingAs($otherStaff)
            ->post('/equipment/'.$this->typeId.'/transfers', $transferPayload)
            ->assertRedirect('/equipment/'.$this->typeId)
            ->assertSessionHasErrors('token')
            ->assertSessionMissing('status');

        $this->actingAs($this->staff);
        $this->post('/equipment/'.$this->typeId.'/receipts', [
            'form_kind' => 'receipt',
            'token' => (string) Str::ulid(),
            'location_id' => $this->locationB,
            'quantity' => 1,
        ])->assertRedirect('/equipment/'.$this->typeId);
        $this->post('/equipment/'.$this->typeId.'/receipts', [
            'form_kind' => 'receipt',
            'token' => (string) Str::ulid(),
            'location_id' => $this->locationB,
            'quantity' => 2,
        ])->assertRedirect('/equipment/'.$this->typeId);
        self::assertSame(8, $this->balanceQuantity($this->locationB));

        $overTransfer = $this->from('/equipment/'.$this->typeId)->post('/equipment/'.$this->typeId.'/transfers', [
            'form_kind' => 'transfer',
            'token' => (string) Str::ulid(),
            'from_location_id' => $this->locationA,
            'to_location_id' => $this->locationB,
            'quantity' => 8,
        ]);
        $overTransfer->assertRedirect('/equipment/'.$this->typeId)->assertSessionHasErrors('quantity');
        self::assertStringContainsString('Tủ A chỉ có 7 chiếc sẵn sàng', session('errors')->first('quantity'));
        self::assertSame(7, $this->balanceQuantity($this->locationA));
        self::assertSame(8, $this->balanceQuantity($this->locationB));

        $this->get('/equipment/'.$this->typeId)
            ->assertOk()
            ->assertSee('Chuyển tủ')
            ->assertSee('Tủ A → Phòng thực hành mẫu / Tủ B')
            ->assertSee('Điều phối ca chiều');
    }

    public function test_transfer_to_new_cabinet_cross_room_and_drain_source_to_zero(): void
    {
        $room2 = DB::table('rooms')->insertGetId(['code' => 'R2-'.Str::ulid(), 'name' => 'Phòng máy 2']);
        $locationC = DB::table('locations')->insertGetId(['room_id' => $room2, 'code' => 'TU-C', 'name' => 'Tủ C']);

        self::assertNull($this->balanceQuantity($locationC));

        $this->actingAs($this->staff)->post('/equipment/'.$this->typeId.'/transfers', [
            'form_kind' => 'transfer',
            'token' => (string) Str::ulid(),
            'from_location_id' => $this->locationA,
            'to_location_id' => $locationC,
            'quantity' => 7,
        ])->assertRedirect('/equipment/'.$this->typeId)->assertSessionHas('status');

        self::assertSame(0, $this->balanceQuantity($this->locationA));
        self::assertSame(7, $this->balanceQuantity($locationC));

        $balAId = DB::table('stock_balances')->where('equipment_type_id', $this->typeId)->where('location_id', $this->locationA)->value('id');
        $balCId = DB::table('stock_balances')->where('equipment_type_id', $this->typeId)->where('location_id', $locationC)->value('id');
        $this->assertDatabaseHas('stock_movements', [
            'from_balance_id' => $balAId,
            'to_balance_id' => $balCId,
            'quantity' => 7,
            'event_kind' => 'transfer',
        ]);
    }

    public function test_borrower_same_cabinet_non_positive_and_inactive_targets_are_rejected(): void
    {
        $borrower = $this->user('borrower', 'Sinh viên');
        $this->actingAs($borrower)
            ->post('/equipment/'.$this->typeId.'/receipts', [
                'token' => (string) Str::ulid(),
                'location_id' => $this->locationA,
                'quantity' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($borrower)
            ->post('/equipment/'.$this->typeId.'/transfers', [
                'token' => (string) Str::ulid(),
                'from_location_id' => $this->locationA,
                'to_location_id' => $this->locationB,
                'quantity' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($this->staff);

        $this->from('/equipment/'.$this->typeId)->post('/equipment/'.$this->typeId.'/transfers', [
            'token' => (string) Str::ulid(),
            'from_location_id' => $this->locationA,
            'to_location_id' => $this->locationA,
            'quantity' => 1,
        ])->assertRedirect('/equipment/'.$this->typeId)->assertSessionHasErrors('to_location_id');

        $this->from('/equipment/'.$this->typeId)->post('/equipment/'.$this->typeId.'/receipts', [
            'token' => (string) Str::ulid(),
            'location_id' => $this->locationA,
            'quantity' => 0,
        ])->assertRedirect('/equipment/'.$this->typeId)->assertSessionHasErrors('quantity');

        $this->from('/equipment/'.$this->typeId)->post('/equipment/'.$this->typeId.'/transfers', [
            'token' => (string) Str::ulid(),
            'from_location_id' => $this->locationA,
            'to_location_id' => $this->locationB,
            'quantity' => -2,
        ])->assertRedirect('/equipment/'.$this->typeId)->assertSessionHasErrors('quantity');

        DB::table('locations')->where('id', $this->locationB)->update(['is_active' => false]);
        $this->from('/equipment/'.$this->typeId)->post('/equipment/'.$this->typeId.'/transfers', [
            'token' => (string) Str::ulid(),
            'from_location_id' => $this->locationA,
            'to_location_id' => $this->locationB,
            'quantity' => 1,
        ])->assertRedirect('/equipment/'.$this->typeId)->assertSessionHasErrors('to_location_id');

        DB::table('locations')->where('id', $this->locationB)->update(['is_active' => true]);
        DB::table('rooms')->where('id', $this->roomId)->update(['is_active' => false]);
        $this->from('/equipment/'.$this->typeId)->post('/equipment/'.$this->typeId.'/receipts', [
            'token' => (string) Str::ulid(),
            'location_id' => $this->locationA,
            'quantity' => 1,
        ])->assertRedirect('/equipment/'.$this->typeId)->assertSessionHasErrors('location_id');

        DB::table('rooms')->where('id', $this->roomId)->update(['is_active' => true]);
        DB::table('equipment_types')->where('id', $this->typeId)->update(['is_active' => false]);
        $this->from('/equipment/'.$this->typeId)->post('/equipment/'.$this->typeId.'/receipts', [
            'token' => (string) Str::ulid(),
            'location_id' => $this->locationA,
            'quantity' => 1,
        ])->assertRedirect('/equipment/'.$this->typeId)->assertSessionHasErrors('equipment');

        self::assertSame(7, $this->balanceQuantity($this->locationA));
        self::assertSame(3, $this->balanceQuantity($this->locationB));
        self::assertSame(0, DB::table('stock_movements')->count());
    }

    public function test_controlled_failure_at_activity_log_rolls_back_receipt_and_transfer(): void
    {
        $this->actingAs($this->staff);
        $shouldFailReceipt = true;

        DB::connection()->beforeExecuting(function (string $query) use (&$shouldFailReceipt) {
            if ($shouldFailReceipt && str_contains($query, 'insert into `activity_logs`')) {
                $shouldFailReceipt = false;
                throw new \RuntimeException('Simulated receipt activity log failure');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->post('/equipment/'.$this->typeId.'/receipts', [
                'token' => (string) Str::ulid(),
                'location_id' => $this->locationA,
                'quantity' => 2,
            ]);
            self::fail('Expected RuntimeException on receipt was not thrown.');
        } catch (\RuntimeException $e) {
            self::assertSame('Simulated receipt activity log failure', $e->getMessage());
        }

        self::assertSame(7, $this->balanceQuantity($this->locationA));
        self::assertSame(0, DB::table('stock_movements')->count());

        $shouldFailTransfer = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$shouldFailTransfer) {
            if ($shouldFailTransfer && str_contains($query, 'insert into `activity_logs`')) {
                $shouldFailTransfer = false;
                throw new \RuntimeException('Simulated transfer activity log failure');
            }
        });

        try {
            $this->post('/equipment/'.$this->typeId.'/transfers', [
                'token' => (string) Str::ulid(),
                'from_location_id' => $this->locationA,
                'to_location_id' => $this->locationB,
                'quantity' => 2,
            ]);
            self::fail('Expected RuntimeException on transfer was not thrown.');
        } catch (\RuntimeException $e) {
            self::assertSame('Simulated transfer activity log failure', $e->getMessage());
        }

        self::assertSame(7, $this->balanceQuantity($this->locationA));
        self::assertSame(3, $this->balanceQuantity($this->locationB));
        self::assertSame(0, DB::table('stock_movements')->count());
    }

    public function test_inventory_session_captures_receipt_and_transfer_movements_across_cabinets(): void
    {
        $this->actingAs($this->staff);

        $indexA = $this->get('/inventory-sessions')->assertOk();
        $this->post('/inventory-sessions', [
            'token' => $indexA->viewData('token'),
            'location_id' => $this->locationA,
        ])->assertRedirect();
        $sessionA = (int) DB::table('inventory_sessions')->where('location_id', $this->locationA)->value('id');

        $this->post('/equipment/'.$this->typeId.'/receipts', [
            'token' => (string) Str::ulid(),
            'location_id' => $this->locationA,
            'quantity' => 2,
            'reason' => 'Nhập bổ sung giữa đợt',
        ])->assertRedirect('/equipment/'.$this->typeId);

        $showA = $this->get('/inventory-sessions/'.$sessionA)->assertOk();
        self::assertSame(7, (int) $showA->viewData('items')->first()->expected_quantity);
        $showA->assertSee('Nhập thêm')->assertSee('<span>Số lượng</span><span>2</span>', false)->assertSee('Tủ A');

        $itemA = $showA->viewData('items')->first();
        $this->patch('/inventory-sessions/'.$sessionA.'/items/'.$itemA->id, [
            'counted_quantity' => 9,
            'revision' => $itemA->revision,
        ])->assertRedirect('/inventory-sessions/'.$sessionA);
        $this->post('/inventory-sessions/'.$sessionA.'/close')->assertRedirect('/inventory-sessions/'.$sessionA);
        self::assertSame(9, $this->balanceQuantity($this->locationA));

        $indexA2 = $this->get('/inventory-sessions')->assertOk();
        $this->post('/inventory-sessions', [
            'token' => $indexA2->viewData('token'),
            'location_id' => $this->locationA,
        ])->assertRedirect();
        $sessionA2 = (int) DB::table('inventory_sessions')->where('location_id', $this->locationA)->max('id');

        $indexB = $this->get('/inventory-sessions')->assertOk();
        $this->post('/inventory-sessions', [
            'token' => $indexB->viewData('token'),
            'location_id' => $this->locationB,
        ])->assertRedirect();
        $sessionB = (int) DB::table('inventory_sessions')->where('location_id', $this->locationB)->value('id');

        $this->post('/equipment/'.$this->typeId.'/transfers', [
            'token' => (string) Str::ulid(),
            'from_location_id' => $this->locationA,
            'to_location_id' => $this->locationB,
            'quantity' => 2,
        ])->assertRedirect('/equipment/'.$this->typeId);

        $this->get('/inventory-sessions/'.$sessionA2)
            ->assertOk()
            ->assertSee('Chuyển tủ')
            ->assertSee('<span>Số lượng</span><span>2</span>', false)
            ->assertSee('Tủ A → Phòng thực hành mẫu / Tủ B');

        $this->get('/inventory-sessions/'.$sessionB)
            ->assertOk()
            ->assertSee('Chuyển tủ')
            ->assertSee('<span>Số lượng</span><span>2</span>', false)
            ->assertSee('Tủ A → Phòng thực hành mẫu / Tủ B');
    }
}
