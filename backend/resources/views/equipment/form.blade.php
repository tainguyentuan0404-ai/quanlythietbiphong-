@extends('layout')
@section('title', $equipment ? 'Sửa thông tin thiết bị' : 'Thêm loại thiết bị')
@section('content')
<p><a class="button" href="{{ $equipment ? '/equipment/'.$equipment->id : '/equipment' }}">Quay lại</a></p>
<section class="panel narrow">
    <h1>@yield('title')</h1>
    <form class="fields" method="post" action="{{ $equipment ? '/equipment/'.$equipment->id : '/equipment' }}">
        @csrf
        @if($equipment)@method('PATCH')@endif
        @include('equipment._fields', [
            'equipment' => $equipment,
            'token' => $token,
            'locations' => $locations ?? collect(),
            'fieldIdPrefix' => 'equipment-form-',
            'autofocusName' => true,
        ])
        <button class="primary" type="submit">Lưu thiết bị</button>
    </form>
</section>
@endsection
