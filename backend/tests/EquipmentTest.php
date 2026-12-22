<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require_once __DIR__.'/CreatesCategories.php';

class EquipmentTest extends TestCase
{
    use CreatesCategories;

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
        return ['token' => (string) Str::ulid(), 'name' => 'Micro bộ môn', 'category_id' => $this->categoryId('Âm thanh'), 'location_id' => $this->location, 'quantity' => 7];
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
        $this->actingAs($borrower)->get('/equipment')->assertForbidden();
        $this->get('/muon-thiet-bi')->assertOk();
        $this->post('/equipment', $this->input())->assertForbidden();
        $borrower->is_active = false;
        $borrower->save();
        $this->get('/muon-thiet-bi')->assertRedirect('/login');
        $this->post('/login', ['login' => $borrower->login, 'password' => 'mat-khau-chi-danh-cho-test'])->assertSessionHasErrors('login');
    }

    public function test_duplicate_type_name_is_rejected_on_create_and_edit(): void
    {
        $first = $this->input();
        $this->actingAs($this->staff)->post('/equipment', $first)->assertRedirect();
        $this->post('/equipment', $first)->assertRedirect('/equipment');

        $second = array_replace($this->input(), ['name' => '  Micro bộ môn ']);
        $this->post('/equipment', $second)->assertSessionHasErrors(['name' => 'Đã có loại thiết bị cùng tên.']);
        $this->assertDatabaseMissing('equipment_types', ['code' => 'TB-'.$second['token']]);

        $other = array_replace($this->input(), ['name' => 'Loa bộ môn']);
        $this->post('/equipment', $other)->assertRedirect();
        $id = DB::table('equipment_types')->where('code', 'TB-'.$other['token'])->value('id');
        $token = $this->get('/equipment/'.$id.'/edit')->viewData('token');
        $this->patch('/equipment/'.$id, ['token' => $token, 'name' => 'Micro bộ môn'])->assertSessionHasErrors(['name' => 'Đã có loại thiết bị cùng tên.']);
        $this->patch('/equipment/'.$id, ['token' => $token, 'name' => 'Loa bộ môn', 'category_id' => $this->categoryId('Âm thanh')])->assertRedirect('/equipment/'.$id);
        self::assertSame(1, DB::table('equipment_types')->where('name', 'Micro bộ môn')->count());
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
            'category_id' => $this->categoryId('Âm thanh'),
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
            'category_id' => $this->categoryId('Âm thanh'),
            'qr_code' => $micCode,
        ]);
        $adapterCode = 'TB-'.strtoupper((string) Str::ulid());
        $adapterId = DB::table('equipment_types')->insertGetId([
            'code' => $adapterCode,
            'name' => 'Đầu chuyển tổng hợp',
            'category_id' => $this->categoryId('Phụ kiện'),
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
        $response->assertSee('rowspan="2"', false);
        self::assertSame(1, substr_count($response->getContent(), '>Micro tổng hợp</a>'));
    }

    public function test_login_page_layout_error_display_and_intended_redirect(): void
    {
        $guestResponse = $this->get('/login')->assertOk();
        $guestHtml = $guestResponse->getContent();
        $guestResponse
            ->assertSee('Đăng nhập | Quản Lý Thiết Bị')
            ->assertSee('Quản Lý Thiết Bị')
            ->assertSee('class="brand-icon"', false)
            ->assertSee('class="login-backdrop login-backdrop-solo"', false)
            ->assertSee('Đăng nhập')
            ->assertSee('class="login-solo"', false)
            ->assertDontSee('Dành cho sinh viên, giảng viên và nhân viên phòng thực hành.')
            ->assertDontSee('Hệ thống quản lý mượn trả, tồn kho và kiểm kê thiết bị phòng thực hành.')
            ->assertSee(route('register'), false)
            ->assertSee('data-password-toggle', false)
            ->assertSee('/login.js', false)
            ->assertDontSee('LabDevice Hub')
            ->assertDontSee('<header>', false)
            ->assertDontSee('<aside', false);
        self::assertStringContainsString('class="login-page"', $guestHtml);

        $this->from('/login')
            ->post('/login', ['login' => '', 'password' => ''])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['login', 'password']);

        $emptyHtml = $this->from('/login')
            ->followingRedirects()
            ->post('/login', ['login' => '', 'password' => ''])
            ->assertOk()
            ->assertSee('Vui lòng nhập tên đăng nhập.')
            ->assertSee('Vui lòng nhập mật khẩu.')
            ->getContent();
        self::assertSame(0, substr_count($emptyHtml, 'errors login-alert'));

        $wrongHtml = $this->from('/login')
            ->followingRedirects()
            ->post('/login', ['login' => $this->staff->login, 'password' => 'sai-mat-khau-khong-hien-lai'])
            ->assertOk()
            ->assertSee($this->staff->login)
            ->assertDontSee('sai-mat-khau-khong-hien-lai')
            ->getContent();
        self::assertSame(1, substr_count($wrongHtml, 'Tên đăng nhập hoặc mật khẩu chưa đúng, hoặc tài khoản đã bị khóa.'));
        self::assertSame(0, substr_count($wrongHtml, 'id="login-error"'));

        $locked = $this->user('staff');
        $this->actingAs($locked);
        $locked->is_active = false;
        $locked->save();
        $lockedHtml = $this->followingRedirects()->get('/equipment')->assertOk()->getContent();
        self::assertSame(1, substr_count($lockedHtml, 'Tài khoản đã bị khóa.'));
        self::assertSame(1, substr_count($lockedHtml, 'errors login-alert'));
        self::assertSame(0, substr_count($lockedHtml, 'id="login-error"'));

        $this->get('/inventory-sessions')->assertRedirect('/login');
        $this->post('/login', ['login' => $this->staff->login, 'password' => 'mat-khau-chi-danh-cho-test'])
            ->assertRedirect('/inventory-sessions');
        $this->get('/inventory-sessions')
            ->assertOk()
            ->assertSee('| Quản Lý Thiết Bị')
            ->assertSee('<aside id="app-sidebar"', false)
            ->assertSee('class="brand-icon"', false)
            ->assertSee('data-menu-toggle', false)
            ->assertSee('/nav.js', false)
            ->assertSee('Đăng xuất')
            ->assertDontSee('LabDevice Hub');
        $this->post('/logout')->assertRedirect('/login');
        $this->get('/inventory-sessions')->assertRedirect('/login');

        $this->flushSession();
        $borrower = $this->user('borrower');
        $this->post('/login', ['login' => $borrower->login, 'password' => 'mat-khau-chi-danh-cho-test'])
            ->assertRedirect('/muon-thiet-bi');
        $this->get('/muon-thiet-bi')
            ->assertOk()
            ->assertSee('| Quản Lý Thiết Bị')
            ->assertSee('Phiếu của tôi')
            ->assertDontSee('<aside id="app-sidebar"', false)
            ->assertDontSee('LabDevice Hub');
        $this->get('/equipment')->assertForbidden();
        $this->post('/equipment', $this->input())->assertForbidden();
        $this->post('/logout')->assertRedirect('/login');

        $this->get('/inventory-sessions')->assertRedirect('/login');
        $this->post('/login', ['login' => $borrower->login, 'password' => 'mat-khau-chi-danh-cho-test'])
            ->assertRedirect('/muon-thiet-bi');
    }

    public function test_resubmitting_create_form_after_receipt_or_transfer_and_zero_opening_is_idempotent(): void
    {
        $this->actingAs($this->staff);

        $data = $this->input();
        $this->post('/equipment', $data)->assertRedirect();
        $typeId = (int) DB::table('equipment_types')->where('code', 'TB-'.$data['token'])->value('id');

        $this->post('/equipment/'.$typeId.'/receipts', [
            'token' => (string) Str::ulid(),
            'location_id' => $this->location,
            'quantity' => 3,
        ])->assertRedirect('/equipment/'.$typeId);

        $this->post('/equipment', $data)
            ->assertRedirect('/equipment')
            ->assertSessionHas('status', 'Yêu cầu này đã được ghi trước đó.');
        self::assertSame(1, DB::table('equipment_types')->where('code', 'TB-'.$data['token'])->count());
        self::assertSame(10, (int) DB::table('stock_balances')->where('equipment_type_id', $typeId)->where('location_id', $this->location)->value('quantity'));

        $this->post('/equipment', array_replace($data, ['quantity' => 10]))
            ->assertRedirect('/equipment/create')
            ->assertSessionHasErrors('token')
            ->assertSessionMissing('status');

        $zeroData = array_replace($this->input(), ['name' => 'Micro dự phòng', 'quantity' => 0]);
        $this->post('/equipment', $zeroData)->assertRedirect();
        $zeroId = (int) DB::table('equipment_types')->where('code', 'TB-'.$zeroData['token'])->value('id');

        $this->post('/equipment/'.$zeroId.'/receipts', [
            'token' => (string) Str::ulid(),
            'location_id' => $this->location,
            'quantity' => 4,
        ])->assertRedirect('/equipment/'.$zeroId);

        $this->post('/equipment', $zeroData)
            ->assertRedirect('/equipment')
            ->assertSessionHas('status', 'Yêu cầu này đã được ghi trước đó.');
        self::assertSame(4, (int) DB::table('stock_balances')->where('equipment_type_id', $zeroId)->where('location_id', $this->location)->value('quantity'));

        $legacyData = array_replace($this->input(), ['name' => 'Micro nhập cũ']);
        $this->post('/equipment', $legacyData)->assertRedirect();
        $legacyId = (int) DB::table('equipment_types')->where('code', 'TB-'.$legacyData['token'])->value('id');
        DB::table('activity_logs')->where('subject_type', 'equipment_type')->where('subject_id', $legacyId)->where('action', 'create')->delete();
        $this->post('/equipment/'.$legacyId.'/receipts', [
            'token' => (string) Str::ulid(),
            'location_id' => $this->location,
            'quantity' => 2,
        ])->assertRedirect('/equipment/'.$legacyId);

        $this->post('/equipment', $legacyData)
            ->assertRedirect('/equipment')
            ->assertSessionHas('status', 'Yêu cầu này đã được ghi trước đó.');
    }

    public function test_detail_edit_modal_prefills_updates_safely_and_keeps_stock(): void
    {
        $this->actingAs($this->staff);
        $data = $this->input();
        $this->post('/equipment', $data)->assertRedirect();
        $id = (int) DB::table('equipment_types')->where('code', 'TB-'.$data['token'])->value('id');

        $detail = $this->get('/equipment/'.$id)->assertOk();
        $detail->assertSee('id="equipment-edit-dialog"', false)
            ->assertSee('data-open-equipment-modal="equipment-edit-dialog"', false)
            ->assertSee('name="edit_mode" value="modal"', false)
            ->assertSee($data['name'])
            ->assertSee('Âm thanh');

        $token = (string) $detail->viewData('editToken');
        $this->patch('/equipment/'.$id, [
            'edit_mode' => 'modal',
            'token' => $token,
            'name' => 'Micro cập nhật qua hộp thoại',
            'category_id' => $this->categoryId('Âm thanh mới'),
            'specification' => 'Thông số cập nhật',
            'quantity' => 999,
        ])->assertRedirect('/equipment/'.$id)->assertSessionHas('status', 'Đã lưu thông tin thiết bị.');

        $this->assertDatabaseHas('equipment_types', [
            'id' => $id,
            'name' => 'Micro cập nhật qua hộp thoại',
            'category_id' => $this->categoryId('Âm thanh mới'),
            'specification' => 'Thông số cập nhật',
        ]);
        $this->assertDatabaseHas('stock_balances', [
            'equipment_type_id' => $id,
            'location_id' => $this->location,
            'quantity' => 7,
        ]);
        $this->get('/equipment/'.$id.'/edit')->assertOk();
    }

    public function test_vietnamese_validation_errors_on_create_and_edit_dialogs_and_fallbacks(): void
    {
        $this->actingAs($this->staff);

        $badCreate = $this->post('/equipment', [
            'create_mode' => 'modal',
            'return_q' => 'tim',
            'return_room' => '9',
            'token' => (string) Str::ulid(),
            'name' => '   ',
            'location_id' => '',
            'quantity' => -2,
        ]);
        $badCreate->assertRedirect('/equipment?q=tim&room=9')
            ->assertSessionHas('_equipment_modal', 'create')
            ->assertSessionHasErrors([
                'name' => 'Nhập tên loại thiết bị.',
                'location_id' => 'Chọn vị trí lưu giữ.',
                'quantity' => 'Nhập số lượng nguyên từ 0 trở lên.',
            ]);

        $tooLongCreate = $this->post('/equipment', [
            'create_mode' => 'modal',
            'return_q' => 'tim',
            'token' => (string) Str::ulid(),
            'name' => str_repeat('a', 256),
            'category_id' => 'abc',
            'specification' => str_repeat('c', 5001),
            'location_id' => $this->location,
            'quantity' => 1,
        ]);
        $tooLongCreate->assertRedirect('/equipment?q=tim')
            ->assertSessionHas('_equipment_modal', 'create')
            ->assertSessionHasErrors([
                'name' => 'Tên loại thiết bị tối đa 255 ký tự.',
                'category_id' => 'Nhóm thiết bị không hợp lệ.',
                'specification' => 'Thông số tối đa 5000 ký tự.',
            ]);

        $this->from('/equipment/create')
            ->post('/equipment', [
                'token' => (string) Str::ulid(),
                'name' => '',
                'location_id' => '',
                'quantity' => -1,
            ])
            ->assertRedirect('/equipment/create')
            ->assertSessionHasErrors([
                'name' => 'Nhập tên loại thiết bị.',
                'location_id' => 'Chọn vị trí lưu giữ.',
                'quantity' => 'Nhập số lượng nguyên từ 0 trở lên.',
            ]);

        $data = $this->input();
        $this->post('/equipment', $data)->assertRedirect();
        $id = (int) DB::table('equipment_types')->where('code', 'TB-'.$data['token'])->value('id');
        $token = (string) $this->get('/equipment/'.$id)->viewData('editToken');

        $badEdit = $this->post('/equipment/'.$id, [
            '_method' => 'PATCH',
            'edit_mode' => 'modal',
            'token' => $token,
            'name' => '',
            'category_id' => 'abc',
            'specification' => 'Giữ thông số',
        ]);
        $badEdit->assertRedirect('/equipment/'.$id)
            ->assertSessionHas('_equipment_modal', 'edit')
            ->assertSessionHasErrors([
                'name' => 'Nhập tên loại thiết bị.',
                'category_id' => 'Nhóm thiết bị không hợp lệ.',
            ]);

        $reopened = $this->get('/equipment/'.$id)->assertOk();
        $reopened->assertSee('data-initial-open="1"', false)
            ->assertSee('Nhập tên loại thiết bị.')
            ->assertSee('Giữ thông số');
    }

    public function test_edit_modal_concurrent_conflict_and_borrower_forbidden(): void
    {
        $this->actingAs($this->staff);
        $data = $this->input();
        $this->post('/equipment', $data)->assertRedirect();
        $id = (int) DB::table('equipment_types')->where('code', 'TB-'.$data['token'])->value('id');

        $tokenWindowA = (string) $this->get('/equipment/'.$id)->viewData('editToken');
        $tokenWindowB = (string) $this->get('/equipment/'.$id)->viewData('editToken');

        $this->patch('/equipment/'.$id, [
            'edit_mode' => 'modal',
            'token' => $tokenWindowB,
            'name' => 'Tên từ cửa sổ B',
            'category_id' => $data['category_id'],
            'specification' => 'Bản mới nhất',
        ])->assertRedirect('/equipment/'.$id)->assertSessionHasNoErrors();

        $conflict = $this->patch('/equipment/'.$id, [
            'edit_mode' => 'modal',
            'token' => $tokenWindowA,
            'name' => 'Tên cũ từ cửa sổ A',
            'category_id' => $data['category_id'],
            'specification' => 'Ghi đè cũ',
        ]);
        $conflict->assertRedirect('/equipment/'.$id)
            ->assertSessionHas('_equipment_modal', 'edit')
            ->assertSessionHasErrors(['token' => 'Thông tin đã thay đổi. Mở lại biểu mẫu để xem bản mới nhất.']);

        $this->get('/equipment/'.$id)
            ->assertOk()
            ->assertSee('data-initial-open="1"', false)
            ->assertSee('Thông tin đã thay đổi. Mở lại biểu mẫu để xem bản mới nhất.')
            ->assertSee('Tải bản mới nhất');

        $this->assertDatabaseHas('equipment_types', [
            'id' => $id,
            'name' => 'Tên từ cửa sổ B',
            'specification' => 'Bản mới nhất',
        ]);

        $borrower = $this->user('borrower');
        $this->actingAs($borrower);
        $this->get('/equipment/'.$id)->assertForbidden();
        $this->get('/equipment/'.$id.'/edit')->assertForbidden();
        $this->patch('/equipment/'.$id, ['edit_mode' => 'modal', 'token' => $tokenWindowB, 'name' => 'Hack'])->assertForbidden();
        $this->patch('/equipment/'.$id, ['token' => $tokenWindowB, 'name' => 'Hack'])->assertForbidden();
    }

    public function test_edit_dialog_keeps_revision_token_after_failed_receipt_and_transfer(): void
    {
        $this->actingAs($this->staff);
        $roomId = (int) DB::table('locations')->where('id', $this->location)->value('room_id');
        $locationB = DB::table('locations')->insertGetId([
            'room_id' => $roomId,
            'code' => 'B-EDIT',
            'name' => 'Tủ B giữ tồn',
        ]);
        $data = $this->input();
        $this->post('/equipment', $data)->assertRedirect();
        $id = (int) DB::table('equipment_types')->where('code', 'TB-'.$data['token'])->value('id');
        $qrCode = 'TB-'.$data['token'];

        $this->post('/equipment/'.$id.'/receipts', [
            'form_kind' => 'receipt',
            'token' => (string) Str::ulid(),
            'location_id' => $locationB,
            'quantity' => 3,
        ])->assertRedirect('/equipment/'.$id);

        $badReceiptToken = (string) Str::ulid();
        $this->from('/equipment/'.$id)->post('/equipment/'.$id.'/receipts', [
            'form_kind' => 'receipt',
            'token' => $badReceiptToken,
            'location_id' => $this->location,
            'quantity' => 0,
        ])->assertRedirect('/equipment/'.$id)->assertSessionHasErrors('quantity');

        $afterReceipt = $this->get('/equipment/'.$id)->assertOk();
        $afterReceipt->assertDontSee('data-initial-open="1"', false);
        $modalTokenAfterReceipt = $this->extractHiddenInput(
            $afterReceipt->getContent(),
            '//dialog[@id="equipment-edit-dialog"]//form//input[@type="hidden" and @name="token"]'
        );

        $this->patch('/equipment/'.$id, [
            'edit_mode' => 'modal',
            'token' => $modalTokenAfterReceipt,
            'name' => 'Micro đổi tên sau lỗi nhập kho',
            'category_id' => $this->categoryId('Âm thanh'),
            'specification' => 'Giữ nguyên',
        ])->assertRedirect('/equipment/'.$id)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Đã lưu thông tin thiết bị.');

        self::assertSame(64, strlen($modalTokenAfterReceipt));
        self::assertSame((string) $afterReceipt->viewData('editToken'), $modalTokenAfterReceipt);
        $this->assertDatabaseHas('equipment_types', [
            'id' => $id,
            'name' => 'Micro đổi tên sau lỗi nhập kho',
            'qr_code' => $qrCode,
        ]);
        $this->assertDatabaseHas('stock_balances', [
            'equipment_type_id' => $id,
            'location_id' => $this->location,
            'quantity' => 7,
        ]);
        $this->assertDatabaseHas('stock_balances', [
            'equipment_type_id' => $id,
            'location_id' => $locationB,
            'quantity' => 3,
        ]);

        $badTransferToken = (string) Str::ulid();
        $this->from('/equipment/'.$id)->post('/equipment/'.$id.'/transfers', [
            'form_kind' => 'transfer',
            'token' => $badTransferToken,
            'from_location_id' => $this->location,
            'to_location_id' => $this->location,
            'quantity' => 1,
        ])->assertRedirect('/equipment/'.$id)->assertSessionHasErrors('to_location_id');

        $afterTransfer = $this->get('/equipment/'.$id)->assertOk();
        $afterTransfer->assertDontSee('data-initial-open="1"', false);
        $modalTokenAfterTransfer = $this->extractHiddenInput(
            $afterTransfer->getContent(),
            '//dialog[@id="equipment-edit-dialog"]//form//input[@type="hidden" and @name="token"]'
        );
        self::assertSame(64, strlen($modalTokenAfterTransfer));
        self::assertSame((string) $afterTransfer->viewData('editToken'), $modalTokenAfterTransfer);

        $this->patch('/equipment/'.$id, [
            'edit_mode' => 'modal',
            'token' => $modalTokenAfterTransfer,
            'name' => 'Micro đổi tên sau lỗi chuyển tủ',
            'category_id' => $this->categoryId('Âm thanh'),
            'specification' => 'Giữ nguyên',
        ])->assertRedirect('/equipment/'.$id)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Đã lưu thông tin thiết bị.');

        $this->assertDatabaseHas('equipment_types', [
            'id' => $id,
            'name' => 'Micro đổi tên sau lỗi chuyển tủ',
            'qr_code' => $qrCode,
        ]);
        $this->assertDatabaseHas('stock_balances', [
            'equipment_type_id' => $id,
            'location_id' => $this->location,
            'quantity' => 7,
        ]);
        $this->assertDatabaseHas('stock_balances', [
            'equipment_type_id' => $id,
            'location_id' => $locationB,
            'quantity' => 3,
        ]);

        $this->from('/equipment/'.$id.'/edit')->post('/equipment/'.$id.'/receipts', [
            'form_kind' => 'receipt',
            'token' => (string) Str::ulid(),
            'location_id' => $this->location,
            'quantity' => 0,
        ])->assertRedirect('/equipment/'.$id.'/edit')->assertSessionHasErrors('quantity');

        $directEdit = $this->get('/equipment/'.$id.'/edit')->assertOk();
        $directToken = $this->extractHiddenInput(
            $directEdit->getContent(),
            '//form[@method="post"]//input[@type="hidden" and @name="token"]'
        );
        self::assertSame(64, strlen($directToken));
        self::assertSame((string) $directEdit->viewData('token'), $directToken);

        $this->patch('/equipment/'.$id, [
            'token' => $directToken,
            'name' => 'Micro đổi tên trang sửa trực tiếp',
            'category_id' => $this->categoryId('Âm thanh'),
            'specification' => 'Giữ nguyên',
        ])->assertRedirect('/equipment/'.$id)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Đã lưu thông tin thiết bị.');

        $this->assertDatabaseHas('equipment_types', [
            'id' => $id,
            'name' => 'Micro đổi tên trang sửa trực tiếp',
            'qr_code' => $qrCode,
        ]);

        $replayReceiptToken = (string) Str::ulid();
        $this->post('/equipment/'.$id.'/receipts', [
            'form_kind' => 'receipt',
            'token' => $replayReceiptToken,
            'location_id' => $this->location,
            'quantity' => 1,
        ])->assertRedirect('/equipment/'.$id);

        $this->from('/equipment/'.$id)->post('/equipment/'.$id.'/receipts', [
            'form_kind' => 'receipt',
            'token' => $replayReceiptToken,
            'location_id' => $this->location,
            'quantity' => 2,
        ])->assertRedirect('/equipment/'.$id)->assertSessionHasErrors('token');

        $afterMismatch = $this->get('/equipment/'.$id)->assertOk();
        $afterMismatch->assertDontSee('data-initial-open="1"', false)
            ->assertDontSee('class="equipment-modal-conflict"', false);
        $modalTokenAfterMismatch = $this->extractHiddenInput(
            $afterMismatch->getContent(),
            '//dialog[@id="equipment-edit-dialog"]//form//input[@type="hidden" and @name="token"]'
        );
        self::assertSame((string) $afterMismatch->viewData('editToken'), $modalTokenAfterMismatch);

        $this->patch('/equipment/'.$id, [
            'edit_mode' => 'modal',
            'token' => $modalTokenAfterMismatch,
            'name' => 'Micro đổi tên sau trùng mã kho',
            'category_id' => $this->categoryId('Âm thanh'),
            'specification' => 'Giữ nguyên',
        ])->assertRedirect('/equipment/'.$id)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Đã lưu thông tin thiết bị.');

        $this->assertDatabaseHas('stock_balances', [
            'equipment_type_id' => $id,
            'location_id' => $this->location,
            'quantity' => 8,
        ]);
        $this->assertDatabaseHas('stock_balances', [
            'equipment_type_id' => $id,
            'location_id' => $locationB,
            'quantity' => 3,
        ]);
    }

    public function test_edit_validation_retry_preserves_original_token_and_detects_concurrent_update(): void
    {
        $this->actingAs($this->staff);
        $data = $this->input();
        $this->post('/equipment', $data)->assertRedirect();
        $id = (int) DB::table('equipment_types')->where('code', 'TB-'.$data['token'])->value('id');

        $windowADetail = $this->get('/equipment/'.$id)->assertOk();
        $tokenA = $this->extractHiddenInput(
            $windowADetail->getContent(),
            '//dialog[@id="equipment-edit-dialog"]//form//input[@type="hidden" and @name="token"]'
        );
        self::assertSame(64, strlen($tokenA));

        $this->post('/equipment/'.$id, [
            '_method' => 'PATCH',
            'edit_mode' => 'modal',
            'token' => $tokenA,
            'name' => '',
            'category_id' => $this->categoryId('Âm thanh'),
            'specification' => 'Nháp từ cửa sổ A',
        ])->assertRedirect('/equipment/'.$id)
            ->assertSessionHas('_equipment_modal', 'edit')
            ->assertSessionHasErrors(['name' => 'Nhập tên loại thiết bị.']);

        $tokenB = (string) $this->get('/equipment/'.$id)->viewData('editToken');
        $this->patch('/equipment/'.$id, [
            'edit_mode' => 'modal',
            'token' => $tokenB,
            'name' => 'Bản mới từ cửa sổ B',
            'category_id' => $this->categoryId('Âm thanh B'),
            'specification' => 'Thông số B',
        ])->assertRedirect('/equipment/'.$id)->assertSessionHasNoErrors();

        $this->patch('/equipment/'.$id, [
            'edit_mode' => 'modal',
            'token' => $tokenA,
            'name' => '',
            'category_id' => $this->categoryId('Âm thanh'),
            'specification' => 'Nháp từ cửa sổ A',
        ])->assertRedirect('/equipment/'.$id)
            ->assertSessionHas('_equipment_modal', 'edit')
            ->assertSessionHasErrors(['name' => 'Nhập tên loại thiết bị.']);

        $reopenedA = $this->get('/equipment/'.$id)->assertOk();
        $reopenedA->assertSee('data-initial-open="1"', false)
            ->assertSee('Nhập tên loại thiết bị.')
            ->assertSee('Nháp từ cửa sổ A');
        $retainedTokenA = $this->extractHiddenInput(
            $reopenedA->getContent(),
            '//dialog[@id="equipment-edit-dialog"]//form//input[@type="hidden" and @name="token"]'
        );
        self::assertSame($tokenA, $retainedTokenA);
        self::assertNotSame((string) $reopenedA->viewData('editToken'), $retainedTokenA);

        $this->patch('/equipment/'.$id, [
            'edit_mode' => 'modal',
            'token' => $retainedTokenA,
            'name' => 'Tên sửa lại của A',
            'category_id' => $this->categoryId('Âm thanh'),
            'specification' => 'Nháp từ cửa sổ A',
        ])->assertRedirect('/equipment/'.$id)
            ->assertSessionHas('_equipment_modal', 'edit')
            ->assertSessionHasErrors(['token' => 'Thông tin đã thay đổi. Mở lại biểu mẫu để xem bản mới nhất.']);

        $this->assertDatabaseHas('equipment_types', [
            'id' => $id,
            'name' => 'Bản mới từ cửa sổ B',
            'category_id' => $this->categoryId('Âm thanh B'),
            'specification' => 'Thông số B',
        ]);

        $directLoadA = $this->get('/equipment/'.$id.'/edit')->assertOk();
        $directTokenA = $this->extractHiddenInput(
            $directLoadA->getContent(),
            '//form[@method="post"]//input[@type="hidden" and @name="token"]'
        );

        $directTokenB = (string) $this->get('/equipment/'.$id.'/edit')->viewData('token');
        $this->patch('/equipment/'.$id, [
            'token' => $directTokenB,
            'name' => 'Bản mới B trước trực tiếp',
            'category_id' => $this->categoryId('Âm thanh B2'),
            'specification' => 'Thông số B2',
        ])->assertRedirect('/equipment/'.$id)->assertSessionHasNoErrors();

        $this->from('/equipment/'.$id.'/edit')->patch('/equipment/'.$id, [
            'token' => $directTokenA,
            'name' => '',
            'category_id' => $this->categoryId('Âm thanh'),
            'specification' => 'Nháp trực tiếp A',
        ])->assertRedirect('/equipment/'.$id.'/edit')
            ->assertSessionHasErrors(['name' => 'Nhập tên loại thiết bị.']);

        $directRetryView = $this->get('/equipment/'.$id.'/edit')->assertOk();
        $directRetryView->assertSee('Nháp trực tiếp A');
        $retainedDirectTokenA = $this->extractHiddenInput(
            $directRetryView->getContent(),
            '//form[@method="post"]//input[@type="hidden" and @name="token"]'
        );
        self::assertSame($directTokenA, $retainedDirectTokenA);

        $this->from('/equipment/'.$id.'/edit')->patch('/equipment/'.$id, [
            'token' => $retainedDirectTokenA,
            'name' => 'Tên trực tiếp của A',
            'category_id' => $this->categoryId('Âm thanh'),
            'specification' => 'Nháp trực tiếp A',
        ])->assertRedirect('/equipment/'.$id.'/edit')
            ->assertSessionHasErrors(['token' => 'Thông tin đã thay đổi. Mở lại biểu mẫu để xem bản mới nhất.']);

        $this->assertDatabaseHas('equipment_types', [
            'id' => $id,
            'name' => 'Bản mới B trước trực tiếp',
            'category_id' => $this->categoryId('Âm thanh B2'),
            'specification' => 'Thông số B2',
        ]);
    }

    private function extractHiddenInput(string $html, string $xpathQuery): string
    {
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query($xpathQuery);
        self::assertNotFalse($nodes);
        self::assertSame(1, $nodes->length);
        $node = $nodes->item(0);
        self::assertInstanceOf(\DOMElement::class, $node);
        return $node->getAttribute('value');
    }

    public function test_qr_matrix_has_finder_patterns_version_by_length_and_rejects_oversize(): void
    {
        $small = \App\Support\QrCodeSvg::matrix('TB-L001');
        self::assertCount(21, $small);
        foreach ([[0, 0], [0, 14], [14, 0]] as [$row, $col]) {
            self::assertSame([true, true, true, true, true, true, true], array_slice($small[$row], $col, 7));
            self::assertSame([true, false, true, true, true, false, true], array_slice($small[$row + 2], $col, 7));
        }
        self::assertTrue($small[13][8]);
        self::assertCount(25, \App\Support\QrCodeSvg::matrix(str_repeat('A', 15)));
        self::assertCount(41, \App\Support\QrCodeSvg::matrix(str_repeat('A', 106)));
        $svg = \App\Support\QrCodeSvg::render('TB-L001', 120, 'Tem TB-L001');
        self::assertStringStartsWith('<svg', $svg);
        self::assertStringContainsString('viewBox="0 0 29 29"', $svg);
        self::assertStringContainsString('aria-label="Tem TB-L001"', $svg);
        self::assertNull(\App\Support\QrCodeSvg::render(str_repeat('A', 107)));
        self::assertNull(\App\Support\QrCodeSvg::render(''));
    }

    public function test_staff_prints_qr_labels_by_type_room_or_search_and_borrower_is_forbidden(): void
    {
        $roomId = DB::table('locations')->where('id', $this->location)->value('room_id');
        $otherRoom = DB::table('rooms')->insertGetId(['code' => (string) Str::ulid(), 'name' => 'Phòng khác']);
        $otherLocation = DB::table('locations')->insertGetId(['room_id' => $otherRoom, 'code' => 'K', 'name' => 'Tủ khác']);
        $make = function (string $name, int $locationId, bool $active = true) {
            $code = 'TB-'.strtoupper((string) Str::ulid());
            $id = DB::table('equipment_types')->insertGetId(['code' => $code, 'name' => $name, 'qr_code' => $code, 'is_active' => $active]);
            DB::table('stock_balances')->insert(['equipment_type_id' => $id, 'location_id' => $locationId, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 3]);
            return [$id, $code];
        };
        [$micId, $micCode] = $make('Micro tem QR', $this->location);
        [$cableId, $cableCode] = $make('Cáp tem QR', $otherLocation);
        [$retiredId, $retiredCode] = $make('Loại ngừng tem QR', $this->location, false);

        $this->actingAs($this->staff)
            ->get('/equipment/'.$micId)
            ->assertOk()
            ->assertSee('class="qr-svg"', false)
            ->assertDontSee('Áp dụng cho hàng tốt, sẵn sàng.')
            ->assertDontSee('·')
            ->assertSee('/equipment/qr-print?equipment_type_id='.$micId, false);
        $this->get('/equipment?room='.$roomId)
            ->assertOk()
            ->assertSee('/equipment/qr-print?room='.$roomId, false);

        $this->get('/equipment/qr-print?equipment_type_id='.$micId.'&copies=3')
            ->assertOk()
            ->assertSee('In tem ngay')
            ->assertSee('<strong>3</strong> tem', false)
            ->assertDontSee('·')
            ->assertSee('Phòng thử nghiệm / Tủ thử nghiệm')
            ->assertViewHas('labels', fn ($labels) => count($labels) === 3 && $labels[0]['code'] === $micCode && str_starts_with($labels[0]['svg'], '<svg'));
        $this->get('/equipment/qr-print?room='.$roomId)
            ->assertOk()
            ->assertSee($micCode)
            ->assertDontSee($cableCode)
            ->assertDontSee($retiredCode);
        $this->get('/equipment/qr-print?q='.urlencode('Cáp tem'))
            ->assertOk()
            ->assertSee($cableCode)
            ->assertDontSee($micCode);
        $this->get('/equipment/qr-print?equipment_type_id=999999999')->assertNotFound();
        $this->get('/equipment/qr-print?copies=25')->assertSessionHasErrors('copies');

        $this->actingAs($this->user('borrower'))->get('/equipment/qr-print?equipment_type_id='.$micId)->assertForbidden();
    }

    public function test_pagination_and_error_pages_are_vietnamese(): void
    {
        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(range(1, 15), 40, 15, 2, ['path' => '/borrowing']);
        $html = (string) $paginator->links();
        self::assertStringContainsString('‹ Trước', $html);
        self::assertStringContainsString('Sau ›', $html);
        self::assertStringContainsString('aria-current="page"', $html);
        self::assertStringNotContainsString('Previous', $html);
        self::assertStringNotContainsString('Next', $html);
        self::assertStringNotContainsString('Showing', $html);
        self::assertStringNotContainsString('w-5 h-5', $html);

        $borrower = $this->user('borrower');
        $this->actingAs($borrower)->get('/equipment')
            ->assertForbidden()
            ->assertSee('Không có quyền truy cập')
            ->assertSee('Quay lại trang chính')
            ->assertDontSee('Forbidden');

        $page = view('errors.429')->render();
        self::assertStringContainsString('Thao tác quá nhanh', $page);
        self::assertStringContainsString('Quay lại trang chính', $page);
    }

    public function test_equipment_and_portal_lists_are_paginated_with_filters_and_inventory_has_print_header(): void
    {
        $tag = 'PT'.strtoupper(substr((string) Str::ulid(), -8));
        foreach (range(1, 25) as $n) {
            $code = 'TB-'.$tag.sprintf('%02d', $n);
            $typeId = DB::table('equipment_types')->insertGetId(['code' => $code, 'name' => 'Thiết bị '.$tag.' '.sprintf('%02d', $n), 'category_id' => $this->categoryId($tag), 'qr_code' => $code]);
            DB::table('stock_balances')->insert(['equipment_type_id' => $typeId, 'location_id' => $this->location, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 2]);
        }

        $first = $this->actingAs($this->staff)->get('/equipment?q='.$tag)->assertOk();
        self::assertCount(20, $first->viewData('rows')->items());
        self::assertSame(['types' => 25, 'ready' => 50, 'loaned' => 0, 'maintenance' => 0], $first->viewData('summary'));
        $first->assertSee('Hiển thị 1–20 trong 25 loại thiết bị')->assertSee('q='.$tag.'&amp;page=2', false)->assertSee('>Lọc</button>', false);
        $second = $this->get('/equipment?q='.$tag.'&page=2')->assertOk();
        self::assertCount(5, $second->viewData('rows')->items());

        $borrower = $this->user('borrower');
        $portal = $this->actingAs($borrower)->get('/muon-thiet-bi?category='.$this->categoryId($tag))->assertOk();
        self::assertCount(18, $portal->viewData('equipmentTypes')->items());
        $portal->assertSee('category='.$this->categoryId($tag).'&amp;page=2', false);
        $portalNext = $this->get('/muon-thiet-bi?category='.$this->categoryId($tag).'&page=2')->assertOk();
        self::assertCount(7, $portalNext->viewData('equipmentTypes')->items());
        $portalNext->assertSee('Hiển thị 19–25 trong 25 thiết bị');

        $sessionId = DB::table('inventory_sessions')->insertGetId(['location_id' => $this->location, 'created_by' => $this->staff->id, 'started_at' => now('UTC'), 'status' => 'draft']);
        $this->actingAs($this->staff)->get('/inventory-sessions/'.$sessionId)
            ->assertOk()
            ->assertSee('BIÊN BẢN KIỂM KÊ THIẾT BỊ')
            ->assertSee('Đợt #'.$sessionId);
    }

    public function test_detail_pages_put_back_button_in_heading_actions(): void
    {
        $code = 'TB-'.strtoupper((string) Str::ulid());
        $typeId = DB::table('equipment_types')->insertGetId(['code' => $code, 'name' => 'Thiết bị quay lại', 'qr_code' => $code]);
        $this->actingAs($this->staff)->get('/equipment/'.$typeId)->assertOk()
            ->assertSee('<div class="heading-actions">
        <a class="button" href="/equipment">Quay lại</a>', false)
            ->assertDontSee('<p><a href="/equipment">Danh sách thiết bị</a></p>', false);

        $sessionId = DB::table('inventory_sessions')->insertGetId(['location_id' => $this->location, 'created_by' => $this->staff->id, 'started_at' => now('UTC'), 'status' => 'draft']);
        $this->get('/inventory-sessions/'.$sessionId)->assertOk()
            ->assertSee('<a class="button" href="/inventory-sessions">Quay lại</a>', false)
            ->assertSee('<div class="heading-title">', false)
            ->assertSee('class="summary-strip" style="--kpi-cols: 4"', false);
        $this->get('/inventory-sessions')->assertOk()->assertSee('<div class="stock-actions-grid">', false);
    }

    public function test_portal_last_page_keeps_three_column_grid(): void
    {
        $tag = 'LG'.strtoupper(substr((string) Str::ulid(), -8));
        foreach (range(1, 19) as $n) {
            $code = 'TB-'.$tag.sprintf('%02d', $n);
            $typeId = DB::table('equipment_types')->insertGetId(['code' => $code, 'name' => 'Thiết bị '.$tag.' '.sprintf('%02d', $n), 'category_id' => $this->categoryId($tag), 'qr_code' => $code]);
            DB::table('stock_balances')->insert(['equipment_type_id' => $typeId, 'location_id' => $this->location, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 1]);
        }
        $page = $this->actingAs($this->user('borrower'))->get('/muon-thiet-bi?category='.$this->categoryId($tag).'&page=2')->assertOk();
        self::assertCount(1, $page->viewData('equipmentTypes')->items());
        $page->assertSee('bp-equip-grid is-three-up', false);
    }
}
