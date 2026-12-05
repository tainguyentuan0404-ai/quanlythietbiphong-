<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AccountTest extends TestCase
{
    private const PASSWORD = 'mat-khau-dung-cho-test';

    private bool $transactionStarted = false;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->transactionStarted = true;
    }

    protected function tearDown(): void
    {
        if ($this->transactionStarted) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function user(string $role, string $login, ?string $email = null, string $name = 'Người dùng thử'): User
    {
        DB::table('roles')->insertOrIgnore(['code' => $role, 'name' => $role === 'staff' ? 'Người phụ trách' : 'Người mượn']);
        $id = DB::table('users')->insertGetId([
            'role_id' => DB::table('roles')->where('code', $role)->value('id'),
            'login' => $login,
            'email' => $email,
            'full_name' => $name,
            'password_hash' => Hash::make(self::PASSWORD),
            'is_active' => true,
        ]);
        return User::findOrFail($id);
    }

    private function invite(string $email, string $schoolCode, string $type = 'student', ?User $user = null): int
    {
        return DB::table('registration_invitations')->insertGetId([
            'school_code' => $schoolCode,
            'email' => $email,
            'account_type' => $type,
            'user_id' => $user?->id,
            'used_at' => $user ? now() : null,
        ]);
    }

    private function borrowRequest(User $user): int
    {
        return DB::table('borrow_requests')->insertGetId([
            'borrower_id' => $user->id,
            'pickup_at' => now()->addDay(),
            'due_at' => now()->addDays(2),
            'purpose' => 'practice',
            'purpose_confirmed_at' => now(),
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
    }

    public function test_staff_lists_and_searches_invitations_and_borrower_is_forbidden(): void
    {
        $staff = $this->user('staff', 'staff.taikhoan');
        $student = $this->user('borrower', 'sv.taikhoan', 'dhsv94000001@gmail.com', 'Trần Thị Mai');
        $this->invite('dhsv94000001@gmail.com', 'DHSV94000001', 'student', $student);
        $freeId = $this->invite('giangvien.trong@gmail.com', 'DHGV9400001', 'lecturer');

        $this->actingAs($staff)->get('/dashboard')->assertOk()->assertSee('Hệ thống')->assertSee('Quản lý tài khoản');
        $this->get('/accounts')
            ->assertOk()
            ->assertSee('Trần Thị Mai')
            ->assertSee('dhsv94000001@gmail.com')
            ->assertSee('DHSV94000001')
            ->assertSee('Đang hoạt động')
            ->assertSee('giangvien.trong@gmail.com')
            ->assertSee('Chưa đăng ký')
            ->assertSee('Giảng viên');
        foreach (['Thị Mai', 'DHSV94000001', 'dhsv94000001@'] as $q) {
            $this->get('/accounts?q='.urlencode($q))->assertOk()->assertSee('Trần Thị Mai')->assertDontSee('giangvien.trong@gmail.com');
        }
        $this->get('/accounts?q=DHGV9400001')->assertOk()->assertSee('giangvien.trong@gmail.com')->assertDontSee('Trần Thị Mai');
        $this->get('/accounts/'.$freeId)->assertOk()->assertSee('<h1>Tài khoản</h1>', false)->assertSee('Chưa đăng ký')->assertDontSee('Suất trường cấp')->assertDontSee('Thu hồi tài khoản');

        $this->actingAs($student);
        $this->get('/accounts')->assertForbidden();
        $this->get('/accounts/'.$freeId)->assertForbidden();
        $this->post('/accounts/'.$freeId.'/revoke', ['user_id' => $student->id])->assertForbidden();
        $this->get('/muon-thiet-bi')->assertOk()->assertDontSee('Quản lý tài khoản');
    }

    public function test_staff_revokes_from_web_for_both_cases_and_logs_actor(): void
    {
        $staff = $this->user('staff', 'staff.thuhoi.web');
        $fresh = $this->user('borrower', 'sv.chua.phieu', 'dhsv94000002@gmail.com', 'Người Chưa Phiếu');
        $freshInvitation = $this->invite('dhsv94000002@gmail.com', 'DHSV94000002', 'student', $fresh);
        $used = $this->user('borrower', 'sv.co.phieu', 'dhsv94000003@gmail.com', 'Người Có Phiếu');
        $usedInvitation = $this->invite('dhsv94000003@gmail.com', 'DHSV94000003', 'student', $used);
        $requestId = $this->borrowRequest($used);

        $this->actingAs($staff)->get('/accounts/'.$freshInvitation)
            ->assertOk()
            ->assertSee('Người Chưa Phiếu')
            ->assertSee('chưa có phiếu hay lịch sử')
            ->assertSee('Gmail sinh viên')
            ->assertSee('MSSV')
            ->assertSee('data-revoke-open', false)
            ->assertSee('Xác nhận thu hồi')
            ->assertDontSee('Còn 0 phiếu')
            ->assertDontSee('confirm(', false);
        $this->get('/accounts/'.$usedInvitation)
            ->assertOk()
            ->assertSee('đã có lịch sử nghiệp vụ')
            ->assertSee('Còn 1 phiếu chưa kết thúc.');

        $this->post('/accounts/'.$freshInvitation.'/revoke', ['user_id' => $used->id])
            ->assertRedirect('/accounts/'.$freshInvitation)
            ->assertSessionHasErrors(['user_id']);
        self::assertSame($fresh->id, (int) DB::table('registration_invitations')->where('id', $freshInvitation)->value('user_id'));

        $this->post('/accounts/'.$freshInvitation.'/revoke', ['user_id' => $fresh->id])
            ->assertRedirect('/accounts/'.$freshInvitation)
            ->assertSessionHas('status', 'Đã xóa tài khoản Người Chưa Phiếu và mở lại suất dhsv94000002@gmail.com.');
        self::assertFalse(User::whereKey($fresh->id)->exists());
        self::assertNull(DB::table('registration_invitations')->where('id', $freshInvitation)->value('user_id'));
        $this->post('/accounts/'.$freshInvitation.'/revoke', ['user_id' => $fresh->id])->assertSessionHasErrors(['user_id']);

        $this->post('/accounts/'.$usedInvitation.'/revoke', ['user_id' => $used->id])
            ->assertRedirect('/accounts/'.$usedInvitation);
        self::assertStringContainsString('còn 1 phiếu chưa kết thúc', session('status'));
        $used->refresh();
        self::assertFalse((bool) $used->is_active);
        self::assertNull($used->email);
        self::assertSame($used->id, (int) DB::table('borrow_requests')->where('id', $requestId)->value('borrower_id'));

        $logs = DB::table('activity_logs')->whereIn('subject_id', [$fresh->id, $used->id])->where('subject_type', 'user')->orderBy('id')->get();
        self::assertSame(['registration_delete', 'registration_lock'], $logs->pluck('action')->all());
        self::assertSame([$staff->id, $staff->id], $logs->pluck('actor_id')->map(fn ($id) => (int) $id)->all());
        $this->get('/accounts')->assertOk()->assertDontSee('>Người Có Phiếu</a>', false);

        Auth::forgetGuards();
        $this->actingAs($used);
        $this->get('/muon-thiet-bi')->assertRedirect('/login');
    }

    public function test_profile_and_avatar_menu_show_own_information(): void
    {
        $student = $this->user('borrower', 'sv.hoso', 'dhsv94000004@gmail.com', 'Lê Văn Bình');
        $this->invite('dhsv94000004@gmail.com', 'DHSV94000004', 'student', $student);
        $other = $this->user('borrower', 'sv.khac', 'khac.hoso@gmail.com', 'Người Khác');

        $this->get('/tai-khoan')->assertRedirect('/login');

        $this->actingAs($student)->get('/muon-thiet-bi')
            ->assertOk()
            ->assertSee('aria-haspopup="menu"', false)
            ->assertSee('role="menu"', false)
            ->assertSee('Tài khoản của tôi')
            ->assertSee('Đổi mật khẩu')
            ->assertSee('dhsv94000004@gmail.com')
            ->assertSee('action="/logout"', false)
            ->assertSee('/account-menu.js', false)
            ->assertSee('>VB<', false);
        $this->get('/tai-khoan')
            ->assertOk()
            ->assertSee('Lê Văn Bình')
            ->assertSee('sv.hoso')
            ->assertSee('dhsv94000004@gmail.com')
            ->assertSee('Sinh viên · MSSV DHSV94000004')
            ->assertSee('data-password-panel', false)
            ->assertSee('id="doi-mat-khau"', false)
            ->assertDontSee('khac.hoso@gmail.com');

        $staff = $this->user('staff', 'staff.hoso', null, 'Nhân Viên Hồ Sơ');
        $this->actingAs($staff)->get('/tai-khoan')->assertOk()->assertSee('Nhân viên phụ trách')->assertSee('staff.hoso');
    }

    public function test_user_changes_only_own_password(): void
    {
        $student = $this->user('borrower', 'sv.doimk', 'dhsv94000005@gmail.com');
        $other = $this->user('borrower', 'sv.doimk.khac', 'dhsv94000006@gmail.com');
        $this->post('/tai-khoan/mat-khau', [])->assertRedirect('/login');

        $this->actingAs($student);
        $cases = [
            [['current_password' => 'sai-mat-khau-hien-tai', 'password' => 'mat-khau-moi-123456', 'password_confirmation' => 'mat-khau-moi-123456'], 'current_password'],
            [['current_password' => self::PASSWORD, 'password' => 'mat-khau-moi-123456', 'password_confirmation' => 'khong-khop-123456'], 'password'],
            [['current_password' => self::PASSWORD, 'password' => 'ngan', 'password_confirmation' => 'ngan'], 'password'],
            [['current_password' => self::PASSWORD, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD], 'password'],
        ];
        foreach ($cases as [$fields, $errorKey]) {
            $this->from('/tai-khoan')->post('/tai-khoan/mat-khau', $fields)
                ->assertRedirect('/tai-khoan')
                ->assertSessionHasErrors([$errorKey]);
            self::assertTrue(Hash::check(self::PASSWORD, $student->fresh()->password_hash));
        }

        $this->post('/tai-khoan/mat-khau', [
            'current_password' => self::PASSWORD,
            'password' => 'mat-khau-moi-123456',
            'password_confirmation' => 'mat-khau-moi-123456',
            'user_id' => $other->id,
        ])->assertRedirect(route('account.show').'#doi-mat-khau')->assertSessionHas('status', 'Đã đổi mật khẩu.');
        self::assertTrue(Hash::check('mat-khau-moi-123456', $student->fresh()->password_hash));
        self::assertTrue(Hash::check(self::PASSWORD, $other->fresh()->password_hash));

        $this->post('/logout')->assertRedirect('/login');
        $this->from('/login')->post('/login', ['login' => 'sv.doimk', 'password' => self::PASSWORD])->assertSessionHasErrors(['login']);
        $this->post('/login', ['login' => 'dhsv94000005@gmail.com', 'password' => 'mat-khau-moi-123456'])->assertRedirect('/muon-thiet-bi');
        $this->assertAuthenticatedAs($student->fresh());
    }
}
