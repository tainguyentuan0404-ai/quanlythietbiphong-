@extends('layout')
@section('title', 'Hồ sơ thất lạc')
@section('content')
<div class="heading">
    <h1>Theo dõi thiết bị thất lạc</h1>
    <a class="button" href="{{ route('maintenance.index') }}">Quay lại bảo trì</a>
</div>

<div class="summary-strip" style="--kpi-cols: 2" aria-label="Thống kê hồ sơ thất lạc">
    <div class="summary-item"><strong>{{ $totalCount }}</strong><span>Tổng hồ sơ</span></div>
    <div class="summary-item"><strong>{{ $openCount }}</strong><span>Đang xử lý</span></div>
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
            <button class="primary" type="submit">Lọc</button>
            <a class="button" href="{{ route('maintenance.loss-cases.index') }}">Đặt lại</a>
        </div>
    </form>

    <div class="scroll">
        <table class="table-cards">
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
                        <td data-label="Hồ sơ" class="code">#{{ $case->id }}</td>
                        <td data-label="Thiết bị"><span class="code">{{ $case->equipment_code }}</span><small>{{ $case->equipment_name }}</small></td>
                        <td data-label="Phiếu / người mượn"><a href="{{ route('borrowing.show', $case->request_id) }}">Phiếu #{{ $case->request_id }}</a><small @class(['borrower-name-staff' => ($case->borrower_role_code ?? null) === 'staff'])>{{ $case->borrower_name }}</small></td>
                        <td data-label="Thất lạc" class="num">{{ $case->quantity }}</td>
                        <td data-label="Tiến độ">
                            <span class="metric-inline"><span class="metric-pair">Thu hồi <strong>{{ $case->recovered_quantity }}</strong></span><span class="metric-pair">Ghi giảm <strong>{{ $case->written_off_quantity }}</strong></span><span class="metric-pair">Còn <strong>{{ $case->quantity - $case->recovered_quantity - $case->written_off_quantity }}</strong></span></span>
                        </td>
                        <td data-label="Trạng thái"><span @class(['tag', 'status-tag', 'tag-pending' => $case->status !== 'closed'])>{{ $case->status === 'closed' ? 'Đã xử lý' : 'Đang xử lý' }}</span></td>
                        <td><a class="button" href="{{ route('maintenance.loss-cases.show', $case->id) }}">{{ $case->status === 'closed' ? 'Xem hồ sơ' : 'Xử lý hồ sơ' }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state"><strong>Chưa có hồ sơ thất lạc phù hợp</strong></div></td></tr>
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
