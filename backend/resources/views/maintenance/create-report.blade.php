@php
    $maintenanceRoutePrefix = $maintenanceRoutePrefix ?? 'maintenance.';
    $useBorrowerLayout = $useBorrowerLayout ?? !auth()->user()->canManageEquipment();
@endphp
@extends($useBorrowerLayout ? 'layouts.borrower' : 'layout')
@section('title', 'Báo hỏng thiết bị')
@section('content')
<div class="page-narrow">
<div class="heading">
    <h1>Báo hỏng thiết bị</h1>
    <a class="button" href="{{ route($maintenanceRoutePrefix . 'index') }}">Quay lại danh sách</a>
</div>

@include('maintenance.partials.damage-form', [
    'stockBalances' => $stockBalances,
    'handoverItems' => $handoverItems,
    'returnItems' => $returnItems,
    'submissionToken' => $submissionToken,
    'maintenanceRoutePrefix' => $maintenanceRoutePrefix,
    'inPanel' => false,
])
</div>
<script src="/damage-report.js?v={{ filemtime(public_path('damage-report.js')) }}" defer></script>
@endsection
