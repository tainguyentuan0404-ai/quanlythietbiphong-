@php
    $borrowingRoutePrefix = $borrowingRoutePrefix ?? 'borrowing.';
    $maintenanceRoutePrefix = $maintenanceRoutePrefix ?? 'maintenance.';
@endphp
@extends('layouts.borrower')
@section('title', 'Mượn thiết bị')
@section('hero')
<section class="bp-hero">
    <div class="bp-hero-photo" aria-hidden="true"></div>
    <div class="bp-hero-wedge" aria-hidden="true"></div>
    <div class="bp-hero-inner">
        <h1>Mượn thiết bị</h1>
        <a class="bp-cta" href="{{ route($borrowingRoutePrefix . 'create') }}">@include('partials.icon', ['name' => 'journal-plus'])<span>Tạo phiếu mượn</span></a>
    </div>
</section>
@endsection
@section('content')
@php $hasFilter = $q !== '' || $category !== '' || $onlyReady; @endphp
<div class="bp-home-grid">
    <section class="bp-catalog-col" aria-labelledby="catalog-heading">
        <h2 id="catalog-heading" class="bp-section-title">Thiết bị có thể mượn</h2>
        <form class="bp-search-form" method="get" action="{{ route('borrower.home') }}">
            <div class="bp-search-field">
                @include('partials.icon', ['name' => 'search', 'size' => 15, 'class' => 'bp-search-icon'])
                <input type="search" name="q" value="{{ $q }}" placeholder="Tìm thiết bị theo tên hoặc mã" aria-label="Tìm thiết bị theo tên hoặc mã">
            </div>
            <select name="category" class="bp-search-select" aria-label="Nhóm thiết bị">
                <option value="">Tất cả nhóm</option>
                @foreach($categories as $categoryOption)
                    <option value="{{ $categoryOption }}" @selected($category === $categoryOption)>{{ $categoryOption }}</option>
                @endforeach
            </select>
            <label class="bp-search-check"><input type="checkbox" name="only_ready" value="1" @checked($onlyReady)><span>Chỉ hiện còn sẵn sàng</span></label>
            <button type="submit" class="bp-search-submit">@include('partials.icon', ['name' => 'search'])<span>Tìm</span></button>
            @if($hasFilter)
                <a class="bp-search-reset" href="{{ route('borrower.home') }}">@include('partials.icon', ['name' => 'arrow-counterclockwise'])<span>Xóa lọc</span></a>
            @endif
        </form>

        @if($equipmentTypes->isEmpty())
            <div class="bp-empty-box">
                <strong>{{ $hasFilter ? 'Không tìm thấy thiết bị phù hợp.' : 'Hiện chưa có thiết bị nào mở mượn.' }}</strong>
                <span>{{ $hasFilter ? 'Thử đổi từ khóa, nhóm thiết bị hoặc bỏ lọc còn sẵn sàng.' : 'Vui lòng liên hệ nhân viên phụ trách phòng thực hành.' }}</span>
            </div>
        @else
            <div class="bp-equip-grid{{ $equipmentTypes->count() >= 3 ? ' is-three-up' : '' }}">
                @foreach($equipmentTypes as $equipment)
                    <article class="bp-equip-card">
                        <div class="bp-equip-media">
                            <img src="{{ $equipment->image_url }}" alt="{{ $equipment->name }}">
                        </div>
                        <div class="bp-equip-body">
                            <h3 class="bp-equip-title">{{ $equipment->name }}</h3>
                            <div class="bp-equip-meta">
                                <span class="bp-equip-code">{{ $equipment->code }}</span>
                                <span class="bp-stock-pill {{ $equipment->available_quantity > 0 ? 'is-ready' : 'is-empty' }}">
                                    {{ $equipment->available_quantity > 0 ? 'Còn '.$equipment->available_quantity.' chiếc' : 'Tạm hết sẵn sàng' }}
                                </span>
                            </div>
                            <div class="bp-equip-actions">
                                <a class="bp-preview-btn" href="{{ route('borrower.equipment.show', $equipment->id) }}" data-equipment-preview-link aria-haspopup="dialog">@include('partials.icon', ['name' => 'info-circle'])<span>Xem thông số</span></a>
                                <a class="bp-select-btn" href="{{ route($borrowingRoutePrefix . 'create', ['equipment_type_id' => $equipment->id]) }}">@include('partials.icon', ['name' => 'arrow-right'])<span>Chọn mượn</span></a>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="pagination-summary">
                <span>Hiển thị {{ $equipmentTypes->firstItem() }}–{{ $equipmentTypes->lastItem() }} trong {{ $equipmentTypes->total() }} thiết bị</span>
                {{ $equipmentTypes->links() }}
            </div>
        @endif
    </section>

    <aside class="bp-requests-col" aria-labelledby="my-requests-heading">
        @if($dueAlerts->isNotEmpty())
            <section class="bp-due-alerts" aria-label="Phiếu cần trả">
                @foreach($dueAlerts as $alert)
                    <div class="bp-due-alert {{ $alert->is_overdue ? 'is-overdue' : 'is-soon' }}" role="{{ $alert->is_overdue ? 'alert' : 'status' }}">
                        @include('partials.icon', ['name' => $alert->is_overdue ? 'exclamation-triangle' : 'hourglass-split'])
                        <p>
                            <strong>{{ $alert->is_overdue ? 'Quá hạn trả' : 'Sắp đến hạn trả' }}</strong>
                            <a href="{{ route($borrowingRoutePrefix . 'show', $alert->id) }}">Phiếu #{{ $alert->id }}</a>
                            <span>{{ $alert->is_overdue ? 'Hạn '.$alert->due_at_label.', đã trễ '.$alert->overdue_duration.'.' : 'Hạn trả '.$alert->due_at_label.'.' }}</span>
                        </p>
                        <a class="bp-return-btn" href="{{ route($borrowingRoutePrefix . 'return.create', $alert->id) }}">@include('partials.icon', ['name' => 'send'])<span>Yêu cầu trả</span></a>
                    </div>
                @endforeach
            </section>
        @endif
        <div class="bp-requests-head">
            <h2 id="my-requests-heading" class="bp-section-title">Phiếu của tôi</h2>
            @if($totalRequestCount > 0)
                <a class="bp-view-all" href="{{ route($borrowingRoutePrefix . 'index') }}">@include('partials.icon', ['name' => 'files'])<span>Xem tất cả ({{ $totalRequestCount }})</span></a>
            @endif
        </div>
        @if($recentRequests->isEmpty())
            <div class="bp-empty-compact">
                <p>Bạn chưa có phiếu mượn</p>
            </div>
        @else
            <div class="bp-req-list">
                @foreach($recentRequests as $borrowRequest)
                    <article class="bp-req-card">
                        <div class="bp-req-head">
                            <a class="bp-req-title" href="{{ route($borrowingRoutePrefix . 'show', $borrowRequest->id) }}">Phiếu #{{ $borrowRequest->id }}</a>
                            <span class="bp-status-badge is-{{ $borrowRequest->badge_tone }}">{{ $borrowRequest->status_label }}</span>
                        </div>
                        <div class="bp-req-body">
                            <div class="bp-req-info">
                                <span>{{ $borrowRequest->summary_text }}</span>
                                <span class="bp-req-due">Hạn trả {{ $borrowRequest->due_at_label }}</span>
                            </div>
                            @if($borrowRequest->can_request_return)
                                <a class="bp-return-btn" href="{{ route($borrowingRoutePrefix . 'return.create', $borrowRequest->id) }}">@include('partials.icon', ['name' => 'send'])<span>Yêu cầu trả</span></a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
        <div class="bp-req-utility">
            <a href="{{ route($maintenanceRoutePrefix . 'index') }}">@include('partials.icon', ['name' => 'exclamation-triangle'])<span>Báo hỏng thiết bị</span></a>
        </div>
    </aside>
</div>
<dialog id="borrower-equipment-dialog" class="equipment-modal bp-equip-dialog" aria-labelledby="borrower-equipment-title">
    <div class="equipment-modal-card" data-equipment-preview-body></div>
</dialog>
<script src="/borrower-equipment-dialog.js?v={{ filemtime(public_path('borrower-equipment-dialog.js')) }}" defer></script>
@endsection
