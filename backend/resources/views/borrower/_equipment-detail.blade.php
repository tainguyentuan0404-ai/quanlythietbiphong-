@php $inDialog = request()->ajax(); @endphp
<div class="bp-equip-detail">
    <div class="equipment-modal-head">
        <h2 id="borrower-equipment-title">{{ $equipment->name }}</h2>
        @if($inDialog)
            <button type="button" class="equipment-modal-close" data-equipment-preview-close aria-label="Đóng hộp thoại">@include('partials.icon', ['name' => 'x-lg'])</button>
        @endif
    </div>
    <div class="bp-equip-detail-top">
        <div class="bp-equip-detail-media"><img src="{{ $equipment->image_url }}" alt="{{ $equipment->name }}"></div>
        <dl class="bp-equip-detail-facts">
            <dt>Mã</dt><dd class="bp-equip-code">{{ $equipment->code }}</dd>
            <dt>Nhóm</dt><dd>{{ $equipment->category ?: 'Chưa phân nhóm' }}</dd>
            <dt>Sẵn sàng</dt><dd><span class="bp-stock-pill {{ $availableQuantity > 0 ? 'is-ready' : 'is-empty' }}">{{ $availableQuantity > 0 ? 'Còn '.$availableQuantity.' chiếc' : 'Tạm hết sẵn sàng' }}</span></dd>
        </dl>
    </div>
    <h3 class="bp-equip-detail-label">Thông số kỹ thuật</h3>
    @if(trim((string) $equipment->specification) !== '')
        <p class="bp-equip-spec">{{ $equipment->specification }}</p>
    @else
        <p class="hint">Chưa có thông số kỹ thuật.</p>
    @endif
    <h3 class="bp-equip-detail-label">Còn sẵn sàng theo phòng / tủ</h3>
    @if($locations->isEmpty())
        <p class="hint">Hiện không có tủ nào còn thiết bị sẵn sàng.</p>
    @else
        <ul class="bp-equip-locations">
            @foreach($locations as $location)
                <li><span>{{ $location->room_name }} / {{ $location->location_name }}</span><strong>{{ (int) $location->quantity }}</strong></li>
            @endforeach
        </ul>
    @endif
    <div class="bp-equip-detail-actions">
        <a class="bp-select-btn" href="{{ route($borrowingRoutePrefix . 'create', ['equipment_type_id' => $equipment->id]) }}">@include('partials.icon', ['name' => 'arrow-right'])<span>Chọn mượn</span></a>
    </div>
</div>
