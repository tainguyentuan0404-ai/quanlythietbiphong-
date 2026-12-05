@extends('layout')
@section('title', 'Hồ sơ thất lạc')
@section('content')
<div class="heading">
    <div>
        <h1>Theo dõi thiết bị thất lạc</h1>
        <p class="muted">Cập nhật số lượng thu hồi hoặc ghi giảm; hồ sơ chỉ đóng khi toàn bộ số lượng đã được xử lý.</p>
    </div>
    <a class="button" href="{{ route('maintenance.index') }}">@include('partials.icon', ['name' => 'arrow-left'])<span>Quay lại bảo trì</span></a>
</div>

<div class="summary-grid" aria-label="Thống kê hồ sơ thất lạc">
    <div class="summary-card">
        <div class="summary-value">{{ $totalCount }}</div>
        <div class="summary-label">Tổng hồ sơ</div>
    </div>
    <div class="summary-card">
        <div class="summary-value">{{ $openCount }}</div>
        <div class="summary-label">Đang xử lý</div>
    </div>
</div>

<section class="panel">
    <form class="filters" method="get" action="{{ route('maintenance.loss-cases.index') }}">
        <label>Tìm kiếm
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Mã hồ sơ, phiếu, thiết bị, người mượn">
        </label>
        <label>Trạng thái
            <select name="status">
                <option value="">Tất cả</option>
                <option value="open" @selected(($filters['status'] ?? '') === 'open')>Đang xử lý</option>
                <option value="closed" @selected(($filters['status'] ?? '') === 'closed')>Đã xử lý</option>
            </select>
        </label>
        <div class="filter-actions">
            <button class="primary" type="submit">@include('partials.icon', ['name' => 'search'])<span>Lọc</span></button>
            <a class="button" href="{{ route('maintenance.loss-cases.index') }}">@include('partials.icon', ['name' => 'arrow-counterclockwise'])<span>Đặt lại</span></a>
        </div>
    </form>

    <div class="scroll">
        <table>
            <thead>
                <tr>
                    <th>Hồ sơ</th>
                    <th>Thiết bị</th>
                    <th>Phiếu / người mượn</th>
                    <th class="num">Thất lạc</th>
                    <th>Tiến độ</th>
                    <th>Trạng thái</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($lossCases as $case)
                    <tr>
                        <td class="code">#{{ $case->id }}<small>Dòng trả #{{ $case->return_item_id }}</small></td>
                        <td><span class="code">{{ $case->equipment_code }}</span><small>{{ $case->equipment_name }}</small></td>
                        <td><a href="{{ route('borrowing.show', $case->request_id) }}">Phiếu #{{ $case->request_id }}</a><small @class(['borrower-name-staff' => ($case->borrower_role_code ?? null) === 'staff'])>{{ $case->borrower_name }}</small></td>
                        <td class="num">{{ $case->quantity }}</td>
                        <td>
                            Thu hồi {{ $case->recovered_quantity }} · Ghi giảm {{ $case->written_off_quantity }}
                            <small>Còn {{ $case->quantity - $case->recovered_quantity - $case->written_off_quantity }}</small>
                        </td>
                        <td><span class="tag status-tag">{{ $case->status === 'closed' ? 'Đã xử lý' : 'Đang xử lý' }}</span></td>
                        <td><a class="button" href="{{ route('maintenance.loss-cases.show', $case->id) }}">{{ $case->status === 'closed' ? 'Xem hồ sơ' : 'Xử lý hồ sơ' }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><strong>Chưa có hồ sơ thất lạc phù hợp</strong><span class="muted">Hồ sơ được tạo khi nhân viên xác nhận có thiết bị bị mất trong lần trả.</span></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-summary">
        <span>Hiển thị {{ $lossCases->firstItem() ?? 0 }}–{{ $lossCases->lastItem() ?? 0 }} trong {{ $lossCases->total() }} hồ sơ</span>
        {{ $lossCases->links() }}
    </div>
</section>
@endsection
