@extends('layout')
@section('title', 'Thiết bị phòng thực hành')
@section('content')
@php
    $canManage = auth()->user()->canManageEquipment();
    $modalOpen = $canManage && (session('_equipment_modal') === 'create' || ($errors->any() && old('create_mode') === 'modal'));
@endphp
<div class="heading">
    <h1>Thiết bị phòng thực hành</h1>
    @if($canManage)
        <div class="heading-actions">
            <a class="button" href="{{ route('equipment.qr.print', array_filter(['q' => request('q'), 'room' => request('room'), 'category' => request('category')])) }}">@include('partials.icon', ['name' => 'printer'])<span>In tem QR</span></a>
            <a class="button primary" href="/equipment/create" data-open-equipment-modal="equipment-create-dialog">Thêm loại thiết bị</a>
        </div>
    @endif
</div>
<section class="panel equipment-panel">
    <div class="equipment-panel-head">
        <h2>Tồn thiết bị theo vị trí</h2>
        <span class="equipment-types-count">{{ $summary['types'] }} loại</span>
    </div>
    <div class="equipment-summary-inline" role="region" aria-label="Tóm tắt tồn kho">
        <span class="equipment-summary-metric is-ready">Sẵn sàng: <strong>{{ $summary['ready'] }}</strong> chiếc</span>
        <span class="equipment-summary-metric">Đang mượn: <strong>{{ $summary['loaned'] }}</strong> chiếc</span>
        <span class="equipment-summary-metric">Bảo trì: <strong>{{ $summary['maintenance'] }}</strong> chiếc</span>
    </div>
    <form class="filters equipment-filters" method="get" action="/equipment">
        <label>Tìm thiết bị<input type="search" name="q" value="{{ request('q') }}" placeholder="Mã, tên hoặc mã QR"></label>
        <label>Phòng<select name="room">
            <option value="">Tất cả phòng</option>
            @foreach($rooms as $room)<option value="{{ $room->id }}" @selected(request('room') == $room->id)>{{ $room->name }}</option>@endforeach
        </select></label>
        <label>Nhóm<select name="category">
            <option value="">Tất cả nhóm</option>
            @foreach($filterCategories as $category)<option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>@endforeach
        </select></label>
        <div class="filter-actions">
            <button class="primary" type="submit">Lọc</button>
            <a class="button" href="/equipment">Đặt lại</a>
        </div>
    </form>
    @include('equipment.stock', ['showType' => true])
    @if($rows->total() > 0)
        <div class="pagination-summary">
            <span>Hiển thị {{ $rows->firstItem() }}–{{ $rows->lastItem() }} trong {{ $rows->total() }} loại thiết bị</span>
            {{ $rows->links() }}
        </div>
    @endif
</section>
@if($canManage)
    <dialog id="equipment-create-dialog" class="equipment-modal" data-equipment-dialog aria-labelledby="equipment-modal-title" @if($modalOpen) open data-initial-open="1" @endif>
        <div class="equipment-modal-card">
            <div class="equipment-modal-head">
                <h2 id="equipment-modal-title">Thêm loại thiết bị</h2>
                <button type="button" class="equipment-modal-close" data-close-equipment-modal aria-label="Đóng hộp thoại">
                    @include('partials.icon', ['name' => 'x-lg', 'size' => 16])
                </button>
            </div>
            <form class="fields equipment-modal-form" method="post" action="/equipment" data-equipment-modal-form>
                @csrf
                <input type="hidden" name="create_mode" value="modal">
                <input type="hidden" name="return_q" value="{{ request('q') }}">
                <input type="hidden" name="return_room" value="{{ request('room') }}">
                <input type="hidden" name="return_category" value="{{ request('category') }}">
                @include('equipment._fields', [
                    'equipment' => null,
                    'token' => $createToken,
                    'locations' => $locations,
                    'fieldIdPrefix' => 'equipment-modal-',
                    'autofocusName' => false,
                ])
                @error('token')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                <div class="equipment-modal-actions">
                    <button class="primary" type="submit" data-equipment-modal-submit>Lưu thiết bị</button>
                    <button type="button" class="button" data-close-equipment-modal>Hủy</button>
                </div>
            </form>
        </div>
    </dialog>
    <script src="/equipment-modal.js?v={{ filemtime(public_path('equipment-modal.js')) }}" defer></script>
@endif
@endsection
