<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

require_once __DIR__.'/CreatesCategories.php';

class EquipmentImportTest extends TestCase
{
    use CreatesCategories;

    private const HEADER = 'ten,nhom,thong_so,phong,vi_tri,so_luong';

    private User $staff;
    private string $room;
    private int $roomId;
    private int $locationId;
    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->staff = $this->user('staff');
        $this->room = 'P-'.Str::ulid();
        $this->roomId = DB::table('rooms')->insertGetId(['code' => $this->room, 'name' => 'Phòng nhập thử']);
        $this->locationId = DB::table('locations')->insertGetId(['room_id' => $this->roomId, 'code' => 'TU-N1', 'name' => 'Tủ nhập thử']);
        $this->categoryId = $this->categoryId('Nhóm nhập thử');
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

    private function import(array $rows, string $header = self::HEADER)
    {
        return $this->actingAs($this->staff)->post('/equipment/import', ['lines' => implode("\n", [$header, ...$rows])]);
    }

    private function problems($response): array
    {
        $response->assertRedirect('/equipment')->assertSessionHas('_equipment_modal', 'import');

        return session('errors')->get('import');
    }

    public function test_borrower_cannot_import_or_download_template(): void
    {
        $this->actingAs($this->user('borrower'));
        $this->post('/equipment/import', ['lines' => self::HEADER])->assertForbidden();
        $this->get('/equipment/import/template')->assertForbidden();
    }

    public function test_valid_file_creates_types_stock_ledger_and_history(): void
    {
        $csv = "\xEF\xBB\xBF".self::HEADER."\r\n"
            ."Máy đo nhập một,nhóm NHẬP thử,\"Dải đo 0,5 V\nSai số 1%\",{$this->room},TU-N1,4\r\n"
            ."\r\n"
            ."Máy đo nhập hai,,,Phòng nhập thử,Tủ nhập thử,0\r\n";
        $this->actingAs($this->staff)->post('/equipment/import', ['file' => UploadedFile::fake()->createWithContent('thiet-bi.csv', $csv)])
            ->assertRedirect('/equipment')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Đã nhập 2 loại thiết bị.');

        $first = DB::table('equipment_types')->where('name', 'Máy đo nhập một')->first();
        $second = DB::table('equipment_types')->where('name', 'Máy đo nhập hai')->first();
        self::assertSame($this->categoryId, $first->category_id);
        self::assertSame("Dải đo 0,5 V\nSai số 1%", $first->specification);
        self::assertStringStartsWith('TB-', $first->code);
        self::assertSame($first->code, $first->qr_code);
        self::assertNull($second->category_id);
        self::assertNull($second->specification);

        $balance = DB::table('stock_balances')->where('equipment_type_id', $first->id)->first();
        self::assertSame([$this->locationId, 'good', 'ready', 4], [$balance->location_id, $balance->physical_condition, $balance->use_state, $balance->quantity]);
        $movements = DB::table('stock_movements')->where('to_balance_id', $balance->id)->get();
        self::assertCount(1, $movements);
        self::assertSame(['opening', 4, $this->staff->id], [$movements[0]->event_kind, $movements[0]->quantity, $movements[0]->actor_id]);
        $empty = DB::table('stock_balances')->where('equipment_type_id', $second->id)->first();
        self::assertSame(0, $empty->quantity);
        self::assertFalse(DB::table('stock_movements')->where('to_balance_id', $empty->id)->exists());
        self::assertSame(2, DB::table('activity_logs')->where('subject_type', 'equipment_type')->whereIn('subject_id', [$first->id, $second->id])->where('action', 'create')->count());
    }

    public function test_any_bad_line_blocks_the_whole_file_and_lists_line_numbers(): void
    {
        $closed = DB::table('locations')->insertGetId(['room_id' => $this->roomId, 'code' => 'TU-DONG', 'name' => 'Tủ đã đóng', 'is_active' => false]);
        $this->categoryId('Nhóm đã tắt', false);
        DB::table('equipment_types')->insert(['code' => 'TB-CO-SAN-NHAP', 'name' => 'Máy có sẵn', 'qr_code' => 'TB-CO-SAN-NHAP']);
        $before = DB::table('equipment_types')->count();

        $problems = $this->problems($this->import([
            "Máy hợp lệ,,,{$this->room},TU-N1,1",
            ",,,{$this->room},TU-N1,1",
            "máy HỢP lệ,,,{$this->room},TU-N1,1",
            "Máy có sẵn,,,{$this->room},TU-N1,1",
            'Máy sai phòng,,,Phòng không có,TU-N1,1',
            "Máy sai tủ,,,{$this->room},TU-DONG,1",
            "Máy sai số,,,{$this->room},TU-N1,-1",
            "Máy số lẻ,,,{$this->room},TU-N1,1.5",
            "Máy sai nhóm,Nhóm lạ hoắc,,{$this->room},TU-N1,1",
            "Máy nhóm tắt,Nhóm đã tắt,,{$this->room},TU-N1,1",
            str_repeat('a', 256).",,,{$this->room},TU-N1,1",
        ]));

        self::assertSame([
            'Dòng 3: thiếu tên thiết bị.',
            'Dòng 4: trùng tên với dòng 2.',
            'Dòng 5: đã có loại thiết bị cùng tên.',
            'Dòng 6: không có phòng "Phòng không có" đang sử dụng.',
            'Dòng 7: không có vị trí "TU-DONG" đang sử dụng trong phòng này.',
            'Dòng 8: số lượng phải là số nguyên từ 0.',
            'Dòng 9: số lượng phải là số nguyên từ 0.',
            'Dòng 10: không có nhóm "Nhóm lạ hoắc" đang sử dụng.',
            'Dòng 11: không có nhóm "Nhóm đã tắt" đang sử dụng.',
            'Dòng 12: tên thiết bị tối đa 255 ký tự.',
        ], $problems);
        self::assertSame($before, DB::table('equipment_types')->count());
        self::assertFalse(DB::table('stock_balances')->where('location_id', $closed)->exists());

        $this->get('/equipment')->assertOk()->assertSee('id="equipment-import-dialog"', false)
            ->assertSee('data-initial-open="1"', false)->assertSee('Dòng 3: thiếu tên thiết bị.')->assertSee('Máy hợp lệ');
    }

    public function test_names_equal_only_for_the_database_do_not_slip_through(): void
    {
        $problems = $this->problems($this->import([
            "Loa bàn thử,,,{$this->room},TU-N1,1",
            "Loa bán thử,,,{$this->room},TU-N1,1",
        ]));
        self::assertSame(['Dòng 3: đã có loại thiết bị cùng tên.'], $problems);
        self::assertFalse(DB::table('equipment_types')->where('name', 'Loa bàn thử')->exists());
    }

    public function test_same_file_sent_again_does_not_duplicate(): void
    {
        $rows = ["Máy gửi lại,,,{$this->room},TU-N1,2"];
        $this->import($rows)->assertSessionHas('status', 'Đã nhập 1 loại thiết bị.');
        DB::table('equipment_types')->where('name', 'Máy gửi lại')->update(['name' => 'Máy đã đổi tên']);
        $before = DB::table('equipment_types')->count();

        $this->import($rows)->assertRedirect('/equipment')->assertSessionHasNoErrors()->assertSessionHas('status', 'Danh sách này đã được nhập trước đó.');
        $file = UploadedFile::fake()->createWithContent('lai.csv', "\xEF\xBB\xBF".self::HEADER."\r\n".$rows[0]."\r\n");
        $this->post('/equipment/import', ['file' => $file])->assertSessionHas('status', 'Danh sách này đã được nhập trước đó.');
        self::assertSame($before, DB::table('equipment_types')->count());
    }

    public function test_semicolon_and_tab_files_and_any_column_order_are_accepted(): void
    {
        $this->import(["3;Máy chấm phẩy;{$this->room};TU-N1;;Có dấu, phẩy"], 'so_luong;ten;phong;vi_tri;nhom;thong_so')->assertSessionHas('status', 'Đã nhập 1 loại thiết bị.');
        $this->import(["Máy tab\t\t\t{$this->room}\tTU-N1\t5"], str_replace(',', "\t", self::HEADER))->assertSessionHas('status', 'Đã nhập 1 loại thiết bị.');
        self::assertSame('Có dấu, phẩy', DB::table('equipment_types')->where('name', 'Máy chấm phẩy')->value('specification'));
    }

    public function test_ambiguous_place_name_asks_for_code(): void
    {
        DB::table('locations')->insert(['room_id' => $this->roomId, 'code' => 'TU-N2', 'name' => 'Tủ nhập thử']);
        $problems = $this->problems($this->import(["Máy trùng tủ,,,{$this->room},Tủ nhập thử,1"]));
        self::assertSame(['Dòng 2: có nhiều vị trí tên "Tủ nhập thử", hãy ghi mã.'], $problems);
        $this->import(["Máy trùng tủ,,,{$this->room},TU-N1,1"])->assertSessionHasNoErrors();
    }

    public function test_unreadable_input_is_refused(): void
    {
        self::assertSame(['Dán danh sách hoặc chọn tệp CSV.'], $this->problems($this->actingAs($this->staff)->post('/equipment/import', [])));
        self::assertSame(['Dòng tiêu đề thiếu cột: vi_tri, so_luong.'], $this->problems($this->import(['Máy,,,P'], 'ten,nhom,thong_so,phong')));
        self::assertSame(['Danh sách chưa có thiết bị nào.'], $this->problems($this->import([])));

        $ansi = UploadedFile::fake()->createWithContent('ansi.csv', self::HEADER."\nM\xE1y,,,P,T,1\n");
        self::assertSame(['Tệp cần lưu dạng CSV UTF-8.'], $this->problems($this->post('/equipment/import', ['file' => $ansi])));
        $image = UploadedFile::fake()->createWithContent('anh.png', "\x89PNG\r\n\x1a\n");
        $this->problems($this->post('/equipment/import', ['file' => $image]));

        $rows = array_map(fn ($n) => "Máy {$n},,,{$this->room},TU-N1,1", range(1, 501));
        self::assertSame(['Mỗi lượt tối đa 500 thiết bị.'], $this->problems($this->import($rows)));
        self::assertFalse(DB::table('stock_balances')->where('location_id', $this->locationId)->exists());
    }

    public function test_template_can_be_imported_back(): void
    {
        $template = $this->actingAs($this->staff)->get('/equipment/import/template')->assertOk()->assertDownload('mau-nhap-thiet-bi.csv')->streamedContent();
        self::assertStringStartsWith("\xEF\xBB\xBF".self::HEADER, $template);
        $this->post('/equipment/import', ['file' => UploadedFile::fake()->createWithContent('mau.csv', $template)])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Đã nhập 1 loại thiết bị.');
        $this->get('/equipment')->assertOk()->assertSee('Nhập từ file')->assertSee('/equipment/import/template', false);
    }
}
