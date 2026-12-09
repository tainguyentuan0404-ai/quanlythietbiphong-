@extends('layouts.borrower')
@section('title', $equipment->name)
@section('content')
<div class="page-narrow">
<div class="heading">
    <h1>Thông số thiết bị</h1>
    <a class="button" href="{{ route('borrower.home') }}">Về danh sách thiết bị</a>
</div>
<section class="panel">
    @include('borrower._equipment-detail')
</section>
</div>
@endsection
