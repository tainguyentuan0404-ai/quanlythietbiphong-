@extends('layouts.borrower')
@section('title', $equipment->name)
@section('content')
<div class="heading">
    <h1>Thông số thiết bị</h1>
    <a class="button" href="{{ route('borrower.home') }}">@include('partials.icon', ['name' => 'arrow-left'])<span>Về danh sách thiết bị</span></a>
</div>
<section class="panel">
    @include('borrower._equipment-detail')
</section>
@endsection
