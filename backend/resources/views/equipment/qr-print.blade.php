@extends('layout')
@section('title', 'In tem QR')
@section('content')
<div class="heading no-print">
    <h1>In tem QR</h1>
    <a class="button" href="{{ isset($filter['equipment_type_id']) ? '/equipment/'.$filter['equipment_type_id'] : '/equipment' }}">@include('partials.icon', ['name' => 'arrow-left'])<span>Quay lại</span></a>
</div>
<section class="panel no-print">
    <form class="filters qr-print-form" method="get" action="{{ route('equipment.qr.print') }}">
        @foreach($filter as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <label>Số tem mỗi loại<input type="number" name="copies" min="1" max="24" value="{{ $copies }}" required></label>
        <div class="filter-actions">
            <button type="submit">@include('partials.icon', ['name' => 'arrow-counterclockwise'])<span>Cập nhật</span></button>
            @if($labels !== [])
                <button class="primary" type="button" data-print-report>@include('partials.icon', ['name' => 'printer'])<span>In tem ngay</span></button>
            @endif
        </div>
    </form>
    <p class="metric-inline qr-print-count"><span class="metric-pair"><strong>{{ $typeCount }}</strong> loại</span><span class="metric-pair"><strong>{{ count($labels) }}</strong> tem</span></p>
</section>
@if($labels === [])
    <section class="panel"><p class="hint">Không có loại thiết bị nào khớp bộ lọc.</p></section>
@else
    <div class="qr-sheet">
        @foreach($labels as $label)
            <article class="qr-label">
                @if($label['svg']){!! $label['svg'] !!}@else<span class="qr-label-missing">Mã QR quá dài</span>@endif
                <div class="qr-label-text">
                    <strong class="code">{{ $label['code'] }}</strong>
                    <span>{{ $label['name'] }}</span>
                    @if($label['place'])<small>{{ $label['place'] }}</small>@endif
                </div>
            </article>
        @endforeach
    </div>
@endif
<script src="/print-report.js?v={{ filemtime(public_path('print-report.js')) }}" defer></script>
@endsection
