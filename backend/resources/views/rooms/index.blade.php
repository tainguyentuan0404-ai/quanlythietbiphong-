@extends('layout')
@section('title', 'Phòng và tủ')
@section('content')
<div class="heading"><h1>Phòng và tủ</h1></div>
<section class="panel">
    <h2>Thêm phòng</h2>
    <form class="filters" method="post" action="{{ route('rooms.store') }}">
        @csrf
        <label>Mã phòng<input name="code" maxlength="64" required></label>
        <label>Tên phòng<input name="name" maxlength="255" required></label>
        <div class="filter-actions"><button class="primary" type="submit">Thêm phòng</button></div>
    </form>
</section>
@foreach($rooms as $room)
<section class="panel">
    <div class="heading">
        <div><h2>{{ $room->name }}</h2><span class="code">{{ $room->code }}</span> @unless($room->is_active)<span class="tag tag-warn">Ngừng sử dụng</span>@endunless</div>
        <div class="heading-actions">
            <details class="inline-edit">
                <summary class="button">Đổi tên</summary>
                <form method="post" action="{{ route('rooms.rename', ['room', $room->id]) }}">
                    @csrf
                    <input name="name" value="{{ $room->name }}" maxlength="255" aria-label="Tên phòng {{ $room->code }}" required>
                    <button type="submit">Lưu</button>
                </form>
            </details>
            <form method="post" action="{{ route('rooms.toggle', ['room', $room->id]) }}" @if($room->is_active) data-confirm="Ngừng sử dụng {{ $room->name }}?" @endif>@csrf<button type="submit">{{ $room->is_active ? 'Ngừng sử dụng' : 'Dùng lại' }}</button></form>
        </div>
    </div>
    <div class="scroll"><table class="table-cards">
        <thead><tr><th>Mã tủ</th><th>Tên tủ</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>
            @forelse($locations->get($room->id, []) as $location)
            <tr>
                <td data-label="Mã tủ"><span class="code">{{ $location->code }}</span></td>
                <td data-label="Tên tủ">{{ $location->name }}</td>
                <td data-label="Trạng thái">{{ $location->is_active ? 'Đang dùng' : 'Ngừng sử dụng' }}</td>
                <td>
                    <div class="row-actions">
                        <details class="inline-edit">
                            <summary class="button">Đổi tên</summary>
                            <form method="post" action="{{ route('rooms.rename', ['location', $location->id]) }}">
                                @csrf
                                <input name="name" value="{{ $location->name }}" maxlength="255" aria-label="Tên tủ {{ $location->code }}" required>
                                <button type="submit">Lưu</button>
                            </form>
                        </details>
                        <form method="post" action="{{ route('rooms.toggle', ['location', $location->id]) }}" @if($location->is_active) data-confirm="Ngừng sử dụng {{ $location->name }}?" @endif>@csrf<button type="submit">{{ $location->is_active ? 'Ngừng sử dụng' : 'Dùng lại' }}</button></form>
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="4">Chưa có tủ.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    <details class="inline-edit add-location">
        <summary class="button">Thêm tủ</summary>
        <form method="post" action="{{ route('rooms.locations.store', $room->id) }}">
            @csrf
            <input name="code" maxlength="64" placeholder="Mã tủ" aria-label="Mã tủ mới" required>
            <input name="name" maxlength="255" placeholder="Tên tủ" aria-label="Tên tủ mới" required>
            <button type="submit">Lưu</button>
        </form>
    </details>
</section>
@endforeach
@endsection
