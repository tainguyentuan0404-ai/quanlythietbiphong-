<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ScheduleTest extends TestCase
{
    private const TZ = 'Asia/Ho_Chi_Minh';

    private bool $inTransaction = false;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('lvtn_test', DB::selectOne('SELECT DATABASE() AS db')->db);
        DB::beginTransaction();
        $this->inTransaction = true;
        $this->staff = $this->user('staff', 'Nhân Viên Lịch');
    }

    protected function tearDown(): void
    {
        if ($this->inTransaction) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function user(string $role, string $name, ?string $schoolCode = null, string $type = 'student'): User
    {
        DB::table('roles')->insertOrIgnore(['code' => $role, 'name' => $role]);
        $id = DB::table('users')->insertGetId([
            'role_id' => DB::table('roles')->where('code', $role)->value('id'),
            'login' => (string) Str::ulid(),
            'full_name' => $name,
            'password_hash' => Hash::make('mat-khau-chi-danh-cho-test'),
            'is_active' => true,
        ]);
        if ($schoolCode !== null) {
            DB::table('registration_invitations')->insert([
                'school_code' => $schoolCode,
                'email' => strtolower($schoolCode).'@gmail.com',
                'account_type' => $type,
                'user_id' => $id,
                'used_at' => now(),
            ]);
        }

        return User::findOrFail($id);
    }

    private function room(string $name): int
    {
        return DB::table('rooms')->insertGetId(['code' => (string) Str::ulid(), 'name' => $name]);
    }

    private function stock(int $roomId, string $cabinet, string $equipmentName): array
    {
        $locationId = DB::table('locations')->insertGetId(['room_id' => $roomId, 'code' => (string) Str::ulid(), 'name' => $cabinet]);
        $typeId = DB::table('equipment_types')->insertGetId([
            'code' => 'TB-'.strtoupper((string) Str::ulid()),
            'name' => $equipmentName,
            'qr_code' => (string) Str::ulid(),
        ]);
        DB::table('stock_balances')->insert([
            'equipment_type_id' => $typeId,
            'location_id' => $locationId,
            'physical_condition' => 'good',
            'use_state' => 'ready',
            'quantity' => 5,
        ]);

        return ['equipment_type_id' => $typeId, 'source_location_id' => $locationId];
    }

    private function vn(string $value): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $value, self::TZ);
    }

    private function request(User $borrower, ?int $roomId, string $start, string $end, string $status = 'approved', string $purpose = 'practice'): int
    {
        $startAt = $this->vn($start);
        $endAt = $this->vn($end);
        $reviewed = in_array($status, ['approved', 'handed_over', 'rejected'], true);

        return DB::table('borrow_requests')->insertGetId([
            'borrower_id' => $borrower->id,
            'pickup_at' => $startAt->copy()->subMinutes(30)->utc(),
            'due_at' => $endAt->copy()->addMinutes(30)->utc(),
            'purpose' => $purpose,
            'purpose_confirmed_at' => now('UTC'),
            'usage_room_id' => $roomId,
            'session_start_at' => $roomId ? $startAt->copy()->utc() : null,
            'session_end_at' => $roomId ? $endAt->copy()->utc() : null,
            'status' => $status,
            'submitted_at' => now('UTC'),
            'reviewed_by' => $reviewed ? $this->staff->id : null,
            'reviewed_at' => $reviewed ? now('UTC') : null,
            'rejection_reason' => $status === 'rejected' ? 'Không đủ thiết bị' : null,
        ]);
    }

    private function payload(array $items, int $usageRoomId, Carbon $pickup, int $startOffset = 30, int $endOffset = 120): array
    {
        return [
            'token' => (string) Str::ulid(),
            'pickup_at' => $pickup->format('Y-m-d\TH:i'),
            'due_at' => $pickup->copy()->addHours(3)->format('Y-m-d\TH:i'),
            'purpose' => 'practice',
            'purpose_confirmed' => '1',
            'usage_room_id' => $usageRoomId,
            'session_start_at' => $pickup->copy()->addMinutes($startOffset)->format('Y-m-d\TH:i'),
            'session_end_at' => $pickup->copy()->addMinutes($endOffset)->format('Y-m-d\TH:i'),
            'items' => $items,
        ];
    }

    public function test_request_from_room_a_used_in_room_b_shows_one_event_after_approval(): void
    {
        $roomA = $this->room('Phòng lấy A');
        $roomB = $this->room('Phòng học B');
        $lineOne = $this->stock($roomA, 'Tủ A1', 'Máy chiếu thử') + ['quantity' => 1];
        $lineTwo = $this->stock($roomA, 'Tủ A2', 'Bảng vẽ thử') + ['quantity' => 2];
        $borrower = $this->user('borrower', 'Sinh Viên Lịch', 'DHSV95000001');
        $pickup = now(self::TZ)->startOfWeek(Carbon::MONDAY)->addWeek()->setTime(7, 0);

        $this->actingAs($borrower)->get(route('borrowing.create'))
            ->assertOk()
            ->assertSee('Phòng sử dụng')
            ->assertSee('Bắt đầu tiết')
            ->assertSee('Kết thúc tiết')
            ->assertSee('Phòng học B');

        $invalid = [
            'session_start_at' => $this->payload([$lineOne], $roomB, $pickup, -10, 60),
            'session_end_at' => $this->payload([$lineOne], $roomB, $pickup, 30, 200),
            'session_end_at ' => $this->payload([$lineOne], $roomB, $pickup, 60, 60),
            'usage_room_id' => array_replace($this->payload([$lineOne], $roomB, $pickup), ['usage_room_id' => '']),
        ];
        foreach ($invalid as $field => $fields) {
            $this->from(route('borrowing.create'))->post(route('borrowing.store'), $fields)
                ->assertSessionHasErrors([trim($field)]);
        }
        DB::table('rooms')->where('id', $roomB)->update(['is_active' => false]);
        $this->post(route('borrowing.store'), $this->payload([$lineOne], $roomB, $pickup))->assertSessionHasErrors(['usage_room_id']);
        DB::table('rooms')->where('id', $roomB)->update(['is_active' => true]);
        self::assertSame(0, DB::table('borrow_requests')->where('borrower_id', $borrower->id)->count());

        $this->post(route('borrowing.store'), $this->payload([$lineOne, $lineTwo], $roomB, $pickup))->assertSessionHasNoErrors();
        $request = DB::table('borrow_requests')->where('borrower_id', $borrower->id)->first();
        self::assertSame($roomB, (int) $request->usage_room_id);
        self::assertSame($pickup->copy()->addMinutes(30)->utc()->format('Y-m-d H:i:s'), $request->session_start_at);
        self::assertSame(2, DB::table('borrow_request_items')->where('request_id', $request->id)->count());

        $this->actingAs($this->staff);
        $week = ['from' => $pickup->format('Y-m-d'), 'to' => $pickup->copy()->endOfWeek(Carbon::SUNDAY)->format('Y-m-d')];
        $this->get(route('schedule.index', $week))->assertOk()->assertSee('Chưa có lịch mượn thiết bị trong khoảng này');
        $this->get(route('borrowing.show', $request->id))
            ->assertOk()
            ->assertSee('Phòng học B')
            ->assertSee($pickup->copy()->addMinutes(30)->format('d/m/Y H:i'));
        $this->post(route('borrowing.approve', $request->id))->assertSessionHasNoErrors();
        self::assertSame('approved', DB::table('borrow_requests')->where('id', $request->id)->value('status'));

        $html = $this->get(route('schedule.index', $week))->assertOk()->getContent();
        self::assertSame(2, substr_count($html, 'href="'.route('borrowing.show', $request->id).'"'));
        self::assertSame(1, substr_count($html, 'class="schedule-grid"'));
        self::assertStringContainsString('07:30–09:00', $html);
        self::assertStringContainsString('Phòng học B', $html);
        self::assertStringNotContainsString('<strong>Phòng lấy A</strong>', $html);
        self::assertStringNotContainsString('Phòng: Phòng lấy A', $html);
        self::assertStringContainsString('<span>Sinh Viên Lịch</span>', $html);
        self::assertStringContainsString('<span class="code">DHSV95000001</span>', $html);
        self::assertStringNotContainsString('·', $html);
        self::assertStringContainsString('Thực hành', $html);
    }

    public function test_filters_by_school_code_and_splits_range_into_weeks(): void
    {
        $room = $this->room('Phòng lịch C');
        $student = $this->user('borrower', 'Sinh Viên Lọc', 'DHSV95000002');
        $lecturer = $this->user('borrower', 'Giảng Viên Lọc', 'DHGV9500001', 'lecturer');
        $practice = $this->request($student, $room, '2027-01-08 07:00', '2027-01-08 09:30');
        $teaching = $this->request($lecturer, $room, '2027-01-11 13:00', '2027-01-11 15:00', 'handed_over', 'teaching');
        $outside = $this->request($student, $room, '2027-01-20 07:00', '2027-01-20 09:00');
        $range = ['from' => '2027-01-07', 'to' => '2027-01-12'];

        $html = $this->actingAs($this->staff)->get(route('schedule.index', $range))->assertOk()->getContent();
        self::assertStringContainsString('Tuần 07/01 – 09/01/2027', $html);
        self::assertStringNotContainsString('Chủ nhật', $html);
        self::assertStringContainsString('Tuần 11/01 – 12/01/2027', $html);
        self::assertStringContainsString(route('borrowing.show', $practice), $html);
        self::assertStringContainsString(route('borrowing.show', $teaching), $html);
        self::assertStringNotContainsString(route('borrowing.show', $outside), $html);
        self::assertStringContainsString('schedule-event is-teaching', $html);
        self::assertStringContainsString('schedule-event is-practice', $html);

        $html = $this->get(route('schedule.index', $range + ['code' => 'dhsv95000002']))->getContent();
        self::assertStringContainsString(route('borrowing.show', $practice), $html);
        self::assertStringNotContainsString(route('borrowing.show', $teaching), $html);
        $html = $this->get(route('schedule.index', $range + ['code' => 'DHGV9500001']))->getContent();
        self::assertStringContainsString(route('borrowing.show', $teaching), $html);
        self::assertStringNotContainsString(route('borrowing.show', $practice), $html);
        $this->get(route('schedule.index', $range + ['code' => 'DHSV00000000']))->assertSee('Chưa có lịch mượn thiết bị trong khoảng này');

        $this->from(route('schedule.index'))->get(route('schedule.index', ['from' => '2027-01-12', 'to' => '2027-01-07']))
            ->assertSessionHasErrors(['to' => 'Đến ngày không được trước Từ ngày.']);
        $this->from(route('schedule.index'))->get(route('schedule.index', ['from' => '2027-01-01', 'to' => '2027-06-01']))
            ->assertSessionHasErrors(['to']);
    }

    public function test_only_active_requests_appear_and_access_is_staff_only(): void
    {
        $room = $this->room('Phòng lịch D');
        $borrower = $this->user('borrower', 'Người Mượn Lịch', 'DHSV95000003');
        $hidden = [
            $this->request($borrower, $room, '2027-02-01 07:00', '2027-02-01 08:00', 'submitted'),
            $this->request($borrower, $room, '2027-02-01 08:00', '2027-02-01 09:00', 'rejected'),
            $this->request($borrower, $room, '2027-02-01 09:00', '2027-02-01 10:00', 'cancelled'),
        ];
        $returned = $this->request($borrower, $room, '2027-02-02 07:00', '2027-02-02 08:00', 'handed_over');
        $handoverId = DB::table('handovers')->insertGetId([
            'request_id' => $returned, 'handed_by' => $this->staff->id, 'received_by' => $borrower->id, 'handed_at' => now('UTC'), 'status' => 'handed_over',
        ]);
        DB::table('return_records')->insert([
            'handover_id' => $handoverId, 'requested_by' => $borrower->id, 'requested_at' => now('UTC'),
            'received_by' => $this->staff->id, 'received_at' => now('UTC'), 'status' => 'confirmed',
        ]);
        $legacy = $this->request($borrower, null, '2027-02-03 07:00', '2027-02-03 08:00');
        $overlapOne = $this->request($borrower, $room, '2027-02-04 07:00', '2027-02-04 09:00');
        $overlapTwo = $this->request($borrower, $room, '2027-02-04 08:00', '2027-02-04 10:00', 'approved', 'teaching');
        $range = ['from' => '2027-02-01', 'to' => '2027-02-07'];

        $html = $this->actingAs($this->staff)->get(route('schedule.index', $range))->assertOk()->getContent();
        foreach (array_merge($hidden, [$returned, $legacy]) as $id) {
            self::assertStringNotContainsString(route('borrowing.show', $id).'"', $html);
        }
        self::assertStringContainsString('--lane: 0; --lanes: 2', $html);
        self::assertStringContainsString('--lane: 1; --lanes: 2', $html);
        self::assertStringContainsString(route('borrowing.show', $overlapOne).'"', $html);
        self::assertStringContainsString(route('borrowing.show', $overlapTwo).'"', $html);
        self::assertStringContainsString('class="schedule-agenda"', $html);
        self::assertStringContainsString('Lịch</span>', $html);
        $this->get(route('borrowing.show', $legacy))->assertOk()->assertSee('Chưa ghi');
        $this->get(route('schedule.index', ['from' => '2027-03-01', 'to' => '2027-03-07']))
            ->assertOk()
            ->assertSee('Chưa có lịch mượn thiết bị trong khoảng này');
        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0, self::TZ));
        $this->get(route('schedule.index'))->assertOk()->assertSee('2026-12-07', false);
        $this->travelBack();

        $this->actingAs($borrower)->get(route('schedule.index'))->assertForbidden();
        $this->get(route('borrower.home'))->assertOk()->assertDontSee(route('schedule.index'));
    }

    public function test_week_frame_is_monday_to_saturday_with_room_filter_and_summary(): void
    {
        $roomA = $this->room('Phòng lịch E');
        $roomB = $this->room('Phòng lịch F');
        $borrower = $this->user('borrower', 'Người Mượn Tóm Tắt', 'DHSV95000004');
        $inA = $this->request($borrower, $roomA, '2027-03-02 07:00', '2027-03-02 09:00');
        $line = $this->stock($roomA, 'Tủ E1', 'Máy đo tóm tắt');
        DB::table('borrow_request_items')->insert(['request_id' => $inA, 'equipment_type_id' => $line['equipment_type_id'], 'source_location_id' => $line['source_location_id'], 'quantity' => 2]);
        $inB = $this->request($borrower, $roomB, '2027-03-03 13:00', '2027-03-03 15:00');
        $sunday = $this->request($borrower, $roomA, '2027-03-07 07:00', '2027-03-07 09:00');
        $week = ['from' => '2027-03-01', 'to' => '2027-03-07'];

        $html = $this->actingAs($this->staff)->get(route('schedule.index', $week))->assertOk()->getContent();
        self::assertStringContainsString('Tuần 01/03 – 06/03/2027', $html);
        self::assertStringContainsString('--days: 6;', $html);
        self::assertStringContainsString('Thứ Bảy', $html);
        self::assertStringNotContainsString('Chủ nhật', $html);
        self::assertStringNotContainsString(route('borrowing.show', $sunday).'"', $html);
        self::assertStringContainsString('class="schedule-pop"', $html);
        self::assertStringContainsString('Phiếu #'.$inA, $html);
        self::assertStringContainsString('2 Máy đo tóm tắt', $html);
        self::assertStringContainsString('<option value="'.$roomB.'"', $html);
        self::assertMatchesRegularExpression('#<span class="schedule-event-head"><strong>Phòng lịch E</strong><span class="schedule-event-time">\d\d:\d\d–\d\d:\d\d</span></span>#u', $html);
        self::assertStringContainsString('>Lọc</button>', $html);

        $html = $this->get(route('schedule.index', $week + ['room_id' => $roomA]))->getContent();
        self::assertStringContainsString(route('borrowing.show', $inA).'"', $html);
        self::assertStringNotContainsString(route('borrowing.show', $inB).'"', $html);
        $this->get(route('schedule.index', $week + ['room_id' => 'abc']))->assertSessionHasErrors('room_id');

        $html = $this->get(route('schedule.index', ['from' => '2027-04-05', 'to' => '2027-04-10']))->assertOk()->getContent();
        self::assertStringContainsString('Chưa có lịch mượn thiết bị trong khoảng này', $html);
        self::assertSame(1, substr_count($html, 'class="schedule-grid"'));
        self::assertStringContainsString('--days: 6;', $html);

        $this->from(route('schedule.index'))->get(route('schedule.index', ['from' => '2027-03-07', 'to' => '2027-03-07']))
            ->assertSessionHasErrors('to');
        $this->travelTo(Carbon::create(2026, 12, 9, 10, 0, 0, self::TZ));
        $html = $this->get(route('schedule.index'))->assertOk()->getContent();
        $this->travelBack();
        self::assertStringContainsString('2026-12-12', $html);
        self::assertStringContainsString('--days: 6;', $html);
    }

    public function test_only_overlapping_sessions_share_the_day_width(): void
    {
        $room = $this->room('Phòng lịch trùng giờ');
        $borrower = $this->user('borrower', 'Người Mượn Trùng Giờ', 'DHSV95000009');
        $first = $this->request($borrower, $room, '2027-02-04 07:00', '2027-02-04 09:00');
        $second = $this->request($borrower, $room, '2027-02-04 08:00', '2027-02-04 10:00');
        $touching = $this->request($borrower, $room, '2027-02-04 10:00', '2027-02-04 11:00');
        $afternoon = $this->request($borrower, $room, '2027-02-04 13:00', '2027-02-04 15:00');

        $response = $this->actingAs($this->staff)->get(route('schedule.index', ['from' => '2027-02-01', 'to' => '2027-02-06', 'room_id' => $room]))->assertOk();
        $day = $response->viewData('weeks')[0]['days'][3];
        $layout = [];
        foreach ($day['segments'] as $segment) {
            $layout[$segment['session']->id] = [$segment['lane'], $segment['lanes']];
        }

        self::assertSame([$first => [0, 2], $second => [1, 2], $touching => [0, 1], $afternoon => [0, 1]], $layout);
        self::assertSame(2, $day['lanes']);
        $response->assertSee('--cols: minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1fr) minmax(0, 2fr) minmax(0, 1fr) minmax(0, 1fr)', false);
    }

    public function test_short_and_late_sessions_are_marked_in_the_grid(): void
    {
        $room = $this->room('Phòng lịch ngắn');
        $borrower = $this->user('borrower', 'Người Mượn Buổi Ngắn', 'DHSV95000010');
        $expected = [
            $this->request($borrower, $room, '2027-02-01 07:00', '2027-02-01 08:59') => 'schedule-event is-practice is-short',
            $this->request($borrower, $room, '2027-02-02 07:00', '2027-02-02 09:00') => 'schedule-event is-practice is-medium',
            $this->request($borrower, $room, '2027-02-03 09:00', '2027-02-03 11:59') => 'schedule-event is-practice is-medium',
            $this->request($borrower, $room, '2027-02-03 12:00', '2027-02-03 12:30') => 'schedule-event is-practice is-short is-low',
            $this->request($borrower, $room, '2027-02-01 09:00', '2027-02-01 12:00') => 'schedule-event is-practice',
            $this->request($borrower, $room, '2027-02-04 12:00', '2027-02-04 14:00') => 'schedule-event is-practice is-medium is-low',
            $this->request($borrower, $room, '2027-02-05 15:00', '2027-02-05 16:00') => 'schedule-event is-practice is-short is-low',
            $this->request($borrower, $room, '2027-02-06 11:00', '2027-02-06 17:00') => 'schedule-event is-practice is-low',
        ];

        $html = $this->actingAs($this->staff)->get(route('schedule.index', ['from' => '2027-02-01', 'to' => '2027-02-06', 'room_id' => $room]))->assertOk()->getContent();
        $grid = strstr($html, '<ol class="schedule-agenda">', true);
        foreach ($expected as $id => $class) {
            self::assertSame(1, preg_match('#<a class="([^"]*)" href="'.preg_quote(route('borrowing.show', $id), '#').'"#', $grid, $found));
            self::assertSame($class, trim(preg_replace('/\s+/', ' ', $found[1])));
        }
        self::assertSame(1, substr_count($grid, 'is-last'));
        self::assertMatchesRegularExpression('#<div class="schedule-day-head[^"]* is-last">Thứ Bảy#u', $grid);
    }

    public function test_sunday_opens_the_coming_week(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 13, 19, 0, 0, self::TZ));
        $html = $this->actingAs($this->staff)->get(route('schedule.index'))->assertOk()->getContent();
        $this->travelBack();

        self::assertStringContainsString('value="2026-12-14"', $html);
        self::assertStringContainsString('value="2026-12-19"', $html);
        self::assertStringNotContainsString('value="2026-12-07"', $html);
    }
}
