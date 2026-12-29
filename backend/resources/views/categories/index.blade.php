@extends('layout')
@section('title', 'Nhóm thiết bị')
@section('content')
<div class="heading"><h1>Nhóm thiết bị</h1></div>
<section class="panel">
    <h2>Thêm nhóm</h2>
    <form class="filters" method="post" action="{{ route('categories.store') }}">
        @csrf
        <label>Tên nhóm<input name="name" maxlength="120" required></label>
        <div class="filter-actions"><button class="primary" type="submit">Thêm nhóm</button></div>
    </form>
</section>
<section class="panel">
    <div class="scroll"><table class="table-cards">
        <thead><tr><th>Tên nhóm</th><th class="num">Số loại thiết bị</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>
            @forelse($categories as $category)
            @php $targets = $categories->filter(fn ($other) => $other->is_active && $other->id !== $category->id); @endphp
            <tr>
                <td data-label="Tên nhóm">{{ $category->name }}</td>
                <td class="num" data-label="Số loại thiết bị"><a href="/equipment?category={{ $category->id }}">{{ $category->type_count }}</a></td>
                <td data-label="Trạng thái">{{ $category->is_active ? 'Đang dùng' : 'Ngừng sử dụng' }}</td>
                <td>
                    <div class="row-actions">
                        <details class="inline-edit" name="category-{{ $category->id }}">
                            <summary class="button">Đổi tên</summary>
                            <form method="post" action="{{ route('categories.rename', $category->id) }}">
                                @csrf
                                <input name="name" value="{{ $category->name }}" maxlength="120" aria-label="Tên nhóm {{ $category->name }}" required>
                                <button type="submit">Lưu</button>
                            </form>
                        </details>
                        @if($targets->isNotEmpty())
                        <details class="inline-edit" name="category-{{ $category->id }}">
                            <summary class="button">Gộp</summary>
                            <form method="post" action="{{ route('categories.merge', $category->id) }}" data-confirm="Gộp {{ $category->name }} vào nhóm đã chọn? Nhóm {{ $category->name }} sẽ bị xóa.">
                                @csrf
                                <select name="target_id" aria-label="Gộp {{ $category->name }} vào nhóm" required>
                                    <option value="">Chọn nhóm nhận</option>
                                    @foreach($targets as $target)<option value="{{ $target->id }}">{{ $target->name }}</option>@endforeach
                                </select>
                                <button type="submit">Gộp</button>
                            </form>
                        </details>
                        @endif
                        <form method="post" action="{{ route('categories.toggle', $category->id) }}" @if($category->is_active) data-confirm="Ngừng sử dụng {{ $category->name }}?" @endif>@csrf<button type="submit">{{ $category->is_active ? 'Ngừng sử dụng' : 'Dùng lại' }}</button></form>
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="4">Chưa có nhóm.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>
@endsection
