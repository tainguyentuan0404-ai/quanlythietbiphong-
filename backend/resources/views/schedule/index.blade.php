@extends('layout')
@section('title', 'Lịch sử dụng phòng')
@section('content')
@php
    $weekdays = ['Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];
    $dayName = fn ($date) => $weekdays[$date->dayOfWeekIso - 1];
@endphp
<div class="heading">
    <h1>Lịch sử dụng phòng</h1>
    <p class="schedule-legend"><span class="schedule-chip is-teaching">Dạy học</span><span class="schedule-chip is-practice">Thực hành</span></p>
</div>
<section class="panel">
    <form class="filters schedule-filters" method="get" action="{{ route('schedule.index') }}">
        <label>Mã người mượn<input type="search" name="code" value="{{ $code }}" placeholder="MSSV hoặc mã giảng viên" maxlength="32" autocapitalize="characters" spellcheck="false"></label>
        <label>Phòng sử dụng
            <select name="room_id">
                <option value="">Tất cả phòng</option>
                @foreach($rooms as $room)
                    <option value="{{ $room->id }}" @selected($roomId === (int) $room->id)>{{ $room->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Từ ngày<input type="date" name="from" value="{{ $from->format('Y-m-d') }}"></label>
        <label>Đến ngày<input type="date" name="to" value="{{ $to->format('Y-m-d') }}"></label>
        <div class="filter-actions">
            <button class="primary" type="submit">Lọc</button>
            <a class="button" href="{{ route('schedule.index') }}">Hôm nay</a>
        </div>
    </form>
</section>

@if(!$hasSessions)
    <p class="schedule-empty" role="status">Chưa có lịch mượn thiết bị trong khoảng này.</p>
@endif
    @foreach($weeks as $week)
        @php
            $hours = $week['end_hour'] - $week['start_hour'];
            $cols = implode(' ', array_map(fn ($day) => 'minmax(0, '.$day['lanes'].'fr)', $week['days']));
        @endphp
        <section class="panel schedule-week" aria-label="{{ $week['label'] }}">
            <h2>{{ $week['label'] }}</h2>
            <div class="schedule-grid" style="--days: {{ count($week['days']) }}; --hours: {{ $hours }}; --cols: {{ $cols }}">
                <div class="schedule-corner"></div>
                @foreach($week['days'] as $day)
                    <div class="schedule-day-head {{ $day['date']->isToday() ? 'is-today' : '' }} {{ $loop->last ? 'is-last' : '' }}">{{ $dayName($day['date']) }}<small>{{ $day['date']->format('d/m') }}</small></div>
                @endforeach
                <div class="schedule-hours" aria-hidden="true">
                    @for($hour = $week['start_hour']; $hour < $week['end_hour']; $hour++)
                        <span>{{ sprintf('%02d:00', $hour) }}</span>
                    @endfor
                </div>
                @foreach($week['days'] as $day)
                    <div class="schedule-day">
                        @foreach($day['segments'] as $segment)
                            @php
                                $session = $segment['session'];
                                $length = $segment['end_minute'] - $segment['start_minute'];
                            @endphp
                            <a class="schedule-event is-{{ $session->purpose }} {{ $length < 120 ? 'is-short' : ($length < 180 ? 'is-medium' : '') }} {{ $segment['start_minute'] + $segment['end_minute'] > ($week['start_hour'] + $week['end_hour']) * 60 ? 'is-low' : '' }}" href="{{ route('borrowing.show', $session->id) }}"
                               style="--top: {{ $segment['start_minute'] - $week['start_hour'] * 60 }}; --len: {{ $length }}; --lane: {{ $segment['lane'] }}; --lanes: {{ $segment['lanes'] }}">
                                <span class="schedule-event-head"><strong>{{ $session->room_name }}</strong><span class="schedule-event-time">{{ $session->start->format('H:i') }}–{{ $session->end->format('H:i') }}</span></span>
                                <span class="schedule-chip is-{{ $session->purpose }}">{{ $purposeLabels[$session->purpose] ?? $session->purpose }}</span>
                                <span>{{ $session->borrower_name }}</span>
                                @if($session->school_code)<span class="code">{{ $session->school_code }}</span>@endif
                                <span class="schedule-pop">
                                    <b>Phiếu #{{ $session->id }}</b>
                                    <span>Phòng: {{ $session->room_name }}</span>
                                    <span>Giờ: {{ $session->start->format('H:i') }}–{{ $session->end->format('H:i') }}</span>
                                    <span>Mục đích: {{ $purposeLabels[$session->purpose] ?? $session->purpose }}</span>
                                    <span>Người mượn: {{ $session->borrower_name }}</span>
                                    @if($session->school_code)<span>Mã trường: {{ $session->school_code }}</span>@endif
                                    <span>Thiết bị: {{ $session->items_summary !== '' ? $session->items_summary : 'Chưa có' }}</span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </div>
            <ol class="schedule-agenda">
                @foreach($week['days'] as $day)
                    <li>
                        <h3 class="{{ $day['date']->isToday() ? 'is-today' : '' }}">{{ $dayName($day['date']) }}, {{ $day['date']->format('d/m') }}</h3>
                        @forelse($day['segments'] as $segment)
                            @php $session = $segment['session']; @endphp
                            <a class="schedule-event is-{{ $session->purpose }}" href="{{ route('borrowing.show', $session->id) }}">
                                <strong>{{ $session->start->format('H:i') }}–{{ $session->end->format('H:i') }}</strong>
                                <span>{{ $session->room_name }}</span>
                                <span class="schedule-chip is-{{ $session->purpose }}">{{ $purposeLabels[$session->purpose] ?? $session->purpose }}</span>
                                <span>{{ $session->borrower_name }}</span>
                                @if($session->school_code)<span class="code">{{ $session->school_code }}</span>@endif
                                @if($session->items_summary !== '')<span>Thiết bị: {{ $session->items_summary }}</span>@endif
                            </a>
                        @empty
                            <p class="muted">Không có lịch.</p>
                        @endforelse
                    </li>
                @endforeach
            </ol>
        </section>
    @endforeach
@endsection
