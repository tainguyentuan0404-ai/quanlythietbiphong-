<?php

namespace App\Http\Controllers;

use App\Support\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController
{
    private const MESSAGES = [
        'name.required' => 'Nhập tên nhóm.',
        'name.string' => 'Tên nhóm không hợp lệ.',
        'name.max' => 'Tên nhóm tối đa 120 ký tự.',
        'name.unique' => 'Đã có nhóm cùng tên.',
        'target_id.required' => 'Chọn nhóm nhận thiết bị.',
        'target_id.integer' => 'Nhóm nhận không hợp lệ.',
    ];

    public function index(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);

        return view('categories.index', [
            'categories' => DB::table('equipment_categories as c')
                ->leftJoin('equipment_types as e', 'e.category_id', '=', 'c.id')
                ->groupBy('c.id', 'c.name', 'c.is_active')
                ->orderBy('c.name')
                ->get(['c.id', 'c.name', 'c.is_active', DB::raw('COUNT(e.id) as type_count')]),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $data = $this->validateName($request);
        $this->log($request, DB::table('equipment_categories')->insertGetId($data), 'create', $data);

        return redirect()->route('categories.index')->with('status', 'Đã thêm nhóm '.$data['name'].'.');
    }

    public function rename(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $category = DB::table('equipment_categories')->find($id);
        abort_unless($category, 404);
        $data = $this->validateName($request, $id);
        DB::table('equipment_categories')->where('id', $id)->update($data);
        $this->log($request, $id, 'rename', ['before' => $category->name, 'after' => $data['name']]);

        return redirect()->route('categories.index')->with('status', 'Đã đổi tên nhóm.');
    }

    public function toggle(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        $active = DB::transaction(function () use ($request, $id) {
            $category = DB::table('equipment_categories')->where('id', $id)->lockForUpdate()->first();
            abort_unless($category, 404);
            DB::table('equipment_categories')->where('id', $id)->update(['is_active' => !$category->is_active]);
            $this->log($request, $id, $category->is_active ? 'deactivate' : 'activate', []);

            return !$category->is_active;
        });

        return redirect()->route('categories.index')->with('status', $active ? 'Đã dùng lại nhóm.' : 'Đã ngừng sử dụng nhóm.');
    }

    public function merge(Request $request, int $id)
    {
        abort_unless($request->user()->canManageEquipment(), 403);
        abort_unless(DB::table('equipment_categories')->where('id', $id)->exists(), 404);
        $targetId = (int) $request->validate(['target_id' => 'required|integer'], self::MESSAGES)['target_id'];

        [$source, $target, $moved] = DB::transaction(function () use ($request, $id, $targetId) {
            $rows = DB::table('equipment_categories')->whereIn('id', [$id, $targetId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $rows->get($id);
            $target = $rows->get($targetId);
            abort_unless($source, 404);
            if ($targetId === $id || !$target || !$target->is_active) {
                throw ValidationException::withMessages(['target_id' => 'Chọn một nhóm khác đang sử dụng.']);
            }
            $moved = DB::table('equipment_types')->where('category_id', $id)->update(['category_id' => $targetId]);
            DB::table('equipment_categories')->where('id', $id)->delete();
            $this->log($request, $targetId, 'merge', ['source_id' => $id, 'source' => $source->name, 'target' => $target->name, 'moved' => $moved]);

            return [$source->name, $target->name, $moved];
        }, 3);

        return redirect()->route('categories.index')->with('status', "Đã gộp {$source} vào {$target}, chuyển {$moved} loại thiết bị.");
    }

    private function validateName(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('equipment_categories', 'name')->ignore($ignoreId)],
        ], self::MESSAGES);
    }

    private function log(Request $request, int $id, string $action, array $details): void
    {
        ActivityLog::record($request->user()->id, 'equipment_category', $id, $action, $details, now('UTC'));
    }
}
