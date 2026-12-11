<?php

namespace App\Http\Controllers;

use App\Support\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoomController
{
    private const MESSAGES = [
        'code.required' => 'Vui lòng nhập mã.',
        'code.max' => 'Mã tối đa 64 ký tự.',
        'code.unique' => 'Mã này đã được dùng.',
        'name.required' => 'Vui lòng nhập tên.',
        'name.max' => 'Tên tối đa 255 ký tự.',
    ];

    public function index(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);

        return view('rooms.index', [
            'rooms' => DB::table('rooms')->orderBy('code')->get(),
            'locations' => DB::table('locations')->orderBy('code')->get()->groupBy('room_id'),
        ]);
    }

    public function storeRoom(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', Rule::unique('rooms', 'code')],
            'name' => 'required|string|max:255',
        ], self::MESSAGES);

        $this->log($request, 'room', DB::table('rooms')->insertGetId($data), 'create', $data);

        return redirect()->route('rooms.index')->with('status', 'Đã thêm phòng '.$data['name'].'.');
    }

    public function storeLocation(Request $request, int $roomId)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        abort_unless(DB::table('rooms')->where('id', $roomId)->exists(), 404);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', Rule::unique('locations', 'code')->where('room_id', $roomId)],
            'name' => 'required|string|max:255',
        ], self::MESSAGES);

        $this->log($request, 'location', DB::table('locations')->insertGetId($data + ['room_id' => $roomId]), 'create', $data);

        return redirect()->route('rooms.index')->with('status', 'Đã thêm tủ '.$data['name'].'.');
    }

    public function rename(Request $request, string $kind, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $data = $request->validate(['name' => 'required|string|max:255'], self::MESSAGES);
        $row = DB::table($kind.'s')->where('id', $id)->first();
        abort_unless($row, 404);

        DB::table($kind.'s')->where('id', $id)->update($data);
        $this->log($request, $kind, $id, 'rename', ['before' => $row->name, 'after' => $data['name']]);

        return redirect()->route('rooms.index')->with('status', 'Đã đổi tên.');
    }

    public function toggle(Request $request, string $kind, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);

        $active = DB::transaction(function () use ($request, $kind, $id) {
            $row = DB::table($kind.'s')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            if ($row->is_active) {
                $this->assertUnused($kind === 'room'
                    ? DB::table('locations')->where('room_id', $id)->lockForUpdate()->pluck('id')
                    : collect([$id]));
            }
            DB::table($kind.'s')->where('id', $id)->update(['is_active' => !$row->is_active]);
            $this->log($request, $kind, $id, $row->is_active ? 'deactivate' : 'activate', []);

            return !$row->is_active;
        });

        return redirect()->route('rooms.index')->with('status', $active ? 'Đã dùng lại.' : 'Đã ngừng sử dụng.');
    }

    private function assertUnused(Collection $locationIds): void
    {
        $stocked = DB::table('stock_balances')->whereIn('location_id', $locationIds)
            ->where('use_state', '<>', 'retired')->where('quantity', '>', 0)->exists();
        if ($stocked) {
            throw ValidationException::withMessages(['room' => 'Còn thiết bị trong tủ. Chuyển sang tủ khác trước khi ngừng sử dụng.']);
        }

        $waiting = DB::table('borrow_request_items as bri')
            ->join('borrow_requests as br', 'br.id', '=', 'bri.request_id')
            ->whereIn('bri.source_location_id', $locationIds)
            ->whereIn('br.status', ['submitted', 'approved'])
            ->exists();
        if ($waiting) {
            throw ValidationException::withMessages(['room' => 'Còn phiếu đang chờ nhận từ tủ này.']);
        }
    }

    private function log(Request $request, string $type, int $id, string $action, array $details): void
    {
        ActivityLog::record($request->user()->id, $type, $id, $action, $details, now('UTC'));
    }
}
