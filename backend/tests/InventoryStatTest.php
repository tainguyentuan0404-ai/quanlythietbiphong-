<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class InventoryStatTest extends TestCase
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

    public function test_history_shows_inventory_discrepancy_count(): void
    {
        $sessionId = DB::table('inventory_sessions')->insertGetId([
            'location_id' => $this->locationId,
            'created_by' => $this->staff->id,
            'started_at' => now('UTC')->subHour(),
            'closed_at' => now('UTC'),
            'status' => 'closed',
        ]);
        DB::table('inventory_items')->insert([
            'session_id' => $sessionId,
            'equipment_type_id' => $this->typeId,
            'physical_condition' => 'good',
            'expected_quantity' => 3,
            'counted_quantity' => 2,
            'counted_by' => $this->staff->id,
            'counted_at' => now('UTC'),
            'resolution_status' => 'pending',
        ]);

        $response = $this->actingAs($this->staff)->get('/history?equipment_type_id='.$this->typeId)->assertOk();

        self::assertSame(1, $response->viewData('stats')['discrepancy']);
    }
}
