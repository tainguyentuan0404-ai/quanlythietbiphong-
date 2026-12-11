<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RoomTest extends TestCase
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

    public function test_staff_adds_renames_room_and_cabinet_and_borrower_is_forbidden(): void
    {
        $this->actingAs($this->user('borrower'))->get('/rooms')->assertForbidden();

        $this->actingAs($this->staff)->post('/rooms', ['code' => 'P-MOI', 'name' => 'Phòng mới'])->assertSessionHasNoErrors();
        $roomId = (int) DB::table('rooms')->where('code', 'P-MOI')->value('id');
        $this->post("/rooms/{$roomId}/locations", ['code' => 'TU-1', 'name' => 'Tủ một'])->assertSessionHasNoErrors();
        $this->post("/rooms/{$roomId}/locations", ['code' => 'TU-1', 'name' => 'Trùng'])->assertSessionHasErrors('code');
        $this->post("/rooms/room/{$roomId}/rename", ['name' => 'Phòng đổi tên'])->assertSessionHasNoErrors();

        $this->get('/rooms')->assertOk()->assertSee('Phòng đổi tên')->assertSee('Tủ một');
    }

    public function test_cabinet_holding_stock_cannot_be_deactivated(): void
    {
        $balance = $this->stock(2);

        $this->actingAs($this->staff)->post("/rooms/location/{$this->locationId}/toggle")->assertSessionHasErrors('room');
        $this->post("/rooms/room/{$this->roomId}/toggle")->assertSessionHasErrors('room');
        DB::table('stock_balances')->where('id', $balance)->update(['quantity' => 0]);
        $this->post("/rooms/room/{$this->roomId}/toggle")->assertSessionHasNoErrors();

        self::assertSame(0, (int) DB::table('rooms')->where('id', $this->roomId)->value('is_active'));
    }
}
