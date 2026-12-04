@extends('layout')
@section('title', 'Đăng ký mượn thiết bị')
@section('content')
<div class="heading">
    <div>
        <h1>Đăng ký mượn thiết bị</h1>
        <p class="muted">Chọn thiết bị, vị trí lấy và số lượng. Tồn kho chỉ được kiểm tra, không bị trừ khi gửi phiếu.</p>
    </div>
    <a class="button" href="{{ route('borrowing.index') }}">Quay lại danh sách</a>
</div>

<form class="panel borrowing-form" id="borrowing-form" method="post" action="{{ route('borrowing.store') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div class="borrowing-schedule">
        <label>Thời gian nhận
            <input type="datetime-local" name="pickup_at" value="{{ old('pickup_at') }}" required>
        </label>
        <label>Thời gian dự kiến trả
            <input type="datetime-local" name="due_at" value="{{ old('due_at') }}" required>
        </label>
        <label>Mục đích mượn
            <select name="purpose" required>
                <option value="">Chọn mục đích</option>
                <option value="teaching" @selected(old('purpose') === 'teaching')>Dạy học</option>
                <option value="practice" @selected(old('purpose') === 'practice')>Thực hành</option>
            </select>
        </label>
    </div>

    <div class="heading borrowing-items-heading">
        <div>
            <h2>Thiết bị cần mượn</h2>
            <p class="muted">Có thể thêm nhiều loại thiết bị. Mỗi loại và vị trí chỉ được khai báo một lần trong phiếu.</p>
        </div>
        <button class="button" type="button" id="add-borrow-item">Thêm thiết bị</button>
    </div>

    <div class="borrowing-item-list" id="borrow-item-list"></div>
    <template id="borrow-item-template">
        <div class="panel borrowing-item-row">
            <label>Loại thiết bị
                <select class="equipment-choice" name="items[__INDEX__][equipment_type_id]" required>
                    <option value="">Chọn thiết bị</option>
                    @foreach($equipmentTypes as $equipment)
                        <option value="{{ $equipment->id }}">{{ $equipment->code }} · {{ $equipment->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Phòng / vị trí lấy
                <select class="location-choice" name="items[__INDEX__][source_location_id]" required>
                    <option value="" data-label="Chọn vị trí">Chọn vị trí</option>
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" data-label="{{ $location->room_name }} / {{ $location->name }}">
                            {{ $location->room_name }} / {{ $location->name }}
                        </option>
                    @endforeach
                </select>
                <small class="available-count" aria-live="polite">Chọn thiết bị và vị trí để xem số lượng sẵn sàng.</small>
            </label>
            <label>Số lượng
                <input class="quantity-choice" type="number" name="items[__INDEX__][quantity]" min="1" step="1" value="1" required>
            </label>
            <button class="button remove-borrow-item" type="button">Xóa dòng</button>
        </div>
    </template>

    <label class="purpose-confirmation">
        <span>
            <input type="checkbox" name="purpose_confirmed" value="1" @checked(old('purpose_confirmed')) required>
            Tôi xác nhận mục đích mượn đã khai báo là chính xác.
        </span>
    </label>

    @if($equipmentTypes->isEmpty())
        <p class="hint">Hiện không có loại thiết bị nào đang hoạt động để đăng ký mượn.</p>
    @elseif($locations->isEmpty())
        <p class="hint">Hiện không có vị trí đang hoạt động để nhận thiết bị.</p>
    @endif

    <div class="borrowing-form-actions">
        <button class="primary" id="borrowing-submit" type="submit">Gửi phiếu đăng ký</button>
        <a href="{{ route('borrowing.index') }}">Hủy</a>
    </div>
    <p id="borrowing-submit-status" class="muted" role="status" aria-live="polite" hidden>Đang gửi phiếu, vui lòng chờ...</p>
</form>

<script>
(() => {
    const form = document.getElementById('borrowing-form');
    const submitButton = document.getElementById('borrowing-submit');
    const submitStatus = document.getElementById('borrowing-submit-status');
    const availability = @json($availability);
    const initialItems = @json($initialItems);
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

        row.querySelector('.available-count').textContent = equipmentId && locationId
            ? `Tại vị trí đã chọn còn ${count} chiếc sẵn sàng.`
            : 'Chọn thiết bị và vị trí để xem số lượng sẵn sàng.';
    }

    function addRow(item = {}) {
        const fragment = template.content.cloneNode(true);
        const row = fragment.querySelector('.borrowing-item-row');
        row.querySelectorAll('[name]').forEach((field) => {
            field.name = field.name.replace('__INDEX__', String(nextIndex));
        });
        nextIndex += 1;
        row.querySelector('.equipment-choice').value = item.equipment_type_id ?? '';
        row.querySelector('.location-choice').value = item.source_location_id ?? '';
        row.querySelector('.quantity-choice').value = item.quantity ?? 1;
        list.appendChild(fragment);
        updateAvailability(list.lastElementChild);
    }

    list.addEventListener('change', (event) => {
        const row = event.target.closest('.borrowing-item-row');
        if (row && (event.target.matches('.equipment-choice') || event.target.matches('.location-choice'))) {
            updateAvailability(row);
        }
    });

    list.addEventListener('click', (event) => {
        const removeButton = event.target.closest('.remove-borrow-item');
        if (!removeButton) return;
        removeButton.closest('.borrowing-item-row').remove();
        if (list.children.length === 0) addRow();
    });

    document.getElementById('add-borrow-item').addEventListener('click', () => addRow());
    form.addEventListener('submit', () => {
        submitButton.disabled = true;
        submitButton.textContent = 'Đang gửi...';
        form.setAttribute('aria-busy', 'true');
        submitStatus.hidden = false;
    });
    initialItems.forEach(addRow);
    if (initialItems.length === 0) addRow();
})();
</script>
@endsection
