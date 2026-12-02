<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class EquipmentTest extends TestCase
{
    private User $staff;
    private int $location;
    private bool $inTransaction = false;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->inTransaction = true;
        $this->staff = $this->user('staff');
        $room = DB::table('rooms')->insertGetId(['code' => (string) Str::ulid(), 'name' => 'Phòng thử nghiệm']);
        $this->location = DB::table('locations')->insertGetId(['room_id' => $room, 'code' => 'A', 'name' => 'Tủ thử nghiệm']);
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
            'login' => (string) Str::ulid(), 'full_name' => 'Người kiểm thử',
            'password_hash' => Hash::make('mat-khau-chi-danh-cho-test'),
            'role_id' => DB::table('roles')->where('code', $role)->value('id'),
        ]);
        return User::findOrFail($id);
    }

    private function input(): array
    {
        return ['token' => (string) Str::ulid(), 'name' => 'Micro bộ môn', 'category' => 'Âm thanh', 'location_id' => $this->location, 'quantity' => 7];
    }

    public function test_staff_can_login_create_search_and_edit_without_changing_stock(): void
    {
        $this->get('/equipment')->assertRedirect('/login');
        $this->post('/login', ['login' => $this->staff->login, 'password' => 'mat-khau-chi-danh-cho-test'])->assertRedirect('/equipment');
        $this->get('/equipment/create')->assertOk()->assertSee('Tủ thử nghiệm');
        $data = $this->input();
        $this->post('/equipment', $data)->assertRedirect();
        $id = DB::table('equipment_types')->where('code', 'TB-'.$data['token'])->value('id');
        self::assertNotNull($id);
        $this->post('/equipment', $data)->assertRedirect('/equipment');
        $this->assertDatabaseHas('stock_balances', ['equipment_type_id' => $id, 'location_id' => $this->location, 'quantity' => 7]);
        self::assertSame(1, DB::table('stock_movements')->where('idempotency_key', 'opening-TB-'.$data['token'])->count());
        $this->get('/equipment?q='.urlencode($data['name']))->assertSee($data['name'])->assertSee('Tủ thử nghiệm');
        $this->get('/equipment?q=no-such-type')->assertDontSee($data['name']);
        $this->get('/equipment?room=0')->assertSessionHasErrors('room');
        $this->get('/equipment/'.$id)->assertOk()->assertSee('Người kiểm thử');
        $edit = $this->get('/equipment/'.$id.'/edit')->assertOk();
        $changes = ['token' => $edit->viewData('token'), 'name' => 'Micro đã sửa', 'quantity' => 500];
        $this->patch('/equipment/'.$id, $changes)->assertRedirect('/equipment/'.$id);
        $this->patch('/equipment/'.$id, $changes)->assertSessionHasErrors('token');
        $this->assertDatabaseHas('equipment_types', ['id' => $id, 'name' => 'Micro đã sửa', 'qr_code' => 'TB-'.$data['token']]);
        $this->assertDatabaseHas('stock_balances', ['equipment_type_id' => $id, 'quantity' => 7]);
    }

    public function test_borrower_and_disabled_user_cannot_write(): void
    {
        $borrower = $this->user('borrower');
        $this->actingAs($borrower)->get('/equipment')->assertOk();
        $this->post('/equipment', $this->input())->assertForbidden();
        $borrower->is_active = false;
        $borrower->save();
        $this->get('/equipment')->assertRedirect('/login');
        $this->post('/login', ['login' => $borrower->login, 'password' => 'mat-khau-chi-danh-cho-test'])->assertSessionHasErrors('login');
    }

    public function test_invalid_quantity_or_inactive_location_creates_no_type(): void
    {
        $data = $this->input();
        $this->actingAs($this->staff)->post('/equipment', array_replace($data, ['quantity' => -1]))->assertSessionHasErrors('quantity');
        DB::table('locations')->where('id', $this->location)->update(['is_active' => false]);
        $this->post('/equipment', $data)->assertSessionHasErrors('location_id');
        $this->assertDatabaseMissing('equipment_types', ['code' => 'TB-'.$data['token']]);
    }

    public function test_resubmitting_stale_form_with_modified_data_rejects_and_keeps_original(): void
    {
        $secondLocation = DB::table('locations')->insertGetId([
            'room_id' => DB::table('locations')->where('id', $this->location)->value('room_id'),
            'code' => 'B',
            'name' => 'Tủ B',
        ]);
        $data = $this->input();
        $this->actingAs($this->staff)->post('/equipment', $data)->assertRedirect();

        $modified = array_replace($data, [
            'name' => 'Loại mới gửi nhầm biểu mẫu cũ',
            'location_id' => $secondLocation,
            'quantity' => 99,
        ]);

        $this->post('/equipment', $modified)
            ->assertRedirect('/equipment/create')
            ->assertSessionHasErrors('token')
            ->assertSessionMissing('status');

        $this->assertDatabaseHas('equipment_types', [
            'code' => 'TB-'.$data['token'],
            'name' => $data['name'],
        ]);
        $id = DB::table('equipment_types')->where('code', 'TB-'.$data['token'])->value('id');
        $this->assertDatabaseHas('stock_balances', [
            'equipment_type_id' => $id,
            'location_id' => $this->location,
            'quantity' => 7,
        ]);
        $this->assertDatabaseMissing('stock_balances', [
            'equipment_type_id' => $id,
            'location_id' => $secondLocation,
        ]);

        $freshCreate = $this->get('/equipment/create')->assertOk();
        self::assertNotSame($data['token'], $freshCreate->viewData('token'));
    }

    public function test_controlled_failure_at_activity_log_rolls_back_type_balance_and_movement(): void
    {
        $data = $this->input();
        $shouldFail = true;

        DB::connection()->beforeExecuting(function (string $query) use (&$shouldFail) {
            if ($shouldFail && str_contains($query, 'insert into `activity_logs`')) {
                $shouldFail = false;
                throw new \RuntimeException('Simulated activity log insert failure');
            }
        });

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->staff)->post('/equipment', $data);
            self::fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $e) {
            self::assertSame('Simulated activity log insert failure', $e->getMessage());
        }

        $code = 'TB-'.$data['token'];
        $this->assertDatabaseMissing('equipment_types', ['code' => $code]);
        self::assertSame(0, DB::table('stock_balances')->where('location_id', $this->location)->count());
        self::assertSame(0, DB::table('stock_movements')->where('idempotency_key', 'opening-'.$code)->count());
    }

    public function test_detail_page_sums_multi_cabinet_stock_and_shows_location_in_opening_history(): void
    {
        $roomId = (int) DB::table('locations')->where('id', $this->location)->value('room_id');
        $locationB = DB::table('locations')->insertGetId([
            'room_id' => $roomId,
            'code' => 'B-SUM',
            'name' => 'Tủ B đối chiếu',
        ]);
        $code = 'TB-'.strtoupper((string) Str::ulid());
        $typeId = DB::table('equipment_types')->insertGetId([
            'code' => $code,
            'name' => 'Micro hai tủ',
            'category' => 'Âm thanh',
            'qr_code' => $code,
        ]);
        $balA = DB::table('stock_balances')->insertGetId([
            'equipment_type_id' => $typeId,
            'location_id' => $this->location,
            'physical_condition' => 'good',
            'use_state' => 'ready',
            'quantity' => 7,
        ]);
        $balB = DB::table('stock_balances')->insertGetId([
            'equipment_type_id' => $typeId,
            'location_id' => $locationB,
            'physical_condition' => 'good',
            'use_state' => 'ready',
            'quantity' => 3,
        ]);
        $now = now('UTC');
        DB::table('stock_movements')->insert([
            ['to_balance_id' => $balA, 'quantity' => 7, 'event_kind' => 'opening', 'actor_id' => $this->staff->id, 'idempotency_key' => 'op-a-'.$code, 'happened_at' => $now],
            ['to_balance_id' => $balB, 'quantity' => 3, 'event_kind' => 'opening', 'actor_id' => $this->staff->id, 'idempotency_key' => 'op-b-'.$code, 'happened_at' => $now],
        ]);
        DB::table('activity_logs')->insert([
            ['actor_id' => $this->staff->id, 'subject_type' => 'stock_balance', 'subject_id' => $balA, 'action' => 'opening', 'happened_at' => $now],
            ['actor_id' => $this->staff->id, 'subject_type' => 'stock_balance', 'subject_id' => $balB, 'action' => 'opening', 'happened_at' => $now],
        ]);

        $this->actingAs($this->staff)
            ->get('/equipment/'.$typeId)
            ->assertOk()
            ->assertSee('Tổng theo loại (2 vị trí)')
            ->assertSee('10')
            ->assertSee('7 chiếc')
            ->assertSee('Tủ thử nghiệm')
            ->assertSee('3 chiếc')
            ->assertSee('Tủ B đối chiếu');
    }

    public function test_index_displays_distinct_type_summary_and_grouped_location_table(): void
    {
        $roomId = (int) DB::table('locations')->where('id', $this->location)->value('room_id');
        $locationB = DB::table('locations')->insertGetId([
            'room_id' => $roomId,
            'code' => 'B-IDX',
            'name' => 'Tủ B',
        ]);
        $micCode = 'TB-'.strtoupper((string) Str::ulid());
        $micId = DB::table('equipment_types')->insertGetId([
            'code' => $micCode,
            'name' => 'Micro tổng hợp',
            'category' => 'Âm thanh',
            'qr_code' => $micCode,
        ]);
        $adapterCode = 'TB-'.strtoupper((string) Str::ulid());
        $adapterId = DB::table('equipment_types')->insertGetId([
            'code' => $adapterCode,
            'name' => 'Đầu chuyển tổng hợp',
            'category' => 'Phụ kiện',
            'qr_code' => $adapterCode,
        ]);
        DB::table('stock_balances')->insert([
            ['equipment_type_id' => $micId, 'location_id' => $this->location, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 7],
            ['equipment_type_id' => $micId, 'location_id' => $locationB, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 3],
            ['equipment_type_id' => $adapterId, 'location_id' => $this->location, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 5],
        ]);

        $response = $this->actingAs($this->staff)
            ->get('/equipment')
            ->assertOk()
            ->assertSee('Tồn thiết bị theo vị trí')
            ->assertSee('Loại thiết bị')
            ->assertSee('Sẵn sàng')
            ->assertSee('Đang mượn')
            ->assertSee('Bảo trì')
            ->assertSee('Micro tổng hợp')
            ->assertSee($micCode)
            ->assertSee('Đầu chuyển tổng hợp')
            ->assertSee('Tủ thử nghiệm')
            ->assertSee('Tủ B')
            ->assertSee('7')
            ->assertSee('3')
            ->assertSee('5');

        self::assertSame([
            'types' => 2,
            'ready' => 15,
            'loaned' => 0,
            'maintenance' => 0,
        ], $response->viewData('summary'));
    }
}
