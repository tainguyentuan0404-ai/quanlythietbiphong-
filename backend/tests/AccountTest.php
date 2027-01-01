<?php

namespace Tests;

use App\Mail\OtpCodeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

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
        config(['otp.required' => true, 'otp.sandbox_enabled' => false]);
    }

    private function verifyPasswordOtp(User $user): void
    {
        Mail::fake();
        $this->actingAs($user)->post('/otp/password/gui')->assertRedirect(route('account.show'));
        $sent = Mail::sent(OtpCodeMail::class, fn (OtpCodeMail $mail): bool => $mail->hasTo($user->email));
        self::assertNotEmpty($sent);
        $this->post('/otp/password/ma', ['code' => $sent->last()->code])->assertRedirect(route('account.show'));
        self::assertSame('password', session('otp_flow.step'));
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
            ->assertSee('aria-current="page">Gmail sinh viên', false)
            ->assertSee('dhsv94000001@gmail.com')
            ->assertSee('DHSV94000001')
            ->assertSee('MSSV')
            ->assertSee('Đang hoạt động')
            ->assertDontSee('giangvien.trong@gmail.com')
            ->assertDontSee('Danh sách suất đăng ký trường cấp');
        $this->get('/accounts?tab=lecturer')
            ->assertOk()
            ->assertSee('aria-current="page">Gmail giảng viên', false)
            ->assertSee('Mã giảng viên')
            ->assertSee('giangvien.trong@gmail.com')
            ->assertSee('Chưa đăng ký')
            ->assertDontSee('dhsv94000001@gmail.com');
        $this->get('/accounts?tab=khac')->assertSessionHasErrors(['tab']);
        foreach (['Thị Mai', 'DHSV94000001', 'dhsv94000001@'] as $q) {
            $this->get('/accounts?q='.urlencode($q))->assertOk()->assertSee('dhsv94000001@gmail.com');
        }
        $this->get('/accounts?tab=lecturer&q=DHGV9400001')->assertOk()->assertSee('giangvien.trong@gmail.com')->assertDontSee('dhsv94000001@gmail.com');
        $this->get('/accounts?tab=lecturer&q=Thị Mai')->assertOk()->assertDontSee('giangvien.trong@gmail.com');
        $this->get('/accounts/'.$freeId, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertDontSee('<html', false)
            ->assertSee('<h2 id="account-dialog-title">giangvien.trong@gmail.com</h2>', false)
            ->assertSee('Mã giảng viên')
            ->assertDontSee('Xóa tài khoản');
        $this->get('/accounts/'.$freeId)->assertOk()->assertSee('<h1>Tài khoản</h1>', false)->assertSee('Chưa đăng ký')->assertDontSee('Suất trường cấp')->assertDontSee('Xóa tài khoản');

        $this->actingAs($student);
        $this->get('/accounts')->assertForbidden();
        $this->get('/accounts/'.$freeId)->assertForbidden();
        $this->get('/accounts/'.$freeId, ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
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
            ->assertSee('Xác nhận xóa')
            ->assertDontSee('Còn 0 phiếu')
            ->assertDontSee('confirm(', false);
        $this->get('/accounts/'.$usedInvitation)
            ->assertOk()
            ->assertSee('đã có lịch sử nghiệp vụ')
            ->assertSee('Còn 1 phiếu đang mở.');
        $this->get('/accounts/'.$usedInvitation, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee('<h2 id="account-dialog-title">Người Có Phiếu</h2>', false)
            ->assertSee('Phiếu mượn: <strong>1</strong>', false)
            ->assertSee('Chưa kết thúc: <strong>1</strong>', false)
            ->assertSee('data-account-revoke-start', false)
            ->assertSee('Xác nhận xóa')
            ->assertSee('Còn 1 phiếu đang mở.')
            ->assertSee('name="return_tab" value="student"', false);

        $this->post('/accounts/'.$freshInvitation.'/revoke', ['user_id' => $used->id])
            ->assertRedirect('/accounts/'.$freshInvitation)
            ->assertSessionHasErrors(['user_id']);
        self::assertSame($fresh->id, (int) DB::table('registration_invitations')->where('id', $freshInvitation)->value('user_id'));

        $this->post('/accounts/'.$freshInvitation.'/revoke', ['user_id' => $fresh->id])
            ->assertRedirect('/accounts/'.$freshInvitation)
            ->assertSessionHas('status', 'Đã xóa tài khoản Người Chưa Phiếu và mở lại Gmail dhsv94000002@gmail.com.');
        self::assertFalse(User::whereKey($fresh->id)->exists());
        self::assertNull(DB::table('registration_invitations')->where('id', $freshInvitation)->value('user_id'));
        $this->post('/accounts/'.$freshInvitation.'/revoke', ['user_id' => $fresh->id])->assertSessionHasErrors(['user_id']);

        $this->post('/accounts/'.$usedInvitation.'/revoke', ['user_id' => $used->id])
            ->assertRedirect('/accounts/'.$usedInvitation);
        self::assertStringContainsString('còn 1 phiếu đang mở', session('status'));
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
            ->assertSee('<span>Sinh viên</span><span>MSSV DHSV94000004</span>', false)
            ->assertDontSee('·')
            ->assertSee('data-password-panel', false)
            ->assertSee('id="doi-mat-khau"', false)
            ->assertDontSee('khac.hoso@gmail.com');

        $staff = $this->user('staff', 'staff.hoso', null, 'Nhân Viên Hồ Sơ');
        $this->actingAs($staff)->get('/tai-khoan')->assertOk()->assertSee('Nhân viên phụ trách')->assertSee('staff.hoso');
    }

    private function profileRequest(User $user, string $status, string $typeName, int $quantity, $submittedAt, $dueAt, ?User $reviewer = null): int
    {
        $code = 'TB-HS-'.$user->id.'-'.$status.'-'.$quantity;
        $typeId = DB::table('equipment_types')->insertGetId(['code' => $code, 'name' => $typeName, 'qr_code' => $code]);
        $id = DB::table('borrow_requests')->insertGetId([
            'borrower_id' => $user->id,
            'pickup_at' => $dueAt->copy()->subDay(),
            'due_at' => $dueAt,
            'purpose' => 'practice',
            'purpose_confirmed_at' => $submittedAt,
            'status' => $status,
            'submitted_at' => $submittedAt,
        ] + ($reviewer ? ['reviewed_by' => $reviewer->id, 'reviewed_at' => $submittedAt] : []));
        $roomId = DB::table('rooms')->insertGetId(['code' => $code, 'name' => 'Phòng '.$code]);
        $locationId = DB::table('locations')->insertGetId(['room_id' => $roomId, 'code' => 'A', 'name' => 'Tủ '.$code]);
        DB::table('borrow_request_items')->insert(['request_id' => $id, 'equipment_type_id' => $typeId, 'source_location_id' => $locationId, 'quantity' => $quantity]);

        return $id;
    }

    public function test_profile_shows_only_own_borrow_activity(): void
    {
        $student = $this->user('borrower', 'sv.hoatdong', 'dhsv94000010@gmail.com', 'Sinh Viên Hoạt Động');
        $this->invite('dhsv94000010@gmail.com', 'DHSV94000010', 'student', $student);
        DB::table('registration_invitations')->where('user_id', $student->id)->update(['used_at' => '2026-11-30 17:30:00']);
        $other = $this->user('borrower', 'sv.hoatdong.khac', 'dhsv94000011@gmail.com');
        $staff = $this->user('staff', 'staff.hoatdong', null, 'Nhân Viên Hoạt Động');
        $now = now('UTC');

        $this->profileRequest($student, 'submitted', 'Máy đo hồ sơ cũ nhất', 1, $now->copy()->subDays(5), $now->copy()->addDays(3));
        $overdueId = $this->profileRequest($student, 'handed_over', 'Máy hiện sóng hồ sơ', 2, $now->copy()->subDays(4), $now->copy()->subHours(3), $staff);
        $approvedId = $this->profileRequest($student, 'approved', 'Đồng hồ hồ sơ', 1, $now->copy()->subDays(3), $now->copy()->addDays(2), $staff);
        $submittedId = $this->profileRequest($student, 'submitted', 'Cảm biến hồ sơ', 4, $now->copy()->subDays(2), $now->copy()->addDays(4));
        $otherId = $this->profileRequest($other, 'submitted', 'Thiết bị người khác', 9, $now->copy()->subDay(), $now->copy()->addDays(2));

        $response = $this->actingAs($student)->get('/tai-khoan')->assertOk();
        self::assertSame(['active' => 1, 'pending' => 3, 'total' => 4, 'overdue' => 1], $response->viewData('borrowStats'));
        self::assertSame([$submittedId, $approvedId, $overdueId], $response->viewData('recentRequests')->pluck('id')->all());
        $response->assertSee('01/12/2026 00:30')
            ->assertSee('Hoạt động mượn trả của tôi')
            ->assertSee('Cảm biến hồ sơ × 4')
            ->assertSee('Quá hạn')
            ->assertSee('Đã duyệt, chờ nhận')
            ->assertSee(route('personal.borrowing.show', $submittedId), false)
            ->assertSee(route('personal.borrowing.create'), false)
            ->assertSee('id="doi-mat-khau"', false)
            ->assertSee('data-password-panel', false)
            ->assertSee(route('otp.password.send'), false)
            ->assertDontSee('name="current_password"', false)
            ->assertSee('/login.js', false)
            ->assertDontSee('Máy đo hồ sơ cũ nhất')
            ->assertDontSee('Thiết bị người khác')
            ->assertDontSee('Phiếu #'.$otherId)
            ->assertSee('Phiếu #'.$submittedId)
            ->assertDontSee('Phiếu #0')
            ->assertDontSee('handed_over')
            ->assertDontSee('·');

        $this->actingAs($other)->get('/tai-khoan')->assertOk()->assertDontSee('Máy hiện sóng hồ sơ');

        $staffRequest = $this->profileRequest($staff, 'submitted', 'Thiết bị của nhân viên', 1, $now->copy()->subHour(), $now->copy()->addDay());
        $this->actingAs($staff)->get('/tai-khoan')->assertOk()
            ->assertSee(route('personal.borrowing.show', $staffRequest), false)
            ->assertSee(route('personal.borrowing.create'), false)
            ->assertDontSee('Sinh Viên Hoạt Động');

        $fresh = $this->user('borrower', 'sv.chuamuon', 'dhsv94000012@gmail.com');
        $this->actingAs($fresh)->get('/tai-khoan')->assertOk()->assertSee('Bạn chưa có phiếu mượn nào.');
    }

    public function test_user_changes_only_own_password(): void
    {
        $student = $this->user('borrower', 'sv.doimk', 'dhsv94000005@gmail.com');
        $other = $this->user('borrower', 'sv.doimk.khac', 'dhsv94000006@gmail.com');
        $this->post('/tai-khoan/mat-khau', [])->assertRedirect('/login');

        $this->actingAs($student)->from('/tai-khoan')->post('/tai-khoan/mat-khau', [
            'password' => 'mat-khau-moi-123456',
            'password_confirmation' => 'mat-khau-moi-123456',
        ])->assertSessionHasErrors(['otp_code']);
        self::assertTrue(Hash::check(self::PASSWORD, $student->fresh()->password_hash));

        $this->verifyPasswordOtp($student);
        $cases = [
            [['password' => 'mat-khau-moi-123456', 'password_confirmation' => 'khong-khop-123456'], 'password'],
            [['password' => 'ngan', 'password_confirmation' => 'ngan'], 'password'],
            [['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD], 'password'],
        ];
        foreach ($cases as [$fields, $errorKey]) {
            $this->from('/tai-khoan')->post('/tai-khoan/mat-khau', $fields)
                ->assertRedirect('/tai-khoan')
                ->assertSessionHasErrors([$errorKey]);
            self::assertTrue(Hash::check(self::PASSWORD, $student->fresh()->password_hash));
            self::assertSame('password', session('otp_flow.step'));
        }

        $this->post('/tai-khoan/mat-khau', [
            'password' => 'mat-khau-moi-123456',
            'password_confirmation' => 'mat-khau-moi-123456',
            'user_id' => $other->id,
        ])->assertRedirect(route('account.show').'#doi-mat-khau')->assertSessionHas('status', 'Đã đổi mật khẩu.');
        self::assertNull(session('otp_flow'));
        self::assertTrue(Hash::check('mat-khau-moi-123456', $student->fresh()->password_hash));
        self::assertTrue(Hash::check(self::PASSWORD, $other->fresh()->password_hash));

        $this->post('/logout')->assertRedirect('/login');
        $this->from('/login')->post('/login', ['login' => 'sv.doimk', 'password' => self::PASSWORD])->assertSessionHasErrors(['login']);
        $this->post('/login', ['login' => 'dhsv94000005@gmail.com', 'password' => 'mat-khau-moi-123456'])->assertRedirect('/muon-thiet-bi');
        $this->assertAuthenticatedAs($student->fresh());
    }

    public function test_account_without_email_changes_password_with_current_password(): void
    {
        $staff = $this->user('staff', 'staff.doimk.khongmail');
        $this->actingAs($staff)->get('/tai-khoan')->assertOk()
            ->assertSee('name="current_password"', false)
            ->assertDontSee(route('otp.password.send'), false);

        $this->from('/tai-khoan')->post('/tai-khoan/mat-khau', [
            'current_password' => 'sai-mat-khau-hien-tai',
            'password' => 'mat-khau-moi-123456',
            'password_confirmation' => 'mat-khau-moi-123456',
        ])->assertSessionHasErrors(['current_password']);
        $this->post('/tai-khoan/mat-khau', [
            'current_password' => self::PASSWORD,
            'password' => 'mat-khau-moi-123456',
            'password_confirmation' => 'mat-khau-moi-123456',
        ])->assertSessionHas('status', 'Đã đổi mật khẩu.');
        self::assertTrue(Hash::check('mat-khau-moi-123456', $staff->fresh()->password_hash));
    }

    public function test_password_change_uses_current_password_when_otp_disabled(): void
    {
        config(['otp.required' => false]);
        $student = $this->user('borrower', 'sv.doimk.tatotp', 'dhsv94000012@gmail.com');
        $this->actingAs($student)->get('/tai-khoan')->assertOk()->assertSee('name="current_password"', false);
        $this->post('/tai-khoan/mat-khau', [
            'current_password' => self::PASSWORD,
            'password' => 'mat-khau-moi-123456',
            'password_confirmation' => 'mat-khau-moi-123456',
        ])->assertSessionHas('status', 'Đã đổi mật khẩu.');
        self::assertTrue(Hash::check('mat-khau-moi-123456', $student->fresh()->password_hash));
        $this->post('/otp/password/gui')->assertNotFound();
    }

    public function test_revoke_from_dialog_returns_to_same_list_and_dates_use_local_time(): void
    {
        $staff = $this->user('staff', 'staff.hop.taikhoan');
        $fresh = $this->user('borrower', 'sv.hop.thuhoi', 'dhsv94000007@gmail.com', 'Người Thu Hồi Hộp');
        $invitation = $this->invite('dhsv94000007@gmail.com', 'DHSV94000007', 'student', $fresh);
        DB::table('registration_invitations')->where('id', $invitation)->update(['used_at' => '2026-12-05 02:30:00']);

        $this->actingAs($staff)->get('/accounts/'.$invitation, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('05/12/2026 09:30');
        $this->get('/accounts/'.$invitation)->assertOk()->assertSee('05/12/2026 09:30');
        $this->post('/accounts/'.$invitation.'/revoke', ['user_id' => $fresh->id, 'return_tab' => 'student', 'return_q' => 'DHSV94000007'])
            ->assertRedirect(route('accounts.index', ['tab' => 'student', 'q' => 'DHSV94000007']))
            ->assertSessionHas('status');
        $this->post('/accounts/'.$invitation.'/revoke', ['user_id' => $fresh->id, 'return_tab' => 'lecturer'])
            ->assertRedirect(route('accounts.index', ['tab' => 'lecturer']))
            ->assertSessionHasErrors(['user_id']);
        $this->post('/accounts/'.$invitation.'/revoke', ['user_id' => $fresh->id, 'return_tab' => 'https://example.com'])
            ->assertSessionHasErrors(['return_tab']);
    }

    public function test_borrower_card_image_uses_type_code_only(): void
    {
        $student = $this->user('borrower', 'sv.anh.thietbi', 'dhsv94000008@gmail.com');
        DB::table('equipment_types')->insertOrIgnore(['code' => 'TB-L001', 'name' => 'Micro không dây cầm tay', 'qr_code' => 'TB-L001', 'is_active' => true]);
        DB::table('equipment_types')->insert(['code' => 'TB-L997', 'name' => 'MicroScanner2 đầu chuyển USB-C kiểm thử', 'qr_code' => 'TB-L997', 'is_active' => true]);

        $this->actingAs($student)->get('/muon-thiet-bi?q=TB-L001')->assertOk()->assertSee('/images/equipment/tb-l001.png', false);
        $this->get('/muon-thiet-bi?q=TB-L997')
            ->assertOk()
            ->assertSee('MicroScanner2')
            ->assertDontSee('/images/equipment/placeholder.svg', false)
            ->assertDontSee('bp-equip-media', false)
            ->assertDontSee('bp-hero', false)
            ->assertDontSee('/images/equipment/tb-l001.png', false)
            ->assertDontSee('/images/equipment/tb-l002.png', false);
    }

    public function test_status_filter_keeps_tab_search_and_revoke_return(): void
    {
        $staff = $this->user('staff', 'staff.loc.trangthai');
        $active = $this->user('borrower', 'sv.loc.hoatdong', 'dhsv94000011@gmail.com', 'Người Đang Hoạt Động');
        $locked = $this->user('borrower', 'sv.loc.khoa', 'dhsv94000012@gmail.com', 'Người Bị Khóa');
        DB::table('users')->where('id', $locked->id)->update(['is_active' => false]);
        $activeInvite = $this->invite('dhsv94000011@gmail.com', 'DHSV94000011', 'student', $active);
        $this->invite('dhsv94000012@gmail.com', 'DHSV94000012', 'student', $locked);
        $this->invite('dhsv94000013@gmail.com', 'DHSV94000013');
        $this->invite('dhgv9400014@gmail.com', 'DHGV9400014', 'lecturer');

        $this->actingAs($staff)->get('/accounts?status=pending&q=DHSV940000')->assertOk()
            ->assertSee('dhsv94000013@gmail.com')
            ->assertDontSee('dhsv94000011@gmail.com')
            ->assertDontSee('dhsv94000012@gmail.com')
            ->assertSee('<option value="pending" selected>', false)
            ->assertSee('name="status"', false);
        $this->get('/accounts?status=active&q=DHSV940000')->assertOk()
            ->assertSee('dhsv94000011@gmail.com')->assertDontSee('dhsv94000012@gmail.com')->assertDontSee('dhsv94000013@gmail.com');
        $this->get('/accounts?status=locked&q=DHSV940000')->assertOk()
            ->assertSee('dhsv94000012@gmail.com')->assertDontSee('dhsv94000011@gmail.com');
        $this->get('/accounts?tab=lecturer&status=pending')->assertOk()
            ->assertSee('dhgv9400014@gmail.com')->assertDontSee('dhsv94000013@gmail.com')
            ->assertSee('href="'.e(route('accounts.index', ['tab' => 'student', 'status' => 'pending'])).'"', false);
        $this->get('/accounts?status=deleted')->assertSessionHasErrors(['status']);
        $this->get('/accounts/'.$activeInvite, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('name="return_status"', false);
        $this->post('/accounts/'.$activeInvite.'/revoke', ['user_id' => $active->id, 'return_tab' => 'student', 'return_q' => 'DHSV940000', 'return_status' => 'active'])
            ->assertRedirect(route('accounts.index', ['tab' => 'student', 'q' => 'DHSV940000', 'status' => 'active']));
    }

    public function test_staff_issues_single_and_csv_invitations_from_web(): void
    {
        $staff = $this->user('staff', 'staff.cap.suat');
        $borrower = $this->user('borrower', 'sv.khong.cap', 'dhsv95000009@gmail.com');

        $this->actingAs($borrower)->post('/accounts/invitations', ['account_type' => 'student', 'school_code' => 'DHSV95000001', 'email' => 'a@gmail.com'])->assertForbidden();
        $csv = fn (string $content) => \Illuminate\Http\UploadedFile::fake()->createWithContent('danh-sach.csv', $content);
        $this->post('/accounts/invitations/import', ['file' => $csv('sv,DHSV95000001,a@gmail.com')])->assertForbidden();
        $this->get('/accounts/invitations/template')->assertForbidden();

        $this->actingAs($staff)->get('/accounts')->assertOk()
            ->assertSee('data-open-equipment-modal="invitation-dialog"', false)
            ->assertSee('action="'.route('accounts.invitations.store').'"', false)
            ->assertSee('action="'.route('accounts.invitations.import').'"', false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('href="'.route('accounts.invitations.template').'"', false)
            ->assertDontSee('name="lines"', false)
            ->assertDontSee('Dán danh sách');

        $this->post('/accounts/invitations', ['account_type' => 'lecturer', 'school_code' => ' dhgv9500001 ', 'email' => ' GV.Moi@Gmail.com '])
            ->assertRedirect(route('accounts.index', ['tab' => 'lecturer']))
            ->assertSessionHas('status', 'Đã thêm 1 tài khoản mới.');
        $this->assertDatabaseHas('registration_invitations', ['school_code' => 'DHGV9500001', 'email' => 'gv.moi@gmail.com', 'account_type' => 'lecturer', 'user_id' => null]);
        $id = DB::table('registration_invitations')->where('school_code', 'DHGV9500001')->value('id');
        $this->assertDatabaseHas('activity_logs', ['actor_id' => $staff->id, 'subject_type' => 'registration_invitation', 'subject_id' => $id, 'action' => 'registration_issue']);

        $this->post('/accounts/invitations', ['account_type' => 'student', 'school_code' => 'DHGV9500002', 'email' => 'x@gmail.com'])
            ->assertRedirect(route('accounts.index', ['tab' => 'student']))
            ->assertSessionHasErrors('invitation')
            ->assertSessionHas('_invitation_modal', 'single');

        $before = DB::table('registration_invitations')->count();
        $this->post('/accounts/invitations/import', ['file' => $csv("nhom,ma,email\nsv,DHSV95000002,b@gmail.com\nsv,DHSV95000002,c@gmail.com"), 'return_tab' => 'student'])
            ->assertRedirect(route('accounts.index', ['tab' => 'student']))
            ->assertSessionHasErrors('invitation')
            ->assertSessionHas('_invitation_modal', 'import');
        self::assertSame($before, DB::table('registration_invitations')->count());

        $this->post('/accounts/invitations/import', ['file' => $csv("sv\tDHSV95000002\tb@gmail.com\r\ngv,DHGV9500001,gv.moi@gmail.com\n"), 'return_tab' => 'student'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Đã thêm 1 tài khoản mới.');
        $this->assertDatabaseHas('registration_invitations', ['school_code' => 'DHSV95000002', 'email' => 'b@gmail.com']);

        $list = $csv("\xEF\xBB\xBFnhom,ma,email\nsv,DHSV95000003,c@gmail.com\ngv,DHGV9500004,d@gmail.com\n");
        $this->post('/accounts/invitations/import', ['file' => $list, 'return_tab' => 'lecturer'])
            ->assertRedirect(route('accounts.index', ['tab' => 'lecturer']))
            ->assertSessionHas('status', 'Đã thêm 2 tài khoản mới.');
        $this->post('/accounts/invitations/import', ['file' => $csv("sv,DHSV95000003,c@gmail.com\n")])
            ->assertSessionHas('status', 'Tất cả tài khoản trong danh sách đã được thêm trước đó.');
        $this->post('/accounts/invitations/import', ['lines' => 'sv,DHSV95000008,dan@gmail.com'])->assertSessionHasErrors(['file' => 'Chọn tệp CSV.']);
        $this->assertDatabaseMissing('registration_invitations', ['school_code' => 'DHSV95000008']);
        $this->post('/accounts/invitations/import', ['file' => \Illuminate\Http\UploadedFile::fake()->create('anh.png', 10, 'image/png')])->assertSessionHasErrors('file');
        $this->post('/accounts/invitations/import', ['file' => $csv(str_repeat("sv,DHSV95000009,z@gmail.com\n", 501))])->assertSessionHasErrors('invitation');
    }

    public function test_invitation_template_can_be_filled_and_imported_back(): void
    {
        $template = $this->actingAs($this->user('staff', 'staff.tep.mau'))->get('/accounts/invitations/template')
            ->assertOk()->assertDownload('mau-them-tai-khoan.csv')->streamedContent();
        $file = fn (string $content) => ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('mau.csv', $content)];

        $this->post('/accounts/invitations/import', $file($template))->assertSessionHasErrors(['invitation' => 'Tệp chưa có tài khoản nào.']);
        $this->post('/accounts/invitations/import', $file($template."sv,DHSV95000021,mau.mot@gmail.com\ngv,DHGV9500022,mau.hai@gmail.com\n"))
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Đã thêm 2 tài khoản mới.');
        $this->post('/accounts/invitations/import', $file("\xEF\xBB\xBFnhom;ma;email\r\nsv;DHSV95000023;mau.ba@gmail.com\r\n"))
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Đã thêm 1 tài khoản mới.');
    }

    public function test_account_list_is_paginated_and_keeps_filters(): void
    {
        $staff = $this->user('staff', 'staff.phantrang');
        foreach (range(1, 23) as $n) {
            $this->invite(sprintf('dhsv9512%04d@gmail.com', $n), sprintf('DHSV9512%04d', $n));
        }

        $first = $this->actingAs($staff)->get('/accounts?tab=student&status=pending&q=DHSV9512')->assertOk();
        self::assertCount(20, $first->viewData('rows')->items());
        $first->assertSee('Hiển thị 1–20 trong 23 tài khoản')
            ->assertSee('tab=student&amp;status=pending&amp;q=DHSV9512&amp;page=2', false)
            ->assertSee('>Lọc</button>', false);
        $second = $this->get('/accounts?tab=student&status=pending&q=DHSV9512&page=2')->assertOk();
        self::assertCount(3, $second->viewData('rows')->items());
    }

    public function test_profile_keeps_manager_sidebar_and_borrower_header(): void
    {
        $staff = $this->user('staff', 'staff.thanhben');
        $this->actingAs($staff)->get(route('account.show'))->assertOk()
            ->assertSee('id="app-sidebar"', false)
            ->assertSee('/borrower.css?v=', false)
            ->assertDontSee('class="bp-header"', false);
        $student = $this->user('borrower', 'sv.thanhben', 'dhsv94000099@gmail.com');
        $this->actingAs($student)->get(route('account.show'))->assertOk()
            ->assertSee('class="bp-header"', false)
            ->assertDontSee('id="app-sidebar"', false);
    }

    public function test_profile_password_error_is_shown_once(): void
    {
        $staff = $this->user('staff', 'staff.loimotlan');
        $html = $this->actingAs($staff)->followingRedirects()->from('/tai-khoan')->post('/tai-khoan/mat-khau', [
            'current_password' => 'sai-mat-khau-kiem-thu',
            'password' => 'MatKhauMoiKiemThu12',
            'password_confirmation' => 'MatKhauMoiKiemThu12',
        ])->assertOk()->getContent();
        self::assertSame(1, substr_count($html, 'Mật khẩu hiện tại chưa đúng.'));

        $student = $this->user('borrower', 'sv.loimotlan', 'dhsv94000098@gmail.com');
        $this->verifyPasswordOtp($student);
        $html = $this->followingRedirects()->from('/tai-khoan')->post('/tai-khoan/mat-khau', [
            'password' => 'ngan',
            'password_confirmation' => 'ngan',
        ])->assertOk()->getContent();
        self::assertSame(1, substr_count($html, 'Mật khẩu mới cần ít nhất 6 ký tự.'));
        self::assertStringContainsString('Đặt mật khẩu mới', $html);
    }
}
