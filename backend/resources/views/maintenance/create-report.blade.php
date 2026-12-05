@php
    $maintenanceRoutePrefix = $maintenanceRoutePrefix ?? 'maintenance.';
    $useBorrowerLayout = $useBorrowerLayout ?? !auth()->user()->canManageEquipment();
@endphp
@extends($useBorrowerLayout ? 'layouts.borrower' : 'layout')
@section('title', 'Báo hỏng thiết bị')
@section('content')
<div class="heading">
    <div>
        <h1>Báo hỏng thiết bị</h1>
        <p class="muted">Chọn thiết bị, số lượng bị hỏng và mô tả sự cố.</p>
    </div>
    <a class="button" href="{{ route($maintenanceRoutePrefix . 'index') }}">@include('partials.icon', ['name' => 'arrow-left'])<span>Quay lại danh sách</span></a>
</div>

@php
    $selectedSource = (string) old('source', '');
    $selectedMax = null;
    $selectedHandoverRequestId = null;
    foreach ($stockBalances as $balance) {
        if ($selectedSource === 'stock:'.$balance->id) {
            $selectedMax = (int) $balance->quantity;
            break;
        }
    }
    if ($selectedMax === null) {
        foreach ($handoverItems as $item) {
            if ($selectedSource === 'handover:'.$item->id) {
                $selectedMax = (int) $item->reportable_quantity;
                $selectedHandoverRequestId = (int) $item->request_id;
                break;
            }
        }
    }
    if ($selectedMax === null) {
        foreach ($returnItems as $item) {
            if ($selectedSource === 'return:'.$item->id) {
                $selectedMax = (int) $item->reportable_quantity;
                break;
            }
        }
    }
    $hasNoSources = $stockBalances->isEmpty() && $handoverItems->isEmpty() && $returnItems->isEmpty();
@endphp

<form class="panel borrowing-form damage-report-form" method="post" action="{{ route($maintenanceRoutePrefix . 'reports.store') }}" aria-label="Gửi báo cáo hư hỏng" data-damage-report-form>
    @csrf
    <input type="hidden" name="submission_token" value="{{ old('submission_token', $submissionToken) }}">

    <div class="damage-report-row">
        <div class="damage-source-field">
            <label for="damage-source">Thiết bị</label>
            <select id="damage-source" name="source" required data-damage-source>
                <option value="">Chọn thiết bị</option>
                @if($stockBalances->isNotEmpty())
                    <optgroup label="Thiết bị tại kho">
                        @foreach($stockBalances as $balance)
                            <option value="stock:{{ $balance->id }}" data-source-type="stock" data-max="{{ (int) $balance->quantity }}" @selected($selectedSource === 'stock:'.$balance->id)>
                                {{ $balance->equipment_code }} · {{ $balance->equipment_name }} — {{ $balance->room_name }} / {{ $balance->location_name }}
                            </option>
                        @endforeach
                    </optgroup>
                @endif
                @if($handoverItems->isNotEmpty())
                    <optgroup label="Thiết bị đang mượn">
                        @foreach($handoverItems as $item)
                            <option value="handover:{{ $item->id }}" data-source-type="handover" data-max="{{ (int) $item->reportable_quantity }}" data-request-id="{{ $item->request_id }}" @selected($selectedSource === 'handover:'.$item->id)>
                                {{ $item->equipment_code }} · {{ $item->equipment_name }} — Phiếu #{{ $item->request_id }}
                            </option>
                        @endforeach
                    </optgroup>
                @endif
                @if($returnItems->isNotEmpty())
                    <optgroup label="Thiết bị hỏng khi trả">
                        @foreach($returnItems as $item)
                            <option value="return:{{ $item->id }}" data-source-type="return" data-max="{{ (int) $item->reportable_quantity }}" data-request-id="{{ $item->request_id }}" @selected($selectedSource === 'return:'.$item->id)>
                                {{ $item->equipment_code }} · {{ $item->equipment_name }} — Phiếu #{{ $item->request_id }}
                            </option>
                        @endforeach
                    </optgroup>
                @endif
            </select>
            <small class="damage-return-reminder" data-damage-return-reminder @if($selectedHandoverRequestId === null) hidden @endif>{{ $selectedHandoverRequestId !== null ? 'Sau khi báo hỏng, bạn vẫn cần trả thiết bị theo phiếu #'.$selectedHandoverRequestId : '' }}</small>
        </div>

        <div class="damage-quantity-field">
            <label for="damage-quantity">Số lượng hỏng</label>
            <input id="damage-quantity" type="number" name="quantity" min="1" max="4294967295" step="1" value="{{ old('quantity', 1) }}" required data-damage-quantity @if($errors->has('quantity')) aria-invalid="true" aria-describedby="damage-quantity-error" @endif>
            <small class="damage-max-hint" data-damage-max-hint @if($selectedMax === null) hidden @endif>{{ $selectedMax !== null ? 'Tối đa '.$selectedMax.' chiếc' : '' }}</small>
            <p id="damage-quantity-error" class="field-error" role="alert" data-damage-quantity-error @if(!$errors->has('quantity')) hidden @endif>{{ $errors->first('quantity') }}</p>
        </div>
    </div>

    @if($hasNoSources)
        <p class="empty-state">Hiện không có thiết bị thuộc phạm vi của bạn để chọn báo hỏng.</p>
    @endif

    <div class="damage-description-field">
        <label for="damage-description">Mô tả sự cố</label>
        <textarea id="damage-description" name="description" rows="3" maxlength="5000" required @if($errors->has('description')) aria-invalid="true" @endif>{{ old('description') }}</textarea>
    </div>

    <div class="borrowing-form-actions">
        <button class="primary" type="submit" @disabled($hasNoSources)>@include('partials.icon', ['name' => 'send'])<span>Gửi báo hỏng</span></button>
        <a class="button" href="{{ route($maintenanceRoutePrefix . 'index') }}">Hủy</a>
    </div>
</form>
<script src="/damage-report.js?v={{ filemtime(public_path('damage-report.js')) }}" defer></script>
@endsection
