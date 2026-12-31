@extends('layout')
@section('title', 'Đơn xin mở tài khoản')
@section('content')
<div class="heading"><h1>Đơn xin mở tài khoản</h1><a class="button" href="{{ route('borrowing.index') }}">Quay lại</a></div>
@forelse($appeals as $appeal)
    <section class="panel appeal-card">
        <div class="heading-title">
            <h2>{{ $appeal->full_name }}</h2>
            <span @class(['tag', 'tag-pending' => $appeal->status === 'pending', 'tag-ok' => $appeal->status === 'approved', 'tag-warn' => $appeal->status === 'rejected'])>{{ ['pending' => 'Chờ xử lý', 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối'][$appeal->status] }}</span>
        </div>
        <p class="appeal-reason">{{ $appeal->reason }}</p>
        @if($appeal->violations->isNotEmpty())
            <ul class="appeal-violations">
                @foreach($appeal->violations as $violation)
                    <li><a href="{{ route('borrowing.show', $violation->id) }}">Phiếu #{{ $violation->id }}</a> {{ $violation->label }}, hạn {{ \App\Support\LocalTime::format($violation->due_at) }}</li>
                @endforeach
            </ul>
        @endif
        @if($appeal->status === 'pending')
            <form class="fields" method="post" action="{{ route('appeals.decide', $appeal->id) }}">
                @csrf
                <label>Ghi chú<input name="note" maxlength="500"></label>
                <div class="appeal-actions">
                    <button class="primary" type="submit" name="decision" value="approved">Duyệt mở lại</button>
                    <button type="submit" name="decision" value="rejected">Từ chối</button>
                </div>
            </form>
        @elseif($appeal->decision_note)
            <p>Ghi chú: {{ $appeal->decision_note }}</p>
        @endif
        <div class="activity-meta"><span>Gửi {{ \App\Support\LocalTime::format($appeal->created_at) }}</span>@if($appeal->decided_at)<span>{{ $appeal->decided_by_name }} xử lý {{ \App\Support\LocalTime::format($appeal->decided_at) }}</span>@endif</div>
    </section>
@empty
    <section class="panel"><p class="empty-state">Chưa có đơn nào.</p></section>
@endforelse
{{ $appeals->links() }}
@endsection
