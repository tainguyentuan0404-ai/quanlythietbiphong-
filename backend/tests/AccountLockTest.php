<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AccountLockTest extends TestCase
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

    public function test_staff_renames_locks_and_unlocks_borrower(): void
    {
        $borrower = $this->user('borrower');
        $invitation = DB::table('registration_invitations')->insertGetId([
            'school_code' => 'DH96000001',
            'email' => 'khoa.thu@example.com',
            'account_type' => 'student',
            'user_id' => $borrower->id,
            'used_at' => now('UTC'),
        ]);

        $this->actingAs($borrower)->post("/accounts/{$invitation}/toggle")->assertForbidden();
        $this->actingAs($this->staff)->post("/accounts/{$invitation}/rename", ['full_name' => 'Tên mới'])->assertSessionHasNoErrors();
        $this->post("/accounts/{$invitation}/toggle")->assertSessionHasNoErrors();
        self::assertSame(0, (int) DB::table('users')->where('id', $borrower->id)->value('is_active'));
        $this->get("/accounts/{$invitation}")->assertOk()->assertSee('Mở khóa')->assertSee('Tên mới');

        $this->actingAs(User::findOrFail($borrower->id))->get('/muon-thiet-bi')->assertRedirect('/login');
        $this->actingAs($this->staff)->post("/accounts/{$invitation}/toggle")->assertSessionHasNoErrors();
        self::assertSame(1, (int) DB::table('users')->where('id', $borrower->id)->value('is_active'));
    }

    public function test_actions_from_list_dialog_return_to_the_list(): void
    {
        $borrower = $this->user('borrower');
        $invitation = DB::table('registration_invitations')->insertGetId([
            'school_code' => 'DH96000002',
            'email' => 'quay.lai@example.com',
            'account_type' => 'student',
            'user_id' => $borrower->id,
            'used_at' => now('UTC'),
        ]);
        $back = ['return_tab' => 'student', 'return_q' => 'quay', 'return_status' => ''];
        $list = route('accounts.index', ['tab' => 'student', 'q' => 'quay']);

        $this->actingAs($this->staff)->post("/accounts/{$invitation}/rename", $back + ['full_name' => 'Tên khác'])->assertRedirect($list);
        $this->post("/accounts/{$invitation}/toggle", $back)->assertRedirect($list);
        $this->post("/accounts/{$invitation}/toggle")->assertRedirect(route('accounts.show', $invitation));
    }
}
