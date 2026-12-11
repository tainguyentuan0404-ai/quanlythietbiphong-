<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class EquipmentRetireTest extends TestCase
{
    private User $staff;
    private int $roomId;
    private int $locationId;
    private int $typeId;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->staff = $this->user('staff');
        $this->roomId = DB::table('rooms')->insertGetId(['code' => (string) Str::ulid(), 'name' => 'Phòng thử']);
        $this->locationId = DB::table('locations')->insertGetId(['room_id' => $this->roomId, 'code' => 'A', 'name' => 'Tủ thử']);
        $this->typeId = DB::table('equipment_types')->insertGetId(['code' => 'TB-'.Str::ulid(), 'name' => 'Máy thử', 'qr_code' => (string) Str::ulid()]);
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

    private function stock(int $quantity): int
    {
        return DB::table('stock_balances')->insertGetId([
            'equipment_type_id' => $this->typeId,
            'location_id' => $this->locationId,
            'physical_condition' => 'good',
            'use_state' => 'ready',
            'quantity' => $quantity,
        ]);
    }

    public function test_retire_moves_quantity_out_of_stock_once(): void
    {
        $balance = $this->stock(5);
        $payload = ['token' => (string) Str::ulid(), 'balance_id' => $balance, 'quantity' => 2, 'reason' => 'Hư không sửa được'];

        $this->actingAs($this->staff)->post("/equipment/{$this->typeId}/retirements", $payload)->assertSessionHasNoErrors();
        $this->post("/equipment/{$this->typeId}/retirements", $payload)->assertSessionHasNoErrors();

        self::assertSame(3, (int) DB::table('stock_balances')->where('id', $balance)->value('quantity'));
        self::assertSame(2, (int) DB::table('stock_balances')->where('equipment_type_id', $this->typeId)->where('use_state', 'retired')->value('quantity'));
        self::assertSame(1, DB::table('stock_movements')->where('event_kind', 'retire')->where('from_balance_id', $balance)->count());
        self::assertSame(3, (int) \App\EquipmentStock::byLocation()->where('e.id', $this->typeId)->get()->first()->on_site);
        $this->get("/equipment/{$this->typeId}")->assertOk()->assertSee('Thanh lý');
    }

    public function test_retire_rejects_more_than_available(): void
    {
        $balance = $this->stock(1);

        $this->actingAs($this->staff)
            ->post("/equipment/{$this->typeId}/retirements", ['token' => (string) Str::ulid(), 'balance_id' => $balance, 'quantity' => 2, 'reason' => 'x'])
            ->assertSessionHasErrors('quantity');

        self::assertSame(1, (int) DB::table('stock_balances')->where('id', $balance)->value('quantity'));
    }

    public function test_type_with_open_request_cannot_be_deactivated(): void
    {
        $requestId = DB::table('borrow_requests')->insertGetId([
            'borrower_id' => $this->user('borrower')->id,
            'pickup_at' => now('UTC')->addDay(),
            'due_at' => now('UTC')->addDays(2),
            'purpose' => 'practice',
            'purpose_confirmed_at' => now('UTC'),
            'status' => 'submitted',
            'submitted_at' => now('UTC'),
        ]);
        DB::table('borrow_request_items')->insert(['request_id' => $requestId, 'equipment_type_id' => $this->typeId, 'source_location_id' => $this->locationId, 'quantity' => 1]);

        $this->actingAs($this->staff)->post("/equipment/{$this->typeId}/toggle")->assertSessionHasErrors('equipment');
        DB::table('borrow_requests')->where('id', $requestId)->update(['status' => 'cancelled']);
        $this->post("/equipment/{$this->typeId}/toggle")->assertSessionHasNoErrors();

        self::assertSame(0, (int) DB::table('equipment_types')->where('id', $this->typeId)->value('is_active'));
    }
}
