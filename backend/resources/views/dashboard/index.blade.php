@extends('layout')
@section('title', 'Tổng quan')
@section('content')
<div class="heading">
    <div>
        <h1>Tổng quan</h1>
        <p class="muted">Theo dõi công việc đang chờ và lượt bàn giao thiết bị tháng {{ $monthLabel }}.</p>
    </div>
</div>

<section class="dashboard-kpi-grid" aria-label="Thống kê công việc đang chờ">
    @foreach($cards as $card)
        <a class="dashboard-kpi-card {{ $card['tone'] === 'warn' ? 'is-warn' : '' }}" href="{{ $card['url'] }}">
            <div class="dashboard-kpi-top">
                <span class="dashboard-kpi-icon" aria-hidden="true">@include('partials.icon', ['name' => $card['icon'], 'size' => 18])</span>
                <span class="dashboard-kpi-value">{{ $card['count'] }}</span>
            </div>
            <span class="dashboard-kpi-label">{{ $card['label'] }}</span>
        </a>
    @endforeach
</section>

<div class="dashboard-main-grid">
    <section class="panel dashboard-queue-panel" aria-labelledby="dashboard-queue-heading">
        <div class="heading dashboard-panel-head">
            <h2 id="dashboard-queue-heading" class="section-heading-with-icon">@include('partials.icon', ['name' => 'files'])<span>Phiếu chờ xử lý</span></h2>
            <a class="dashboard-panel-link" href="{{ route('borrowing.index') }}"><span>Xem tất cả</span>@include('partials.icon', ['name' => 'arrow-right', 'size' => 14])</a>
        </div>
        @if($pendingQueue->isEmpty())
            <p class="empty-state dashboard-empty">Đã xử lý hết phiếu đang chờ</p>
        @else
            <div class="scroll">
                <table class="dashboard-queue-table">
                    <thead>
                        <tr>
                            <th>Mã phiếu</th>
                            <th>Người mượn</th>
                            <th>Việc cần làm</th>
                            <th>Mốc thời gian</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($pendingQueue as $row)
                            <tr>
                                <td><a class="code" href="{{ route('borrowing.show', $row->request_id) }}">#{{ $row->request_id }}</a></td>
                                <td @class(['dashboard-borrower-cell', 'borrower-name-staff' => ($row->borrower_role_code ?? null) === 'staff'])>{{ $row->borrower_name }}</td>
                                <td><span class="tag">{{ $row->task_label }}</span></td>
                                <td class="dashboard-time-cell">
                                    <span>{{ $row->time_label }}</span>
                                    <small>{{ $row->time_display }}</small>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="panel dashboard-chart-panel" aria-labelledby="dashboard-chart-heading">
        <div class="heading dashboard-panel-head">
            <h2 id="dashboard-chart-heading" class="section-heading-with-icon">@include('partials.icon', ['name' => 'pc-display-horizontal'])<span>Thiết bị được mượn nhiều nhất trong tháng</span></h2>
        </div>
        @if($monthlyUsage->isEmpty())
            <p class="empty-state dashboard-empty">Tháng này chưa có thiết bị được bàn giao</p>
        @else
            <div class="dashboard-bar-list">
                @foreach($monthlyUsage as $item)
                    <div class="dashboard-bar-item">
                        <div class="dashboard-bar-head">
                            <span class="dashboard-bar-name">{{ $item->name }} <span class="code">({{ $item->code }})</span></span>
                            <span class="dashboard-bar-value">{{ $item->total_quantity }} chiếc</span>
                        </div>
                        <div class="dashboard-bar-track" aria-hidden="true">
                            <div class="dashboard-bar-fill" style="width: {{ $item->percent }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>
@endsection
