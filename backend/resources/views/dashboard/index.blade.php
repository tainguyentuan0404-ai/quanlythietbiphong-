@extends('layout')
@section('title', 'Tổng quan')
@section('content')
<div class="heading">
    <h1>Tổng quan</h1>
    <div class="heading-actions">
        <a class="button" href="{{ route('schedule.index') }}">Xem lịch</a>
        <a class="button primary" href="/inventory-sessions">Tạo đợt kiểm kê</a>
    </div>
</div>

<section @class(['summary-strip', 'is-odd-count' => count($cards) % 2 === 1]) style="--kpi-cols: {{ count($cards) }}" aria-label="Thống kê công việc đang chờ">
    @foreach($cards as $card)
        <a @class(['summary-item', 'is-zero' => $card['count'] === 0, 'is-warn' => $card['tone'] === 'warn']) href="{{ $card['url'] }}"><strong>{{ $card['count'] }}</strong><span>{{ $card['label'] }}</span></a>
    @endforeach
</section>

<div class="dashboard-main-grid">
    <section class="panel dashboard-queue-panel" aria-labelledby="dashboard-queue-heading">
        <div class="heading dashboard-panel-head">
            <h2 id="dashboard-queue-heading">Phiếu chờ xử lý</h2>
            <a class="dashboard-panel-link" href="{{ route('borrowing.index') }}"><span>Xem tất cả</span>@include('partials.icon', ['name' => 'arrow-right', 'size' => 14])</a>
        </div>
        @if($pendingQueue->isEmpty())
            <p class="empty-state dashboard-empty">Đã xử lý hết phiếu đang chờ</p>
        @else
            <div class="scroll">
                <table class="dashboard-queue-table table-cards">
                    <thead>
                        <tr>
                            <th>Mã phiếu</th>
                            <th>Người mượn &amp; thiết bị</th>
                            <th>Việc cần làm</th>
                            <th>Mốc thời gian</th>
                            <th aria-label="Thao tác"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($pendingQueue as $row)
                            <tr>
                                <td data-label="Mã phiếu"><a class="code" href="{{ route('borrowing.show', $row->request_id) }}">#{{ $row->request_id }}</a></td>
                                <td data-label="Người mượn &amp; thiết bị" class="dashboard-borrower-cell">
                                    <div class="entity-stack">
                                        <strong @class(['borrower-name-staff' => ($row->borrower_role_code ?? null) === 'staff'])>{{ $row->borrower_name }}</strong>
                                        @if($row->items_summary)<small>{{ $row->items_summary }}</small>@endif
                                    </div>
                                </td>
                                <td data-label="Việc cần làm"><span class="tag tag-task-{{ $row->task_tone }}">{{ $row->task_label }}</span></td>
                                <td data-label="Mốc thời gian" class="dashboard-time-cell">
                                    <span>{{ $row->time_label }}</span>
                                    <small @class(['is-past-due' => $row->is_past_due])>{{ $row->time_display }}</small>
                                </td>
                                <td><a class="button dashboard-row-action" href="{{ route('borrowing.show', $row->request_id) }}">Xem</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <div class="dashboard-side-stack">
        <section class="panel dashboard-chart-panel" aria-labelledby="dashboard-chart-heading">
            <div class="heading dashboard-panel-head">
                <h2 id="dashboard-chart-heading">Mượn nhiều nhất</h2>
                <span class="dashboard-panel-meta">Tháng {{ $monthLabel }}</span>
            </div>
            @if($monthlyUsage->isEmpty())
                <p class="empty-state dashboard-empty">Tháng này chưa có thiết bị được bàn giao</p>
            @else
                <div class="dashboard-bar-list">
                    @foreach($monthlyUsage as $item)
                        <div @class(['dashboard-bar-item', 'is-top' => $loop->first])>
                            <div class="dashboard-bar-head">
                                <a class="entity-stack dashboard-bar-name" href="/equipment/{{ $item->id }}"><span>{{ $item->name }}</span><span class="code">{{ $item->code }}</span></a>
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

        <section class="panel dashboard-stock-panel" aria-labelledby="dashboard-stock-heading">
            <div class="heading dashboard-panel-head">
                <h2 id="dashboard-stock-heading">Tình trạng kho hiện tại</h2>
                <span class="dashboard-panel-meta">{{ $stockHealth['total'] }} chiếc</span>
            </div>
            @if($stockHealth['total'] === 0)
                <p class="empty-state dashboard-empty">Chưa có thiết bị trong kho</p>
            @else
                <div class="dashboard-stock-bar" aria-hidden="true">
                    @foreach($stockHealth['segments'] as $segment)
                        @if($segment['count'] > 0)<span class="is-{{ $segment['key'] }}" style="width: {{ $segment['percent'] }}%"></span>@endif
                    @endforeach
                </div>
                <dl class="dashboard-stock-legend">
                    @foreach($stockHealth['segments'] as $segment)
                        <div class="is-{{ $segment['key'] }}"><dt>{{ $segment['label'] }}</dt><dd>{{ $segment['count'] }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </section>
    </div>
</div>
@endsection
