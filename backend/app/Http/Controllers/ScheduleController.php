<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduleController
{
    private const TZ = 'Asia/Ho_Chi_Minh';
    private const MAX_DAYS = 84;

    public function index(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $filter = $request->validate([
            'code' => ['nullable', 'string', 'max:32'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'from.date_format' => 'Từ ngày không đúng định dạng.',
            'to.date_format' => 'Đến ngày không đúng định dạng.',
            'code.max' => 'Mã người mượn tối đa 32 ký tự.',
        ]);

        $today = now(self::TZ)->startOfDay();
        $from = isset($filter['from']) ? Carbon::createFromFormat('Y-m-d', $filter['from'], self::TZ)->startOfDay() : $today->copy()->startOfWeek(Carbon::MONDAY);
        $to = isset($filter['to']) ? Carbon::createFromFormat('Y-m-d', $filter['to'], self::TZ)->startOfDay() : $from->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay();
        if ($to->lt($from)) {
            throw ValidationException::withMessages(['to' => 'Đến ngày không được trước Từ ngày.']);
        }
        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['to' => 'Mỗi lần chỉ xem tối đa 12 tuần.']);
        }
        $rangeStart = $from->copy();
        $rangeEnd = $to->copy()->addDay();
        $code = isset($filter['code']) ? strtoupper(trim($filter['code'])) : '';

        $query = DB::table('borrow_requests as br')
            ->join('users as u', 'u.id', '=', 'br.borrower_id')
            ->join('rooms as room', 'room.id', '=', 'br.usage_room_id')
            ->leftJoin('registration_invitations as ri', 'ri.user_id', '=', 'br.borrower_id')
            ->where(function ($query) {
                $query->where('br.status', 'approved')
                    ->orWhere(function ($handedOver) {
                        $handedOver->where('br.status', 'handed_over')
                            ->whereNotExists(function ($returned) {
                                $returned->from('handovers as h')
                                    ->join('return_records as rr', 'rr.handover_id', '=', 'h.id')
                                    ->whereColumn('h.request_id', 'br.id')
                                    ->where('rr.status', 'confirmed');
                            });
                    });
            })
            ->where('br.session_start_at', '<', $rangeEnd->copy()->utc())
            ->where('br.session_end_at', '>', $rangeStart->copy()->utc())
            ->orderBy('br.session_start_at')
            ->orderBy('br.id')
            ->select([
                'br.id',
                'br.purpose',
                'br.status',
                'br.session_start_at',
                'br.session_end_at',
                'room.name as room_name',
                'u.full_name as borrower_name',
                'ri.school_code',
            ]);
        if ($code !== '') {
            $query->where('ri.school_code', $code);
        }
        $sessions = $query->get()->map(function ($row) {
            $row->start = Carbon::parse($row->session_start_at, 'UTC')->tz(self::TZ);
            $row->end = Carbon::parse($row->session_end_at, 'UTC')->tz(self::TZ);
            return $row;
        });

        $weeks = [];
        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $weekKey = $day->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
            $dayStart = $day->copy();
            $dayEnd = $day->copy()->addDay();
            $segments = [];
            foreach ($sessions as $session) {
                if ($session->start->gte($dayEnd) || $session->end->lte($dayStart)) {
                    continue;
                }
                $start = $session->start->max($dayStart);
                $end = $session->end->min($dayEnd);
                $segments[] = [
                    'session' => $session,
                    'start_minute' => (int) $dayStart->diffInMinutes($start),
                    'end_minute' => (int) $dayStart->diffInMinutes($end),
                ];
            }
            $laneEnds = [];
            foreach ($segments as &$segment) {
                $lane = 0;
                while (isset($laneEnds[$lane]) && $laneEnds[$lane] > $segment['start_minute']) {
                    $lane++;
                }
                $laneEnds[$lane] = $segment['end_minute'];
                $segment['lane'] = $lane;
            }
            unset($segment);
            $weeks[$weekKey]['days'][] = ['date' => $day->copy(), 'segments' => $segments, 'lanes' => max(1, count($laneEnds))];
        }

        foreach ($weeks as &$week) {
            $startHour = 7;
            $endHour = 17;
            foreach ($week['days'] as $day) {
                foreach ($day['segments'] as $segment) {
                    $startHour = min($startHour, intdiv($segment['start_minute'], 60));
                    $endHour = max($endHour, (int) ceil($segment['end_minute'] / 60));
                }
            }
            $week['start_hour'] = $startHour;
            $week['end_hour'] = $endHour;
            $first = $week['days'][0]['date'];
            $last = $week['days'][count($week['days']) - 1]['date'];
            $week['label'] = 'Tuần '.$first->format('d/m').' – '.$last->format('d/m/Y');
        }
        unset($week);

        return view('schedule.index', [
            'weeks' => array_values($weeks),
            'hasSessions' => $sessions->isNotEmpty(),
            'from' => $from,
            'to' => $to,
            'code' => $code,
            'purposeLabels' => ['teaching' => 'Dạy học', 'practice' => 'Thực hành'],
        ]);
    }
}
