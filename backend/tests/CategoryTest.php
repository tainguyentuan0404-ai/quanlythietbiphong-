<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

require_once __DIR__.'/CreatesCategories.php';

class CategoryTest extends TestCase
{
    use CreatesCategories;

    private User $staff;
    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->staff = $this->user('staff');
        $roomId = DB::table('rooms')->insertGetId(['code' => (string) Str::ulid(), 'name' => 'Phòng thử']);
        $this->locationId = DB::table('locations')->insertGetId(['room_id' => $roomId, 'code' => 'A', 'name' => 'Tủ thử']);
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

    private function type(string $name, ?int $categoryId): int
    {
        $code = 'TB-'.Str::ulid();
        $id = DB::table('equipment_types')->insertGetId(['code' => $code, 'name' => $name, 'category_id' => $categoryId, 'qr_code' => $code]);
        DB::table('stock_balances')->insert(['equipment_type_id' => $id, 'location_id' => $this->locationId, 'physical_condition' => 'good', 'use_state' => 'ready', 'quantity' => 3]);

        return $id;
    }

    public function test_borrower_cannot_open_or_change_categories(): void
    {
        $id = $this->categoryId('Nhóm khóa');
        $this->actingAs($this->user('borrower'));
        $this->get('/categories')->assertForbidden();
        $this->post('/categories', ['name' => 'Nhóm lạ'])->assertForbidden();
        $this->post("/categories/{$id}/rename", ['name' => 'Nhóm lạ'])->assertForbidden();
        $this->post("/categories/{$id}/toggle")->assertForbidden();
        $this->post("/categories/{$id}/merge", ['target_id' => $id])->assertForbidden();
        self::assertSame('Nhóm khóa', DB::table('equipment_categories')->where('id', $id)->value('name'));
    }

    public function test_duplicate_name_is_refused_ignoring_case_but_accents_differ(): void
    {
        $this->actingAs($this->staff);
        $this->post('/categories', ['name' => 'Bàn thử'])->assertSessionHasNoErrors();
        $this->post('/categories', ['name' => 'BÀN THỬ'])->assertSessionHasErrors(['name' => 'Đã có nhóm cùng tên.']);
        $this->post('/categories', ['name' => 'Bán thử'])->assertSessionHasNoErrors();
        $this->post('/categories', ['name' => ''])->assertSessionHasErrors(['name' => 'Nhập tên nhóm.']);
        $this->post('/categories', ['name' => str_repeat('a', 121)])->assertSessionHasErrors(['name' => 'Tên nhóm tối đa 120 ký tự.']);

        $id = $this->categoryId('Bàn thử');
        $this->post("/categories/{$id}/rename", ['name' => 'bán THỬ'])->assertSessionHasErrors('name');
        $this->post("/categories/{$id}/rename", ['name' => 'bàn thử'])->assertSessionHasNoErrors();
        self::assertSame('bàn thử', DB::table('equipment_categories')->where('id', $id)->value('name'));
    }

    public function test_rename_shows_on_detail_list_and_borrower_portal(): void
    {
        $id = $this->categoryId('Nhóm cũ');
        $typeId = $this->type('Máy đổi nhóm', $id);
        $this->actingAs($this->staff)->post("/categories/{$id}/rename", ['name' => 'Nhóm mới tên'])->assertSessionHasNoErrors();

        $this->get('/categories')->assertOk()->assertSee('Nhóm mới tên')->assertDontSee('Nhóm cũ');
        $this->get('/equipment/'.$typeId)->assertOk()->assertSee('Nhóm: Nhóm mới tên');
        $this->get('/equipment?q='.rawurlencode('Máy đổi nhóm'))->assertOk()->assertSee('Nhóm mới tên');
        $this->actingAs($this->user('borrower'))->get('/muon-thiet-bi')->assertOk()->assertSee('Nhóm mới tên');
        $this->get('/muon-thiet-bi/thiet-bi/'.$typeId)->assertOk()->assertSee('Nhóm mới tên');
    }

    public function test_merge_moves_all_equipment_and_deletes_source(): void
    {
        $source = $this->categoryId('Âm thanh nguồn');
        $target = $this->categoryId('Âm thanh đích');
        $closed = $this->categoryId('Âm thanh đóng', false);
        $first = $this->type('Loa một', $source);
        $second = $this->type('Loa hai', $source);
        $kept = $this->type('Loa ba', $target);

        $this->actingAs($this->staff);
        $this->post("/categories/{$source}/merge", ['target_id' => $source])->assertSessionHasErrors('target_id');
        $this->post("/categories/{$source}/merge", ['target_id' => $closed])->assertSessionHasErrors('target_id');
        $this->post("/categories/{$source}/merge", [])->assertSessionHasErrors('target_id');
        self::assertSame(2, DB::table('equipment_types')->where('category_id', $source)->count());

        $this->post("/categories/{$source}/merge", ['target_id' => $target])->assertRedirect('/categories')->assertSessionHasNoErrors();
        self::assertSame(3, DB::table('equipment_types')->whereIn('id', [$first, $second, $kept])->where('category_id', $target)->count());
        $this->assertDatabaseMissing('equipment_categories', ['id' => $source]);
        $log = DB::table('activity_logs')->where('subject_type', 'equipment_category')->where('subject_id', $target)->where('action', 'merge')->first();
        self::assertNotNull($log);
        $details = json_decode($log->details_json, true);
        self::assertSame('Âm thanh nguồn', $details['source']);
        self::assertSame(2, $details['moved']);
        $this->post("/categories/{$source}/merge", ['target_id' => $target])->assertNotFound();
    }

    public function test_inactive_category_is_not_offered_but_existing_equipment_keeps_it(): void
    {
        $id = $this->categoryId('Nhóm sắp tắt');
        $typeId = $this->type('Máy giữ nhóm', $id);
        $this->actingAs($this->staff)->post("/categories/{$id}/toggle")->assertSessionHasNoErrors();

        $this->get('/equipment/create')->assertOk()->assertSee('Chưa phân nhóm')->assertDontSee('Nhóm sắp tắt');
        $data = ['token' => (string) Str::ulid(), 'name' => 'Máy thêm mới', 'category_id' => $id, 'location_id' => $this->locationId, 'quantity' => 1];
        $this->post('/equipment', $data)->assertSessionHasErrors(['category_id' => 'Nhóm thiết bị đã ngừng sử dụng hoặc không tồn tại.']);
        $this->assertDatabaseMissing('equipment_types', ['name' => 'Máy thêm mới']);

        $edit = $this->get("/equipment/{$typeId}/edit")->assertOk()->assertSee('<option value="'.$id.'" selected', false);
        $this->patch('/equipment/'.$typeId, ['token' => $edit->viewData('token'), 'name' => 'Máy giữ nhóm mới', 'category_id' => $id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('equipment_types', ['id' => $typeId, 'name' => 'Máy giữ nhóm mới', 'category_id' => $id]);

        $other = $this->type('Máy nhóm khác', null);
        $token = $this->get("/equipment/{$other}/edit")->viewData('token');
        $this->patch('/equipment/'.$other, ['token' => $token, 'name' => 'Máy nhóm khác', 'category_id' => $id])->assertSessionHasErrors('category_id');

        $this->actingAs($this->user('borrower'))->get('/muon-thiet-bi')->assertOk()->assertDontSee('Nhóm sắp tắt');
        $this->actingAs($this->staff)->post("/categories/{$id}/toggle")->assertSessionHasNoErrors();
        $this->get('/equipment/create')->assertSee('Nhóm sắp tắt');
    }

    public function test_portal_offers_only_active_categories_with_active_equipment(): void
    {
        $used = $this->categoryId('Nhóm có đồ');
        $this->categoryId('Nhóm trống');
        $this->type('Máy có nhóm', $used);

        $this->actingAs($this->user('borrower'))->get('/muon-thiet-bi')->assertOk()
            ->assertSee('Nhóm có đồ')
            ->assertDontSee('Nhóm trống');
    }

    public function test_staff_filters_equipment_and_qr_labels_by_category(): void
    {
        $wanted = $this->categoryId('Nhóm cần lọc');
        $this->type('Máy trong nhóm', $wanted);
        $this->type('Máy ngoài nhóm', $this->categoryId('Nhóm ngoài'));

        $this->actingAs($this->staff);
        $this->get('/equipment?category='.$wanted)->assertOk()
            ->assertSee('Máy trong nhóm')
            ->assertDontSee('Máy ngoài nhóm')
            ->assertSee('equipment/qr-print?category='.$wanted, false)
            ->assertSee('name="return_category" value="'.$wanted.'"', false);
        $this->get('/equipment/qr-print?category='.$wanted)->assertOk()
            ->assertSee('Máy trong nhóm')
            ->assertDontSee('Máy ngoài nhóm');

        $this->post('/equipment', [
            'create_mode' => 'modal', 'return_category' => (string) $wanted, 'token' => (string) Str::ulid(),
            'name' => 'Máy khác bộ lọc', 'location_id' => $this->locationId, 'quantity' => 1,
        ])->assertRedirect('/equipment?category='.$wanted)
            ->assertSessionHas('status', 'Đã lưu loại thiết bị mới (không thuộc bộ lọc hiện tại).');
    }

    public function test_migration_keeps_category_names_in_both_directions(): void
    {
        $migration = require database_path('migrations/2026_12_22_000001_create_equipment_categories_table.php');
        DB::rollBack();
        $prefix = 'MG'.Str::ulid();
        $names = [$prefix.'-1' => 'Dây '.$prefix, $prefix.'-2' => ' dây '.$prefix.' ', $prefix.'-3' => 'Đay '.$prefix, $prefix.'-4' => null, $prefix.'-5' => ''];

        try {
            $before = DB::table('equipment_types')->count();
            $migration->down();
            self::assertFalse(Schema::hasTable('equipment_categories'));
            foreach ($names as $code => $category) {
                DB::table('equipment_types')->insert(['code' => $code, 'name' => $code, 'category' => $category, 'qr_code' => $code]);
            }
            $migration->up();

            self::assertFalse(Schema::hasColumn('equipment_types', 'category'));
            self::assertSame($before + 5, DB::table('equipment_types')->count());
            $ids = DB::table('equipment_types')->where('code', 'like', $prefix.'%')->orderBy('code')->pluck('category_id')->all();
            self::assertNotNull($ids[0]);
            self::assertSame($ids[0], $ids[1]);
            self::assertNotSame($ids[0], $ids[2]);
            self::assertNull($ids[3]);
            self::assertNull($ids[4]);

            $migration->down();
            $back = DB::table('equipment_types')->where('code', 'like', $prefix.'%')->orderBy('code')->pluck('category')->all();
            self::assertSame(mb_strtolower('Dây '.$prefix), mb_strtolower($back[0]));
            self::assertSame($back[0], $back[1]);
            self::assertSame('Đay '.$prefix, $back[2]);
            self::assertNull($back[3]);
            self::assertNull($back[4]);
        } finally {
            $migration->up();
            DB::table('equipment_types')->where('code', 'like', $prefix.'%')->delete();
            DB::table('equipment_categories')->where('name', 'like', '%'.$prefix)->delete();
            DB::beginTransaction();
        }
    }
}
