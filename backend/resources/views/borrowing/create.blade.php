@php
    $borrowingRoutePrefix = $borrowingRoutePrefix ?? 'borrowing.';
    $useBorrowerLayout = $useBorrowerLayout ?? !auth()->user()->canManageEquipment();
    $editing = $editing ?? null;
    $defaults = $defaults ?? [];
    $field = fn ($name) => old($name, $defaults[$name] ?? '');
    $backUrl = $editing ? route($borrowingRoutePrefix . 'show', $editing->id) : route($borrowingRoutePrefix . 'index');
@endphp
@extends($useBorrowerLayout ? 'layouts.borrower' : 'layout')
@section('title', $editing ? 'Sửa phiếu mượn' : 'Đăng ký mượn thiết bị')
@section('content')
<div class="heading">
    <div>
        <h1>{{ $editing ? 'Sửa phiếu mượn #'.$editing->id : 'Đăng ký mượn thiết bị' }}</h1>
    </div>
    <a class="button" href="{{ $backUrl }}">@include('partials.icon', ['name' => 'arrow-left'])<span>{{ $editing ? 'Quay lại phiếu' : 'Quay lại danh sách' }}</span></a>
</div>
@if($repeatWarning ?? null)
    <p class="hint" role="status">{{ $repeatWarning }}</p>
@endif

<form class="panel borrowing-form" id="borrowing-form" method="post" action="{{ $editing ? route($borrowingRoutePrefix . 'update', $editing->id) : route($borrowingRoutePrefix . 'store') }}">
    @csrf
    @if($editing)
        @method('PATCH')
    @else
        <input type="hidden" name="token" value="{{ $token }}">
    @endif
    <div class="borrowing-schedule">
        <label>Thời gian nhận
            <input type="datetime-local" name="pickup_at"@error('pickup_at') aria-invalid="true"@enderror value="{{ $field('pickup_at') }}" required>
            @error('pickup_at')<span class="field-error" role="alert">{{ $message }}</span>@enderror
        </label>
        <label>Thời gian dự kiến trả
            <input type="datetime-local" name="due_at"@error('due_at') aria-invalid="true"@enderror value="{{ $field('due_at') }}" required>
            @error('due_at')<span class="field-error" role="alert">{{ $message }}</span>@enderror
        </label>
        <label>Mục đích mượn
            <select name="purpose"@error('purpose') aria-invalid="true"@enderror required>
                <option value="">Chọn mục đích</option>
                <option value="teaching" @selected($field('purpose') === 'teaching')>Dạy học</option>
                <option value="practice" @selected($field('purpose') === 'practice')>Thực hành</option>
            </select>
            @error('purpose')<span class="field-error" role="alert">{{ $message }}</span>@enderror
        </label>
    </div>
    <div class="borrowing-schedule">
        <label>Phòng sử dụng
            <select name="usage_room_id"@error('usage_room_id') aria-invalid="true"@enderror required>
                <option value="">Chọn phòng</option>
                @foreach($rooms as $room)
                    <option value="{{ $room->id }}" @selected((string) $field('usage_room_id') === (string) $room->id)>{{ $room->name }}</option>
                @endforeach
            </select>
            @error('usage_room_id')<span class="field-error" role="alert">{{ $message }}</span>@enderror
        </label>
        <label>Bắt đầu tiết
            <input type="datetime-local" name="session_start_at"@error('session_start_at') aria-invalid="true"@enderror value="{{ $field('session_start_at') }}" required>
            @error('session_start_at')<span class="field-error" role="alert">{{ $message }}</span>@enderror
        </label>
        <label>Kết thúc tiết
            <input type="datetime-local" name="session_end_at"@error('session_end_at') aria-invalid="true"@enderror value="{{ $field('session_end_at') }}" required>
            @error('session_end_at')<span class="field-error" role="alert">{{ $message }}</span>@enderror
        </label>
    </div>

    <div class="heading borrowing-items-heading">
        <h2>Thiết bị cần mượn</h2>
        <button class="button" type="button" id="add-borrow-item">@include('partials.icon', ['name' => 'plus-lg'])<span>Thêm thiết bị</span></button>
    </div>

    <div class="borrowing-item-list" id="borrow-item-list"></div>
    <template id="borrow-item-template">
        <div class="panel borrowing-item-row">
            <label class="borrowing-field-equipment">Loại thiết bị
                <select class="equipment-choice" name="items[__INDEX__][equipment_type_id]">
                    <option value="">Chọn thiết bị</option>
                    @foreach($equipmentTypes as $equipment)
                        <option value="{{ $equipment->id }}">{{ $equipment->code }} - {{ $equipment->name }}</option>
                    @endforeach
                </select>
                <span class="field-error" data-field-error="equipment_type_id" hidden></span>
            </label>
            <label class="borrowing-field-location">Phòng / vị trí lấy
                <select class="location-choice" name="items[__INDEX__][source_location_id]">
                    <option value="" data-label="Chọn vị trí">Chọn vị trí</option>
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" data-label="{{ $location->room_name }} / {{ $location->name }}">
                            {{ $location->room_name }} / {{ $location->name }}
                        </option>
                    @endforeach
                </select>
                <span class="field-error" data-field-error="source_location_id" hidden></span>
            </label>
            <label class="borrowing-field-quantity">Số lượng
                <input class="quantity-choice" type="number" name="items[__INDEX__][quantity]" min="1" step="1" value="1">
                <span class="field-error" data-field-error="quantity" hidden></span>
            </label>
            <small class="available-count" aria-live="polite" hidden></small>
        </div>
    </template>

    <label class="purpose-confirmation">
        <span>
            <input type="checkbox" name="purpose_confirmed"@error('purpose_confirmed') aria-invalid="true"@enderror value="1" @checked(old('purpose_confirmed')) required>
            Tôi xác nhận mục đích mượn đã khai báo là chính xác.
        </span>
        @error('purpose_confirmed')<span class="field-error" role="alert">{{ $message }}</span>@enderror
    </label>

    @if($equipmentTypes->isEmpty())
        <p class="hint">Hiện không có loại thiết bị nào đang hoạt động để đăng ký mượn.</p>
    @elseif($locations->isEmpty())
        <p class="hint">Hiện không có vị trí đang hoạt động để nhận thiết bị.</p>
    @endif

    <div class="borrowing-form-actions">
        <button class="primary" id="borrowing-submit" type="submit">@include('partials.icon', ['name' => $editing ? 'check2-all' : 'send'])<span>{{ $editing ? 'Lưu thay đổi' : 'Gửi phiếu đăng ký' }}</span></button>
        <a class="button" href="{{ $backUrl }}">Hủy</a>
    </div>
    <p id="borrowing-submit-status" class="muted" role="status" aria-live="polite" hidden>{{ $editing ? 'Đang lưu thay đổi, vui lòng chờ...' : 'Đang gửi phiếu, vui lòng chờ...' }}</p>
</form>

<script>
(() => {
    const form = document.getElementById('borrowing-form');
    const submitButton = document.getElementById('borrowing-submit');
    const submitLabel = submitButton.querySelector('span');
    const submitText = submitLabel ? submitLabel.textContent : '';
    const submitStatus = document.getElementById('borrowing-submit-status');
    const availability = @json($availability);
    const initialItems = @json($initialItems);
    const fieldErrors = @json($errors->getMessages());
    const list = document.getElementById('borrow-item-list');
    const template = document.getElementById('borrow-item-template');
    let nextIndex = 0;

    function updateAvailability(row) {
        const equipmentId = row.querySelector('.equipment-choice').value;
        const locationSelect = row.querySelector('.location-choice');
        const locationId = locationSelect.value;
        const key = `${equipmentId}:${locationId}`;
        const count = Object.prototype.hasOwnProperty.call(availability, key) ? availability[key] : 0;

        Array.from(locationSelect.options).forEach((option) => {
            const label = option.dataset.label;
            if (!label || !option.value || !equipmentId) {
                if (label) option.textContent = label;
                return;
            }
            const optionKey = `${equipmentId}:${option.value}`;
            const optionCount = Object.prototype.hasOwnProperty.call(availability, optionKey) ? availability[optionKey] : 0;
            option.textContent = `${label} — Sẵn sàng: ${optionCount}`;
        });

        const availableCount = row.querySelector('.available-count');
        availableCount.hidden = !(equipmentId && locationId);
        availableCount.textContent = availableCount.hidden ? '' : `Tại vị trí đã chọn còn ${count} chiếc sẵn sàng.`;
    }

    function isEmptyRow(row) {
        const eq = row.querySelector('.equipment-choice').value;
        const loc = row.querySelector('.location-choice').value;
        const qty = row.querySelector('.quantity-choice').value.trim();
        return eq === '' && loc === '' && (qty === '' || qty === '1');
    }

    function syncRowConstraints() {
        const rows = Array.from(list.children);
        const hasNonEmpty = rows.some((row) => !isEmptyRow(row));
        rows.forEach((row, index) => {
            const mustRequire = !isEmptyRow(row) || (!hasNonEmpty && index === 0);
            const eq = row.querySelector('.equipment-choice');
            const loc = row.querySelector('.location-choice');
            const qty = row.querySelector('.quantity-choice');
            eq.required = mustRequire;
            loc.required = mustRequire;
            qty.required = mustRequire;
            if (mustRequire) {
                qty.setAttribute('min', '1');
            } else {
                qty.removeAttribute('min');
            }
        });
    }

    function applyRowErrors(row, rowIndex) {
        if (!fieldErrors || Array.isArray(fieldErrors)) return;
        [
            ['equipment_type_id', '.equipment-choice'],
            ['source_location_id', '.location-choice'],
            ['quantity', '.quantity-choice'],
        ].forEach(([fieldKey, selector]) => {
            const msgs = fieldErrors[`items.${rowIndex}.${fieldKey}`];
            const errorEl = row.querySelector(`[data-field-error="${fieldKey}"]`);
            const control = row.querySelector(selector);
            if (Array.isArray(msgs) && msgs.length > 0 && errorEl && control) {
                errorEl.textContent = msgs[0];
                errorEl.hidden = false;
                control.setAttribute('aria-invalid', 'true');
            }
        });
    }

    function addRow(item = {}, explicitIndex = null) {
        const fragment = template.content.cloneNode(true);
        const row = fragment.querySelector('.borrowing-item-row');
        const rowIndex = explicitIndex !== null ? Number(explicitIndex) : nextIndex;
        nextIndex = Math.max(nextIndex, rowIndex + 1);
        row.querySelectorAll('[name]').forEach((field) => {
            field.name = field.name.replace('__INDEX__', String(rowIndex));
        });
        row.querySelector('.equipment-choice').value = item.equipment_type_id ?? '';
        row.querySelector('.location-choice').value = item.source_location_id ?? '';
        row.querySelector('.quantity-choice').value = Object.prototype.hasOwnProperty.call(item, 'quantity')
            ? (item.quantity ?? '')
            : 1;
        applyRowErrors(row, rowIndex);
        list.appendChild(fragment);
        updateAvailability(list.lastElementChild);
        syncRowConstraints();
    }

    function clearControlError(target) {
        target.removeAttribute('aria-invalid');
        const errorEl = target.closest('label')?.querySelector('[data-field-error]');
        if (errorEl) {
            errorEl.textContent = '';
            errorEl.hidden = true;
        }
    }

    list.addEventListener('change', (event) => {
        const row = event.target.closest('.borrowing-item-row');
        if (!row) return;
        clearControlError(event.target);
        if (event.target.matches('.equipment-choice') || event.target.matches('.location-choice')) {
            updateAvailability(row);
        }
        syncRowConstraints();
    });

    list.addEventListener('input', (event) => {
        if (event.target.matches('.quantity-choice')) {
            clearControlError(event.target);
            syncRowConstraints();
        }
    });

    document.getElementById('add-borrow-item').addEventListener('click', () => addRow());
    form.addEventListener('submit', (event) => {
        if (form.dataset.submitting === '1') {
            event.preventDefault();
            return;
        }
        form.dataset.submitting = '1';
        submitButton.disabled = true;
        if (submitLabel) {
            submitLabel.textContent = 'Đang gửi...';
        }
        form.setAttribute('aria-busy', 'true');
        submitStatus.hidden = false;
    });
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            delete form.dataset.submitting;
            submitButton.disabled = false;
            if (submitLabel) {
                submitLabel.textContent = submitText;
            }
            form.removeAttribute('aria-busy');
            submitStatus.hidden = true;
        }
    });
    const entries = Array.isArray(initialItems)
        ? initialItems.map((item, idx) => [String(idx), item])
        : Object.entries(initialItems || {});
    entries.forEach(([idx, item]) => addRow(item || {}, idx));
    if (entries.length === 0) addRow();
})();
</script>
@endsection
